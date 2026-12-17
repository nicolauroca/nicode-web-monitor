<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Local correlation only. Unknown identities and ranges never clear a known incident. */
final class SecurityVulnerabilities
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $inventory=null,private ?\Closure $feedRequest=null){}
    private function site(int $site):array{SiteAccess::permit($this->user,$site,'nwm.security');$r=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadAssoc();return $r?:throw new \RuntimeException('Site missing');}
    private function permittedInventory(int $site):array{
        $inv=(new InventoryStore($this->db))->latest($site);$i=$inv['inventory']??[];$at=strtotime($i['collected_at']??'')?:0;
        if(($i['capabilities']['extension_advisories']??false)!==true||($i['sections']['extensions']['status']??'')!=='available')throw new \RuntimeException('security_advisories_denied');
        if($at<time()-900||$at>time()+60||($i['sections']['extensions']['data']['truncated']??false)!==false)throw new \RuntimeException('security_inventory_incomplete');return $i;
    }
    public function view(int $site):array{
        $s=$this->site($site);try{$this->permittedInventory($site);}catch(\Throwable){return ['status'=>'permission_or_inventory_required','checked_at'=>0,'data'=>[]];}
        $r=$this->db->setQuery('SELECT * FROM #__nwm_security_vulnerabilities WHERE site='.$site.' AND site_identity='.$this->db->quote($s['site_id']))->loadAssoc();if(!$r)return ['status'=>'not_checked','checked_at'=>0,'data'=>[]];$r['data']=json_decode($r['data'],true,32,JSON_THROW_ON_ERROR);if((int)$r['checked_at']<time()-86400)$r['status']='stale';return $r;
    }
    public function refresh(int $site,bool $confirmed):array{
        $s=$this->site($site);if(!$confirmed)throw new \RuntimeException('security_review_required');
        $res=$this->inventory?($this->inventory)($site):(new SiteRegistry($this->db,$this->vault,$this->user))->inspect($site);
        if(!($res['ok']??false))throw new \RuntimeException('security_inventory_incomplete');$i=$this->permittedInventory($site);
        $feed=(new SecurityFeed($this->db,$this->user,$this->feedRequest))->refresh();if(!$feed['enabled']||$feed['status']!=='available'||$feed['checked_at']<time()-86400){$this->db->setQuery("UPDATE #__nwm_security_vulnerabilities SET status='feed_unavailable' WHERE site=".$site)->execute();throw new \RuntimeException('security_feed_unavailable');}
        $extensions=$i['sections']['extensions']['data']['items'];$reviews=[];foreach($this->db->setQuery('SELECT * FROM #__nwm_security_vulnerability_reviews WHERE site='.$site)->loadAssocList() as $r)$reviews[$r['extension_key'].':'.$r['advisory_id']]=$r;
        $previous=$this->view($site);$data=JoomlaVel::evaluate($extensions,$feed['data'],$reviews);$data['published_at']=(int)$feed['published_at'];$data['feed_checked_at']=(int)$feed['checked_at'];$data['source']=JoomlaVel::SOURCE;
        $present=array_map([JoomlaVel::class,'key'],$extensions);$tracked=[];foreach($data['affected'] as $risk)$tracked[$risk['extension_key'].':'.$risk['advisory_id']]=$risk;$pending=[];
        foreach($previous['data']['tracked']??$previous['data']['affected']??[] as $old){$key=$old['extension_key'].':'.$old['advisory_id'];if(!in_array($old['extension_key'],$present,true)||in_array($key,$data['resolved'],true)||isset($tracked[$key]))continue;$tracked[$key]=$old;$pending[]=$old;}
        $data['tracked']=array_values($tracked);$data['pending_resolution']=$pending;
        $r=(object)['site'=>$site,'site_identity'=>$s['site_id'],'actor'=>(int)$this->user->id,'checked_at'=>time(),'feed_digest'=>$feed['digest'],'status'=>$data['truncated']?'incomplete':'observed','data'=>json_encode($data,JSON_THROW_ON_ERROR)];
        $this->db->setQuery('INSERT INTO #__nwm_security_vulnerabilities ('.implode(',',array_keys((array)$r)).') VALUES ('.implode(',',array_map(fn($v)=>$this->db->quote((string)$v),(array)$r)).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($k)=>$k.'=VALUES('.$k.')',array_diff(array_keys((array)$r),['site']))))->execute();
        $fault=null;if($data['affected'])$fault=true;elseif(!$data['truncated']&&!$data['tracked']&&($previous['data']['tracked']??$previous['data']['affected']??[]))$fault=false;
        (new Incidents($this->db,$this->user))->observe($site,'extension_vulnerabilities',$fault,'critical');return $this->view($site);
    }
    public function review(int $site,string $extension,string $advisory,string $digest,string $version,string $decision,string $reason,bool $confirmed):void{
        $this->site($site);SiteAccess::permit($this->user,$site,'nwm.securityreview');if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed||!in_array($decision,['affected','not_affected'],true))throw new \RuntimeException('security_review_required');
        $v=$this->view($site);$found=null;foreach([ ...($v['data']['affected']??[]),...($v['data']['candidates']??[])] as $r)if($r['extension_key']===$extension&&$r['advisory_id']===$advisory&&$r['item_digest']===$digest&&$r['version']===$version)$found=$r;
        $reason=SecurityContract::text($reason,240);if(!$found||mb_strlen($reason)<8)throw new \RuntimeException('security_review_changed');$this->permittedInventory($site);
        $r=(object)['site'=>$site,'extension_key'=>$extension,'advisory_id'=>$advisory,'item_digest'=>$digest,'version'=>$version,'decision'=>$decision,'reason'=>$reason,'actor'=>(int)$this->user->id,'reviewed_at'=>time(),'expires_at'=>time()+2592000];
        $this->db->setQuery('INSERT INTO #__nwm_security_vulnerability_reviews ('.implode(',',array_keys((array)$r)).') VALUES ('.implode(',',array_map(fn($v)=>$this->db->quote((string)$v),(array)$r)).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($k)=>$k.'=VALUES('.$k.')',array_diff(array_keys((array)$r),['site','extension_key','advisory_id']))))->execute();(new Audit($this->db))->record($site,$this->user,'security_advisory_reviewed','reviewed');
    }
}
