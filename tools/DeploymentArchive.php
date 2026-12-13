<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Inspect data only; never load third-party PHP during a deployment review. */
final class DeploymentArchive
{
    public static function inspect(string $path, string $hash): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash) || !is_file($path) || is_link($path)
            || filesize($path) > 67108864 || !hash_equals($hash, hash_file('sha256', $path))) {
            throw new \RuntimeException('package_integrity_failed');
        }
        $budget = 0;
        $zip = PackagePreflight::open($path, $budget);
        try {
            [$filename, $manifest] = PackagePreflight::manifest($zip);
            $requirements = [self::requirements($manifest)];
            if ((string)$manifest['type'] === 'package') {
                $report = PackagePreflight::inspect($path, $hash);
                $identity = ['type'=>'package', 'element'=>$report['element'], 'folder'=>'', 'client_id'=>0];
                $targets = $report['targets'];
                foreach ($report['children'] as $child) {
                    $temp = tempnam(sys_get_temp_dir(), 'nwm-deploy-');
                    if ($temp === false) throw new \RuntimeException('inspection_unavailable');
                    try {
                        $bytes = $zip->getFromName($child['archive']);
                        if (!is_string($bytes) || file_put_contents($temp, $bytes) !== strlen($bytes)) throw new \RuntimeException('inspection_unavailable');
                        $childBudget = 0;
                        $childZip = PackagePreflight::open($temp, $childBudget);
                        $budget += $childBudget;
                        try { [, $childManifest] = PackagePreflight::manifest($childZip); $requirements[] = self::requirements($childManifest); }
                        finally { $childZip->close(); }
                    } finally { unlink($temp); }
                }
                $version = $report['to'];
            } else {
                $identity = ExtensionIdentity::read($manifest, $filename);
                $version = PackagePreflight::version($manifest);
                $targets = [];
            }
            if (!hash_equals($hash, hash_file('sha256', $path))) throw new \RuntimeException('package_integrity_failed');
            return ['schema'=>1, 'identity'=>$identity, 'version'=>$version, 'targets'=>$targets,
                'requirements'=>$requirements, 'sha256'=>$hash, 'bytes'=>filesize($path), 'expanded_bytes'=>$budget];
        } finally { $zip->close(); }
    }

    private static function requirements(\SimpleXMLElement $m): array
    {
        // Unknown dependency languages cannot silently become an empty dependency list.
        if (isset($m->dependencies) && count($m->dependencies->children())) throw new \RuntimeException('unknown_dependency_contract');
        $minimum = trim((string)$m['version']);
        if ($minimum !== '' && !preg_match('/^\d+(?:\.\d+){0,3}$/D', $minimum)) throw new \RuntimeException('unknown_platform_contract');
        $php = trim((string)$m->php_minimum);
        if ($php !== '' && !preg_match('/^\d+(?:\.\d+){0,3}$/D', $php)) throw new \RuntimeException('unknown_platform_contract');
        $platforms = [];
        foreach ($m->targetplatform ?? [] as $target) {
            if ((string)$target['name'] !== 'joomla' || strlen((string)$target['version']) > 128 || str_contains((string)$target['version'], '~')) throw new \RuntimeException('unknown_platform_contract');
            $platforms[] = (string)$target['version'];
        }
        return ['joomla_min'=>$minimum, 'php_min'=>$php, 'platforms'=>$platforms, 'has_script'=>(string)$m->scriptfile !== ''];
    }
}
