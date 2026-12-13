<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
<section class="nwm-panel nwm-detail-panel">
<?php if($pendingGrants??[]): ?><h2>Autorizaciones del Conector</h2><p>El sitio ha permitido estas capacidades. Revisa y acepta cada una para poder utilizarla desde Central.</p>
<?php foreach($pendingGrants as $grant): $grantSpec=\Nicode\Component\NicodeWebMonitor\Administrator\Service\CapabilityPolicy::get($grant['capability']); ?>
<article><h3><?= $escape($grantSpec['label']) ?></h3><p><?= $grant['accepted_at']?'Aceptada en Central. El Conector conserva la capacidad de revocar el acceso.':'Pendiente de aceptación.' ?></p>
<?php if(!$grant['accepted_at']): ?><form method="post"><input type="hidden" name="task" value="acceptCapability"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>"><input type="hidden" name="capability" value="<?= $escape($grant['capability']) ?>"><input type="hidden" name="grant_id" value="<?= $escape($grant['grant_id']) ?>"><label><input type="checkbox" name="confirmed" value="1" required> Acepto esta autorización para <?= $escape($site['label']) ?>.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Aceptar autorización</button></form><?php endif; ?></article>
<?php endforeach; endif; ?>
        <section><h2>Conexión del sitio</h2><dl class="nwm-tech"><dt>Identidad del conector</dt><dd><?= $escape($site['site_id']) ?></dd><dt>Destino</dt><dd><?= ($site['connection_type']??'https')==='local'?'Inventario local sin peticiones HTTP al propio sitio':$escape($site['address']) ?></dd></dl></section>
        <?php if($canDelete): ?><details class="nwm-remove"><summary>Eliminar registro</summary><p>Elimina este sitio y su historial del panel. El acceso remoto se revoca por separado desde el Conector.</p><form method="post" action="index.php?option=com_nicodewebmonitor"><input type="hidden" name="task" value="remove"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>"><label class="nwm-confirm"><input type="checkbox" name="confirmed" value="1" required><span>Quiero eliminar el registro de <?= $escape($site['label']) ?> y su historial.</span></label><?= HTMLHelper::_('form.token') ?><button class="nwm-button nwm-button--danger" type="submit" aria-label="Eliminar registro de <?= $escape($site['label']) ?>">Eliminar registro</button></form></details><?php endif; ?>
</section>
