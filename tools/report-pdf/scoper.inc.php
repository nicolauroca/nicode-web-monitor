<?php
declare(strict_types=1);

return [
    'prefix' => 'Nicode\\WebMonitor\\PdfVendor',
    'php-version' => '8.3',
    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
    'patchers' => [static function (string $file,string $prefix,string $contents): string {
        // PHP-Scoper cannot infer interpolated class names or partial namespace strings.
        $escaped=str_replace('\\','\\\\',$prefix);
        foreach(['Dompdf','FontLib'] as $namespace) {
            $contents=str_replace('"'.$namespace.'\\\\','"'.$escaped.'\\\\'.$namespace.'\\\\',$contents);
        }
        $contents=str_replace("'\\\\Dompdf\\\\Positioner\\\\'","'\\\\".$escaped."\\\\Dompdf\\\\Positioner\\\\'",$contents);
        if(str_ends_with(str_replace('\\','/',$file),'/FontLib/Font.php')) {
            foreach(['TrueType','OpenType','WOFF','EOT'] as $relative) {
                $contents=str_replace('"'.$escaped.'\\\\'.$relative.'\\\\','"'.$relative.'\\\\',$contents);
            }
        }
        if(str_ends_with(str_replace('\\','/',$file),'/FontLib/TrueType/File.php')) {
            // This method indexes the namespace at a fixed depth in upstream code.
            $contents=str_replace('return $class_parts[1];','return $class_parts['.(count(explode('\\',$prefix))+1).'];',$contents);
        }
        return $contents;
    }],
];
