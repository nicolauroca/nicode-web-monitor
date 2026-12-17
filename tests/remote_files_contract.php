<?php
require __DIR__.'/../tools/RemoteFiles.php';
use Nicode\Maintenance\RemoteFiles as F;
$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
foreach(['../x.css','a/../x.css','/x.css','a//x.css','a\\x.css','a/%2e.css','a/.env','a/CON.css','a/x.css.','a /x.css',"a/x\0.css",'vendor/x.css','configuration.php','templateDetails.xml','media/nicode/x.css'] as $path)reject(fn()=>F::path($path),'reject protected/ambiguous path '.json_encode($path));
foreach(['administrator/templates/custom','templates/cassiopeia','media/com_content','media/joomla','templates/custom/nested','media/system'] as $root)reject(fn()=>F::root($root),'reject protected root '.$root);
check(F::path('html/com_content/article/default.php')==='html/com_content/article/default.php','template override paths are supported');
check(F::root('templates/customer')==='templates/customer'&&F::root('media/customer-assets')==='media/customer-assets','own template/media roots accepted');
check(F::root('templates/cassiopeia_customer')==='templates/cassiopeia_customer','custom child templates remain eligible independently of the official parent');
foreach(['media/layouts','media/legacy','media/mailto','media/editors'] as $root)reject(fn()=>F::root($root),'official media root remains protected '.$root);
reject(fn()=>F::extension('index.php',false),'PHP requires independent local inclusion');
foreach(['x.phar','x.exe','x.ini','x.zip','x.svg','x.jpg'] as $file)reject(fn()=>F::extension($file,true),'fixed text types only '.$file);
reject(fn()=>F::text(str_repeat('a',F::MAX_BYTES+1),'css'),'oversized editor input rejected');
reject(fn()=>F::text("x\0y",'txt'),'binary input rejected');reject(fn()=>F::text("\xff",'txt'),'invalid UTF-8 rejected');
reject(fn()=>F::text('{oops','json'),'invalid JSON rejected');reject(fn()=>F::text('<root>','xml'),'invalid XML rejected');reject(fn()=>F::text('<!DOCTYPE a [<!ENTITY x SYSTEM "file:///x">]><a>&x;</a>','xml'),'XML entities rejected without loading external data');
reject(fn()=>F::text('<?php function () {','php'),'invalid PHP rejected');
$code='<?php file_put_contents("'.str_replace('\\','/',sys_get_temp_dir()).'/never-run-'.bin2hex(random_bytes(8)).'", "bad");';check(F::text($code,'php')===$code,'PHP source parses without execution');
check(F::text("a\r\nb\r\n",'txt')==="a\r\nb\r\n",'exact bytes and CRLF preserved by contract');
$diff=F::diff("a\nb\nc","a\nx\nc");check($diff['start']===2&&$diff['removed']===['b']&&$diff['added']===['x'],'review limits unchanged prefix/suffix');check(F::diff("a\r\nb","a\nb")['newline_only'],'line-ending-only changes identified');
$p=['root'=>'templates/customer','path'=>'index.php','before'=>'<?php echo 1;','after'=>'<?php echo 2;','before_hash'=>hash('sha256','<?php echo 1;'),'after_hash'=>hash('sha256','<?php echo 2;'),'intent'=>'edit','restores'=>''];F::receiptPlan($p);check(true,'receipt is bound to exact source bytes');reject(fn()=>F::receiptPlan(array_replace($p,['after'=>'<?php echo 3;'])),'forged after text cannot inherit approved digest');reject(fn()=>F::receiptPlan($p+['execute'=>'anything']),'receipt cannot add arbitrary effects');
$root=sys_get_temp_dir().'/nwm-file-contract-'.bin2hex(random_bytes(8));mkdir($root,0700);mkdir($root.'/templates');mkdir($root.'/templates/customer');$file=$root.'/templates/customer/style.css';file_put_contents($file,'body{}');
try{check(F::read($root,'templates/customer/style.css')['text']==='body{}','bounded safe file read observes real contents');reject(fn()=>F::read($root,'templates/customer/Style.css'),'exact filename spelling required on every platform');if(function_exists('link')&&@link($file,$root.'/templates/customer/copy.css')){reject(fn()=>F::read($root,'templates/customer/copy.css'),'hardlinked files rejected');unlink($root.'/templates/customer/copy.css');}if(function_exists('symlink')&&@symlink($file,$root.'/templates/customer/linked.css')){reject(fn()=>F::read($root,'templates/customer/linked.css'),'symbolic file links rejected');unlink($root.'/templates/customer/linked.css');}}
finally{unlink($file);rmdir($root.'/templates/customer');rmdir($root.'/templates');rmdir($root);}
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
