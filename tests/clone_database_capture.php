<?php
/** Read-only source capture and private files on a marked disposable Joomla. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
require __DIR__.'/../tools/CloneDatabase.php';use Nicode\Maintenance\CloneDatabase as D;
$root=realpath($argv[1]);if(!$root||!is_file($root.'/.nwm-disposable-core'))exit(2);require $root.'/configuration.php';$config=new JConfig();$parts=explode(':',$config->host);mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
try{$db=new mysqli($parts[0],$config->user,$config->password,$config->db,(int)($parts[1]??3306));$db->set_charset('utf8mb4');if((int)$db->query('SELECT @@port')->fetch_row()[0]!==3308)exit(2);}catch(Throwable){throw new RuntimeException('Disposable local database unavailable');}
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$dir=sys_get_temp_dir().'/nwm-clone-db-capture-'.bin2hex(random_bytes(7));mkdir($dir,0700);$path=$dir.'/database.jsonl';
try{
 reject(fn()=>D::capture($db,$config->dbprefix,$path,false),'capture requires explicit writer quiescence');check(!file_exists($path),'rejected capture cannot create a payload');$before=$db->query('SELECT @@SESSION.sql_mode,@@SESSION.time_zone')->fetch_row();
 $r=D::capture($db,$config->dbprefix,$path,true);$manifest=D::inspect($path,$r['sha256']);check(count($manifest['tables'])===76&&$manifest['rows']===$r['rows'],'real Joomla dataset validates tables, row counts and all per-table digests');check($db->query('SELECT @@SESSION.sql_mode,@@SESSION.time_zone')->fetch_row()===$before,'capture restores source session settings');
 check(!array_filter(array_keys($manifest['tables']),fn($name)=>str_starts_with($name,$config->dbprefix.'nwm_')),'monitor inventories and credentials are excluded from payload tables');
 foreach(['session','user_keys','user_mfa','webauthn_credentials'] as $name)if(isset($manifest['tables'][$config->dbprefix.$name]))check($manifest['tables'][$config->dbprefix.$name]['rows']===0,'native sign-in records omitted: '.$name);
 $f=fopen($path,'rb');$current='';$columns=[];$users=0;$monitorRows=0;$disabledAuthentication=0;
 while(($line=fgets($f,D::MAX_ROW+1))!==false){$v=json_decode($line,true,16,JSON_THROW_ON_ERROR);if($v['type']==='table'){$current=substr($v['name'],strlen($config->dbprefix));$columns=$v['columns'];}if($v['type']!=='row')continue;$row=array_combine($columns,array_map(fn($x)=>$x===null?null:base64_decode($x,true),$v['values']));
  if($current==='users'){check($row['password']==='*'&&$row['block']==='1'&&$row['requireReset']==='1'&&$row['params']===''&&$row['email']==='clone-user-'.$row['id'].'@example.invalid','exported Joomla account is blocked and has no reusable credentials or personal email');$users++;}
  if($current==='extensions'){if(D::isMonitor($row))$monitorRows++;if(($row['folder']??'')==='authentication'&&($row['element']??'')!=='joomla'){check($row['enabled']==='0'&&$row['params']==='{}','external authentication is disabled without source provider secrets');$disabledAuthentication++;}}
 }fclose($f);check($users>0&&$monitorRows===0,'account and extension filtering applies to actual source records');
 file_put_contents($dir.'/tampered',file_get_contents($path).'{}' ."\n");reject(fn()=>D::inspect($dir.'/tampered',hash_file('sha256',$dir.'/tampered')),'additional record cannot follow final dataset receipt');
 reject(fn()=>D::inspect($path,str_repeat('0',64)),'dataset requires its exact approved transfer digest');$bytes=file_get_contents($path);reject(fn()=>D::capture($db,$config->dbprefix,$path,true),'existing capture is never overwritten');check(file_get_contents($path)===$bytes,'existing capture survives rejected replacement');
 echo json_encode(['passed'=>count($checks),'tables'=>$r['tables'],'rows'=>$r['rows'],'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
}finally{foreach(['database.jsonl','tampered'] as $name)if(is_file($dir.'/'.$name))unlink($dir.'/'.$name);rmdir($dir);$db->close();}
