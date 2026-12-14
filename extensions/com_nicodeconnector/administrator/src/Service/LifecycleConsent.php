<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;

final class LifecycleConsent
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function params():array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
    public function state():array{
        $this->permit();$p=$this->params();$items=array_values(array_filter((new M\LifecycleInspection($this->db))->rows(),M\LifecycleInspection::eligible(...)));$pending=[];$base=($p['update_storage']??'').'/lifecycle';
        if(!empty($p['update_storage'])&&is_dir($base)){
            \Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($base,JPATH_ROOT);$provider=new M\NativeLifecycle($this->db,$p);
            foreach(array_slice(glob($base.'/lifecycle-*',GLOB_ONLYDIR),0,200) as $dir){$op=basename($dir);try{$s=$provider->status($op);if(!in_array($s['status'],['complete','cancelled'],true))$pending[]=$s;}catch(\Throwable){/* Incomplete preparation has no executable permit. */}}
        }
        return ['policy'=>$p['lifecycle_policy']??[],'items'=>$items,'pending'=>$pending];
    }
    public function save(array $ids,array $actions,string $revision,bool $confirmed,bool $dependenciesReviewed):void{
        $this->permit();if(!$confirmed||!$dependenciesReviewed||!array_is_list($ids)||count($ids)>100||!array_is_list($actions)||array_diff($actions,['enable','disable','uninstall']))throw new \RuntimeException('Local confirmation required');
        $this->locked(function()use($ids,$actions,$revision){$p=$this->params();if(($p['lifecycle_policy']['revision']??'')!==$revision)throw new \RuntimeException('Policy changed');$all=array_column((new M\LifecycleInspection($this->db))->rows(),null,'extension_id');$identities=[];
            foreach(array_unique($ids) as $id){if(!is_scalar($id)||!ctype_digit((string)$id)||!isset($all[$id])||!M\LifecycleInspection::eligible($all[$id]))throw new \RuntimeException('Extension changed');$identities[]=M\LifecycleInspection::identity($all[$id]);}
            $p['lifecycle_policy']=['revision'=>bin2hex(random_bytes(16)),'actor'=>(int)$this->user->id,'actions'=>array_values(array_unique($actions)),'extensions'=>$identities];$this->write($p);
        });
    }
    public function cancel(string $op,string $hash,bool $confirmed):void{$this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');$this->locked(fn()=>(new M\NativeLifecycle($this->db,$this->params()))->cancel($op,$hash));}
    private function write(array $p):void{$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();}
    private function locked(\Closure $f):void{$key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Connection busy');try{$f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}}
}
