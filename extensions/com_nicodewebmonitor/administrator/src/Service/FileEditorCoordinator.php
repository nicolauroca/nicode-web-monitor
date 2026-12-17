<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Durable metadata only: file paths and source text are not persisted in Central tables. */
final class FileEditorCoordinator
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null){}
    private function permit(int $site,bool $write=false):array {
        $this->user=new User((int)$this->user->id);if($this->user->requireReset)throw new \RuntimeException('Access denied',403);SiteAccess::permit($this->user,$site,'nwm.files');if($write)SiteAccess::permit($this->user,$site,'nwm.filemanage');
        $s=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$s)throw new \RuntimeException('files_unavailable');return $s;
    }
    private function call(int $site,string $action,array $fields=[]):array {
        [$cap,$method]=CapabilityPolicy::ACTIONS[$action];$write=$method==='POST';$this->permit($site,$cap==='filemanage');return $this->request?($this->request)($site,$action,$fields,$write):(new GuidedMaintenance($this->db,$this->vault,$this->user))->call($site,$cap,$action,$fields,$write,$write);
    }
    public function roots(int $site):array {return $this->call($site,'files_roots');}
    public function listing(int $site,string $root,string $path,int $page):array {RemoteFiles::root($root);RemoteFiles::path($path,true);return $this->call($site,'files_list',['root'=>$root,'path'=>$path,'page'=>$page]);}
    public function read(int $site,string $root,string $path):array {
        RemoteFiles::root($root);RemoteFiles::path($path);$r=$this->call($site,'files_read',['root'=>$root,'path'=>$path]);
        if(($r['root']??'')!==$root||($r['path']??'')!==$path||!is_string($r['text']??null)||strlen($r['text'])>RemoteFiles::MAX_BYTES||!mb_check_encoding($r['text'],'UTF-8')||hash('sha256',$r['text'])!==($r['sha256']??null))throw new \RuntimeException('files_changed');return $r;
    }
    private function row(string $op):array {
        RemoteFiles::operation($op);$r=$this->db->setQuery('SELECT * FROM #__nwm_file_operations WHERE operation='.$this->db->quote($op))->loadAssoc();if(!$r)throw new \RuntimeException('files_unavailable');$s=$this->permit((int)$r['site'],true);
        if($s['site_id']!==$r['site_identity']||((int)$r['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor')))throw new \RuntimeException('Access denied',403);return $r;
    }
    private function ingest(array $r,array $reply):array {
        if(($reply['operation']??'')!==$r['operation']||!in_array($reply['state']??'',['unknown','prepared','expired','queued','executing','verifying','complete','cancelled','revoked','reviewed','uncertain'],true)||!is_int($reply['expires_at']??null)||!is_string($reply['review_hash']??null)||strlen($reply['review_hash'])>64)throw new \RuntimeException('files_unavailable');$plan=$reply['plan']??null;
        if($plan!==null){if(!is_array($plan))throw new \RuntimeException('files_changed');RemoteFiles::receiptPlan($plan);
            $intent=array_intersect_key($plan,array_flip(['root','path','before_hash','after_hash','restores']));$intent=['root'=>$intent['root'],'path'=>$intent['path'],'before_hash'=>$intent['before_hash'],'after_hash'=>$intent['after_hash'],'restores'=>$intent['restores']];
            if($plan['intent']!==$r['intent']||RemoteFiles::hash($intent)!==$r['request_hash']||!preg_match('/^[a-f0-9]{64}$/D',$reply['review_hash'])||($r['review_hash']!==''&&!hash_equals($r['review_hash'],$reply['review_hash'])))throw new \RuntimeException('files_changed');
        }
        $this->db->setQuery('UPDATE #__nwm_file_operations SET state='.$this->db->quote($reply['state']).',review_hash='.$this->db->quote($plan?$reply['review_hash']:$r['review_hash']).',expires_at='.$reply['expires_at'].',updated_at='.time().' WHERE operation='.$this->db->quote($r['operation']))->execute();return $reply;
    }
    private function reserve(int $site,string $op,array $intent):bool {
        $s=$this->permit($site,true);RemoteFiles::operation($op);$hash=RemoteFiles::hash($intent);$old=$this->db->setQuery('SELECT * FROM #__nwm_file_operations WHERE operation='.$this->db->quote($op))->loadAssoc();if($old){$old=$this->row($op);if((int)$old['site']!==$site||!hash_equals($old['request_hash'],$hash))throw new \RuntimeException('files_changed');return false;}
        $this->db->setQuery("DELETE FROM #__nwm_file_operations WHERE updated_at<".(time()-2592000)." AND state IN ('complete','cancelled','revoked','reviewed','expired')")->execute();if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_file_operations WHERE site='.$site)->loadResult()>=250||(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_file_operations')->loadResult()>=2500)throw new \RuntimeException('files_busy');
        $r=(object)['operation'=>$op,'site'=>$site,'site_identity'=>$s['site_id'],'actor'=>(int)$this->user->id,'intent'=>$intent['restores']===''?'edit':'restore','request_hash'=>$hash,'state'=>'preparing','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_file_operations',$r);return true;
    }
    private function submit(int $site,string $op,string $action,array $fields):void {
        try{$this->ingest($this->row($op),$this->call($site,$action,$fields));}catch(\Throwable $e){$reason=isset(RemoteFiles::ERRORS[$e->getMessage()])?$e->getMessage():'';$this->db->setQuery("UPDATE #__nwm_file_operations SET state='uncertain',reason=".$this->db->quote($reason).' WHERE operation='.$this->db->quote($op))->execute();}
    }
    public function prepare(int $site,string $op,string $root,string $path,string $before,#[\SensitiveParameter] string $text,bool $confirmed):string {
        if(!$confirmed)throw new \RuntimeException('files_confirmation');RemoteFiles::root($root);RemoteFiles::path($path);RemoteFiles::digest($before);RemoteFiles::text($text,RemoteFiles::extension($path,true));$intent=['root'=>$root,'path'=>$path,'before_hash'=>$before,'after_hash'=>hash('sha256',$text),'restores'=>''];
        if($this->reserve($site,$op,$intent))$this->submit($site,$op,'files_prepare',['operation'=>$op,'root'=>$root,'path'=>$path,'before_hash'=>$before,'text'=>$text]);return $op;
    }
    public function restore(string $op,string $prior,bool $confirmed):string {
        if(!$confirmed)throw new \RuntimeException('files_confirmation');$old=$this->row($prior);$receipt=$this->view($prior)['receipt'];$p=$receipt['plan'];if($receipt['state']!=='complete'||!$p)throw new \RuntimeException('files_restore_changed');$intent=['root'=>$p['root'],'path'=>$p['path'],'before_hash'=>$p['after_hash'],'after_hash'=>$p['before_hash'],'restores'=>$prior];$site=(int)$old['site'];if($this->reserve($site,$op,$intent))$this->submit($site,$op,'files_restore',['operation'=>$op,'prior'=>$prior]);return $op;
    }
    public function view(string $op):array {$r=$this->row($op);return ['record'=>$r,'receipt'=>$this->ingest($r,$this->call((int)$r['site'],'files_status',['operation'=>$op]))];}
    public function confirm(string $op,string $hash,bool $confirmed):void {
        if(!$confirmed)throw new \RuntimeException('files_confirmation');$r=$this->row($op);$v=$this->view($op)['receipt'];$r=$this->row($op);
        if(hash_equals($r['review_hash'],$hash)&&in_array($v['state'],['queued','executing','verifying','complete','reviewed'],true))return;
        if(!hash_equals($r['review_hash'],$hash)||$v['plan']===null||$v['state']!=='prepared'||$v['expires_at']<time())throw new \RuntimeException('files_changed');$this->db->setQuery("UPDATE #__nwm_file_operations SET state='uncertain',updated_at=".time().' WHERE operation='.$this->db->quote($op))->execute();$this->ingest($r,$this->call((int)$r['site'],'files_queue',['operation'=>$op,'review_hash'=>$hash]));(new Audit($this->db))->record((int)$r['site'],$this->user,'files_queued','requested');
    }
    public function cancel(string $op,bool $confirmed):void {if(!$confirmed)throw new \RuntimeException('files_confirmation');$r=$this->row($op);$this->ingest($r,$this->call((int)$r['site'],'files_cancel',['operation'=>$op]));}
    public function recent(int $site):array {$this->permit($site,true);$out=[];foreach($this->db->setQuery('SELECT * FROM #__nwm_file_operations WHERE site='.$site.' ORDER BY updated_at DESC',0,50)->loadAssocList() as $r)if((int)$r['actor']===(int)$this->user->id||$this->user->authorise('core.admin','com_nicodewebmonitor'))$out[]=$r;return $out;}
    public function tick():array {
        if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||$this->user->block)throw new \RuntimeException('Access denied',403);
        foreach($this->db->setQuery("SELECT operation,site,actor FROM #__nwm_file_operations WHERE state IN ('preparing','queued','executing','verifying','uncertain','paused') AND updated_at<".(time()-60).' ORDER BY updated_at',0,25)->loadAssocList() as $r){
            $actor=new User((int)$r['actor']);if(!SiteAccess::allows($actor,(int)$r['site'],'nwm.filemanage')||!SiteAccess::allows($actor,(int)$r['site'],'nwm.files')){$this->db->setQuery("UPDATE #__nwm_file_operations SET state='paused',updated_at=".time().' WHERE operation='.$this->db->quote($r['operation']))->execute();continue;}
            try{$transport=new GuidedMaintenance($this->db,$this->vault,$actor,new ControlClient(timeoutMs:5000));$service=new self($this->db,$this->vault,$actor,fn($site,$a,$f,$write)=>$transport->call($site,'filemanage',$a,$f,$write,$write));$service->view($r['operation']);return ['status'=>'checked'];}catch(\Throwable){$this->db->setQuery('UPDATE #__nwm_file_operations SET updated_at='.time().' WHERE operation='.$this->db->quote($r['operation']))->execute();return ['status'=>'attention_required'];}
        }return ['status'=>'idle'];
    }
}
