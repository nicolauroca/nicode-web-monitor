<?php
namespace Joomla\CMS\HTML { final class HTMLHelper {public static function _($key){return '<input type="hidden" name="test_native_csrf" value="1">';}} }
namespace {
define('_JEXEC',1);
require __DIR__.'/../tools/UpdateReview.php';
require __DIR__.'/../extensions/plg_console_nicodewebmonitor/src/Inventory/InventorySchema.php';
class_alias(\Nicode\Plugin\Console\NicodeWebMonitor\Inventory\InventorySchema::class, 'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service\\InventorySchema');
require __DIR__.'/../extensions/com_nicodewebmonitor/administrator/src/Service/UpdateCatalog.php';
$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new \RuntimeException($label);$checks[]=$label;}
function render(array $overrides=[]): string {
    $template=__DIR__.'/../extensions/com_nicodewebmonitor/administrator/tmpl/';
    require $template.'ui.php';
    $canUpdate=true;$canCoreUpdate=false;$canDispatch=true;$maintenanceCredentialStored=true;
    $user=new class {public function authorise(...$a){return true;}};
    $selectedSite=['id'=>1,'site_id'=>'site-fixture','label'=>'Site <img src=x onerror=alert(1)>'];
    $maintenanceUrl=static fn($tool)=>'index.php?option=com_nicodewebmonitor&site=1&section=maintenance&tool='.$tool;
    $siteLink=static fn($section)=>'index.php?option=com_nicodewebmonitor&site=1&section='.$section;
    $maintenanceHelp=static fn($title,$body)=>'<details class="nwm-inline-help"><summary>'.htmlspecialchars($title).'</summary>'.htmlspecialchars($body).'</details>';
    $viewOperation='';$viewOffer=0;$viewUpdateStage='';$updateOperations=[];$availablePreparations=[];$updateSearch='';$updatePage=1;
    $date=gmdate('Y-m-d\TH:i:s\Z');$items=[];
    for($i=1;$i<=57;$i++)$items[]=['extension_id'=>$i,'name'=>'Item '.str_pad((string)$i,2,'0',STR_PAD_LEFT),'type'=>'plugin','element'=>'example'.$i,'current_version'=>'1.0','version'=>'1.1'];
    $updateObservation=['ok'=>true,'received_at'=>$date,'inventory'=>['collected_at'=>$date,'sections'=>['updates'=>['status'=>'available',
        'data'=>['items'=>$items,'enabled_sources'=>2,'oldest_checked_at'=>$date,'truncated'=>false]]]]];
    extract($overrides,EXTR_OVERWRITE);
    ob_start();require $template.'maintenance-extensions.php';return ob_get_clean();
}
$html=render();
check(substr_count($html,'Revisar oferta</a>')===25 && str_contains($html,'1–25 de 57'),'offer list has 25 rows and total count');
check(!str_contains($html,'value="updateExecute"') && !str_contains($html,'value="updateEnroll"'),'catalog does not accumulate execution or credential forms');
$html=render(['updatePage'=>2]);
check(substr_count($html,'Revisar oferta</a>')===25 && str_contains($html,'26–50 de 57'),'second page is bounded');
$html=render(['updateSearch'=>'Item 57']);
check(substr_count($html,'Revisar oferta</a>')===1 && str_contains($html,'Item 57'),'search includes items beyond the first page');
$html=render(['updateSearch'=>'<img src=x onerror=alert(1)>']);
check(!str_contains($html,'<img') && str_contains($html,'&lt;img') && str_contains($html,'No hay ofertas que coincidan'),'search input is escaped and empty match is explicit');
$html=render(['viewOffer'=>1]);
check(!str_contains($html,'nwm-update-table') && str_contains($html,'Instalada') && str_contains($html,'Ofrecida'),'offer detail replaces the list');
$html=render(['viewOffer'=>999]);check(str_contains($html,'Oferta no disponible') && !str_contains($html,'value="updateExecute"'),'unknown offer has a safe parent link without actions');
$html=render(['viewOperation'=>'unknown-operation']);check(str_contains($html,'Operación no disponible'),'unknown operation does not open another operation');
$review=\Nicode\Maintenance\UpdateReview::project(['identity'=>['type'=>'plugin','element'=>'example1','folder'=>'system','client_id'=>0],
    'expires_at'=>time()+600,'plan'=>['extension_id'=>1,'from'=>'1.0','to'=>'1.1','package_sha256'=>str_repeat('a',64)]],str_repeat('b',64),true,true);
