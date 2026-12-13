<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;

/** Local consent is proved against the independently installed Conector before Central accepts a secret. */
final class CapabilityGrants
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private ?\Closure $verify=null){}

    public function claim(array $input,string $proof,bool $local=false):array
    {
        $grant=CapabilityPolicy::validateGrant($input);
        $site=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE site_id='.$this->db->quote($grant['site_id']))->loadAssoc();
        if(!$site||!preg_match('/^[a-f0-9]{64}$/D',$proof)
            ||!hash_equals($this->vault->open($site['site_id'],$site['credential']),$proof)
            ||($local!==($site['connection_type']==='local')))throw new \RuntimeException('grant_denied');
        $spec=CapabilityPolicy::get($grant['capability']);
        if(hash_equals($proof,$grant['credential']))throw new \RuntimeException('grant_denied');
        if($this->verify){$valid=($this->verify)($site,$grant);}
        elseif($local){
            $params=json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true);
            $valid=CapabilityPolicy::authenticate($grant['capability'],$grant['credential'],$params)
                &&($params['grant_'.$grant['capability']]??'')===$grant['grant_id'];
        }else{
            $url=$site['base_url'].'/index.php?option=com_nicodewebmonitor&task=capability.verify&'.http_build_query(['capability'=>$grant['capability'],'site_id'=>$site['site_id'],'grant_id'=>$grant['grant_id']]);
            $reply=(new SafeHttp())->request($url,'GET',['Accept'=>'application/json','Authorization'=>'Bearer '.$grant['credential']],null,8192,5000,0,null,$site['address']);
            $data=json_decode($reply['body'],true,8,JSON_THROW_ON_ERROR);
            $valid=$reply['status']===200&&($data['ok']??false)===true&&($data['site_id']??'')===$site['site_id']&&($data['grant_id']??'')===$grant['grant_id']&&($data['capability']??'')===$grant['capability'];
        }
        if(!$valid)throw new \RuntimeException('grant_denied');
        $sealed=$this->vault->seal($site['site_id'].$spec['suffix'],$grant['credential']);
        $this->db->transactionStart(true);
        try{
            $locked=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.(int)$site['id'].' FOR UPDATE')->loadAssoc();
            if(!$locked||$locked['site_id']!==$site['site_id']||$locked['credential']!==$site['credential']||$locked['base_url']!==$site['base_url']||$locked['address']!==$site['address']||$locked['connection_type']!==$site['connection_type'])throw new \RuntimeException('grant_denied');
            $old=$this->db->setQuery('SELECT grant_id FROM #__nwm_capability_grants WHERE site='.(int)$site['id'].' AND capability='.$this->db->quote($grant['capability']))->loadResult();
            if($old!==$grant['grant_id']){
                $this->db->setQuery('DELETE FROM #__nwm_capability_grants WHERE site='.(int)$site['id'].' AND capability='.$this->db->quote($grant['capability']))->execute();
                $row=(object)['site'=>(int)$site['id'],'capability'=>$grant['capability'],'grant_id'=>$grant['grant_id'],'credential'=>$sealed,'created_at'=>time(),'accepted_at'=>0];
                $this->db->insertObject('#__nwm_capability_grants',$row);
            }
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        return ['ok'=>true,'site_id'=>$site['site_id'],'capability'=>$grant['capability'],'grant_id'=>$grant['grant_id']];
    }

    public function pending(int $site,User $user):array
    {
        $this->permit($user);
        SiteAccess::permit($user,$site);
        return $this->db->setQuery('SELECT capability,grant_id,created_at,accepted_at FROM #__nwm_capability_grants WHERE site='.$site.' ORDER BY capability')->loadAssocList();
    }

    public function accept(int $site,string $capability,string $grantId,User $user,bool $confirmed):void
    {
        $this->permit($user);$spec=CapabilityPolicy::get($capability);
        SiteAccess::permit($user,$site,$spec['acl']);
        if(!$confirmed||!$user->authorise($spec['acl'],'com_nicodewebmonitor'))throw new \RuntimeException('grant_denied',403);
        $this->db->transactionStart(true);
        try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('grant_expired');
            $grant=$this->db->setQuery('SELECT * FROM #__nwm_capability_grants WHERE site='.$site.' AND capability='.$this->db->quote($capability).' FOR UPDATE')->loadAssoc();
            if(!$grant||$grant['grant_id']!==$grantId||(int)$grant['created_at']<time()-86400)throw new \RuntimeException('grant_expired');
            $table='#__nwm_'.$spec['table'].'_credentials';
            $this->db->setQuery('DELETE FROM '.$table.' WHERE site='.$site)->execute();
            { $insertRecord=(object)['site'=>$site,'credential'=>$grant['credential']]; $this->db->insertObject($table,$insertRecord); }
            $this->db->setQuery('UPDATE #__nwm_capability_grants SET accepted_at='.time().' WHERE site='.$site.' AND capability='.$this->db->quote($capability))->execute();
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    private function permit(User $user):void{
        if($user->guest||$user->block||!$user->authorise('core.manage','com_nicodewebmonitor')||!$user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
    }
}
