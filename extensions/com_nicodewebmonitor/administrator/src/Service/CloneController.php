<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\Session\Session;use Joomla\Database\DatabaseInterface;

/** Progressive Central flow: sites, local profile, source capture, received artifact, private creation. */
final class CloneController
{
    public function __construct(public $app,public $input,private DatabaseInterface $db) {}
    public function run():void {
        $user=new \Joomla\CMS\User\User((int)$this->app->getIdentity()->id);if($user->guest||$user->block||$user->requireReset||!$user->authorise('core.manage','com_nicodewebmonitor')||(!$user->authorise('nwm.clonesource','com_nicodewebmonitor')&&!$user->authorise('nwm.clonetarget','com_nicodewebmonitor')))throw new \RuntimeException('Access denied',403);
        $get=$this->input->get;$post=$this->input->post;$selectedSiteId=$get->getInt('site');$viewPage=$viewSection='cloning';$viewCategory='';$priorityFilter='all';$cloneStage=$get->getCmd('clone','list');$cloneOp=$get->getString('operation', '');$cloneSourceId=$get->getInt('source',$selectedSiteId);$cloneTargetId=$get->getInt('target');$clonePage=max(1,$get->getInt('cpage',1));
        if($selectedSiteId&&!SiteAccess::allows($user,$selectedSiteId,'nwm.clonesource')&&!SiteAccess::allows($user,$selectedSiteId,'nwm.clonetarget'))throw new \RuntimeException('Access denied',403);
        $vault=new CredentialVault($this->app->get('secret'));$cloneService=new CloneCoordinator($this->db,$vault,$user);
        $cloneUrl=function(string $stage='list',array $values=[])use($selectedSiteId,$cloneSourceId,$cloneTargetId,$clonePage,$get):string {$base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>'cloning']:['screen'=>'cloning'])+['clone'=>$stage,'cpage'=>$clonePage];if($cloneSourceId)$base['source']=$cloneSourceId;if($cloneTargetId)$base['target']=$cloneTargetId;$list=$get->getString('list', '');if($list!=='')$base['list']=$list;return 'index.php?'.http_build_query(array_replace($base,$values),'','&',PHP_QUERY_RFC3986);};
        $task=$this->input->getCmd('task','display');if($task!=='display'){
            if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$yes=$post->getString('confirmed', '')==='1';$redirect=$cloneUrl('operation',['operation'=>$cloneOp]);
            try{
                if($task==='cloneBegin'){$cloneOp=$post->getString('operation', '');$cloneService->begin($cloneOp,$post->getInt('source'),$post->getInt('target'),$post->getString('slot', ''),$yes);$redirect=$cloneUrl('operation',['operation'=>$cloneOp]);}
                elseif($task==='clonePrepareSource')$cloneService->prepareSource($cloneOp,$yes);
                elseif($task==='cloneCapture')$cloneService->capture($cloneOp,$post->getString('review_hash', ''),$yes);
                elseif($task==='cloneReceive')$cloneService->receive($cloneOp,$yes);
                elseif($task==='cloneCreate')$cloneService->create($cloneOp,$post->getString('review_hash', ''),$yes);
                elseif($task==='cloneCancel')$cloneService->cancel($cloneOp,$yes);
                else throw new \RuntimeException('clone_plan_invalid');$this->app->enqueueMessage('Paso registrado. Consulta el estado de este mismo intento.');
            }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(PrivateClone::ERRORS[$e->getMessage()]??'No se ha confirmado el paso. Consulta el intento antes de repetir una acción.','warning');if($cloneOp==='')$redirect=$cloneUrl('list');}
            $this->app->redirect($redirect,303);return;
        }
        $registry=new SiteRegistry($this->db,$vault,$user);$sites=$registry->all();$sites=array_values(array_filter($sites,fn($s)=>SiteAccess::allows($user,(int)$s['id'],'nwm.clonesource')||SiteAccess::allows($user,(int)$s['id'],'nwm.clonetarget')));$cloneSites=[];foreach($sites as $s)$cloneSites[(int)$s['id']]=$s;$cloneData=[];$cloneProblem='';
        try{
            if($cloneStage==='list'){$items=$cloneService->recent($selectedSiteId?:null);$pages=max(1,(int)ceil(count($items)/20));$clonePage=min($clonePage,$pages);$cloneData=['items'=>array_slice($items,($clonePage-1)*20,20),'pages'=>$pages];}
            elseif($cloneStage==='source')$cloneData=['items'=>array_values(array_filter($sites,fn($s)=>SiteAccess::allows($user,(int)$s['id'],'nwm.clonesource')))];
            elseif(in_array($cloneStage,['target','profile'],true)){
                $source=$cloneService->sourceOptions($cloneSourceId);$items=array_values(array_filter($sites,fn($s)=>SiteAccess::allows($user,(int)$s['id'],'nwm.clonetarget')&&in_array($s['base_url'],$source['targets'],true)));$cloneData=['source'=>$source,'items'=>$items];
                if($cloneStage==='profile'){if(!in_array($cloneTargetId,array_map('intval',array_column($items,'id')),true))throw new \RuntimeException('clone_not_allowed');$profiles=$cloneService->targetOptions($cloneTargetId);$cloneData['profiles']=array_values(array_filter($profiles['items'],fn($p)=>in_array($source['source']['url'],$p['source_urls'],true)));}
            }elseif($cloneStage==='operation'){$cloneData=$cloneService->view($cloneOp);if($selectedSiteId&&!in_array($selectedSiteId,[(int)$cloneData['record']['source'],(int)$cloneData['record']['target']],true))throw new \RuntimeException('Access denied',403);}
            else throw new \RuntimeException('clone_plan_invalid');
        }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$cloneProblem=PrivateClone::ERRORS[$e->getMessage()]??'No se puede confirmar el estado. Revisa los permisos y el intento local en los conectores.';}
        require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
    }
}
