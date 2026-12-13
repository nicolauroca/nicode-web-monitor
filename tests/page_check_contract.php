<?php
require __DIR__.'/../extensions/com_nicodewebmonitor/administrator/src/Service/PageCheckContract.php';
use Nicode\Component\NicodeWebMonitor\Administrator\Service\PageCheckContract as C;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$base=['label'=>'Portada','path'=>'/','marker'=>'Producto listo','maximum_ms'=>5000,'interval_seconds'=>900,'enabled'=>true];
foreach(['https://other.invalid/','//other.invalid/','/../admin','/%2e%2e/admin','/%252e%252e/admin','/a%2fb/../admin','/a?x=1','/a#x','/administrator','/ADMINISTRATOR/index.php','/api/index.php','/configuration.php','/a\\b',"/a\r\nX-Test: 1",'/foo//bar','/foo;command=1','/foo%00bar'] as $path)rejects(fn()=>C::definition([...$base,'path'=>$path]),'unsafe origin/path rejected: '.json_encode($path));
check(C::definition([...$base,'path'=>'/niños'])['path']==='/ni%C3%B1os','Unicode path is canonical and origin-relative');check(C::definition([...$base,'path'=>'/index.php/contacto'])['path']==='/index.php/contacto','Joomla index path-info is supported without query parameters');
$reply=['status'=>200,'duration_ms'=>100,'headers'=>['content-type'=>'text/html; charset=UTF-8'],'body'=>'<html><body><h1>Producto listo</h1></body></html>'];
check(C::evaluate($base,$reply)['state']==='passed','matching public HTML passes');
foreach(['<script>Producto listo</script>','<style>Producto listo</style>','<head><title>Producto listo</title></head>','<div hidden>Producto listo</div>','<div aria-hidden="true">Producto listo</div>','<template>Producto listo</template>','<!-- Producto listo -->'] as $html)check(C::evaluate($base,[...$reply,'body'=>$html])['state']==='failed','inert or explicitly hidden text cannot satisfy marker');
check(C::evaluate($base,[...$reply,'status'=>503])['detail']==='http_status','offline HTTP response cannot pass');check(C::evaluate($base,[...$reply,'status'=>302])['state']==='failed','redirect is not an implicit success');check(C::evaluate($base,[...$reply,'duration_ms'=>5001])['detail']==='slow_response','slow successful response fails criterion');
check(C::evaluate($base,[...$reply,'headers'=>['content-type'=>'application/json']])['detail']==='html_required','marker matching is limited to HTML');check(C::evaluate($base,[...$reply,'body'=>str_repeat('x',524289)])['state']==='unknown','oversized bodies are not evaluated');check(C::evaluate([...$base,'marker'=>''],$reply)['detail']==='http_ok','status-only checks identify their reduced scope');
check(C::evaluate([...$base,'marker'=>'Información válida'],[...$reply,'body'=>'<p>Información&nbsp; válida</p>'])['state']==='passed','UTF-8 entities and whitespace are normalized');
rejects(fn()=>C::definition([...$base,'method'=>'POST']),'caller cannot choose an unsafe method');rejects(fn()=>C::definition([...$base,'maximum_ms'=>50000]),'excessive timeout rejected');rejects(fn()=>C::definition([...$base,'interval_seconds'=>1]),'unbounded scheduling rejected');
echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
