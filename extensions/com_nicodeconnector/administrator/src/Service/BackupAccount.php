<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Usergroup;
use Joomla\CMS\Access\Rules;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
/** Local, explicit provisioning of an API-only account. No vendor password or archive access. */
final class BackupAccount
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault){}
    public function state():array{
        $row=$this->db->setQuery("SELECT manifest_cache FROM #__extensions WHERE type='component' AND element='com_akeebabackup' AND enabled=1")->loadResult();
        $version=$row?(json_decode($row,true)['version']??''):'';
        $p=$this->params();return ['version'=>$version,'compatible'=>$version!==''&&version_compare($version,'10.5.0','>='),'user'=>(int)$p->get('backup_service_user',0),'profiles'=>(array)$p->get('backup_profiles',[])];
    }
    public function setup(User $admin,array $profiles,bool $confirmed):void{
        if($admin->guest||$admin->block||!$admin->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Access denied',403);
        if(!$this->state()['compatible']||!$profiles||count($profiles)>20)throw new \RuntimeException('provider_not_available');
        $profiles=array_values(array_unique(array_map('intval',$profiles)));
        foreach($profiles as $id)if($id<1||!$this->db->setQuery('SELECT id FROM #__akeebabackup_profiles WHERE id='.$id)->loadResult())throw new \InvalidArgumentException('Invalid backup profile');
        $lock=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Busy');
        $this->db->transactionStart(true);try{
            $p=$this->params();$uid=(int)$p->get('backup_service_user',0);$gid=(int)$p->get('backup_service_group',0);
            if(!$uid){
                $group=new Usergroup($this->db);$group->parent_id=1;$group->title='Nicode Web Monitor · copias · '.substr(bin2hex(random_bytes(6)),0,12);
                if(!$group->check()||!$group->store())throw new \RuntimeException('Account unavailable');$gid=(int)$group->id;
                foreach(['root.1'=>['core.login.api'=>true,'core.login.admin'=>false,'core.login.site'=>false],
                    'com_akeebabackup'=>['core.manage'=>true,'core.api'=>true,'akeebabackup.backup'=>true,'akeebabackup.configure'=>false,'akeebabackup.download'=>false,'core.admin'=>false]] as $assetName=>$grants){
                    $asset=new TransactionalAsset($this->db);if(!$asset->loadByName($assetName))throw new \RuntimeException('Provider asset missing');$rules=json_decode((string)$asset->rules,true)?:[];
                    foreach($grants as $action=>$value)$rules[$action][(string)$gid]=$value;$asset->rules=(string)new Rules($rules);if(!$asset->store())throw new \RuntimeException('Account rules unavailable');
                }
                \Joomla\CMS\Access\Access::clearStatics();
                $account=new User();$name='nwm-backup-'.bin2hex(random_bytes(8));$password=bin2hex(random_bytes(32));
                $fields=['name'=>'Nicode Web Monitor · Copias API','username'=>$name,'email'=>$name.'@invalid.example','password'=>$password,'password2'=>$password,'groups'=>[$gid],'block'=>0,'sendEmail'=>0,'requireReset'=>0];
                if(!$account->bind($fields)||!$account->save())throw new \RuntimeException('Account unavailable');$uid=(int)$account->id;
            }
            $account=new User($uid);
            if(!str_starts_with($account->username,'nwm-backup-')||array_values(array_map('intval',$account->groups))!==[$gid]||$account->authorise('core.admin')||$account->authorise('core.login.admin')||$account->authorise('akeebabackup.configure','com_akeebabackup')||$account->authorise('akeebabackup.download','com_akeebabackup')||!$account->authorise('akeebabackup.backup','com_akeebabackup'))throw new \RuntimeException('Account permissions changed');
            // Explicit provisioning/renewal grants API entry only to this provider component.
            // Joomla's API dispatcher checks core.api independently of core.manage.
            if($account->authorise('core.api')||$account->authorise('core.login.site'))throw new \RuntimeException('Account permissions changed');
            $asset=new TransactionalAsset($this->db);if(!$asset->loadByName('com_akeebabackup'))throw new \RuntimeException('Provider asset missing');$rules=json_decode((string)$asset->rules,true)?:[];
            $rules['core.api'][(string)$gid]=true;$asset->rules=(string)new Rules($rules);if(!$asset->store())throw new \RuntimeException('Account rules unavailable');
            \Joomla\CMS\Access\Access::clearStatics();$account->clearAccessRights();if(!$account->authorise('core.api','com_akeebabackup'))throw new \RuntimeException('Provider API access unavailable');
            foreach([['user','token'],['api-authentication','token'],['webservices','akeebabackup']] as [$folder,$element]){
                $row=$this->db->setQuery('SELECT extension_id,params FROM #__extensions WHERE type=\'plugin\' AND folder='.$this->db->quote($folder).' AND element='.$this->db->quote($element))->loadAssoc();if(!$row)throw new \RuntimeException('Provider API plugin missing');
                $params=new Registry($row['params']);if($folder==='user'){$groups=(array)$params->get('allowedUserGroups',[8]);if($groups)$params->set('allowedUserGroups',array_values(array_unique([...array_map('intval',$groups),$gid])));}
                $this->db->setQuery('UPDATE #__extensions SET enabled=1,params='.$this->db->quote($params->toString()).' WHERE extension_id='.(int)$row['extension_id'])->execute();
            }
            $seed=random_bytes(32);$token=base64_encode('sha256:'.$uid.':'.hash_hmac('sha256',$seed,Factory::getApplication()->get('secret')));
            $this->db->setQuery("DELETE FROM #__user_profiles WHERE user_id=".$uid." AND profile_key IN ('joomlatoken.token','joomlatoken.enabled')")->execute();
            foreach(['token'=>base64_encode($seed),'enabled'=>'1'] as $key=>$value){ $insertRecord=(object)['user_id'=>$uid,'profile_key'=>'joomlatoken.'.$key,'profile_value'=>$value,'ordering'=>1]; $this->db->insertObject('#__user_profiles',$insertRecord); }
            $this->db->setQuery('UPDATE #__users SET block=0 WHERE id='.$uid)->execute();
            $p->set('backup_service_user',$uid);$p->set('backup_service_group',$gid);$p->set('backup_api_token',$this->vault->seal('akeeba-api',$token));$p->set('backup_profiles',$profiles);
            $url=rtrim(\Joomla\CMS\Uri\Uri::root(),'/');\Nicode\Component\NicodeConnector\Administrator\Connection\SafeHttp::url($url);$p->set('backup_api_base',$url);
            $this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($p->toString())." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function profiles():array{if(!$this->state()['compatible'])return [];return $this->db->setQuery('SELECT id,description FROM #__akeebabackup_profiles ORDER BY id',0,200)->loadAssocList();}
    private function params():Registry{return new Registry($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}');}
}
