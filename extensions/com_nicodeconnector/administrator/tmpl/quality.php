<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$quality=$connection->qualitySharing();
$qualityLabels=[
    'quality_lighthouse'=>['Lighthouse mediante Google PageSpeed','Google recibe la URL pública y carga la página en su infraestructura para auditar rendimiento, accesibilidad, buenas prácticas y SEO.'],
    'quality_crux'=>['CrUX · experiencia de usuarios reales','Permite consultar a Google las métricas agregadas y el historial de las páginas públicas del sitio. No instala seguimiento de visitantes.'],
    'quality_crux_origin'=>['CrUX del origen completo','La consulta puede incluir el dominio completo, también páginas fuera de esta instalación de Joomla. Requiere permitir CrUX.'],
    'quality_webpagetest'=>['WebPageTest','Envía la URL pública para una prueba de navegación, recursos y Lighthouse. Usa la cuenta y los créditos configurados en Central.'],
    'quality_gtmetrix'=>['GTmetrix','Envía la URL pública para una prueba de rendimiento. Usa la cuenta, los perfiles y los créditos configurados en Central.'],
    'quality_imports'=>['Informes Lighthouse aportados por un operador','Permite conservar y consultar un JSON Lighthouse de una página pública del sitio. Esta opción no envía el informe a un proveedor externo.'],
];
?>
<section class="nwm-panel nwm-section-intro"><h2>Permisos de calidad web</h2><p>Elige qué servicios puede utilizar Central para este sitio. Las opciones sin marcar quedan denegadas. No se envían credenciales de Joomla, cookies de administrador ni páginas privadas.</p>
<form method="post" data-nicode-dirty><input type="hidden" name="task" value="saveQualitySharing">
<?php foreach($qualityLabels as $flag=>[$label,$detail]): ?><fieldset class="nwm-quality-permission"><legend class="visually-hidden"><?= $escape($label) ?></legend><label><input type="checkbox" name="quality_allowed[]" value="<?= $flag ?>" <?= $quality[$flag]?'checked':'' ?>> <strong><?= $escape($label) ?></strong></label><p class="nwm-field-help"><?= $escape($detail) ?></p></fieldset><?php endforeach; ?>
<p>Una revocación impide los siguientes pasos cuando Central renueva el permiso. Las pruebas ya enviadas pueden continuar en el proveedor. Los informes recibidos conservan su fecha y procedencia.</p>
<p><label><input type="checkbox" name="confirmed" value="1" required> Confirmo estos permisos y el tratamiento de las URLs y páginas públicas por los servicios seleccionados.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Guardar permisos de calidad web</button></form></section>
<p><a href="index.php?option=com_nicodeconnector&amp;screen=public">← Volver a consultas externas</a></p>
