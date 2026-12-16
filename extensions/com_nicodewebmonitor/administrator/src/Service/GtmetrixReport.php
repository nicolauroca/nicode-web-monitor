<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

final class GtmetrixReport
{
    public static function parse(array $a,array $job):array
    {
        if(QualityContract::reportedUrl($a['url']??null,$job['target'])!==$job['target']||($a['test']??'')!==$job['remote_id']
            ||($a['browser']??'')!==$job['options']['browser']||($a['location']??'')!==$job['options']['location'])throw new \RuntimeException('quality_target_mismatch');
        $r=QualityContract::report('gtmetrix',$job['target'],$job['device']);$r['engine']='GTmetrix Lighthouse';$r['context']=$job['options'];$r['context']['conditions_verified']=false;$r['observed_at']='';
        $r['scores']['performance']=QualityContract::score($a['performance_score']??null,false);$r['scores']['structure']=QualityContract::score($a['structure_score']??null,false);
        foreach(['largest_contentful_paint'=>'lcp_ms','first_contentful_paint'=>'fcp_ms','total_blocking_time'=>'tbt_ms','cumulative_layout_shift'=>'cls','speed_index'=>'speed_index_ms','time_to_first_byte'=>'ttfb_ms','fully_loaded_time'=>'fully_loaded_ms','page_requests'=>'requests','page_bytes'=>'transfer_bytes'] as $name=>$metric)$r['metrics'][$metric]=QualityContract::number($a[$name]??null,$metric==='cls'?10000:1000000000);
        if(is_int($a['created']??null)&&$a['created']>0&&$a['created']<=time()+300)$r['observed_at']=gmdate('Y-m-d\TH:i:s\Z',$a['created']);
        $r['warnings'][]='gtmetrix_categories_depend_on_report';$r['report_url']='https://gtmetrix.com/reports/'.parse_url($job['target'],PHP_URL_HOST).'/'.rawurlencode($job['report_id']).'/';return QualityContract::seal($r);
    }
}
