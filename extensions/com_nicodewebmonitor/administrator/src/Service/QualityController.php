<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Administrator boundary. No provider work is run by a display request. */
final class QualityController
{
    public function __construct(public $app,public $input,private DatabaseInterface $db,private CredentialVault $vault,private User $user){}
    public function run():void
    {
        $user=$this->user;$get=$this->input->get;$post=$this->input->post;
        $selectedSiteId=$get->getInt('site',0);$viewPage='quality';$viewSection='quality';
        if($selectedSiteId)SiteAccess::permit($user,$selectedSiteId,'nwm.quality');
        elseif($user->guest||$user->block||!$user->authorise('nwm.quality','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $quality=new QualityCoordinator($this->db,$this->vault,$user);$qualitySettings=new QualitySettings($this->db,$this->vault,$user);$qualityPages=new QualityPages($this->db,$user);
        $registry=new SiteRegistry($this->db,$this->vault,$user);$task=$this->input->getCmd('task','display');
        $qualityStage=$get->getCmd('quality','overview');$provider=$get->getCmd('provider','');
        $qualityUrl=static function(string $stage='overview',array $args=[])use($selectedSiteId,$get):string{
            $base=['option'=>'com_nicodewebmonitor']+($selectedSiteId?['site'=>$selectedSiteId,'section'=>'quality']:['screen'=>'quality']);
            if($get->getString('list','')!=='')$base['list']=$get->getString('list', '');
            return 'index.php?'.http_build_query($base+['quality'=>$stage]+$args,'','&',PHP_QUERY_RFC3986);
        };
        if($task==='qualityExport'){$this->export($quality,$selectedSiteId);return;}
        if($task!=='display'){
            if($this->input->getMethod()!=='POST'||!Session::checkToken('post'))throw new \RuntimeException('Invalid request',403);
            $confirmed=$post->getString('confirmed', '')==='1';$redirect=$qualityUrl($qualityStage,$provider!==''?['provider'=>$provider]:[]);
            try{
                switch($task){
                    case 'qualityReview':
                        $selection=['sites'=>$selectedSiteId?[(string)$selectedSiteId]:$post->get('sites',[],'array'),'pages'=>$post->get('pages',[],'array'),
                            'providers'=>$post->get('providers',[],'array'),'devices'=>$post->get('devices',[],'array'),'scopes'=>$post->get('scopes',[],'array')];
                        $plan=$quality->plan(...array_values($selection));$approval=bin2hex(random_bytes(16));
                        $this->app->setUserState('com_nicodewebmonitor.quality_review',['selection'=>$selection,'plan'=>$plan,'approval'=>$approval,'at'=>time(),'actor'=>(int)$user->id]);
                        $redirect=$qualityUrl('review');break;
                    case 'qualityApprove':
                        $review=$this->review();if(!$confirmed||!hash_equals($review['approval'],$post->getString('approval', '')))throw new \RuntimeException('quality_confirmation_required');
                        $current=$quality->plan(...array_values($review['selection']));if(!hash_equals($current['hash'],$review['plan']['hash']))throw new \RuntimeException('quality_plan_changed');
                        $batch=$quality->enqueue($current,$post->getString('review_hash', ''),true,null,$review['approval']);
                        $redirect=$qualityUrl('queue',['batch'=>$batch]);$this->app->enqueueMessage('Selección en cola. El ejecutor de calidad enviará una prueba por turno.');break;
                    case 'qualityProvider':
                        $qualitySettings->save($provider,$post->getString('api_key',''),$post->getString('clear_key', '')==='1',$post->getString('enabled', '')==='1',
                            $post->get('options',[],'array'),$post->getString('revision', ''),$confirmed);$this->app->enqueueMessage('Configuración del proveedor guardada.');break;
                    case 'qualityDiscover':
                        $qualitySettings->discover($provider,$confirmed);$this->app->enqueueMessage('Opciones de la cuenta consultadas. Elige los perfiles disponibles.');break;
                    case 'qualityPage':
                        $qualityPages->save($selectedSiteId,$post->getInt('page_id'),['label'=>$post->getString('label', ''),'path'=>$post->getString('path', ''),'enabled'=>$post->getString('enabled', '')==='1'],$confirmed);
                        $redirect=$qualityUrl('pages');$this->app->enqueueMessage('Página guardada. Los trabajos anteriores conservan su selección original.');break;
                    case 'qualityJob':
                        $id=$post->getInt('target',$selectedSiteId);$quality->changeJob($id,$post->getString('job', ''),$post->getCmd('action', ''),$confirmed,$post->getString('remote_id',''));
                        $redirect=$qualityUrl('queue');$this->app->enqueueMessage('Estado de la consulta guardado. Consulta la misma prueba antes de solicitar otra.');break;
                    case 'qualityCancelBatch':
                        $id=$post->getInt('target',$selectedSiteId);$result=$quality->cancelBatch($id,$post->getString('batch', ''),$confirmed);
                        $redirect=$qualityUrl('queue');$this->app->enqueueMessage($result['cancelled'].' pruebas canceladas antes de enviar. '.$result['already_sent'].' ya enviadas o en curso.');break;
                    case 'qualityPolicy':
                        if($post->getCmd('action', '')==='pause')$quality->pausePolicy($selectedSiteId,$post->getString('revision', ''),$confirmed);
                        else $quality->savePolicy($selectedSiteId,['frequency'=>$post->getCmd('frequency', ''),'timezone'=>$post->getString('timezone', ''),'hour'=>$post->getString('hour', ''),'weekday'=>$post->getInt('weekday'),
                            'providers'=>$post->get('providers',[],'array'),'devices'=>$post->get('devices',[],'array'),'scopes'=>$post->get('scopes',[],'array'),'pages'=>$post->get('pages',[],'array'),
                            'alerts'=>$post->getString('alerts', '')==='1','minimum_score'=>$post->getInt('minimum_score'),'regression_points'=>$post->getInt('regression_points')],$post->getString('revision', ''),$confirmed);
                        $this->app->enqueueMessage('Programación guardada. Cambios de permisos o perfiles la pausarán para revisión.');break;
                    case 'qualityImport':
                        $upload=$this->input->files->get('report',null,'raw');
                        if(!is_array($upload)||($upload['error']??1)!==UPLOAD_ERR_OK||($upload['size']??0)>8388608||!is_uploaded_file($upload['tmp_name']??''))throw new \RuntimeException('quality_upload_failed');
                        $json=file_get_contents($upload['tmp_name'],false,null,0,8388609);if($json===false||strlen($json)>8388608)throw new \RuntimeException('quality_invalid_lighthouse');
                        $id=(new QualityWorker($this->db,$this->vault))->import($selectedSiteId,$user,$post->getString('path', ''),'auto',$json,$confirmed);
                        $redirect=$qualityUrl('report',['report'=>$id]);$this->app->enqueueMessage('Informe importado. Su origen se identifica como aportado por un operador.');break;
                    default:throw new \RuntimeException('Invalid request',403);
                }
            }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(QualityView::message($e->getMessage()),'warning');}
            $this->app->redirect($redirect,303);return;
        }
        $sites=$selectedSiteId?[$registry->find($selectedSiteId)]:$registry->all();$sites=array_values(array_filter($sites,fn($s)=>$s&&SiteAccess::allows($user,(int)$s['id'],'nwm.quality')));
        $qualityReview=[];$qualityError='';if($qualityStage==='review')try{$qualityReview=$this->review();}catch(\Throwable){$qualityError='quality_plan_changed';}$priorityFilter='all';
        require JPATH_COMPONENT_ADMINISTRATOR.'/tmpl/registry.php';
    }
    private function review():array
    {
        $r=$this->app->getUserState('com_nicodewebmonitor.quality_review',[]);
        if(!is_array($r)||($r['at']??0)<time()-600||($r['at']??0)>time()+60||($r['actor']??0)!==(int)$this->user->id)throw new \RuntimeException('quality_plan_changed');return $r;
    }
    private function export(QualityCoordinator $quality,int $site):void
    {
        if($this->input->getMethod()!=='GET'||!$site)throw new \RuntimeException('Invalid request',403);
        $ids=$this->input->get->get('reports',[],'array');if(!$ids)$ids=[$this->input->get->getInt('report')];
        $format=$this->input->get->getCmd('format','json');if(!in_array($format,['json','csv','html','pdf'],true)||count($ids)>($format==='pdf'?5:20))throw new \RuntimeException('quality_export_limit');
        $records=[];foreach(array_unique($ids) as $id){if(!is_scalar($id)||!ctype_digit((string)$id))throw new \RuntimeException('quality_report_missing',404);$record=$quality->report($site,(int)$id);$records[]=['page_label'=>$record['page_label'],'data'=>$record['data']];}
        $design=ReportDesign::defaults();$template=$this->input->get->getInt('template');
        if($template)$design=(new ReportTemplates($this->db,$this->user))->design($template);
        $bytes=match($format){'json'=>json_encode(['schema'=>1,'reports'=>$records],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'csv'=>QualityDocument::csv($records),'html'=>QualityDocument::html($records,$design),'pdf'=>ReportDocument::qualityPdf($records,$design)};
        $this->app->setHeader('Content-Type',['json'=>'application/json','csv'=>'text/csv; charset=utf-8','html'=>'text/html; charset=utf-8','pdf'=>'application/pdf'][$format],true);
        $this->app->setHeader('Content-Disposition','attachment; filename="nicode-calidad.'.$format.'"',true);
        $this->app->setHeader('X-Content-Type-Options','nosniff',true);$this->app->sendHeaders();echo $bytes;$this->app->close();
    }
}
