<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
/** Only this package's update site. Never relax Joomla's global minimum stability. */
final class ReleaseChannel
{
    public function __construct(private DatabaseInterface $db,private string $package){if(!in_array($package,['nicodemonitor','nicodeconnector'],true))throw new \InvalidArgumentException();}
    private function url(string $channel):string{if(!in_array($channel,['stable','development'],true))throw new \InvalidArgumentException();return 'https://raw.githubusercontent.com/nicolauroca/nicode-web-monitor/main/updates/'.($this->package==='nicodemonitor'?'central':'connector').'-'.$channel.'.xml';}
    public function state():string{
        $url=$this->db->setQuery("SELECT s.location FROM #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id JOIN #__extensions e ON e.extension_id=x.extension_id WHERE e.type='package' AND e.element=".$this->db->quote('pkg_'.$this->package).' ORDER BY s.update_site_id',0,1)->loadResult();
        return $url===$this->url('development')?'development':'stable';
    }
    public function save(User $user,string $channel,bool $confirmed):void{
        if($user->guest||$user->block||!$user->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Access denied',403);$url=$this->url($channel);
        $id=(int)$this->db->setQuery("SELECT extension_id FROM #__extensions WHERE type='package' AND element=".$this->db->quote('pkg_'.$this->package))->loadResult();if(!$id)throw new \RuntimeException('Install the complete package');
        $this->db->transactionStart(true);try{
            $this->db->setQuery('SELECT extension_id FROM #__extensions WHERE extension_id='.$id.' FOR UPDATE')->loadResult();
            $sites=$this->db->setQuery('SELECT s.update_site_id FROM #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id WHERE x.extension_id='.$id)->loadColumn();
            foreach($sites as $site){$count=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__update_sites_extensions WHERE update_site_id='.(int)$site)->loadResult();if($count!==1)throw new \RuntimeException('Shared update site refused');$this->db->setQuery('UPDATE #__update_sites SET location='.$this->db->quote($url).',last_check_timestamp=0,enabled=1 WHERE update_site_id='.(int)$site)->execute();}
            if(!$sites)throw new \RuntimeException('Package update site missing');$this->db->setQuery('DELETE FROM #__updates WHERE extension_id='.$id)->execute();
            $component=$this->package==='nicodemonitor'?'com_nicodewebmonitor':'com_nicodeconnector';$raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element=".$this->db->quote($component))->loadResult();$p=new \Joomla\Registry\Registry($raw??'{}');$p->set('release_channel',$channel);$this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($p->toString())." WHERE type='component' AND element=".$this->db->quote($component))->execute();$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
}
