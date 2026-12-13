<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
use Joomla\Registry\Registry;

/** Fixed low-risk keys only. Secrets stay local; a revision detects concurrent edits. */
final class SafeConfiguration
{
    public const RULES=['caching'=>'cachemode','cachetime'=>'minutes','gzip'=>'bool','debug'=>'bool','offline'=>'bool'];
    public static function read(string $path,Registry $configuration):array{
        $values=[];foreach(self::RULES as $key=>$type)$values[$key]=$configuration->get($key);
        return ['revision'=>hash_file('sha256',$path),'values'=>$values];
    }
    public static function apply(string $path,Registry $configuration,string $revision,array $changes):array{
        if(!$changes||array_is_list($changes)||array_diff(array_keys($changes),array_keys(self::RULES)))throw new \InvalidArgumentException('Invalid configuration keys');
        foreach($changes as $key=>$value){
            $ok=match(self::RULES[$key]){'bool'=>is_bool($value),'cachemode'=>is_int($value)&&in_array($value,[0,1,2],true),'minutes'=>is_int($value)&&$value>=1&&$value<=1440};
            if(!$ok)throw new \InvalidArgumentException('Invalid configuration value');
        }
        if(!is_file($path)||is_link($path)||!is_writable($path)||!preg_match('/^[a-f0-9]{64}$/D',$revision)||!hash_equals($revision,hash_file('sha256',$path)))throw new \RuntimeException('configuration_changed');
        $next=new Registry($configuration->toArray());foreach($changes as $key=>$value)$next->set($key,$value);
        $bytes=$next->toString('PHP',['class'=>'JConfig','closingtag'=>false]);
        $tmp=dirname($path).'/configuration.nicode-'.bin2hex(random_bytes(16)).'.php';$file=fopen($tmp,'x');
        if(!$file)throw new \RuntimeException('configuration_write_failed');
        $writeFailed=true;
        try{
            if(PHP_OS_FAMILY!=='Windows'&&!chmod($tmp,0600))throw new \RuntimeException('configuration_permissions_failed');
            if(fwrite($file,$bytes)!==strlen($bytes)||!fflush($file)||!fsync($file))throw new \RuntimeException('configuration_write_failed');
            $writeFailed=false;
        }finally{fclose($file);if($writeFailed&&is_file($tmp))unlink($tmp);}
        try{
            clearstatcache(true,$path);
            if(!hash_equals($revision,hash_file('sha256',$path)))throw new \RuntimeException('configuration_changed');
            if(!rename($tmp,$path))throw new \RuntimeException('configuration_write_failed');
            foreach($changes as $key=>$value)$configuration->set($key,$value);
            return self::read($path,$configuration);
        }finally{if(is_file($tmp)&&!is_link($tmp))unlink($tmp);}
    }
}
