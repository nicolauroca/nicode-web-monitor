<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Compare only stable, shared facts. A missing value is never a removal. */
final class InventoryDiff
{
    public const FIELDS = [
        'joomla'=>['version'],
        'runtime'=>['php_version'],
        'database'=>['server_type','version'],
        'configuration'=>['offline','timezone','caching','cachetime','cache_handler','sef','sef_rewrite','sef_suffix','gzip','session_handler','session_lifetime'],
        'security'=>['force_ssl','debug','debug_lang','display_errors'],
        'extensions'=>[],
    ];

    public static function coverage(array $inventory): array
    {
        $result=[];
        foreach(self::FIELDS as $category=>$fields){
            $section=$inventory['sections'][$category]??[];
            $status=$section['status']??'unavailable';
            if($status!=='available'){$result[$category]=$status;continue;}
            if($category==='extensions'){
                $result[$category]=self::extensions($section['data'])===null?'incomplete':'available';
            }else{
                $known=count(array_filter($fields,static fn($field)=>($section['data'][$field]??null)!==null));
                $result[$category]=$known===count($fields)?'available':($known?'incomplete':'unavailable');
            }
        }
        return $result;
    }

    /** Input has already passed InventorySchema::normalise. */
    public static function compare(?array $before,array $after,?int $now=null): array
    {
        if($before===null)return [];
        $now??=time();$from=strtotime($before['collected_at']);$to=strtotime($after['collected_at']);
        // Delayed, repeated or future observations cannot establish an ordered change.
        if($from===false||$to===false||$to<=$from||$from>$now+60||$to>$now+60)return [];
        $changes=[];$sameRuntime=$before['execution_context']===$after['execution_context']
            &&($before['sections']['runtime']['data']['sapi']??null)===($after['sections']['runtime']['data']['sapi']??null);
        foreach(self::FIELDS as $category=>$fields){
            $old=$before['sections'][$category];$new=$after['sections'][$category];
            if($old['status']!=='available'||$new['status']!=='available')continue;
            if($category==='runtime'&&!$sameRuntime)continue;
            if($category==='extensions'){
                $left=self::extensions($old['data']);$right=self::extensions($new['data']);
                if($left===null||$right===null)continue;
                foreach($left as $key=>$item){
                    if(!isset($right[$key])){$changes[]=self::event($category,'removed',self::subject($item),'',self::values($item),null);continue;}
                    foreach(['version','enabled'] as $field){
                        $a=self::values($item)[$field];$b=self::values($right[$key])[$field];
                        if($a!==null&&$b!==null&&$a!==$b)$changes[]=self::event($category,'changed',self::subject($right[$key]),$field,$a,$b);
                    }
                }
                foreach($right as $key=>$item)if(!isset($left[$key]))$changes[]=self::event($category,'added',self::subject($item),'',null,self::values($item));
            }else{
                foreach($fields as $field){
                    if($category==='security'&&$field==='display_errors'&&!$sameRuntime)continue;
                    $a=$old['data'][$field]??null;$b=$new['data'][$field]??null;
                    if($a!==null&&$b!==null&&$a!==$b)$changes[]=self::event($category,'changed',[],$field,$a,$b);
                }
            }
        }
        return $changes;
    }

    private static function event(string $category,string $kind,array $subject,string $field,mixed $before,mixed $after): array
    {
        return ['category'=>$category,'kind'=>$kind,'subject'=>$subject,'field'=>$field,'before'=>$before,'after'=>$after];
    }
    private static function subject(array $item):array
    {
        return array_intersect_key($item,array_flip(['name','type','element','folder','client_id']));
    }
    private static function values(array $item):array
    {
        return ['version'=>($item['version']['status']??'')==='available'?$item['version']['value']:null,'enabled'=>$item['enabled']];
    }
    private static function extensions(array $data):?array
    {
        $items=$data['items']??null;
        if(!is_array($items)||($data['truncated']??true)!==false||($data['total']??null)!==count($items))return null;
        $result=[];
        foreach($items as $item){
            if(!in_array($item['type'],['component','plugin','module','package','template','file','library','language'],true)
                ||!is_string($item['element'])||$item['element']===''||!is_string($item['folder'])
                ||!in_array($item['client_id'],[0,1],true)||!is_bool($item['enabled']))return null;
            $key=json_encode([$item['type'],$item['element'],$item['folder'],$item['client_id']],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            if(isset($result[$key]))return null;
            $result[$key]=$item;
        }
        ksort($result);return $result;
    }
}
