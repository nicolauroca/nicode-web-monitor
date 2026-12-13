<?php
declare(strict_types=1);
namespace Dompdf { class Dompdf { public function __construct(){throw new \RuntimeException('Foreign renderer must never be used');} } }
namespace {
define('_JEXEC',1);
use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
foreach(['ReportDesign','ReportDocument','ReportExports','Reports'] as $name)require __DIR__.'/../extensions/com_nicodewebmonitor/administrator/src/Service/'.$name.'.php';
$checks=[];
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,string $label):void{try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$design=S\ReportDesign::defaults();check(S\ReportDesign::clean($design)===$design,'default design has a stable, complete contract');
$bad=$design;$bad['isRemoteEnabled']=true;rejects(fn()=>S\ReportDesign::clean($bad),'renderer configuration cannot come from a design');
foreach(['accent'=>'url(https://example.invalid/x)','layout'=>'<script>','title'=>str_repeat('x',161),'organization'=>"x\r\nY",'client'=>"\xff"] as $key=>$value){$bad=$design;$bad[$key]=$value;rejects(fn()=>S\ReportDesign::clean($bad),'invalid '.$key.' is rejected');}
foreach([[],['versions','versions'],['private'],[['versions']]] as $sections){$bad=$design;$bad['sections']=$sections;rejects(fn()=>S\ReportDesign::clean($bad),'invalid block selection is rejected');}
$bad=$design;$bad['logo']='https://example.invalid/logo.png';rejects(fn()=>S\ReportDesign::clean($bad),'logo cannot initiate a remote request');
rejects(fn()=>S\ReportDesign::logo('<svg xmlns="http://www.w3.org/2000/svg"/>'),'user SVG is not an allowed logo');
rejects(fn()=>S\ReportDesign::logo(str_repeat('x',262145)),'logo byte budget is enforced before image processing');
$bitmap=imagecreatetruecolor(2,2);ob_start();imagepng($bitmap);$png=ob_get_clean();unset($bitmap);
$design['logo']=S\ReportDesign::logo($png);check(str_starts_with($design['logo'],'data:image/png;base64,'),'validated PNG is embedded without a URL');
$bad=$design;$bad['logo']=str_replace('image/png','image/jpeg',$bad['logo']);rejects(fn()=>S\ReportDesign::clean($bad),'declared logo MIME must match its actual bytes');
$report=S\ReportDesign::sample();$report['site']='<script>alert(1)</script>';$report['credential']='never-export-this';
$design['intro']='<img src="file:///configuration.php">';$design['sections']=['updates','versions'];
$html=S\ReportDocument::html([$report],$design);
check(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'site names are plain escaped text');
check(!str_contains($html,'src="file:')&&str_contains($html,'&lt;img'),'design text cannot become a resource reference');
check(!str_contains($html,'never-export-this'),'unknown inventory fields and credentials are excluded');
check(!str_contains($html,'Cobertura pública (%)')&&strpos($html,'Actualizaciones pendientes')<strpos($html,'Versiones observadas'),'chosen sections control inclusion and order');
check(str_contains($html,'Content-Security-Policy')&&!str_contains($html,'@import'),'standalone HTML is offline and restricts active content');
$csv=S\ReportExports::render([array_replace($report,['site'=>'=HYPERLINK("bad")'])],'csv',$design);
check(str_starts_with($csv,"\xEF\xBB\xBF")&&str_contains($csv,"'=HYPERLINK"),'CSV escapes spreadsheet formulas and preserves UTF-8');
check(!str_contains($csv,'coverage_percent'),'CSV follows the selected report blocks');
rejects(fn()=>S\ReportExports::render([$report],'php',$design),'unsupported format cannot select executable output');
rejects(fn()=>S\ReportDocument::html([],$design),'empty report is not presented as success');
rejects(fn()=>S\ReportDocument::html(array_fill(0,101,$report),$design),'portfolio bound is enforced before rendering');
$design['logo']='';$design['intro']='Informe de mantenimiento';$design['client']='Clínica Cardiovascular';
$bytes=S\ReportDocument::pdf([S\ReportDesign::sample()],$design);
check(str_starts_with($bytes,'%PDF-')&&str_ends_with(trim($bytes),'%%EOF'),'native renderer returns a complete PDF');
check(!class_exists('Nicode\\WebMonitor\\PdfVendor\\Dompdf\\..\\..\\configuration',true),'isolated loader refuses traversal-like class names');
check(class_exists('Nicode\\WebMonitor\\PdfVendor\\Dompdf\\Dompdf',false),'PDF runtime is isolated from a foreign Dompdf installation');
check(S\ReportDesign::hash($design)===S\ReportDesign::hash(json_decode(json_encode($design),true)),'approved design fingerprint survives JSON storage');
$runtime=__DIR__.'/../extensions/com_nicodewebmonitor/administrator/pdf';$manifest=json_decode(file_get_contents($runtime.'/provenance.json'),true,512,JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $name=>$digest)check(hash_equals($digest,hash_file('sha256',$runtime.'/'.$name)),'runtime provenance: '.$name);
if(isset($argv[1])){if(file_exists($argv[1]))throw new RuntimeException('Fresh private output required');file_put_contents($argv[1],$bytes);}
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE),"\n";
}
