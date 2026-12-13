<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Local extension queue: administrator requests never replace the running Central. */
final class ExtensionDispatch
{
    public function __construct(private DatabaseInterface $db,private array $settings){}
    private function directory(string $operation):string{
        if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \RuntimeException('Invalid operation');
        $storage=$this->settings['update_storage']??'';
        foreach([$storage,$storage.'/prepared',$storage.'/prepared/'.$operation] as $path)BackupEndpoint::privateDirectory($path,JPATH_ROOT);
        return $storage.'/prepared/'.$operation;
    }
    private function native():NativeExtensionUpdate{return new NativeExtensionUpdate($this->db,$this->settings['update_storage'],JPATH_ROOT,(bool)\Joomla\CMS\Factory::getConfig()->get('offline'),$this->settings['maintenance_storage']??'');}
    private function gate():MaintenanceGate{return new MaintenanceGate($this->settings['maintenance_storage']??'',JPATH_ROOT);}
    private function locked(string $operation,\Closure $action):array{
        $path=$this->directory($operation).'/queue.lock';if(is_link($path))throw new \RuntimeException('Linked queue lock');
        $file=fopen($path,'c');if(!$file||!flock($file,LOCK_EX|LOCK_NB)){if($file)fclose($file);throw new \RuntimeException('Extension queue busy');}
        try{return $action();}finally{flock($file,LOCK_UN);fclose($file);}
    }
    private function read(string $path):array{
        if(!is_file($path)||is_link($path)||filesize($path)>4096)throw new \RuntimeException('Invalid extension queue');
        return json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
    }
    private function write(string $path,array $value):void{
        $file=fopen($path,'xb');if(!$file)throw new \RuntimeException('Queue already reserved');
        try{$bytes=json_encode($value,JSON_THROW_ON_ERROR);if(fwrite($file,$bytes)!==strlen($bytes)||!fflush($file)||!fsync($file))throw new \RuntimeException('Queue not durable');}finally{fclose($file);}
    }
    public function status(string $operation):array{
        $dir=$this->directory($operation);
        if(is_dir($this->settings['update_storage'].'/journal/'.$operation))return $this->native()->handle($operation,false);
        $file=$dir.'/cancelled.json';
        if(file_exists($file)){
            $receipt=UpdateCancellation::read($dir,$operation);
            if($this->gate()->currentOwner()==='extension:'.$operation)return $this->gate()->run('extension:'.$operation,fn()=>$receipt);
            return $receipt;
        }
        $queue=$this->read($dir.'/queued.json');
        if(($queue['operation']??'')!==$operation||($queue['status']??'')!=='queued')throw new \RuntimeException('Invalid extension queue');
        $plan=$queue['plan']??[];
        if(array_keys($plan)!==['extension_id','from','to','package_sha256']||!is_int($plan['extension_id'])||$plan['extension_id']<1
            ||!is_string($plan['from'])||!is_string($plan['to'])||strlen($plan['from'])>80||strlen($plan['to'])>80
            ||!version_compare($plan['to'],$plan['from'],'>')||!preg_match('/^[a-f0-9]{64}$/D',$plan['package_sha256']??''))throw new \RuntimeException('Invalid queued plan');
        return array_intersect_key($queue,array_flip(['operation','status','plan']));
    }
    public function enqueue(string $operation,string $expectedReview):array{
        return $this->locked($operation,fn()=>$this->enqueueUnlocked($operation,$expectedReview));
    }
    private function enqueueUnlocked(string $operation,string $expectedReview):array{
        $dir=$this->directory($operation);
        if(file_exists($dir.'/queued.json')){if(!hash_equals($this->read($dir.'/queued.json')['review_hash']??'',$expectedReview))throw new \RuntimeException('Review changed');return $this->status($operation);}
        if(file_exists($dir.'/cancelled.json'))return $this->status($operation);
        $review=$this->native()->handle($operation,false,true);
        if(!$review['review']['offline']||!$review['review']['maintenance_available']||!hash_equals($review['review']['hash'],$expectedReview))throw new \RuntimeException('Review changed');
        $hash=$this->settings['update_token_hash']??'';if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \RuntimeException('Update access required');
        return $this->gate()->run('extension:'.$operation,function()use($operation,$dir,$review,$hash){
            if(file_exists($dir.'/queued.json'))return $this->status($operation);
            $queue=['operation'=>$operation,'status'=>'queued','plan'=>$review['plan'],'review_hash'=>$review['review']['hash'],'credential_hash'=>$hash];
            $this->write($dir.'/queued.json',$queue);return array_intersect_key($queue,array_flip(['operation','status','plan']));
        });
    }
    public function execute(string $operation):array{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent CLI required');
        return $this->locked($operation,fn()=>$this->executeUnlocked($operation));
    }
    private function executeUnlocked(string $operation):array{
        $dir=$this->directory($operation);$prior=$this->status($operation);if($prior['status']!=='queued')return $prior;
        $queue=$this->read($dir.'/queued.json');
        if(!hash_equals($queue['credential_hash']??'',(string)($this->settings['update_token_hash']??''))||!preg_match('/^[a-f0-9]{64}$/D',$queue['credential_hash']??''))throw new \RuntimeException('Update access changed');
        // The native handler rechecks the permit, expiry, offline, ZIP, baseline and shared gate.
        return $this->native()->handle($operation,true,false,$queue['review_hash']);
    }
    public function cancel(string $operation,string $expectedPlan):array{
        return $this->locked($operation,fn()=>$this->cancelUnlocked($operation,$expectedPlan));
    }
    private function cancelUnlocked(string $operation,string $expectedPlan):array{
        $dir=$this->directory($operation);$prior=$this->status($operation);
        if(!hash_equals(DeploymentPlan::hash($prior['plan']),$expectedPlan)||!in_array($prior['status'],['queued','cancelled'],true))throw new \RuntimeException('Execution already reserved');
        if($prior['status']==='cancelled')return $prior;
        return $this->gate()->run('extension:'.$operation,function()use($dir,$operation,$prior){
            if(is_dir($this->settings['update_storage'].'/journal/'.$operation))throw new \RuntimeException('Execution already reserved');
            $receipt=['operation'=>$operation,'status'=>'cancelled','plan'=>$prior['plan']];
            if(!file_exists($dir.'/cancelled.json'))$this->write($dir.'/cancelled.json',$receipt);
            return $receipt;
        });
    }
}
