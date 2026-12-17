<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Fixed application-owned private files only. Atomic replacement, bounded JSON and exclusive lock. */
final class SecurityStore
{
    public function __construct(public readonly string $root){self::privatePath($root);BackupEndpoint::privateDirectory($root,JPATH_ROOT);}
    public static function privatePath(string $path):void{
        $p=str_replace('\\','/',$path);if(!preg_match('~^(?:[A-Za-z]:/|/)~',$p)||str_starts_with($p,'//')||preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f]~',$p))throw new \RuntimeException('security_not_prepared');
        $web=rtrim(str_replace('\\','/',JPATH_ROOT),'/');$a=strtolower(rtrim($p,'/'));$b=strtolower($web);if($a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/'))throw new \RuntimeException('security_not_prepared');
        $at=rtrim($p,'/');while($at!==''&&$at!=='.'){if(is_link($at))throw new \RuntimeException('security_not_prepared');$next=str_replace('\\','/',dirname($at));if($next===$at)break;$at=$next;}
    }
    public function file(string $name):string{if(!preg_match('/^[a-z0-9_-]{1,80}\.(?:json|lock|bin|zip)$/D',$name))throw new \RuntimeException('security_invalid_record');$p=$this->root.'/'.$name;if(is_link($p))throw new \RuntimeException('security_invalid_record');return $p;}
    public function read(string $name,?array $default=null):array{
        $p=$this->file($name);if(!file_exists($p)&&$default!==null)return $default;if(!is_file($p)||filesize($p)>16777216)throw new \RuntimeException('security_record_unavailable');$data=file_get_contents($p);if($data===false)throw new \RuntimeException('security_record_unavailable');$v=json_decode($data,true,64,JSON_THROW_ON_ERROR);if(!is_array($v))throw new \RuntimeException('security_record_unavailable');return $v;
    }
    public function write(string $name,array $value):void{
        $p=$this->file($name);$b=json_encode($value,JSON_THROW_ON_ERROR);if(strlen($b)>16777216)throw new \RuntimeException('security_record_limit');$tmp=$this->file('tmp-'.bin2hex(random_bytes(12)).'.json');$f=fopen($tmp,'xb');if(!$f)throw new \RuntimeException('security_storage_unavailable');chmod($tmp,0600);$ok=false;
        try{if(fwrite($f,$b)!==strlen($b)||!fflush($f)||!fsync($f))throw new \RuntimeException('security_storage_unavailable');fclose($f);$f=null;if(!rename($tmp,$p))throw new \RuntimeException('security_storage_unavailable');$ok=true;}
        finally{if(is_resource($f))fclose($f);if(!$ok&&is_file($tmp)&&!is_link($tmp))unlink($tmp);}
    }
    public function locked(\Closure $f):mixed{
        $p=$this->file('security.lock');$h=fopen($p,'c');if(!$h||!flock($h,LOCK_EX|LOCK_NB)){if($h)fclose($h);throw new \RuntimeException('security_busy');}
        try{return $f();}finally{flock($h,LOCK_UN);fclose($h);}
    }
    public function remove(string $name):void{$p=$this->file($name);if(is_file($p)&&!unlink($p))throw new \RuntimeException('security_storage_unavailable');}
}
