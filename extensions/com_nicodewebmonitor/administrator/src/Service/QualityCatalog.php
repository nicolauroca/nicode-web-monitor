<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Retains only available account choices, never server IPs, API links or credentials. */
final class QualityCatalog
{
    public static function gtmetrix(array $locations,array $browsers):array
    {
        if(!is_array($locations['data']??null)||!is_array($browsers['data']??null)||count($locations['data'])>200||count($browsers['data'])>200)throw new \RuntimeException('quality_catalog_unavailable');
        $result=['locations'=>[],'browsers'=>[]];
        foreach($browsers['data'] as $b){
            if(($b['type']??'')!=='browser'||!is_array($b['attributes']??null))continue;$id=QualityProviders::remoteId($b['id']??'');$a=$b['attributes'];
            $device=match($a['platform']??''){'desktop'=>'desktop','mobile','android','ios'=>'mobile',default=>null};if($device===null)continue;
            $result['browsers'][]=['id'=>$id,'label'=>QualityContract::text($a['name']??$id,120),'device'=>$device,'lighthouse'=>($a['lighthouse']??false)===true,'throttle'=>($a['throttle']??false)===true];
        }
        foreach($locations['data'] as $l){
            if(($l['type']??'')!=='location'||($l['attributes']['account_has_access']??false)!==true||($l['attributes']['active_location']??false)!==true)continue;
            $ids=array_values(array_intersect(is_array($l['attributes']['browsers']??null)?$l['attributes']['browsers']:[],array_column($result['browsers'],'id')));if(!$ids)continue;
            $result['locations'][]=['id'=>QualityProviders::remoteId($l['id']??''),'label'=>QualityContract::text($l['attributes']['name']??'',120),'browsers'=>$ids];
        }
        if(!$result['locations']||!$result['browsers'])throw new \RuntimeException('quality_catalog_unavailable');return $result;
    }
    public static function webpagetest(array $data):array
    {
        $items=$data['data']??null;if(!is_array($items))throw new \RuntimeException('quality_catalog_unavailable');$result=['locations'=>[]];$count=0;
        $walk=function(array $items,int $depth)use(&$walk,&$result,&$count):void{
            if($depth>5)throw new \RuntimeException('quality_catalog_unavailable');
            foreach($items as $id=>$item){if(++$count>2000)throw new \RuntimeException('quality_catalog_unavailable');if(!is_array($item))continue;
                $browser=$item['Browsers']??$item['Browser']??$item['browser']??'';$label=$item['Label']??$item['label']??'';$agent=$item['location']??$id;
                if(strtoupper((string)($item['status']??''))==='OFFLINE')continue;
                if(is_string($agent)&&preg_match('/^[A-Za-z0-9_:.-]{1,120}$/D',$agent)&&is_string($label)&&$label!==''&&is_string($browser)&&in_array('Chrome',array_map('trim',explode(',',$browser)),true)){
                    if(str_contains($agent,':')&&!str_ends_with($agent,':Chrome'))continue;
                    $location=str_contains($agent,':')?$agent:$agent.':Chrome';$result['locations'][]=['id'=>$location,'label'=>QualityContract::text($label,140)];
                }else $walk($item,$depth+1);
            }
        };$walk($items,0);$result['locations']=array_values(array_column($result['locations'],null,'id'));
        if(!$result['locations']||count($result['locations'])>200)throw new \RuntimeException('quality_catalog_unavailable');return $result;
    }
    public static function options(string $provider,string $device,array $options,array $catalog):array
    {
        if(in_array($provider,['pagespeed','crux','crux_history'],true))return [];
        $location=$options[$device.'_location']??'';$row=array_values(array_filter($catalog['locations']??[],static fn($r)=>$r['id']===$location));
        if(count($row)!==1)throw new \RuntimeException('quality_choose_location');
        $network=$device==='mobile'?['down_kbps'=>9000,'up_kbps'=>1600,'latency_ms'=>150]:['down_kbps'=>20000,'up_kbps'=>5000,'latency_ms'=>25];
        if($provider==='webpagetest')return ['location'=>$location,'mobile_emulated'=>$device==='mobile','runs'=>1,'repeat_view'=>false,'lighthouse'=>true,'network'=>$network];
        $browser=$options[$device.'_browser']??'';$rows=array_values(array_filter($catalog['browsers']??[],static fn($b)=>$b['id']===$browser&&$b['device']===$device));
        if(count($rows)!==1||!in_array($browser,$row[0]['browsers'],true)||!$rows[0]['throttle'])throw new \RuntimeException('quality_choose_browser');
        return ['location'=>$location,'browser'=>$browser,'mobile_emulated'=>false,'lighthouse'=>$rows[0]['lighthouse'],'network'=>$network];
    }
}
