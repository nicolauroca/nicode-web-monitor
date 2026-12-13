<?php
/** @license GPL-2.0-or-later — one connector task per page. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
<p>Decide qué puede hacer Central. Cada autorización utiliza una credencial propia y necesita aceptación en Central.</p>
<?php foreach($maintenancePermissions??[] as $key=>$permission): ?>
<article class="nwm-panel"><h3><?= $escape($permission['label']) ?></h3><p><?= $permission['allowed']?'Permitido en este sitio. Central debe aceptar la autorización.':'Desactivado.' ?></p>
<?php if($key==='deployments'): ?><p class="nwm-action-warning">Esta capacidad permite instalar código PHP de paquetes aprobados en Central. Es independiente del inventario y de actualizar extensiones existentes. Cada ejecución exige revisión por sitio, ventana local y confirmación; revocar no interrumpe una instalación ya iniciada.</p><?php endif; ?>
<?php if(!($permission['available']??true)): ?><p>Esta capacidad necesita la extensión ZIP de PHP habilitada en el hosting.</p><?php else: ?>
<form method="post" action="index.php?option=com_nicodeconnector&amp;screen=advanced">
<input type="hidden" name="task" value="maintenancePermission"><input type="hidden" name="capability" value="<?= $key ?>"><input type="hidden" name="allow" value="1">
<label><input type="checkbox" name="confirmed" value="1" required> Autorizo esta capacidad para el Central vinculado.</label>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary"><?= $permission['allowed']?'Renovar o reenviar autorización':'Permitir esta capacidad' ?></button></form>
<?php endif; ?>
<?php if($permission['allowed']): ?><form method="post" action="index.php?option=com_nicodeconnector&amp;screen=advanced"><input type="hidden" name="task" value="maintenancePermission"><input type="hidden" name="capability" value="<?= $key ?>"><input type="hidden" name="allow" value="0"><label><input type="checkbox" name="confirmed" value="1" required> Retirar el acceso. Las operaciones ya iniciadas requieren revisión.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-danger">Revocar esta capacidad</button></form><?php endif; ?>
</article><?php endforeach; ?>
