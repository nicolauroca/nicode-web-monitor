<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Fixed public-page audits. No authentication, scripts, headers or arbitrary provider endpoints. */
final class QualityContract
{
    public const PROVIDERS = [
        'pagespeed'=>'Lighthouse · PageSpeed Insights', 'crux'=>'CrUX · usuarios reales',
        'crux_history'=>'CrUX · historial de usuarios reales', 'webpagetest'=>'WebPageTest',
        'gtmetrix'=>'GTmetrix', 'lighthouse_import'=>'Lighthouse · informe importado',
    ];
    public const CONSENTS = [
        'pagespeed'=>'quality_lighthouse', 'crux'=>'quality_crux', 'crux_history'=>'quality_crux',
        'webpagetest'=>'quality_webpagetest', 'gtmetrix'=>'quality_gtmetrix', 'lighthouse_import'=>'quality_imports',
    ];
    public const CATEGORIES = ['performance'=>'Rendimiento','accessibility'=>'Accesibilidad','best-practices'=>'Buenas prácticas','seo'=>'SEO'];
    public const METRICS = [
        'lcp_ms'=>['LCP','ms'], 'fcp_ms'=>['FCP','ms'], 'tbt_ms'=>['TBT','ms'],
        'cls'=>['CLS',''], 'speed_index_ms'=>['Speed Index','ms'], 'ttfb_ms'=>['TTFB','ms'],
        'fully_loaded_ms'=>['Carga completa','ms'], 'requests'=>['Solicitudes',''],
        'transfer_bytes'=>['Transferencia','bytes'], 'inp_ms'=>['INP','ms'],
    ];
    public static function text(mixed $value,int $limit=160):string
    {
        if(!is_string($value)||!mb_check_encoding($value,'UTF-8'))return '';
        return mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',$value)),0,$limit);
    }
    public static function number(mixed $value,float $max=1000000000):?float
    {
        if((!is_int($value)&&!is_float($value))||!is_finite((float)$value)||$value<0||$value>$max)return null;
        return (float)$value;
    }
    public static function score(mixed $value,bool $fraction=true):?float
    {
        $n=self::number($value,$fraction?1:100);return $n===null?null:round($fraction?$n*100:$n,2);
    }
    public static function hash(array $value):string
    {
        $sort=function(array $a)use(&$sort):array{if(!array_is_list($a))ksort($a);foreach($a as &$v)if(is_array($v))$v=$sort($v);unset($v);return $a;};
        return hash('sha256',json_encode($sort($value),JSON_THROW_ON_ERROR));
    }
    public static function definition(array $value):array
    {
        $label=self::text($value['label']??'',120);$path=$value['path']??null;
        if(!is_string($path)||$label===''||!is_bool($value['enabled']??null))throw new \InvalidArgumentException('quality_invalid_page');
        $p=PageCheckContract::definition(['label'=>$label,'path'=>$path,'marker'=>'','maximum_ms'=>5000,'interval_seconds'=>900,'enabled'=>$value['enabled']]);
        return ['label'=>$label,'path'=>$p['path'],'enabled'=>$p['enabled']];
    }
    public static function target(string $base,string $path):string
    {
        $base=\Nicode\Component\NicodeWebMonitor\Administrator\Connection\PublicAddress::url($base);
        $definition=self::definition(['label'=>'Página','path'=>$path,'enabled'=>true]);$url=rtrim($base,'/').$definition['path'];return self::reportedUrl($url,$url);
    }
    public static function reportedUrl(mixed $url,string $requested):string
    {
        if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$url))throw new \RuntimeException('quality_target_mismatch');
        $a=parse_url($requested);$b=parse_url($url);
        if(!$a||!$b||($b['scheme']??'')!=='https'||array_intersect(['user','pass','query','fragment'],array_keys($b))
            ||strtolower($a['host'])!==strtolower($b['host'])||($a['port']??443)!==($b['port']??443))throw new \RuntimeException('quality_target_mismatch');
        $path=$b['path']??'/';self::definition(['label'=>'Resultado','path'=>$path,'enabled'=>true]);
        foreach(explode('/',strtolower(rawurldecode($path))) as $part)if(in_array($part,['administrator','api','installation','cli','plugins','cache','tmp','logs'],true))throw new \RuntimeException('quality_target_mismatch');
        return 'https://'.strtolower($b['host']).(($b['port']??443)!==443?':'.$b['port']:'').$path;
    }
    public static function origin(string $url):string
    {
        $p=parse_url($url);return 'https://'.strtolower($p['host']).(($p['port']??443)!==443?':'.$p['port']:'');
    }
    public static function selection(array $providers,array $devices):array
    {
        foreach([...$providers,...$devices] as $v)if(!is_string($v))throw new \InvalidArgumentException('quality_invalid_selection');
        if(!array_is_list($providers)||!$providers||count($providers)>5||array_diff($providers,['pagespeed','crux','crux_history','webpagetest','gtmetrix'])
            ||!array_is_list($devices)||!$devices||count($devices)>2||array_diff($devices,['mobile','desktop']))throw new \InvalidArgumentException('quality_invalid_selection');
        $providers=array_values(array_unique($providers));$devices=array_values(array_unique($devices));sort($providers);sort($devices);return ['providers'=>$providers,'devices'=>$devices];
    }
    public static function period(array $date):string
    {
        if(!is_int($date['year']??null)||!is_int($date['month']??null)||!is_int($date['day']??null)
            ||$date['year']<2000||$date['year']>2100||!checkdate($date['month'],$date['day'],$date['year']))throw new \RuntimeException('quality_invalid_period');
        return sprintf('%04d-%02d-%02d',$date['year'],$date['month'],$date['day']);
    }
    public static function metricTone(string $metric,?float $value):string
    {
        if($value===null)return 'unknown';$limits=match($metric){'lcp_ms'=>[2500,4000],'inp_ms'=>[200,500],'cls'=>[0.1,0.25],'fcp_ms'=>[1800,3000],'ttfb_ms'=>[800,1800],default=>null};
        return $limits===null?'neutral':($value<=$limits[0]?'good':($value<=$limits[1]?'needs_improvement':'poor'));
    }
    public static function cwv(array $metrics):string
    {
        $tones=[];foreach(['lcp_ms','inp_ms','cls'] as $name)$tones[]=self::metricTone($name,$metrics[$name]['p75']??null);
        if(in_array('poor',$tones,true)||in_array('needs_improvement',$tones,true))return 'not_passed';
        return in_array('unknown',$tones,true)?'insufficient_data':'passed';
    }
    public static function report(string $provider,string $target,string $device,string $kind='lab'):array
    {
        if(!isset(self::PROVIDERS[$provider])||!in_array($device,['mobile','desktop'],true)||!in_array($kind,['lab','field','field_history'],true))throw new \InvalidArgumentException('quality_invalid_report');
        return ['schema'=>1,'provider'=>$provider,'kind'=>$kind,'device'=>$device,'requested_url'=>$target,'final_url'=>$target,
            'observed_at'=>gmdate('Y-m-d\TH:i:s\Z'),'status'=>'complete','engine'=>'','context'=>[],
            'scores'=>array_fill_keys([...array_keys(self::CATEGORIES),'structure'],null),
            'metrics'=>array_fill_keys(array_keys(self::METRICS),null),'secondary_metrics'=>null,'audits'=>[],'resources'=>[],
            'field'=>null,'history'=>[],'warnings'=>[],'report_url'=>null,'profile_key'=>''];
    }
    public static function seal(array $report):array
    {
        $report['profile_key']=self::hash(['provider'=>$report['provider'],'kind'=>$report['kind'],'device'=>$report['device'],
            'requested_url'=>$report['requested_url'],'url'=>$report['final_url'],'engine'=>$report['engine'],'context'=>$report['context']]);
        if(strlen(json_encode($report,JSON_THROW_ON_ERROR))>1048576)throw new \RuntimeException('quality_report_limit');return $report;
    }
    public static function comparison(array $a,array $b):array
    {
        if(($a['profile_key']??'')===''||($a['profile_key']??'')!==($b['profile_key']??'')||$a['kind']!==$b['kind']||($a['context']['conditions_verified']??true)===false||($b['context']['conditions_verified']??true)===false)return ['comparable'=>false,'scores'=>[],'metrics'=>[]];
        $r=['comparable'=>true,'scores'=>[],'metrics'=>[]];foreach(['scores','metrics'] as $group)foreach($a[$group] as $key=>$v)$r[$group][$key]=$v!==null&&($b[$group][$key]??null)!==null?round($v-$b[$group][$key],4):null;return $r;
    }
}
