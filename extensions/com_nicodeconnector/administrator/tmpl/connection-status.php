<?php
/** @license GPL-2.0-or-later — one connector task per page. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
        <?php if ($connected): ?>
            <section class="nwm-panel nwm-status-panel" aria-label="Estado de conexión">
                <div class="nwm-status-heading">
                    <span class="nwm-status-icon"><?= $icon($disabled?'off':'check') ?></span>
                    <div><p class="nwm-section-label">Estado de la conexión</p><h2><?= $disabled ? 'Acceso desactivado' : 'Conectado' ?></h2>
                    <p><?= $disabled ? 'La vinculación existe, pero el central ya no tiene acceso al inventario.' : 'Este Joomla está vinculado a tu panel central.' ?></p></div>
                </div>
                <?php if ($disabled): ?><div class="nwm-notice nwm-notice--warning" role="alert"><?= $icon('info') ?><p><?= $canAdmin ? 'Desconecta esta vinculación y utiliza un código nuevo para restablecer el acceso.' : 'Pide a un administrador que restablezca la vinculación con el central.' ?></p></div><?php endif; ?>
                <dl class="nwm-facts">
                    <div class="nwm-fact nwm-fact--wide"><dt>Panel central</dt><dd><strong><?= $escape($centralHost) ?></strong><span class="nwm-url"><?= $escape($centralUrl) ?></span></dd></div>
                    <div class="nwm-fact"><dt>Tipo de conexión</dt><dd><span class="nwm-method"><?= $icon($local?'server':'shield') ?><?= $local ? 'En este mismo Joomla' : 'HTTPS' ?></span><span class="nwm-fact-help"><?= $local ? 'Central y Conector comparten esta instalación.' : 'Inventario compartido mediante una conexión cifrada.' ?></span></dd></div>
                    <div class="nwm-fact"><dt>Vinculación verificada</dt><dd><?php if ($pairedAt): ?><time datetime="<?= $escape($pairedAt->format('Y-m-d\TH:i:s\Z')) ?>"><?= $escape($pairedAt->format('d/m/Y · H:i')) ?></time><span class="nwm-fact-help">Hora UTC</span><?php else: ?><span>Fecha no disponible</span><?php endif; ?></dd></div>
                </dl>
                <div class="nwm-panel-footer">
                    <?php if ($centralLink && !$disabled): ?><a class="nwm-button nwm-button--primary" href="<?= $escape($centralLink) ?>"<?= $local && $hasCentral ? '' : ' target="_blank" rel="noopener noreferrer" aria-label="Abrir panel central en otra pestaña"' ?>>Abrir panel central<?= $icon('arrow') ?></a><?php endif; ?>
                    <p><?= $disabled ? 'Desactivar el acceso no elimina por sí solo el registro del central.' : 'Consulta el inventario, los avisos y las comprobaciones recientes en el central.' ?></p>
                </div>
            </section>
        <?php else: ?>
            <section class="nwm-panel nwm-setup-panel" aria-label="Estado de conexión">
                <div class="nwm-panel-heading"><span class="nwm-heading-icon"><?= $icon($disabled?'off':($pending?'clock':'link')) ?></span><div><p class="nwm-section-label"><?= $pending ? 'Recuperar la vinculación' : 'Empezar' ?></p><h2><?= $disabled ? 'Acceso desactivado' : ($pending ? 'Conexión pendiente de confirmar' : 'Conectar este sitio') ?></h2></div></div>
                <p class="nwm-intro"><?= $disabled ? 'El acceso de inventario de este intento está desactivado. Cancela el intento antes de generar un código nuevo.' : ($pending ? 'Todavía no se ha confirmado el resultado. Puedes continuar con el mismo código.' : 'Introduce la dirección del central y el código que has generado allí. Nosotros preparamos la conexión.') ?></p>
                <?php if ($pending && !$disabled): ?><div class="nwm-notice nwm-notice--warning" role="status"><?= $icon('clock') ?><p>Repite <strong>la misma dirección y el mismo código</strong> antes de que caduque. Para utilizar un código nuevo, cancela primero este intento desde «Accesos».</p></div><?php endif; ?>
                <?php if ($canAdmin && !$disabled): ?>
                <form class="nwm-connect-form" method="post" action="index.php?option=com_nicodeconnector" autocomplete="off" data-nwm-submit>
                    <div class="nwm-field"><div class="nwm-label-row"><label for="central-url">Dirección del panel central</label><?php if ($hasCentral && !$pending): ?><button class="nwm-text-button" type="button" data-nwm-use-local data-local-url="<?= $escape($localUrl) ?>" hidden>Usar este Joomla</button><?php endif; ?></div>
                        <input id="central-url" class="nwm-input" type="url" name="central_url" value="<?= $escape($centralUrl) ?>" placeholder="https://central.ejemplo.es" pattern="https://.*" inputmode="url" autocapitalize="none" spellcheck="false" maxlength="2048" aria-describedby="central-url-help central-url-error" required>
                        <p class="nwm-field-help" id="central-url-help">La dirección de Joomla, sin <span class="nwm-inline-code">/administrator</span>.</p><p class="nwm-field-error" id="central-url-error" hidden></p>
                    </div>
                    <div class="nwm-field"><label for="connection-code">Código de vinculación</label><div class="nwm-code-input"><input id="connection-code" class="nwm-input" type="password" name="code" pattern="[a-f0-9]{64}" minlength="64" maxlength="64" autocomplete="new-password" autocapitalize="none" spellcheck="false" aria-describedby="connection-code-help connection-code-error" required><button class="nwm-code-toggle" type="button" aria-controls="connection-code" aria-pressed="false" data-nwm-toggle-code hidden>Mostrar</button></div>
                        <p class="nwm-field-help" id="connection-code-help">Pega el código de «Añadir sitio» del central. Es válido durante 10 minutos.</p><p class="nwm-field-error" id="connection-code-error" hidden></p>
                    </div>
                    <input type="hidden" name="task" value="connect"><?= HTMLHelper::_('form.token') ?>
                    <div class="nwm-form-action"><button class="nwm-button nwm-button--primary" type="submit"><span data-nwm-button-label><?= $pending ? 'Confirmar conexión' : 'Conectar' ?></span><?= $icon('arrow') ?></button><span><?= $icon('shield') ?>Vinculación verificada antes de guardar</span></div>
                    <p class="nwm-submit-status" role="status" data-nwm-submit-status hidden></p>
                </form>
                <?php elseif (!$canAdmin): ?><div class="nwm-notice"><?= $icon('info') ?><p>Un administrador de este componente puede vincular el sitio. Solicítale que complete la conexión.</p></div><?php endif; ?>
            </section>
        <?php endif; ?>
