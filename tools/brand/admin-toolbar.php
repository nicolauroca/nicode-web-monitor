<?php
/** @license GPL-2.0-or-later — native Joomla administrator toolbar. */
defined('_JEXEC') or die;

// Caller supplies the HTML document and trusted, permission-filtered navigation.
$document->setTitle($adminToolbar['title']);
$nativeToolbar = $document->getToolbar('toolbar');
foreach ($adminToolbar['links'] as $toolbarLink) {
    $nativeToolbar->link($toolbarLink['label'], $toolbarLink['url'])
        ->name($toolbarLink['name'])
        ->icon($toolbarLink['icon'])
        ->buttonClass('btn '.(!empty($toolbarLink['active']) ? 'btn-primary fw-bold text-decoration-underline' : 'btn-outline-primary'))
        ->attributes(!empty($toolbarLink['active']) ? ['aria-current'=>'page'] : []);
}
