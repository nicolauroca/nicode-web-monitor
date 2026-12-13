<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

/** Read-only public checks: canonical local paths, fixed GET and bounded text criteria. */
final class PageCheckContract
{
    public static function definition(array $value): array
    {
        if(array_diff(array_keys($value),['label','path','marker','maximum_ms','interval_seconds','enabled']))throw new \InvalidArgumentException('invalid_page_check');
        foreach(['label','path','marker'] as $name)if(!is_string($value[$name]??null))throw new \InvalidArgumentException('invalid_page_check');
        $label=trim($value['label']);$marker=self::text($value['marker']);$path=rawurldecode($value['path']);
        if($label===''||strlen($label)>120||preg_match('/[\x00-\x1f\x7f]/',$label)||strlen($marker)>240||strlen($path)>512
            ||!preg_match('#^/[\p{L}\p{N}._~/-]*$#uD',$path))throw new \InvalidArgumentException('invalid_page_check');
        // A second encoding, origin, query, credentials or traversal can never change the request.
        if(str_contains($path,'//')||str_contains($path,'%'))throw new \InvalidArgumentException('invalid_page_path');
        $parts=explode('/',substr($path,1));
        foreach($parts as $index=>$part){
            if(in_array($part,['.','..'],true)||($index===0&&in_array(strtolower($part),['administrator','api','installation','cli','plugins','cache','tmp','logs'],true))
                ||(preg_match('/\.(?:php[0-9]?|phtml|phar)$/iD',$part)&&!($index===0&&$part==='index.php')))throw new \InvalidArgumentException('invalid_page_path');
        }
        if(!in_array($value['maximum_ms']??null,[500,1000,3000,5000,10000],true)||!in_array($value['interval_seconds']??null,[300,900,3600],true)||!is_bool($value['enabled']??null))throw new \InvalidArgumentException('invalid_page_check');
        return ['label'=>$label,'path'=>'/'.implode('/',array_map('rawurlencode',$parts)),'marker'=>$marker,'maximum_ms'=>$value['maximum_ms'],'interval_seconds'=>$value['interval_seconds'],'enabled'=>$value['enabled']];
    }
    private static function text(string $value): string
    {
        if(!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$value))throw new \InvalidArgumentException('invalid_page_check');
        return trim(preg_replace('/\s+/u',' ',$value));
    }
    public static function evaluate(array $definition,array $reply): array
    {
        if(!is_int($reply['status']??null)||!is_int($reply['duration_ms']??null))throw new \RuntimeException('invalid_page_response');
        if($reply['status']!==200)return ['state'=>'failed','detail'=>'http_status'];
        if($reply['duration_ms']>$definition['maximum_ms'])return ['state'=>'failed','detail'=>'slow_response'];
        if($definition['marker']==='')return ['state'=>'passed','detail'=>'http_ok'];
        $type=strtolower(explode(';',$reply['headers']['content-type']??'')[0]);
        if(!in_array($type,['text/html','application/xhtml+xml'],true))return ['state'=>'failed','detail'=>'html_required'];
        $body=$reply['body']??'';if(!is_string($body)||strlen($body)>524288||!mb_check_encoding($body,'UTF-8'))return ['state'=>'unknown','detail'=>'unsupported_body'];
        $document=new \DOMDocument();$previous=libxml_use_internal_errors(true);
        try{
            if(!$document->loadHTML('<?xml encoding="UTF-8">'.$body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return ['state'=>'unknown','detail'=>'unsupported_body'];
            $xpath=new \DOMXPath($document);$remove=$xpath->query('//head|//script|//style|//template|//noscript|//*[@hidden]|//*[@aria-hidden="true"]');
            foreach(iterator_to_array($remove) as $node)if($node->parentNode)$node->parentNode->removeChild($node);
            $text=self::text($document->textContent);
        }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        return str_contains($text,$definition['marker'])?['state'=>'passed','detail'=>'text_present']:['state'=>'failed','detail'=>'text_missing'];
    }
}
