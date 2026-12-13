<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Joomla\CMS\Factory;use Joomla\CMS\Mail\MailerFactoryInterface;
final class ReportSchedules
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?\Closure $sender=null){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$this->user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);}
    public function create(string $client,string $recipient,int $days,int $frequency,bool $confirmed,string $format='csv',?array $design=null):void{
        $this->permit();if(!$confirmed||strlen($client)>120||preg_match('/[\x00-\x1f\x7f]/',$client)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254||preg_match('/[\r\n]/',$recipient)||!in_array($days,[7,30,90],true)||!in_array($frequency,[86400,604800,2592000],true))throw new \InvalidArgumentException('Invalid report schedule');
        if(!isset(ReportExports::FORMATS[$format]))throw new \InvalidArgumentException('Invalid report format');
        $design=ReportDesign::clean($design??ReportDesign::defaults());
        $lock=$this->lock();try{
            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_report_plans WHERE actor='.(int)$this->user->id)->loadResult()>=10)throw new \RuntimeException('Schedule limit');
            $row=(object)['actor'=>(int)$this->user->id,'client'=>$client,'recipient'=>$recipient,'days'=>$days,'frequency'=>$frequency,'format'=>$format,'definition'=>json_encode($design,JSON_THROW_ON_ERROR),'next_run'=>time()+$frequency];$this->db->insertObject('#__nwm_report_plans',$row);
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function recent():array{$this->permit();return $this->db->setQuery('SELECT * FROM #__nwm_report_plans WHERE actor='.(int)$this->user->id.' ORDER BY id DESC',0,10)->loadAssocList();}
    public function get(int $id):array{
        $this->permit();$row=$this->db->setQuery('SELECT * FROM #__nwm_report_plans WHERE id='.$id.' AND actor='.(int)$this->user->id)->loadAssoc();
        if(!$row)throw new \RuntimeException('Report plan unavailable',403);return $row;
    }
    public static function revision(array $row):string{
        return hash('sha256',json_encode(array_intersect_key($row,array_flip(['actor','client','recipient','days','frequency','format','definition'])),JSON_THROW_ON_ERROR));
    }
    private function lock():string{
        $lock=$this->db->quote('nwm-reports:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Report delivery is in progress');return $lock;
    }
    public function remove(int $id,string $revision,bool $confirmed):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');$lock=$this->lock();
        try{
            $row=$this->get($id);
            if((int)$row['enabled']!==0||$row['last_state']==='uncertain'||!hash_equals(self::revision($row),$revision))throw new \RuntimeException('Pause the plan and resolve delivery before removal');
            $this->db->setQuery('DELETE FROM #__nwm_report_plans WHERE id='.$id.' AND actor='.(int)$this->user->id)->execute();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function acknowledge(int $id,int $expectedRun,bool $confirmed):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('Review confirmation required');$lock=$this->lock();
        try{
            $row=$this->get($id);
            if((int)$row['enabled']!==0||$row['last_state']!=='uncertain'||(int)$row['last_run']!==$expectedRun)throw new \RuntimeException('Pause and review the current delivery');
            $this->db->setQuery("UPDATE #__nwm_report_plans SET last_state='reviewed' WHERE id=".$id.' AND actor='.(int)$this->user->id)->execute();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function replace(int $id,string $revision,string $client,string $recipient,int $days,int $frequency,bool $confirmed,string $format,array $design):void{
        $this->permit();if(!$confirmed||strlen($client)>120||preg_match('/[\x00-\x1f\x7f]/',$client)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254||preg_match('/[\r\n]/',$recipient)||!in_array($days,[7,30,90],true)||!in_array($frequency,[86400,604800,2592000],true)||!isset(ReportExports::FORMATS[$format]))throw new \InvalidArgumentException('Invalid report plan');
        $definition=json_encode(ReportDesign::clean($design),JSON_THROW_ON_ERROR);$lock=$this->lock();
        try{
            $row=$this->get($id);if($row['last_state']==='uncertain'||!hash_equals(self::revision($row),$revision))throw new \RuntimeException('Report plan changed or delivery requires review');
            $this->db->setQuery('UPDATE #__nwm_report_plans SET client='.$this->db->quote($client).',recipient='.$this->db->quote($recipient).',days='.$days.',frequency='.$frequency.',format='.$this->db->quote($format).',definition='.$this->db->quote($definition).",last_state='waiting',last_run=0,next_run=".(time()+$frequency).' WHERE id='.$id.' AND actor='.(int)$this->user->id)->execute();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function toggle(int $id,bool $enabled):void{$this->permit();$row=$this->get($id);if($enabled&&$row['last_state']==='uncertain')throw new \RuntimeException('Review the uncertain delivery first');$this->db->setQuery('UPDATE #__nwm_report_plans SET enabled='.($enabled?1:0).' WHERE id='.$id.' AND actor='.(int)$this->user->id)->execute();}
    public function run():array{
        $this->permit();if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $lock=$this->db->quote('nwm-reports:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        try{
            $rows=$this->db->setQuery("SELECT * FROM #__nwm_report_plans WHERE enabled=1 AND last_state<>'uncertain' AND next_run<=".time().' ORDER BY next_run,id',0,10)->loadAssocList();
            foreach($rows as $row){
                $actor=new User((int)$row['actor']);if($actor->guest||$actor->block||!$actor->authorise('core.admin','com_nicodewebmonitor')||!$actor->authorise('core.manage','com_nicodewebmonitor')){$this->db->setQuery("UPDATE #__nwm_report_plans SET enabled=0,last_state='revoked' WHERE id=".(int)$row['id'])->execute();continue;}
                // Reserve this period and advance its schedule before any possible SMTP effect.
                $this->db->setQuery("UPDATE #__nwm_report_plans SET last_state='uncertain',last_run=".time().',next_run='.(time()+(int)$row['frequency']).' WHERE id='.(int)$row['id'])->execute();$state='uncertain';
                $sending=false;$generated=false;
                try{
                    $format=$row['format'];if(!isset(ReportExports::FORMATS[$format]))throw new \RuntimeException('Invalid saved report format');
                    $design=$row['definition']===null?ReportDesign::defaults():ReportDesign::clean(json_decode($row['definition'],true,16,JSON_THROW_ON_ERROR));
                    $bytes=(new ReportExports($this->db,$actor))->portfolio($row['client'],(int)$row['days'],$format,$design);
                    $generated=true;
                    if($this->sender){$sending=true;$ok=($this->sender)($row['recipient'],$bytes,['format'=>$format,'filename'=>'nicode-web-monitor.'.$format,'mime'=>ReportExports::FORMATS[$format]])===true;}
                    else{
                        $mail=Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();if($mail->Mailer!=='smtp'||!in_array($mail->SMTPSecure,['tls','ssl'],true))throw new \RuntimeException('TLS SMTP required');
                        $mail->SMTPAutoTLS=false;$mail->Timeout=5;$mail->Timelimit=5;$mail->addRecipient($row['recipient']);$mail->setSubject('Nicode Web Monitor · Informe programado');$mail->setBody('Resumen fechado de los datos conservados. La cobertura pública excluye intervalos sin observación.');$mail->addStringAttachment($bytes,'nicode-web-monitor.'.$format,'base64',explode(';',ReportExports::FORMATS[$format])[0]);$mail->isHtml(false);$sending=true;$ok=$mail->send()===true;
                    }$state=$ok?'accepted':'not_accepted';
                }catch(\Throwable){if(!$sending)$state=$generated?'delivery_blocked':'generation_failed';}
                $this->db->setQuery('UPDATE #__nwm_report_plans SET last_state='.$this->db->quote($state).($state==='uncertain'?',enabled=0':'').' WHERE id='.(int)$row['id'])->execute();return ['status'=>$state,'processed'=>1];
            }return ['status'=>'idle','processed'=>0];
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
