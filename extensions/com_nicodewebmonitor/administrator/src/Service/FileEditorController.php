<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;

final class FileEditorController
{
    public function __construct(public $app,public $input,private DatabaseInterface $db){}
    private function vault():CredentialVault {return new CredentialVault($this->app->get('secret'));}
    private function seal(string $key,array $value):string {return $this->vault()->seal($key,json_encode(['at'=>time(),'actor'=>(int)$this->app->getIdentity()->id,'value'=>$value],JSON_THROW_ON_ERROR));}
    private function open(string $key,mixed $sealed):array {
        if(!is_string($sealed)||$sealed==='')return [];
        try{$v=json_decode($this->vault()->open($key,$sealed),true,24,JSON_THROW_ON_ERROR);return ($v['at']??0)>=time()-600&&($v['at']??0)<=time()+30&&($v['actor']??0)===(int)$this->app->getIdentity()->id?$v['value']:[];}catch(\Throwable){return [];}
    }
    public function run():void {
        $user=new \Joomla\CMS\User\User((int)$this->app->getIdentity()->id);$get=$this->input->get;$post=$this->input->post;$selectedSiteId=$get->getInt('site');$viewPage=$viewSection='files';$priorityFilter='all';
        if($selectedSiteId)SiteAccess::permit($user,$selectedSiteId,'nwm.files');elseif($user->guest||$user->block||!$user->authorise('nwm.files','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $filesService=new FileEditorCoordinator($this->db,$this->vault(),$user);$filesStage=$get->getCmd('files','roots');$filesOp=$get->getString('operation','');$filesPage=max(1,$get->getInt('fpage',1));
        $cursor=$this->open('files_cursor_'.$selectedSiteId,$get->getString('cursor', ''));$filesRoot=$cursor['root']??'';$filesPath=$cursor['path']??'';
        $filesUrl=function(string $stage='roots',array $values=[])use($selectedSiteId,$get,$filesRoot,$filesPath):string {
            $root=$values['root']??$filesRoot;$path=$values['path']??$filesPath;unset($values['root'],$values['path']);$base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>'files']:['screen'=>'files'])+['files'=>$stage]+array_intersect_key($get->getArray(),array_flip(['list','fpage']));
            if($root!=='')$base['cursor']=$this->seal('files_cursor_'.$selectedSiteId,['root'=>$root,'path'=>$path]);return 'index.php?'.http_build_query(array_replace($base,$values),'','&',PHP_QUERY_RFC3986);
        };
        $draftKey='files_draft_'.$selectedSiteId;$filesDraft=$this->open($draftKey,$this->app->getUserState('com_nicodewebmonitor.'.$draftKey,''));$task=$this->input->getCmd('task','display');
        if($task!=='display'){
            if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$redirect=$filesUrl($filesStage,['operation'=>$filesOp]);$yes=$post->getString('confirmed', '')==='1';
            try{
                if($task==='filesPrepare'){
                    $text=$post->get('text','','raw');$lineEndings=$post->getCmd('line_endings', '');if(!is_string($text)||!in_array($lineEndings,['lf','crlf'],true))throw new \RuntimeException('files_invalid');$text=str_replace("\r\n","\n",$text);if($lineEndings==='crlf')$text=str_replace("\n","\r\n",$text);if(strlen($text)>RemoteFiles::MAX_BYTES)throw new \RuntimeException('files_invalid');$op=$post->getString('operation', '');$before=$post->getString('before_hash', '');
                    $this->app->setUserState('com_nicodewebmonitor.'.$draftKey,$this->seal($draftKey,['root'=>$filesRoot,'path'=>$filesPath,'operation'=>$op,'before_hash'=>$before,'text'=>$text,'line_endings'=>$lineEndings]));
                    $filesService->prepare($selectedSiteId,$op,$filesRoot,$filesPath,$before,$text,$yes);$this->app->setUserState('com_nicodewebmonitor.'.$draftKey,null);$redirect=$filesUrl('operation',['operation'=>$op]);
                }elseif($task==='filesConfirm')$filesService->confirm($filesOp,$post->getString('review_hash', ''),$yes);
                elseif($task==='filesCancel')$filesService->cancel($filesOp,$yes);
                elseif($task==='filesRestore'){$op=$post->getString('operation', '');$filesService->restore($op,$filesOp,$yes);$redirect=$filesUrl('operation',['operation'=>$op]);}
                elseif($task==='filesDiscard'){$this->app->setUserState('com_nicodewebmonitor.'.$draftKey,null);$redirect=$filesUrl('file');}
                else throw new \RuntimeException('files_invalid');$this->app->enqueueMessage('Paso registrado. Revisa el archivo y el resultado del intento.');
            }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(RemoteFiles::ERRORS[$e->getMessage()]??'No se ha confirmado el paso. Consulta el mismo intento antes de repetir un cambio.','warning');}
            $this->app->redirect($redirect,303);return;
        }
        $registry=new SiteRegistry($this->db,$this->vault(),$user);$sites=$selectedSiteId?[$registry->find($selectedSiteId)]:$registry->all();$sites=array_values(array_filter($sites,fn($s)=>$s&&SiteAccess::allows($user,(int)$s['id'],'nwm.files')));$filesData=[];$filesProblem='';
        if($selectedSiteId)try{
            $filesData=match($filesStage){'roots'=>$filesService->roots($selectedSiteId),'list'=>$filesService->listing($selectedSiteId,$filesRoot,$filesPath,$filesPage),'file','edit'=>$filesService->read($selectedSiteId,$filesRoot,$filesPath),'operation'=>$filesService->view($filesOp),'history'=>['items'=>$filesService->recent($selectedSiteId)],default=>throw new \RuntimeException('files_invalid')};
            if($filesStage==='operation'&&(int)$filesData['record']['site']!==$selectedSiteId)throw new \RuntimeException('Access denied',403);
            if($filesStage==='history'){$filesData['pages']=max(1,(int)ceil(count($filesData['items'])/20));$filesPage=max(1,min($filesPage,$filesData['pages']));$filesData['items']=array_slice($filesData['items'],($filesPage-1)*20,20);}
        }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$filesProblem=RemoteFiles::ERRORS[$e->getMessage()]??'No se puede consultar el alcance. Revisa los permisos de archivos del Conector y Conexión.';}
        require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
    }
}
