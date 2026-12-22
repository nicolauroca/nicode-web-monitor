<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\Session\Session;use Joomla\Database\DatabaseInterface;
final class RemoteUserController
{
 public function __construct(public $app,public $input,private DatabaseInterface $db){}
 private function vault():CredentialVault{return new CredentialVault($this->app->get('secret'));}
 private function store(string $key,array $value):void{$this->app->setUserState('com_nicodewebmonitor.'.$key,$this->vault()->seal($key,json_encode(['at'=>time(),'actor'=>(int)$this->app->getIdentity()->id,'value'=>$value],JSON_THROW_ON_ERROR)));}
 private function read(string $key):array{try{$v=json_decode($this->vault()->open($key,$this->app->getUserState('com_nicodewebmonitor.'.$key,'')),true,24,JSON_THROW_ON_ERROR);return ($v['at']??0)>=time()-600&&($v['actor']??0)===(int)$this->app->getIdentity()->id?$v['value']:[];}catch(\Throwable){return [];}}
 public function run():void{
  $user=new \Joomla\CMS\User\User((int)$this->app->getIdentity()->id);$get=$this->input->get;$post=$this->input->post;$selectedSiteId=$get->getInt('site');$viewPage=$viewSection='users';$priorityFilter='all';
  if($selectedSiteId)SiteAccess::permit($user,$selectedSiteId,'nwm.users');elseif($user->guest||$user->block||!$user->authorise('nwm.users','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
  $usersService=new RemoteUserCoordinator($this->db,$this->vault(),$user);$usersStage=$get->getCmd('users','list');$usersAccount=$get->getInt('account');$usersOp=$get->getString('operation','');$usersIntent=$get->getCmd('intent','edit');$usersPage=max(1,$get->getInt('upage',1));
  $usersUrl=static function(string $stage='list',array $values=[])use($selectedSiteId,$get):string{$base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>'users']:['screen'=>'users'])+['users'=>$stage]+array_intersect_key($get->getArray(),array_flip(['list','upage']));return 'index.php?'.http_build_query(array_replace($base,$values),'','&',PHP_QUERY_RFC3986);};
  $task=$this->input->getCmd('task','display');$usersDraft=$this->read('users_draft_'.$selectedSiteId);
  if($task!=='display'){
   if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$redirect=$usersUrl($usersStage,['account'=>$usersAccount,'operation'=>$usersOp,'intent'=>$usersIntent]);$yes=$post->getString('confirmed', '')==='1';
   try{
    if($task==='usersSearch'){$term=mb_substr($post->getString('search', ''),0,100);$this->store('users_search_'.$selectedSiteId,['search'=>$term]);$redirect=$usersUrl('list');}
    elseif($task==='usersPrepare'){
     $op=$post->getString('operation', '');$intent=$post->getCmd('intent', '');$id=$post->getInt('account');$data=[];if(in_array($intent,['create','edit'],true)){$data=['name'=>$post->getString('name', ''),'email'=>$post->getString('email', '')];if($intent==='create')$data['username']=$post->getString('username', '');}if(in_array($intent,['create','groups'],true))$data['groups']=array_map('intval',$post->get('groups',[],'array'));
     $this->store('users_draft_'.$selectedSiteId,['operation'=>$op,'intent'=>$intent,'account'=>$id,'data'=>$data]);$op=$usersService->prepare($selectedSiteId,$op,$intent,$id,$data,$yes);$this->app->setUserState('com_nicodewebmonitor.users_draft_'.$selectedSiteId,null);$redirect=$usersUrl('operation',['operation'=>$op]);
    }elseif($task==='usersConfirm')$usersService->confirm($usersOp,$post->getString('review_hash', ''),$yes);
    elseif($task==='usersCancel')$usersService->cancel($usersOp,$yes);
    else throw new \RuntimeException('users_invalid');$this->app->enqueueMessage('Paso registrado. Revisa el plan y el resultado de cada cambio.');
   }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(RemoteUsers::ERRORS[$e->getMessage()]??'No se ha confirmado el paso. Consulta el mismo intento antes de repetir un cambio.','warning');}
   $this->app->redirect($redirect,303);return;
  }
  $registry=new SiteRegistry($this->db,$this->vault(),$user);$sites=$selectedSiteId?[$registry->find($selectedSiteId)]:$registry->all();$sites=array_values(array_filter($sites,fn($s)=>$s&&SiteAccess::allows($user,(int)$s['id'],'nwm.users')));
  $usersSearch=$this->read('users_search_'.$selectedSiteId)['search']??'';$usersData=[];$usersProblem='';
  if($selectedSiteId)try{
   $usersData=match($usersStage){'list'=>$usersService->directory($selectedSiteId,$usersPage,$usersSearch),'detail','change'=>$usersService->detail($selectedSiteId,$usersAccount),'create'=>$usersService->options($selectedSiteId),'operation'=>$usersService->view($usersOp),'history'=>['items'=>$usersService->recent($selectedSiteId)],default=>throw new \RuntimeException('users_invalid')};
   if($usersStage==='operation'&&(int)$usersData['record']['site']!==$selectedSiteId)throw new \RuntimeException('Access denied',403);
  }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$usersProblem=RemoteUsers::ERRORS[$e->getMessage()]??'No se puede consultar el alcance actual. Revisa las autorizaciones de usuarios en Conector y Conexión.';}
  if($usersStage==='history'&&isset($usersData['items'])){$usersData['pages']=max(1,(int)ceil(count($usersData['items'])/20));$usersPage=max(1,min($usersPage,$usersData['pages']));$usersData['items']=array_slice($usersData['items'],($usersPage-1)*20,20);}
  require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
 }
}
