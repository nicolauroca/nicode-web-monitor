<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$guard=$op['protection']??[];$policy=$guard['snapshot']['policy']??null;
$preparation=$protectionKind==='core'?$op['status']==='ready':$op['status']==='prepared';
$technical=$op['status']===($protectionKind==='core'?'verified':'updated');
$guardStates=['ready'=>'Condición previa comprobada','backup_required'=>'Falta copia previa','backup_waiting'=>'Copia reservada o en curso','backup_uncertain'=>'Copia sin confirmar','backup_failed'=>'Revisar copia','blocked'=>'Política o permisos cambiados','preparation_expired'=>'Prepara o revisa una operación vigente','passed'=>'Comprobaciones superadas','pending'=>'Páginas pendientes','failed'=>'Revisar páginas','consent_unconfirmed'=>'Falta consentimiento público reciente','authority_changed'=>'Permisos de comprobación cambiados','verification_required'=>'Falta verificación técnica'];
?>
<section class="nwm-panel nwm-detail-panel" aria-label="Protecciones de la operación">
<h4>Protecciones de esta actualización</h4>
<?php if(!$policy): ?><p class="nwm-action-warning">No se ha podido validar la protección de esta operación. Prepara una nueva con la política actual.</p>
<?php else: ?>
<p><?= $escape(['manual'=>'Recuperación declarada localmente','recent'=>'Copia reciente del perfil aprobado','before_each'=>'Copia específica de esta operación'][$policy['backup_mode']]) ?> · Páginas posteriores <?= $policy['page_checks']?'obligatorias':'sin condición automática' ?>.</p>
<?php if($preparation): ?><p role="status"><?= $escape($guardStates[$guard['pre_state']]??'Protección pendiente') ?>. Copiar no instala ni amplía la ventana local.</p>
<?php if(!$guard['pre_ready']&&($guard['approval_hash']??'')!==''&&in_array($guard['pre_state']??'',['backup_required','backup_waiting','backup_uncertain'],true)): ?>
<form method="post"><input type="hidden" name="task" value="protectionBefore"><input type="hidden" name="kind" value="<?= $protectionKind ?>"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><input type="hidden" name="review_hash" value="<?= $escape($guard['approval_hash']) ?>"><p><label><input type="checkbox" name="confirmed" value="1" required> Confirmo comprobar la copia previa o avanzar la misma copia aprobada, con su consumo de recursos. Todavía no instalar.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-secondary"><?= $policy['backup_mode']==='recent'?'Comprobar copia reciente':'Continuar protección de copia' ?></button></form>
<?php endif; endif; ?>
<?php if($technical): ?><p role="status"><strong>Instalación técnica confirmada.</strong> <?= $escape($guardStates[$guard['post_state']]??'Comprobación posterior pendiente') ?>.</p>
<?php if(($guard['post_state']??'')!=='passed'&&($guard['hash']??'')!==''): ?><form method="post"><input type="hidden" name="task" value="protectionAfter"><input type="hidden" name="kind" value="<?= $protectionKind ?>"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><input type="hidden" name="review_hash" value="<?= $escape($guard['hash']) ?>"><p><label><input type="checkbox" name="confirmed" value="1" required> Comprobar una página pública pendiente de esta actualización. No publica el sitio ni repite la instalación.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-secondary">Comprobar página posterior</button></form><?php endif; ?>
<?php endif; ?>
<?php if(($guard['backup_operation']??'')!==''): ?><p><a href="<?= $escape($siteLink('maintenance').'&tool=backups&provider_operation='.rawurlencode($guard['backup_operation'])) ?>">Ver la copia concreta y su resultado →</a></p><?php endif; ?>
<?php endif; ?><p class="nwm-field-help"><a href="<?= $escape($siteLink('protection')) ?>">Revisar política del sitio</a> · <a href="<?= $escape($siteLink('pagechecks')) ?>">Ver páginas clave</a>. Una copia no acredita restauración. El modo offline se gestiona de forma explícita.</p>
</section>
