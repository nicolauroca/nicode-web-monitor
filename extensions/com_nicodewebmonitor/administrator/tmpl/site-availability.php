<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\PublicMonitor;
$probePages=max(1,(int)ceil(count($publicProbes)/25));$probePage=max(1,min($probePages,$this->input->get->getInt('page',1)));$publicProbes=array_slice($publicProbes,($probePage-1)*25,25);
$settings=$probeSettings;$settingsPage=isset($this)&&$this->input->get->getCmd('view', '')==='settings';
?>
<section class="nwm-panel nwm-detail-panel"><h2>Disponibilidad de la web pública</h2>
<?php if($settingsPage&&$canAdmin): ?>
<form method="post"><input type="hidden" name="task" value="probeSave"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>">
<label><input type="checkbox" name="enabled" value="1" <?= $settings['enabled']?'checked':'' ?>> Activar comprobaciones públicas con permiso del Conector.</label>
<?php foreach(['interval_seconds'=>['Intervalo (segundos)',60,86400],'timeout_ms'=>['Espera máxima (ms)',500,10000],'slow_ms'=>['Respuesta lenta desde (ms)',100,30000],'tls_days'=>['Avisar de certificado en (días)',1,90]] as $key=>[$label,$min,$max]): ?><label><?= $label ?><input type="number" name="<?= $key ?>" min="<?= $min ?>" max="<?= $max ?>" value="<?= (int)$settings[$key] ?>" required></label><?php endforeach; ?>
<label><input type="checkbox" name="mute" value="1"> Silenciar avisos de este monitor durante una hora.</label>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Guardar monitor</button></form>
<p><a href="<?= $escape($siteLink('availability')) ?>">← Volver a disponibilidad</a></p>
<?php else: ?>
<p>Respuesta HTTP y certificado de la portada, observados desde Central. No representa carga completa del navegador ni sustituye un observador externo para la caída del propio Central.</p>
<p>Monitor <?= $settings['enabled']?'activado':'desactivado' ?> · intervalo <?= (int)$settings['interval_seconds'] ?> s. Necesita consentimiento compartido en los últimos quince minutos.</p>
<?php if($canAdmin): ?><a href="<?= $escape($siteLink('availability').'&view=settings') ?>">Configurar este monitor</a><?php endif; ?>
<form method="post"><input type="hidden" name="task" value="probeRun"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>"><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary">Comprobar portada ahora</button></form>
<?php $window=time()-86400;$coverage=$publicMonitor->period((int)$site['id'],$window,time(),(int)$settings['interval_seconds']); ?>
<dl class="nwm-tech"><dt>Cobertura observada en 24 horas</dt><dd><?= $coverage['coverage_percent'] ?> %</dd><dt>Disponibilidad dentro del tiempo cubierto</dt><dd><?= $coverage['availability_percent']===null?'Sin datos suficientes':$coverage['availability_percent'].' %' ?></dd><dt>Tiempo sin observación acreditada</dt><dd><?= (int)$coverage['unknown_seconds'] ?> s</dd></dl>
<div class="nwm-table-wrap" tabindex="0" role="region" aria-label="Comprobaciones públicas desplazables"><table class="nwm-update-table"><caption>Últimas <?= count($publicProbes) ?> comprobaciones. Fechas UTC; los huecos no se cuentan como disponibilidad.</caption><thead><tr><th>Fecha</th><th>Estado</th><th>HTTP</th><th>Respuesta</th><th>Certificado hasta</th></tr></thead><tbody>
<?php foreach($publicProbes as $probe): ?><tr><td><?= $escape(gmdate('Y-m-d H:i:s',(int)$probe['observed_at'])) ?></td><td><?= $escape(['up'=>'Disponible','down'=>'No disponible','unknown'=>'Sin evaluar'][$probe['state']]??'Sin evaluar') ?> · <?= $escape($probe['detail']) ?></td><td><?= $escape($probe['http_status']??'—') ?></td><td><?= $probe['duration_ms']===null?'—':(int)$probe['duration_ms'].' ms' ?></td><td><?= $probe['tls_expires_at']?$escape(gmdate('Y-m-d',(int)$probe['tls_expires_at'])):'No confirmado' ?></td></tr><?php endforeach; ?></tbody></table></div>
<nav class="nwm-pagination" aria-label="Páginas de comprobaciones"><?php foreach(['Anterior'=>$probePage-1,'Siguiente'=>$probePage+1] as $label=>$target)if($target>0&&$target<=$probePages): ?><a href="<?= $escape($siteLink('availability').'&page='.$target) ?>"><?= $label ?></a><?php endif; ?></nav><?php endif; ?></section>
