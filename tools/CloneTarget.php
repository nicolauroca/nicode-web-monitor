<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneArchive.php';require_once __DIR__.'/CloneStore.php';require_once __DIR__.'/CloneIdentity.php';require_once __DIR__.'/PrivateClone.php';

/** Private receiver. The installed adapter supplies local profiles, HTTPS transport and fresh consent. */
final class CloneTarget
{
    public function __construct(private CloneStore $store,private array $webRoots,private \Closure $profile,private \Closure $guard,private \Closure $fetch,private \Closure $passwordHash,private \Closure $rules) {}
    private function require(string $op):array {return $this->store->read('target',$op)??throw new \RuntimeException('clone_unavailable');}
    private function save(string $op,array $old,array $data):array {$data['updated_at']=time();return $this->store->save('target',$op,$data,$old['revision']);}
    private function check(string $op,array $data,string $phase,bool $active=true):void {
        if($this->store->stopped('target',$op))throw new \RuntimeException('clone_cancelled');($this->guard)($data,$phase);if($active)ClonePlan::active($data['binding'],time());
    }
    public static function profileHash(#[\SensitiveParameter] array $profile):string {return ClonePlan::hash($profile);}
    private function current(array $data):array {
        $profile=($this->profile)($data['binding']['slot']);if(!hash_equals($data['profile_hash'],self::profileHash($profile)))throw new \RuntimeException('clone_profile_changed');return $profile;
    }
    private function emptyDirectory(#[\SensitiveParameter] array $profile):void {
        CloneStore::privateRoot($profile['root'],$this->webRoots);if(scandir($profile['root'])!==['.','..'])throw new \RuntimeException('clone_destination_not_empty');
    }
    public function prepare(string $op,string $slot,array $source,string $targetSite,string $targetUrl,string $grantFingerprint):array {
        CloneStore::operation($op);$source=PrivateClone::source($source);$profile=($this->profile)($slot);$connection=CloneConfiguration::connect($profile['database']);
        try{$environment=ClonePlan::environment(['joomla'=>$source['environment']['joomla'],'php'=>PHP_VERSION,'database_family'=>str_contains($connection->server_info,'MariaDB')?'mariadb':'mysql','database_version'=>$connection->server_info,'prefix'=>$source['environment']['prefix'],'bits'=>PHP_INT_SIZE*8]);}finally{$connection->close();}
        $sourceEnvironment=ClonePlan::environment($source['environment']);if(!ClonePlan::compatible($sourceEnvironment,$environment)['allowed']||!preg_match('/^[a-f0-9]{64}$/D',$grantFingerprint))throw new \RuntimeException('clone_environment_changed');
        return $this->store->locked('target',$op,function()use($op,$slot,$source,$targetSite,$targetUrl,$grantFingerprint,$profile,$environment,$sourceEnvironment){
            $request=ClonePlan::hash(['slot'=>$slot,'source'=>$source,'target_site'=>$targetSite,'target_url'=>$targetUrl,'profile'=>self::profileHash($profile),'grant'=>$grantFingerprint]);$old=$this->store->read('target',$op);
            if($old){if(!hash_equals($old['data']['request'],$request))throw new \RuntimeException('clone_plan_changed');return $this->status($op);}
            $this->emptyDirectory($profile);$connection=CloneConfiguration::connect($profile['database']);try{CloneDatabase::preflight($connection);}finally{$connection->close();}
            $pair=sodium_crypto_box_keypair();$now=time();try{
                $binding=ClonePlan::binding(['operation'=>$op,'source_site'=>$source['site_id'],'target_site'=>$targetSite,'slot'=>$slot,'source_url'=>$source['url'],'target_url'=>$targetUrl,'receiver_key'=>base64_encode(sodium_crypto_box_publickey($pair)),'receiver_nonce'=>bin2hex(random_bytes(32)),'source_revision'=>$source['revision'],'target_revision'=>$profile['revision'],'issued_at'=>$now,'expires_at'=>$now+14400]);
                $password='Aa1!'.bin2hex(random_bytes(24));$identity=CloneIdentity::plan('nwm_clone_'.bin2hex(random_bytes(8)),'Administrador del clon',$profile['administrator_email'],($this->passwordHash)($password));
                $data=['binding'=>$binding,'source_environment'=>$sourceEnvironment,'environment'=>$environment,'profile_hash'=>self::profileHash($profile),'profile'=>$profile,'grant'=>$grantFingerprint,'request'=>$request,'state'=>'prepared','review_hash'=>'','attestation_token'=>bin2hex(random_bytes(32)),'receiver_keypair'=>base64_encode($pair),'owner_nonce'=>bin2hex(random_bytes(32)),'secret'=>bin2hex(random_bytes(32)),'identity'=>$identity,'local_password'=>$password,'created_at'=>$now,'updated_at'=>$now];
                $this->check($op,$data,'prepare');$this->store->save('target',$op,$data,0);sodium_memzero($password);return $this->status($op);
            }finally{sodium_memzero($pair);}
        });
    }
    public function attest(string $op,#[\SensitiveParameter] string $token):array {
        $d=$this->require($op)['data'];if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals($d['attestation_token'],$token))throw new \RuntimeException('clone_transfer_denied');$this->check($op,$d,'attest');$this->current($d);
        return ['binding'=>$d['binding'],'source_environment'=>$d['source_environment'],'environment'=>$d['environment']];
    }
    public function status(string $op):array {
        $d=$this->require($op)['data'];($this->guard)($d,'read');$state=$d['state'];if(in_array($state,['prepared','review'],true)&&$d['binding']['expires_at']<time())$state='expired';$out=['operation'=>$op,'state'=>$state,'binding'=>$d['binding'],'source_environment'=>$d['source_environment'],'environment'=>$d['environment'],'review_hash'=>$d['review_hash'],'stop_requested'=>$this->store->stopped('target',$op),'received_bytes'=>$d['received_bytes']??0,'total_bytes'=>$d['export']['bytes']??0,'summary'=>$d['summary']??null,'local_access_ready'=>$d['state']==='complete','error'=>$d['error']??''];
        $out['receiver_ready']=false;try{$this->check($op,$d,'attest');$this->current($d);$out['receiver_ready']=true;}catch(\Throwable){}
        $out['import_ready']=$d['state']==='review'&&$out['receiver_ready'];
        // This token reveals only the exact public attestation; it is not the receiver's private key.
        if($d['state']==='prepared'&&$d['binding']['expires_at']>=time()&&!$out['stop_requested'])$out['attestation_token']=$d['attestation_token'];return $out;
    }
    private static function export(array $value):array {
        $keys=['sha256','bytes','plain_sha256','plain_bytes','files','source_bytes','excluded','tables','rows','download_token'];if(array_diff(array_keys($value),$keys)||array_diff($keys,array_keys($value)))throw new \RuntimeException('clone_transfer_invalid');
        foreach(['sha256','plain_sha256','download_token'] as $key)if(!is_string($value[$key])||!preg_match('/^[a-f0-9]{64}$/D',$value[$key]))throw new \RuntimeException('clone_transfer_invalid');
        foreach(['bytes','plain_bytes','files','source_bytes','excluded','tables','rows'] as $key)if(!is_int($value[$key])||$value[$key]<0)throw new \RuntimeException('clone_transfer_invalid');if($value['bytes']<1||$value['bytes']>CloneCrypto::MAX_BYTES+1048576||$value['plain_bytes']<1||$value['plain_bytes']>CloneCrypto::MAX_BYTES||$value['source_bytes']>CloneFiles::MAX_BYTES||$value['files']>CloneFiles::MAX_ENTRIES||$value['tables']<1||$value['tables']>2000||$value['excluded']>CloneFiles::MAX_ENTRIES)throw new \RuntimeException('clone_transfer_invalid');return $value;
    }
    public function receive(string $op,array $export,bool $confirmed):array {
        if(!$confirmed)throw new \RuntimeException('clone_confirmation');$export=self::export($export);return $this->store->locked('target',$op,function()use($op,$export){$r=$this->require($op);$d=$r['data'];$this->check($op,$d,'receive');$this->current($d);
            if(isset($d['export'])){if($d['export']!==$export)throw new \RuntimeException('clone_plan_changed');return $this->status($op);}if($d['state']!=='prepared')throw new \RuntimeException('clone_plan_changed');$d['export']=$export;$d['state']='receiving';$d['next_chunk']=0;$d['received_bytes']=0;$d['next_at']=0;$this->save($op,$r,$d);return $this->status($op);
        });
    }
    private function transfer(string $op,array $r):array {
        $d=$r['data'];if(($d['next_at']??0)>time())return ['operation'=>$op,'state'=>'receiving'];$start=hrtime(true);
        try{for($turn=0;$turn<64&&hrtime(true)-$start<8000000000;$turn++){
            $this->check($op,$d,'receive');$this->current($d);$index=$d['next_chunk'];$reply=($this->fetch)($d['binding']['source_url'],$op,$d['export']['download_token'],$index);$expected=min(CloneCrypto::BLOCK,$d['export']['bytes']-$d['received_bytes']);
            if(!is_array($reply)||($reply['operation']??'')!==$op||($reply['binding']??'')!==ClonePlan::hash($d['binding'])||($reply['index']??null)!==$index||($reply['total']??null)!==$d['export']['bytes']||!is_string($reply['sha256']??null)||!is_string($reply['data']??null)||strlen($reply['data'])>349528)throw new \RuntimeException('clone_transfer_invalid');
            $bytes=base64_decode($reply['data'],true);if(!is_string($bytes)||base64_encode($bytes)!==$reply['data']||strlen($bytes)!==$expected||!hash_equals(hash('sha256',$bytes),$reply['sha256']))throw new \RuntimeException('clone_transfer_invalid');
            CloneFiles::requireSpace($this->store->directory('target',$op),$expected);$path=$this->store->artifact('target',$op,'chunk-'.$index);if(file_exists($path)||is_link($path)){
                clearstatcache(true,$path);$stat=lstat($path);if(!$stat||is_link($path)||($stat['mode']&0170000)!==0100000||$stat['nlink']!==1||filesize($path)!==$expected||!hash_equals($reply['sha256'],hash_file('sha256',$path)))throw new \RuntimeException('clone_transfer_invalid');
            }else{$out=fopen($path,'xb');if(!$out)throw new \RuntimeException('clone_transfer_invalid');try{if(!chmod($path,0600)||fwrite($out,$bytes)!==strlen($bytes)||!fflush($out)||!fsync($out))throw new \RuntimeException('clone_transfer_invalid');}finally{fclose($out);}}
            $d['next_chunk']++;$d['received_bytes']+=$expected;$d['next_at']=0;if($d['received_bytes']===$d['export']['bytes'])$d['state']='staging';$r=$this->save($op,$r,$d);if($d['state']==='staging')break;
        }}catch(\Throwable $e){
            if($this->store->stopped('target',$op))$d['state']='cancelled';elseif($e->getMessage()==='clone_transfer_invalid')$d['state']='quarantined';elseif(in_array($e->getMessage(),['clone_plan_expired','clone_not_allowed','clone_profile_changed'],true))$d['state']='revoked';else{$d['next_at']=time()+60;$d['transfer_failures']=($d['transfer_failures']??0)+1;}$d['error']=in_array($e->getMessage(),['clone_transfer_invalid','clone_storage_full'],true)?$e->getMessage():'clone_transfer_unavailable';$this->save($op,$r,$d);
        }
        return ['operation'=>$op,'state'=>$d['state']];
    }
    private function stage(string $op,array $r):array {
        $d=$r['data'];$this->check($op,$d,'receive');$profile=$this->current($d);$guard=fn()=>$this->check($op,$d,'receive');
        // All of these files are fixed private staging artifacts. No clone tree or DB has been touched.
        CloneFiles::requireSpace($this->store->directory('target',$op),$d['export']['bytes']+$d['export']['plain_bytes']+CloneDatabase::MAX_BYTES);foreach(['received.bin','archive.zip','database.jsonl'] as $name)$this->store->removeArtifact('target',$op,$name);$cipher=$this->store->artifact('target',$op,'received.bin');$out=fopen($cipher,'xb');if(!$out)throw new \RuntimeException('clone_transfer_invalid');
        try{if(!chmod($cipher,0600))throw new \RuntimeException('clone_transfer_invalid');for($i=0;$i<$d['next_chunk'];$i++){$guard();$path=$this->store->artifact('target',$op,'chunk-'.$i);$stat=lstat($path);if(!$stat||is_link($path)||($stat['mode']&0170000)!==0100000||$stat['nlink']!==1)throw new \RuntimeException('clone_transfer_invalid');$in=fopen($path,'rb');if(!$in)throw new \RuntimeException('clone_transfer_invalid');try{if(stream_copy_to_stream($in,$out,CloneCrypto::BLOCK+1)!==min(CloneCrypto::BLOCK,$d['export']['bytes']-$i*CloneCrypto::BLOCK))throw new \RuntimeException('clone_transfer_invalid');}finally{fclose($in);}}if(!fflush($out)||!fsync($out))throw new \RuntimeException('clone_transfer_invalid');}finally{fclose($out);}
        $archive=$this->store->artifact('target',$op,'archive.zip');$database=$this->store->artifact('target',$op,'database.jsonl');$pair=base64_decode($d['receiver_keypair'],true);if(!is_string($pair))throw new \RuntimeException('clone_transfer_invalid');try{$plain=CloneCrypto::decrypt($cipher,$archive,$pair,ClonePlan::hash($d['binding']),$d['export']['sha256'],CloneCrypto::MAX_BYTES,$guard);}finally{sodium_memzero($pair);}
        if($plain['sha256']!==$d['export']['plain_sha256']||$plain['bytes']!==$d['export']['plain_bytes'])throw new \RuntimeException('clone_transfer_invalid');$meta=CloneArchive::inspect($archive,$plain['sha256'],ClonePlan::hash($d['binding']));$manifest=CloneArchive::database($archive,$plain['sha256'],ClonePlan::hash($d['binding']),$database);
        if($meta['environment']!==$d['source_environment']||!ClonePlan::compatible($meta['environment'],$d['environment'])['allowed']||$meta['tree']['files']!==$d['export']['files']||$meta['tree']['bytes']!==$d['export']['source_bytes']||$meta['database']['tables']!==$d['export']['tables']||$meta['database']['rows']!==$d['export']['rows'])throw new \RuntimeException('clone_environment_changed');
        $this->emptyDirectory($profile);$connection=CloneConfiguration::connect($profile['database']);try{CloneDatabase::preflight($connection,$manifest);}finally{$connection->close();}$tree=CloneFiles::inspect($archive,$plain['sha256'],true);$reasons=[];foreach($tree['manifest']['excluded'] as $item)$reasons[$item['reason']]=($reasons[$item['reason']]??0)+1;
        if(count($tree['manifest']['excluded'])!==$d['export']['excluded'])throw new \RuntimeException('clone_transfer_invalid');$free=disk_free_space($profile['root']);if($free===false||$free<$meta['tree']['bytes']+67108864)throw new \RuntimeException('clone_storage_full');
        $d['metadata']=$meta;$d['configuration_php']=CloneConfiguration::render($profile['database'],$meta['environment']['prefix'],$profile['root'],$d['secret'],$meta['configuration']);$d['summary']=['files'=>$meta['tree']['files'],'source_bytes'=>$meta['tree']['bytes'],'tables'=>$meta['database']['tables'],'rows'=>$meta['database']['rows'],'excluded'=>count($tree['manifest']['excluded']),'exclusions'=>$reasons,'masked_users'=>true,'mail_disabled'=>true,'offline'=>true];$d['review_hash']=ClonePlan::hash(['binding'=>$d['binding'],'artifact'=>$d['export']['plain_sha256'],'profile'=>$d['profile_hash'],'summary'=>$d['summary']]);$this->check($op,$d,'receive');$d['state']='review';$this->save($op,$r,$d);return ['operation'=>$op,'state'=>'review'];
    }
    public function queue(string $op,string $review,bool $confirmed):array {
        if(!$confirmed)throw new \RuntimeException('clone_confirmation');return $this->store->locked('target',$op,function()use($op,$review){$r=$this->require($op);$d=$r['data'];if($d['review_hash']===''||!hash_equals($d['review_hash'],$review))throw new \RuntimeException('clone_plan_changed');if($d['state']!=='review')return $this->status($op);$this->check($op,$d,'import');$profile=$this->current($d);$this->emptyDirectory($profile);$connection=CloneConfiguration::connect($profile['database']);try{CloneDatabase::preflight($connection,CloneDatabase::inspect($this->store->artifact('target',$op,'database.jsonl'),$d['metadata']['database']['sha256']));}finally{$connection->close();}$d['state']='queued';$this->save($op,$r,$d);return $this->status($op);});
    }
    private function generated(array $data):array {return [['path'=>'configuration.php','bytes'=>strlen($data['configuration_php']),'sha256'=>hash('sha256',$data['configuration_php'])]];}
    private function verifyTree(string $op,array $data,bool $configured):void {CloneFiles::verify($this->store->artifact('target',$op,'archive.zip'),$data['profile']['root'],$data['export']['plain_sha256'],true,$configured?$this->generated($data):[]);}
    private function verifyDatabase(string $op,array $data):void {
        $connection=CloneConfiguration::connect($data['profile']['database']);try{CloneDatabase::verify($connection,$this->store->artifact('target',$op,'database.jsonl'),$data['metadata']['database']['sha256'],$op,$data['owner_nonce']);}finally{$connection->close();}
    }
    private function reconcile(string $op,array $r):array {
        $d=$r['data'];try{
            if($d['state']==='extracting'){$this->verifyTree($op,$d,false);$d['state']='extracted';}
            elseif($d['state']==='importing'){$this->verifyDatabase($op,$d);$d['state']='imported';}
            elseif(in_array($d['state'],['configuring','verifying'],true)){$this->verifyTree($op,$d,true);$this->verifyDatabase($op,$d);$connection=CloneConfiguration::connect($d['profile']['database']);try{$owner=CloneDatabase::requireOwner($connection,$op,$d['owner_nonce'],$d['metadata']['database']['sha256']);if((int)$owner['admin_id']<1||$owner['admin_plan']!==ClonePlan::hash($d['identity']))throw new \RuntimeException('clone_identity_changed');}finally{$connection->close();}$d['state']='complete';}
        }catch(\Throwable){$d['state']='quarantined';}$this->save($op,$r,$d);return ['operation'=>$op,'state'=>$d['state']];
    }
    /** One phase per CLI invocation; crash states are verified by reading instead of replaying writes. */
    public function run(string $op):array {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('clone_not_allowed');return $this->store->locked('target',$op,function()use($op){$r=$this->require($op);$d=$r['data'];
            if(in_array($d['state'],['extracting','importing','configuring','verifying'],true))return $this->reconcile($op,$r);
            if($d['state']==='receiving')return $this->transfer($op,$r);
            if(!in_array($d['state'],['staging','queued','extracted','imported'],true))return ['operation'=>$op,'state'=>$d['state']];
            try{
                if($d['state']==='staging')return $this->stage($op,$r);
                $this->check($op,$d,'import');$profile=$this->current($d);$last=0;$guard=function()use($op,$d,&$last){$now=hrtime(true);if($now-$last>=250000000){$this->check($op,$d,'import');$last=$now;}};
                $archive=$this->store->artifact('target',$op,'archive.zip');$database=$this->store->artifact('target',$op,'database.jsonl');
                if($d['state']==='queued'){$this->emptyDirectory($profile);$connection=CloneConfiguration::connect($profile['database']);try{CloneDatabase::preflight($connection,CloneDatabase::inspect($database,$d['metadata']['database']['sha256']));}finally{$connection->close();}$d['state']='extracting';$r=$this->save($op,$r,$d);CloneFiles::extract($archive,$profile['root'],$d['export']['plain_sha256'],true,true,$guard);$this->check($op,$d,'import');$d['state']='extracted';}
                elseif($d['state']==='extracted'){$this->verifyTree($op,$d,false);$d['state']='importing';$r=$this->save($op,$r,$d);$connection=CloneConfiguration::connect($profile['database']);try{CloneDatabase::import($connection,$database,$d['metadata']['database']['sha256'],$op,$d['owner_nonce'],true,$guard);}finally{$connection->close();}$d['state']='imported';}
                elseif($d['state']==='imported'){
                    $this->verifyTree($op,$d,false);$this->verifyDatabase($op,$d);$this->check($op,$d,'import');$d['state']='configuring';$r=$this->save($op,$r,$d);$connection=CloneConfiguration::connect($profile['database']);try{CloneIdentity::seed($connection,$d['metadata']['environment']['prefix'],$op,$d['owner_nonce'],$d['metadata']['database']['sha256'],$d['identity'],$this->rules,true);}finally{$connection->close();}$this->check($op,$d,'import');
                    foreach(['cache','tmp','logs','administrator/cache','administrator/logs'] as $dir){$path=$profile['root'].'/'.$dir;if(is_link($path)||(!is_dir($path)&&!mkdir($path,0700,true)))throw new \RuntimeException('clone_destination_changed');}
                    $file=$profile['root'].'/configuration.php';if(file_exists($file)||is_link($file))throw new \RuntimeException('clone_destination_changed');$out=fopen($file,'xb');if(!$out)throw new \RuntimeException('clone_destination_changed');try{if(!chmod($file,0600)||fwrite($out,$d['configuration_php'])!==strlen($d['configuration_php'])||!fflush($out)||!fsync($out))throw new \RuntimeException('clone_destination_changed');}finally{fclose($out);}$d['state']='verifying';
                }
                $this->save($op,$r,$d);return ['operation'=>$op,'state'=>$d['state']];
            }catch(\Throwable $e){$d=$this->require($op)['data'];$d['state']=in_array($d['state'],['staging','queued'],true)&&$this->store->stopped('target',$op)?'cancelled':'quarantined';$d['error']=isset(PrivateClone::ERRORS[$e->getMessage()])?$e->getMessage():'clone_unavailable';$r=$this->require($op);$this->save($op,$r,$d);return ['operation'=>$op,'state'=>$d['state']];}
        });
    }
    public function cancel(string $op):array {$r=$this->store->read('target',$op);if($r)($this->guard)($r['data'],'cancel');$this->store->requestStop('target',$op);return ['operation'=>$op,'stop_requested'=>true];}
    /** Local Root UI only. Never return this result through ControlEndpoint or a transfer response. */
    public function localAccess(string $op,bool $confirmed):array {
        if(!$confirmed)throw new \RuntimeException('clone_confirmation');$d=$this->require($op)['data'];($this->guard)($d,'local');if($d['state']!=='complete'||empty($d['local_password']))throw new \RuntimeException('clone_unavailable');return ['username'=>$d['identity']['username'],'password'=>$d['local_password'],'email'=>$d['identity']['email'],'root'=>$d['profile']['root']];
    }
}
