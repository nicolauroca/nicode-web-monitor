<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Access\Access;use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\PublicAddress;

/** Local Joomla authority and scheduling adapter. HTTP prepares/queues; trusted CLI performs the copy. */
final class NativeClone
{
    public function __construct(private DatabaseInterface $db,#[\SensitiveParameter] private string $secret,private ?string $capability=null,private ?string $authenticatedHash=null,private ?CloneTransferClient $transport=null) {}
    private function params(bool $enabled=true):array {return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'".($enabled?' AND enabled=1':''))->loadResult()??'{}',true,64,JSON_THROW_ON_ERROR);}
    private function roots():array {
        $roots=[JPATH_ROOT];$document=$_SERVER['DOCUMENT_ROOT']??'';if(is_string($document)&&$document!==''&&is_dir($document))$roots[]=realpath($document);return array_values(array_unique($roots));
    }
    private function store():CloneStore {
        $p=$this->params(false);$vault=new CredentialVault($this->secret);return new CloneStore((string)($p['clone_storage']??''),$this->roots(),$vault->seal(...),$vault->open(...));
    }
    private function root(int $id):void {Access::clearStatics();$user=new User($id);if($user->guest||$user->block||$user->requireReset||!$user->authorise('core.admin'))throw new \RuntimeException('clone_not_allowed');}
    private function locked(\Closure $callback):mixed {$key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('clone_busy');try{return $callback();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}}
    private function slotAvailable(string $slot,string $except=''):bool {
        $store=$this->store();foreach($store->operations('target') as $op){if($op===$except)continue;$data=$store->read('target',$op)['data'];if($data['binding']['slot']===$slot&&!in_array($data['state'],['complete','cancelled','revoked','reviewed'],true))return false;}return true;
    }
    private function grant(string $role,array $p):string {
        $cap=$role==='source'?'clonesource':'clonetarget';$field=CapabilityPolicy::get($cap)['hash'];$hash=$p[$field]??'';
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \RuntimeException('clone_not_allowed');
        foreach(['token_hash',...array_column(CapabilityPolicy::CAPABILITIES,'hash')] as $other)if($other!==$field&&($p[$other]??'')===$hash)throw new \RuntimeException('clone_not_allowed');
        if($this->authenticatedHash!==null&&($this->capability!==$cap||!hash_equals($this->authenticatedHash,$hash)))throw new \RuntimeException('clone_not_allowed');return $hash;
    }
    private function sourcePolicy(array $p):array {
        $policy=$p['clone_source_policy']??[];if(($policy['enabled']??false)!==true||!preg_match('/^[a-f0-9]{32}$/D',$policy['revision']??'')||!is_array($policy['targets']??null)||!$policy['targets'])throw new \RuntimeException('clone_not_allowed');$this->root((int)($policy['actor']??0));return $policy;
    }
    private function profile(string $slot):array {
        if(!preg_match('/^[a-f0-9]{32}$/D',$slot))throw new \RuntimeException('clone_profile_changed');$p=$this->params();$profile=$p['clone_profiles'][$slot]??null;
        if(!is_array($profile)||($profile['enabled']??false)!==true||!preg_match('/^[a-f0-9]{32}$/D',$profile['revision']??'')||!is_array($profile['source_urls']??null)||!$profile['source_urls'])throw new \RuntimeException('clone_profile_changed');$this->root((int)($profile['actor']??0));
        $profile['database']=json_decode((new CredentialVault($this->secret))->open('clone-profile:'.$slot,$profile['database']),true,16,JSON_THROW_ON_ERROR);$profile['database']=CloneConfiguration::database($profile['database']);return $profile;
    }
    private function url(array $p):string {$url=$p['clone_url']??'';if(!is_string($url)||PublicAddress::url($url)!==$url)throw new \RuntimeException('clone_not_allowed');return $url;}
    private function authority(string $role,array $data,string $phase):void {
        // Only methods called by the local Root UI use these phases. They are never transfer/control actions.
        if($this->capability===null&&in_array($phase,['cancel','local'],true))return;
        $p=$this->params();$grant=$this->grant($role,$p);$binding=$data['binding'];if(!hash_equals($grant,$data['grant'])||($p['site_id']??'')!==$binding[$role==='source'?'source_site':'target_site'])throw new \RuntimeException('clone_not_allowed');if(in_array($phase,['cancel','read'],true))return;if($this->url($p)!==$binding[$role==='source'?'source_url':'target_url'])throw new \RuntimeException('clone_not_allowed');
        if($role==='source'){
            $policy=$this->sourcePolicy($p);if($binding['source_revision']!==$policy['revision']||!in_array($binding['target_url'],$policy['targets'],true))throw new \RuntimeException('clone_not_allowed');
            if(in_array($phase,['capture','export'],true)){
                $this->root((int)($p['maintenance_runner']??0));if((int)($p['maintenance_window_until']??0)<time()||($p['writers_stopped']??false)!==true||($p['recovery_verified']??false)!==true||!Factory::getConfig()->get('offline')||empty($p['maintenance_storage']))throw new \RuntimeException('clone_window_required');new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT);
            }
            if($phase==='export'){
                $attestation=$binding['target_url']===$this->url($p)&&$binding['target_site']===($p['site_id']??'')?(new self($this->db,$this->secret))->transfer('attest',$binding['operation'],$data['receiver_attestation_token'],null):($this->transport??new CloneTransferClient())->read($binding['target_url'],$binding['target_site'],'attest',$binding['operation'],$data['receiver_attestation_token']);
                if(($attestation['binding']??null)!==$binding||($attestation['environment']??null)!==$data['target_environment']||($attestation['source_environment']??null)!==$data['source_environment'])throw new \RuntimeException('clone_plan_changed');
            }
        }else{$profile=$this->profile($binding['slot']);if($binding['target_revision']!==$profile['revision']||!in_array($binding['source_url'],$profile['source_urls'],true))throw new \RuntimeException('clone_not_allowed');}
    }
    private function environment():array {
        $this->db->connect();$connection=$this->db->getConnection();if(!$connection instanceof \mysqli)throw new \RuntimeException('clone_source_database_unsupported');return ClonePlan::environment(['joomla'=>(new \Joomla\CMS\Version())->getShortVersion(),'php'=>PHP_VERSION,'database_family'=>str_contains($connection->server_info,'MariaDB')?'mariadb':'mysql','database_version'=>$connection->server_info,'prefix'=>$this->db->getPrefix(),'bits'=>PHP_INT_SIZE*8]);
    }
    private function source():CloneSource {
        $config=Factory::getConfig();$settings=[];foreach(['sitename','MetaDesc','MetaKeys','sef','sef_suffix','unicodeslugs','offset','list_limit','feed_limit'] as $key){$v=$config->get($key);if($v===null)continue;if(in_array($key,['sef','sef_suffix','unicodeslugs'],true))$v=(bool)$v;elseif(in_array($key,['list_limit','feed_limit'],true))$v=(int)$v;$settings[$key]=$v;}
        $runtime=CloneFiles::configuredRuntime(JPATH_ROOT,[$config->get('cache_path'),$config->get('tmp_path'),$config->get('log_path')]);$configurationHash=hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php');
        return new CloneSource($this->store(),JPATH_ROOT,fn()=>CloneSourceConnection::open($config),fn()=>$this->environment(),function($d,$phase)use($configurationHash){$this->authority('source',$d,$phase);if(in_array($phase,['capture','export'],true)&&!hash_equals($configurationHash,hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php')))throw new \RuntimeException('clone_environment_changed');},static fn($r,$groups)=>(new \Joomla\CMS\Access\Rules($r))->allow('core.admin',$groups)===true,$runtime,$settings);
    }
    private function target():CloneTarget {
        $store=$this->store();return new CloneTarget($store,[...$this->roots(),(string)($this->params(false)['clone_storage']??'')],$this->profile(...),fn($d,$phase)=>$this->authority('target',$d,$phase),function($url,$op,$token,$index)use($store){$binding=$store->read('target',$op)['data']['binding'];$p=$this->params();if($url===$this->url($p)&&$binding['source_site']===($p['site_id']??''))return (new self($this->db,$this->secret))->transfer('chunk',$op,$token,$index);return ($this->transport??new CloneTransferClient())->read($url,$binding['source_site'],'chunk',$op,$token,$index);},\Joomla\CMS\User\UserHelper::hashPassword(...),static fn($r,$groups)=>(new \Joomla\CMS\Access\Rules($r))->allow('core.admin',$groups)===true);
    }
    public function options(string $role):array {
        $p=$this->params();$this->grant($role,$p);if($role==='source'){$policy=$this->sourcePolicy($p);return ['source'=>PrivateClone::source(['site_id'=>$p['site_id'],'url'=>$this->url($p),'revision'=>$policy['revision'],'environment'=>$this->environment()]),'targets'=>$policy['targets']];}
        $items=[];foreach(array_keys($p['clone_profiles']??[]) as $slot)try{$profile=$this->profile($slot);$available=$this->slotAvailable($slot)&&is_dir($profile['root'])&&!is_link($profile['root'])&&scandir($profile['root'])===['.','..'];$items[]=['id'=>$slot,'label'=>$profile['label'],'revision'=>$profile['revision'],'source_urls'=>$profile['source_urls'],'available'=>$available];}catch(\Throwable){}return ['items'=>$items,'site_id'=>$p['site_id'],'url'=>$this->url($p)];
    }
    public function handle(string $action,array $fields):array {
        $role=str_starts_with($action,'clone_source_')?'source':(str_starts_with($action,'clone_target_')?'target':throw new \RuntimeException('clone_not_allowed'));$p=$this->params();$grant=$this->grant($role,$p);$verb=substr($action,strlen('clone_'.$role.'_'));
        if($verb==='options')return $this->options($role);$op=PrivateClone::operation($fields['operation']);
        if($verb==='cancel'){$r=$this->store()->read($role,$op);if($r)$this->authority($role,$r['data'],'cancel');$this->stop($role,$op);return ['operation'=>$op,'stop_requested'=>true];}
        if($role==='source'){
            if($verb==='prepare'){
                $policy=$this->sourcePolicy($p);$url=PublicAddress::url($fields['target_url']);if($url!==$fields['target_url']||!in_array($url,$policy['targets'],true))throw new \RuntimeException('clone_not_allowed');
                $attestation=$url===$this->url($p)&&$fields['target_site']===($p['site_id']??'')?(new self($this->db,$this->secret))->transfer('attest',$op,$fields['attestation_token'],null):($this->transport??new CloneTransferClient())->read($url,$fields['target_site'],'attest',$op,$fields['attestation_token']);
                $binding=ClonePlan::binding($attestation['binding']);if($binding['operation']!==$op||$binding['target_url']!==$url||$binding['target_site']!==$fields['target_site'])throw new \RuntimeException('clone_plan_changed');return $this->source()->prepare($attestation,$grant,$fields['attestation_token']);
            }
            return match($verb){'status'=>$this->source()->status($op),'queue'=>$this->source()->queue($op,$fields['review_hash'],true),'cancel'=>$this->source()->cancel($op),default=>throw new \RuntimeException('clone_not_allowed')};
        }
        if($verb==='prepare')return $this->locked(function()use($op,$fields,$p,$grant){if(!$this->slotAvailable($fields['slot'],$op))throw new \RuntimeException('clone_busy');return $this->target()->prepare($op,$fields['slot'],PrivateClone::source($fields['source']),$p['site_id'],$this->url($p),$grant);});
        return match($verb){'status'=>$this->target()->status($op),'receive'=>$this->target()->receive($op,$fields['export'],true),'queue'=>$this->target()->queue($op,$fields['review_hash'],true),'cancel'=>$this->target()->cancel($op),default=>throw new \RuntimeException('clone_not_allowed')};
    }
    public function transfer(string $action,string $op,#[\SensitiveParameter] string $token,?int $index):array {return match($action){'attest'=>$this->target()->attest($op,$token),'chunk'=>$this->source()->chunk($op,$token,$index),default=>throw new \RuntimeException('clone_transfer_denied')};}
    public function run(string $role,string $op):array {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('clone_not_allowed');$store=$this->store();$d=$store->read($role,$op)['data']??throw new \RuntimeException('clone_unavailable');
        $p=$this->params();if(!empty($p['maintenance_storage'])&&in_array($d['state'],['complete','exported','cancelled','revoked','reviewed'],true)){$gate=new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT);$owner='clone_'.$role.':'.$op;if($gate->currentOwner()===$owner)$gate->run($owner,fn()=>['status'=>'complete']);}
        if($role==='target'&&!in_array($d['state'],['queued','extracting','extracted','importing','imported','configuring','verifying','quarantined'],true))return $this->target()->run($op);
        if($role==='source'&&!in_array($d['state'],['queued','capturing','uncertain'],true))return ['operation'=>$op,'state'=>$d['state']];
        $p=$this->params();if(empty($p['maintenance_storage']))throw new \RuntimeException('clone_window_required');$gate=new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT);$owner='clone_'.$role.':'.$op;
        if($gate->currentOwner()!==null&&$gate->currentOwner()!==$owner)return ['operation'=>$op,'state'=>'waiting'];
        $result=$gate->run($owner,function()use($role,$op){$result=$role==='source'?$this->source()->run($op):$this->target()->run($op);return ['status'=>in_array($result['state'],['complete','exported','cancelled','revoked','reviewed'],true)?'complete':'pending']+$result;});unset($result['status']);return $result;
    }
    public function tick():array {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('clone_not_allowed');$p=$this->params();if(empty($p['clone_storage']))return ['state'=>'idle'];$this->prune();$store=$this->store();$jobs=[];
        foreach(['source','target'] as $role)foreach($store->operations($role) as $op){$r=$store->read($role,$op);if(in_array($r['data']['state'],['queued','capturing','uncertain','receiving','staging','extracting','extracted','importing','imported','configuring','verifying'],true))$jobs[]=['role'=>$role,'op'=>$op,'updated'=>$r['data']['updated_at']];}
        usort($jobs,static fn($a,$b)=>$a['updated']<=>$b['updated']);$owner=!empty($p['maintenance_storage'])?(new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner():null;
        if($owner&&preg_match('/^clone_(source|target):(clone-[a-f0-9]{32})$/D',$owner,$m))return $this->run($m[1],$m[2]);foreach($jobs as $job){$r=$this->run($job['role'],$job['op']);if($r['state']!=='waiting')return $r;}return ['state'=>'idle'];
    }
    private function prune():void {
        $p=$this->params();$store=$this->store();$owner=!empty($p['maintenance_storage'])?(new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner():null;
        foreach(['source','target'] as $role)foreach($store->operations($role) as $op){
            if($owner==='clone_'.$role.':'.$op)continue;
            try{$r=$store->read($role,$op);$d=$r['data'];$expiredExport=$role==='source'&&$d['state']==='exported'&&$d['binding']['expires_at']<time();$closed=in_array($d['state'],['complete','cancelled','revoked','reviewed','expired'],true);if(!$expiredExport&&(!$closed||$d['updated_at']>time()-604800))continue;
                $result=$store->pruneArtifacts($role,$op);if($result['remaining']===0&&$d['updated_at']<time()-2592000&&($role!=='target'||empty($d['local_password'])))$store->retire($role,$op,$r['revision']);
                if($result['removed']>0)return;
            }catch(\Throwable){/* Preserve unreadable/foreign private state. Cleanup never replaces a recovery decision. */}
        }
    }
    private function permitLocal():void {$this->root((int)Factory::getApplication()->getIdentity()->id);}
    /** Metadata for the authenticated local owner, including after withdrawing Central's permission. */
    public function localRecords():array {
        $this->permitLocal();$p=$this->params(false);if(empty($p['clone_storage']))return [];$store=$this->store();$items=[];
        foreach(['source','target'] as $role)foreach($store->operations($role) as $op){$r=$store->read($role,$op);$d=$r['data'];$items[]=['operation'=>$op,'role'=>$role,'state'=>$d['state'],'created_at'=>$d['created_at'],'updated_at'=>$d['updated_at'],'profile_label'=>$d['profile']['label']??'','source_url'=>$d['binding']['source_url'],'target_url'=>$d['binding']['target_url'],'summary'=>$d['summary']??null,'stop_requested'=>$store->stopped($role,$op),'access_available'=>$role==='target'&&!empty($d['local_password'])];}
        usort($items,static fn($a,$b)=>$b['updated_at']<=>$a['updated_at']);return $items;
    }
    public function cancelLocal(string $role,string $op,bool $confirmed):void {
        $this->permitLocal();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$this->stop($role,$op);
    }
    private function stop(string $role,string $op):void {
        if(!in_array($role,['source','target'],true))throw new \RuntimeException('clone_plan_invalid');$store=$this->store();$store->requestStop($role,$op);
        // Never wait on an executing job. Its guard observes the durable stop between bounded steps.
        try{$store->locked($role,$op,function()use($store,$role,$op){$r=$store->read($role,$op);if(!$r)return;$d=$r['data'];if(in_array($d['state'],['prepared','queued','receiving','staging','review'],true)||($role==='source'&&$d['state']==='exported')){$d['state']='cancelled';$d['updated_at']=time();$store->save($role,$op,$d,$r['revision']);}});}catch(\Throwable $e){if($e->getMessage()!=='clone_busy')throw $e;}
    }
    public function localReview(string $role,string $op):array {
        $this->permitLocal();$r=$this->store()->read($role,$op)??throw new \RuntimeException('clone_unavailable');$d=$r['data'];if(!in_array($d['state'],['uncertain','quarantined'],true))throw new \RuntimeException('clone_plan_changed');$observation=['state'=>$d['state'],'role'=>$role,'revision'=>$r['revision'],'private_root'=>'','database'=>'','objects'=>0,'owned'=>false];
        if($role==='target'){
            $profile=$d['profile'];$observation['private_root']=CloneStore::privateRoot($profile['root'],$this->roots());$names=scandir($profile['root']);if(!$names||count($names)>4096)throw new \RuntimeException('clone_limit');$observation['directory_entries']=hash('sha256',json_encode($names,JSON_THROW_ON_ERROR));$connection=CloneConfiguration::connect($profile['database']);
            try{$account=CloneDatabase::targetAccount($connection);$objects=$connection->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM);if(count($objects)>2001)throw new \RuntimeException('clone_limit');$observation['database']=$account['database'];$observation['objects']=count($objects);$observation['object_hash']=ClonePlan::hash($objects);if($objects){if(!isset($d['metadata']['database']['sha256']))throw new \RuntimeException('clone_destination_changed');CloneDatabase::requireOwner($connection,$op,$d['owner_nonce'],$d['metadata']['database']['sha256']);$observation['owned']=true;}}
            finally{$connection->close();}
        }
        return ['operation'=>$op,'role'=>$role,'state'=>$d['state'],'observation'=>$observation,'hash'=>ClonePlan::hash(['operation'=>$op,'observation'=>$observation])];
    }
    /** Close only after a local review. Leave the private clone/DB intact; never claim success or roll back. */
    public function resolveLocal(string $role,string $op,string $hash,bool $confirmed):void {
        $this->permitLocal();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$store=$this->store();$store->locked($role,$op,function()use($store,$role,$op,$hash){$review=$this->localReview($role,$op);if(!hash_equals($review['hash'],$hash))throw new \RuntimeException('clone_plan_changed');$r=$store->read($role,$op);$d=$r['data'];$d['state']='reviewed';$d['updated_at']=time();$d['closed_by']=(int)Factory::getApplication()->getIdentity()->id;$d['closed_observation']=$review['observation'];$store->save($role,$op,$d,$r['revision']);});
        $p=$this->params(false);if(!empty($p['maintenance_storage'])){$gate=new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT);$owner='clone_'.$role.':'.$op;if($gate->currentOwner()===$owner)$gate->run($owner,fn()=>['status'=>'complete']);}
    }
    public function localAccess(string $op,bool $confirmed):array {$this->permitLocal();return $this->target()->localAccess($op,$confirmed);}
    public function retireLocalAccess(string $op,bool $confirmed):void {
        $this->permitLocal();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$store=$this->store();$store->locked('target',$op,function()use($store,$op){$r=$store->read('target',$op)??throw new \RuntimeException('clone_unavailable');$d=$r['data'];if($d['state']!=='complete')throw new \RuntimeException('clone_plan_changed');$d['local_password']='';$d['receiver_keypair']='';$d['attestation_token']='';if(isset($d['export']['download_token']))$d['export']['download_token']='';$d['access_retired_at']=time();$d['updated_at']=time();$store->save('target',$op,$d,$r['revision']);});
    }
    /** Used before disabling/removing either owner. Unknown/corrupt state fails closed. */
    public function assertRetirable(bool $updating=false):void {
        $p=$this->params(false);if(empty($p['clone_storage']))return;$store=$this->store();foreach(['source','target'] as $role)foreach($store->operations($role) as $op){$d=$store->read($role,$op)['data'];if(!in_array($d['state'],['complete','exported','cancelled','revoked','reviewed'],true)||($updating&&$d['state']==='exported'&&$d['binding']['expires_at']>=time()))throw new \RuntimeException('clone_busy');}
    }
}
