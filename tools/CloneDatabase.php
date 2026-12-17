<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneDatabaseContract.php';

/** Private clone dataset. Native user sign-in secrets and Nicode identities are removed before export. */
final class CloneDatabase
{
    public const FORMAT='nwm-clone-db-1';
    public const MODE='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,NO_AUTO_VALUE_ON_ZERO';
    public const MAX_BYTES=268435456;
    public const MAX_ROW=33554432;
    public const MAX_RAW_ROW=16777216;
    private const EMPTY=['session','user_keys','user_mfa','webauthn_credentials','action_logs','action_logs_users'];

    public static function isMonitor(array $row):bool {
        return match($row['type']??''){
            'component'=>in_array($row['element']??'',['com_nicodewebmonitor','com_nicodeconnector'],true),
            'package'=>in_array($row['element']??'',['pkg_nicodemonitor','pkg_nicodeconnector'],true),
            'plugin'=>($row['element']??'')==='nicodewebmonitor'&&in_array($row['folder']??'',['system','authentication','console','task'],true),default=>false};
    }
    private static function clean(string $table,array $row,array $monitorIds,bool $maskUsers):?array {
        if($table==='extensions'&&self::isMonitor($row))return null;
        if($table==='extensions'&&($row['type']??'')==='plugin'&&in_array($row['folder']??'',['authentication','multifactorauth'],true)){
            $row['params']='{}';if($row['folder']==='authentication')$row['enabled']=($row['element']??'')==='joomla'?'1':'0';
        }
        if($table==='extensions'&&($row['type']??'')==='plugin'&&($row['folder']??'')==='user'&&($row['element']??'')==='joomla')$row['enabled']='1';
        if($table==='assets'&&preg_match('/^com_nicode(?:webmonitor|connector)(?:\.|$)/',$row['name']??''))return null;
        if(in_array($table,['schemas','update_sites_extensions','updates'],true)&&in_array((int)($row['extension_id']??0),$monitorIds,true))return null;
        if($table==='menu'&&in_array((int)($row['component_id']??0),$monitorIds,true))return null;
        if($table==='user_profiles'&&str_starts_with($row['profile_key']??'','joomlatoken.'))return null;
        if($table==='users'){
            $row['password']='*';$row['block']='1';$row['sendEmail']='0';$row['activation']='';$row['requireReset']='1';$row['params']='';
            foreach(['otpKey','otep','password_clear'] as $field)if(array_key_exists($field,$row))$row[$field]='';
            if($maskUsers){$row['username']='clone-user-'.$row['id'];$row['name']='Usuario del clon '.$row['id'];$row['email']='clone-user-'.$row['id'].'@example.invalid';}
        }
        if($table==='scheduler_tasks'){if(in_array($row['type']??'',['nicode.monitor','nicode.operations'],true))return null;if(array_key_exists('state',$row))$row['state']='0';}return $row;
    }
    private static function quote(string $name):string {return '`'.CloneDatabaseContract::identifier($name).'`';}
    private static function ordered(array $columns,array $order):string {
        if($order)return implode(',',array_map(static fn($v)=>'CAST('.self::quote($v).' AS BINARY)',$order));
        $parts=[];foreach($columns as $column){$q=self::quote($column);$parts[]="IF($q IS NULL,'N',CONCAT('V',OCTET_LENGTH($q),':',HEX($q)))";}
        return "SHA2(CONCAT_WS('|',".implode(',',$parts).'),256)';
    }
    /** Bound every returned row on the server before PHP allocates BLOB values. */
    private static function rowsQuery(string $table,array $columns,array $order,string $where=''):array {
        $size='_nwm_clone_row_bytes';$lower=array_map('strtolower',$columns);while(in_array(strtolower($size),$lower,true))$size.='_';CloneDatabaseContract::identifier($size);$qSize=self::quote($size);$lengths=[];$values=[];
        foreach($columns as $column){$q=self::quote($column);$lengths[]='IFNULL(OCTET_LENGTH('.$q.'),0)';$values[]='IF(d.'.$qSize.'>'.self::MAX_RAW_ROW.',NULL,d.'.$q.') AS '.$q;}
        $sql='SELECT '.implode(',',$values).',d.'.$qSize.' FROM (SELECT *,('.implode('+',$lengths).') AS '.$qSize.' FROM '.self::quote($table).') d'.$where.' ORDER BY '.self::ordered($columns,$order);return [$sql,$size];
    }
    private static function fullWrite($out,string $line):void {
        $offset=0;while($offset<strlen($line)){$n=fwrite($out,substr($line,$offset));if(!$n)throw new \RuntimeException('clone_database_unavailable');$offset+=$n;}
    }
    public static function capture(\mysqli $source,string $prefix,string $output,bool $quiesced,bool $maskUsers=true,?\Closure $guard=null):array {
        if($guard)$guard();if(PHP_SAPI!=='cli'||!$quiesced)throw new \RuntimeException('clone_database_not_allowed');CloneDatabaseContract::prefix($prefix);
        if(file_exists($output)||is_link($output))throw new \RuntimeException('clone_database_unavailable');$out=null;$owned=false;$ok=false;$transaction=false;
        $old=$source->query('SELECT @@SESSION.sql_mode,@@SESSION.time_zone')->fetch_row();
        try{
            foreach(['SHOW TRIGGERS','SHOW EVENTS','SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()'] as $query)if($source->query($query)->num_rows)throw new \RuntimeException('clone_schema_unsupported');
            $source->query("SET SESSION sql_mode='".self::MODE."'");$source->query("SET SESSION time_zone='+00:00'");$source->set_charset('utf8mb4');
            $tables=[];foreach($source->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM) as [$name,$type]){
                if(!str_starts_with($name,$prefix)||str_starts_with($name,$prefix.'nwm_'))continue;if($type!=='BASE TABLE')throw new \RuntimeException('clone_schema_unsupported');CloneDatabaseContract::table($name,$prefix);$tables[]=$name;
            }sort($tables,SORT_STRING);if(!$tables||count($tables)>2000)throw new \RuntimeException('clone_database_limit');
            $definitions=[];foreach($tables as $table){if($guard)$guard();
                $q=self::quote($table);$schema=$source->query('SHOW CREATE TABLE '.$q)->fetch_row()[1];CloneDatabaseContract::schema($table,$prefix,$schema);$columns=[];
                foreach($source->query('SHOW FULL COLUMNS FROM '.$q)->fetch_all(MYSQLI_ASSOC) as $column){CloneDatabaseContract::identifier($column['Field']);if(preg_match('/\b(?:VIRTUAL|STORED) GENERATED\b/i',$column['Extra']))throw new \RuntimeException('clone_schema_unsupported');$columns[]=$column['Field'];}
                if(!$columns||count($columns)>1024)throw new \RuntimeException('clone_database_limit');$order=[];foreach($source->query('SHOW INDEX FROM '.$q)->fetch_all(MYSQLI_ASSOC) as $index)if($index['Key_name']==='PRIMARY')$order[(int)$index['Seq_in_index']]=$index['Column_name'];ksort($order);
                $definitions[$table]=['type'=>'table','name'=>$table,'schema'=>base64_encode($schema),'columns'=>$columns,'order'=>array_values($order)];
            }
            $monitorIds=[];foreach($source->query('SELECT extension_id,type,element,folder FROM '.self::quote($prefix.'extensions'))->fetch_all(MYSQLI_ASSOC) as $extension)if(self::isMonitor($extension))$monitorIds[]=(int)$extension['extension_id'];
            $out=fopen($output,'xb');if(!$out)throw new \RuntimeException('clone_database_unavailable');$owned=true;if(!chmod($output,0600))throw new \RuntimeException('clone_database_unavailable');$bytes=0;$rows=0;$manifest=[];
            $write=function(array $record)use($out,&$bytes,$guard){if($guard)$guard();$line=json_encode($record,JSON_THROW_ON_ERROR)."\n";if(strlen($line)>self::MAX_ROW||($bytes+=strlen($line))>self::MAX_BYTES)throw new \RuntimeException('clone_database_limit');self::fullWrite($out,$line);};
            $source->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$source->begin_transaction(MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT|MYSQLI_TRANS_START_READ_ONLY);$transaction=true;
            $write(['type'=>'header','format'=>self::FORMAT,'prefix'=>$prefix,'sql_mode'=>self::MODE,'timezone'=>'+00:00']);
            foreach($definitions as $table=>$definition){
                $write($definition);$digest=hash_init('sha256');$count=0;$suffix=substr($table,strlen($prefix));
                if(!in_array($suffix,self::EMPTY,true)){
                    [$query,$sizeField]=self::rowsQuery($table,$definition['columns'],$definition['order']);$result=$source->query($query,MYSQLI_USE_RESULT);
                    try{while($raw=$result->fetch_assoc()){if((int)$raw[$sizeField]>self::MAX_RAW_ROW)throw new \RuntimeException('clone_database_limit');unset($raw[$sizeField]);$row=self::clean($suffix,$raw,$monitorIds,$maskUsers);if($row===null)continue;$values=[];foreach($definition['columns'] as $column){$v=$row[$column]??null;$values[]=$v===null?null:base64_encode((string)$v);}$canonical=json_encode($values,JSON_THROW_ON_ERROR)."\n";hash_update($digest,$canonical);$write(['type'=>'row','values'=>$values]);$count++;$rows++;}}finally{$result->free();}
                }
                $summary=['type'=>'table_end','name'=>$table,'rows'=>$count,'sha256'=>hash_final($digest)];$write($summary);$manifest[$table]=['rows'=>$count,'sha256'=>$summary['sha256']];
            }
            // Quiescence is a local prerequisite, and the final DDL/table-set check catches
            // concurrent schema changes instead of accepting a mixed tree/database identity.
            // MEMORY is not covered by the InnoDB read snapshot; verify its sanitized contents again.
            foreach($definitions as $name=>$definition)if(preg_match('/\bENGINE=MEMORY\b/i',base64_decode($definition['schema'],true))){
                if($guard)$guard();[$query,$sizeField]=self::rowsQuery($name,$definition['columns'],$definition['order']);$result=$source->query($query,MYSQLI_USE_RESULT);$digest=hash_init('sha256');$count=0;$suffix=substr($name,strlen($prefix));
                try{while($raw=$result->fetch_assoc()){if($guard)$guard();if((int)$raw[$sizeField]>self::MAX_RAW_ROW)throw new \RuntimeException('clone_database_limit');unset($raw[$sizeField]);if(in_array($suffix,self::EMPTY,true))continue;$row=self::clean($suffix,$raw,$monitorIds,$maskUsers);if($row===null)continue;$values=[];foreach($definition['columns'] as $column){$v=$row[$column]??null;$values[]=$v===null?null:base64_encode((string)$v);}hash_update($digest,json_encode($values,JSON_THROW_ON_ERROR)."\n");$count++;}}finally{$result->free();}
                if($count!==$manifest[$name]['rows']||!hash_equals($manifest[$name]['sha256'],hash_final($digest)))throw new \RuntimeException('clone_database_changed');
            }
            $after=[];foreach($source->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM) as [$name,$type])if(str_starts_with($name,$prefix)&&!str_starts_with($name,$prefix.'nwm_')){if($type!=='BASE TABLE')throw new \RuntimeException('clone_schema_unsupported');$after[]=$name;}sort($after,SORT_STRING);if($after!==$tables)throw new \RuntimeException('clone_database_changed');
            foreach($definitions as $name=>$definition){if($guard)$guard();if($source->query('SHOW CREATE TABLE '.self::quote($name))->fetch_row()[1]!==base64_decode($definition['schema'],true))throw new \RuntimeException('clone_database_changed');}
            $write(['type'=>'end','tables'=>count($definitions),'rows'=>$rows]);$source->commit();$transaction=false;if(!fflush($out)||!fsync($out))throw new \RuntimeException('clone_database_unavailable');fclose($out);$out=null;$ok=true;
            return ['format'=>self::FORMAT,'prefix'=>$prefix,'tables'=>count($definitions),'rows'=>$rows,'bytes'=>$bytes,'sha256'=>hash_file('sha256',$output),'masked_users'=>$maskUsers,'authentication_removed'=>true];
        }catch(\Throwable $e){if($transaction)try{$source->rollback();}catch(\Throwable){}$known=['clone_schema_unsupported','clone_database_limit','clone_database_changed'];throw new \RuntimeException(in_array($e->getMessage(),$known,true)?$e->getMessage():'clone_database_unavailable');}
        finally{if(is_resource($out))fclose($out);if($owned&&!$ok&&is_file($output)&&!is_link($output))unlink($output);try{$source->query("SET SESSION sql_mode='".$source->real_escape_string($old[0])."'");$source->query("SET SESSION time_zone='".$source->real_escape_string($old[1])."'");}catch(\Throwable){}}
    }
    private static function keys(array $v,array $keys):void {if(array_diff(array_keys($v),$keys)||array_diff($keys,array_keys($v)))throw new \RuntimeException('clone_database_invalid');}
    private static function identifiers(mixed $v):array {if(!is_array($v)||!array_is_list($v)||count($v)>1024||count(array_unique($v,SORT_REGULAR))!==count($v))throw new \RuntimeException('clone_database_invalid');foreach($v as $id){if(!is_string($id))throw new \RuntimeException('clone_database_invalid');CloneDatabaseContract::identifier($id);}return $v;}
    private static function decoded(mixed $v):?string {if($v===null)return null;if(!is_string($v)||strlen($v)>self::MAX_ROW)throw new \RuntimeException('clone_database_invalid');$raw=base64_decode($v,true);if(!is_string($raw)||base64_encode($raw)!==$v)throw new \RuntimeException('clone_database_invalid');return $raw;}
    /** Full validation before the caller can request an import. No target database is touched here. */
    public static function inspect(string $path,string $expectedSha256,?\Closure $guard=null):array {return self::walk($path,$expectedSha256,null,$guard);}
    private static function walk(string $path,string $expectedSha256,?\Closure $record=null,?\Closure $guard=null):array {
        if($guard)$guard();clearstatcache(true,$path);if(!preg_match('/^[a-f0-9]{64}$/D',$expectedSha256)||is_link($path)||!is_file($path)||filesize($path)>self::MAX_BYTES||!hash_equals($expectedSha256,hash_file('sha256',$path)))throw new \RuntimeException('clone_database_invalid');
        $f=fopen($path,'rb');if(!$f)throw new \RuntimeException('clone_database_invalid');$before=fstat($f);$named=lstat($path);if(!$before||!$named||($before['mode']&0170000)!==0100000||$before['nlink']!==1||$before['ino']!==$named['ino']||$before['dev']!==$named['dev']||!flock($f,LOCK_SH|LOCK_NB)){fclose($f);throw new \RuntimeException('clone_database_invalid');}$tables=[];$header=null;$current=null;$count=0;$total=0;$digest=null;$done=false;$fileHash=hash_init('sha256');$maxRow=0;
        try{while(!feof($f)){
            if($guard)$guard();$line=fgets($f,self::MAX_ROW+1);if($line===false)break;if(strlen($line)>self::MAX_ROW||!str_ends_with($line,"\n")||$done)throw new \RuntimeException('clone_database_invalid');hash_update($fileHash,$line);$v=json_decode($line,true,16,JSON_THROW_ON_ERROR);if(!is_array($v)||array_is_list($v))throw new \RuntimeException('clone_database_invalid');
            switch($v['type']??''){
                case 'header':self::keys($v,['type','format','prefix','sql_mode','timezone']);if($header||$v['format']!==self::FORMAT||$v['sql_mode']!==self::MODE||$v['timezone']!=='+00:00'||!is_string($v['prefix']))throw new \RuntimeException('clone_database_invalid');CloneDatabaseContract::prefix($v['prefix']);$header=$v;break;
                case 'table':
                    self::keys($v,['type','name','schema','columns','order']);if(!$header||$current||count($tables)>=2000||!is_string($v['name'])||isset($tables[$v['name']]))throw new \RuntimeException('clone_database_invalid');CloneDatabaseContract::table($v['name'],$header['prefix']);$schema=self::decoded($v['schema']);if($schema===null)throw new \RuntimeException('clone_database_invalid');CloneDatabaseContract::schema($v['name'],$header['prefix'],$schema);
                    $columns=self::identifiers($v['columns']);$order=self::identifiers($v['order']);if(!$columns||array_diff($order,$columns))throw new \RuntimeException('clone_database_invalid');$current=$v;$tables[$v['name']]=['schema'=>$schema,'columns'=>$columns,'order'=>$order];$count=0;$digest=hash_init('sha256');break;
                case 'row':
                    self::keys($v,['type','values']);if(!$current||!is_array($v['values'])||!array_is_list($v['values'])||count($v['values'])!==count($current['columns']))throw new \RuntimeException('clone_database_invalid');$rowBytes=0;foreach($v['values'] as $value){$raw=self::decoded($value);$rowBytes+=$raw===null?0:strlen($raw);}if($rowBytes>self::MAX_RAW_ROW)throw new \RuntimeException('clone_database_limit');$maxRow=max($maxRow,$rowBytes);hash_update($digest,json_encode($v['values'],JSON_THROW_ON_ERROR)."\n");$count++;$total++;break;
                case 'table_end':
                    self::keys($v,['type','name','rows','sha256']);if(!$current||$v['name']!==$current['name']||$v['rows']!==$count||!is_string($v['sha256'])||!hash_equals($v['sha256'],hash_final($digest)))throw new \RuntimeException('clone_database_invalid');$tables[$v['name']]['rows']=$count;$tables[$v['name']]['sha256']=$v['sha256'];$current=null;$digest=null;break;
                case 'end':self::keys($v,['type','tables','rows']);if(!$header||$current||!$tables||$v['tables']!==count($tables)||$v['rows']!==$total)throw new \RuntimeException('clone_database_invalid');$done=true;break;
                default:throw new \RuntimeException('clone_database_invalid');
            }
            if($record)$record($v);
        }clearstatcache(true,$path);$after=fstat($f);$named=lstat($path);if(is_link($path))throw new \RuntimeException('clone_database_invalid');foreach(['dev','ino','size','mtime','ctime','nlink'] as $key)if(!$after||!$named||$before[$key]!==$after[$key]||$after[$key]!==$named[$key])throw new \RuntimeException('clone_database_invalid');if(!$done||!hash_equals($expectedSha256,hash_final($fileHash)))throw new \RuntimeException('clone_database_invalid');foreach($tables as $table)foreach(CloneDatabaseContract::references($table['schema']) as $reference)if(!isset($tables[$reference]))throw new \RuntimeException('clone_database_invalid');return ['header'=>$header,'tables'=>$tables,'rows'=>$total,'sha256'=>$expectedSha256,'max_row_bytes'=>$maxRow];
        }catch(\Throwable){throw new \RuntimeException('clone_database_invalid');}finally{flock($f,LOCK_UN);fclose($f);}
    }
    public static function targetAccount(\mysqli $target):array {
        $database=$target->query('SELECT DATABASE()')->fetch_row()[0];if(!is_string($database))throw new \RuntimeException('clone_database_permissions');
        $partial=$target->query("SHOW VARIABLES LIKE 'partial_revokes'")->fetch_assoc();$grants=array_column($target->query('SHOW GRANTS FOR CURRENT_USER()')->fetch_all(MYSQLI_NUM),0);
        return CloneDatabaseContract::grants($database,$grants,strtoupper($partial['Value']??'')==='ON');
    }
    private static function targetObjects(\mysqli $target):array {
        $tables=[];foreach($target->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM) as [$name,$type]){if($type!=='BASE TABLE')throw new \RuntimeException('clone_destination_changed');$tables[]=$name;}sort($tables,SORT_STRING);
        foreach(['SHOW TRIGGERS','SHOW EVENTS','SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA=DATABASE()'] as $query)if($target->query($query)->num_rows)throw new \RuntimeException('clone_destination_changed');return $tables;
    }
    /** Read-only checks on the already provisioned slot, before an approval or any durable import. */
    public static function preflight(\mysqli $target,?array $manifest=null):array {
        $account=self::targetAccount($target);if(self::targetObjects($target))throw new \RuntimeException('clone_destination_not_empty');
        if($manifest!==null){
            if((int)$target->query('SELECT @@max_allowed_packet')->fetch_row()[0]<$manifest['max_row_bytes']+65536)throw new \RuntimeException('clone_database_limit');
            $available=array_fill_keys(array_column($target->query('SHOW COLLATION')->fetch_all(MYSQLI_ASSOC),'Collation'),true);
            foreach($manifest['tables'] as $table){preg_match_all('/\bCOLLATE\s*(?:=\s*)?([a-zA-Z0-9_]+)/',$table['schema'],$collations);foreach($collations[1] as $collation)if(!isset($available[$collation]))throw new \RuntimeException('clone_schema_unsupported');}
        }
        return ['database'=>$account['database'],'restricted'=>true,'empty'=>true];
    }
    private static function operation(string $op,#[\SensitiveParameter] string $nonce):void {
        if(!preg_match('/^clone-[a-f0-9]{32}$/D',$op)||!preg_match('/^[a-f0-9]{64}$/D',$nonce))throw new \InvalidArgumentException('clone_database_invalid');
    }
    private static function lock(\mysqli $target,\Closure $callback):mixed {
        $name='nwm-clone-db:'.hash('sha256',(string)$target->query('SELECT DATABASE()')->fetch_row()[0]);$name=substr($name,0,64);$stmt=$target->prepare('SELECT GET_LOCK(?,0)');$stmt->bind_param('s',$name);$stmt->execute();$ok=(int)$stmt->get_result()->fetch_row()[0];$stmt->close();if(!$ok)throw new \RuntimeException('clone_database_busy');
        try{return $callback();}finally{$stmt=$target->prepare('SELECT RELEASE_LOCK(?)');$stmt->bind_param('s',$name);$stmt->execute();$stmt->close();}
    }
    public static function exclusive(\mysqli $target,\Closure $callback):mixed {return self::lock($target,$callback);}
    private static function owner(\mysqli $target,string $operation,#[\SensitiveParameter] string $nonce,string $payload):array {
        self::operation($operation,$nonce);$rows=$target->query('SELECT operation,nonce_hash,payload_sha256,state,admin_id,admin_plan,admin_fingerprint FROM `__nwm_clone_owner`')->fetch_all(MYSQLI_ASSOC);
        if(count($rows)!==1||$rows[0]['operation']!==$operation||!hash_equals($rows[0]['nonce_hash'],hash('sha256',$nonce))||!hash_equals($rows[0]['payload_sha256'],$payload))throw new \RuntimeException('clone_destination_changed');return $rows[0];
    }
    public static function requireOwner(\mysqli $target,string $operation,#[\SensitiveParameter] string $nonce,string $payload):array {self::targetAccount($target);return self::owner($target,$operation,$nonce,$payload);}
    public static function adminFingerprint(\mysqli $target,string $prefix,int $id):string {
        CloneDatabaseContract::prefix($prefix);if($id<1)throw new \RuntimeException('clone_identity_changed');$row=$target->query('SELECT id,name,username,email,password,block,requireReset FROM '.self::quote($prefix.'users').' WHERE id='.$id)->fetch_assoc();if(!$row)throw new \RuntimeException('clone_identity_changed');$groups=array_map('intval',array_column($target->query('SELECT group_id FROM '.self::quote($prefix.'user_usergroup_map').' WHERE user_id='.$id.' ORDER BY group_id')->fetch_all(MYSQLI_NUM),0));return hash('sha256',json_encode(['account'=>$row,'groups'=>$groups],JSON_THROW_ON_ERROR));
    }
    /** One import into a genuinely empty dedicated DB. Any interruption is reconciled by reading, never replaying this method. */
    public static function import(\mysqli $target,string $path,string $expectedSha256,string $operation,#[\SensitiveParameter] string $nonce,bool $confirmed,?\Closure $guard=null):array {
        if($guard)$guard();if(PHP_SAPI!=='cli'||!$confirmed)throw new \RuntimeException('clone_database_not_allowed');self::operation($operation,$nonce);$manifest=self::inspect($path,$expectedSha256,$guard);self::targetAccount($target);
        return self::lock($target,function()use($target,$path,$expectedSha256,$operation,$nonce,$manifest,$guard){if($guard)$guard();
            self::preflight($target,$manifest);$old=$target->query('SELECT @@SESSION.sql_mode,@@SESSION.time_zone,@@SESSION.foreign_key_checks')->fetch_row();$statement=null;$inserted=0;$created=0;
            try{
                // This first durable object also prevents a second worker claiming an interrupted empty slot.
                $target->query('CREATE TABLE `__nwm_clone_owner` (`operation` char(38) NOT NULL,`nonce_hash` char(64) NOT NULL,`payload_sha256` char(64) NOT NULL,`state` varchar(24) NOT NULL,`admin_id` int unsigned NOT NULL DEFAULT 0,`admin_plan` char(64) NOT NULL DEFAULT \'\',`admin_fingerprint` char(64) NOT NULL DEFAULT \'\',PRIMARY KEY (`operation`)) ENGINE=InnoDB DEFAULT CHARSET=ascii');
                $stmt=$target->prepare('INSERT INTO `__nwm_clone_owner` (operation,nonce_hash,payload_sha256,state) VALUES (?,?,?,?)');$nonceHash=hash('sha256',$nonce);$state='importing';$stmt->bind_param('ssss',$operation,$nonceHash,$expectedSha256,$state);$stmt->execute();$stmt->close();
                $target->set_charset('utf8mb4');$target->query("SET SESSION sql_mode='".self::MODE."'");$target->query("SET SESSION time_zone='+00:00'");$target->query('SET SESSION foreign_key_checks=0');
                self::walk($path,$expectedSha256,function(array $record)use($target,&$statement,&$inserted,&$created){
                    if($record['type']==='table'){
                        if($statement)$statement->close();$schema=self::decoded($record['schema']);$target->query($schema);$created++;$names=implode(',',array_map(self::quote(...),$record['columns']));$statement=$target->prepare('INSERT INTO '.self::quote($record['name']).' ('.$names.') VALUES ('.implode(',',array_fill(0,count($record['columns']),'?')).')');
                    }elseif($record['type']==='row'){
                        if(!$statement)throw new \RuntimeException('clone_database_invalid');$values=array_map(self::decoded(...),$record['values']);$statement->bind_param(str_repeat('s',count($values)),...$values);$statement->execute();if($statement->affected_rows!==1)throw new \RuntimeException('clone_database_unavailable');$inserted++;
                    }
                },$guard);
                if($guard)$guard();if($inserted!==$manifest['rows']||$created!==count($manifest['tables']))throw new \RuntimeException('clone_database_unavailable');
                $target->query("UPDATE `__nwm_clone_owner` SET state='imported'");return ['state'=>'imported','operation'=>$operation,'tables'=>$created,'rows'=>$inserted,'payload_sha256'=>$expectedSha256];
            }catch(\Throwable){throw new \RuntimeException('clone_database_uncertain');}
            finally{if($statement)$statement->close();try{$target->query("SET SESSION sql_mode='".$target->real_escape_string($old[0])."'");$target->query("SET SESSION time_zone='".$target->real_escape_string($old[1])."'");$target->query('SET SESSION foreign_key_checks='.(int)$old[2]);}catch(\Throwable){}}
        });
    }
    /** Independent exact row verification. No installers, cloned PHP or source plugins run. */
    public static function verify(\mysqli $target,string $path,string $expectedSha256,string $operation,#[\SensitiveParameter] string $nonce,?\Closure $guard=null):array {
        if($guard)$guard();if(PHP_SAPI!=='cli')throw new \RuntimeException('clone_database_not_allowed');self::operation($operation,$nonce);$manifest=self::inspect($path,$expectedSha256,$guard);self::targetAccount($target);
        return self::lock($target,function()use($target,$manifest,$operation,$nonce,$expectedSha256,$guard){if($guard)$guard();
            $owner=self::owner($target,$operation,$nonce,$expectedSha256);$admin=(int)$owner['admin_id'];if($admin&&(!preg_match('/^[a-f0-9]{64}$/D',$owner['admin_plan'])||!hash_equals($owner['admin_fingerprint'],self::adminFingerprint($target,$manifest['header']['prefix'],$admin))))throw new \RuntimeException('clone_identity_changed');$expected=[...array_keys($manifest['tables']),'__nwm_clone_owner'];sort($expected,SORT_STRING);if(self::targetObjects($target)!==$expected)throw new \RuntimeException('clone_destination_changed');
            $old=$target->query('SELECT @@SESSION.sql_mode,@@SESSION.time_zone')->fetch_row();$rows=0;
            try{
                $target->set_charset('utf8mb4');$target->query("SET SESSION sql_mode='".self::MODE."'");$target->query("SET SESSION time_zone='+00:00'");
                foreach($manifest['tables'] as $name=>$table){if($guard)$guard();
                    $actual=$target->query('SHOW CREATE TABLE '.self::quote($name))->fetch_row()[1];CloneDatabaseContract::schema($name,$manifest['header']['prefix'],$actual);
                    // AUTO_INCREMENT allocation may advance across server implementations; rows remain exact.
                    $normal=static fn($sql)=>preg_replace('/\bAUTO_INCREMENT=[0-9]+\b/','',$sql);
                    if($normal($actual)!==$normal($table['schema']))throw new \RuntimeException('clone_destination_changed');
                    $columns=array_column($target->query('SHOW FULL COLUMNS FROM '.self::quote($name))->fetch_all(MYSQLI_ASSOC),'Field');if($columns!==$table['columns'])throw new \RuntimeException('clone_destination_changed');
                    $suffix=substr($name,strlen($manifest['header']['prefix']));$where=$admin&&in_array($suffix,['users','user_usergroup_map'],true)?' WHERE '.($suffix==='users'?'id':'user_id').'<>'.$admin:'';
                    [$query,$sizeField]=self::rowsQuery($name,$columns,$table['order'],$where);$result=$target->query($query,MYSQLI_USE_RESULT);$digest=hash_init('sha256');$count=0;
                    try{while($row=$result->fetch_row()){if($guard)$guard();if((int)array_pop($row)>self::MAX_RAW_ROW)throw new \RuntimeException('clone_database_limit');$values=array_map(static fn($v)=>$v===null?null:base64_encode((string)$v),$row);hash_update($digest,json_encode($values,JSON_THROW_ON_ERROR)."\n");$count++;}}finally{$result->free();}
                    if($count!==$table['rows']||!hash_equals($table['sha256'],hash_final($digest)))throw new \RuntimeException('clone_destination_changed');$rows+=$count;
                }
                self::foreignKeys($target,array_keys($manifest['tables']));$target->query("UPDATE `__nwm_clone_owner` SET state='verified'");return ['state'=>'verified','operation'=>$operation,'tables'=>count($manifest['tables']),'rows'=>$rows,'payload_sha256'=>$expectedSha256];
            }catch(\Throwable){throw new \RuntimeException('clone_destination_changed');}
            finally{try{$target->query("SET SESSION sql_mode='".$target->real_escape_string($old[0])."'");$target->query("SET SESSION time_zone='".$target->real_escape_string($old[1])."'");}catch(\Throwable){}}
        });
    }
    private static function foreignKeys(\mysqli $target,array $tables):void {
        $rows=$target->query('SELECT CONSTRAINT_NAME,TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetch_all(MYSQLI_ASSOC);if(count($rows)>10000)throw new \RuntimeException('clone_database_limit');$groups=[];$database=$target->query('SELECT DATABASE()')->fetch_row()[0];
        foreach($rows as $row){if($row['REFERENCED_TABLE_SCHEMA']!==$database||!in_array($row['TABLE_NAME'],$tables,true)||!in_array($row['REFERENCED_TABLE_NAME'],$tables,true))throw new \RuntimeException('clone_destination_changed');$groups[$row['TABLE_NAME'].':'.$row['CONSTRAINT_NAME']][]=$row;}
        foreach($groups as $columns){$join=[];$present=[];foreach($columns as $c){$left='c.'.self::quote($c['COLUMN_NAME']);$right='p.'.self::quote($c['REFERENCED_COLUMN_NAME']);$join[]=$left.'='.$right;$present[]=$left.' IS NOT NULL';}$sql='SELECT 1 FROM '.self::quote($columns[0]['TABLE_NAME']).' c LEFT JOIN '.self::quote($columns[0]['REFERENCED_TABLE_NAME']).' p ON '.implode(' AND ',$join).' WHERE '.implode(' AND ',$present).' AND p.'.self::quote($columns[0]['REFERENCED_COLUMN_NAME']).' IS NULL LIMIT 1';if($target->query($sql)->num_rows)throw new \RuntimeException('clone_destination_changed');}
    }
}
