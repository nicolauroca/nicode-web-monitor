<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

final class QualityView
{
    public const STATES=['queued'=>'En cola','starting'=>'Solicitud en curso','polling'=>'Esperando al proveedor','fetching'=>'Recogiendo informe','complete'=>'Informe recibido','failed'=>'No completada','blocked'=>'Bloqueada','paused'=>'Consulta pausada','uncertain'=>'Solicitud sin confirmar','cancelled'=>'Cancelada localmente'];
    public static function message(string $code):string
    {
        return [
            'quality_provider_disabled'=>'Configura y activa el proveedor en Central antes de solicitar pruebas.',
            'quality_key_required'=>'Este servicio requiere una clave de API y un plan con acceso a su API.',
            'quality_catalog_required'=>'Guarda la clave con el proveedor desactivado, consulta las opciones de la cuenta y elige sus perfiles antes de activarlo.',
            'quality_choose_location'=>'Elige una ubicación disponible en la cuenta del proveedor.',
            'quality_choose_browser'=>'Elige un navegador del dispositivo solicitado que esté disponible en esa ubicación y admita el perfil de red.',
            'quality_provider_access_denied'=>'El proveedor no ha aceptado el acceso. Revisa la clave, las restricciones de la API y el plan de la cuenta.',
            'quality_provider_quota'=>'El proveedor ha rechazado la consulta por cuota o créditos. Revisa la cuenta antes de solicitar otra prueba.',
            'quality_daily_budget'=>'Se ha alcanzado el límite diario configurado en Central. No se ha enviado otra prueba.',
            'quality_consent_unconfirmed'=>'Revisa los permisos de calidad en el Conector y renueva el inventario del sitio. No se envía la página sin consentimiento confirmado.',
            'quality_settings_changed'=>'Han cambiado la clave, los perfiles o la configuración. Revisa el plan antes de enviar nuevas pruebas.',
            'quality_policy_changed'=>'La programación o su alcance han cambiado. Revisa los destinos y autoriza nuevamente el horario.',
            'quality_resolve_uncertainty'=>'Consulta o archiva las solicitudes sin confirmar antes de volver a activar la programación.',
            'quality_resolve_existing'=>'Ya hay una prueba pendiente para esta página, fuente y dispositivo. Abre Pruebas y resultados para consultarla, cancelarla antes del envío o resolver su seguimiento antes de crear otra.',
            'quality_plan_changed'=>'La selección o la configuración han cambiado. Genera y revisa un plan nuevo.',
            'quality_request_unconfirmed'=>'No se ha recuperado una respuesta confirmada. No se repite el envío. Revisa la cuenta del proveedor antes de crear otra prueba.',
            'quality_target_mismatch'=>'El resultado no corresponde a la página pública autorizada. No se ha incorporado.',
            'quality_device_mismatch'=>'El informe corresponde a otro dispositivo. Revisa el perfil o el JSON importado.',
            'quality_page_changed'=>'La página ha cambiado o ya no está activa. Prepara una selección nueva.',
            'quality_batch_limit'=>'Divide la selección: un lote admite hasta 200 pruebas y 20 sitios.',
            'quality_queue_limit'=>'La cola ha alcanzado 1.000 pruebas pendientes. Finaliza o cancela las anteriores.',
            'quality_remote_wait_expired'=>'El proveedor sigue sin terminar tras 24 horas. Puedes consultar la misma prueba sin crear otra.',
            'quality_remote_test_failed'=>'El proveedor no ha completado la prueba. Revisa su resultado; no se ha enviado una nueva.',
            'quality_lighthouse_details_unavailable'=>'Se han recibido métricas del proveedor, pero no su detalle Lighthouse. Las categorías sin datos permanecen sin puntuar.',
            'lighthouse_categories_incomplete'=>'El motor no devolvió todas las categorías solicitadas.',
            'lighthouse_runtime_error'=>'Lighthouse devolvió un error durante la medición. Los datos parciales requieren revisión.',
            'operator_supplied_report'=>'Informe aportado por un operador. Central no ha verificado su ejecución externa.',
            'insufficient_crux_samples'=>'CrUX no dispone de una muestra suficiente para esta URL, origen y dispositivo.',
            'webpagetest_and_lighthouse_separate_runs'=>'WebPageTest y su auditoría Lighthouse son mediciones distintas. Las métricas de navegación se muestran por separado.',
            'webpagetest_lighthouse_not_returned'=>'WebPageTest no devolvió un informe Lighthouse completo. Se conservan las métricas de navegación disponibles.',
            'webpagetest_navigation_incomplete'=>'La navegación de WebPageTest no terminó correctamente.',
            'gtmetrix_categories_depend_on_report'=>'Las categorías disponibles dependen del informe de GTmetrix. Su puntuación de estructura es un indicador distinto de buenas prácticas.',
            'quality_export_limit'=>'Reduce la selección. Se admiten 20 informes por exportación y cinco para PDF.',
            'quality_invalid_lighthouse'=>'No se ha reconocido un informe Lighthouse JSON compatible.',
            'quality_upload_failed'=>'No se ha recibido el archivo completo. Elige un JSON de hasta 8 MiB y comprueba upload_max_filesize y post_max_size en el PHP de este Joomla.',
            'quality_invalid_selection'=>'Selecciona al menos un proveedor, dispositivo y ámbito válidos. Elige entre uno y veinte sitios o páginas.',
            'quality_choose_site'=>'Entra en un sitio para abrir esta sección de calidad web.',
            'quality_invalid_page'=>'Indica un nombre y una ruta pública válida, sin parámetros ni directorios de administración.',
            'quality_page_exists'=>'Esta ruta ya está configurada. Edita la página existente.',
            'quality_page_limit'=>'Se permiten hasta veinte páginas por sitio. Desactiva o reutiliza una página existente.',
            'quality_invalid_schedule'=>'Elige una frecuencia, zona horaria y hora válidas.',
            'quality_invalid_key'=>'La clave API no tiene un formato válido. Copia únicamente la clave del proveedor.',
            'quality_invalid_budget'=>'El límite diario debe ser un número entre uno y mil.',
            'quality_confirmation_required'=>'Confirma la acción y vuelve a enviarla.',
            'tls_verification_failed'=>'No se ha podido verificar el certificado HTTPS. Revisa los certificados del PHP del hosting; no desactives su verificación.',
            'timeout'=>'La consulta ha agotado su tiempo. El estado guardado indica si se puede consultar la misma prueba o si la solicitud quedó sin confirmar.',
            'quality_alerts_pending'=>'El informe se ha recibido; la evaluación de alertas sigue pendiente.',
        ][$code]??'No se ha confirmado el paso. Revisa permisos, proveedor, cola y diagnóstico antes de solicitar otra prueba.';
    }
    public static function scoreTone(mixed $v):string{return $v===null?'unknown':($v>=90?'good':($v>=50?'needs_improvement':'poor'));}
    public static function metric(string $name,mixed $v):string
    {
        if($v===null)return 'Sin datos';if($name==='transfer_bytes')return number_format($v/1024,1,',','.').' KiB';if($name==='cls')return number_format($v,3,',','.');
        return number_format($v,0,',','.').((QualityContract::METRICS[$name][1]??'')!==''?' '.QualityContract::METRICS[$name][1]:'');
    }
}
