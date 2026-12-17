<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Local owner chooses roots; HTTP prepares only. CLI replaces once and verifies later. */
final class NativeRemoteFiles
{
    public function __construct(private DatabaseInterface $db,#[\SensitiveParameter] private string $secret,private ?string $capability=null,private ?string $authenticatedHash=null){}
    private function params():array {
        return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);
    }
    private function authority(array $p):void {
        if($this->authenticatedHash===null)return;
        if(!in_array($this->capability,['files','filemanage'],true)||!preg_match('/^[a-f0-9]{64}$/D',$this->authenticatedHash)||!hash_equals($this->authenticatedHash,(string)($p[CapabilityPolicy::get($this->capability)['hash']]??'')))throw new \RuntimeException('files_not_allowed');
    }
    public function catalogue():array {
        $roots=[];
        foreach($this->db->setQuery("SELECT element,name FROM #__extensions WHERE type='template' AND client_id=0 ORDER BY name",0,201)->loadAssocList() as $row){
            try{$path=RemoteFiles::root('templates/'.$row['element']);RemoteFiles::resolve(JPATH_ROOT,$path,true);$roots[$path]=['root'=>$path,'label'=>$row['name'],'kind'=>'template'];}catch(\Throwable){}
        }
        foreach(@scandir(JPATH_ROOT.'/media')?:[] as $name){
            try{$path=RemoteFiles::root('media/'.$name);RemoteFiles::resolve(JPATH_ROOT,$path,true);$roots[$path]=['root'=>$path,'label'=>$name,'kind'=>'media'];}catch(\Throwable){}
            if(count($roots)>200)throw new \RuntimeException('files_busy');
        }
        ksort($roots);return array_values($roots);
    }
    public function policy(bool $write=false):array {
        Access::clearStatics();$p=$this->params();$this->authority($p);$c=$p['files_policy']??[];$owner=new User((int)($c['actor']??0));
        if($owner->guest||$owner->block||$owner->requireReset||!$owner->authorise('core.admin')||!preg_match('/^[a-f0-9]{32}$/D',$c['revision']??'')||!is_array($c['roots']??null)||!$c['roots'])throw new \RuntimeException('files_not_allowed');
        if($write&&(($c['write']??false)!==true||!preg_match('/^[a-f0-9]{64}$/D',$p['file_manage_token_hash']??'')||($this->authenticatedHash!==null&&$this->capability!=='filemanage')))throw new \RuntimeException('files_not_allowed');return $c;
    }
    private function window():array {
        $p=$this->params();$owner=new User((int)($p['maintenance_runner']??0));
        if((int)($p['maintenance_window_until']??0)<time()||($p['writers_stopped']??false)!==true||($p['recovery_verified']??false)!==true||!Factory::getConfig()->get('offline')||$owner->guest||$owner->block||$owner->requireReset||!$owner->authorise('core.admin')||empty($p['maintenance_storage']))throw new \RuntimeException('files_window');
        new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT);return $p;
    }
    private function location(string $root,string $path,array $c,bool $directory=false):string {
        RemoteFiles::root($root);RemoteFiles::path($path,$directory);
        if(!in_array($root,$c['roots'],true)||!in_array($root,array_column($this->catalogue(),'root'),true))throw new \RuntimeException('files_not_allowed');
        if(!$directory)RemoteFiles::extension($path,(bool)($c['php']??false));
        return $root.($path!==''?'/'.$path:'');
    }
    public function roots():array {
        $c=$this->policy();return ['items'=>array_values(array_filter($this->catalogue(),fn($r)=>in_array($r['root'],$c['roots'],true))),'write'=>(bool)$c['write'],'php'=>(bool)$c['php'],'revision'=>$c['revision']];
    }
    public function listing(string $root,string $path,int $page):array {
        if($page<1||$page>10000)throw new \InvalidArgumentException('files_invalid');$c=$this->policy();$relative=$this->location($root,$path,$c,true);$dir=RemoteFiles::resolve(JPATH_ROOT,$relative,true);$names=@scandir($dir);if(!$names||count($names)>10002)throw new \RuntimeException('files_busy');$items=[];
        foreach($names as $name){try{$child=($path!==''?$path.'/':'').$name;RemoteFiles::path($child);if(is_link($dir.'/'.$name))continue;$directory=is_dir($dir.'/'.$name);$rel=$this->location($root,$child,$c,$directory);$resolved=RemoteFiles::resolve(JPATH_ROOT,$rel,$directory);if(!$directory){$s=lstat($resolved);if(!$s||$s['nlink']!==1||$s['size']>RemoteFiles::MAX_BYTES)continue;}$items[]=['name'=>$name,'path'=>$child,'directory'=>$directory,'bytes'=>$directory?null:filesize($resolved)];}catch(\Throwable){}}
        usort($items,static fn($a,$b)=>($b['directory']<=>$a['directory'])?:strcmp($a['name'],$b['name']));return ['root'=>$root,'path'=>$path,'items'=>array_slice($items,($page-1)*25,25),'page'=>$page,'pages'=>max(1,(int)ceil(count($items)/25)),'total'=>count($items),'write'=>(bool)$c['write']];
    }
    public function read(string $root,string $path):array {
        $c=$this->policy();$file=RemoteFiles::read(JPATH_ROOT,$this->location($root,$path,$c));if($c!==$this->policy())throw new \RuntimeException('files_changed');unset($file['stamp']);return ['root'=>$root,'path'=>$path,'write'=>(bool)$c['write'],'php'=>(bool)$c['php'],'revision'=>$c['revision']]+$file;
    }
    private function locked(\Closure $callback):mixed {
        $key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('files_busy');try{return $callback();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    private function row(string $op):?array {RemoteFiles::operation($op);return $this->db->setQuery('SELECT * FROM #__nwm_connector_file_operations WHERE operation='.$this->db->quote($op))->loadAssoc()?:null;}
    private function plan(array $row):?array {return $row['sealed_plan']===''?null:json_decode((new CredentialVault($this->secret))->open('files:'.$row['operation'],$row['sealed_plan']),true,32,JSON_THROW_ON_ERROR);}
    private function state(string $op,string $state):void {$this->db->setQuery('UPDATE #__nwm_connector_file_operations SET state='.$this->db->quote($state).',updated_at='.time().' WHERE operation='.$this->db->quote($op))->execute();}
    private function prune():void {
        $p=$this->params();$keep='';if(!empty($p['maintenance_storage'])){$owner=(new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner()??'';if(str_starts_with($owner,'files:'))$keep=' AND operation<>'.$this->db->quote(substr($owner,6));}
        $where='updated_at<'.(time()-2592000)." AND (state IN ('complete','cancelled','revoked','reviewed') OR (state='prepared' AND expires_at<".time().'))'.$keep;
        foreach($this->db->setQuery('SELECT * FROM #__nwm_connector_file_operations WHERE '.$where,0,250)->loadAssocList() as $r){
            // A hard crash before replacement may leave its private staging file. Only a tracked
            // operation's exact private filename is eligible; never enumerate or delete web paths.
            $plan=$this->plan($r);if($plan&&!empty($plan['gate'])&&is_dir($plan['gate'])){
                new MaintenanceGate($plan['gate'],JPATH_ROOT);$stage=$plan['gate'].'/file-stage-'.RemoteFiles::operation($r['operation']);clearstatcache(true,$stage);
                if(file_exists($stage)||is_link($stage)){if(is_link($stage)||!is_file($stage)||lstat($stage)['nlink']!==1)continue;if(!unlink($stage))continue;}
            }
            $this->db->setQuery('DELETE FROM #__nwm_connector_file_operations WHERE operation='.$this->db->quote($r['operation']))->execute();
        }
    }
    public function status(string $op):array {
        $this->authority($this->params());$row=$this->row($op);$out=['operation'=>$op,'state'=>'unknown','plan'=>null,'review_hash'=>'','expires_at'=>0];if(!$row)return $out;$out['state']=$row['state']==='prepared'&&(int)$row['expires_at']<time()?'expired':$row['state'];$out['expires_at']=(int)$row['expires_at'];$plan=$this->plan($row);
        if($plan)try{$c=$this->policy(true);if(hash_equals($plan['policy'],RemoteFiles::hash($c))&&hash_equals($plan['grant'],(string)($this->params()['file_manage_token_hash']??''))){$out['plan']=array_intersect_key($plan,array_flip(['root','path','before','after','before_hash','after_hash','intent','restores']));$out['review_hash']=$row['review_hash'];}}catch(\Throwable){}return $out;
    }
    public function prepare(string $op,string $root,string $path,string $before,#[\SensitiveParameter] string $text,string $restores=''):array {
        RemoteFiles::operation($op);RemoteFiles::digest($before);if($restores!=='')RemoteFiles::operation($restores);
        return $this->locked(function()use($op,$root,$path,$before,$text,$restores){
            $c=$this->policy(true);$p=$this->window();$relative=$this->location($root,$path,$c);$ext=RemoteFiles::extension($path,(bool)$c['php']);RemoteFiles::text($text,$ext);
            $intent=['root'=>$root,'path'=>$path,'before_hash'=>$before,'after_hash'=>hash('sha256',$text),'restores'=>$restores];$input=RemoteFiles::hash($intent);$old=$this->row($op);
            if($old){if($old['state']!=='cancelled'&&!hash_equals($old['request_hash'],$input))throw new \RuntimeException('files_changed');return $this->status($op);}
            $this->prune();if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_file_operations')->loadResult()>=250||(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE created_at>'.(time()-3600))->loadResult()>=20)throw new \RuntimeException('files_busy');
            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE file_key='.$this->db->quote(hash('sha256',$relative))." AND state NOT IN ('complete','cancelled','revoked','reviewed') AND (state<>'prepared' OR expires_at>=".time().')')->loadResult())throw new \RuntimeException('files_busy');
            $current=RemoteFiles::read(JPATH_ROOT,$relative);if(!hash_equals($before,$current['sha256']))throw new \RuntimeException('files_changed');if(hash_equals($before,$intent['after_hash']))throw new \RuntimeException('files_unchanged');
            if($restores!==''){$prior=$this->row($restores);$backup=$prior?$this->plan($prior):null;if(!$prior||$prior['state']!=='complete'||!$backup||$backup['policy']!==RemoteFiles::hash($c)||$backup['grant']!==$p['file_manage_token_hash']||$backup['root']!==$root||$backup['path']!==$path||$backup['after_hash']!==$before||$backup['before']!==$text)throw new \RuntimeException('files_restore_changed');}
            $plan=$intent+['before'=>$current['text'],'after'=>$text,'stamp'=>$current['stamp'],'policy'=>RemoteFiles::hash($c),'grant'=>$p['file_manage_token_hash'],'intent'=>$restores===''?'edit':'restore','window'=>(int)$p['maintenance_window_until'],'runner'=>(int)$p['maintenance_runner'],'gate'=>$p['maintenance_storage']];
            $until=min(time()+600,(int)$p['maintenance_window_until']);$review=RemoteFiles::hash(['operation'=>$op,'plan'=>$plan,'until'=>$until]);$row=(object)['operation'=>$op,'file_key'=>hash('sha256',$relative),'state'=>'prepared','request_hash'=>$input,'review_hash'=>$review,'sealed_plan'=>(new CredentialVault($this->secret))->seal('files:'.$op,json_encode($plan,JSON_THROW_ON_ERROR)),'expires_at'=>$until,'created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_connector_file_operations',$row);return $this->status($op);
        });
    }
    public function restore(string $op,string $prior):array {
        $c=$this->policy(true);$row=$this->row($prior);$p=$row?$this->plan($row):null;if(!$p||$row['state']!=='complete'||$p['policy']!==RemoteFiles::hash($c)||$p['grant']!==($this->params()['file_manage_token_hash']??''))throw new \RuntimeException('files_restore_changed');return $this->prepare($op,$p['root'],$p['path'],$p['after_hash'],$p['before'],$prior);
    }
    private function preflight(array $row):array {
        $c=$this->policy(true);$settings=$this->window();$p=$this->plan($row);
        if(!$p||(int)$row['expires_at']<time()||$p['policy']!==RemoteFiles::hash($c)||$p['grant']!==($settings['file_manage_token_hash']??'')||$p['window']!==(int)$settings['maintenance_window_until']||$p['runner']!==(int)$settings['maintenance_runner']||$p['gate']!==$settings['maintenance_storage'])throw new \RuntimeException('files_changed');
        $relative=$this->location($p['root'],$p['path'],$c);$current=RemoteFiles::read(JPATH_ROOT,$relative);if($current['sha256']!==$p['before_hash']||$current['stamp']!==$p['stamp'])throw new \RuntimeException('files_changed');RemoteFiles::text($p['after'],RemoteFiles::extension($p['path'],(bool)$c['php']));return $p;
    }
    public function queue(string $op,string $review):array {
        return $this->locked(function()use($op,$review){$r=$this->row($op);if(!$r||!hash_equals($r['review_hash'],$review))throw new \RuntimeException('files_confirmation');if($r['state']!=='prepared')return $this->status($op);$this->preflight($r);$this->state($op,'queued');return $this->status($op);});
    }
    public function cancel(string $op):array {
        return $this->locked(function()use($op){$this->authority($this->params());$r=$this->row($op);if(!$r){$this->prune();if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_file_operations')->loadResult()>=250)throw new \RuntimeException('files_busy');$r=(object)['operation'=>$op,'state'=>'cancelled','sealed_plan'=>'','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_connector_file_operations',$r);}elseif(in_array($r['state'],['prepared','queued'],true))$this->state($op,'cancelled');return $this->status($op);});
    }
    public function run():array {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('files_not_allowed');
        return $this->locked(function(){
            $this->prune();$settings=$this->params();$gate=!empty($settings['maintenance_storage'])?new MaintenanceGate($settings['maintenance_storage'],JPATH_ROOT):null;
            if(!$gate)return ['state'=>'idle'];$owner=$gate->currentOwner();
            if($owner&&str_starts_with($owner,'files:')){$prior=$this->row(substr($owner,6));if($prior&&in_array($prior['state'],['complete','reviewed','revoked','cancelled'],true))$gate->run($owner,fn()=>['status'=>'complete']);}
            $r=$this->db->setQuery("SELECT * FROM #__nwm_connector_file_operations WHERE state IN ('queued','executing','verifying') ORDER BY updated_at,operation",0,1)->loadAssoc();if(!$r)return ['state'=>'idle'];$owner='files:'.$r['operation'];if($gate->currentOwner()!==null&&$gate->currentOwner()!==$owner)return ['state'=>'waiting'];
            $result=$gate->run($owner,function()use($r){$out=$this->runOne($r);return ['status'=>in_array($out['state'],['complete','revoked','cancelled'],true)?'complete':'pending']+$out;});unset($result['status']);return $result;
        });
    }
    private function runOne(array $r):array {
        $op=$r['operation'];if($r['state']==='executing'){$this->state($op,'uncertain');return ['state'=>'uncertain','operation'=>$op];}
        if($r['state']==='verifying'){
            $p=$this->plan($r);$good=false;try{$now=RemoteFiles::read(JPATH_ROOT,$p['root'].'/'.$p['path']);$good=$now['sha256']===$p['after_hash']&&($now['stamp']['mode']&0777)===($p['stamp']['mode']&0777)&&$now['stamp']['uid']===$p['stamp']['uid']&&$now['stamp']['gid']===$p['stamp']['gid'];}catch(\Throwable){}
            $state=$good?'complete':'uncertain';$this->state($op,$state);return ['state'=>$state,'operation'=>$op];
        }
        try{$p=$this->preflight($r);}catch(\Throwable){$this->state($op,'revoked');return ['state'=>'revoked','operation'=>$op];}
        $relative=$p['root'].'/'.$p['path'];$target=RemoteFiles::resolve(JPATH_ROOT,$relative);$stage=$p['gate'].'/file-stage-'.$op;$handle=null;$stageOwned=false;
        try{
            // Staging stays outside the web root and on the target filesystem.
            // A cross-filesystem PHP rename can copy/unlink; that is not an accepted replacement.
            $parent=stat($p['gate']);$targetStat=lstat($target);
            if($parent['dev']!==$targetStat['dev']||(PHP_OS_FAMILY==='Windows'&&strtolower(substr(realpath($p['gate']),0,2))!==strtolower(substr($target,0,2))))throw new \RuntimeException('files_window');
            if(is_link($stage))throw new \RuntimeException('files_changed');
            $handle=fopen($stage,'xb');if(!$handle)throw new \RuntimeException('files_changed');$stageOwned=true;
            // Preserve ownership and permissions; do not silently broaden access or replace a hardlink.
            $stageStat=fstat($handle);if($stageStat['uid']!==$p['stamp']['uid']||$stageStat['gid']!==$p['stamp']['gid']||!chmod($stage,$p['stamp']['mode']&0777))throw new \RuntimeException('files_changed');
            if(fwrite($handle,$p['after'])!==strlen($p['after'])||!fflush($handle)||!fsync($handle))throw new \RuntimeException('files_changed');fclose($handle);$handle=null;
            $this->preflight($r);$this->state($op,'executing'); // Persist before the only replacement. Never replay after a crash.
            if(!rename($stage,$target))throw new \RuntimeException('files_unavailable');
            if(function_exists('opcache_invalidate'))opcache_invalidate($target,true);
            $this->state($op,'verifying');return ['state'=>'verifying','operation'=>$op];
        }catch(\Throwable){$current=$this->row($op);$state=$current['state']==='executing'?'uncertain':'revoked';$this->state($op,$state);return ['state'=>$state,'operation'=>$op];}
        finally{if(is_resource($handle))fclose($handle);if($stageOwned&&is_file($stage)&&!is_link($stage))unlink($stage);}
    }
    public function pending():array {return $this->db->setQuery("SELECT operation,state,updated_at FROM #__nwm_connector_file_operations WHERE state NOT IN ('complete','cancelled','revoked','reviewed') ORDER BY updated_at DESC",0,100)->loadAssocList();}
    public function localBackups():array {return $this->db->setQuery("SELECT operation,state,updated_at FROM #__nwm_connector_file_operations WHERE state IN ('complete','uncertain','reviewed') ORDER BY updated_at DESC",0,250)->loadAssocList();}
    /** Called only by the local superuser component, never dispatched by the remote endpoint. */
    public function localBackup(string $op):array {
        $r=$this->row($op);$p=$r?$this->plan($r):null;if(!$p||!in_array($r['state'],['complete','uncertain','reviewed'],true))throw new \RuntimeException('files_restore_changed');return ['operation'=>$op,'state'=>$r['state'],'root'=>$p['root'],'path'=>$p['path'],'before'=>$p['before'],'after'=>$p['after']];
    }
    public function localReview(string $op):array {
        $r=$this->row($op);if(!$r||$r['state']!=='uncertain')throw new \RuntimeException('files_changed');$p=$this->plan($r);$current=null;try{$current=RemoteFiles::read(JPATH_ROOT,$p['root'].'/'.$p['path']);}catch(\Throwable){}
        return ['operation'=>$op,'root'=>$p['root'],'path'=>$p['path'],'current_hash'=>$current['sha256']??null,'hash'=>RemoteFiles::hash(['operation'=>$op,'state'=>$r['state'],'at'=>(int)$r['updated_at'],'current'=>$current])];
    }
    public function resolveLocal(string $op,string $expected):void {$this->locked(function()use($op,$expected){$r=$this->localReview($op);if(!hash_equals($r['hash'],$expected))throw new \RuntimeException('files_changed');$this->state($op,'reviewed');});}
    public function handle(string $a,array $f):array {
        $this->authority($this->params());if($this->authenticatedHash!==null&&(CapabilityPolicy::ACTIONS[$a][0]??null)!==$this->capability)throw new \RuntimeException('files_not_allowed');
        return match($a){'files_roots'=>$this->roots(),'files_list'=>$this->listing($f['root'],$f['path'],filter_var($f['page'],FILTER_VALIDATE_INT)?:0),'files_read'=>$this->read($f['root'],$f['path']),'files_prepare'=>$this->prepare($f['operation'],$f['root'],$f['path'],$f['before_hash'],$f['text']),'files_restore'=>$this->restore($f['operation'],$f['prior']),'files_status'=>$this->status($f['operation']),'files_queue'=>$this->queue($f['operation'],$f['review_hash']),'files_cancel'=>$this->cancel($f['operation']),default=>throw new \InvalidArgumentException('files_invalid')};
    }
}
