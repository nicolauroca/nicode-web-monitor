<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;
/** Durable reservation before SMTP or signed webhook. Uncertain delivery is never resent automatically. */
final class EventDelivery
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $sender=null){}
    public function read(int $site):array{
        SiteAccess::permit($this->user,$site);if(!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $r=$this->db->setQuery('SELECT enabled,recipient,webhook,since_event FROM #__nwm_integrations WHERE site='.$site)->loadAssoc();return $r?:['enabled'=>0,'recipient'=>'','webhook'=>'','since_event'=>0];
    }
    public function save(int $site,bool $enabled,string $recipient,string $url,string $secret,bool $confirmed):void{
        $this->read($site);if(!$confirmed)throw new \RuntimeException('Confirmation required');
        if(($recipient!==''&&(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254||preg_match('/[\r\n]/',$recipient)))||($url!==''&&(new SafeHttp())->url($url)===null))throw new \InvalidArgumentException('Invalid integration');
        if($url!==''&&(strlen($secret)<32||strlen($secret)>256||preg_match('/[\x00-\x1f\x7f]/',$secret)))throw new \InvalidArgumentException('A new signing secret is required');
        $last=(int)$this->db->setQuery('SELECT MAX(id) FROM #__nwm_incident_events WHERE site='.$site)->loadResult();
        $this->db->setQuery('INSERT INTO #__nwm_integrations (site,enabled,recipient,webhook,secret,since_event) VALUES ('.$site.','.($enabled?1:0).','.$this->db->quote($recipient).','.$this->db->quote($url).','.$this->db->quote($url!==''?$this->vault->seal('webhook:'.$site,$secret):'').','.$last.') ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),recipient=VALUES(recipient),webhook=VALUES(webhook),secret=VALUES(secret),since_event=VALUES(since_event)')->execute();
    }
    public function run(int $limit=5):array{
        if($limit<1||$limit>10)throw new \InvalidArgumentException();if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $lock=$this->db->quote('nwm-delivery:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        $result=['status'=>'complete','attempted'=>0,'uncertain'=>0];
        try{
            $pending="((i.recipient<>'' AND NOT EXISTS (SELECT 1 FROM #__nwm_event_delivery d WHERE d.event=e.id AND d.channel='email' AND d.destination_hash=SHA2(i.recipient,256))) OR (i.webhook<>'' AND NOT EXISTS (SELECT 1 FROM #__nwm_event_delivery d WHERE d.event=e.id AND d.channel='webhook' AND d.destination_hash=SHA2(i.webhook,256))))";
            $events=$this->db->setQuery('SELECT e.*,i.recipient,i.webhook,i.secret FROM #__nwm_incident_events e INNER JOIN #__nwm_integrations i ON i.site=e.site AND i.enabled=1 AND e.id>i.since_event LEFT JOIN #__nwm_probe_settings p ON p.site=e.site WHERE COALESCE(p.muted_until,0)<'.time().' AND '.$pending.' ORDER BY e.id',0,100)->loadAssocList();
            foreach($events as $event){
                $site=(int)$event['site'];$action=str_starts_with($event['code'],'admin_')?'nwm.adminactivity':(str_starts_with($event['code'],'security_')||$event['code']==='extension_vulnerabilities'?'nwm.security':($event['code']==='quality'?'nwm.quality':'nwm.monitor'));if(!SiteAccess::allows($this->user,$site,$action))continue;
                if(str_starts_with($event['code'],'admin_')){$a=$this->db->setQuery('SELECT enabled,last_at,state FROM #__nwm_admin_activity_settings WHERE site='.$site)->loadAssoc();if(!$a||!(int)$a['enabled']||(int)$a['last_at']<time()-900||!in_array($a['state'],['observed','syncing'],true))continue;}
                foreach(['email'=>$event['recipient'],'webhook'=>$event['webhook']] as $channel=>$destination){
                    if($destination===''||$result['attempted']>=$limit)continue;$hash=hash('sha256',$destination);
                    if($this->db->setQuery('SELECT event FROM #__nwm_event_delivery WHERE event='.(int)$event['id'].' AND channel='.$this->db->quote($channel).' AND destination_hash='.$this->db->quote($hash))->loadResult())continue;
                    { $insertRecord=(object)['event'=>(int)$event['id'],'channel'=>$channel,'destination_hash'=>$hash,'state'=>'uncertain','attempted_at'=>time()]; $this->db->insertObject('#__nwm_event_delivery',$insertRecord); }
                    $payload=['schema'=>1,'event_id'=>(int)$event['id'],'site_id'=>$site,'code'=>$event['code'],'state'=>$event['state'],'severity'=>$event['severity'],'observed_at'=>(int)$event['created_at']];
                    $json=json_encode($payload,JSON_THROW_ON_ERROR);$state='uncertain';
                    try{
                        if($this->sender)$ok=($this->sender)($channel,$destination,$payload)===true;
                        elseif($channel==='webhook'){
                            $timestamp=(string)time();$secret=$this->vault->open('webhook:'.$site,$event['secret']);
                            $r=(new SafeHttp())->request($destination,'POST',['Content-Type'=>'application/json','X-Nicode-Timestamp'=>$timestamp,'X-Nicode-Event'=>(string)$event['id'],'X-Nicode-Signature'=>'sha256='.hash_hmac('sha256',$timestamp.'.'.$json,$secret)],$json,65536,5000,0);
                            $ok=$r['status']>=200&&$r['status']<300;
                        }else{
                            $mail=Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
                            if($mail->Mailer!=='smtp'||!in_array($mail->SMTPSecure,['tls','ssl'],true))throw new \RuntimeException('TLS SMTP required');
                            $mail->SMTPAutoTLS=false;$mail->Timeout=5;$mail->Timelimit=5;$mail->addRecipient($destination);$mail->setSubject('Nicode Web Monitor · '.$event['code'].' · '.$event['state']);$mail->setBody($json);$mail->isHtml(false);$ok=$mail->send()===true;
                        }
                        $state=$ok?'accepted':'not_accepted';
                    }catch(\Throwable){}
                    $this->db->setQuery('UPDATE #__nwm_event_delivery SET state='.$this->db->quote($state).' WHERE event='.(int)$event['id'].' AND channel='.$this->db->quote($channel).' AND destination_hash='.$this->db->quote($hash))->execute();
                    $result['attempted']++;if($state!=='accepted')$result['uncertain']++;
                }
            }
            return $result;
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
