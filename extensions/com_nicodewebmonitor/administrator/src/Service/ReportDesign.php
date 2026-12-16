<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** A bounded document contract. Never accepts HTML, CSS, URLs to resources or renderer options. */
final class ReportDesign
{
    public const SECTIONS = ['versions'=>'Versiones observadas','availability'=>'Disponibilidad pública','activity'=>'Actividad e incidencias','updates'=>'Actualizaciones pendientes','quality'=>'Última observación de calidad web'];
    public static function defaults(): array
    {
        return ['title'=>'Informe de mantenimiento','organization'=>'Nicode Web Monitor','client'=>'','intro'=>'',
            'footer'=>'','accent'=>'#6B20DF','layout'=>'cards','sections'=>['versions','availability','activity','updates'],'logo'=>''];
    }
    public static function text(mixed $value, int $maximum, bool $multiline=false): string
    {
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$maximum
            || preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/':'/[\x00-\x1f\x7f]/',$value)) {
            throw new \InvalidArgumentException('Invalid report text');
        }
        return trim($value);
    }
    public static function logo(string $bytes,bool $normalize=true): string
    {
        if (strlen($bytes)>262144 || $bytes==='') { throw new \InvalidArgumentException('Logo must be PNG/JPEG, at most 256 KiB'); }
        $image=@getimagesizefromstring($bytes);
        if (!$image || !in_array($image[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)
            || $image[0]<1 || $image[1]<1 || $image[0]>2048 || $image[1]>1024 || $image[0]*$image[1]>1048576) {
            throw new \InvalidArgumentException('Invalid or oversized report logo');
        }
        if(!function_exists('imagecreatefromstring'))throw new \RuntimeException('GD is required for report logos');
        $bitmap=@imagecreatefromstring($bytes);if(!$bitmap)throw new \InvalidArgumentException('Cannot decode report logo');
        if($normalize){
            // Re-encode uploads: EXIF, comments and other ancillary metadata are not exported.
            $level=ob_get_level();ob_start();
            try{
                if($image[2]===IMAGETYPE_PNG){imagealphablending($bitmap,false);imagesavealpha($bitmap,true);$ok=imagepng($bitmap,null,9);}
                else $ok=imagejpeg($bitmap,null,90);
                $bytes=ob_get_clean();if(!$ok||strlen($bytes)>262144)throw new \InvalidArgumentException('Normalized logo exceeds the image budget');
            }catch(\Throwable $error){while(ob_get_level()>$level)ob_end_clean();throw $error;}
        }
        unset($bitmap);return 'data:'.$image['mime'].';base64,'.base64_encode($bytes);
    }
    public static function clean(array $value): array
    {
        if (array_diff(array_keys($value),array_keys(self::defaults())) || count($value)!==count(self::defaults())) { throw new \InvalidArgumentException('Invalid report design fields'); }
        foreach (['title'=>160,'organization'=>120,'client'=>120,'intro'=>1200,'footer'=>300] as $key=>$maximum) {
            $value[$key]=self::text($value[$key]??null,$maximum,in_array($key,['intro','footer'],true));
        }
        if ($value['title']==='' || $value['organization']==='' || !in_array($value['accent'],['#6B20DF','#1C0D29','#39465A'],true)
            || !in_array($value['layout'],['cards','compact'],true) || !is_array($value['sections'])
            || !$value['sections'] || count($value['sections'])>count(self::SECTIONS) || array_values($value['sections'])!==$value['sections']
            || count(array_unique($value['sections'],SORT_REGULAR))!==count($value['sections'])) { throw new \InvalidArgumentException('Invalid report layout'); }
        foreach($value['sections'] as $section) { if(!is_string($section)||!isset(self::SECTIONS[$section]))throw new \InvalidArgumentException('Invalid report section'); }
        if (!is_string($value['logo']) || strlen($value['logo'])>350000)throw new \InvalidArgumentException('Invalid report logo');
        if ($value['logo']!=='') {
            if(!preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#D',$value['logo'],$match))throw new \InvalidArgumentException('Invalid report logo');
            $bytes=base64_decode($match[2],true);
            if($bytes===false || !hash_equals(self::logo($bytes,false),$value['logo']))throw new \InvalidArgumentException('Invalid report logo');
        }
        return array_replace(self::defaults(),$value);
    }
    public static function hash(array $design): string { return hash('sha256',json_encode(self::clean($design),JSON_THROW_ON_ERROR)); }
    public static function sample(): array
    {
        return ['site'=>'Sitio de ejemplo - datos de muestra','url'=>'https://example.invalid','generated_at'=>gmdate('c'),'period_days'=>30,
            'inventory_observed_at'=>gmdate('c'),'joomla_current_observation'=>'6.x','php_current_observation'=>'8.x','pending_current_observation'=>2,
            'inventory_checks'=>40,'successful_inventory_checks'=>39,'incident_openings'=>1,'coverage_percent'=>97.5,'availability_percent'=>99.8,
            'up_seconds'=>2522146,'down_seconds'=>5054,'unknown_seconds'=>64800];
    }
}
