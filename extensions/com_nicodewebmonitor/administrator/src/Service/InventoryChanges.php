<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Bounded change review, distinct from an audit or a malware scanner. */
final class InventoryChanges
{
    public function __construct(private DatabaseInterface $db,private User $user){}

    /** Internal persistence: caller holds the site row lock in InventoryStore's transaction. */
    public static function record(DatabaseInterface $db,int $site,?array $before,array $after):void
    {
        foreach(InventoryDiff::FIELDS as $category=>$fields){
            if($after['sections'][$category]['status']==='denied')$db->setQuery('DELETE FROM #__nwm_inventory_changes WHERE site='.$site.' AND category='.$db->quote($category))->execute();
        }
        foreach(InventoryDiff::compare($before,$after) as $change){
            $row=(object)['site'=>$site,'category'=>$change['category'],'kind'=>$change['kind'],'subject'=>json_encode($change['subject'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'field_name'=>$change['field'],'before_value'=>json_encode($change['before'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),'after_value'=>json_encode($change['after'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'observed_at'=>time(),'previous_collected_at'=>$before['collected_at'],'collected_at'=>$after['collected_at']];
            $db->insertObject('#__nwm_inventory_changes',$row);
        }
        $cutoff=$db->setQuery('SELECT id FROM #__nwm_inventory_changes WHERE site='.$site.' ORDER BY id DESC',999,1)->loadResult();
        if($cutoff)$db->setQuery('DELETE FROM #__nwm_inventory_changes WHERE site='.$site.' AND id<'.(int)$cutoff)->execute();
        $db->setQuery('DELETE FROM #__nwm_inventory_changes WHERE site='.$site.' AND observed_at<'.(time()-90*86400))->execute();
    }

    public function listing(int $site,string $filter='pending',int $page=1):array
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');
        if(!in_array($filter,['pending','all'],true))throw new \InvalidArgumentException('Invalid change filter');
        $where='site='.$site.($filter==='pending'?' AND reviewed_at=0':'');
        $total=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_inventory_changes WHERE '.$where)->loadResult();
        $pages=max(1,(int)ceil($total/25));$page=max(1,min($page,$pages));
        $rows=$this->db->setQuery('SELECT * FROM #__nwm_inventory_changes WHERE '.$where.' ORDER BY id DESC',($page-1)*25,25)->loadAssocList();
        return ['rows'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages,'filter'=>$filter,'revision'=>self::revision($rows)];
    }

    public static function revision(array $rows):string
    {
        usort($rows,static fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);
        return hash('sha256',json_encode(array_map(static fn($r)=>array_intersect_key($r,array_flip(['id','site','category','kind','subject','field_name','before_value','after_value','collected_at','previous_collected_at'])), $rows),JSON_THROW_ON_ERROR));
    }

    public function detail(int $site,int $id):?array
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');
        return $this->db->setQuery('SELECT * FROM #__nwm_inventory_changes WHERE site='.$site.' AND id='.max(0,$id))->loadAssoc()?:null;
    }

    /** Exact displayed IDs only; newer observations are never implicitly acknowledged. */
    public function review(int $site,array $ids,string $revision,bool $confirmed):int
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');
        if(!$confirmed||!$ids||count($ids)>25||!array_is_list($ids)||count(array_unique($ids,SORT_REGULAR))!==count($ids)
            ||array_filter($ids,static fn($id)=>!is_int($id)||$id<1)||!preg_match('/^[a-f0-9]{64}$/D',$revision))throw new \InvalidArgumentException('Exact change review required');
        $this->db->transactionStart(true);
        try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');
            $where='site='.$site.' AND id IN ('.implode(',',$ids).')';
            $rows=$this->db->setQuery('SELECT * FROM #__nwm_inventory_changes WHERE '.$where)->loadAssocList();
            if(count($rows)!==count($ids)||!hash_equals(self::revision($rows),$revision))throw new \RuntimeException('Changes no longer available');
            $this->db->setQuery('UPDATE #__nwm_inventory_changes SET reviewed_at='.time().',reviewed_by='.(int)$this->user->id.' WHERE '.$where.' AND reviewed_at=0')->execute();
            $count=$this->db->getAffectedRows();if($count)(new Audit($this->db))->record($site,$this->user,'inventory_changes_reviewed','complete');
            $this->db->transactionCommit(true);return $count;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
}
