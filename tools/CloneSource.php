<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneArchive.php';
require_once __DIR__.'/CloneStore.php';
require_once __DIR__.'/CloneIdentity.php';
require_once __DIR__.'/PrivateClone.php';

/** Read-only source export. The installed adapter attests receivers and checks fresh local authority. */
final class CloneSource
{
    public function __construct(private CloneStore $store,private string $webRoot,private \Closure $database,private \Closure $environment,private \Closure $guard,private \Closure $rules,private array $runtime=[],private array $publicSettings=[]) {}
    private function save(string $op,array $old,array $data):array {return $this->store->save('source',$op,$data,$old['revision']);}
    private function require(string $op):array {return $this->store->read('source',$op)??throw new \RuntimeException('clone_unavailable');}
    private function check(string $op,array $data,string $phase):void {
        if($this->store->stopped('source',$op))throw new \RuntimeException('clone_cancelled');($this->guard)($data,$phase);ClonePlan::active($data['binding'],time());
    }
    /** $attestation comes from the approved receiver's verified HTTPS endpoint, never a relay-selected key. */
    public function prepare(array $attestation,string $grantFingerprint,#[\SensitiveParameter] string $receiverProof):array {
        $binding=ClonePlan::binding($attestation['binding']);$op=$binding['operation'];$source=ClonePlan::environment(($this->environment)());$target=ClonePlan::environment($attestation['environment']);
        if(!preg_match('/^[a-f0-9]{64}$/D',$receiverProof)||!preg_match('/^[a-f0-9]{64}$/D',$grantFingerprint)||$source!==($attestation['source_environment']??null)||!ClonePlan::compatible($source,$target)['allowed'])throw new \RuntimeException('clone_environment_changed');
        return $this->store->locked('source',$op,function()use($binding,$op,$source,$target,$grantFingerprint,$receiverProof){
            $request=ClonePlan::hash(['binding'=>$binding,'source'=>$source,'target'=>$target,'grant'=>$grantFingerprint]);$old=$this->store->read('source',$op);
            if($old){if(!hash_equals($request,$old['data']['request']))throw new \RuntimeException('clone_plan_changed');return $this->status($op);}
            $data=['binding'=>$binding,'source_environment'=>$source,'target_environment'=>$target,'grant'=>$grantFingerprint,'request'=>$request,'receiver_attestation_token'=>$receiverProof,'state'=>'prepared','review_hash'=>$request,'download_token'=>bin2hex(random_bytes(32)),'created_at'=>time(),'updated_at'=>time()];$this->check($op,$data,'prepare');$this->store->save('source',$op,$data,0);return $this->status($op);
        });
    }
    public function status(string $op):array {
        $r=$this->require($op);$d=$r['data'];($this->guard)($d,'read');$state=$d['state'];if(in_array($state,['prepared','exported'],true)&&$d['binding']['expires_at']<time())$state='expired';
        $out=['operation'=>$op,'state'=>$state,'binding'=>$d['binding'],'source_environment'=>$d['source_environment'],'target_environment'=>$d['target_environment'],'review_hash'=>$d['review_hash'],'stop_requested'=>$this->store->stopped('source',$op),'export'=>null,'capture_ready'=>false,'error'=>$d['error']??''];
        if($state==='prepared')try{$this->check($op,$d,'capture');$out['capture_ready']=true;}catch(\Throwable){}
        if($state==='exported'&&$d['binding']['expires_at']>=time()&&!$out['stop_requested'])try{$this->check($op,$d,'lease');$out['export']=$d['export']+['download_token'=>$d['download_token']];}catch(\Throwable){$out['state']='revoked';}return $out;
    }
    public function queue(string $op,string $review,bool $confirmed):array {
        if(!$confirmed)throw new \RuntimeException('clone_confirmation');return $this->store->locked('source',$op,function()use($op,$review){$r=$this->require($op);$d=$r['data'];if(!hash_equals($d['review_hash'],$review))throw new \RuntimeException('clone_plan_changed');if($d['state']!=='prepared')return $this->status($op);$this->check($op,$d,'capture');$d['state']='queued';$d['updated_at']=time();$this->save($op,$r,$d);return $this->status($op);});
    }
    public function cancel(string $op):array {
        $r=$this->store->read('source',$op);if($r)($this->guard)($r['data'],'cancel');$this->store->requestStop('source',$op);return ['operation'=>$op,'stop_requested'=>true];
    }
    /** Called under the installation's shared maintenance reservation by the trusted CLI adapter. */
    public function run(string $op):array {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('clone_not_allowed');return $this->store->locked('source',$op,function()use($op){
            $r=$this->require($op);$d=$r['data'];
            // A capture interrupted between artifacts cannot be represented as a consistent snapshot.
            if($d['state']==='capturing'){$d['state']='uncertain';$d['updated_at']=time();$this->save($op,$r,$d);return ['operation'=>$op,'state'=>'uncertain'];}
            if($d['state']!=='queued')return ['operation'=>$op,'state'=>$d['state']];
            try{$this->check($op,$d,'capture');}catch(\Throwable){$d['state']=$this->store->stopped('source',$op)?'cancelled':'revoked';$d['updated_at']=time();$this->save($op,$r,$d);return ['operation'=>$op,'state'=>$d['state']];}
            $d['state']='capturing';$d['updated_at']=time();$r=$this->save($op,$r,$d);$connection=null;
            try{
                $last=0;$guard=function()use($op,$d,&$last){$now=hrtime(true);if($now-$last>=250000000){$this->check($op,$d,'capture');CloneFiles::requireSpace($this->store->directory('source',$op),0);$last=$now;}};
                $connection=($this->database)();CloneIdentity::preflight($connection,$d['source_environment']['prefix'],$this->rules);$tree=$this->store->artifact('source',$op,'tree.zip');$database=$this->store->artifact('source',$op,'source.jsonl');$archive=$this->store->artifact('source',$op,'archive.zip');$cipher=$this->store->artifact('source',$op,'encrypted.bin');
                $files=CloneFiles::capture($this->webRoot,$tree,true,$this->runtime,$guard);$guard();$rows=CloneDatabase::capture($connection,$d['source_environment']['prefix'],$database,true,true,$guard);$this->check($op,$d,'capture');CloneFiles::verifySource($this->webRoot,CloneFiles::inspect($tree,$files['sha256'],false,$guard)['manifest'],$guard);$this->check($op,$d,'capture');
                if(ClonePlan::environment(($this->environment)())!==$d['source_environment'])throw new \RuntimeException('clone_environment_changed');
                CloneFiles::requireSpace(dirname($archive),filesize($tree)+filesize($database)+1048576);$bundle=CloneArchive::complete($tree,$files['sha256'],$database,$rows['sha256'],$archive,$d['binding'],$d['source_environment'],$this->publicSettings);$this->check($op,$d,'export');CloneFiles::requireSpace(dirname($cipher),$bundle['bytes']+1048576);$encrypted=CloneCrypto::encrypt($archive,$cipher,$d['binding']['receiver_key'],ClonePlan::hash($d['binding']),$guard);$this->check($op,$d,'export');
                $d['export']=['sha256'=>$encrypted['sha256'],'bytes'=>$encrypted['bytes'],'plain_sha256'=>$bundle['sha256'],'plain_bytes'=>$bundle['bytes'],'files'=>$files['files'],'source_bytes'=>$files['source_bytes'],'excluded'=>$files['excluded'],'tables'=>$rows['tables'],'rows'=>$rows['rows']];
                // Only ciphertext remains downloadable; plaintext artifacts are private and removed before success.
                foreach(['tree.zip','source.jsonl','archive.zip'] as $name)$this->store->removeArtifact('source',$op,$name);
                $d['state']='exported';$d['updated_at']=time();$this->save($op,$r,$d);return ['operation'=>$op,'state'=>'exported'];
            }catch(\Throwable $e){
                $d['state']=$this->store->stopped('source',$op)?'cancelled':'uncertain';$d['error']=isset(PrivateClone::ERRORS[$e->getMessage()])?$e->getMessage():'clone_unavailable';$d['updated_at']=time();$this->save($op,$r,$d);return ['operation'=>$op,'state'=>$d['state']];
            }finally{if($connection instanceof \mysqli)$connection->close();}
        });
    }
    /** The temporary token can read only this immutable ciphertext, never plaintext or another capability. */
    public function chunk(string $op,#[\SensitiveParameter] string $token,int $index):array {
        $r=$this->require($op);$d=$r['data'];if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals($d['download_token'],$token)||$d['state']!=='exported'||$index<0||$index>8193)throw new \RuntimeException('clone_transfer_denied');$this->check($op,$d,'lease');$file=$this->store->artifact('source',$op,'encrypted.bin');$offset=$index*CloneCrypto::BLOCK;
        clearstatcache(true,$file);$named=lstat($file);if(!$named||is_link($file)||($named['mode']&0170000)!==0100000||$named['nlink']!==1||$named['size']!==$d['export']['bytes']||$offset>=$named['size'])throw new \RuntimeException('clone_transfer_denied');$f=fopen($file,'rb');if(!$f)throw new \RuntimeException('clone_transfer_denied');
        try{$stat=fstat($f);if(!$stat||$stat['dev']!==$named['dev']||$stat['ino']!==$named['ino']||!flock($f,LOCK_SH|LOCK_NB)||fseek($f,$offset)!==0)throw new \RuntimeException('clone_transfer_denied');$bytes=fread($f,min(CloneCrypto::BLOCK,$named['size']-$offset));if(!is_string($bytes)||strlen($bytes)!==min(CloneCrypto::BLOCK,$named['size']-$offset))throw new \RuntimeException('clone_transfer_denied');$after=fstat($f);clearstatcache(true,$file);$current=lstat($file);foreach(['dev','ino','size','mtime','ctime','nlink'] as $key)if(!$after||!$current||$after[$key]!==$named[$key]||$current[$key]!==$named[$key])throw new \RuntimeException('clone_transfer_denied');return ['operation'=>$op,'binding'=>ClonePlan::hash($d['binding']),'index'=>$index,'total'=>$d['export']['bytes'],'sha256'=>hash('sha256',$bytes),'data'=>base64_encode($bytes)];}
        finally{flock($f,LOCK_UN);fclose($f);}
    }
}
