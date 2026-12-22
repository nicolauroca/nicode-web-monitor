<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\Session\Session;use Joomla\Database\DatabaseInterface;

/** Credential administration is a local root workflow, never an API capability. */
final class ApiController
{
    public function __construct(public $app,public $input,private DatabaseInterface $db){}
    public function run():void
    {
        if(!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true))throw new \RuntimeException('Configura HTTPS para administrar integraciones API.',403);
        $user=new \Joomla\CMS\User\User((int)$this->app->getIdentity()->id);if($user->guest||$user->block||$user->requireReset||!$user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);
        $get=$this->input->get;$post=$this->input->post;$stage=$get->getCmd('api','overview');$keyId=$get->getString('key','');$service=new ApiKeys($this->db);$service->prune();
        $url=static fn($page='overview',$key='')=>'index.php?option=com_nicodewebmonitor&screen=api&api='.rawurlencode($page).($key!==''?'&key='.rawurlencode($key):'');
        $task=$this->input->getCmd('task','display');
        if($task!=='display'){
            if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);$redirect=$url($stage,$keyId);
            try{
                if($task==='apiCreate'){
                    $draft=['label'=>mb_substr($post->getString('label', ''),0,80),'owner'=>$post->getInt('owner'),'sites'=>array_slice(array_map('intval',$post->get('sites',[],'array')),0,100),'scopes'=>array_values(array_intersect(array_filter($post->get('scopes',[],'array'),'is_string'),array_keys(ManagementApi::SCOPES))),'days'=>$post->getInt('days'),'request_id'=>$post->getString('request_id', ''),'requested_at'=>$post->getInt('requested_at'),'at'=>time(),'actor'=>(int)$user->id];$this->app->setUserState('com_nicodewebmonitor.api_draft',$draft);
                    if($draft['requested_at']<time()-600||$draft['requested_at']>time()+60)throw new \RuntimeException('api_plan_expired');
                    $sites=array_map('intval',$post->get('sites',[],'array'));$scopes=$post->get('scopes',[],'array');$days=$post->getInt('days');if(!in_array($days,[1,7,30,90],true))throw new \InvalidArgumentException('api_invalid_request');
                    $created=$service->create($user,$post->getInt('owner'),$post->getString('label', ''),$sites,$scopes,$draft['requested_at']+$days*86400,$post->getString('confirmed', '')==='1',$draft['request_id']);$this->app->setUserState('com_nicodewebmonitor.api_draft',null);
                    if($created['token']!==null)$this->app->setUserState('com_nicodewebmonitor.api_reveal',['id'=>$created['id'],'credential'=>(new CredentialVault($this->app->get('secret')))->seal('api-reveal:'.$user->id.':'.$created['id'],$created['token']),'at'=>time()]);$redirect=$url('key',$created['id']);
                }elseif($task==='apiRevoke')$service->revoke($user,$keyId,$post->getString('confirmed', '')==='1');else throw new \InvalidArgumentException('api_invalid_request');
                $this->app->enqueueMessage('Paso registrado. Revisa el estado y la vigencia de la clave.');
            }catch(\Throwable $e){$this->app->enqueueMessage(ManagementApi::ERRORS[$e->getMessage()]??'No se ha confirmado el cambio. Revisa la cuenta, los sitios y los permisos.','warning');}
            $this->app->redirect($redirect,303);return;
        }
        $reveal=$this->app->getUserState('com_nicodewebmonitor.api_reveal',[]);$this->app->setUserState('com_nicodewebmonitor.api_reveal',null);if(($reveal['id']??'')!==$keyId||($reveal['at']??0)<time()-300)$reveal=[];
        if($reveal)try{$reveal=['token'=>(new CredentialVault($this->app->get('secret')))->open('api-reveal:'.$user->id.':'.$keyId,$reveal['credential'])];}catch(\Throwable){$reveal=[];}
        $viewPage='api';$viewSection='overview';$selectedSiteId=0;$priorityFilter='all';$sites=(new SiteRegistry($this->db,new CredentialVault($this->app->get('secret')),$user))->all();
        $apiDraft=$this->app->getUserState('com_nicodewebmonitor.api_draft',[]);if(($apiDraft['actor']??0)!==(int)$user->id||($apiDraft['at']??0)<time()-600)$apiDraft=[];
        if(!$apiDraft||($apiDraft['requested_at']??0)<time()-600||!preg_match('/^[a-f0-9]{32}$/D',$apiDraft['request_id']??''))$apiDraft=array_replace($apiDraft,['request_id'=>bin2hex(random_bytes(16)),'requested_at'=>time()]);
        $apiService=$service;$apiStage=$stage;$apiKeyId=$keyId;$apiReveal=$reveal;$apiUrl=$url;$apiRows=$service->listing($user,$get->getInt('apage',1));
        $apiKey=$keyId!==''?$this->db->setQuery('SELECT id,actor,label,sites,scopes,created_at,expires_at,revoked_at,last_at FROM #__nwm_api_keys WHERE id='.$this->db->quote(ManagementApi::id($keyId)))->loadAssoc():null;
        $apiUsers=$this->db->setQuery('SELECT id,username FROM #__users WHERE block=0 ORDER BY username',0,500)->loadAssocList();
        require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
    }
}
