<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Versioned, fixed API vocabulary. A token never authorizes a PHP task or arbitrary URL. */
final class ManagementApi
{
    public const SCOPES = [
        'sites.read'=>'core.manage', 'inventory.read'=>'core.manage',
        'changes.read'=>'nwm.monitor', 'incidents.read'=>'nwm.monitor',
        'quality.read'=>'nwm.quality', 'security.read'=>'nwm.security',
        'activity.read'=>'nwm.adminactivity',
        'inventory.refresh'=>'nwm.monitor', 'cache.clear'=>'nwm.actions',
        'backups.create'=>'nwm.backup', 'updates.queue'=>'nwm.update',
        'lifecycle.queue'=>'nwm.lifecycle',
    ];
    public const KINDS = ['inventory'=>'inventory.refresh','cache'=>'cache.clear',
        'backup'=>'backups.create','update'=>'updates.queue','lifecycle'=>'lifecycle.queue'];
    public const ERRORS = [
        'api_unauthorized'=>'Credencial no disponible, caducada o revocada.',
        'api_forbidden'=>'El permiso de esta clave o de su cuenta no permite este paso.',
        'api_invalid_request'=>'Revisa los campos y el formato de la petición.',
        'api_not_found'=>'Recurso no disponible para esta clave.',
        'api_confirmation_required'=>'Revisa el plan exacto y confirma antes de encolar.',
        'api_request_changed'=>'La identidad de petición ya se utilizó con otro contenido.',
        'api_plan_expired'=>'El plan ha caducado o su autorización ha cambiado.',
        'api_busy'=>'Hay otro paso en curso. Consulta el mismo intento.',
        'api_operation_blocked'=>'No se ha confirmado el paso. Revisa las protecciones en Central.',
    ];
    public static function id(mixed $id):string
    {
        if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('api_invalid_request');return $id;
    }
    public static function ids(mixed $ids):array
    {
        if(!is_array($ids)||!array_is_list($ids)||!$ids||count($ids)>100)throw new \InvalidArgumentException('api_invalid_request');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('api_invalid_request');$ids=array_values(array_unique($ids));sort($ids);return $ids;
    }
    public static function scopes(mixed $scopes):array
    {
        if(!is_array($scopes)||!array_is_list($scopes)||!$scopes||count($scopes)>count(self::SCOPES))throw new \InvalidArgumentException('api_invalid_request');
        foreach($scopes as $s)if(!is_string($s)||!isset(self::SCOPES[$s]))throw new \InvalidArgumentException('api_invalid_request');$scopes=array_values(array_unique($scopes));sort($scopes);return $scopes;
    }
    public static function fields(array $value,array $keys):void
    {
        if(array_diff(array_keys($value),$keys)||array_diff($keys,array_keys($value)))throw new \InvalidArgumentException('api_invalid_request');
    }
    public static function command(array $value):array
    {
        self::fields($value,['kind','sites','payload','scheduled_at']);if(!is_string($value['kind']))throw new \InvalidArgumentException('api_invalid_request');$scope=self::KINDS[$value['kind']??'']??throw new \InvalidArgumentException('api_invalid_request');
        $sites=self::ids($value['sites']);if(count($sites)>20||!is_int($value['scheduled_at'])||$value['scheduled_at']<0||!is_array($value['payload']))throw new \InvalidArgumentException('api_invalid_request');
        $p=$value['payload'];
        if(in_array($value['kind'],['inventory','cache'],true))self::fields($p,[]);
        elseif($value['kind']==='backup'){self::fields($p,['profile']);if(!is_int($p['profile'])||$p['profile']<1)throw new \InvalidArgumentException('api_invalid_request');}
        else{
            self::fields($p,['operation','review_hash']);if(count($sites)!==1||!is_string($p['operation'])||!preg_match($value['kind']==='lifecycle'?'/^lifecycle-[a-f0-9]{32}$/D':'/^[a-z0-9-]{8,64}$/D',$p['operation'])||!is_string($p['review_hash'])||!preg_match('/^[a-f0-9]{64}$/D',$p['review_hash']))throw new \InvalidArgumentException('api_invalid_request');$p=['operation'=>$p['operation'],'review_hash'=>$p['review_hash']];
        }
        return ['kind'=>$value['kind'],'scope'=>$scope,'sites'=>$sites,'payload'=>$p,'scheduled_at'=>$value['scheduled_at'],'intent_hash'=>''];
    }
    public static function fingerprint(array $value):string{return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR));}
}
