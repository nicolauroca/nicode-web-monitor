<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;

/** Fixed provider origins and request shapes. Responses cannot supply the next request URL. */
final class QualityProviders
{
    public function __construct(private ?\Closure $transport=null){}
    private function request(#[\SensitiveParameter] string $url,string $method,#[\SensitiveParameter] array $headers,#[\SensitiveParameter] ?string $body,int $timeout=10000,int $redirects=0):array
    {
        $allowed=['https://www.googleapis.com/','https://chromeuxreport.googleapis.com/','https://www.webpagetest.org/','https://gtmetrix.com/api/2.0/'];
        if(!array_filter($allowed,static fn($prefix)=>str_starts_with($url,$prefix)))throw new \RuntimeException('quality_invalid_provider');
        $reply=$this->transport?($this->transport)($url,$method,$headers,$body,$timeout,$redirects)
            :(new SafeHttp(timeoutCeilingMs:PHP_SAPI==='cli'?120000:30000))->request($url,$method,$headers,$body,8388608,$timeout,$redirects);
        if(!is_int($reply['status']??null)||!is_string($reply['body']??null)||strlen($reply['body'])>8388608)throw new \RuntimeException('quality_invalid_provider_response');
        if(in_array($reply['status'],[401,403],true))throw new \RuntimeException('quality_provider_access_denied');
        if($reply['status']===429)throw new \RuntimeException('quality_provider_quota');
        if($reply['status']>=500)throw new \RuntimeException('quality_provider_unavailable');
        $reply['data']=json_decode($reply['body'],true,96,JSON_THROW_ON_ERROR);if(!is_array($reply['data']))throw new \RuntimeException('quality_invalid_provider_response');
        return $reply;
    }
    private function auth(string $provider,#[\SensitiveParameter] string $key):array
    {
        if($provider==='webpagetest')return ['X-WPT-API-KEY'=>$key,'Accept'=>'application/json'];
        if($provider==='gtmetrix')return ['Authorization'=>'Basic '.base64_encode($key.':'),'Accept'=>'application/vnd.api+json'];
        return $key!==''?['X-Goog-Api-Key'=>$key,'Accept'=>'application/json']:['Accept'=>'application/json'];
    }
    public static function remoteId(string $id):string
    {
        if(!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',$id))throw new \RuntimeException('quality_invalid_remote_id');return $id;
    }
    public function start(array $job,#[\SensitiveParameter] string $key):array
    {
        $provider=$job['provider'];$target=$job['target'];$device=$job['device'];$options=$job['options'];
        if($provider==='pagespeed'){
            $query=http_build_query(['url'=>$target,'strategy'=>$device,'locale'=>'es'],'','&',PHP_QUERY_RFC3986);
            foreach(array_keys(QualityContract::CATEGORIES) as $category)$query.='&category='.$category;
            // PSI documents its API key query parameter; it is never persisted in a report or log.
            if($key!=='')$query.='&key='.rawurlencode($key);
            $r=$this->request('https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'.$query,'GET',['Accept'=>'application/json'],null,120000);
            if($r['status']!==200)throw new \RuntimeException('quality_provider_rejected');
            return ['state'=>'complete','report'=>LighthouseReport::parse($r['data']['lighthouseResult']??[],$target,$device)];
        }
        if(in_array($provider,['crux','crux_history'],true)){
            if($key==='')throw new \RuntimeException('quality_key_required');$scope=$options['scope']??'url';
            $request=[$scope=>$scope==='origin'?QualityContract::origin($target):$target,'formFactor'=>$device==='mobile'?'PHONE':'DESKTOP','metrics'=>array_keys(CruxReport::METRICS)];
            $headers=$this->auth($provider,$key)+['Content-Type'=>'application/json'];$history=$provider==='crux_history';
            $r=$this->request('https://chromeuxreport.googleapis.com/v1/records:'.($history?'queryHistoryRecord':'queryRecord'),'POST',$headers,json_encode($request,JSON_THROW_ON_ERROR),15000);
            if($r['status']===404&&($r['data']['error']['status']??'')==='NOT_FOUND')return ['state'=>'complete','report'=>CruxReport::noData($target,$device,$scope,$history)];
            if($r['status']!==200)throw new \RuntimeException('quality_provider_rejected');
            return ['state'=>'complete','report'=>CruxReport::parse($r['data'],$target,$device,$scope,$history)];
        }
        if($key==='')throw new \RuntimeException('quality_key_required');
        if($provider==='webpagetest'){
            $fields=['url'=>$target,'f'=>'json','runs'=>1,'fvonly'=>1,'private'=>1,'video'=>1,'lighthouse'=>1,'location'=>$options['location'],'mobile'=>$device==='mobile'?1:0,
                'connectivity'=>'custom','bwDown'=>$options['network']['down_kbps'],'bwUp'=>$options['network']['up_kbps'],'latency'=>$options['network']['latency_ms']];
            $r=$this->request('https://www.webpagetest.org/runtest.php','POST',$this->auth($provider,$key)+['Content-Type'=>'application/x-www-form-urlencoded'],http_build_query($fields,'','&',PHP_QUERY_RFC3986),30000);
            if($r['status']!==200||($r['data']['statusCode']??0)!==200)throw new \RuntimeException('quality_provider_rejected');
            return ['state'=>'polling','remote_id'=>self::remoteId($r['data']['data']['testId']??'')];
        }
        if($provider==='gtmetrix'){
            $fields=['url'=>$target,'location'=>$options['location'],'browser'=>$options['browser'],'report'=>'lighthouse','retention'=>1,'throttle'=>implode('/',[$options['network']['down_kbps'],$options['network']['up_kbps'],$options['network']['latency_ms']]),'stop_onload'=>0,'adblock'=>0];
            $r=$this->request('https://gtmetrix.com/api/2.0/tests','POST',$this->auth($provider,$key)+['Content-Type'=>'application/vnd.api+json'],json_encode(['data'=>['type'=>'test','attributes'=>$fields]],JSON_THROW_ON_ERROR),30000);
            if($r['status']!==202||($r['data']['data']['type']??'')!=='test')throw new \RuntimeException('quality_provider_rejected');
            return ['state'=>'polling','remote_id'=>self::remoteId($r['data']['data']['id']??''),'credits_used'=>QualityContract::number($r['data']['meta']['credits_used']??null)];
        }
        throw new \RuntimeException('quality_invalid_provider');
    }
    public function poll(array $job,#[\SensitiveParameter] string $key):array
    {
        $id=self::remoteId($job['remote_id']);$provider=$job['provider'];$headers=$this->auth($provider,$key);
        if($provider==='webpagetest'){
            $r=$this->request('https://www.webpagetest.org/testStatus.php?f=json&test='.rawurlencode($id),'GET',$headers,null);
            $code=$r['data']['statusCode']??0;
            if(in_array($code,[100,101,102],true))return ['state'=>'polling','remote_id'=>$id];
            if($r['status']!==200||$code!==200)throw new \RuntimeException('quality_remote_test_failed');
            return ['state'=>'fetching','remote_id'=>$id,'report_id'=>$id];
        }
        if($provider==='gtmetrix'){
            $r=$this->request('https://gtmetrix.com/api/2.0/tests/'.$id,'GET',$headers,null);
            if($r['status']!==200||($r['data']['data']['type']??'')!=='test'||($r['data']['data']['id']??'')!==$id)throw new \RuntimeException('quality_remote_test_failed');
            $a=$r['data']['data']['attributes']??[];
            if(isset($a['url'])&&QualityContract::reportedUrl($a['url'],$job['target'])!==$job['target'])throw new \RuntimeException('quality_target_mismatch');
            if(in_array($a['state']??'',['queued','started'],true))return ['state'=>'polling','remote_id'=>$id];
            if(($a['state']??'')!=='completed')throw new \RuntimeException('quality_remote_test_failed');
            return ['state'=>'fetching','remote_id'=>$id,'report_id'=>self::remoteId($a['report']??'')];
        }
        throw new \RuntimeException('quality_invalid_provider');
    }
    public function result(array $job,#[\SensitiveParameter] string $key):array
    {
        $provider=$job['provider'];$id=self::remoteId($job['report_id']);$headers=$this->auth($provider,$key);
        if($provider==='webpagetest'){
            $r=$this->request('https://www.webpagetest.org/jsonResult.php?test='.rawurlencode($id).'&requests=0&console=0','GET',$headers,null,30000);
            if($r['status']!==200||($r['data']['statusCode']??0)!==200)throw new \RuntimeException('quality_remote_test_failed');
            return ['state'=>'complete','report'=>WebPageTestReport::parse($r['data']['data']??[],$job)];
        }
        if($provider==='gtmetrix'){
            $r=$this->request('https://gtmetrix.com/api/2.0/reports/'.$id,'GET',$headers,null,15000);
            if($r['status']!==200||($r['data']['data']['type']??'')!=='report'||($r['data']['data']['id']??'')!==$id)throw new \RuntimeException('quality_remote_test_failed');
            $report=GtmetrixReport::parse($r['data']['data']['attributes']??[],$job);
            try{
                $resource=$this->request('https://gtmetrix.com/api/2.0/reports/'.$id.'/resources/lighthouse.json','GET',$headers,null,30000,2);
                if($resource['status']!==200)throw new \RuntimeException('quality_lighthouse_details_unavailable');
                $lhr=$resource['data']['lighthouseResult']??$resource['data'];$lab=LighthouseReport::parse($lhr,$job['target'],$job['device'],'gtmetrix');
                $lab['scores']['structure']=$report['scores']['structure'];$lab['context']=['gtmetrix'=>$job['options'],'lighthouse'=>$lab['context'],'conditions_verified'=>($lab['context']['conditions_verified']??false)&&!($job['manual_attach']??false)];
                foreach($report['metrics'] as $name=>$v)if($lab['metrics'][$name]===null)$lab['metrics'][$name]=$v;
                $lab['report_url']=$report['report_url'];$report=QualityContract::seal($lab);
            }catch(\Throwable $e){
                if(in_array($e->getMessage(),['quality_target_mismatch','quality_device_mismatch'],true))throw $e;
                $report['status']='partial';$report['context']['conditions_verified']=false;$report['warnings'][]='quality_lighthouse_details_unavailable';$report=QualityContract::seal($report);
            }
            return ['state'=>'complete','report'=>$report];
        }
        throw new \RuntimeException('quality_invalid_provider');
    }
    /** Read account capabilities; never submits a page or consumes an audit credit. */
    public function catalog(string $provider,#[\SensitiveParameter] string $key):array
    {
        if($key==='')throw new \RuntimeException('quality_key_required');$headers=$this->auth($provider,$key);
        if($provider==='gtmetrix'){
            $locations=$this->request('https://gtmetrix.com/api/2.0/locations','GET',$headers,null);
            $browsers=$this->request('https://gtmetrix.com/api/2.0/browsers','GET',$headers,null);
            return QualityCatalog::gtmetrix($locations['data'],$browsers['data']);
        }
        if($provider==='webpagetest'){
            $r=$this->request('https://www.webpagetest.org/getLocations.php?f=json','GET',$headers,null);if($r['status']!==200)throw new \RuntimeException('quality_catalog_unavailable');
            return QualityCatalog::webpagetest($r['data']);
        }
        throw new \RuntimeException('quality_invalid_provider');
    }
}
