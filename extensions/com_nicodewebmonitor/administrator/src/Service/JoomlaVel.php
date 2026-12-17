<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Official GPL VEL feed. Incomplete identities/ranges become review candidates, never a clean verdict. */
final class JoomlaVel
{
    public const SOURCE='https://extensions.joomla.org/vulnerable-extensions/json-feed/';
    public const VERIFY='https://extensions.joomla.org/vel-verify';
    public const FEED='https://extensions.joomla.org/vel-feed';
    public static function text(mixed $v,int $limit=240):string{return SecurityContract::text(is_string($v)?html_entity_decode(strip_tags($v),ENT_QUOTES|ENT_HTML5,'UTF-8'):'',$limit);}
    public static function digest(array $data):string{return hash('sha256',str_replace([" ","\t","\r","\n"],'',json_encode($data,JSON_THROW_ON_ERROR)));}
    public static function parse(array $payload,string $expected):array{
        $d=$payload['data']??null;if(($payload['success']??false)!==true||!is_array($d)||($d['api_version']??'')!=='1.0'||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals($expected,self::digest($d))||!is_array($d['items']??null)||!array_is_list($d['items'])||count($d['items'])>5000)throw new \RuntimeException('security_feed_invalid');
        $date=is_string($d['timestamp']??null)?strtotime($d['timestamp']):false;if(!$date||$date<946684800||$date>time()+86400||stripos((string)($d['license']??''),'GPL')===false)throw new \RuntimeException('security_feed_invalid');$items=[];
        foreach($d['items'] as $entry){if(!is_array($entry)||!is_scalar($entry['id']??null)||!preg_match('/^[1-9][0-9]{0,15}$/D',(string)$entry['id'])||isset($items[(string)$entry['id']])||!in_array((string)($entry['status']??''),['1','2'],true))throw new \RuntimeException('security_feed_invalid');
            $identity=$entry['install_data']??null;if(is_string($identity)&&strlen($identity)<=8192)$identity=json_decode($identity,true);$safe=null;
            if(is_array($identity))$safe=['name'=>self::text($identity['name']??'',160),'type'=>self::text($identity['type']??'',32),'group'=>self::text($identity['group']??'',80),'author'=>self::text($identity['author']??'',120),'host'=>self::host($identity['authorUrl']??'')];
            $score=$entry['cvss30_base_score']??null;if(is_string($score)&&is_numeric($score))$score=(float)$score;$score=is_int($score)||is_float($score)?(is_finite((float)$score)&&$score>=0&&$score<=10?(float)$score:null):null;
            $item=['id'=>(string)$entry['id'],'title'=>self::text($entry['title']??'',240),'description'=>self::text($entry['description']??'',2000),'status'=>(int)$entry['status'],'identity'=>$safe,
                'start'=>self::text($entry['start_version']??'',80),'last'=>self::text($entry['vulnerable_version']??'',80),'fixed'=>self::text($entry['patch_version']??'',80),'cve'=>self::text($entry['cve_id']??'',240),
                'risk'=>self::text($entry['risk_level']??'',40),'cvss'=>$score,'recommendation'=>self::text($entry['recommendation']??'',1000),'modified'=>self::text($entry['modified']??$entry['created']??'',40)];
            $item['digest']=SecurityContract::hash($item);$items[$item['id']]=$item;
        }
        return ['digest'=>$expected,'published_at'=>$date,'license'=>'GNU/GPL','source'=>self::SOURCE,'items'=>array_values($items)];
    }
    public static function host(mixed $v):string{
        if(!is_string($v)||strlen($v)>240||preg_match('/[\x00-\x20\\\\]/',$v))return '';$p=parse_url(str_contains($v,'://')?$v:'https://'.$v);if(!$p||isset($p['user'])||isset($p['pass']))return '';$host=strtolower($p['host']??'');return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)?preg_replace('/^www\./','',$host):'';
    }
    public static function key(array $e):string{return SecurityContract::hash([$e['type']??'',$e['element']??'',$e['folder']??'',(int)($e['client_id']??0)]);}
    public static function stable(string $v):bool{return preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,6}){1,3}$/D',$v)===1;}
    /** affected, not_affected or unknown; an unparseable boundary is never silently discarded. */
    public static function range(array $item,string $version):string{
        if(!self::stable($version))return 'unknown';foreach(['start','last','fixed'] as $k)if($item[$k]!==''&&!self::stable($item[$k]))return 'unknown';
        if($item['start']!==''&&$item['last']!==''&&version_compare($item['start'],$item['last'],'>'))return 'unknown';
        if($item['fixed']!==''&&$item['last']!==''&&version_compare($item['fixed'],$item['last'],'<='))return 'unknown';
        if($item['fixed']!==''&&version_compare($version,$item['fixed'],'>='))return 'not_affected';
        if($item['start']!==''&&version_compare($version,$item['start'],'<'))return 'not_affected';
        if($item['last']!=='')return version_compare($version,$item['last'],'<=')?'affected':'unknown';
        return $item['fixed']!==''?'affected':'unknown';
    }
    public static function identity(array $e,array $item):string{
        $id=$e['advisory_identity']??['name'=>$e['manifest_name']??$e['name']??'','author'=>$e['author']??'','author_url'=>$e['author_host']??''];$source=$item['identity'];$norm=static fn($s)=>mb_strtolower(trim($s));
        if($source&&$source['name']!==''&&$norm($source['name'])===$norm((string)($id['name']??$e['name']??''))){
            if($source['type']===''||$source['type']!==($e['type']??''))return 'candidate';
            if($source['type']==='plugin'&&($source['group']===''||$source['group']!==($e['folder']??'')))return 'candidate';
            $host=self::host($id['author_url']??'');$author=self::text($id['author']??'',120);
            if($source['host']!==''&&$host!==''&&$source['host']===$host)return 'exact';
            if($source['author']!==''&&$author!==''&&$norm($source['author'])===$norm($author))return 'exact';
            return 'candidate';
        }
        // Suggestions only: title/name similarities never authorize a vulnerability assertion.
        $token=static fn($s)=>preg_replace('/[^a-z0-9]+/','',strtolower($s));$name=$token((string)($id['name']??$e['name']??''));$title=$token($item['title']);$element=preg_replace('/^(?:com|mod|plg|pkg)_/','',(string)($e['element']??''));$element=$token($element);
        return (strlen($name)>=6&&str_contains($title,$name))||(strlen($element)>=6&&str_contains($title,$element))?'candidate':'none';
    }
    public static function evaluate(array $extensions,array $feed,array $reviews=[]):array{
        if(count($extensions)>5000)throw new \RuntimeException('security_extension_limit');$out=['affected'=>[],'candidates'=>[],'resolved'=>[],'covered'=>0,'uncovered'=>0,'extensions'=>count($extensions),'truncated'=>false];
        $exact=[];foreach($feed['items'] as $item){$exact[$item['id']]=0;foreach($extensions as $e)if(self::identity($e,$item)==='exact')$exact[$item['id']]++;}
        foreach($extensions as $e){$version=$e['version']['value']??'';$key=self::key($e);$identified=false;
            foreach($feed['items'] as $item){$identity=self::identity($e,$item);$review=$reviews[$key.':'.$item['id']]??null;
                if($identity==='exact'&&$exact[$item['id']]!==1)$identity='candidate';
                $valid=$review&&($review['item_digest']??'')===$item['digest']&&($review['version']??'')===$version&&(int)($review['expires_at']??0)>=time();
                if($identity==='none'&&!$valid)continue;$assessment=$valid?match($review['decision']){'affected'=>'affected','not_affected'=>'not_affected',default=>'unknown'}:($identity==='exact'?self::range($item,$version):'unknown');
                $row=['extension_key'=>$key,'name'=>self::text($e['name']??'',160),'element'=>self::text($e['element']??'',120),'version'=>$version,'advisory_id'=>$item['id'],'item_digest'=>$item['digest'],
                    'title'=>$item['title'],'assessment'=>$assessment,'identity'=>$valid?'operator':$identity,'cvss'=>$item['cvss'],'risk'=>$item['risk'],'fixed'=>$item['fixed'],'reason'=>$valid?$review['reason']:''];
                if($assessment==='not_affected'){$identified=true;$out['resolved'][]=$key.':'.$item['id'];}
                elseif($assessment==='affected'){$identified=true;if(count($out['affected'])<300)$out['affected'][]=$row;else $out['truncated']=true;}
                elseif(count($out['candidates'])<300)$out['candidates'][]=$row;else $out['truncated']=true;
            }
            $out[$identified?'covered':'uncovered']++;
        }
        return $out;
    }
}
