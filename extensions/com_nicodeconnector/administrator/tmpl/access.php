<?php
/** @license GPL-2.0-or-later — one connector task per page. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
        <?php if ($canAdmin && ($connected || $pending)): ?>
            <details class="nwm-panel nwm-management"<?= $pending || $disabled ? ' open' : '' ?>>
                <summary><?= $icon('settings') ?><span>Gestionar conexión</span><?= $icon('chevron') ?></summary>
                <div class="nwm-management-content"><h3><?= $pending ? 'Cancelar este intento' : 'Desconectar del central' ?></h3><p><?= $pending ? 'Cancela y revoca el acceso de este intento antes de generar un código nuevo.' : 'El central dejará de recibir el inventario de este Joomla. Su registro seguirá en el panel hasta que lo elimines allí.' ?></p>
                    <form method="post" action="index.php?option=com_nicodeconnector" data-nwm-submit>
                        <input type="hidden" name="task" value="disconnect"><label class="nwm-confirm"><input type="checkbox" name="confirmed" value="1" required><span><?= $pending ? 'Quiero revocar el acceso de este intento.' : 'Quiero revocar el acceso de inventario de este central.' ?></span></label>
                        <?= HTMLHelper::_('form.token') ?><button class="nwm-button nwm-button--danger" type="submit"><span data-nwm-button-label><?= $pending ? 'Cancelar intento' : 'Desconectar' ?></span></button><p class="nwm-submit-status" role="status" data-nwm-submit-status hidden></p>
                    </form>
                </div>
            </details>
        <?php endif; ?>
        <?php if($canAdmin && ($connected||$pending||($state['maintenance_credentials']??0)>0)): ?>
        <details class="nwm-panel nwm-management nwm-emergency-access">
            <summary><?= $icon('off') ?><span>Revocar todos los accesos</span><?= $icon('chevron') ?></summary>
            <div class="nwm-management-content"><h3>Retirar el acceso remoto a este Joomla</h3>
                <p>Revoca inventario, copias y actualizaciones de extensiones y Joomla. Para volver a utilizarlos necesitarás una nueva vinculación y credenciales de mantenimiento nuevas.</p>
                <p class="nwm-revoke-warning">No cancela operaciones que ya hayan empezado o estén en cola. Sus diarios y bloqueos se conservan: revisa el estado y la recuperación desde este Joomla.</p>
                <form method="post" action="index.php?option=com_nicodeconnector" data-nwm-submit>
                    <input type="hidden" name="task" value="revokeAll">
                    <label class="nwm-confirm"><input type="checkbox" name="confirmed" value="1" required><span>Quiero revocar todos los accesos remotos de Nicode Web Monitor a este Joomla.</span></label>
                    <?= HTMLHelper::_('form.token') ?><button class="nwm-button nwm-button--danger" type="submit"><span data-nwm-button-label>Revocar todos los accesos</span></button><p class="nwm-submit-status" role="status" data-nwm-submit-status hidden></p>
                </form>
            </div>
        </details>
        <?php endif; ?>
