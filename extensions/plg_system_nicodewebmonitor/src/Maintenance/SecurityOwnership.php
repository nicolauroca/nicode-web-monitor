<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;

/** Ownership hints from registered extension identities, never executable manifests or parameters. */
final class SecurityOwnership
{
    public function __construct(private DatabaseInterface $db){}
    public function catalog():array{
        $rows=$this->db->setQuery('SELECT extension_id,name,type,element,folder,client_id,manifest_cache FROM #__extensions ORDER BY extension_id',0,5001)->loadAssocList();if(count($rows)>5000)throw new \RuntimeException('security_extension_limit');$groups=[];$prefixes=[];
        foreach($rows as $row){$element=$row['element'];$type=$row['type'];$folder=$row['folder'];$client=(int)$row['client_id'];
            if(!is_string($element)||!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',$element)||!in_array($client,[0,1],true))continue;$m=json_decode($row['manifest_cache'],true)?:[];$version=SecurityContract::text($m['version']??'',80);
            $key=SecurityContract::hash([$type,$element,$folder,$client]);$identity=['type'=>$type,'element'=>$element,'folder'=>$folder,'client_id'=>$client,'version'=>$version,'manifest'=>hash('sha256',$row['manifest_cache'])];
            $roots=match($type){'component'=>['components/'.$element,'administrator/components/'.$element],'module'=>[($client?'administrator/':'').'modules/'.$element],
                'plugin'=>preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$folder)?['plugins/'.$folder.'/'.$element]:[],'template'=>[($client?'administrator/':'').'templates/'.$element],
                'library'=>['libraries/'.$element],'language'=>['language/'.$element,'administrator/language/'.$element],'package'=>['administrator/manifests/packages/'.$element.'.xml'],'file'=>['administrator/manifests/files/'.$element.'.xml'],default=>[]};
            if(!$roots)continue;$groups[$key]=['id'=>$key,'label'=>SecurityContract::text($row['name'],120).' · '.$version,'identity'=>$identity,'fingerprint'=>SecurityContract::hash($identity),'roots'=>$roots];
            foreach($roots as $path)$prefixes[$path]=$key;
            foreach(['media/'.$element] as $path)$prefixes[$path]??=$key;
        }
        uksort($prefixes,static fn($a,$b)=>[strlen($b),$a]<=>[strlen($a),$b]);return ['groups'=>$groups,'prefixes'=>$prefixes,'fingerprint'=>SecurityContract::hash($groups)];
    }
    public static function identify(string $path,array $catalog,array $official,string $version):array{
        if(isset($official[$path])){$key=hash('sha256','official-core');return ['id'=>$key,'label'=>'Joomla '.$version,'fingerprint'=>SecurityContract::hash(['official-core',$version]),'basis'=>'official'];}
        foreach($catalog['prefixes'] as $prefix=>$key)if($path===$prefix||str_starts_with($path,$prefix.'/'))return array_intersect_key($catalog['groups'][$key],array_flip(['id','label','fingerprint']))+['basis'=>'local'];
        return ['id'=>hash('sha256','unassigned'),'label'=>'Archivos sin propietario registrado','fingerprint'=>hash('sha256','unassigned'),'basis'=>'local'];
    }
}
