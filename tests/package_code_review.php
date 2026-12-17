<?php
declare(strict_types=1);
require __DIR__.'/../tools/PackagePreflight.php';require __DIR__.'/../tools/PackageCodeReview.php';
use Nicode\Maintenance\PackageCodeReview as R;
$dir=sys_get_temp_dir().'/nwm-code-'.bin2hex(random_bytes(8));mkdir($dir,0700);$path=$dir.'/fixture.zip';$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function inspect(array $files){global $path;$z=new ZipArchive();if($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('fixture ZIP');foreach($files as $name=>$content)$z->addFromString($name,$content);$z->close();return R::inspect($path,hash_file('sha256',$path));}
function reject(Closure $f,$name){try{$f();}catch(Throwable){check(true,$name);return;}throw new RuntimeException($name);}
try{
 $a=inspect(['safe.php'=>'<?php /* eval($input); system("x"); */ echo "exec(x)"; class Example {function system(){}} $x->exec("x"); Example::system();']);check(R::eligible($a)&&!$a['findings'],'comments, strings, method names and declarations are not executable-call verdicts');
 check($a['review_hash']===R::inspect($path,hash_file('sha256',$path))['review_hash'],'same bytes and engine produce the same review hash');$changed=$a;$changed['code_files']++;check(!R::eligible($changed),'modified report cannot retain its approval fingerprint');
 $a=inspect(['installer.php'=>"<?php\n eval(\$_POST['code']);\n\\system('x'); unserialize(\$x); file_put_contents('x','y'); curl_exec(\$h);",'script.js'=>'eval(atob(x))','schema.sql'=>'DROP TABLE #__demo;']);$rules=array_column($a['findings'],'rule');foreach(['php-eval','process-execution','object-deserialization','filesystem-write','network-access','javascript-decoded-execution','destructive-schema-statement'] as $rule)check(in_array($rule,$rules,true),'indicator reports '.$rule);
 check($a['findings'][0]['line']===2&&R::eligible($a),'high-risk heuristic requires review but is not a malware verdict');
 $a=inspect(['image.png'=>'<?PHP eval($x);']);check(in_array('php-in-image',array_column($a['findings'],'rule'),true),'uppercase PHP inside image is reported');
 // Keep the antivirus test string in memory: host antivirus may quarantine a disk fixture.
 $eicar='X5O!P%@AP[4'.chr(92).'PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';check(R::eicar($eicar)&&!R::eicar('ordinary text'),'EICAR test signature is recognized without executing or saving it');$a=inspect(['safe.php'=>'<?php echo 1;']);$a['findings'][]=['file'=>'test.txt','rule'=>'EICAR-Test-File','severity'=>'critical','line'=>1,'occurrences'=>1];$a['review_hash']=R::fingerprint($a);check(!R::eligible($a),'a critical signature blocks approval without claiming a real infection');
 $a=inspect(['large.php'=>'<?php '.str_repeat(' ',524289)]);check(!$a['complete']&&!R::eligible($a)&&$a['limits'][0]['reason']==='file_size','oversized code is explicit incomplete coverage and blocks approval');
 $a=inspect(['tokens.php'=>'<?php '.str_repeat(';',100010)]);check(!$a['complete']&&$a['limits'][0]['reason']==='token_budget','pathological PHP token count is bounded');
 $child=$dir.'/child.zip';$z=new ZipArchive();$z->open($child,ZipArchive::CREATE);$z->addFromString('child.php','<?php eval($x);');$z->close();$a=inspect(['child.zip'=>file_get_contents($child)]);check($a['findings'][0]['file']==='child.zip!/child.php','child archive is inspected as data with a clear nested location');
 $a=inspect(['payload.phar'=>'opaque']);check(!R::eligible($a)&&$a['limits'][0]['reason']==='opaque_archive','opaque executable archive cannot silently count as inspected');
 $a=inspect(['short.php'=>'<? system($x);']);check(!R::eligible($a)&&$a['limits'][0]['reason']==='php_short_tags','configuration-dependent short PHP tags cannot be treated as completely analyzed');
 $a=inspect([str_repeat('a',301).'.php'=>'<?php echo 1;']);check(!R::eligible($a)&&$a['limits'][0]['reason']==='path_budget','unbounded report paths are rejected with explicit coverage');
 $files=[];for($i=0;$i<502;$i++)$files[$i.'.php']='<?php eval($x);';$a=inspect($files);check(count($a['findings'])===500&&!$a['complete'],'finding count and stored report are bounded');
 reject(fn()=>inspect(['../escape.php'=>'<?php echo 1;']),'unsafe archive paths rejected before code review');
 inspect(['test.php'=>'<?php file_put_contents('.var_export($dir.'/never-execute',true).',"bad");']);check(!file_exists($dir.'/never-execute'),'review never executes installer code');
 reject(fn()=>R::inspect($path,str_repeat('0',64)),'changed archive digest rejected');
 if(isset($argv[1])){$a=R::inspect($argv[1],hash_file('sha256',$argv[1]));check($a['complete']&&R::eligible($a),'actual Nicode package fits the supported review budgets');}
 echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
}finally{foreach([$path,$dir.'/child.zip'] as $p)if(is_file($p))unlink($p);rmdir($dir);}
