<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$queue=(new \Nicode\Component\NicodeConnector\Administrator\Service\LocalExtensionQueue(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),$user))->pending();
?>
<section class="nwm-panel nwm-section-intro"><p><a href="index.php?option=com_nicodeconnector&amp;screen=window">← Ventana de mantenimiento</a></p><h2>Extensiones en cola local</h2><p>Solo colas que aún no han reservado instalación. El superusuario local puede cancelarlas aunque haya revocado el acceso del Central. Los efectos iniciados conservan su operación y se consultan desde Central.</p>
<?php if(!$queue): ?><p>No hay colas locales de extensiones pendientes de iniciar.</p><?php else: ?>
<?php foreach($queue as $index=>$item): ?><article class="nwm-panel"><h3><?= $escape($item['name']) ?></h3><p><?= $escape($item['plan']['from'].' → '.$item['plan']['to']) ?></p><form method="post"><input type="hidden" name="task" value="cancelLocalExtension"><input type="hidden" name="operation" value="<?= $escape($item['operation']) ?>"><input type="hidden" name="revision" value="<?= $escape($item['revision']) ?>"><label><input type="checkbox" name="confirmed" value="1" required> Cancelar esta cola antes de reservar instalación; no deshacer efectos.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-warning">Cancelar cola local</button></form></article><?php endforeach; ?>
<?php endif; ?></section>
