<?php
declare(strict_types=1);
require __DIR__.'/../tools/CoreIntegrity.php';
use Nicode\Maintenance\CoreIntegrity as C;
$dir=sys_get_temp_dir().'/nwm-integrity-test-'.bin2hex(random_bytes(12));mkdir($dir,0700);$checks=[];
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function denied(Closure $f,string $label):void{try{$f();}catch(Throwable){check(true,$label);return;}check(false,$label);}
function archive(array $extra=[]):array{
 global $dir;$path=$dir.'/'.bin2hex(random_bytes(8)).'.zip';$z=new ZipArchive();$z->open($path,ZipArchive::CREATE|ZipArchive::EXCL);
 foreach(['index.php'=>'<?php // core','administrator/index.php'=>'<?php // admin','libraries/src/Version.php'=>'<?php // 6.2.1','administrator/manifests/files/joomla.xml'=>'<extension><version>6.2.1</version></extension>','installation/index.php'=>'not installed','configuration.php'=>'private',...$extra] as $name=>$content)$z->addFromString($name,$content);
 $z->close();return [$path,['version'=>'6.2.1','url'=>'https://github.com/joomla/joomla-cms/releases/download/6.2.1/Joomla_6.2.1-Stable-Full_Package.zip','sha256'=>hash_file('sha256',$path),'bytes'=>filesize($path)]];
}
try{
 foreach(['index.php','administrator/index.php','media/vendor/a font.txt','.htaccess'] as $p)check(C::path($p),'canonical path '.$p);
 foreach(['../private','a/../b','/etc/passwd','C:/secret','a\\b','a//b','a/.','a. ','a:secret',"a\0b"] as $p)check(!C::path($p),'unsafe path refused');
 denied(fn()=>C::version('6.2.1-dev'),'unstable reference version refused');
 [$zip,$source]=archive();$release=['tag_name'=>'6.2.1','draft'=>false,'prerelease'=>false,'assets'=>[['name'=>'Joomla_6.2.1-Stable-Full_Package.zip','browser_download_url'=>$source['url'],'size'=>$source['bytes'],'digest'=>'sha256:'.$source['sha256']]]];
 check(C::source('6.2.1',$release)===$source,'exact official release asset and SHA256');
 foreach(['draft','prerelease'] as $key){$bad=$release;$bad[$key]=true;denied(fn()=>C::source('6.2.1',$bad),'unpublished reference denied');}
 $bad=$release;$bad['assets'][0]['digest']='md5:'.str_repeat('a',32);denied(fn()=>C::source('6.2.1',$bad),'no weak checksum fallback');
 $bad=$release;$bad['assets'][0]['browser_download_url']='https://example.com/archive.zip';denied(fn()=>C::source('6.2.1',$bad),'arbitrary reference URL denied');
 $ref=C::reference($zip,$source);check(count($ref['files'])===4&&!isset($ref['files']['configuration.php']),'mutable and installation files excluded');
 denied(fn()=>C::reference($zip,array_replace($source,['sha256'=>str_repeat('0',64)])),'tampered archive refused');
 foreach(['../escape','Index.php','a\\b'] as $bad){[$evil,$s]=archive([$bad=>'x']);denied(fn()=>C::reference($evil,$s),'hostile archive path/collision denied');}
 [$evil,$s]=archive(['link'=>'/private']);$z=new ZipArchive();$z->open($evil);$z->setExternalAttributesName('link',ZipArchive::OPSYS_UNIX,0120777<<16);$z->close();$s['bytes']=filesize($evil);$s['sha256']=hash_file('sha256',$evil);denied(fn()=>C::reference($evil,$s),'archive symlink denied');
 mkdir($dir.'/root');file_put_contents($dir.'/root/index.php','<?php // core');$expected=$ref['files']['index.php'];check(C::observe($dir.'/root','index.php',$expected)==='matched','exact core bytes match');
 file_put_contents($dir.'/root/index.php',"<?php // core\r\n");check(C::observe($dir.'/root','index.php',$expected)==='modified','line ending changes remain visible');
 unlink($dir.'/root/index.php');check(C::observe($dir.'/root','index.php',$expected)==='missing','missing core reported');mkdir($dir.'/root/index.php');check(C::observe($dir.'/root','index.php',$expected)==='unreadable','directory is not a matching file');rmdir($dir.'/root/index.php');
 file_put_contents($dir.'/root/index.php',str_repeat('x',16777217));check(C::observe($dir.'/root','index.php',$expected)==='unreadable','oversized local file never read without bound');
 denied(fn()=>C::observe($dir.'/root','../private',$expected),'scanner cannot request private path');
 $r=['operation'=>'integrity-'.str_repeat('a',32),'status'=>'complete','version'=>'6.2.1','created_at'=>1,'completed_at'=>2,'checked'=>1,'total'=>1,'counts'=>array_replace(array_fill_keys(['matched',...C::TYPES],0),['matched'=>1]),'findings'=>[],'source'=>$source,'reason'=>''];
 check(C::receipt($r,$r['operation'])['status']==='complete','exact completed observation validates');
 $bad=$r;$bad['checked']=0;denied(fn()=>C::receipt($bad,$bad['operation']),'incomplete coverage cannot claim completion');
 $bad=$r;$bad['source']['url']='https://attacker.invalid';denied(fn()=>C::receipt($bad,$bad['operation']),'foreign provenance refused');
 $bad=$r;$bad['findings']=[['path'=>'../private','type'=>'modified']];denied(fn()=>C::receipt($bad,$bad['operation']),'receipt cannot leak arbitrary paths');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_THROW_ON_ERROR),"\n";
}finally{
 // Only files created under this unique temporary fixture directory.
 foreach(glob($dir.'/*.zip') as $f)unlink($f);if(is_file($dir.'/root/index.php'))unlink($dir.'/root/index.php');if(is_dir($dir.'/root'))rmdir($dir.'/root');rmdir($dir);
}
