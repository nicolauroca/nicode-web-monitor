<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
<section class="nwm-panel nwm-section-intro"><h2>Proveedor de copias</h2><p>La integración utiliza Akeeba Backup Professional 10.5 o superior. Su perfil define destino externo, cifrado y conservación. Central no recibe esas credenciales ni puede descargar los archivos.</p>
<?php if(!$backupProviderState['compatible']): ?><p>Instala o actualiza Akeeba Backup Professional para preparar la integración. Versión detectada: <?= $escape($backupProviderState['version']?:'No instalado') ?>.</p><?php else: ?>
<p>Cuenta de servicio: <?= $backupProviderState['user']?'preparada':'pendiente' ?>. Configura primero el perfil y prueba una restauración aislada desde Akeeba.</p>
<form method="post"><input type="hidden" name="task" value="setupBackupProvider"><fieldset><legend>Perfiles que podrá utilizar Central</legend><?php foreach($backupAccount->profiles() as $profile): ?><p><label><input type="checkbox" name="profiles[]" value="<?= (int)$profile['id'] ?>" <?= in_array((int)$profile['id'],array_map('intval',$backupProviderState['profiles']),true)?'checked':'' ?>> <?= $escape($profile['description']) ?></label></p><?php endforeach; ?></fieldset>
<p><label><input type="checkbox" name="confirmed" value="1" required> Autorizo crear o renovar una cuenta exclusiva para copias, activar los plugins de token y API necesarios y permitirle únicamente iniciar y consultar copias. He revisado los perfiles seleccionados.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Preparar integración segura</button></form><p>La cuenta no puede iniciar sesión en administrador ni en la web. Su token se renueva al repetir esta preparación.</p><?php endif; ?></section>
