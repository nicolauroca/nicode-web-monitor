<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** URL and origin records remain separate; no laboratory surrogate for missing field data. */
final class CruxReport
{
    public const METRICS=['largest_contentful_paint'=>'lcp_ms','interaction_to_next_paint'=>'inp_ms','cumulative_layout_shift'=>'cls','first_contentful_paint'=>'fcp_ms','experimental_time_to_first_byte'=>'ttfb_ms'];
    public static function parse(array $data,string $target,string $device,string $scope,bool $history=false):array
    {
        $r=QualityContract::report($history?'crux_history':'crux',$target,$device,$history?'field_history':'field');$record=$data['record']??null;
        if(!in_array($scope,['url','origin'],true)||!is_array($record)||($record['key']['formFactor']??'')!==($device==='mobile'?'PHONE':'DESKTOP'))throw new \RuntimeException('quality_invalid_crux');
        $key=$scope==='origin'?QualityContract::origin($target):$target;
        $returned=$record['key'][$scope]??null;
        if($scope==='url'&&is_string($returned))$returned=QualityContract::reportedUrl($returned,$target);
        if($returned!==$key)throw new \RuntimeException('quality_target_mismatch');
        $r['context']=['scope'=>$scope,'form_factor'=>$record['key']['formFactor']];$r['engine']='CrUX';
        if($history){
            $periods=$record['collectionPeriods']??null;if(!is_array($periods)||!array_is_list($periods)||count($periods)>60||!$periods)throw new \RuntimeException('quality_invalid_crux');
            foreach($periods as $i=>$period){$row=['first_date'=>QualityContract::period($period['firstDate']??[]),'last_date'=>QualityContract::period($period['lastDate']??[]),'metrics'=>[]];
                if($row['first_date']>$row['last_date']||$row['last_date']>gmdate('Y-m-d',time()+86400)||($i>0&&$row['last_date']<=$r['history'][$i-1]['last_date']))throw new \RuntimeException('quality_invalid_period');
                foreach(self::METRICS as $name=>$metric)$row['metrics'][$metric]=self::value($record['metrics'][$name]['percentilesTimeseries']['p75s'][$i]??null,$metric);
                $r['history'][]=$row;
            }
            foreach(end($r['history'])['metrics'] as $name=>$value)$r['metrics'][$name]=$value;$r['observed_at']=end($r['history'])['last_date'];
        }else{
            $r['field']=['scope'=>$scope,'first_date'=>QualityContract::period($record['collectionPeriod']['firstDate']??[]),'last_date'=>QualityContract::period($record['collectionPeriod']['lastDate']??[]),'metrics'=>[],'cwv'=>'insufficient_data'];
            if($r['field']['first_date']>$r['field']['last_date']||$r['field']['last_date']>gmdate('Y-m-d',time()+86400))throw new \RuntimeException('quality_invalid_period');$r['observed_at']=$r['field']['last_date'];
            foreach(self::METRICS as $name=>$metric){$m=$record['metrics'][$name]??[];$bins=[];
                foreach(array_slice(is_array($m['histogram']??null)?$m['histogram']:[],0,3) as $bin)$bins[]=['start'=>self::value($bin['start']??null,$metric),'end'=>self::value($bin['end']??null,$metric),'density'=>QualityContract::number($bin['density']??null,1)];
                $r['field']['metrics'][$metric]=['p75'=>self::value($m['percentiles']['p75']??null,$metric),'histogram'=>$bins];$r['metrics'][$metric]=$r['field']['metrics'][$metric]['p75'];
            }$r['field']['cwv']=QualityContract::cwv($r['field']['metrics']);
        }
        return QualityContract::seal($r);
    }
    private static function value(mixed $v,string $metric):?float
    {
        if(is_string($v)&&preg_match('/^[0-9]+(?:\.[0-9]+)?$/D',$v))$v=(float)$v;return QualityContract::number($v,$metric==='cls'?10000:1000000000);
    }
    public static function noData(string $target,string $device,string $scope,bool $history):array
    {
        $r=QualityContract::report($history?'crux_history':'crux',$target,$device,$history?'field_history':'field');$r['status']='no_data';$r['engine']='CrUX';$r['context']=['scope'=>$scope,'form_factor'=>$device==='mobile'?'PHONE':'DESKTOP'];$r['warnings']=['insufficient_crux_samples'];return QualityContract::seal($r);
    }
}
