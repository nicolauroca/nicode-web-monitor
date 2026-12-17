<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;

/** Shared official feed; sends no site, version, inventory or credential to Joomla's VEL service. */
final class SecurityFeed
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?\Closure $request=null){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('nwm.security','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);}
    public function read():array{
        $this->permit();$r=$this->db->setQuery('SELECT * FROM #__nwm_security_feed WHERE id=1')->loadAssoc();if(!$r)return ['enabled'=>false,'checked_at'=>0,'attempted_at'=>0,'published_at'=>0,'digest'=>'','status'=>'disabled','reason'=>'','data'=>[]];
        $r['enabled']=(bool)$r['enabled'];$r['data']=json_decode($r['data'],true,32,JSON_THROW_ON_ERROR);return $r;
    }
    public function configure(bool $enabled,bool $confirmed):void{
        $this->permit();if(!$confirmed||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);
        $this->db->setQuery("INSERT INTO #__nwm_security_feed (id,enabled,status,reason,data) VALUES (1,".(int)$enabled.','.$this->db->quote($enabled?'not_checked':'disabled').",'','[]') ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),status=VALUES(status),reason='' ")->execute();
    }
    private function get(string $url,int $max=16777216):array{
        $r=$this->request?($this->request)($url): (new SafeHttp())->request($url,'GET',['Accept'=>'application/json'],null,$max,15000,0);
        if(($r['status']??0)!==200||!is_string($r['body']??null)||strlen($r['body'])>$max)throw new \RuntimeException('security_feed_unavailable');$d=json_decode($r['body'],true,48,JSON_THROW_ON_ERROR);if(!is_array($d))throw new \RuntimeException('security_feed_invalid');return $d;
    }
    public function refresh(bool $force=false):array{
        $this->permit();$key=$this->db->quote('nwm-security-feed:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('security_feed_busy');
        try{$r=$this->read();if(!$r['enabled'])throw new \RuntimeException('security_feed_disabled');if($r['attempted_at']>time()-($force?300:3600))return $r;
            $this->db->setQuery('UPDATE #__nwm_security_feed SET attempted_at='.time().' WHERE id=1')->execute();
            try{$verify=$this->get(JoomlaVel::VERIFY,8192);$digest=$verify['data']??'';if(($verify['success']??false)!==true||!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))throw new \RuntimeException('security_feed_invalid');
                if($r['digest']===$digest&&$r['data'])$data=$r['data'];else{$payload=$this->get(JoomlaVel::FEED);$data=JoomlaVel::parse($payload,$digest);}
                $this->db->setQuery("UPDATE #__nwm_security_feed SET checked_at=".time().',published_at='.(int)$data['published_at'].',digest='.$this->db->quote($digest).",status='available',reason='',data=".$this->db->quote(json_encode($data,JSON_THROW_ON_ERROR)).' WHERE id=1 AND enabled=1')->execute();
            }catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_security_feed SET status='unavailable',reason='security_feed_unavailable' WHERE id=1")->execute();}
            return $this->read();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
}
