<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Only local global root stores provider credentials; key material is never returned to a view. */
final class QualitySettings
{
    public const PROVIDERS=['pagespeed','crux','webpagetest','gtmetrix'];
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function row(string $provider):array
    {
        if(!in_array($provider,self::PROVIDERS,true))throw new \InvalidArgumentException('quality_invalid_provider');
        $r=$this->db->setQuery('SELECT * FROM #__nwm_quality_providers WHERE provider='.$this->db->quote($provider))->loadAssoc();
        if(!$r)return ['provider'=>$provider,'enabled'=>false,'credential'=>'','options'=>['daily_limit'=>100],'catalog'=>[],'revision'=>'','updated_at'=>0];
        $r['enabled']=(bool)$r['enabled'];$r['options']=json_decode($r['options'],true,16,JSON_THROW_ON_ERROR);$r['catalog']=json_decode($r['catalog'],true,24,JSON_THROW_ON_ERROR);return $r;
    }
    public function public(string $provider):array
    {
        $this->permit();$r=$this->row($provider);$r['has_key']=$r['credential']!=='';unset($r['credential']);return $r;
    }
    public function access(string $provider):array
    {
        $this->permit();return $this->forWorker($provider);
    }
    /** Internal worker access after job actor/site/consent validation, never a controller route. */
    public function forWorker(string $provider):array
    {
        if($provider==='crux_history')$provider='crux';$r=$this->row($provider);
        $r['key']=$r['credential']!==''?$this->vault->open('quality-provider:'.$provider,$r['credential']):'';unset($r['credential']);return $r;
    }
    public function save(string $provider,#[\SensitiveParameter] string $key,bool $clear,bool $enabled,array $options,string $expected,bool $confirmed):void
    {
        $this->permit();if(!$confirmed)throw new \RuntimeException('quality_confirmation_required');$r=$this->row($provider);
        if($r['revision']!==$expected)throw new \RuntimeException('quality_settings_changed');
        if($key!==''&&(!preg_match('/^[A-Za-z0-9_.-]{8,256}$/D',$key)))throw new \InvalidArgumentException('quality_invalid_key');
        $limit=filter_var($options['daily_limit']??null,FILTER_VALIDATE_INT);if($limit===false||$limit<1||$limit>1000)throw new \InvalidArgumentException('quality_invalid_budget');
        $saved=['daily_limit'=>$limit];foreach(['mobile_location','desktop_location','mobile_browser','desktop_browser'] as $name)if(isset($options[$name])){
            if(!is_string($options[$name])||!preg_match('/^[A-Za-z0-9_:.-]{0,120}$/D',$options[$name]))throw new \InvalidArgumentException('quality_invalid_options');$saved[$name]=$options[$name];
        }
        $sealed=$clear?'':$r['credential'];if($key!=='')$sealed=$this->vault->seal('quality-provider:'.$provider,$key);
        if($enabled&&$provider!=='pagespeed'&&$sealed==='')throw new \RuntimeException('quality_key_required');
        $catalog=$key!==''||$clear?[]:$r['catalog'];
        if($enabled&&in_array($provider,['webpagetest','gtmetrix'],true)){
            $available=0;foreach(['mobile','desktop'] as $device)try{QualityCatalog::options($provider,$device,$saved,$catalog);$available++;}catch(\Throwable){}
            if(!$available)throw new \RuntimeException('quality_catalog_required');
        }
        $revision=QualityContract::hash(['provider'=>$provider,'enabled'=>$enabled,'options'=>$saved,'credential'=>$sealed]);
        $record=(object)['provider'=>$provider,'enabled'=>(int)$enabled,'credential'=>$sealed,'options'=>json_encode($saved,JSON_THROW_ON_ERROR),'catalog'=>json_encode($catalog,JSON_THROW_ON_ERROR),'revision'=>$revision,'updated_at'=>time()];
        $this->db->transactionStart(true);try{$old=$this->db->setQuery('SELECT revision FROM #__nwm_quality_providers WHERE provider='.$this->db->quote($provider).' FOR UPDATE')->loadResult();if(($old??'')!==$expected)throw new \RuntimeException('quality_settings_changed');$this->db->setQuery('DELETE FROM #__nwm_quality_providers WHERE provider='.$this->db->quote($provider))->execute();$this->db->insertObject('#__nwm_quality_providers',$record);$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function discover(string $provider,bool $confirmed,?QualityProviders $client=null):void
    {
        $this->permit();if(!$confirmed)throw new \RuntimeException('quality_confirmation_required');$r=$this->forWorker($provider);$catalog=($client??new QualityProviders())->catalog($provider,$r['key']);
        $this->db->setQuery('UPDATE #__nwm_quality_providers SET catalog='.$this->db->quote(json_encode($catalog,JSON_THROW_ON_ERROR)).',updated_at='.time().' WHERE provider='.$this->db->quote($provider).' AND revision='.$this->db->quote($r['revision']))->execute();
        if(!$this->db->getAffectedRows())throw new \RuntimeException('quality_settings_changed');
    }
}
