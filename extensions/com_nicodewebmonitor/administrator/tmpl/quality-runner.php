<?php
defined('_JEXEC') or die;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityRunner;
if(!$qRootUser)throw new \RuntimeException('Access denied',403);$runner=QualityRunner::status($this->db);
?>
<section class="nwm-panel nwm-detail-panel"><h3>Ejecutor independiente de Central</h3><p><strong><?= $runner['recent']?'Se han recibido ejecuciones recientes':($runner['seen']?'No hay ejecuciones recientes':'Todavía no se ha recibido ninguna ejecución') ?></strong></p><p>Última respuesta: <?= $escape($qDate($runner['seen'])) ?>. Esta señal confirma la ejecución del CLI, no el éxito de todas las pruebas.</p>
<p>Configura en el hosting de <strong>Central</strong> una tarea cron cada minuto con PHP CLI y este archivo:</p><pre><?= $escape('php "'.str_replace('\\','/',JPATH_ROOT).'/administrator/components/com_nicodewebmonitor/cli/quality.php"') ?></pre>
<p class="nwm-q-note">Elige el PHP CLI de esta web con cURL, Sodium y certificados CA válidos. Una consulta PageSpeed puede tardar hasta dos minutos; los turnos simultáneos se excluyen entre sí. No es necesario instalar Chrome ni Node en Joomla.</p><p><a class="nwm-button" href="<?= $escape($qualityUrl('runner')) ?>">Actualizar señal del ejecutor</a></p>
<h3>Programaciones recurrentes</h3><p>El cron de Joomla y la tarea «Nicode — Operaciones» deben estar preparados para generar los lotes autorizados. Este ejecutor de calidad envía las pruebas y recoge sus resultados.</p><p><a href="index.php?option=com_nicodewebmonitor&amp;screen=monitoring">Revisar comprobaciones y tareas de Joomla →</a></p></section>
