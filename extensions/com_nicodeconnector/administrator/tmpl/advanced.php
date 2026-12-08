<?php
/** @license GPL-2.0-or-later — one connector task per page. */
defined('_JEXEC') or die;
?>
<p>Estas funciones experimentales necesitan una preparación y permisos independientes. No se activan al vincular el inventario.</p><?php if ($canAdmin && $user->authorise('core.manage','com_plugins')): ?><a class="nwm-link" href="index.php?option=com_plugins&amp;view=plugins&amp;filter[search]=Nicode">Abrir configuración avanzada<?= $icon('arrow') ?></a><?php else: ?><p>Un administrador puede gestionar estas funciones.</p><?php endif; ?>
