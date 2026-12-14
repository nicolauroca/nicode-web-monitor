<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Fixed capabilities: no generic command, filesystem or arbitrary configuration API. */
final class CapabilityPolicy
{
    public const ACTIONS=['automatic_status'=>['autoupdates','GET'],'automatic_offers'=>['autoupdates','GET'],'automatic_begin'=>['autoupdates','POST'],'automatic_prepare'=>['autoupdates','POST'],'automatic_queue'=>['autoupdates','POST'],'offers'=>['updates','GET'],'prepare_update'=>['updates','POST'],'core_offers'=>['core','GET'],'core_prepare'=>['core','POST'],'core_cancel'=>['core','POST'],
        'cache_clear'=>['actions','POST'],'config_preview'=>['actions','GET'],'config_apply'=>['actions','POST'],
        'backup_profiles'=>['backups','GET'],'backup_start'=>['backups','POST'],'backup_step'=>['backups','POST'],'backup_status'=>['backups','GET'],
        'deploy_prepare'=>['deployments','POST'],'deploy_status'=>['deployments','GET'],'deploy_queue'=>['deployments','POST'],'deploy_cancel'=>['deployments','POST']];
    public const CAPABILITIES=[
        'autoupdates'=>['label'=>'Actualizaciones recurrentes autorizadas','hash'=>'automatic_token_hash','table'=>'automatic_update','suffix'=>':automatic-update','acl'=>'nwm.autoupdate'],
        'updates'=>['label'=>'Actualizar extensiones','hash'=>'update_token_hash','table'=>'update','suffix'=>':update','acl'=>'nwm.update'],
        'core'=>['label'=>'Actualizar Joomla','hash'=>'core_token_hash','table'=>'core_update','suffix'=>':core-update','acl'=>'nwm.coreupdate'],
        'backups'=>['label'=>'Crear y consultar copias','hash'=>'backup_token_hash','table'=>'backup','suffix'=>':backup','acl'=>'nwm.backup'],
        'actions'=>['label'=>'Caché y ajustes permitidos','hash'=>'action_token_hash','table'=>'action','suffix'=>':actions','acl'=>'nwm.actions'],
        'deployments'=>['label'=>'Instalar y distribuir paquetes aprobados','hash'=>'deployment_token_hash','table'=>'deployment','suffix'=>':deployments','acl'=>'nwm.deploy'],
    ];
    public static function get(string $capability):array{return self::CAPABILITIES[$capability]??throw new \InvalidArgumentException('unknown_capability');}
    public static function authenticate(string $capability,string $token,array $params):bool{
        $spec=self::get($capability);$hash=$params[$spec['hash']]??'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($hash)||!hash_equals($hash,hash('sha256',$token)))return false;
        foreach(['token_hash',...array_column(self::CAPABILITIES,'hash')] as $key){if($key!==$spec['hash']&&($params[$key]??'')===$hash)return false;}
        return true;
    }
    public static function validateGrant(array $grant):array{
        $spec=self::get($grant['capability']??'');
        foreach(['credential','grant_id'] as $key)if(!is_string($grant[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$grant[$key]))throw new \InvalidArgumentException('invalid_grant');
        if(!is_string($grant['site_id']??null)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$grant['site_id']))throw new \InvalidArgumentException('invalid_grant');
        return array_intersect_key($grant,array_flip(['site_id','capability','credential','grant_id']));
    }
}
