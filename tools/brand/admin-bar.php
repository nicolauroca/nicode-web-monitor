<?php
/** @license GPL-2.0-or-later — shared Nicode Studio administrator bar. */
defined('_JEXEC') or die;
/** Caller supplies trusted product identity and permission-filtered links. */
$barEscape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$barTitle=$adminBar['product'].' — '.$adminBar['section'];
$barStatus=$adminBar['status']??'';
$barStatusDetail=$adminBar['statusDetail']??$barStatus;
?>
<header class="nicode-adminbar" aria-label="<?= $barEscape($barTitle) ?>">
    <div class="nicode-adminbar-identity">
        <span class="nicode-adminbar-mark"><img class="nicode-adminbar-symbol" src="<?= $barEscape($adminBar['productIcon']) ?>" alt="" width="24" height="24"></span>
        <h1 class="nicode-adminbar-heading" aria-label="<?= $barEscape($barTitle) ?>"><span class="nicode-adminbar-product" title="<?= $barEscape($adminBar['product']) ?>"><?= $barEscape($adminBar['product']) ?></span><span class="nicode-adminbar-section"><?= $barEscape($adminBar['section']) ?></span></h1>
    </div>
    <span class="nicode-adminbar-version"><?= $barEscape($adminBar['version']) ?><?php if($barStatus!==''): ?> <span>· <?= $barEscape($barStatus) ?></span><?php endif; ?></span>
    <nav class="nicode-adminbar-links" aria-label="Enlaces del producto"><?php foreach($adminBar['links'] as $barLink): ?><a href="<?= $barEscape($barLink['url']) ?>"<?= !empty($barLink['external'])?' target="_blank" rel="noopener noreferrer"':'' ?>><?= $barEscape($barLink['label']) ?></a><?php endforeach; ?></nav>
    <details class="nicode-adminbar-menu">
        <summary aria-label="Abrir enlaces e información del producto"><span aria-hidden="true">•••</span></summary>
        <div class="nicode-adminbar-popover"><p><?= $barEscape($barTitle) ?></p><small><?= $barEscape($adminBar['version']) ?><?= $barStatusDetail!==''?' · '.$barEscape($barStatusDetail):'' ?></small>
            <nav aria-label="Enlaces del producto"><?php foreach($adminBar['links'] as $barLink): ?><a href="<?= $barEscape($barLink['url']) ?>"<?= !empty($barLink['external'])?' target="_blank" rel="noopener noreferrer"':'' ?>><?= $barEscape($barLink['label']) ?></a><?php endforeach; ?></nav>
        </div>
    </details>
    <span class="nicode-adminbar-studio" title="Nicode Studio"><span class="nicode-adminbar-studio-mark"><img class="nicode-adminbar-studio-symbol" src="<?= $barEscape($adminBar['studioSymbol']) ?>" alt="Nicode Studio" width="24" height="24"></span><span class="nicode-adminbar-studio-name" aria-hidden="true">Nicode Studio</span></span>
</header>
