<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Receives bytes downloaded from a registered local provider, never an HTTP-supplied path. */
final class PreparedPackage
{
    public function __construct(private DatabaseInterface $db,private string $storage,private string $webRoot){}
    public function prepare(string $package,string $operation,int $expectedId,int $expires,?string $expectedTo=null,?array $automatic=null):array{
        foreach([$this->storage,$this->storage.'/prepared',$this->storage.'/journal'] as $dir)BackupEndpoint::privateDirectory($dir,$this->webRoot);
        if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation)||$expires<time()||$expires>time()+14400||!is_file($package)||is_link($package)||filesize($package)>67108864)throw new \RuntimeException('Invalid package preparation');
        $zip=new \ZipArchive();if($zip->open($package)!==true)throw new \RuntimeException('Invalid ZIP');
        try{
            if($zip->numFiles>10000)throw new \RuntimeException('Archive entry limit');
            $expanded=0;$seen=[];
            for($i=0;$i<$zip->numFiles;$i++){
                $entry=$zip->statIndex($i);$name=$entry['name'];$expanded+=$entry['size'];
                if($expanded>134217728||str_contains($name,'\\')||str_starts_with($name,'/')||str_contains($name,':')
                    ||in_array('..',explode('/',$name),true)||in_array('.',explode('/',$name),true)||isset($seen[strtolower($name)])
                    ||preg_match('#[. ](/|$)#',$name))throw new \RuntimeException('Unsafe archive');
                $seen[strtolower($name)]=true;
                if($zip->getExternalAttributesIndex($i,$os,$attrs)&&(($attrs>>16)&0170000)===0120000)throw new \RuntimeException('Archive links denied');
            }
            $found=[];
            for($i=0;$i<$zip->numFiles;$i++){
                $name=$zip->getNameIndex($i);if(str_contains($name,'/')||!str_ends_with(strtolower($name),'.xml'))continue;
                if($zip->statIndex($i)['size']>65536)throw new \RuntimeException('Manifest too large');
                $xml=$zip->getFromIndex($i);
                if(!is_string($xml)||strlen($xml)>65536||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false)continue;
                $m=simplexml_load_string($xml,\SimpleXMLElement::class,LIBXML_NONET);
                if($m&&$m->getName()==='extension')$found[]=[$name,$m];
            }
            if(count($found)!==1)throw new \RuntimeException('Ambiguous manifest');
            [$name,$manifest]=$found[0];$compound=(string)$manifest['type']==='package';
            if(!$compound){
                $identity=ExtensionIdentity::read($manifest,$name);
                $row=$this->db->setQuery('SELECT * FROM #__extensions WHERE extension_id='.$expectedId)->loadAssoc();
                if(!$row||(int)$row['protected']!==0||$identity!==['type'=>$row['type'],'element'=>$row['element'],'folder'=>$row['folder'],'client_id'=>(int)$row['client_id']])throw new \RuntimeException('Installed identity mismatch');
                if($identity['type']==='library'&&(int)$row['package_id']!==0)throw new \RuntimeException('Update the owning package');
                $from=json_decode($row['manifest_cache'],true,16,JSON_THROW_ON_ERROR)['version']??'';$to=(string)$manifest->version;
                if(!is_string($from)||strlen($from)>64||strlen($to)>64)throw new \RuntimeException('Version not comparable');
                if($expectedTo!==null&&$to!==$expectedTo)throw new \RuntimeException('package_version_mismatch');
                if(!version_compare($to,$from,'>'))throw new \RuntimeException('Newer package required');
                $plan=['extension_id'=>$expectedId,'from'=>$from,'to'=>$to,'package_sha256'=>hash_file('sha256',$package)];
            }
        }finally{$zip->close();}
        if($compound){
            $report=PackagePreflight::inspect($package,hash_file('sha256',$package));
            $before=(new PackageState($this->db))->inspect($report['element'],array_column($report['targets'],'identity'));
            $plan=PackagePreflight::plan($report,$before);
            if($expectedTo!==null&&$report['to']!==$expectedTo)throw new \RuntimeException('package_version_mismatch');
            if(($before['parents'][0]['id']??null)!==$expectedId)throw new \RuntimeException('Package identity mismatch');
        }
        if(file_exists($this->storage.'/journal/'.$operation))throw new \RuntimeException('Operation already used');
        $dir=$this->storage.'/prepared/'.$operation;
        if(!mkdir($dir,0700))throw new \RuntimeException('Preparation already exists');
        if(!copy($package,$dir.'/package.zip'))throw new \RuntimeException('Cannot store package');
        $permit=['operation'=>$operation,'writers_stopped'=>true,'recovery_verified'=>true,'expires_at'=>$expires,'plan'=>$plan,'environment'=>ExtensionEnvironment::read($this->db)];
        if($automatic!==null){$permit['automatic']=$automatic;AutomaticWindow::check($this->db,$permit);}
        if($compound)$permit+=['kind'=>'compound-package-v1','element'=>$report['element'],'children'=>$report['children']];else $permit['identity']=$identity;
        $bytes=json_encode($permit,JSON_THROW_ON_ERROR);$f=fopen($dir.'/permit.json','x');
        if(!$f)throw new \RuntimeException('Cannot reserve preparation');
        try{if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('Cannot persist preparation');}finally{fclose($f);}
        return ['operation'=>$operation,'plan'=>$plan];
    }
}
