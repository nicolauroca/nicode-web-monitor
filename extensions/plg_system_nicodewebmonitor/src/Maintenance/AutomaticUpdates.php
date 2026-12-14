<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;

/** Independent automatic credential plus a local standing consent; never opens a window remotely. */
final class AutomaticUpdates
{
    public function __construct(private DatabaseInterface $db,private array $settings,private ?ProviderUpdates $provider=null){}
    public function handle(string $action,array $fields):array{
        $window=new AutomaticWindow($this->db,$this->settings);
        if($action==='automatic_status')return $window->status();
        $policy=$window->policy();
        if(!is_string($fields['revision']??null)||!hash_equals($policy['revision'],$fields['revision']))throw new \RuntimeException('automatic_consent_changed');
        $provider=$this->provider??new ProviderUpdates($this->db,new SafeHttp(),JVERSION,15000);
        if($action==='automatic_offers'){
            $id=filter_var($fields['extension_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new \InvalidArgumentException('Invalid extension');$window->extension($id);
            return ['items'=>array_values(array_map(static fn($offer)=>array_intersect_key($offer,array_flip(['extension_id','from','to','hash_algorithm'])),array_filter($provider->offers($id),static fn($offer)=>AutomaticUpdatePolicy::version($offer['from'],$offer['to'],$policy['level'])&&$offer['hash_algorithm']!=='')))];
        }
        if(in_array($action,['automatic_begin','automatic_prepare'],true)){
            if(!is_int($fields['extension_id']??null)||!is_string($fields['from']??null)||!is_string($fields['to']??null)||!is_string($fields['period']??null))throw new \InvalidArgumentException('Invalid automatic offer');
            if($action==='automatic_begin'){
                $window->extension($fields['extension_id']);
                if(!AutomaticUpdatePolicy::version($fields['from'],$fields['to'],$policy['level']))throw new \RuntimeException('automatic_extension_changed');
                $matches=array_values(array_filter($provider->offers($fields['extension_id']),static fn($offer)=>$offer['from']===$fields['from']&&$offer['to']===$fields['to']&&$offer['hash_algorithm']!==''));
                if(count($matches)!==1)throw new \RuntimeException('offer_changed_or_ambiguous');
                return $window->begin($fields['revision'],$fields['period'],$fields['extension_id'],$fields['from'],$fields['to']);
            }
            $claim=$window->claim($fields['revision'],$fields['period'],$fields['extension_id'],$fields['from'],$fields['to']);
            $settings=$this->settings;$settings['extension_window_until']=$claim['until'];$settings['writers_stopped']=true;$settings['recovery_verified']=true;
            return $provider->prepare($fields['extension_id'],$fields['from'],$fields['to'],$settings,(bool)Factory::getConfig()->get('offline'),$claim);
        }
        if($action==='automatic_queue'){
            $op=$fields['operation']??'';$hash=$fields['review_hash']??'';
            if(!is_string($op)||!preg_match('/^automatic-[a-f0-9]{32}$/D',$op)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \InvalidArgumentException('Invalid automatic review');
            $file=($this->settings['update_storage']??'').'/prepared/'.$op.'/permit.json';
            if(!is_file($file)||is_link($file)||filesize($file)>65536)throw new \RuntimeException('automatic_preparation_required');
            $permit=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);$window->assertPermit($permit);
            return (new ExtensionDispatch($this->db,$this->settings))->enqueue($op,$hash);
        }
        throw new \InvalidArgumentException('Invalid automatic action');
    }
}
