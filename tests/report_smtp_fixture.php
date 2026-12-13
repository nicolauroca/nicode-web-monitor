<?php
declare(strict_types=1);
/** Local SMTP sink and disposable Joomla only. No external recipients or persisted mail settings. */
if(($argv[2]??'')!=='--allow-disposable-writes'||!is_file($argv[1].'/.nwm-disposable-core'))exit(2);
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';
require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Joomla\Registry\Registry;
use Joomla\CMS\Mail\MailerFactoryInterface;use Joomla\CMS\Mail\MailerInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');Factory::$application=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application->createExtensionNamespaceMap();Factory::$application->bootComponent('com_nicodewebmonitor');Factory::$application->set('mailonline',true);
$db=$c->get(DatabaseInterface::class);if((int)$db->setQuery('SELECT @@port')->loadResult()!==3308)throw new RuntimeException('Disposable local database required');
$d=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
$schedules=new S\ReportSchedules($db,$admin);$registry=new S\SiteRegistry($db,new S\CredentialVault(Factory::$application->get('secret')),$admin);
if($d['action']==='setup'){
    if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_report_plans')->loadResult()!==0)throw new RuntimeException('Empty fixture report queue required');
    $site=$registry->add('SMTP report fixture','https://smtp-fixture.example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));
    (new S\Portfolio($db,$admin))->save($site,'SMTP report fixture','smtp-qa',[],'');
    $design=S\ReportDesign::defaults();$design['client']='Clínica de prueba SMTP';$design['title']='Informe entregado por TLS';
    $schedules->create('smtp-qa','qa@example.invalid',7,86400,true,'pdf',$design);$plan=(int)$schedules->recent()[0]['id'];
    $db->setQuery('UPDATE #__nwm_report_plans SET next_run='.(time()-1).' WHERE id='.$plan)->execute();echo json_encode(['site'=>$site,'plan'=>$plan]);exit;
}
$plan=$schedules->get((int)$d['plan']);if($plan['client']!=='smtp-qa'||$plan['recipient']!=='qa@example.invalid')throw new RuntimeException('Unknown fixture plan');
if($d['action']==='cleanup'){$db->setQuery('DELETE FROM #__nwm_report_plans WHERE id='.(int)$d['plan'])->execute();$registry->remove((int)$d['site']);echo '{"cleaned":true}';exit;}
if($d['action']==='due'){$db->setQuery('UPDATE #__nwm_report_plans SET next_run='.(time()-1).' WHERE id='.(int)$d['plan'])->execute();echo '{"due":true}';exit;}
if($d['action']!=='run'||!is_int($d['port'])||$d['port']<1024||$d['port']>65535||!is_file($d['ca']))throw new RuntimeException('Local SMTP fixture configuration required');
// Use Joomla's actual protected factory. Only this fixture process receives local SMTP settings/CA.
$configuration=$c->get('config');
foreach(['mailer'=>'smtp','smtphost'=>'localhost','smtpport'=>$d['port'],'smtpsecure'=>'ssl','smtpauth'=>0,'mailfrom'=>'monitor@example.invalid','fromname'=>'Nicode QA'] as $key=>$value)$configuration->set($key,$value);
ini_set('openssl.cafile',$d['ca']);
$first=$schedules->run();$again=$schedules->run();echo json_encode(['first'=>$first,'again'=>$again,'state'=>$schedules->get((int)$d['plan'])['last_state']]);
