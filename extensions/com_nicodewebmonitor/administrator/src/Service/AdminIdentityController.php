<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\Session\Session;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Native administrator pages; GET display never issues a ticket or queries activity remotely. */
final class AdminIdentityController
{
 public function __construct(public $app,public $input,private DatabaseInterface $db,private CredentialVault $vault,private User $user){}
 public function run():void{
  $user=$this->user;$get=$this->input->get;$post=$this->input->post;$selectedSiteId=$get->getInt('site');$activityMode=$get->getCmd('section',$get->getCmd('screen', ''))==='adminactivity';$viewPage=$viewSection=$activityMode?'adminactivity':'adminaccess';$priorityFilter='all';$action=$activityMode?'nwm.adminactivity':'nwm.access';
  if($selectedSiteId)SiteAccess::permit($user,$selectedSiteId,$action);elseif($user->guest||$user->block||!$user->authorise($action,'com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
  $access=new AdminAccessCoordinator($this->db,$this->vault,$user);$activity=new AdminActivity($this->db,$this->vault,$user);$registry=new SiteRegistry($this->db,$this->vault,$user);$identityStage=$get->getCmd('identity','overview');$identityOp=$get->getString('operation','');
  $identityUrl=static function(string $stage='overview',array $args=[])use($selectedSiteId,$viewSection,$get):string{$base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>$viewSection]:['screen'=>$viewSection]);if($get->getString('list','')!=='')$base['list']=$get->getString('list', '');return 'index.php?'.http_build_query($base+['identity'=>$stage]+$args,'','&',PHP_QUERY_RFC3986);};
  $task=$this->input->getCmd('task','display');if($task!=='display'){
   if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$yes=$post->getString('confirmed', '')==='1';$redirect=$identityUrl($identityStage,$identityOp!==''?['operation'=>$identityOp]:[]);
   try{switch($task){
    case 'identityAccessPrepare':$options=$access->options($selectedSiteId);$this->app->setUserState('com_nicodewebmonitor.access_review',['site'=>$selectedSiteId,'actor'=>(int)$user->id,'options'=>$options,'operation'=>'access-'.bin2hex(random_bytes(16)),'at'=>time()]);$redirect=$identityUrl('prepare');break;
    case 'identityAccessIssue':$r=$this->prepared($selectedSiteId);$op=$access->issue($selectedSiteId,$r['options'],$r['operation'],$yes);$redirect=$identityUrl('request',['operation'=>$op]);break;
    case 'identityAccessRead':case 'identityAccessCancel':$access->refresh($selectedSiteId,$identityOp,$yes,$task==='identityAccessCancel');break;
    case 'identityActivitySettings':$activity->configure($selectedSiteId,$post->getString('enabled', '')==='1',$post->get('alerts',[],'array'),$yes);break;
    case 'identityActivityRead':$activity->refresh($selectedSiteId,$yes);$redirect=$identityUrl('history');break;
    default:throw new \InvalidArgumentException();
   }$this->app->enqueueMessage('Paso registrado. Revisa el resultado y su vigencia.');}catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(AdminAccess::ERRORS[$e->getMessage()]??'No se ha confirmado el paso. Consulta el mismo intento; no se repiten pases inciertos.','warning');}
   $this->app->redirect($redirect,303);return;
  }
  $sites=$selectedSiteId?[$registry->find($selectedSiteId)]:$registry->all();$sites=array_values(array_filter($sites,fn($s)=>$s&&SiteAccess::allows($user,(int)$s['id'],$action)));$identityReview=[];if($identityStage==='prepare')try{$identityReview=$this->prepared($selectedSiteId);}catch(\Throwable){}
  require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
 }
 private function prepared(int $site):array{$r=$this->app->getUserState('com_nicodewebmonitor.access_review',[]);if(($r['site']??0)!==$site||($r['actor']??0)!==(int)$this->user->id||($r['at']??0)<time()-600||($r['at']??0)>time()+60)throw new \RuntimeException('access_scope_changed');return $r;}
}
