<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Plugin\Console\NicodeWebMonitor\Inventory;

final class ExtensionRecord
{
    private static function text(mixed $v,int $limit):string{return is_string($v)&&mb_check_encoding($v,'UTF-8')?mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',$v)),0,$limit):'';}
    /** Explicit allowlist: never forward params, update URLs, keys or manifest contents. */
    public static function fromRow(array $row,bool $advisories=false): array
    {
        $manifest = json_decode((string) ($row['manifest_cache'] ?? ''), true);
        $version = is_array($manifest) ? ($manifest['version'] ?? null) : null;
        $version = is_string($version) && preg_match('/\A[0-9][a-zA-Z0-9.+_-]{0,79}\z/D', $version) ? $version : null;
        return [
            'id' => (int) $row['extension_id'],
            'name' => (string) $row['name'],
            'type' => (string) $row['type'],
            'element' => (string) $row['element'],
            'folder' => (string) $row['folder'],
            'client_id' => (int) $row['client_id'],
            'package_id' => isset($row['package_id']) ? (int)$row['package_id'] : null,
            'enabled' => (bool) $row['enabled'],
            'manifest_name'=>$advisories?self::text($manifest['name']??$row['name'],160):null,
            'author'=>$advisories?self::text($manifest['author']??'',120):null,
            'author_host'=>$advisories?self::host($manifest['authorUrl']??''):null,
            'version' => ['status' => $version === null ? 'unknown' : 'available', 'value' => $version],
        ];
    }
    private static function host(mixed $v):string{
        if(!is_string($v)||strlen($v)>240||preg_match('/[\x00-\x20\\\\]/',$v))return '';$p=parse_url(str_contains($v,'://')?$v:'https://'.$v);if(!$p||isset($p['user'])||isset($p['pass']))return '';$host=strtolower($p['host']??'');return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)?preg_replace('/^www\./','',$host):'';
    }
}
