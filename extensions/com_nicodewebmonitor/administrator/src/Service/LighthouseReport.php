<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Allowlisted Lighthouse JSON only; no screenshots, DOM snippets, HTML, headers or trace bodies. */
final class LighthouseReport
{
    public static function parse(array $lhr,string $target,string $device,string $provider='pagespeed'):array
    {
        $r=QualityContract::report($provider,$target,$device);
        if(!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-+][A-Za-z0-9.-]+)?$/D',$lhr['lighthouseVersion']??''))throw new \RuntimeException('quality_invalid_lighthouse');
        if(QualityContract::reportedUrl($lhr['requestedUrl']??null,$target)!==$target)throw new \RuntimeException('quality_target_mismatch');
        $r['final_url']=QualityContract::reportedUrl($lhr['finalDisplayedUrl']??$lhr['finalUrl']??null,$target);$r['engine']='Lighthouse '.$lhr['lighthouseVersion'];
        $form=$lhr['configSettings']['formFactor']??$lhr['configSettings']['emulatedFormFactor']??null;if($form!==$device)throw new \RuntimeException('quality_device_mismatch');
        $date=$lhr['fetchTime']??'';$at=is_string($date)?strtotime($date):false;
        if(!$at||$at>time()+300||$at<time()-5*366*86400)throw new \RuntimeException('quality_invalid_observation_date');$r['observed_at']=gmdate('Y-m-d\TH:i:s\Z',$at);
        $r['context']=['form_factor'=>$form,'throttling_method'=>QualityContract::text($lhr['configSettings']['throttlingMethod']??'',40)];
        foreach(['rttMs','throughputKbps','requestLatencyMs','downloadThroughputKbps','uploadThroughputKbps','cpuSlowdownMultiplier'] as $key)$r['context'][$key]=QualityContract::number($lhr['configSettings']['throttling'][$key]??null);
        foreach(['hostUserAgent','networkUserAgent'] as $key)$r['context'][$key]=QualityContract::text($lhr['environment'][$key]??'',240);
        $r['context']['conditions_verified']=$r['context']['throttling_method']!==''&&$r['context']['cpuSlowdownMultiplier']!==null;
        $all=$lhr['audits']??null;if(!is_array($all)||count($all)>1000)throw new \RuntimeException('quality_invalid_lighthouse');$membership=[];
        foreach(QualityContract::CATEGORIES as $category=>$label){
            $c=$lhr['categories'][$category]??null;$r['scores'][$category]=is_array($c)?QualityContract::score($c['score']??null):null;
            foreach(is_array($c['auditRefs']??null)?$c['auditRefs']:[] as $ref)if(is_string($ref['id']??null))$membership[$ref['id']][]=$category;
        }
        foreach(['largest-contentful-paint'=>'lcp_ms','first-contentful-paint'=>'fcp_ms','total-blocking-time'=>'tbt_ms','cumulative-layout-shift'=>'cls','speed-index'=>'speed_index_ms','server-response-time'=>'ttfb_ms','total-byte-weight'=>'transfer_bytes'] as $audit=>$metric)$r['metrics'][$metric]=QualityContract::number($all[$audit]['numericValue']??null,$metric==='cls'?10000:1000000000);
        foreach($all as $id=>$a){
            if(!is_string($id)||!preg_match('/^[a-z0-9-]{1,100}$/D',$id)||!is_array($a)||!isset($membership[$id]))continue;
            if(count($r['audits'])>=500)throw new \RuntimeException('quality_audit_limit');
            $mode=$a['scoreDisplayMode']??'informative';if(!in_array($mode,['numeric','binary','manual','informative','notApplicable','error'],true))$mode='informative';
            $description=QualityContract::text($a['description']??'',1200);$help=null;
            if(preg_match('~\[[^\]]+\]\((https://(?:developer\.chrome\.com|developers\.google\.com|web\.dev|dequeuniversity\.com)/[^\s)]+)\)~',$description,$m))$help=$m[1];
            $description=preg_replace('~\[([^\]]+)\]\([^)]*\)~','$1',$description);
            $r['audits'][]=['id'=>$id,'title'=>QualityContract::text($a['title']??$id,200),'description'=>$description,
                'score'=>QualityContract::score($a['score']??null),'mode'=>$mode,'display'=>QualityContract::text($a['displayValue']??'',200),
                'categories'=>array_values(array_unique($membership[$id])),'help_url'=>$help,
                'savings_ms'=>QualityContract::number($a['details']['overallSavingsMs']??$a['metricSavings']['LCP']??null),
                'savings_bytes'=>QualityContract::number($a['details']['overallSavingsBytes']??null)];
        }
        usort($r['audits'],static fn($a,$b)=>[($a['score']??101),-($a['savings_ms']??0),$a['id']]<=>[($b['score']??101),-($b['savings_ms']??0),$b['id']]);
        foreach(array_slice(is_array($all['resource-summary']['details']['items']??null)?$all['resource-summary']['details']['items']:[],0,30) as $item){
            if(!in_array($item['resourceType']??'',['document','script','stylesheet','image','media','font','other','third-party','total'],true))continue;
            $r['resources'][]=['type'=>$item['resourceType'],'requests'=>QualityContract::number($item['requestCount']??null),'bytes'=>QualityContract::number($item['transferSize']??null)];
        }
        if(isset($lhr['runtimeError'])){$r['status']='partial';$r['warnings'][]='lighthouse_runtime_error';}
        if(in_array(null,array_intersect_key($r['scores'],QualityContract::CATEGORIES),true)){$r['status']='partial';$r['warnings'][]='lighthouse_categories_incomplete';}
        if($provider==='lighthouse_import')$r['warnings'][]='operator_supplied_report';
        return QualityContract::seal($r);
    }
}
