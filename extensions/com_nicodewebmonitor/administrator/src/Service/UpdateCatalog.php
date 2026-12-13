<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Planning projection of a dated inventory. Never refreshes providers or authorizes installation. */
final class UpdateCatalog
{
    public static function read(array $observation, ?int $now = null): array
    {
        $now ??= time();
        $inventory = $observation['inventory'] ?? [];
        $section = $inventory['sections']['updates'] ?? [];
        $result = ['state'=>'unavailable', 'observed_at'=>$inventory['collected_at'] ?? null,
            'sources_at'=>null, 'truncated'=>false, 'items'=>[], 'discarded'=>0];
        if (!($observation['ok'] ?? false)) { return $result; }
        if (($section['status'] ?? '') !== 'available') {
            $result['state'] = ($section['status'] ?? '') === 'denied' ? 'denied' : 'unavailable';
            return $result;
        }
        $data = $section['data'];
        $result['sources_at'] = $data['oldest_checked_at'] ?? null;
        $result['truncated'] = ($data['truncated'] ?? false) === true;
        $fresh = static function (mixed $date) use ($now): bool {
            if (!is_string($date)) { return false; }
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $date, new \DateTimeZone('UTC'));
            return $parsed && $parsed->format('Y-m-d\TH:i:s\Z') === $date
                && $parsed->getTimestamp() <= $now + 60 && $parsed->getTimestamp() >= $now - 86400;
        };
        $result['state'] = $fresh($result['observed_at']) && $fresh($observation['received_at'] ?? null)
            && $fresh($result['sources_at']) && ($data['enabled_sources'] ?? 0) > 0 ? 'observed' : 'stale';
        $groups = [];
        foreach (array_slice($data['items'] ?? [], 0, InventorySchema::ROW_LIMIT) as $row) {
            $id = $row['extension_id'] ?? null;
            if (!is_int($id) || $id < 1) { $result['discarded']++; continue; }
            $from = $row['current_version'] ?? null; $to = $row['version'] ?? null;
            $valid = self::version($from) && self::version($to);
            if ($valid && !version_compare($to, $from, '>')) { $result['discarded']++; continue; }
            $core = ($row['type'] ?? '') === 'file' && ($row['element'] ?? '') === 'joomla';
            $key = $id.':'.($core ? 'core' : 'extension');
            $entry = ['id'=>$id, 'name'=>$row['name'] ?? $row['element'] ?? 'Extensión', 'type'=>$row['type'] ?? '',
                'element'=>$row['element'] ?? '', 'from'=>$from, 'to'=>$to, 'core'=>$core,
                'state'=>$valid ? 'detected' : 'unknown', 'offers'=>[]];
            if (!isset($groups[$key])) { $groups[$key] = $entry; }
            $signature = json_encode([$from, $to, $entry['type'], $entry['element']], JSON_THROW_ON_ERROR);
            $groups[$key]['offers'][$signature] = true;
            if (count($groups[$key]['offers']) > 1) { $groups[$key]['state'] = 'ambiguous'; $groups[$key]['to'] = null; }
        }
        foreach ($groups as $entry) { unset($entry['offers']); $result['items'][] = $entry; }
        usort($result['items'], static fn($a, $b) => ($b['core'] <=> $a['core']) ?: strnatcasecmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']));
        return $result;
    }

    public static function matches(array $offer, array $review): bool
    {
        return !$offer['core'] && $offer['state'] === 'detected' && ($review['status'] ?? '') === 'prepared'
            && ($review['plan']['extension_id'] ?? null) === $offer['id']
            && ($review['plan']['from'] ?? null) === $offer['from'] && ($review['plan']['to'] ?? null) === $offer['to']
            && ($review['review']['identity']['type'] ?? null) === $offer['type']
            && ($review['review']['identity']['element'] ?? null) === $offer['element'];
    }

    private static function version(mixed $v): bool { return is_string($v) && (bool)preg_match('/^[0-9][a-zA-Z0-9.+_-]{0,79}$/D', $v); }
}
