<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Access\Rules;

/** Ordinary team accounts need explicit site membership in Joomla's asset tree. */
final class SiteAccess
{
    public const ACTIONS=['nwm.clonesource','nwm.clonetarget','nwm.files','nwm.filemanage','nwm.users','nwm.usermanage','nwm.access','nwm.adminactivity','nwm.siteview','nwm.security','nwm.securityreview','nwm.monitor','nwm.backup','nwm.update','nwm.quality','nwm.integrity','nwm.lifecycle','nwm.autoupdate','nwm.coreupdate','nwm.actions','nwm.deploy','core.delete'];
    public static function allows(User $user,int $site,string $action='core.manage'):bool{
        if($user->guest||$user->block||!$user->authorise('core.manage','com_nicodewebmonitor')||!$user->authorise($action,'com_nicodewebmonitor'))return false;
        if($user->authorise('core.admin'))return true;
        $asset='com_nicodewebmonitor.site.'.$site;
        if(!$user->authorise('core.admin','com_nicodewebmonitor')&&!$user->authorise('nwm.siteview',$asset))return false;
        return $user->authorise($action,$asset);
    }
    public static function permit(User $user,int $site,string $action='core.manage'):void{if(!self::allows($user,$site,$action))throw new \RuntimeException('Access denied',403);}
    public function __construct(private DatabaseInterface $db){}
    public function create(int $site,string $label,User $creator):void{
        if($this->row($site))return;
        $parent=(int)$this->db->setQuery("SELECT id FROM #__assets WHERE name='com_nicodewebmonitor'")->loadResult();if(!$parent)throw new \RuntimeException('Component asset missing');
        $asset=new TransactionalAsset($this->db);$asset->setLocation($parent,'last-child');$asset->name='com_nicodewebmonitor.site.'.$site;$asset->title=$label;
        $rules=[];foreach($creator->groups as $group)if((int)$group>1)$rules['nwm.siteview'][(string)$group]=true;
        $this->db->transactionStart(true);try{$asset->rules=(string)new Rules($rules);if(!$asset->check()||!$asset->store())throw new \RuntimeException('Site asset unavailable');$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        \Joomla\CMS\Access\Access::clearStatics();
    }
    public function row(int $site):?array{return $this->db->setQuery('SELECT id,rules FROM #__assets WHERE name='.$this->db->quote('com_nicodewebmonitor.site.'.$site))->loadAssoc()?:null;}
    public function assign(int $site,int $group,array $permissions,User $admin):void{
        if($admin->guest||$admin->block||!$admin->authorise('core.admin','com_nicodewebmonitor')||!$admin->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        if($group<=1||!$this->db->setQuery('SELECT id FROM #__usergroups WHERE id='.$group)->loadResult()||array_diff(array_keys($permissions),self::ACTIONS))throw new \InvalidArgumentException('Invalid site permission');
        $label=$this->db->setQuery('SELECT label FROM #__nwm_sites WHERE id='.$site)->loadResult();if(!$label)throw new \RuntimeException('Site missing');
        $this->create($site,$label,$admin);$row=$this->row($site);$rules=json_decode($row['rules'],true)??[];
        foreach(self::ACTIONS as $action)$rules[$action][(string)$group]=($permissions[$action]??false)===true;
        $asset=new TransactionalAsset($this->db);$asset->load((int)$row['id']);$asset->rules=(string)new Rules($rules);$this->db->transactionStart(true);try{if(!$asset->store())throw new \RuntimeException('Site permissions unavailable');$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        \Joomla\CMS\Access\Access::clearStatics();$admin->clearAccessRights();
    }
    public function remove(int $site):void{$row=$this->row($site);if($row){$asset=new TransactionalAsset($this->db);$asset->load((int)$row['id']);$this->db->transactionStart(true);try{if(!$asset->delete())throw new \RuntimeException('Site asset could not be removed');$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}\Joomla\CMS\Access\Access::clearStatics();}}
}
