<?php
/** Metadata and disposable dedicated DB grants only. Never accept a real site's credentials from HTTP. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
require __DIR__.'/../tools/CloneDatabaseContract.php';use Nicode\Maintenance\CloneDatabaseContract as D;
$root=realpath($argv[1]);if(!$root||!is_file($root.'/.nwm-disposable-core'))exit(2);require $root.'/configuration.php';$config=new JConfig();$parts=explode(':',$config->host);mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
try{$db=new mysqli($parts[0],$config->user,$config->password,$config->db,(int)($parts[1]??3306));$db->set_charset('utf8mb4');if((int)$db->query('SELECT @@port')->fetch_row()[0]!==3308)exit(2);}catch(Throwable){throw new RuntimeException('Disposable local database unavailable');}
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$database='nwm_clone_scope_'.bin2hex(random_bytes(5));$username='nwmclone_'.bin2hex(random_bytes(5));$password=bin2hex(random_bytes(24));$createdDb=$createdUser=false;$target=null;
try{
 $count=0;foreach($db->query('SHOW FULL TABLES')->fetch_all(MYSQLI_NUM) as [$table,$type]){
  if($type!=='BASE TABLE'||!str_starts_with($table,$config->dbprefix)||str_starts_with($table,$config->dbprefix.'nwm_'))continue;
  $schema=$db->query('SHOW CREATE TABLE `'.$table.'`')->fetch_row()[1];try{D::schema($table,$config->dbprefix,$schema);}catch(Throwable){throw new RuntimeException('Schema contract rejected native Joomla table '.$table);}$count++;
 }check($count>50,'native Joomla base schemas satisfy the closed DDL contract: '.$count.' tables');
 try{
  $db->query('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$createdDb=true;
  $db->query("CREATE USER '".$username."'@'127.0.0.1' IDENTIFIED BY '".$password."'");$createdUser=true;
  $pattern=str_replace('_','\\_',$database);$db->query('GRANT ALL PRIVILEGES ON `'.$pattern.'`.* TO \''.$username."'@'127.0.0.1'");
  $target=new mysqli('127.0.0.1',$username,$password,$database,3308);$target->set_charset('utf8mb4');
 }catch(Throwable){throw new RuntimeException('Cannot prepare disposable isolated-account fixture');}
 $grants=array_column($target->query('SHOW GRANTS FOR CURRENT_USER()')->fetch_all(MYSQLI_NUM),0);check(D::grants($database,$grants)['restricted'],'native server proves exact escaped database privileges');check($target->query('SHOW TABLES')->num_rows===0,'new dedicated database is actually empty');
 $rootGrants=array_column($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetch_all(MYSQLI_NUM),0);reject(fn()=>D::grants($database,$rootGrants),'broad root account cannot be accepted for a clone slot');
 $otherPattern=str_replace('_','\\_',$config->db);$db->query('GRANT SELECT ON `'.$otherPattern.'`.* TO \''.$username."'@'127.0.0.1'");$grants=array_column($target->query('SHOW GRANTS FOR CURRENT_USER()')->fetch_all(MYSQLI_NUM),0);reject(fn()=>D::grants($database,$grants),'later permission expansion to another database invalidates scope proof');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
}finally{
 if($target)$target->close();if($createdUser)$db->query("DROP USER '".$username."'@'127.0.0.1'");if($createdDb)$db->query('DROP DATABASE `'.$database.'`');$db->close();sodium_memzero($password);
}
