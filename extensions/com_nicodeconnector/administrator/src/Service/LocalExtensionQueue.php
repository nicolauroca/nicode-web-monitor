<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
/** Local root can cancel an unstarted extension queue even after revoking Central's permission. */
final class LocalExtensionQueue
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    private function settings():array{
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);
        return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);
    }
    public function pending():array{
        $p=$this->settings();$base=($p['update_storage']??'').'/prepared';if(!is_dir($base))return [];
        \Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($base,JPATH_ROOT);$dispatch=new M\ExtensionDispatch($this->db,$p);$result=[];$count=0;
        foreach(new \DirectoryIterator($base) as $entry){
            if($entry->isDot())continue;if(++$count>200)throw new \RuntimeException('Preparation limit');
            $op=$entry->getFilename();if($entry->isLink()||!$entry->isDir()||!preg_match('/^[a-z0-9-]{8,64}$/D',$op)||!is_file($entry->getPathname().'/queued.json'))continue;
            $state=$dispatch->status($op);if($state['status']==='queued')$result[]=['operation'=>$op,'name'=>(string)($this->db->setQuery('SELECT name FROM #__extensions WHERE extension_id='.(int)$state['plan']['extension_id'])->loadResult()?:'Extensión preparada'),'plan'=>$state['plan'],'revision'=>M\DeploymentPlan::hash($state['plan'])];
            if(count($result)>=50)break;
        }return $result;
    }
    public function cancel(string $operation,string $revision,bool $confirmed):void{
        $p=$this->settings();if(!$confirmed)throw new \RuntimeException('Confirmation required');
        (new M\ExtensionDispatch($this->db,$p))->cancel($operation,$revision);
    }
}
