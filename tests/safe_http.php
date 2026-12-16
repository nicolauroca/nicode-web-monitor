<?php
require __DIR__.'/../tools/connection/PublicAddress.php';require __DIR__.'/../tools/connection/SafeHttp.php';
$d=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
try{
    $http=new Nicode\Connection\SafeHttp($d['ca']??null,$d['allow_private']??['127.0.0.1'],static fn()=>($d['resolved']??'127.0.0.1'),$d['ceiling']??30000);
    $r=$http->request($d['url'],$d['method']??'GET',$d['headers']??[],null,$d['max_bytes']??4096,$d['timeout']??3000,$d['redirects']??0,$d['sink']??null);
    echo json_encode(['ok'=>true,'status'=>$r['status'],'body'=>$r['body'],'bytes'=>$r['bytes'],'tls_expiry_known'=>$r['tls_expires_at']!==null]);
}catch(Throwable $e){echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);}
