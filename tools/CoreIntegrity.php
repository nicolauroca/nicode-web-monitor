<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/JoomlaRuntime.php';

/** Exact bytes of official core files. Never extracts, repairs or executes an archive. */
final class CoreIntegrity
{
    public const STATES=['queued','scanning','complete','failed','cancelled','revoked','interrupted'];
    public const TYPES=['modified','missing','unreadable','unsafe','unstable'];
    public static function version(string $version):string{
        if(!JoomlaRuntime::supported($version))throw new \RuntimeException('integrity_version_unsupported');return $version;
    }
    public static function path(string $path):bool{
        if($path===''||strlen($path)>512||!preg_match('//u',$path)||preg_match('~[\x00-\x1f\x7f\\\\:*?"<>|]~',$path)||str_starts_with($path,'/'))return false;
        foreach(explode('/',$path) as $part)if($part===''||$part==='.'||$part==='..'||rtrim($part,'. ')!==$part)return false;return true;
    }
    public static function excluded(string $path):bool{
        foreach(['installation/','cache/','administrator/cache/','tmp/','logs/','administrator/logs/'] as $prefix)if(str_starts_with($path,$prefix))return true;
        return $path==='configuration.php';
    }
    public static function source(string $version,array $release):array{
        self::version($version);$name='Joomla_'.$version.'-Stable-Full_Package.zip';$url='https://github.com/joomla/joomla-cms/releases/download/'.$version.'/'.$name;
        if(($release['tag_name']??null)!==$version||($release['draft']??true)!==false||($release['prerelease']??true)!==false||!is_array($release['assets']??null))throw new \RuntimeException('integrity_reference_unavailable');
        $assets=array_values(array_filter($release['assets'],static fn($a)=>is_array($a)&&($a['name']??'')===$name));
        if(count($assets)!==1||($assets[0]['browser_download_url']??'')!==$url||!preg_match('/^sha256:([a-f0-9]{64})$/D',$assets[0]['digest']??'',$m)||!is_int($assets[0]['size']??null)||$assets[0]['size']<1||$assets[0]['size']>134217728)throw new \RuntimeException('integrity_reference_unavailable');
        return ['version'=>$version,'url'=>$url,'sha256'=>$m[1],'bytes'=>$assets[0]['size']];
    }
    public static function reference(string $zip,array $source):array{
        self::version($source['version']);if(is_link($zip)||!is_file($zip)||filesize($zip)!==$source['bytes']||!hash_equals($source['sha256'],hash_file('sha256',$zip)))throw new \RuntimeException('integrity_checksum_mismatch');
        $z=new \ZipArchive();if($z->open($zip)!==true)throw new \RuntimeException('integrity_archive_invalid');$seen=[];$files=[];$bytes=0;
        try{
            if($z->numFiles<1||$z->numFiles>40000)throw new \RuntimeException('integrity_limit');
            for($i=0;$i<$z->numFiles;$i++){
                $s=$z->statIndex($i);$name=$s['name'];$directory=str_ends_with($name,'/');$path=$directory?substr($name,0,-1):$name;$key=strtolower($path);
                if(!self::path($path)||isset($seen[$key]))throw new \RuntimeException('integrity_archive_invalid');$seen[$key]=true;
                $z->getExternalAttributesIndex($i,$system,$attr);$mode=($attr>>16)&0170000;
                if(($s['encryption_method']??0)!==0||($mode!==0&&$mode!==0100000&&$mode!==0040000))throw new \RuntimeException('integrity_archive_invalid');
                if($directory||self::excluded($path))continue;
                if($s['size']>16777216||($bytes+=$s['size'])>536870912||count($files)>=30000)throw new \RuntimeException('integrity_limit');
                $f=$z->getStream($name);if(!$f)throw new \RuntimeException('integrity_archive_invalid');$h=hash_init('sha256');$n=0;
                try{while(!feof($f)){$chunk=fread($f,65536);if($chunk===false||($n+=strlen($chunk))>$s['size'])throw new \RuntimeException('integrity_archive_invalid');hash_update($h,$chunk);}}finally{fclose($f);}
                if($n!==$s['size'])throw new \RuntimeException('integrity_archive_invalid');$files[$path]=['sha256'=>hash_final($h),'bytes'=>$n];
            }
            foreach(['index.php','administrator/index.php','libraries/src/Version.php','administrator/manifests/files/joomla.xml'] as $required)if(!isset($files[$required]))throw new \RuntimeException('integrity_archive_invalid');
            $xml=$z->getFromName('administrator/manifests/files/joomla.xml');if(!is_string($xml)||strlen($xml)>1048576||preg_match('/<!DOCTYPE|<!ENTITY/i',$xml))throw new \RuntimeException('integrity_archive_invalid');
            $manifest=simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);if(!$manifest||(string)$manifest->version!==$source['version'])throw new \RuntimeException('integrity_version_mismatch');
            ksort($files,SORT_STRING);return ['source'=>$source,'files'=>$files];
        }finally{$z->close();}
    }
    /** Resolves each ancestor, refusing links; bounds reads even if the file grows. */
    public static function observe(string $root,string $relative,array $expected):string{
        if(!self::path($relative)||self::excluded($relative))throw new \InvalidArgumentException('Invalid core path');$path=rtrim($root,'/\\');
        foreach(explode('/',$relative) as $part){$path.='/'.$part;clearstatcache(true,$path);if(is_link($path))return 'unsafe';if(!file_exists($path))return 'missing';}
        $base=realpath($root);$actual=realpath($path);$normal=static fn($p)=>strtolower(str_replace('\\','/',$p));
        if(!$base||!$actual||!str_starts_with($normal($actual),rtrim($normal($base),'/').'/'))return 'unsafe';
        if(!is_file($path)||!is_readable($path))return 'unreadable';$f=@fopen($path,'rb');if(!$f)return 'unreadable';
        try{$before=fstat($f);if(!$before||($before['mode']&0170000)!==0100000)return 'unsafe';if($before['size']>16777216)return 'unreadable';$h=hash_init('sha256');$n=0;
            while(!feof($f)){$chunk=fread($f,65536);if($chunk===false)return 'unreadable';if(($n+=strlen($chunk))>16777216)return 'unstable';hash_update($h,$chunk);}
            $after=fstat($f);clearstatcache(true,$path);$current=@stat($path);
            foreach(['size','mtime','ctime','ino','dev'] as $key)if(!$after||!$current||$before[$key]!==$after[$key]||$after[$key]!==$current[$key])return 'unstable';
            if(is_link($path)||realpath($path)!==$actual||$n!==$before['size'])return 'unstable';return $n===$expected['bytes']&&hash_equals($expected['sha256'],hash_final($h))?'matched':'modified';
        }finally{fclose($f);}
    }
    public static function receipt(array $r,string $op):array{
        if(($r['operation']??'')!==$op||!in_array($r['status']??'',self::STATES,true)||!is_array($r['counts']??null)||!is_array($r['findings']??null)||!array_is_list($r['findings'])||count($r['findings'])>1000)throw new \RuntimeException('integrity_receipt_invalid');
        self::version($r['version']??'');foreach(['created_at','completed_at','checked','total'] as $key)if(!is_int($r[$key]??null)||$r[$key]<0)throw new \RuntimeException('integrity_receipt_invalid');
        if($r['checked']>$r['total']||$r['total']>30000)throw new \RuntimeException('integrity_receipt_invalid');$sum=0;foreach(['matched',...self::TYPES] as $key){if(!is_int($r['counts'][$key]??null)||$r['counts'][$key]<0)throw new \RuntimeException('integrity_receipt_invalid');$sum+=$r['counts'][$key];}
        if($sum!==$r['checked']||($r['status']==='complete'&&($r['checked']!==$r['total']||$r['total']===0||$r['completed_at']<$r['created_at'])))throw new \RuntimeException('integrity_receipt_invalid');
        foreach($r['findings'] as $f)if(!is_array($f)||!self::path($f['path']??'')||self::excluded($f['path'])||!in_array($f['type']??'',self::TYPES,true))throw new \RuntimeException('integrity_receipt_invalid');
        $source=$r['source']??null;if($source!==null){$url='https://github.com/joomla/joomla-cms/releases/download/'.$r['version'].'/Joomla_'.$r['version'].'-Stable-Full_Package.zip';if(($source['url']??'')!==$url||!preg_match('/^[a-f0-9]{64}$/D',$source['sha256']??''))throw new \RuntimeException('integrity_receipt_invalid');$source=['url'=>$url,'sha256'=>$source['sha256']];}
        if($r['total']>0&&$source===null)throw new \RuntimeException('integrity_receipt_invalid');
        $reason=$r['reason']??'';if(!is_string($reason)||!preg_match('/^[a-z_]{0,64}$/D',$reason))throw new \RuntimeException('integrity_receipt_invalid');
        return array_intersect_key($r,array_flip(['operation','status','version','created_at','completed_at','checked','total','counts','findings','reason']))+['source'=>$source];
    }
}
