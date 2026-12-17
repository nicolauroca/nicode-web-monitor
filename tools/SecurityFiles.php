<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Every ancestor is checked, reads are bounded and metadata is compared before/after. */
final class SecurityFiles
{
    public static function resolve(string $root,string $relative,bool $directory=false):?string{
        if($relative!==''&&!CoreIntegrity::path($relative))throw new \RuntimeException('security_unsafe_path');$base=realpath($root);if(!$base||is_link($root))throw new \RuntimeException('security_unsafe_path');$path=$base;
        foreach($relative===''?[]:explode('/',$relative) as $part){$path.='/'.$part;clearstatcache(true,$path);if(is_link($path))throw new \RuntimeException('security_unsafe_path');if(!file_exists($path))return null;}
        $real=realpath($path);$normal=static fn($p)=>strtolower(str_replace('\\','/',$p));if(!$real||($normal($real)!==$normal($base)&&!str_starts_with($normal($real),rtrim($normal($base),'/').'/')))throw new \RuntimeException('security_unsafe_path');
        if($directory?!is_dir($path):!is_file($path))throw new \RuntimeException('security_unsafe_path');return $real;
    }
    public static function directory(string $root,string $relative):array{
        $path=self::resolve($root,$relative,true);if(!$path)throw new \RuntimeException('security_directory_changed');$before=lstat($path);$h=@opendir($path);if(!$h)throw new \RuntimeException('security_unreadable_directory');$names=[];
        try{while(($name=readdir($h))!==false){if($name==='.'||$name==='..')continue;if(count($names)>=10000)throw new \RuntimeException('security_directory_limit');$names[]=$name;}}finally{closedir($h);}
        clearstatcache(true,$path);$after=lstat($path);if(!$before||!$after||self::stamp($before)!==self::stamp($after))throw new \RuntimeException('security_directory_changed');sort($names,SORT_STRING);return ['names'=>$names,'stamp'=>self::stamp($after)];
    }
    public static function stamp(array $s):array{return array_intersect_key($s,array_flip(['mtime','ctime','ino','dev']));}
    public static function observe(string $root,string $relative,bool $signatures,?string $stage=null):array{
        if(SecurityContract::excluded($relative))throw new \RuntimeException('security_excluded_path');
        try{$path=self::resolve($root,$relative);}catch(\Throwable){return ['state'=>'unsafe'];}if($path===null)return ['state'=>'missing'];if(!is_readable($path))return ['state'=>'unreadable'];
        $f=@fopen($path,'rb');if(!$f)return ['state'=>'unreadable'];$out=null;$ok=false;
        try{
            $before=fstat($f);if(!$before||($before['mode']&0170000)!==0100000)return ['state'=>'unsafe'];if($before['size']>16777216)return ['state'=>'too_large'];
            if($stage!==null){if(is_link($stage)||file_exists($stage))throw new \RuntimeException('security_stage_unavailable');$out=fopen($stage,'xb');if(!$out)throw new \RuntimeException('security_stage_unavailable');chmod($stage,0600);}
            $digest=hash_init('sha256');$count=0;$sample='';while(!feof($f)){$chunk=fread($f,65536);if($chunk===false)return ['state'=>'unreadable'];if(($count+=strlen($chunk))>16777216)return ['state'=>'unstable'];hash_update($digest,$chunk);if($out&&fwrite($out,$chunk)!==strlen($chunk))throw new \RuntimeException('security_stage_unavailable');if($signatures&&strlen($sample)<1048576)$sample.=substr($chunk,0,1048576-strlen($sample));}
            $after=fstat($f);clearstatcache(true,$path);$current=@stat($path);
            foreach(['size','mtime','ctime','ino','dev'] as $key)if(!$after||!$current||$before[$key]!==$after[$key]||$after[$key]!==$current[$key])return ['state'=>'unstable'];
            if(is_link($path)||realpath($path)!==$path||$count!==$before['size'])return ['state'=>'unstable'];$ok=true;
            return ['state'=>'observed','sha256'=>hash_final($digest),'bytes'=>$count,'signals'=>$signatures?SecuritySignatures::inspect($sample,$relative):[],'heuristic_complete'=>$count<=1048576];
        }finally{fclose($f);if(is_resource($out))fclose($out);if(!$ok&&$stage!==null&&is_file($stage)&&!is_link($stage))unlink($stage);}
    }
}
