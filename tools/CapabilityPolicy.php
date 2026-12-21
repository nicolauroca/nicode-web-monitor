<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Fixed capabilities: no generic command, filesystem or arbitrary configuration API. */
final class CapabilityPolicy
{
    public const LIFECYCLE_ERRORS=[
        'local_maintenance_window_required'=>'Prepara una ventana manual vigente, con el sitio offline, otros escritores detenidos y recuperación comprobada.',
        'action_not_permitted'=>'El Conector no autoriza esta acción e identidad. Revisa su alcance local y la credencial aceptada.',
        'lifecycle_protected'=>'Este elemento está protegido o pertenece al núcleo, al acceso o al propio monitor. Usa su administración local.',
        'lifecycle_choose_package'=>'Selecciona el paquete propietario para retirar todos sus hijos de forma coherente.',
        'lifecycle_package_changed'=>'El paquete y sus hijos no coinciden con el manifiesto. Revisa la instalación local antes de retirarlo.',
        'lifecycle_unknown_dependencies'=>'Existe una declaración de dependencias que no se puede interpretar con seguridad. Revisa el contrato del fabricante localmente.',
        'lifecycle_dependency_missing'=>'Falta una dependencia declarada. Resuélvela en el Joomla local antes de activar la extensión.',
        'lifecycle_dependency_disabled'=>'Una dependencia declarada está desactivada. Revisa primero su estado en el sitio.',
        'lifecycle_required_elsewhere'=>'Otra extensión requiere este elemento. Revisa sus consumidores localmente antes de desactivarlo o retirarlo.',
        'lifecycle_template_in_use'=>'La plantilla está en uso, es predeterminada o tiene hijas. Revisa sus asignaciones antes de cambiarla.',
        'lifecycle_already_desired'=>'La extensión ya tiene el estado solicitado. Actualiza el catálogo para seleccionar un cambio real.',
        'lifecycle_manifest_unavailable'=>'No se puede comprobar un manifiesto instalado. Revisa sus archivos y permisos en el sitio.',
        'lifecycle_inventory_limit'=>'La instalación supera el límite de inventario o manifiestos para esta revisión. Usa la administración local.',
        'lifecycle_reference_limit'=>'Hay demasiadas referencias para revisarlas dentro del límite admitido. Usa la administración local.',
        'lifecycle_unsupported'=>'Este tipo de extensión no admite la acción solicitada desde Central. Usa la administración local.',
    ];
    public const ACTIONS=['clone_source_options'=>['clonesource','GET'],'clone_source_prepare'=>['clonesource','POST'],'clone_source_status'=>['clonesource','GET'],'clone_source_queue'=>['clonesource','POST'],'clone_source_cancel'=>['clonesource','POST'],'clone_target_options'=>['clonetarget','GET'],'clone_target_prepare'=>['clonetarget','POST'],'clone_target_receive'=>['clonetarget','POST'],'clone_target_status'=>['clonetarget','GET'],'clone_target_queue'=>['clonetarget','POST'],'clone_target_cancel'=>['clonetarget','POST'],'files_roots'=>['files','GET'],'files_list'=>['files','POST'],'files_read'=>['files','POST'],'files_prepare'=>['filemanage','POST'],'files_restore'=>['filemanage','POST'],'files_status'=>['filemanage','GET'],'files_queue'=>['filemanage','POST'],'files_cancel'=>['filemanage','POST'],'users_list'=>['users','POST'],'users_detail'=>['users','GET'],'users_options'=>['users','GET'],'users_prepare'=>['usermanage','POST'],'users_status'=>['usermanage','GET'],'users_queue'=>['usermanage','POST'],'users_cancel'=>['usermanage','POST'],'activity_feed'=>['adminactivity','GET'],'access_options'=>['access','GET'],'access_issue'=>['access','POST'],'access_status'=>['access','GET'],'access_cancel'=>['access','POST'],'security_options'=>['security','GET'],'security_start'=>['security','POST'],'security_status'=>['security','GET'],'security_cancel'=>['security','POST'],'security_review'=>['security','POST'],'integrity_start'=>['integrity','POST'],'integrity_status'=>['integrity','GET'],'integrity_cancel'=>['integrity','POST'],'lifecycle_catalog'=>['lifecycle','GET'],'lifecycle_prepare'=>['lifecycle','POST'],'lifecycle_status'=>['lifecycle','GET'],'lifecycle_queue'=>['lifecycle','POST'],'lifecycle_cancel'=>['lifecycle','POST'],'automatic_status'=>['autoupdates','GET'],'automatic_offers'=>['autoupdates','GET'],'automatic_begin'=>['autoupdates','POST'],'automatic_prepare'=>['autoupdates','POST'],'automatic_queue'=>['autoupdates','POST'],'offers'=>['updates','GET'],'prepare_update'=>['updates','POST'],'core_offers'=>['core','GET'],'core_prepare'=>['core','POST'],'core_cancel'=>['core','POST'],
        'cache_clear'=>['actions','POST'],'config_preview'=>['actions','GET'],'config_apply'=>['actions','POST'],
        'backup_profiles'=>['backups','GET'],'backup_start'=>['backups','POST'],'backup_step'=>['backups','POST'],'backup_status'=>['backups','GET'],
        'deploy_prepare'=>['deployments','POST'],'deploy_status'=>['deployments','GET'],'deploy_queue'=>['deployments','POST'],'deploy_cancel'=>['deployments','POST']];
    public const CAPABILITIES=[
        'clonesource'=>['label'=>'Preparar y exportar copias privadas del sitio','hash'=>'clone_source_token_hash','table'=>'clone_source','suffix'=>':clone-source','acl'=>'nwm.clonesource'],
        'clonetarget'=>['label'=>'Crear copias privadas en destinos locales aprobados','hash'=>'clone_target_token_hash','table'=>'clone_target','suffix'=>':clone-target','acl'=>'nwm.clonetarget'],
        'files'=>['label'=>'Consultar archivos de las carpetas permitidas','hash'=>'files_token_hash','table'=>'file_read','suffix'=>':file-read','acl'=>'nwm.files'],
        'filemanage'=>['label'=>'Editar y restaurar archivos permitidos','hash'=>'file_manage_token_hash','table'=>'file_write','suffix'=>':file-write','acl'=>'nwm.filemanage'],
        'users'=>['label'=>'Consultar usuarios frontend permitidos','hash'=>'users_token_hash','table'=>'user_directory','suffix'=>':user-directory','acl'=>'nwm.users'],
        'usermanage'=>['label'=>'Gestionar usuarios frontend permitidos','hash'=>'user_manage_token_hash','table'=>'user_management','suffix'=>':user-management','acl'=>'nwm.usermanage'],
        'access'=>['label'=>'Acceso temporal al administrador con MFA','hash'=>'access_token_hash','table'=>'access','suffix'=>':access','acl'=>'nwm.access'],
        'adminactivity'=>['label'=>'Consultar actividad administrativa permitida','hash'=>'activity_token_hash','table'=>'admin_activity','suffix'=>':admin-activity','acl'=>'nwm.adminactivity'],
        'security'=>['label'=>'Consultar archivos y seguridad del sitio','hash'=>'security_token_hash','table'=>'security','suffix'=>':security','acl'=>'nwm.security'],
        'integrity'=>['label'=>'Consultar integridad de archivos de Joomla','hash'=>'integrity_token_hash','table'=>'integrity','suffix'=>':integrity','acl'=>'nwm.integrity'],
        'lifecycle'=>['label'=>'Activar, desactivar y desinstalar extensiones elegidas','hash'=>'lifecycle_token_hash','table'=>'lifecycle','suffix'=>':lifecycle','acl'=>'nwm.lifecycle'],
        'autoupdates'=>['label'=>'Actualizaciones recurrentes autorizadas','hash'=>'automatic_token_hash','table'=>'automatic_update','suffix'=>':automatic-update','acl'=>'nwm.autoupdate'],
        'updates'=>['label'=>'Actualizar extensiones','hash'=>'update_token_hash','table'=>'update','suffix'=>':update','acl'=>'nwm.update'],
        'core'=>['label'=>'Actualizar Joomla','hash'=>'core_token_hash','table'=>'core_update','suffix'=>':core-update','acl'=>'nwm.coreupdate'],
        'backups'=>['label'=>'Crear y consultar copias','hash'=>'backup_token_hash','table'=>'backup','suffix'=>':backup','acl'=>'nwm.backup'],
        'actions'=>['label'=>'Caché y ajustes permitidos','hash'=>'action_token_hash','table'=>'action','suffix'=>':actions','acl'=>'nwm.actions'],
        'deployments'=>['label'=>'Instalar y distribuir paquetes aprobados','hash'=>'deployment_token_hash','table'=>'deployment','suffix'=>':deployments','acl'=>'nwm.deploy'],
    ];
    public static function get(string $capability):array{return self::CAPABILITIES[$capability]??throw new \InvalidArgumentException('unknown_capability');}
    /** One canonical set for revocation, credential counts and separation checks. */
    public static function hashFields(bool $includeInventory=true):array{return [...($includeInventory?['token_hash']:[]),...array_column(self::CAPABILITIES,'hash')];}
    public static function authenticate(string $capability,string $token,array $params):bool{
        $spec=self::get($capability);$hash=$params[$spec['hash']]??'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($hash)||!hash_equals($hash,hash('sha256',$token)))return false;
        foreach(self::hashFields() as $key){if($key!==$spec['hash']&&($params[$key]??'')===$hash)return false;}
        return true;
    }
    public static function validateGrant(array $grant):array{
        $spec=self::get($grant['capability']??'');
        foreach(['credential','grant_id'] as $key)if(!is_string($grant[$key]??null)||!preg_match('/^[a-f0-9]{64}$/D',$grant[$key]))throw new \InvalidArgumentException('invalid_grant');
        if(!is_string($grant['site_id']??null)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$grant['site_id']))throw new \InvalidArgumentException('invalid_grant');
        return array_intersect_key($grant,array_flip(['site_id','capability','credential','grant_id']));
    }
}
