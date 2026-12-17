<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/ClonePlan.php';require_once __DIR__.'/CloneCrypto.php';require_once __DIR__.'/CloneDatabaseContract.php';

/** Shared vocabulary; remote data never chooses a filesystem path, SQL account or executable handler. */
final class PrivateClone
{
    public const STATES=['prepared'=>'Preparado','expired'=>'Preparación caducada','queued'=>'En cola','capturing'=>'Capturando el origen','exported'=>'Origen cifrado disponible','receiving'=>'Recibiendo la copia','staging'=>'Validando los datos recibidos','review'=>'Pendiente de confirmar destino','extracting'=>'Creando archivos privados','extracted'=>'Archivos privados preparados','importing'=>'Creando la base de datos','imported'=>'Base de datos preparada','configuring'=>'Configurando identidad propia','verifying'=>'Verificando la copia','complete'=>'Copia privada verificada','cancelled'=>'Cancelado','revoked'=>'Autorización retirada','uncertain'=>'Captura sin confirmar','quarantined'=>'Revisión local necesaria','reviewed'=>'Cerrado tras revisión local'];
    public const ERRORS=[
        'clone_not_allowed'=>'El Conector no autoriza este rol de clonado. Revisa su permiso y credencial independientes.',
        'clone_confirmation'=>'Revisa el paso y marca su confirmación antes de continuar.',
        'clone_plan_invalid'=>'La preparación no tiene el formato esperado. Abre un intento nuevo desde Central.',
        'clone_plan_changed'=>'La revisión o el destino han cambiado. Consulta el mismo intento antes de continuar.',
        'clone_plan_expired'=>'Ha caducado la preparación. Revisa los efectos locales antes de iniciar otro intento.',
        'clone_profile_changed'=>'Ha cambiado el perfil local del destino. Revisa el intento en su Conector.',
        'clone_window_required'=>'Prepara en el origen una ventana manual vigente, offline, con los otros escritores detenidos y recuperación comprobada.',
        'clone_environment_changed'=>'Los entornos no coinciden con la revisión o la combinación de PHP/base de datos no está admitida.',
        'clone_destination_not_empty'=>'El directorio o la base de datos del destino contienen datos. El clonado solo utiliza destinos nuevos vacíos.',
        'clone_destination_changed'=>'El destino no coincide con los datos aprobados. Se conserva para revisión local sin repetir efectos.',
        'clone_database_permissions'=>'La cuenta de destino debe tener permisos únicamente sobre su base de datos exacta, sin permisos globales, roles ni delegación.',
        'clone_database_connection'=>'No se ha podido validar la conexión a la base de datos local del perfil. Revisa sus datos y TLS en el Conector del destino.',
        'clone_database_limit'=>'El tamaño o los límites de la base de datos impiden procesar esta copia.',
        'clone_database_changed'=>'El esquema del origen ha cambiado durante la captura. Detén sus otros escritores y revisa el intento.',
        'clone_file_changed'=>'Han cambiado archivos durante la captura o verificación. Revisa los escritores y los datos observados.',
        'clone_file_path'=>'Hay una ruta no portable o no admitida. Revisa los archivos del origen localmente.',
        'clone_file_link'=>'La captura ha encontrado un enlace. No se siguen enlaces hacia otros archivos o sitios.',
        'clone_file_limit'=>'El número o tamaño de los archivos supera el límite de esta copia.',
        'clone_file_unsupported'=>'Hay archivos o tipos de sistema de archivos no admitidos en esta copia.',
        'clone_nested_installation'=>'Hay otro Joomla dentro del origen. Prepara cada instalación desde su propio Conector para conservar sus permisos e identidades independientes.',
        'clone_crypto_invalid'=>'No se ha podido validar el cifrado, receptor o integridad de la transferencia.',
        'clone_schema_unsupported'=>'Hay esquemas, motores, objetos programables o colaciones no admitidos en este destino. No se ejecutan scripts de conversión.',
        'clone_identity_unsupported'=>'Las tablas o reglas de acceso no permiten preparar con seguridad un administrador propio del clon.',
        'clone_source_database_unsupported'=>'El origen necesita un controlador MySQLi admitido para capturar esta copia.',
        'clone_source_tls_required'=>'La conexión a una base de datos de origen remota necesita TLS con verificación del servidor.',
        'clone_storage_invalid'=>'Usa carpetas privadas permanentes, sin enlaces y fuera de las raíces web declaradas.',
        'clone_storage_full'=>'El destino no tiene espacio libre suficiente para crear y verificar la copia.',
        'clone_journal_invalid'=>'No se ha podido validar el diario privado. Conserva sus archivos y revísalo localmente.',
        'clone_journal_changed'=>'El estado privado ha cambiado. Consulta de nuevo este intento.',
        'clone_busy'=>'Hay otro turno de este intento o una reserva de mantenimiento. Espera y consulta su estado.',
        'clone_limit'=>'Se ha alcanzado el límite de copias, archivos o tamaño. Revisa los intentos conservados localmente.',
        'clone_transfer_denied'=>'El origen o receptor no autoriza esta transferencia temporal.',
        'clone_transfer_invalid'=>'Los bytes recibidos no coinciden con el artefacto aprobado. No se importa la copia.',
        'clone_transfer_unavailable'=>'Transferencia temporalmente no disponible. Solo se reintentan lecturas dentro de su plazo.',
        'clone_cancelled'=>'Se ha solicitado detener este intento. Los efectos iniciados se conservan para revisión.',
        'clone_unavailable'=>'Este intento no está disponible. Comprueba su estado en el Conector correspondiente.',
    ];
    public static function source(array $value):array {
        $keys=['site_id','url','revision','environment'];if(array_diff(array_keys($value),$keys)||array_diff($keys,array_keys($value)))throw new \RuntimeException('clone_plan_invalid');
        if(!is_string($value['site_id'])||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$value['site_id'])||!is_string($value['url'])||\Nicode\Connection\PublicAddress::url($value['url'])!==$value['url']||!is_string($value['revision'])||!preg_match('/^[a-f0-9]{32}$/D',$value['revision'])||!is_array($value['environment']))throw new \RuntimeException('clone_plan_invalid');$value['environment']=ClonePlan::environment($value['environment']);return $value;
    }
    public static function operation(string $op):string {if(!preg_match('/^clone-[a-f0-9]{32}$/D',$op))throw new \RuntimeException('clone_plan_invalid');return $op;}
}
