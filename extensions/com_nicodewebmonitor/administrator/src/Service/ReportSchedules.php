<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Joomla\CMS\Factory;use Joomla\CMS\Mail\MailerFactoryInterface;
final class ReportSchedules
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?\Closure $sender=null){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$this->user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);}
    public function create(string $client,string $recipient,int $days,int $frequency,bool $confirmed):void{
        $this->permit();if(!$confirmed||strlen($client)>120||preg_match('/[\x00-\x1f\x7f]/',$client)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254||preg_match('/[\r\n]/',$recipient)||!in_array($days,[7,30,90],true)||!in_array($frequency,[86400,604800,2592000],true))throw new \InvalidArgumentException('Invalid report schedule');
        if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_report_schedules WHERE actor='.(int)$this->user->id)->loadResult()>=10)throw new \RuntimeException('Schedule limit');
        $row=(object)['actor'=>(int)$this->user->id,'client'=>$client,'recipient'=>$recipient,'days'=>$days,'frequency'=>$frequency,'next_run'=>time()+$frequency];$this->db->insertObject('#__nwm_report_schedules',$row);
    }
    public function recent():array{$this->permit();return $this->db->setQuery('SELECT * FROM #__nwm_report_schedules WHERE actor='.(int)$this->user->id.' ORDER BY id DESC',0,10)->loadAssocList();}
    public function toggle(int $id,bool $enabled):void{$this->permit();$this->db->setQuery('UPDATE #__nwm_report_schedules SET enabled='.($enabled?1:0).' WHERE id='.$id.' AND actor='.(int)$this->user->id)->execute();}
    public function run():array{
        $this->permit();if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $lock=$this->db->quote('nwm-reports:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        try{
            $rows=$this->db->setQuery('SELECT * FROM #__nwm_report_schedules WHERE enabled=1 AND next_run<='.time().' ORDER BY next_run,id',0,10)->loadAssocList();
            foreach($rows as $row){
                $actor=new User((int)$row['actor']);if($actor->guest||$actor->block||!$actor->authorise('core.admin','com_nicodewebmonitor')||!$actor->authorise('core.manage','com_nicodewebmonitor')){$this->db->setQuery("UPDATE #__nwm_report_schedules SET enabled=0,last_state='revoked' WHERE id=".(int)$row['id'])->execute();continue;}
                // Reserve this period and advance its schedule before any possible SMTP effect.
                $this->db->setQuery("UPDATE #__nwm_report_schedules SET last_state='uncertain',last_run=".time().',next_run='.(time()+(int)$row['frequency']).' WHERE id='.(int)$row['id'])->execute();$state='uncertain';
                try{
                    $csv=(new Reports($this->db,$actor))->portfolio($row['client'],(int)$row['days']);
                    if($this->sender)$ok=($this->sender)($row['recipient'],$csv)===true;
                    else{
                        $mail=Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();if($mail->Mailer!=='smtp'||!in_array($mail->SMTPSecure,['tls','ssl'],true))throw new \RuntimeException('TLS SMTP required');
                        $mail->SMTPAutoTLS=false;$mail->Timeout=5;$mail->Timelimit=5;$mail->addRecipient($row['recipient']);$mail->setSubject('Nicode Web Monitor · Informe programado');$mail->setBody('Resumen fechado de los datos conservados. La cobertura pública excluye intervalos sin observación.');$mail->addStringAttachment($csv,'nicode-web-monitor.csv','base64','text/csv');$mail->isHtml(false);$ok=$mail->send()===true;
                    }$state=$ok?'accepted':'not_accepted';
                }catch(\Throwable){}
                $this->db->setQuery('UPDATE #__nwm_report_schedules SET last_state='.$this->db->quote($state).' WHERE id='.(int)$row['id'])->execute();return ['status'=>$state,'processed'=>1];
            }return ['status'=>'idle','processed'=>0];
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
