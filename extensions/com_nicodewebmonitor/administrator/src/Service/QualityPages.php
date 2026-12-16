<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

final class QualityPages
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    public function all(int $site):array
    {
        SiteAccess::permit($this->user,$site,'nwm.quality');$rows=$this->db->setQuery('SELECT * FROM #__nwm_quality_pages WHERE site='.$site.' ORDER BY id',0,20)->loadAssocList();
        foreach($rows as &$r){$r['id']=(int)$r['id'];$r['enabled']=(bool)$r['enabled'];}unset($r);
        if(!in_array('/',array_column($rows,'path'),true))array_unshift($rows,['id'=>0,'site'=>$site,'label'=>'Portada','path'=>'/','enabled'=>true]);return $rows;
    }
    public function save(int $site,int $id,array $value,bool $confirmed):int
    {
        SiteAccess::permit($this->user,$site,'nwm.quality');if(!$confirmed||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('quality_confirmation_required');$def=QualityContract::definition($value);
        $this->db->transactionStart(true);try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');$all=$this->all($site);
            if($id&&!in_array($id,array_column($all,'id'),true))throw new \RuntimeException('quality_page_missing');
            foreach($all as $row)if($row['id']!==$id&&$row['path']===$def['path']&&$row['id']!==0)throw new \RuntimeException('quality_page_exists');
            $paths=array_column($all,'path');if(!$id&&!in_array($def['path'],$paths,true)&&count($paths)>=20)throw new \RuntimeException('quality_page_limit');
            $record=(object)(['site'=>$site]+$def);$record->enabled=(int)$record->enabled;
            if($id){$record->id=$id;$this->db->updateObject('#__nwm_quality_pages',$record,'id');}else{$this->db->insertObject('#__nwm_quality_pages',$record,'id');$id=(int)$record->id;}
            $this->db->transactionCommit(true);return $id;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
}
