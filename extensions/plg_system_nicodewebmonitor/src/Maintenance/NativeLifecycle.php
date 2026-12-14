<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Prepare -> confirm queue -> independent CLI -> fresh verification. Never replay effects. */
final class NativeLifecycle
{
    public function __construct(private DatabaseInterface $db,private array $settings){}
    private function refresh():void{
        $p=json_decode((string)$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult(),true,32,JSON_THROW_ON_ERROR);
        if(($p['update_storage']??'')!==($this->settings['update_storage']??''))throw new \RuntimeException('lifecycle_storage_changed');$this->settings=$p;
    }
    private function policy():array{
        $p=$this->settings['lifecycle_policy']??[];$user=new User((int)($p['actor']??0));
        if($user->guest||$user->block||!$user->authorise('core.admin')||!preg_match('/^[a-f0-9]{32}$/D',$p['revision']??'')||!is_array($p['extensions']??null)||!is_array($p['actions']??null)||!$p['extensions']||!$p['actions'])throw new \RuntimeException('action_not_permitted');
        if(!preg_match('/^[a-f0-9]{64}$/D',$this->settings['lifecycle_token_hash']??''))throw new \RuntimeException('action_not_permitted');return $p;
    }
    public function catalog():array{
        $p=$this->policy();$items=[];foreach((new LifecycleInspection($this->db))->rows() as $row)if(LifecycleInspection::eligible($row)&&in_array(LifecycleInspection::identity($row),$p['extensions'],true))$items[]=['id'=>(int)$row['extension_id'],'name'=>mb_substr($row['name'],0,160),'type'=>$row['type'],'element'=>$row['element'],'enabled'=>(int)$row['enabled'],'package_id'=>(int)$row['package_id'],'actions'=>array_values(array_filter($p['actions'],static fn($a)=>$a==='uninstall'?(int)$row['package_id']===0:(in_array($row['type'],['plugin','module','component','template'],true)&&(int)$row['enabled']!==($a==='enable'?1:0))))];
        return ['revision'=>$p['revision'],'items'=>$items];
    }
    private function root():string{
        $root=$this->settings['update_storage']??'';BackupEndpoint::privateDirectory($root,JPATH_ROOT);$dir=$root.'/lifecycle';
        if(is_link($dir)||(!is_dir($dir)&&!mkdir($dir,0700)))throw new \RuntimeException('Private lifecycle storage required');BackupEndpoint::privateDirectory($dir,JPATH_ROOT);return $dir;
    }
    private function directory(string $op,bool $create=false):string{
        if(!preg_match('/^lifecycle-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('Invalid lifecycle operation');$base=$this->root();$dir=$base.'/'.$op;
        if($create&&!file_exists($dir)){if(count(glob($base.'/lifecycle-*',GLOB_ONLYDIR))>=200||!mkdir($dir,0700))throw new \RuntimeException('Lifecycle storage quota');}
        BackupEndpoint::privateDirectory($dir,JPATH_ROOT);return $dir;
    }
    private function read(string $path):array{if(!is_file($path)||is_link($path)||filesize($path)>65536)throw new \RuntimeException('Lifecycle record unavailable');return json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);}
    private function write(string $path,array $value):void{
        $f=fopen($path,'xb');if(!$f)throw new \RuntimeException('Lifecycle record exists');try{$bytes=json_encode($value,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('Lifecycle record not durable');}finally{fclose($f);}
    }
    private function locked(string $op,\Closure $action):array{
        $path=$this->directory($op).'/operation.lock';if(is_link($path))throw new \RuntimeException('Invalid lock');$f=fopen($path,'c');if(!$f||!flock($f,LOCK_EX|LOCK_NB)){if($f)fclose($f);throw new \RuntimeException('Lifecycle busy');}try{return $action();}finally{flock($f,LOCK_UN);fclose($f);}
    }
    private function gate():MaintenanceGate{return new MaintenanceGate($this->settings['maintenance_storage']??'',JPATH_ROOT);}
    private function window():int{
        $until=$this->settings['extension_window_until']??0;
        if(!is_int($until)||$until<=time()||$until>time()+14400||($this->settings['writers_stopped']??false)!==true||($this->settings['recovery_verified']??false)!==true||!(bool)Factory::getConfig()->get('offline'))throw new \RuntimeException('local_maintenance_window_required');return $until;
    }
    private function authorize(int $id,string $intent):array{
        $p=$this->policy();if(!in_array($intent,$p['actions'],true))throw new \RuntimeException('action_not_permitted');$plan=(new LifecycleInspection($this->db))->plan($id,$intent);
        // A package grant names the parent. Every child is still independently inspected.
        if(!in_array($plan['targets'][0]['identity'],$p['extensions'],true))throw new \RuntimeException('action_not_permitted');return $plan;
    }
    public function prepare(string $op,int $id,string $intent):array{
        $this->refresh();$this->directory($op,true);return $this->locked($op,function()use($op,$id,$intent){
            $dir=$this->directory($op);if(file_exists($dir.'/permit.json')||file_exists($dir.'/cancelled-empty.json'))throw new \RuntimeException('Read existing lifecycle preparation');
            $until=$this->window();$plan=$this->authorize($id,$intent);if($this->gate()->currentOwner()!==null)throw new \RuntimeException('Maintenance busy');$inspection=new LifecycleInspection($this->db);$ids=array_column(array_column($plan['targets'],'identity'),'id');
            $permit=['operation'=>$op,'plan'=>$plan,'until'=>$until,'policy'=>$this->policy()['revision'],'credential'=>$this->settings['lifecycle_token_hash'],'configuration'=>hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php'),'untouched'=>DeploymentPlan::hash(array_values(array_filter($inspection->receiptSnapshot(),static fn($r)=>!in_array($r['identity']['id'],$ids,true))))];
            $this->write($dir.'/permit.json',$permit);return $this->status($op);
        });
    }
    public function status(string $op):array{
        $dir=$this->directory($op);if(file_exists($dir.'/cancelled-empty.json')||is_link($dir.'/cancelled-empty.json')){$this->read($dir.'/cancelled-empty.json');return ['operation'=>$op,'status'=>'cancelled','plan'=>null,'review_hash'=>'','until'=>0];}$permit=$this->read($dir.'/permit.json');
        foreach(['cancelled'=>'cancelled','verified'=>'complete','applied'=>'verifying','started'=>'uncertain','queued'=>'queued'] as $file=>$state)if(file_exists($dir.'/'.$file.'.json')||is_link($dir.'/'.$file.'.json')){$this->read($dir.'/'.$file.'.json');return ['operation'=>$op,'status'=>$state,'plan'=>$permit['plan'],'review_hash'=>DeploymentPlan::hash($permit),'until'=>$permit['until']];}
        return ['operation'=>$op,'status'=>'prepared','plan'=>$permit['plan'],'review_hash'=>DeploymentPlan::hash($permit),'until'=>$permit['until']];
    }
    private function valid(string $op,string $hash):array{
        $this->refresh();$p=$this->read($this->directory($op).'/permit.json');$this->window();
        if(!hash_equals(DeploymentPlan::hash($p),$hash)||$p['until']<=time()||$p['policy']!==$this->policy()['revision']||!hash_equals($p['credential'],$this->settings['lifecycle_token_hash'])||!hash_equals($p['configuration'],hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php'))||$this->authorize($p['plan']['targets'][0]['identity']['id'],$p['plan']['intent'])!==$p['plan'])throw new \RuntimeException('lifecycle_plan_changed');return $p;
    }
    public function queue(string $op,string $hash):array{
        return $this->locked($op,function()use($op,$hash){$state=$this->status($op);if(!hash_equals($hash,$state['review_hash']))throw new \RuntimeException('lifecycle_plan_changed');if($state['status']!=='prepared')return $state;$this->valid($op,$hash);
            return $this->gate()->run('extension:'.$op,function()use($op){$this->write($this->directory($op).'/queued.json',['at'=>time()]);return $this->status($op);});
        });
    }
    public function cancel(string $op,string $hash):array{
        $dir=$this->directory($op,true);
        if($hash===''&&!file_exists($dir.'/permit.json'))return $this->locked($op,function()use($op,$dir){if(file_exists($dir.'/permit.json'))throw new \RuntimeException('Read existing lifecycle preparation');if(!file_exists($dir.'/cancelled-empty.json'))$this->write($dir.'/cancelled-empty.json',['at'=>time()]);return $this->status($op);});
        return $this->locked($op,function()use($op,$hash){$s=$this->status($op);if(!hash_equals($hash,$s['review_hash'])||!in_array($s['status'],['prepared','queued','cancelled'],true))throw new \RuntimeException('Lifecycle already started');if($s['status']==='cancelled')return $s;
            return $this->gate()->run('extension:'.$op,function()use($op){$this->write($this->directory($op).'/cancelled.json',['at'=>time()]);$s=$this->status($op);return ['status'=>'cancelled']+$s;});
        });
    }
    public function execute(string $op):array{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent CLI required');return $this->locked($op,function()use($op){
            $state=$this->status($op);if($state['status']!=='queued')return $state;$this->valid($op,$state['review_hash']);
            return $this->gate()->run('extension:'.$op,function()use($op,$state){
                $this->valid($op,$state['review_hash']);$dir=$this->directory($op);$this->write($dir.'/started.json',['at'=>time()]);$target=$state['plan']['targets'][0]['identity'];$actor=new User((int)$this->policy()['actor']);$app=Factory::getApplication();$app->loadIdentity($actor);
                if($state['plan']['intent']==='uninstall'){$installer=new \Joomla\CMS\Installer\Installer();$installer->setDatabase($this->db);$ok=$installer->uninstall($target['type'],$target['id']);}
                else{$model=$app->bootComponent('com_installer')->getMVCFactory()->createModel('Manage','Administrator',['ignore_request'=>true]);$model->setCurrentUser($actor);$ids=[$target['id']];$ok=$model->publish($ids,$state['plan']['intent']==='enable'?1:0);}
                // Joomla adapters may return integer 1 despite the Installer bool docblock.
                if($ok!==true&&$ok!==1)throw new \RuntimeException('Lifecycle native action not confirmed');$this->write($dir.'/applied.json',['at'=>time()]);return $this->status($op);
            });
        });
    }
    /** A different CLI invocation verifies receipts; HTTP reads never execute native code. */
    public function reconcile(string $op):array{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent verifier required');return $this->locked($op,function()use($op){
            $s=$this->status($op);if($s['status']==='complete'||$s['status']==='cancelled'){
                if($this->gate()->currentOwner()==='extension:'.$op)$this->gate()->run('extension:'.$op,fn()=>['status'=>$s['status']]);return $s;
            }
            if($s['status']!=='verifying')return $s;$dir=$this->directory($op);$p=$this->read($dir.'/permit.json');$inspection=new LifecycleInspection($this->db);$snapshot=$inspection->receiptSnapshot();$ids=array_column(array_column($p['plan']['targets'],'identity'),'id');
            if(!hash_equals($p['untouched'],DeploymentPlan::hash(array_values(array_filter($snapshot,static fn($r)=>!in_array($r['identity']['id'],$ids,true))))))throw new \RuntimeException('Lifecycle unrelated extension changed');
            foreach($p['plan']['targets'] as $target){$matches=array_values(array_filter($snapshot,static fn($r)=>$r['identity']===$target['identity']));if($p['plan']['intent']==='uninstall'){if($matches)throw new \RuntimeException('Lifecycle target still installed');}elseif(count($matches)!==1||$matches[0]['enabled']!==($p['plan']['intent']==='enable'?1:0)||$matches[0]['version']!==$target['version'])throw new \RuntimeException('Lifecycle state not verified');}
            return $this->gate()->run('extension:'.$op,function()use($dir,$op){$this->write($dir.'/verified.json',['at'=>time()]);$s=$this->status($op);return ['status'=>'complete']+$s;});
        });
    }
    public function handle(string $action,array $fields):array{
        return match($action){'lifecycle_catalog'=>$this->catalog(),'lifecycle_prepare'=>$this->prepare($fields['operation'],filter_var($fields['extension_id'],FILTER_VALIDATE_INT)?:0,$fields['intent']),
            'lifecycle_status'=>$this->status($fields['operation']),'lifecycle_queue'=>$this->queue($fields['operation'],$fields['review_hash']),'lifecycle_cancel'=>$this->cancel($fields['operation'],$fields['review_hash']),default=>throw new \InvalidArgumentException('Invalid lifecycle action')};
    }
}
