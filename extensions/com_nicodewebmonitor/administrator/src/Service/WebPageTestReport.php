<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

final class WebPageTestReport
{
    public static function parse(array $data,array $job):array
    {
        if(($data['id']??'')!==$job['remote_id']||QualityContract::reportedUrl($data['url']??$data['testUrl']??null,$job['target'])!==$job['target'])throw new \RuntimeException('quality_target_mismatch');
        $view=$data['median']['firstView']??null;if(!is_array($view)||!in_array($view['result']??null,[0,99999],true))throw new \RuntimeException('quality_remote_test_failed');
        $r=QualityContract::report('webpagetest',$job['target'],$job['device']);$r['engine']='WebPageTest';$r['context']=$job['options'];$r['context']['conditions_verified']=false;$r['observed_at']='';
        if(isset($view['URL']))$r['final_url']=QualityContract::reportedUrl($view['URL'],$job['target']);
        foreach(['chromeUserTiming.LargestContentfulPaint'=>'lcp_ms','firstContentfulPaint'=>'fcp_ms','TotalBlockingTime'=>'tbt_ms','chromeUserTiming.CumulativeLayoutShift'=>'cls','SpeedIndex'=>'speed_index_ms','TTFB'=>'ttfb_ms','fullyLoaded'=>'fully_loaded_ms','requests'=>'requests','bytesIn'=>'transfer_bytes'] as $field=>$metric)$r['metrics'][$metric]=QualityContract::number($view[$field]??null,$metric==='cls'?10000:1000000000);
        $at=$data['completed']??$data['testInfo']['completed']??null;if(is_int($at)&&$at>0&&$at<=time()+300)$r['observed_at']=gmdate('Y-m-d\TH:i:s\Z',$at);
        $lhr=$data['lighthouse']['report']??$data['lighthouse']??null;
        if(is_array($lhr)&&isset($lhr['lighthouseVersion'])){
            $lab=LighthouseReport::parse($lhr,$job['target'],$job['device'],'webpagetest');$lab['context']=['webpagetest'=>$job['options'],'lighthouse'=>$lab['context'],'conditions_verified'=>($lab['context']['conditions_verified']??false)&&!($job['manual_attach']??false)];
            // Lighthouse and the WPT navigation are separate samples: keep WPT metrics, and disclose this.
            $lab['secondary_metrics']=$r['metrics'];$lab['warnings'][]='webpagetest_and_lighthouse_separate_runs';$r=$lab;
        }else{$r['status']='partial';$r['warnings'][]='webpagetest_lighthouse_not_returned';}
        if($view['result']===99999){$r['status']='partial';$r['warnings'][]='webpagetest_navigation_incomplete';}
        $r['report_url']='https://www.webpagetest.org/result/'.rawurlencode($job['remote_id']).'/';return QualityContract::seal($r);
    }
}
