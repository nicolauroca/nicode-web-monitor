<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\Session\Session;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Display is local only. Every remote observation or reference change is a CSRF protected POST. */
final class SecurityController
{
    public function __construct(public $app,public $input,private DatabaseInterface $db,private CredentialVault $vault,private User $user){}
    public function run():void{
        $user=$this->user;$get=$this->input->get;$post=$this->input->post;$selectedSiteId=$get->getInt('site');$viewPage=$viewSection='security';$priorityFilter='all';
        if($selectedSiteId)SiteAccess::permit($user,$selectedSiteId,'nwm.security');elseif($user->guest||$user->block||!$user->authorise('nwm.security','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $security=new SecurityCoordinator($this->db,$this->vault,$user);$vulnerabilities=new SecurityVulnerabilities($this->db,$this->vault,$user);$feed=new SecurityFeed($this->db,$user);$registry=new SiteRegistry($this->db,$this->vault,$user);
        $securityStage=$get->getCmd('security','overview');$securityOp=$get->getString('operation','');$securityUrl=static function(string $stage='overview',array $args=[])use($selectedSiteId,$get):string{$base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>'security']:['screen'=>'security']);if($get->getString('list', '')!=='')$base['list']=$get->getString('list', '');return 'index.php?'.http_build_query($base+['security'=>$stage]+$args,'','&',PHP_QUERY_RFC3986);};
        $task=$this->input->getCmd('task','display');if($task==='securityExport'){$r=$security->report($selectedSiteId,$securityOp);if(!$r['result'])throw new \RuntimeException('security_record_unavailable');$this->app->setHeader('Content-Type','application/json; charset=utf-8',true);$this->app->setHeader('Content-Disposition','attachment; filename="nicode-security.json"',true);$this->app->sendHeaders();echo json_encode(['schema'=>1,'report'=>$r['result']],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$this->app->close();return;}
        if($task!=='display'){
            if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$confirmed=$post->getString('confirmed', '')==='1';$redirect=$securityUrl($securityStage,$securityOp!==''?['operation'=>$securityOp]:[]);
            try{switch($task){
                case 'securityPrepare':$options=$security->options($selectedSiteId);$this->app->setUserState('com_nicodewebmonitor.security_prepare',['site'=>$selectedSiteId,'actor'=>(int)$user->id,'options'=>$options,'operation'=>'security-'.bin2hex(random_bytes(16)),'at'=>time()]);$redirect=$securityUrl('prepare');break;
                case 'securityStart':$p=$this->prepared($selectedSiteId);$op=$security->start($selectedSiteId,$p['options'],$p['operation'],$confirmed);$redirect=$securityUrl('report',['operation'=>$op]);break;
                case 'securityRefresh':case 'securityCancel':$security->refresh($selectedSiteId,$securityOp,$confirmed,$task==='securityCancel');break;
                case 'securityRecognize':$security->review($selectedSiteId,$securityOp,$post->getString('review_id', ''),$post->getString('review_hash', ''),$post->get('groups',[],'array'),$post->getString('reason', ''),$confirmed);$redirect=$securityUrl('report',['operation'=>$securityOp]);break;
                case 'securityPolicy':$security->savePolicy($selectedSiteId,['frequency'=>$post->getCmd('frequency', ''),'timezone'=>$post->getString('timezone', ''),'hour'=>$post->getString('hour', ''),'weekday'=>$post->getInt('weekday'),'vulnerabilities'=>$post->getString('vulnerabilities', '')==='1'],$post->getString('revision', ''),$confirmed);break;
                case 'securityFeedConfigure':$feed->configure($post->getString('enabled', '')==='1',$confirmed);break;
                case 'securityFeedRefresh':if(!$confirmed)throw new \RuntimeException('security_review_required');$feed->refresh(true);break;
                case 'securityVulnerabilities':$vulnerabilities->refresh($selectedSiteId,$confirmed);$redirect=$securityUrl('vulnerabilities');break;
                case 'securityAdvisoryReview':$vulnerabilities->review($selectedSiteId,$post->getString('extension_key', ''),$post->getString('advisory_id', ''),$post->getString('item_digest', ''),$post->getString('version', ''),$post->getCmd('decision', ''),$post->getString('reason', ''),$confirmed);$redirect=$securityUrl('vulnerabilities');break;
                default:throw new \RuntimeException('Invalid security action');
            }$this->app->enqueueMessage('Paso registrado. Revisa el resultado y su cobertura.');}catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$messages=SecurityContract::ERRORS+['security_advisories_denied'=>'Permite los avisos de extensiones y compartir extensiones en el Conector.','security_inventory_incomplete'=>'Renueva el inventario completo antes de correlacionar avisos.','security_feed_unavailable'=>'El feed no ha confirmado una consulta vigente. Se conservan los resultados anteriores.','security_feed_disabled'=>'Activa primero el feed oficial en su configuración.','security_invalid_schedule'=>'Revisa frecuencia, zona horaria, hora y día.'];$this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado el paso. Consulta el mismo resultado; no repitas una solicitud incierta.','warning');}
            $this->app->redirect($redirect,303);return;
        }
        $sites=$selectedSiteId?[$registry->find($selectedSiteId)]:$registry->all();$sites=array_values(array_filter($sites,fn($s)=>$s&&SiteAccess::allows($user,(int)$s['id'],'nwm.security')));$securityPrepare=[];if($securityStage==='prepare')try{$securityPrepare=$this->prepared($selectedSiteId);}catch(\Throwable){}
        require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
    }
    private function prepared(int $site):array{$p=$this->app->getUserState('com_nicodewebmonitor.security_prepare',[]);if(($p['site']??0)!==$site||($p['actor']??0)!==(int)$this->user->id||($p['at']??0)<time()-600||($p['at']??0)>time()+60)throw new \RuntimeException('security_scope_changed');return $p;}
}
