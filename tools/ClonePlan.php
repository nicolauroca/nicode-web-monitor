<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/JoomlaRuntime.php';
use Nicode\Connection\PublicAddress;

/** Fixed bindings used after a direct attestation of the receiver. No paths or credentials in this DTO. */
final class ClonePlan
{
    public static function hash(array $value):string {return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}
    public static function binding(array $value):array {
        $keys=['operation','source_site','target_site','slot','source_url','target_url','receiver_key','receiver_nonce','source_revision','target_revision','issued_at','expires_at'];
        if(array_diff(array_keys($value),$keys)||array_diff($keys,array_keys($value)))throw new \RuntimeException('clone_plan_invalid');$p=[];
        foreach($keys as $key){$v=$value[$key];if(in_array($key,['issued_at','expires_at'],true)){if(!is_int($v)||$v<1577836800)throw new \RuntimeException('clone_plan_invalid');}
            else{if(!is_string($v)||strlen($v)>2048)throw new \RuntimeException('clone_plan_invalid');$valid=match($key){'operation'=>(bool)preg_match('/^clone-[a-f0-9]{32}$/D',$v),'source_site','target_site'=>(bool)preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$v),'slot','source_revision','target_revision'=>(bool)preg_match('/^[a-f0-9]{32}$/D',$v),'receiver_nonce'=>(bool)preg_match('/^[a-f0-9]{64}$/D',$v),'source_url','target_url'=>PublicAddress::url($v)===$v,'receiver_key'=>is_string(CloneCrypto::receiverKey($v)),default=>false};if(!$valid)throw new \RuntimeException('clone_plan_invalid');}$p[$key]=$v;
        }
        if($p['expires_at']<=$p['issued_at']||$p['expires_at']-$p['issued_at']>14400)throw new \RuntimeException('clone_plan_invalid');return $p;
    }
    public static function active(array $binding,int $now):void {$p=self::binding($binding);if($p['issued_at']>$now+30||$p['expires_at']<$now)throw new \RuntimeException('clone_plan_expired');}
    public static function environment(array $value):array {
        $keys=['joomla','php','database_family','database_version','prefix','bits'];if(array_diff(array_keys($value),$keys)||array_diff($keys,array_keys($value)))throw new \RuntimeException('clone_environment_invalid');$out=[];
        foreach($keys as $key){$v=$value[$key];if($key==='bits'){if($v!==64)throw new \RuntimeException('clone_environment_invalid');}
            else{if(!is_string($v)||strlen($v)>128)throw new \RuntimeException('clone_environment_invalid');$ok=match($key){'joomla'=>JoomlaRuntime::supported($v),'php'=>(bool)preg_match('/^8\.[3-9]\.[0-9]+$/D',$v),'database_family'=>in_array($v,['mysql','mariadb'],true),'database_version'=>(bool)preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+ ][A-Za-z0-9_.+ -]+)?$/D',$v),'prefix'=>CloneDatabaseContract::prefix($v)===$v,default=>false};if(!$ok)throw new \RuntimeException('clone_environment_invalid');}$out[$key]=$v;
        }return $out;
    }
    public static function compatible(array $source,array $target):array {
        $s=self::environment($source);$t=self::environment($target);$minor=static fn($v)=>implode('.',array_slice(explode('.',$v),0,2));$version=static function($v){preg_match('/^[0-9]+\.[0-9]+\.[0-9]+/',$v,$m);return $m[0];};
        $checks=['php'=>$minor($s['php'])===$minor($t['php'])&&version_compare($t['php'],$s['php'],'>='),'database_family'=>$s['database_family']===$t['database_family'],'database_version'=>explode('.',$s['database_version'])[0]===explode('.',$t['database_version'])[0]&&version_compare($version($t['database_version']),$version($s['database_version']),'>=')];return ['allowed'=>!in_array(false,$checks,true),'checks'=>$checks];
    }
}
