<?php
defined('_JEXEC') or die;
spl_autoload_register(static function (string $class): void {
    $prefix = 'Nicode\\WebMonitor\\PdfVendor\\';
    if (!str_starts_with($class, $prefix)) { return; }
    $name = substr($class, strlen($prefix));
    foreach (explode('\\', $name) as $part) {
        if ($part === '' || strspn($part, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_') !== strlen($part)) { return; }
    }
    if ($name === 'Dompdf\\Cpdf') { require_once __DIR__.'/vendor/dompdf/dompdf/lib/Cpdf.php'; return; }
    $paths = ['Dompdf\\'=>'dompdf/dompdf/src/', 'FontLib\\'=>'dompdf/php-font-lib/src/FontLib/',
        'Svg\\'=>'dompdf/php-svg-lib/src/Svg/', 'Masterminds\\'=>'masterminds/html5/src/', 'Sabberworm\\CSS\\'=>'sabberworm/php-css-parser/src/'];
    foreach ($paths as $namespace => $path) {
        if (str_starts_with($name, $namespace)) {
            $file = __DIR__.'/vendor/'.$path.str_replace('\\', '/', substr($name, strlen($namespace))).'.php';
            if (is_file($file)) { require_once $file; }
            return;
        }
    }
});
