<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;

/** Local installed identities only. No path, SQL or PHP can be selected remotely. */
final class LifecycleInspection
{
    public function __construct(private DatabaseInterface $db){}
    public static function identity(array $r):array{return ['id'=>(int)$r['extension_id'],'type'=>$r['type'],'element'=>$r['element'],'folder'=>$r['folder'],'client_id'=>(int)$r['client_id'],'package_id'=>(int)$r['package_id']];}
    public function rows():array{return $this->db->setQuery('SELECT extension_id,name,type,element,folder,client_id,package_id,protected,locked,enabled,state,manifest_cache,params FROM #__extensions ORDER BY extension_id',0,5001)->loadAssocList();}
    public static function eligible(array $r):bool{
        $own=in_array($r['element'],['com_nicodeconnector','com_nicodewebmonitor','pkg_nicodeconnector','pkg_nicodemonitor'],true)||($r['element']==='nicodewebmonitor'&&in_array($r['folder'],['system','task','console'],true));
        return !(int)$r['protected']&&!(int)$r['locked']&&(int)($r['state']??0)>=0&&in_array($r['type'],['plugin','module','component','template','library','package'],true)
            &&!$own&&!in_array($r['folder'],['authentication','user','multifactorauth','webauthn'],true);
    }
    public function manifest(array $r):array{
        $e=$r['element'];$f=$r['folder'];if(!preg_match('/^[a-zA-Z0-9_.-]{1,128}$/D',$e)||!preg_match('/^[a-z0-9_-]{0,64}$/D',$f))throw new \RuntimeException('lifecycle_manifest_unavailable');
        $base=(int)$r['client_id']===1?JPATH_ADMINISTRATOR:JPATH_ROOT;
        $paths=match($r['type']){
            'plugin'=>[JPATH_ROOT.'/plugins/'.$f.'/'.$e.'/'.$e.'.xml'],
            'module'=>[$base.'/modules/'.$e.'/'.$e.'.xml'],
            'component'=>[JPATH_ADMINISTRATOR.'/components/'.$e.'/'.$e.'.xml',JPATH_ADMINISTRATOR.'/components/'.$e.'/'.substr($e,4).'.xml'],
            'template'=>[$base.'/templates/'.$e.'/templateDetails.xml'],
            'library'=>[JPATH_MANIFESTS.'/libraries/'.$e.'.xml'],
            'package'=>[JPATH_MANIFESTS.'/packages/'.$e.'.xml'],
            default=>throw new \RuntimeException('lifecycle_unsupported')};
        $paths=array_values(array_filter($paths,'is_file'));if(count($paths)!==1)throw new \RuntimeException('lifecycle_manifest_unavailable');$path=$paths[0];
        for($part=$path;$part!==JPATH_ROOT&&$part!==dirname($part);$part=dirname($part))if(is_link($part))throw new \RuntimeException('lifecycle_manifest_unavailable');
        if(filesize($path)>524288)throw new \RuntimeException('lifecycle_manifest_unavailable');$bytes=file_get_contents($path);
        if(preg_match('/<!DOCTYPE|<!ENTITY/i',$bytes))throw new \RuntimeException('lifecycle_manifest_unavailable');
        $prior=libxml_use_internal_errors(true);try{$m=simplexml_load_string($bytes,'SimpleXMLElement',LIBXML_NONET);if(!$m||$m->getName()!=='extension')throw new \RuntimeException('lifecycle_manifest_unavailable');}finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
        return [$m,hash('sha256',$bytes),strlen($bytes)];
    }
    public function snapshot():array{
        $rows=$this->rows();if(count($rows)>5000)throw new \RuntimeException('lifecycle_inventory_limit');$out=[];
        foreach($rows as $r){$cache=json_decode($r['manifest_cache'],true);$out[]=['identity'=>self::identity($r),'enabled'=>(int)$r['enabled'],'protected'=>(int)$r['protected'],'locked'=>(int)$r['locked'],'version'=>$cache['version']??'','settings'=>hash('sha256',$r['params']??'')];}
        return $out;
    }
    public function references():string{
        $all=[];foreach(['modules'=>'id,module,client_id,published,params','menu'=>'id,component_id,template_style_id,published','template_styles'=>'id,template,client_id,home,parent'] as $table=>$fields)$all[$table]=$this->db->setQuery('SELECT '.$fields.' FROM #__'.$table.' ORDER BY id',0,10001)->loadAssocList();
        foreach($all as $rows)if(count($rows)>10000)throw new \RuntimeException('lifecycle_reference_limit');return DeploymentPlan::hash($all);
    }
    /** Credential revocation after effects must not prevent read-only verification.
     * The before-effects baseline still includes every parameter; this projection
     * ignores only our control-plane settings, never identities, versions or states.
     */
    public function receiptSnapshot():array{
        $rows=$this->snapshot();foreach($rows as &$r){$id=$r['identity'];if(($id['type']==='plugin'&&$id['element']==='nicodewebmonitor'&&$id['folder']==='system')||($id['type']==='component'&&in_array($id['element'],['com_nicodeconnector','com_nicodewebmonitor'],true)))$r['settings']='nicode-control-settings';}unset($r);return $rows;
    }
    public function plan(int $id,string $intent):array{
        if(!in_array($intent,['enable','disable','uninstall'],true))throw new \InvalidArgumentException('Invalid lifecycle action');
        $rows=$this->rows();$index=array_column($rows,null,'extension_id');$r=$index[$id]??null;if(!$r||!self::eligible($r))throw new \RuntimeException('lifecycle_protected');
        $targets=[$r];if($intent==='uninstall'&&(int)$r['package_id'])throw new \RuntimeException('lifecycle_choose_package');
        if($r['type']==='package'){
            if($intent!=='uninstall'||(int)$r['package_id'])throw new \RuntimeException('lifecycle_unsupported');
            foreach($rows as $child)if((int)$child['package_id']===$id){if(!self::eligible($child)||$child['type']==='package')throw new \RuntimeException('lifecycle_protected');$targets[]=$child;}
            if(count($targets)<2||count($targets)>50)throw new \RuntimeException('lifecycle_package_changed');
            [$m]=$this->manifest($r);$declared=[];foreach($m->files->file as $file){$type=(string)$file['type'];$client=(string)$file['client']==='administrator'?1:0;$element=(string)$file['id'];$folder=(string)$file['group'];$hits=array_filter(array_slice($targets,1),static fn($c)=>$c['type']===$type&&$c['element']===$element&&($type!=='plugin'||$c['folder']===$folder)&&($type==='component'||(int)$c['client_id']===$client));if(count($hits)!==1)throw new \RuntimeException('lifecycle_package_changed');$declared[]=(int)array_values($hits)[0]['extension_id'];}
            sort($declared);$actual=array_map(static fn($v)=>(int)$v['extension_id'],array_slice($targets,1));sort($actual);if($declared!==$actual)throw new \RuntimeException('lifecycle_package_changed');
        }elseif($intent!=='uninstall'&&!in_array($r['type'],['plugin','component','module','template'],true))throw new \RuntimeException('lifecycle_unsupported');
        $ids=array_map(static fn($v)=>(int)$v['extension_id'],$targets);$manifests=[];$manifestBytes=0;
        foreach($rows as $other){
            if(!self::eligible($other))continue;[$m,$hash,$bytes]=$this->manifest($other);$manifests[(int)$other['extension_id']]=$hash;$manifestBytes+=$bytes;if($manifestBytes>16777216||count($manifests)>1000)throw new \RuntimeException('lifecycle_inventory_limit');
            // Unknown dependency languages are not silently interpreted as no dependencies.
            if(isset($m->dependencies)&&count($m->dependencies->children()))throw new \RuntimeException('lifecycle_unknown_dependencies');
            if(isset($m->nicodeLifecycle))foreach($m->nicodeLifecycle->requires->extension as $dependency){
                $type=(string)$dependency['type'];$element=(string)$dependency['element'];$folder=(string)$dependency['folder'];$client=(string)$dependency['client'];
                if(!in_array($type,['plugin','component','module','template','library','package'],true)||!preg_match('/^[a-zA-Z0-9_.-]+$/D',$element)||!in_array($client,['0','1'],true))throw new \RuntimeException('lifecycle_unknown_dependencies');
                $matches=array_values(array_filter($rows,static fn($v)=>$v['type']===$type&&$v['element']===$element&&$v['folder']===$folder&&(int)$v['client_id']===(int)$client));
                if(count($matches)!==1)throw new \RuntimeException('lifecycle_dependency_missing');$dep=$matches[0];
                if($intent==='enable'&&in_array((int)$other['extension_id'],$ids,true)&&!(int)$dep['enabled'])throw new \RuntimeException('lifecycle_dependency_disabled');
                if($intent!=='enable'&&in_array((int)$dep['extension_id'],$ids,true)&&!in_array((int)$other['extension_id'],$ids,true)&&($intent==='uninstall'||(int)$other['enabled']))throw new \RuntimeException('lifecycle_required_elsewhere');
            }
        }
        foreach($targets as $target){
            if($target['type']==='template'&&$intent!=='enable'){
                $styles=$this->db->setQuery('SELECT id,home FROM #__template_styles WHERE template='.$this->db->quote($target['element']).' AND client_id='.(int)$target['client_id'])->loadAssocList();
                foreach($styles as $style)if($style['home']!=='0'||$this->db->setQuery('SELECT id FROM #__menu WHERE template_style_id='.(int)$style['id'],0,1)->loadResult())throw new \RuntimeException('lifecycle_template_in_use');
                if($this->db->setQuery('SELECT id FROM #__template_styles WHERE parent='.$this->db->quote($target['element']),0,1)->loadResult())throw new \RuntimeException('lifecycle_template_in_use');
            }
        }
        if($intent!=='uninstall'&&(int)$r['enabled']===($intent==='enable'?1:0))throw new \RuntimeException('lifecycle_already_desired');
        $summary=[];foreach($targets as $target)$summary[]=['identity'=>self::identity($target),'name'=>mb_substr($target['name'],0,160),'enabled'=>(int)$target['enabled'],'version'=>json_decode($target['manifest_cache'],true)['version']??''];
        return ['intent'=>$intent,'targets'=>$summary,'baseline'=>DeploymentPlan::hash($this->snapshot()),'references'=>$this->references(),'manifests'=>DeploymentPlan::hash($manifests),'environment'=>ExtensionEnvironment::read($this->db)];
    }
}
