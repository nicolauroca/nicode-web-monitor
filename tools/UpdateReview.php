<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Public, bounded review of a locally prepared update. No credentials, paths or download URLs. */
final class UpdateReview
{
    public static function project(array $permit, string $hash, bool $offline, bool $maintenanceAvailable = false): array
    {
        if (($permit['kind'] ?? '') === 'compound-package-v1') {
            $receipt = PackageReceipt::project(['status'=>'uncertain', 'plan'=>$permit['plan']]);
            $parent = $receipt['compound']['before']['parents'][0];
            $plan = $receipt['plan']; $identity = $parent['identity']; $targets = [];
            foreach ($receipt['compound']['targets'] as $target) {
                $before = array_values(array_filter($receipt['compound']['before']['children'],
                    static fn($row) => $row['identity'] === $target['identity']));
                if (count($before) !== 1) { throw new \RuntimeException('Ambiguous child'); }
                $targets[] = ['identity'=>$target['identity'], 'from'=>$before[0]['version'], 'to'=>$target['version']];
            }
        } else {
            $plan = $permit['plan']; $identity = $permit['identity']; $targets = [];
        }
        return self::validate(['status'=>'prepared', 'plan'=>$plan, 'review'=>[
            'hash'=>$hash, 'expires_at'=>$permit['expires_at'], 'offline'=>$offline, 'maintenance_available'=>$maintenanceAvailable,
            'identity'=>$identity, 'targets'=>$targets,
        ]]);
    }

    /** Also used by Central: authenticated remote data still needs validation and an allowlist. */
    public static function validate(array $data): array
    {
        $p = $data['plan'] ?? null; $r = $data['review'] ?? null;
        if (($data['status'] ?? '') !== 'prepared' || !is_array($p) || !is_array($r)
            || !is_int($p['extension_id'] ?? null) || $p['extension_id'] < 1
            || !self::version($p['from'] ?? null) || !self::version($p['to'] ?? null)
            || !version_compare($p['to'], $p['from'], '>') || !self::digest($p['package_sha256'] ?? null)
            || !self::digest($r['hash'] ?? null) || !is_int($r['expires_at'] ?? null) || $r['expires_at'] < 1
            || !is_bool($r['offline'] ?? null) || !is_bool($r['maintenance_available'] ?? null) || !is_array($r['targets'] ?? null)
            || !array_is_list($r['targets']) || count($r['targets']) > 32) {
            throw new \UnexpectedValueException('Invalid update review');
        }
        $identity = self::identity($r['identity'] ?? null); $targets = []; $seen = [];
        foreach ($r['targets'] as $target) {
            if (!is_array($target) || !self::version($target['from'] ?? null) || !self::version($target['to'] ?? null)
                || version_compare($target['to'], $target['from'], '<')) { throw new \UnexpectedValueException('Invalid target'); }
            $id = self::identity($target['identity'] ?? null); $key = json_encode($id, JSON_THROW_ON_ERROR);
            if ($id['type'] === 'package' || isset($seen[$key])) { throw new \UnexpectedValueException('Duplicate or nested target'); }
            $seen[$key] = true;
            $targets[] = ['identity'=>$id, 'from'=>$target['from'], 'to'=>$target['to']];
        }
        if (($identity['type'] === 'package') !== (count($targets) > 0)) { throw new \UnexpectedValueException('Invalid package targets'); }
        return ['status'=>'prepared', 'plan'=>array_intersect_key($p, array_flip(['extension_id','from','to','package_sha256'])),
            'review'=>['hash'=>$r['hash'], 'expires_at'=>$r['expires_at'], 'offline'=>$r['offline'],
                'maintenance_available'=>$r['maintenance_available'], 'identity'=>$identity, 'targets'=>$targets]];
    }

    private static function identity(mixed $id): array
    {
        if (!is_array($id) || !in_array($id['type'] ?? null, ['plugin','module','component','template','library','package'], true)
            || !is_string($id['element'] ?? null) || !preg_match('/^[a-z0-9_]{1,128}$/D', $id['element'])
            || !is_string($id['folder'] ?? null) || !preg_match('/^[a-z0-9_]{0,128}$/D', $id['folder'])
            || !in_array($id['client_id'] ?? null, [0,1], true)) { throw new \UnexpectedValueException('Invalid identity'); }
        return array_intersect_key($id, array_flip(['type','element','folder','client_id']));
    }

    private static function version(mixed $v): bool { return is_string($v) && (bool)preg_match('/^[0-9][a-zA-Z0-9.+_-]{0,79}$/D', $v); }
    private static function digest(mixed $v): bool { return is_string($v) && (bool)preg_match('/^[a-f0-9]{64}$/D', $v); }
}
