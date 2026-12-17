<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;

final class FileConsent
{
    public function __construct(private DatabaseInterface $db,private User $user,#[\SensitiveParameter] private string $secret){}
    private function permit():void {$fresh=new User((int)$this->user->id);if($fresh->guest||$fresh->block||$fresh->requireReset||!$fresh->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function native():M\NativeRemoteFiles {return new M\NativeRemoteFiles($this->db,$this->secret);}
    public function state():array {
        $this->permit();$p=json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);return ['policy'=>$p['files_policy']??[],'roots'=>$this->native()->catalogue(),'pending'=>$this->native()->pending()];
    }
    public function save(array $roots,bool $write,bool $php,string $revision,bool $confirmed):void {
        $this->permit();if(!$confirmed||!array_is_list($roots)||count($roots)>20)throw new \RuntimeException('files_confirmation');foreach($roots as $root)if(!is_string($root))throw new \InvalidArgumentException('files_invalid');$roots=array_values(array_unique($roots));sort($roots);if(!$roots){$write=false;$php=false;}
        $key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('files_busy');
        try{$p=json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);if(($p['files_policy']['revision']??'')!==$revision)throw new \RuntimeException('files_changed');$available=array_column($this->native()->catalogue(),'root');foreach($roots as $root){M\RemoteFiles::root($root);if(!in_array($root,$available,true))throw new \RuntimeException('files_not_allowed');}
            $p['files_policy']=['actor'=>(int)$this->user->id,'revision'=>bin2hex(random_bytes(16)),'roots'=>$roots,'write'=>$write,'php'=>$php];$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function cancel(string $op,bool $confirmed):void {$this->permit();if(!$confirmed)throw new \RuntimeException('files_confirmation');$this->native()->cancel($op);}
    public function review(string $op):array {$this->permit();return $this->native()->localReview($op);}
    public function backups():array {$this->permit();return $this->native()->localBackups();}
    public function backup(string $op):array {$this->permit();return $this->native()->localBackup($op);}
    public function resolve(string $op,string $hash,bool $confirmed):void {$this->permit();if(!$confirmed)throw new \RuntimeException('files_confirmation');$this->native()->resolveLocal($op,$hash);}
}
