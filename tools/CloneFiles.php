<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Portable, bounded file copy. Never extractTo, follow links or include source configuration. */
final class CloneFiles
{
    /** Reserve headroom before materialising a bounded artifact; do not fill the live site's volume. */
    public static function requireSpace(string $directory,int $bytes):void {
        $free=@disk_free_space($directory);if($bytes<0||$free===false||$free<$bytes+67108864)throw new \RuntimeException('clone_storage_full');
    }
    public const MAX_ENTRIES=100000;
    public const MAX_BYTES=2147483648;
    public const MAX_FILE=268435456;
    public const MAX_MANIFEST=33554432;
    public const FORMAT='nwm-clone-tree-1';

    public static function path(string $path,bool $root=false):string {
        if($root&&$path==='')return '';
        if(strlen($path)>1024||!mb_check_encoding($path,'UTF-8')||str_contains($path,'\\')||preg_match('/[\x00-\x1f\x7f<>:"|?*]/',$path))throw new \RuntimeException('clone_file_path');
        foreach(explode('/',$path) as $part)if($part===''||$part==='.'||$part==='..'||preg_match('/[. ]$/u',$part)||preg_match('/^(CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])(?:\.|$)/i',$part))throw new \RuntimeException('clone_file_path');return $path;
    }
    public static function runtime(array $paths):array {
        if(!array_is_list($paths)||count($paths)>32)throw new \RuntimeException('clone_file_path');$out=[];
        foreach($paths as $path){if(!is_string($path)||$path===''||strlen($path)>1024)throw new \RuntimeException('clone_file_path');self::path($path);$out[]=$path;}
        $out=array_values(array_unique($out));sort($out,SORT_STRING);return $out;
    }
    /** Relative configured cache/tmp/log paths, not secrets or arbitrary remote exclusions. */
    public static function configuredRuntime(string $root,array $paths):array {
        $base=realpath($root);if(!$base||is_link($root))throw new \RuntimeException('clone_file_path');$out=[];$base=str_replace('\\','/',rtrim($base,'/\\'));
        foreach($paths as $path){if(!is_string($path)||$path==='')continue;$actual=realpath($path);if(!$actual)continue;$actual=str_replace('\\','/',rtrim($actual,'/\\'));if(self::normal($actual)===self::normal($base))throw new \RuntimeException('clone_file_path');if(str_starts_with(self::normal($actual),self::normal($base).'/'))$out[]=substr($actual,strlen($base)+1);}
        return self::runtime($out);
    }
    public static function excluded(string $path,array $runtime=[]):?string {
        foreach($runtime as $prefix)if(self::normal($path)===self::normal($prefix)||str_starts_with(self::normal($path),self::normal($prefix).'/'))return 'configured_runtime';
        $p=mb_strtolower($path,'UTF-8');$parts=explode('/',$p);foreach($parts as $part)if(str_starts_with($part,'.'))return 'hidden';
        foreach(['cache','tmp','logs','administrator/cache','administrator/logs','backups','backup','administrator/backups','administrator/components/com_akeeba/backup','administrator/components/com_akeebabackup/backup'] as $prefix)if($p===$prefix||str_starts_with($p,$prefix.'/'))return 'runtime_or_backup';
        foreach(['administrator/components/com_nicodewebmonitor','administrator/components/com_nicodeconnector','components/com_nicodewebmonitor','components/com_nicodeconnector','plugins/system/nicodewebmonitor','plugins/authentication/nicodewebmonitor','plugins/console/nicodewebmonitor','plugins/task/nicodewebmonitor'] as $prefix)if($p===$prefix||str_starts_with($p,$prefix.'/'))return 'monitor_identity';
        if(preg_match('~^administrator/(?:manifests/packages/pkg_nicode(?:monitor|connector)\.xml|language/[^/]+/com_nicode(?:webmonitor|connector)(?:\.sys)?\.ini)$~D',$p))return 'monitor_identity';
        if(in_array($p,['configuration.php','web.config'],true)||preg_match('/\.(?:jpa|jps|zip|tar|gz|bz2|7z|sql|dump|bak|backup|pem|key|p12|pfx)$/D',$p))return 'configuration_or_archive';return null;
    }
    private static function normal(string $path):string {return mb_strtolower(str_replace('\\','/',rtrim($path,'/\\')),'UTF-8');}
    private static function resolve(string $root,string $path,bool $directory=false):string {
        self::path($path,true);$base=realpath($root);if(!$base||is_link($root)||!is_dir($base))throw new \RuntimeException('clone_file_changed');$current=$base;
        // Names come from the independently compared discovery set; avoid repeatedly enumerating
        // large directories for every file. Every ancestor still rejects links and redirection.
        foreach($path===''?[]:explode('/',$path) as $part){$current.='/'.$part;clearstatcache(true,$current);if(is_link($current))throw new \RuntimeException('clone_file_link');if(!file_exists($current))throw new \RuntimeException('clone_file_changed');}
        $real=realpath($current);if(!$real||($directory?!is_dir($real):!is_file($real))||($path!==''&&!str_starts_with(self::normal($real),self::normal($base).'/')))throw new \RuntimeException('clone_file_changed');return $real;
    }
    private static function discover(string $root,bool $applyExclusions=true,array $runtime=[],?\Closure $guard=null):array {if($guard)$guard();
        $queue=[''];$dirs=[];$files=[];$excluded=[];$seen=[];$visited=0;
        while($queue){if($guard)$guard();$relative=array_pop($queue);$dir=self::resolve($root,$relative,true);if($relative!==''&&is_file($dir.'/configuration.php')&&is_file($dir.'/includes/defines.php')&&is_dir($dir.'/administrator')&&is_file($dir.'/libraries/src/Version.php'))throw new \RuntimeException('clone_nested_installation');$dirs[]=$relative;$handle=opendir($dir);if(!$handle)throw new \RuntimeException('clone_file_unreadable');
            try{while(($name=readdir($handle))!==false){if($name==='.'||$name==='..')continue;if($guard)$guard();if(++$visited>self::MAX_ENTRIES)throw new \RuntimeException('clone_file_limit');$path=($relative!==''?$relative.'/':'').$name;self::path($path);$fold=mb_strtolower($path,'UTF-8');if(isset($seen[$fold]))throw new \RuntimeException('clone_file_collision');$seen[$fold]=true;
                if($applyExclusions&&($reason=self::excluded($path,$runtime))){$excluded[]=['path'=>$path,'reason'=>$reason];continue;}if(is_link($dir.'/'.$name))throw new \RuntimeException('clone_file_link');if(is_dir($dir.'/'.$name))$queue[]=$path;elseif(is_file($dir.'/'.$name))$files[]=$path;else throw new \RuntimeException('clone_file_unsupported');
            }}finally{closedir($handle);}
        }sort($dirs,SORT_STRING);sort($files,SORT_STRING);usort($excluded,static fn($a,$b)=>strcmp($a['path'],$b['path']));return ['directories'=>$dirs,'files'=>$files,'excluded'=>$excluded];
    }
    private static function observed(string $root,string $relative,?\Closure $guard=null):array {if($guard)$guard();
        $path=self::resolve($root,$relative);$f=fopen($path,'rb');if(!$f)throw new \RuntimeException('clone_file_unreadable');
        try{if(!flock($f,LOCK_SH|LOCK_NB))throw new \RuntimeException('clone_file_busy');$before=fstat($f);if(!$before||($before['mode']&0170000)!==0100000||$before['nlink']!==1||$before['size']>self::MAX_FILE)throw new \RuntimeException('clone_file_unsupported');$hash=hash_init('sha256');$bytes=0;
            while(!feof($f)){if($guard)$guard();$chunk=fread($f,65536);if(!is_string($chunk))throw new \RuntimeException('clone_file_unreadable');if(($bytes+=strlen($chunk))>self::MAX_FILE)throw new \RuntimeException('clone_file_limit');hash_update($hash,$chunk);}
            $after=fstat($f);clearstatcache(true,$path);$current=lstat($path);foreach(['dev','ino','size','mtime','ctime','nlink'] as $key)if(!$after||!$current||$before[$key]!==$after[$key]||$after[$key]!==$current[$key])throw new \RuntimeException('clone_file_changed');if($bytes!==$before['size']||self::resolve($root,$relative)!==$path)throw new \RuntimeException('clone_file_changed');return ['path'=>$relative,'bytes'=>$bytes,'sha256'=>hash_final($hash)];
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
    public static function capture(string $root,string $archive,bool $quiesced,array $runtime=[],?\Closure $guard=null):array {if($guard)$guard();$runtime=self::runtime($runtime);
        if(PHP_SAPI!=='cli'||!$quiesced)throw new \RuntimeException('clone_files_not_allowed');if(is_link($root))throw new \RuntimeException('clone_file_link');$root=realpath($root)?:throw new \RuntimeException('clone_file_path');$parent=realpath(dirname($archive));if(!$parent||str_starts_with(self::normal($parent).'/',self::normal($root).'/')||self::normal($parent)===self::normal($root)||file_exists($archive)||is_link($archive))throw new \RuntimeException('clone_file_path');
        $tree=self::discover($root,true,$runtime,$guard);$zip=new \ZipArchive();$owned=false;$ok=false;$opened=false;
        try{if($zip->open($archive,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true)throw new \RuntimeException('clone_file_unavailable');$owned=$opened=true;$manifest=['format'=>self::FORMAT,'runtime'=>$runtime,'directories'=>$tree['directories'],'files'=>[],'excluded'=>$tree['excluded']];$total=0;
            foreach($tree['directories'] as $dir){if($guard)$guard();$name='files'.($dir!==''?'/'.$dir:'');if(!$zip->addEmptyDir($name))throw new \RuntimeException('clone_file_unavailable');$zip->setExternalAttributesName($name.'/',\ZipArchive::OPSYS_UNIX,0040755<<16);}
            foreach($tree['files'] as $path){if($guard)$guard();$file=self::observed($root,$path,$guard);if(($total+=$file['bytes'])>self::MAX_BYTES)throw new \RuntimeException('clone_file_limit');$manifest['files'][]=$file;$name='files/'.$path;if(!$zip->addFile(self::resolve($root,$path),$name))throw new \RuntimeException('clone_file_unavailable');$zip->setExternalAttributesName($name,\ZipArchive::OPSYS_UNIX,0100644<<16);}
            $json=json_encode($manifest,JSON_THROW_ON_ERROR);if(strlen($json)>self::MAX_MANIFEST||!$zip->addFromString('tree.json',$json))throw new \RuntimeException('clone_file_limit');$zip->setExternalAttributesName('tree.json',\ZipArchive::OPSYS_UNIX,0100600<<16);self::requireSpace(dirname($archive),$total+strlen($json)+count($tree['files'])*1024+count($tree['directories'])*1024);if(!$zip->close())throw new \RuntimeException('clone_file_unavailable');$opened=false;if(!chmod($archive,0600))throw new \RuntimeException('clone_file_unavailable');
            $digest=hash_file('sha256',$archive);$verified=self::inspect($archive,$digest,false,$guard);self::verifySource($root,$verified['manifest'],$guard);$ok=true;return ['format'=>self::FORMAT,'sha256'=>$digest,'bytes'=>filesize($archive),'files'=>count($manifest['files']),'directories'=>count($manifest['directories']),'source_bytes'=>$total,'excluded'=>count($manifest['excluded']),'tree_sha256'=>hash('sha256',$json)];
        }catch(\Throwable $e){$codes=['clone_storage_full','clone_nested_installation','clone_file_path','clone_file_link','clone_file_limit','clone_file_changed','clone_file_collision','clone_file_unsupported'];throw new \RuntimeException(in_array($e->getMessage(),$codes,true)?$e->getMessage():'clone_file_unavailable');}
        finally{if($opened){if(!$ok)$zip->unchangeAll();$zip->close();}if($owned&&!$ok&&is_file($archive)&&!is_link($archive))unlink($archive);}
    }
    public static function verifySource(string $root,array $manifest,?\Closure $guard=null):void {$runtime=self::runtime($manifest['runtime']??[]);
        $tree=self::discover($root,true,$runtime,$guard);if($tree['directories']!==$manifest['directories']||$tree['files']!==array_column($manifest['files'],'path')||$tree['excluded']!==$manifest['excluded'])throw new \RuntimeException('clone_file_changed');foreach($manifest['files'] as $file)if(self::observed($root,$file['path'],$guard)!==$file)throw new \RuntimeException('clone_file_changed');
    }
    private static function manifest(string $json):array {
        if(strlen($json)>self::MAX_MANIFEST)throw new \RuntimeException('clone_file_limit');$m=json_decode($json,true,16,JSON_THROW_ON_ERROR);$keys=['format','runtime','directories','files','excluded'];if(!is_array($m)||array_diff(array_keys($m),$keys)||array_diff($keys,array_keys($m))||$m['format']!==self::FORMAT)throw new \RuntimeException('clone_file_invalid');
        $runtime=self::runtime($m['runtime']);if($runtime!==$m['runtime'])throw new \RuntimeException('clone_file_invalid');foreach(['directories','files','excluded'] as $key)if(!is_array($m[$key])||!array_is_list($m[$key])||count($m[$key])>self::MAX_ENTRIES)throw new \RuntimeException('clone_file_limit');$seen=[];$directories=[];$files=[];$total=0;
        foreach($m['directories'] as $dir){if(!is_string($dir))throw new \RuntimeException('clone_file_invalid');self::path($dir,true);if($dir!==''&&self::excluded($dir,$runtime)!==null)throw new \RuntimeException('clone_file_invalid');$fold=mb_strtolower($dir,'UTF-8');if(isset($seen[$fold]))throw new \RuntimeException('clone_file_collision');$seen[$fold]=true;$directories['p:'.$dir]=true;}
        if(!isset($directories['p:']))throw new \RuntimeException('clone_file_invalid');
        foreach($m['directories'] as $dir)if($dir!==''&&!isset($directories['p:'.(dirname($dir)==='.'?'':str_replace('\\','/',dirname($dir)))]))throw new \RuntimeException('clone_file_invalid');
        foreach($m['files'] as $file){if(!is_array($file)||array_diff(array_keys($file),['path','bytes','sha256'])||array_diff(['path','bytes','sha256'],array_keys($file))||!is_string($file['path'])||!is_int($file['bytes'])||$file['bytes']<0||$file['bytes']>self::MAX_FILE||!is_string($file['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$file['sha256']))throw new \RuntimeException('clone_file_invalid');self::path($file['path']);if(self::excluded($file['path'],$runtime)!==null)throw new \RuntimeException('clone_file_invalid');$fold=mb_strtolower($file['path'],'UTF-8');if(isset($seen[$fold]))throw new \RuntimeException('clone_file_collision');$seen[$fold]=true;if(!isset($directories['p:'.(dirname($file['path'])==='.'?'':str_replace('\\','/',dirname($file['path'])))]))throw new \RuntimeException('clone_file_invalid');$files['files/'.$file['path']]=$file;if(($total+=$file['bytes'])>self::MAX_BYTES)throw new \RuntimeException('clone_file_limit');}
        foreach($m['excluded'] as $item){if(!is_array($item)||array_diff(array_keys($item),['path','reason'])||array_diff(['path','reason'],array_keys($item))||!is_string($item['path'])||!is_string($item['reason']))throw new \RuntimeException('clone_file_invalid');self::path($item['path']);if(self::excluded($item['path'],$runtime)!==$item['reason'])throw new \RuntimeException('clone_file_invalid');}
        return ['manifest'=>$m,'files'=>$files,'directories'=>$directories,'source_bytes'=>$total];
    }
    public static function inspect(string $archive,string $expectedSha256,bool $complete=false,?\Closure $guard=null):array {
        if($guard)$guard();if(!preg_match('/^[a-f0-9]{64}$/D',$expectedSha256)||is_link($archive)||!is_file($archive)||filesize($archive)>self::MAX_BYTES||!hash_equals($expectedSha256,hash_file('sha256',$archive)))throw new \RuntimeException('clone_file_invalid');$zip=new \ZipArchive();if($zip->open($archive,\ZipArchive::RDONLY|\ZipArchive::CHECKCONS)!==true)throw new \RuntimeException('clone_file_invalid');
        try{if($zip->numFiles>self::MAX_ENTRIES+3)throw new \RuntimeException('clone_file_limit');$json=$zip->getFromName('tree.json',self::MAX_MANIFEST+1);if(!is_string($json))throw new \RuntimeException('clone_file_invalid');$parsed=self::manifest($json);$expected=array_fill_keys(array_keys($parsed['files']),true);foreach($parsed['manifest']['directories'] as $dir)$expected['files'.($dir!==''?'/'.$dir:'').'/']=true;$expected['tree.json']=true;if($complete){$expected['database.jsonl']=true;$expected['clone.json']=true;}$seen=[];
            for($i=0;$i<$zip->numFiles;$i++){if($guard)$guard();
                $s=$zip->statIndex($i);$name=$s['name'];if(!isset($expected[$name])||isset($seen[$name])||($s['encryption_method']??0)!==0)throw new \RuntimeException('clone_file_invalid');$seen[$name]=true;if(!$zip->getExternalAttributesIndex($i,$system,$attributes))throw new \RuntimeException('clone_file_invalid');$type=($attributes>>16)&0170000;$directory=str_ends_with($name,'/');if($system===\ZipArchive::OPSYS_UNIX&&($directory?$type!==0040000:$type!==0100000))throw new \RuntimeException('clone_file_link');
                if($directory){if($s['size']!==0)throw new \RuntimeException('clone_file_invalid');continue;}if(isset($parsed['files'][$name])){$file=$parsed['files'][$name];if($s['size']!==$file['bytes'])throw new \RuntimeException('clone_file_invalid');$stream=$zip->getStreamIndex($i);if(!$stream)throw new \RuntimeException('clone_file_invalid');$digest=hash_init('sha256');$read=0;try{while(!feof($stream)){if($guard)$guard();$chunk=fread($stream,65536);if(!is_string($chunk)||($read+=strlen($chunk))>$file['bytes'])throw new \RuntimeException('clone_file_invalid');hash_update($digest,$chunk);}}finally{fclose($stream);}if($read!==$file['bytes']||!hash_equals($file['sha256'],hash_final($digest)))throw new \RuntimeException('clone_file_invalid');}
                elseif($name==='tree.json'&&$s['size']>self::MAX_MANIFEST||$name==='clone.json'&&$s['size']>1048576||$name==='database.jsonl'&&$s['size']>268435456)throw new \RuntimeException('clone_file_limit');
            }
            if(array_diff_key($expected,$seen))throw new \RuntimeException('clone_file_invalid');return ['manifest'=>$parsed['manifest'],'files'=>count($parsed['files']),'source_bytes'=>$parsed['source_bytes'],'tree_sha256'=>hash('sha256',$json)];
        }catch(\Throwable){throw new \RuntimeException('clone_file_invalid');}finally{$zip->close();}
    }
    public static function extract(string $archive,string $target,string $expectedSha256,bool $confirmed,bool $complete=false,?\Closure $guard=null):array {if($guard)$guard();
        if(PHP_SAPI!=='cli'||!$confirmed)throw new \RuntimeException('clone_files_not_allowed');$m=self::inspect($archive,$expectedSha256,$complete,$guard);$root=realpath($target);if(!$root||is_link($target)||!is_dir($root)||scandir($root)!==['.','..']||str_starts_with(self::normal(realpath($archive)),self::normal($root).'/'))throw new \RuntimeException('clone_destination_not_empty');$zip=new \ZipArchive();if($zip->open($archive,\ZipArchive::RDONLY)!==true)throw new \RuntimeException('clone_file_invalid');$created=0;
        try{$dirs=$m['manifest']['directories'];sort($dirs,SORT_STRING);foreach($dirs as $dir){if($guard)$guard();if($dir!==''&&!mkdir($root.'/'.$dir,0755))throw new \RuntimeException('clone_file_uncertain');}foreach($m['manifest']['files'] as $file){if($guard)$guard();$path=$root.'/'.$file['path'];$parent=dirname($file['path'])==='.'?'':str_replace('\\','/',dirname($file['path']));self::resolve($root,$parent,true);$in=$zip->getStream('files/'.$file['path']);$out=fopen($path,'xb');if(!$in||!$out)throw new \RuntimeException('clone_file_uncertain');$digest=hash_init('sha256');$read=0;
                try{if(!chmod($path,0644))throw new \RuntimeException('clone_file_uncertain');while(!feof($in)){if($guard)$guard();$chunk=fread($in,65536);if(!is_string($chunk)||($read+=strlen($chunk))>$file['bytes']||fwrite($out,$chunk)!==strlen($chunk))throw new \RuntimeException('clone_file_uncertain');hash_update($digest,$chunk);}if($read!==$file['bytes']||!hash_equals($file['sha256'],hash_final($digest))||!fflush($out)||!fsync($out))throw new \RuntimeException('clone_file_uncertain');}finally{fclose($in);fclose($out);}$created++;
            }return ['state'=>'extracted','files'=>$created,'source_bytes'=>$m['source_bytes']];
        }finally{$zip->close();}
    }
    public static function verify(string $archive,string $target,string $expectedSha256,bool $complete=false,array $generated=[],?\Closure $guard=null):array {if($guard)$guard();
        $m=self::inspect($archive,$expectedSha256,$complete,$guard);$expected=[];foreach($m['manifest']['files'] as $file)$expected[$file['path']]=$file;
        foreach($generated as $file){if(!is_array($file)||array_diff(array_keys($file),['path','bytes','sha256'])||array_diff(['path','bytes','sha256'],array_keys($file))||!in_array($file['path'],['configuration.php','robots.txt'],true)||!is_int($file['bytes'])||$file['bytes']<0||$file['bytes']>1048576||!is_string($file['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$file['sha256']))throw new \RuntimeException('clone_file_invalid');$expected[$file['path']]=$file;}
        $tree=self::discover($target,false,[],$guard);$names=array_keys($expected);sort($names,SORT_STRING);if($tree['files']!==$names)throw new \RuntimeException('clone_file_changed');$dirs=$m['manifest']['directories'];foreach(['cache','tmp','logs','administrator/cache','administrator/logs'] as $dir)if(in_array($dir,$tree['directories'],true)&&!in_array($dir,$dirs,true))$dirs[]=$dir;sort($dirs,SORT_STRING);if($tree['directories']!==$dirs)throw new \RuntimeException('clone_file_changed');foreach($expected as $file)if(self::observed($target,$file['path'],$guard)!==$file)throw new \RuntimeException('clone_file_changed');return ['state'=>'verified','files'=>count($expected),'source_bytes'=>$m['source_bytes']];
    }
}
