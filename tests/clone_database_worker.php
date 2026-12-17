<?php
if(PHP_SAPI!=='cli'||($argv[2]??'')!=='--allow-disposable-writes'||!is_file($argv[1].'/.nwm-disposable-core'))exit(2);
require __DIR__.'/../tools/CloneDatabase.php';$p=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
if(($p['port']??0)!==3308||($p['host']??'')!=='127.0.0.1'||!preg_match('/^nwm_clone_round_[a-f0-9]{10}$/D',$p['database']??'')||!preg_match('/^nwmclone_[a-f0-9]{10}$/D',$p['user']??''))exit(2);
$path=realpath($p['path']);if(!$path||basename($path)!=='database.jsonl'||!preg_match('/^nwm-clone-round-[a-f0-9]{14}$/D',basename(dirname($path)))||!is_file(dirname($path).'/.nwm-clone-fixture'))exit(2);
try{$db=new mysqli($p['host'],$p['user'],$p['password'],$p['database'],$p['port']);if((int)$db->query('SELECT @@port')->fetch_row()[0]!==3308)exit(2);$r=Nicode\Maintenance\CloneDatabase::verify($db,$path,$p['sha256'],$p['operation'],$p['nonce']);echo json_encode($r),"\n";}catch(Throwable){fwrite(STDERR,"Disposable clone verification failed.\n");exit(1);}
