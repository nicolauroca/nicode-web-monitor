<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;

/** Only local root can authorize future versions and recurring maintenance conditions. */
final class AutomaticConsent
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function settings():array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
    public function state():array{
        $this->permit();$s=$this->settings();$window=null;try{$window=(new M\AutomaticWindow($this->db,$s))->status();}catch(\Throwable){}
        $pending=null;try{$pending=(new M\AutomaticWindow($this->db,$s))->state();}catch(\Throwable){}
        return ['policy'=>$s['automatic_policy']??null,'window'=>$window,'pending'=>$pending,'configuration_hash'=>hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php'),'offline'=>(bool)\Joomla\CMS\Factory::getConfig()->get('offline'),'extensions'=>$this->extensions(),'ready'=>!empty($s['update_storage'])&&!empty($s['update_token_hash'])&&!empty($s['automatic_token_hash'])];
    }
    private function extensions():array{
        return $this->db->setQuery("SELECT extension_id,name,type,element,folder,client_id,package_id FROM #__extensions WHERE protected=0 AND locked=0 AND package_id=0 AND type IN ('component','plugin','module','template','library','package') ORDER BY name,extension_id",0,1000)->loadAssocList();
    }
    public function save(array $input,string $revision,bool $confirmed,bool $quiescence,bool $recovery):void{
        $this->permit();if(!$confirmed||!$quiescence||!$recovery)throw new \RuntimeException('Standing local confirmation required');
        $this->locked(function()use($input,$revision){
            $s=$this->settings();if(($s['automatic_policy']['revision']??'')!==$revision)throw new \RuntimeException('Policy changed');
            $window=new M\AutomaticWindow($this->db,$s);$state=$window->state();if($state&&!in_array($state['state'],['finished','available'],true))throw new \RuntimeException('Resolve the local window first');
            $ids=$input['extensions']??[];if(!is_array($ids)||!array_is_list($ids)||!$ids||count($ids)>25||count(array_unique($ids,SORT_REGULAR))!==count($ids))throw new \InvalidArgumentException('Choose extensions');
            $all=array_column($this->extensions(),null,'extension_id');$items=[];
            foreach($ids as $id){if(!is_scalar($id)||!ctype_digit((string)$id)||!isset($all[$id]))throw new \InvalidArgumentException('Extension changed');$r=$all[$id];$items[]=['id'=>(int)$r['extension_id'],'type'=>$r['type'],'element'=>$r['element'],'folder'=>$r['folder'],'client_id'=>(int)$r['client_id'],'package_id'=>(int)$r['package_id']];}
            $days=$input['days']??[];if(!is_array($days)||!array_is_list($days))throw new \InvalidArgumentException('Invalid days');$days=array_map(static fn($v)=>is_scalar($v)&&ctype_digit((string)$v)?(int)$v:0,$days);
            $duration=$input['valid_days']??0;if(!in_array((string)$duration,['7','30','90'],true))throw new \InvalidArgumentException('Invalid expiry');
            $p=M\AutomaticUpdatePolicy::clean(['revision'=>bin2hex(random_bytes(16)),'actor'=>(int)$this->user->id,'timezone'=>$input['timezone']??'', 'days'=>$days,'start'=>$input['start']??'','minutes'=>(int)($input['minutes']??0),'expires_at'=>time()+86400*(int)$duration,'level'=>$input['level']??'','extensions'=>$items,'update_hash'=>$s['update_token_hash']??'','automatic_hash'=>$s['automatic_token_hash']??'']);
            $s['automatic_policy']=$p;$s['maintenance_runner']=(int)$this->user->id;$this->write($s);
        });
    }
    public function revoke(string $revision,bool $confirmed):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->locked(function()use($revision){$s=$this->settings();if(($s['automatic_policy']['revision']??'')!==$revision)throw new \RuntimeException('Policy changed');unset($s['automatic_policy']);$this->write($s);});
    }
    public function abort(string $period,bool $confirmed):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->locked(fn()=>(new M\AutomaticWindow($this->db,$this->settings()))->abort($period));
    }
    public function resolve(string $period,string $configurationHash,bool $confirmed):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->locked(fn()=>(new M\AutomaticWindow($this->db,$this->settings()))->resolve($period,$configurationHash));
    }
    private function write(array $s):void{$this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote(json_encode($s,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();}
    private function locked(\Closure $f):void{
        $key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Connection busy');
        try{$f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
}
