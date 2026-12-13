<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
final class Portfolio
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    public function read(int $site):array{SiteAccess::permit($this->user,$site);return $this->db->setQuery('SELECT * FROM #__nwm_site_metadata WHERE site='.$site)->loadAssoc()?:['site'=>$site,'client'=>'','tags'=>'[]','server_group'=>''];}
    public function save(int $site,string $label,string $client,array $tags,string $server):void{
        SiteAccess::permit($this->user,$site);if(!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        foreach([$label,$client,$server] as $text)if(strlen($text)>120||preg_match('/[\x00-\x1f\x7f]/',$text))throw new \InvalidArgumentException('Invalid site metadata');
        if(trim($label)===''||count($tags)>20)throw new \InvalidArgumentException('Invalid tags');
        foreach($tags as $tag)if(!is_string($tag)||strlen($tag)>32||preg_match('/[\x00-\x1f\x7f]/',$tag))throw new \InvalidArgumentException('Invalid tag');
        $this->db->transactionStart(true);try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');
            $this->db->setQuery('UPDATE #__nwm_sites SET label='.$this->db->quote(trim($label)).' WHERE id='.$site)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_site_metadata WHERE site='.$site)->execute();
            { $insertRecord=(object)['site'=>$site,'client'=>trim($client),'tags'=>json_encode(array_values(array_unique(array_filter(array_map('trim',$tags))))),'server_group'=>trim($server)]; $this->db->insertObject('#__nwm_site_metadata',$insertRecord); }
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
}
