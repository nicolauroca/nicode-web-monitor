<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Deterministic per-site review. Requirements supplied by a trusted administrator add restrictions. */
final class DeploymentPlan
{
    public static function hash(array $value): string { return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)); }
    public static function identity(array $identity): string
    {
        if (array_keys($identity) !== ['type','element','folder','client_id']
            || !in_array($identity['type'], ['package','component','plugin','module','template','library','file','language'], true)
            || !preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D', $identity['element'])
            || !preg_match('/^[a-z0-9_-]{0,64}$/D', $identity['folder'])
            || (!in_array($identity['client_id'], [0,1], true) && !($identity['type']==='language' && $identity['client_id']===3))) throw new \InvalidArgumentException('invalid_identity');
        return implode(':', $identity);
    }
    private static function version(string $value): bool { return (bool)preg_match('/^\d+(?:\.\d+){1,3}$/D', $value); }
    public static function environment(array $environment,array $profile): string
    {
        $result=array_intersect_key($environment,array_flip(['joomla','php','database_vendor','database','schema_errors']));
        $required=array_values(array_intersect($profile['php_extensions'],$environment['php_extensions']??[]));sort($required,SORT_STRING);$result['php_extensions']=$required;
        return self::hash($result);
    }
    public static function profile(array $profile): array
    {
        $keys = ['joomla_min','joomla_max','php_min','php_max','mysql_min','mariadb_min','php_extensions','dependencies','conflicts','evidence'];
        if (array_diff(array_keys($profile), [...$keys,'mysql_max','mariadb_max']) || array_diff($keys, array_keys($profile))) throw new \InvalidArgumentException('compatibility_profile_required');
        $keys=[...$keys,'mysql_max','mariadb_max'];$profile+=['mysql_max'=>'','mariadb_max'=>''];
        foreach (['joomla_min','joomla_max','php_min','php_max'] as $key) if (!is_string($profile[$key]) || !self::version($profile[$key])) throw new \InvalidArgumentException('invalid_version_range');
        foreach (['joomla','php'] as $name) if (!version_compare($profile[$name.'_max'], $profile[$name.'_min'], '>')) throw new \InvalidArgumentException('invalid_version_range');
        foreach (['mysql_min','mariadb_min','mysql_max','mariadb_max'] as $key) if (!is_string($profile[$key]) || ($profile[$key] !== '' && !self::version($profile[$key]))) throw new \InvalidArgumentException('invalid_database_requirement');
        foreach(['mysql','mariadb'] as $vendor)if($profile[$vendor.'_max']!==''&&($profile[$vendor.'_min']===''||!version_compare($profile[$vendor.'_max'],$profile[$vendor.'_min'],'>')))throw new \InvalidArgumentException('invalid_database_requirement');
        if ($profile['mysql_min'] === '' && $profile['mariadb_min'] === '') throw new \InvalidArgumentException('database_requirement_required');
        if (!is_array($profile['php_extensions']) || !array_is_list($profile['php_extensions']) || count($profile['php_extensions']) > 32) throw new \InvalidArgumentException('invalid_php_requirement');
        foreach ($profile['php_extensions'] as $ext) if (!is_string($ext) || !preg_match('/^[a-z0-9_]{1,40}$/D', $ext)) throw new \InvalidArgumentException('invalid_php_requirement');
        foreach (['dependencies','conflicts'] as $key) {
            if (!is_array($profile[$key]) || !array_is_list($profile[$key]) || count($profile[$key]) > 32) throw new \InvalidArgumentException('invalid_dependencies');
            foreach ($profile[$key] as $entry) {
                if (!is_array($entry) || array_keys($entry) !== ['identity','min','max']) throw new \InvalidArgumentException('invalid_dependencies');
                self::identity($entry['identity']);
                foreach (['min','max'] as $bound) if (!is_string($entry[$bound]) || ($entry[$bound] !== '' && !self::version($entry[$bound]))) throw new \InvalidArgumentException('invalid_dependencies');
                if($entry['min']!==''&&$entry['max']!==''&&!version_compare($entry['max'],$entry['min'],'>'))throw new \InvalidArgumentException('invalid_dependencies');
            }
        }
        if (!is_string($profile['evidence']) || strlen($profile['evidence']) > 2048 || !filter_var($profile['evidence'], FILTER_VALIDATE_URL)) throw new \InvalidArgumentException('vendor_evidence_required');
        $url = parse_url($profile['evidence']);
        if (($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || preg_match('/[\x00-\x20\x7f]/', $profile['evidence'])) throw new \InvalidArgumentException('vendor_evidence_required');
        return array_replace(array_fill_keys($keys, null), $profile);
    }

    public static function build(array $report, array $profile, array $environment, array $installed): array
    {
        $profile = self::profile($profile); $blocked = [];
        foreach (['joomla','php'] as $key) {
            $current = $environment[$key] ?? '';
            if (!is_string($current) || !self::version($current) || !version_compare($current, $profile[$key.'_min'], '>=') || !version_compare($current, $profile[$key.'_max'], '<')) $blocked[] = $key.'_unsupported';
        }
        $vendor = $environment['database_vendor'] ?? '';
        $minimum = $profile[$vendor.'_min'] ?? '';
        if (!in_array($vendor, ['mysql','mariadb'], true) || $minimum === '' || !self::version($environment['database'] ?? '') || !version_compare($environment['database'], $minimum, '>=')) $blocked[] = 'database_unsupported';
        if(($profile[$vendor.'_max']??'')!==''&&!version_compare($environment['database']??'0',$profile[$vendor.'_max'],'<'))$blocked[]='database_unsupported';
        if (array_diff($profile['php_extensions'], $environment['php_extensions'] ?? [])) $blocked[] = 'php_extension_missing';
        if (($environment['schema_errors'] ?? null) !== 0) $blocked[] = 'schema_not_clean';
        if (!is_int($environment['free_bytes'] ?? null) || $environment['free_bytes'] < 2*$report['expanded_bytes']+$report['bytes']+67108864) $blocked[] = 'insufficient_storage';
        foreach ($report['requirements'] as $requirement) {
            foreach (['joomla','php'] as $key) if ($requirement[$key.'_min'] !== '' && !version_compare($environment[$key] ?? '0', $requirement[$key.'_min'], '>=')) $blocked[] = 'manifest_'.$key.'_unsupported';
            foreach ($requirement['platforms'] as $pattern) {
                $prior = ini_set('pcre.backtrack_limit', '10000');
                try { if (@preg_match('~^(?:'.$pattern.')~D', $environment['joomla'] ?? '') !== 1) $blocked[] = 'manifest_joomla_unsupported'; }
                finally { if ($prior !== false) ini_set('pcre.backtrack_limit', $prior); }
            }
        }
        $index = [];
        foreach ($installed as $row) $index[self::identity($row['identity'])][] = $row;
        $definitions = [['identity'=>$report['identity'], 'version'=>$report['version']], ...$report['targets']];
        $targetKeys = array_map(static fn($t)=>self::identity($t['identity']), $definitions);
        $top = $index[$targetKeys[0]] ?? []; $owner = count($top) === 1 ? $top[0]['id'] : null; $targets = [];
        foreach ($definitions as $n=>$target) {
            $rows = $index[$targetKeys[$n]] ?? []; $row = count($rows) === 1 ? $rows[0] : null;
            if (count($rows) > 1 || ($row && ($row['protected'] || !is_string($row['version']) || !version_compare($target['version'], $row['version'], $n===0?'>':'>=')))) $blocked[] = 'identity_or_version_conflict';
            if ($n === 0 && $row && $row['package_id'] !== 0) $blocked[] = 'update_owning_package';
            if ($n > 0 && $row && ($owner === null || $row['package_id'] !== $owner)) $blocked[] = 'package_ownership_conflict';
            if ($n > 0 && !$row && $owner !== null) $blocked[] = 'package_baseline_incomplete';
            $targets[] = ['identity'=>$target['identity'], 'from'=>$row['version'] ?? null, 'to'=>$target['version'], 'kind'=>$row?'update':'install'];
        }
        if ($report['identity']['type'] === 'package' && $owner !== null) foreach ($installed as $row) if ($row['package_id'] === $owner && !in_array(self::identity($row['identity']), $targetKeys, true)) $blocked[] = 'package_would_remove_unreviewed_child';
        $future = $index;
        foreach ($targets as $target) $future[self::identity($target['identity'])] = [['version'=>$target['to']]];
        foreach (['dependencies','conflicts'] as $key) foreach ($profile[$key] as $constraint) {
            $rows = $future[self::identity($constraint['identity'])] ?? [];
            $matches = count($rows) === 1 && is_string($rows[0]['version']) && ($constraint['min'] === '' || version_compare($rows[0]['version'], $constraint['min'], '>=')) && ($constraint['max'] === '' || version_compare($rows[0]['version'], $constraint['max'], '<'));
            if (($key === 'dependencies' && !$matches) || ($key === 'conflicts' && $matches)) $blocked[] = $key.'_unsatisfied';
        }
        return ['schema'=>1, 'package_sha256'=>$report['sha256'], 'profile_sha256'=>self::hash($profile),
            'environment_sha256'=>self::environment($environment,$profile),
            'baseline_sha256'=>self::hash($installed), 'untouched_sha256'=>self::untouched($installed, $targetKeys),
            'targets'=>$targets, 'blocked'=>array_values(array_unique($blocked)), 'has_scripts'=>in_array(true,array_column($report['requirements'],'has_script'),true)];
    }
    public static function untouched(array $installed, array $keys): string { return self::hash(array_values(array_filter($installed, static fn($r)=>!in_array(self::identity($r['identity']),$keys,true)))); }
}
