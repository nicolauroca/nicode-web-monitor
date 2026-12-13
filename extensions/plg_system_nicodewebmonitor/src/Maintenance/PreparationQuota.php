<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;
/** Bound downloaded packages. Expired, unused preparations can be discarded; execution journals cannot. */
final class PreparationQuota
{
    public static function run(string $storage,\Closure $prepare,int $reservation=134217728):array{
        BackupEndpoint::privateDirectory($storage,JPATH_ROOT);$lockPath=$storage.'/preparation.lock';if(is_link($lockPath))throw new \RuntimeException('private_storage_limit');$file=fopen($lockPath,'c');
        if(!$file||!flock($file,LOCK_EX|LOCK_NB)){if($file)fclose($file);throw new \RuntimeException('private_storage_limit');}
        try{
            $bytes=0;$count=0;
            foreach(['prepared','core','deployments'] as $kind){$base=$storage.'/'.$kind;if(!is_dir($base))continue;BackupEndpoint::privateDirectory($base,JPATH_ROOT);
                foreach(new \DirectoryIterator($base) as $entry){if($entry->isDot())continue;if(++$count>200||$entry->isLink()||!$entry->isDir())throw new \RuntimeException('private_storage_limit');
                    $dir=$entry->getPathname();$op=$entry->getFilename();if(!preg_match('/^[a-z0-9-]{8,64}$/D',$op))throw new \RuntimeException('private_storage_limit');
                    $permit=$dir.'/permit.json';$journal=$kind==='core'?$dir.'/journal/op-'.$op:$storage.'/journal/'.$op;
                    if(is_file($permit)&&!is_link($permit)&&filesize($permit)<65536&&!file_exists($journal)&&!file_exists($dir.'/queued.json')){
                        $p=json_decode(file_get_contents($permit),true);$expected=$kind==='core'?['package.zip','permit.json','journal','snapshot']:['package.zip','permit.json'];$names=array_values(array_diff(scandir($dir),['.','..']));
                        $emptyChildren=$kind!=='core'||(is_dir($dir.'/journal')&&!is_link($dir.'/journal')&&count(scandir($dir.'/journal'))===2&&is_dir($dir.'/snapshot')&&!is_link($dir.'/snapshot')&&count(scandir($dir.'/snapshot'))===2);
                        if(($p['operation']??'')===$op&&is_int($p['expires_at']??null)&&$p['expires_at']<time()&&!array_diff($names,$expected)&&$emptyChildren&&!is_link($dir.'/package.zip')){
                            foreach(['package.zip','permit.json'] as $name)if(is_file($dir.'/'.$name)&&!unlink($dir.'/'.$name))throw new \RuntimeException('private_storage_limit');
                            if($kind==='core'){rmdir($dir.'/journal');rmdir($dir.'/snapshot');}rmdir($dir);continue;
                        }
                    }
                    $package=$dir.'/package.zip';if(is_link($package))throw new \RuntimeException('private_storage_limit');if(is_file($package))$bytes+=filesize($package);
                }
            }
            foreach(glob($storage.'/download-*.zip')?:[] as $tmp){if(is_link($tmp))throw new \RuntimeException('private_storage_limit');if(filemtime($tmp)<time()-86400)unlink($tmp);elseif(is_file($tmp))$bytes+=filesize($tmp);}
            if($bytes+$reservation>536870912||disk_free_space($storage)<2*$reservation)throw new \RuntimeException('private_storage_limit');return $prepare();
        }finally{flock($file,LOCK_UN);fclose($file);}
    }
}
