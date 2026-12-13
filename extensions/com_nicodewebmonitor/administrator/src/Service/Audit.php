<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\User\User;
/** Contains identifiers and outcomes only; application administrators can alter this database. */
final class Audit
{
    public function __construct(private DatabaseInterface $db){}
    public function record(int $site,User $user,string $action,string $outcome):void{
        if(!preg_match('/^[a-z_]{1,64}$/D',$action)||!in_array($outcome,['requested','complete','uncertain','denied'],true))throw new \InvalidArgumentException();
        { $insertRecord=(object)['site'=>$site,'actor'=>(int)$user->id,'action'=>$action,'outcome'=>$outcome,'created_at'=>time()]; $this->db->insertObject('#__nwm_audit',$insertRecord); }
        $this->db->setQuery('DELETE FROM #__nwm_audit WHERE created_at<'.(time()-366*86400))->execute();
    }
    public function recent(int $site,User $user):array{SiteAccess::permit($user,$site);return $this->db->setQuery('SELECT actor,action,outcome,created_at FROM #__nwm_audit WHERE site='.$site.' ORDER BY id DESC',0,100)->loadAssocList();}
}