$op=['operation'=>'prepared-example','site'=>1,'updated_at'=>time(),'history'=>[],'protection'=>['snapshot'=>['policy'=>['backup_mode'=>'manual','page_checks'=>false]],'pre_ready'=>true,'pre_state'=>'ready','post_state'=>'verification_required','approval_hash'=>str_repeat('c',64),'backup_operation'=>'']]+$review;
$html=render(['viewOperation'=>$op['operation'],'updateOperations'=>[$op]]);
check(str_contains($html,'value="updateExecute"') && str_contains($html,'name="review_hash" value="'.str_repeat('c',64).'"'),'execution is bound to the displayed review');
check(str_contains($html,'name="confirmed" value="1" required') && !str_contains($html,'checked'),'fresh confirmation is required');
check(str_contains($html,'no prueba una restauración') && str_contains($html,'puede dejar cambios parciales'),'recovery limits and installation risk are visible');
check(!str_contains($html,'<img') && str_contains($html,'Site &lt;img'),'site name is escaped in the confirmation');
foreach(['offline','maintenance_available','expired','uncertain','local','credential','protection'] as $case){
    $bad=$op;$extra=[];
    if(in_array($case,['offline','maintenance_available'],true))$bad['review'][$case]=false;
    elseif($case==='expired')$bad['review']['expires_at']=time()-1;
    elseif($case==='uncertain')$bad['status']='uncertain';
    elseif($case==='local')$extra['canDispatch']=false;
    elseif($case==='protection')$bad['protection']['pre_ready']=false;
    else $extra['maintenanceCredentialStored']=false;
    $html=render(['viewOperation'=>$bad['operation'],'updateOperations'=>[$bad]]+$extra);
    check(!str_contains($html,'value="updateExecute"'),$case.' has no execution form');
}
$html=render(['viewUpdateStage'=>'access']);check(!str_contains($html,'name="update_credential"') && str_contains($html,'section=connection') && !str_contains($html,'Revisar oferta</a>'),'authorization has its own page');
$expired=$op;$expired['protection']['pre_ready']=false;$expired['protection']['pre_state']='preparation_expired';
$html=render(['viewOperation'=>$expired['operation'],'updateOperations'=>[$expired]]);
check(!str_contains($html,'value="protectionBefore"') && str_contains($html,'Prepara o revisa una operación vigente'),'expired preparation cannot offer backup progress that the server must refuse');
$html=render(['viewUpdateStage'=>'not-a-page']);check(str_contains($html,'Sección no disponible'),'invalid subpage has a clear outcome');
$session=['site_id'=>'site-fixture','read_at'=>time(),'items'=>[['operation'=>'prepared-example']+$review],'truncated'=>false];
$html=render(['viewUpdateStage'=>'prepared','availablePreparations'=>$session]);
check(str_contains($html,'value="updateSelect"') && !str_contains($html,'name="operation" pattern='),'candidate selection uses hidden references rather than asking users to type IDs');
$html=render(['viewUpdateStage'=>'prepared','availablePreparations'=>$session,'canDispatch'=>false]);
check(!str_contains($html,'value="updateSelect"') && !str_contains($html,'value="updateDiscover"'),'self-monitoring never shows remote maintenance actions');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE)."\n";
}
