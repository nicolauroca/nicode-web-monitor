<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;

/** Only providers already registered against the installed identity can supply update bytes. */
final class ProviderUpdates
{
    private int $deadline;
    public function __construct(private DatabaseInterface $db,private SafeHttp $http,private string $joomlaVersion,int $budgetMs=30000){
        if($budgetMs<100||$budgetMs>30000)throw new \InvalidArgumentException('Invalid provider budget');$this->deadline=hrtime(true)+$budgetMs*1000000;
    }
    private function request(...$args):array{
        $remaining=(int)(($this->deadline-hrtime(true))/1000000);if($remaining<100)throw new \RuntimeException('provider_budget_exhausted');$args[5]=min($args[5],$remaining);return $this->http->request(...$args);
    }
    public function offers(int $extensionId,bool $core=false):array{
        $row=$this->db->setQuery('SELECT extension_id,name,type,element,folder,client_id,package_id,protected,manifest_cache FROM #__extensions WHERE extension_id='.$extensionId)->loadAssoc();
        if(!$row||(!$core&&(int)$row['protected']!==0)||!in_array($row['type'],$core?['file']:['plugin','module','component','template','library','package'],true)||($core&&$row['element']!=='joomla'))throw new \RuntimeException('unsupported_extension');
        $version=json_decode($row['manifest_cache'],true,16,JSON_THROW_ON_ERROR)['version']??null;
        if(!is_string($version))throw new \RuntimeException('installed_version_unknown');
        $sources=$this->db->setQuery('SELECT s.update_site_id,s.type,s.location,s.extra_query FROM #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id WHERE x.extension_id='.$extensionId.' AND s.enabled=1'.($core?" ORDER BY CASE WHEN s.type='tuf' THEN 0 ELSE 1 END,s.update_site_id":''),0,8)->loadAssocList();
        // A registered signed source must not be superseded by a legacy XML core feed.
        if($core&&array_filter($sources,static fn($source)=>$source['type']==='tuf')) {
            $sources=array_values(array_filter($sources,static fn($source)=>$source['type']==='tuf'));
        }
        $offers=[];$confirmedCoreSource=false;
        foreach($sources as $source){
            if($source['type']==='tuf'&&$core){
                foreach((new CoreTufProvider($this->db,fn(...$args)=>$this->request(...$args)))->offers($source,$row,$version) as $offer){
                    $offer['source_id']=(int)$source['update_site_id'];$offer['extra_query']='';$offers[]=$offer;
                }
                $confirmedCoreSource=true;
                continue;
            }
            if(!in_array($source['type'],['extension','collection'],true))continue;
            $reply=$this->request(html_entity_decode($source['location'],ENT_QUOTES|ENT_XML1,'UTF-8'),'GET',[],null,1048576,5000,3);
            if($reply['status']!==200)continue;
            $feeds=[$reply['body']];
            if($source['type']==='collection'){
                $feeds=[];foreach(self::collection($reply['body'],$row) as $url){$detail=$this->request($url,'GET',[],null,1048576,5000,3);if($detail['status']===200)$feeds[]=$detail['body'];}
            }
            foreach($feeds as $feed)foreach(self::parse($feed,$row,$version,$this->joomlaVersion,PHP_VERSION,$this->db->getServerType(),$this->db->getVersion()) as $offer){
                $offer['source_id']=(int)$source['update_site_id'];$offer['extra_query']=$source['extra_query'];$offers[]=$offer;
            }
        }
        if(!$offers&&!$confirmedCoreSource)throw new \RuntimeException('compatible_offer_unavailable');
        usort($offers,static fn($a,$b)=>version_compare($b['to'],$a['to']));
        return $offers;
    }
    public static function collection(string $xml,array $installed):array{
        if(strlen($xml)>1048576||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false)throw new \RuntimeException('unsafe_update_feed');
        $doc=@simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);if(!$doc||$doc->getName()!=='extensionset'||count($doc->extension)>1000)throw new \RuntimeException('invalid_update_feed');$urls=[];
        foreach($doc->extension as $e){if((string)$e['element']!==$installed['element']||(string)$e['type']!==$installed['type']||($installed['type']==='plugin'&&(string)$e['folder']!==$installed['folder']))continue;
            try{$url=SafeHttp::url(html_entity_decode((string)$e['detailsurl'],ENT_QUOTES|ENT_XML1,'UTF-8'));$urls[$url]=$url;}catch(\Throwable){}
        }if(count($urls)>4)throw new \RuntimeException('Ambiguous provider collection');return array_values($urls);
    }
    public static function parse(string $xml,array $installed,string $from,string $joomla,string $php,string $dbType='',string $dbVersion=''):array{
        if(strlen($xml)>1048576||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false)throw new \RuntimeException('unsafe_update_feed');
        $old=libxml_use_internal_errors(true);
        try{$doc=simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);if(!$doc||$doc->getName()!=='updates'||count($doc->update)>1000)throw new \RuntimeException('invalid_update_feed');
            $result=[];
            foreach($doc->update as $update){
                $type=trim((string)$update->type);$element=trim((string)$update->element);$to=trim((string)$update->version);
                $folder=trim((string)$update->folder);$client=trim((string)$update->client);
                if($type!==$installed['type']||$element!==$installed['element']||($type==='plugin'&&$folder!==$installed['folder'])
                    ||($client!==''&&(!in_array($client,['site','administrator','0','1'],true)|| (in_array($client,['administrator','1'],true)?1:0)!==(int)$installed['client_id']))
                    ||!preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D',$to)||strlen($to)>64||!version_compare($to,$from,'>'))continue;
                $stability=strtolower(trim((string)$update->stability));if($stability!==''&&$stability!=='stable')continue;
                $tags=$update->tags->tag??[];if(count($tags)&&strtolower(trim((string)$tags[count($tags)-1]))!=='stable')continue;
                if(isset($update->dependencies)&&count($update->dependencies->children()))continue;
                $target=$update->targetplatform;
                if(count($target)!==1||(string)$target['name']!=='joomla')continue;
                $pattern=(string)$target['version'];
                if(strlen($pattern)>256||str_contains($pattern,'~'))continue;
                $prior=ini_set('pcre.backtrack_limit','10000');
                try{$compatible=@preg_match('~^(?:'.$pattern.')~D',$joomla)===1;}finally{if($prior!==false)ini_set('pcre.backtrack_limit',$prior);}
                if(!$compatible)continue;
                $patch=(int)(explode('.',$joomla)[2]??0);
                if(isset($target['min_dev_level'])&&$patch<(int)$target['min_dev_level']||isset($target['max_dev_level'])&&$patch>(int)$target['max_dev_level'])continue;
                if(isset($update->supported_databases)){
                    $vendor=stripos($dbVersion,'mariadb')!==false?'mariadb':($dbType==='mysqli'?'mysql':$dbType);$required=(string)$update->supported_databases[$vendor];
                    if($required===''||!preg_match('/^\d+(?:\.\d+){0,3}$/D',$required)||!preg_match('/^\d+(?:\.\d+){0,3}/',$dbVersion,$dbMatch)||version_compare($dbMatch[0],$required,'<'))continue;
                }
                $minimum=trim((string)$update->php_minimum);
                if($minimum!==''&&(!preg_match('/^[0-9.]{1,20}$/D',$minimum)||version_compare($php,$minimum,'<')))continue;
                $download='';foreach($update->downloads->downloadurl??[] as $url){if((string)$url['type']==='full'&&strtolower((string)$url['format'])==='zip'){$download=trim((string)$url);break;}}
                if($download==='')continue;
                try{SafeHttp::url(html_entity_decode($download,ENT_QUOTES|ENT_XML1,'UTF-8'));}catch(\Throwable){continue;}
                $algorithm='';$digest='';
                foreach(['sha512'=>128,'sha384'=>96,'sha256'=>64] as $hash=>$length){$value=strtolower(trim((string)$update->{$hash}));if(preg_match('/^[a-f0-9]{'.$length.'}$/D',$value)){$algorithm=$hash;$digest=$value;break;}}
                $result[]=['extension_id'=>(int)$installed['extension_id'],'name'=>$installed['name'],'type'=>$type,'element'=>$element,
                    'from'=>$from,'to'=>$to,'download_url'=>$download,'hash_algorithm'=>$algorithm,'expected_hash'=>$digest];
            }
            return $result;
        }finally{libxml_clear_errors();libxml_use_internal_errors($old);}
    }
    public function prepare(int $extensionId,string $expectedFrom,string $expectedTo,array $settings,bool $offline,?array $automatic=null):array{
        return PreparationQuota::run($settings['update_storage']??'',fn()=>$this->prepareUnlocked($extensionId,$expectedFrom,$expectedTo,$settings,$offline,$automatic),67108864);
    }
    private function prepareUnlocked(int $extensionId,string $expectedFrom,string $expectedTo,array $settings,bool $offline,?array $automatic):array{
        $until=(int)($settings['extension_window_until']??$settings['maintenance_window_until']??0);
        if(!$offline||$until<time()||$until>time()+14400||empty($settings['writers_stopped'])||empty($settings['recovery_verified']))throw new \RuntimeException('local_maintenance_window_required');
        $offers=$this->offers($extensionId);
        $matches=array_values(array_filter($offers,static fn($o)=>$o['from']===$expectedFrom&&$o['to']===$expectedTo));
        if(count($matches)!==1)throw new \RuntimeException('offer_changed_or_ambiguous');
        $offer=$matches[0];if($offer['hash_algorithm']==='')throw new \RuntimeException('provider_checksum_required');
        $storage=(string)($settings['update_storage']??'');
        \Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($storage,JPATH_ROOT);
        $operation=$automatic['operation']??'auto-'.bin2hex(random_bytes(16));$path=$storage.'/download-'.bin2hex(random_bytes(16)).'.zip';
        $url=html_entity_decode($offer['download_url'],ENT_QUOTES|ENT_XML1,'UTF-8');
        if($offer['extra_query']!=='')$url.=(str_contains($url,'?')?'&':'?').html_entity_decode($offer['extra_query'],ENT_QUOTES|ENT_XML1,'UTF-8');
        try{
            $this->request($url,'GET',[],null,67108864,30000,3,$path);
            if(!hash_equals($offer['expected_hash'],hash_file($offer['hash_algorithm'],$path)))throw new \RuntimeException('provider_checksum_mismatch');
            $prepared=(new PreparedPackage($this->db,$storage,JPATH_ROOT))->prepare($path,$operation,$extensionId,$until,$offer['to'],$automatic['authority']??null);
            return (new NativeExtensionUpdate($this->db,$storage,JPATH_ROOT,$offline,(string)($settings['maintenance_storage']??'')))->handle($operation,false,true)+['operation'=>$operation];
        }finally{if(is_file($path)&&!is_link($path))unlink($path);}
    }
}
