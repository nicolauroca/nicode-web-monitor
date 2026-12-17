<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Nicode\Component\NicodeConnector\Administrator\Connection\PublicAddress;
use Nicode\Component\NicodeConnector\Administrator\Connection\SafeHttp;

final class MaintenancePermissions
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private ?\Closure $send=null){}
    public function state():array{
        $p=$this->params(false);$result=[];
        foreach(CapabilityPolicy::CAPABILITIES as $key=>$spec)$result[$key]=['label'=>$spec['label'],'allowed'=>(string)$p->get($spec['hash'],'')!=='','available'=>!in_array($key,['clonesource','clonetarget','updates','core','deployments','autoupdates','integrity'],true)||extension_loaded('zip')];
        return $result;
    }
    public function change(User $user,string $capability,bool $allow,bool $confirmed):void{
        if(!$confirmed||$user->guest||$user->block||!$user->authorise('core.manage','com_nicodeconnector')||!$user->authorise('core.admin','com_nicodeconnector'))throw new \RuntimeException('Access denied',403);
        if($allow&&in_array($capability,['clonesource','clonetarget','updates','core','deployments','autoupdates','integrity'],true)&&!extension_loaded('zip'))throw new \RuntimeException('zip_required');
        if($allow&&!$user->authorise('core.admin'))throw new \RuntimeException('Local super user required',403);
        $spec=CapabilityPolicy::get($capability);$lock=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('connection_busy');
        try{
            $p=$this->params(false);$c=$this->params(true);
            if(!$allow){$p->set($spec['hash'],'');$p->remove('grant_'.$capability);$c->remove('pending_grant_'.$capability);$this->save($p,$c);if($capability==='access')(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->db,\Joomla\CMS\Factory::getApplication()->get('secret')))->revokeAll();return;}
            if($c->get('connection_state')!=='connected'||!$c->get('connection_proof'))throw new \RuntimeException('reconnect_required');
            $uuid=$p->get('site_id');$pending=$c->get('pending_grant_'.$capability);
            if($pending){$grant=json_decode($this->vault->open($uuid.':grant:'.$capability,$pending),true,8,JSON_THROW_ON_ERROR);}
            else{
                if($capability==='access')(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->db,\Joomla\CMS\Factory::getApplication()->get('secret')))->revokeAll();
                $grant=['site_id'=>$uuid,'capability'=>$capability,'credential'=>bin2hex(random_bytes(32)),'grant_id'=>bin2hex(random_bytes(32))];
                $p->set($spec['hash'],hash('sha256',$grant['credential']));$p->set('grant_'.$capability,$grant['grant_id']);
                $c->set('pending_grant_'.$capability,$this->vault->seal($uuid.':grant:'.$capability,json_encode($grant,JSON_THROW_ON_ERROR)));
                $this->save($p,$c);
            }
            $proof=$this->vault->open($uuid,$c->get('connection_proof'));
            if($this->send){$receipt=($this->send)($c->get('central_url'),$grant,$proof);}
            elseif($c->get('connection_type')==='local'){
                \Joomla\CMS\Factory::getApplication()->bootComponent('com_nicodewebmonitor');
                $receipt=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CapabilityGrants($this->db,
                    new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault(\Joomla\CMS\Factory::getApplication()->get('secret'))))->claim($grant,$proof,true);
            }else{
                $url=PublicAddress::url($c->get('central_url'));$address=(new PublicAddress())->resolve($url);
                $reply=(new SafeHttp())->request($url.'/index.php?option=com_nicodewebmonitor&task=capability.claim','POST',
                    ['Content-Type'=>'application/json','Accept'=>'application/json','Authorization'=>'Bearer '.$proof],json_encode($grant,JSON_THROW_ON_ERROR),8192,15000,0,null,$address);
                $receipt=json_decode($reply['body'],true,8,JSON_THROW_ON_ERROR);
                if($reply['status']!==200)throw new \RuntimeException('grant_not_confirmed');
            }
            if(($receipt['ok']??false)!==true||($receipt['grant_id']??'')!==$grant['grant_id']||($receipt['site_id']??'')!==$uuid)throw new \RuntimeException('grant_not_confirmed');
            $c->remove('pending_grant_'.$capability);$this->save($p,$c);
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    private function params(bool $component):Registry{
        $where=$component?"type='component' AND element='com_nicodeconnector'":"type='plugin' AND folder='system' AND element='nicodewebmonitor'";
        return new Registry($this->db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult()??'{}');
    }
    private function save(Registry $plugin,Registry $component):void{
        $this->db->transactionStart();try{
            $this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($plugin->toString())." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
            $this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($component->toString())." WHERE type='component' AND element='com_nicodeconnector'")->execute();
            $this->db->transactionCommit();
        }catch(\Throwable $e){$this->db->transactionRollback();throw $e;}
    }
}
