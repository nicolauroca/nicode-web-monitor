<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
/** Central keeps a durable operation before contacting the locally allowed backup provider. */
final class ProviderBackups
{
    public function __construct(private DatabaseInterface $db,private User $user,private GuidedMaintenance $transport){}
    public function begin(int $site,int $profile,bool $confirmed):string{
        SiteAccess::permit($this->user,$site,'nwm.backup');if(!$confirmed||$profile<1||!DurableDispatch::ready($this->db))throw new \RuntimeException('Confirmation and autocommit required');
        $op='provider-'.bin2hex(random_bytes(16));
        { $insertRecord=(object)['operation'=>$op,'site'=>$site,'profile'=>$profile,'status'=>'uncertain','updated_at'=>time()]; $this->db->insertObject('#__nwm_provider_backups',$insertRecord); }
        (new Audit($this->db))->record($site,$this->user,'backup_start','requested');
        try{$this->save($op,$this->transport->call($site,'backups','backup_start',['operation'=>$op,'profile'=>$profile],true,true));}catch(\Throwable){}
        return $op;
    }
    public function step(string $op,bool $advance,bool $confirmed,int $expectedStep):void{
        if(!preg_match('/^provider-[a-f0-9]{32}$/D',$op)||($advance&&!$confirmed)||!DurableDispatch::ready($this->db))throw new \InvalidArgumentException();
        $row=$this->db->setQuery('SELECT * FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op))->loadAssoc();if(!$row)throw new \RuntimeException('Operation missing');$site=(int)$row['site'];SiteAccess::permit($this->user,$site,'nwm.backup');
        if($advance&&($row['status']!=='running'||(int)$row['step']!==$expectedStep))throw new \RuntimeException('Read current backup state');
        if($advance)$this->db->setQuery("UPDATE #__nwm_provider_backups SET status='uncertain',updated_at=".time().' WHERE operation='.$this->db->quote($op))->execute();
        $result=$this->transport->call($site,'backups',$advance?'backup_step':'backup_status',['operation'=>$op]+($advance?['expected_step'=>$expectedStep]:[]),$advance,$confirmed);
        $this->save($op,$result);
    }
    private function save(string $op,array $result):void{
        if(($result['operation']??'')!==$op||!in_array($result['status']??'',['running','complete','failed','uncertain','not_found'],true)||!is_int($result['step']??null)||!is_int($result['progress']??null)||$result['progress']<0||$result['progress']>100)throw new \RuntimeException('Invalid provider receipt');
        $this->db->setQuery('UPDATE #__nwm_provider_backups SET status='.$this->db->quote($result['status']).',step='.(int)$result['step'].',progress='.(int)$result['progress'].',record_id='.(int)($result['record_id']??0).',updated_at='.time().' WHERE operation='.$this->db->quote($op))->execute();
        $completed=$result['completed_at']??0;
        if($result['status']==='complete'&&is_int($completed)&&$completed>0&&$completed<=time()+60){
            $row=$this->db->setQuery('SELECT site,profile FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op))->loadAssoc();
            $this->db->setQuery('INSERT INTO #__nwm_backup_completions (operation,site,profile,completed_at) VALUES ('.$this->db->quote($op).','.(int)$row['site'].','.(int)$row['profile'].','.$completed.') ON DUPLICATE KEY UPDATE completed_at=LEAST(completed_at,VALUES(completed_at))')->execute();
            $this->db->setQuery('DELETE FROM #__nwm_backup_completions WHERE site='.(int)$row['site'].' AND completed_at<'.(time()-90*86400))->execute();
        }
    }
    public function recent(int $site):array{SiteAccess::permit($this->user,$site,'nwm.backup');return $this->db->setQuery('SELECT operation,profile,status,step,progress,record_id,updated_at FROM #__nwm_provider_backups WHERE site='.$site.' ORDER BY updated_at DESC',0,50)->loadAssocList();}
}
