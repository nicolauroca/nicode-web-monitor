<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** No credentials, full IPs, email addresses, submitted content or user agents are read or stored. */
final class NativeAdminActivity
{
    public function __construct(private DatabaseInterface $db,private string $secret,private ?string $authenticatedHash=null){}
    public function settings():array{$raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();return $raw?json_decode($raw,true,32,JSON_THROW_ON_ERROR):[];}
    private function allowed(array $p):bool{$u=new User((int)($p['activity_owner']??0));return ($p['activity_record']??false)===true&&!$u->guest&&!$u->block&&$u->authorise('core.admin');}
    public function record(string $type,int $user=0,string $detail='',string $address=''):void{
        $this->locked('nwm-connector',fn()=>$this->append($type,$user,$detail,$address));
    }
    private function append(string $type,int $user,string $detail,string $address):void{
        if(!in_array($type,AdminAccess::EVENTS,true))throw new \InvalidArgumentException();$p=$this->settings();if(!$this->allowed($p)||!in_array($type,$p['activity_events']??[],true))return;
        $key=$this->db->quote('nwm-activity:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())return;
        try{
            $bucket=intdiv(time(),3600);$n=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_activity WHERE created_at>='.($bucket*3600))->loadResult();if($n>=200){$this->db->setQuery('INSERT INTO #__nwm_connector_activity_limits (bucket,dropped) VALUES ('.$bucket.',1) ON DUPLICATE KEY UPDATE dropped=dropped+1')->execute();return;}
            $subject='';if(($p['activity_identities']??false)===true&&$user>0){$u=new User($user);$subject=AdminAccess::text($u->username,160);}
            $actor=$user>0?substr(hash_hmac('sha256','activity-user:'.$user,$this->secret),0,24):'';$source=($p['activity_sources']??false)===true&&filter_var($address,FILTER_VALIDATE_IP)?substr(hash_hmac('sha256','activity-source:'.gmdate('Y-m-d').':'.$address,$this->secret),0,24):'';
            $r=(object)['created_at'=>time(),'type'=>$type,'subject'=>$subject,'actor'=>$actor,'source'=>$source,'detail'=>AdminAccess::text($detail,160)];$this->db->insertObject('#__nwm_connector_activity',$r);
            $this->prune();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function feed(int $after):array{
        return $this->locked('nwm-connector',fn()=>$this->locked('nwm-activity',fn()=>$this->snapshot($after)));
    }
    private function locked(string $scope,\Closure $f):mixed{
        $key=$this->db->quote($scope.':'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('access_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function prune():void{
        $cut=(int)$this->db->setQuery('SELECT id FROM #__nwm_connector_activity ORDER BY id DESC',4999,1)->loadResult();$this->db->setQuery('DELETE FROM #__nwm_connector_activity WHERE created_at<'.(time()-2592000).($cut?' OR id<'.$cut:''))->execute();$this->db->setQuery('DELETE FROM #__nwm_connector_activity_limits WHERE bucket<'.intdiv(time()-2592000,3600))->execute();
    }
    private function snapshot(int $after):array{
        if($after<0)throw new \InvalidArgumentException();$p=$this->settings();if(!$this->allowed($p)||($p['activity_share']??false)!==true||($this->authenticatedHash!==null&&($p['activity_token_hash']??'')!==$this->authenticatedHash))throw new \RuntimeException('activity_not_shared');AdminAccess::hex($p['activity_epoch']??'',32);AdminAccess::hex($p['activity_revision']??'');
        $this->prune();
        $range=$this->db->setQuery('SELECT COALESCE(MIN(id),0) AS oldest,COALESCE(MAX(id),0) AS latest FROM #__nwm_connector_activity')->loadAssoc();$latest=(int)$range['latest'];if($after>$latest)$after=0;
        $rows=$this->db->setQuery('SELECT id,created_at,type,subject,actor,source,detail FROM #__nwm_connector_activity WHERE id>'.$after.' AND created_at>='.(time()-2592000).' ORDER BY id',0,101)->loadAssocList();$more=count($rows)>100;$rows=array_slice($rows,0,100);$items=[];foreach($rows as $r)$items[]=['id'=>(int)$r['id'],'at'=>(int)$r['created_at'],'type'=>$r['type'],'subject'=>($p['activity_identities']??false)?$r['subject']:'','actor'=>$r['actor'],'source'=>($p['activity_sources']??false)?$r['source']:'','detail'=>$r['detail']];
        return AdminAccess::activity(['epoch'=>$p['activity_epoch'],'revision'=>$p['activity_revision'],'oldest'=>(int)$range['oldest'],'latest'=>$latest,'after'=>$after,'next'=>$items?end($items)['id']:$latest,'has_more'=>$more,'identities'=>($p['activity_identities']??false)===true,'sources'=>($p['activity_sources']??false)===true,'observed_at'=>time(),'dropped'=>(int)$this->db->setQuery('SELECT COALESCE(SUM(dropped),0) FROM #__nwm_connector_activity_limits')->loadResult(),'items'=>$items]);
    }
}
