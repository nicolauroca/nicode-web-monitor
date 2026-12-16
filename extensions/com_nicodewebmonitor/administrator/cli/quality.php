<?php
/** Hosting cron: one bounded audit step. No browser process, shell command or arbitrary target argument. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit(2);}
$_SERVER['HTTP_HOST']='joomla.invalid';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',dirname(__DIR__,4));
require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
try{
    $c=Joomla\CMS\Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Joomla\CMS\Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');
    $db=$c->get(Joomla\Database\DatabaseInterface::class);$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));
    $result=(new Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityWorker($db,$vault))->tick();Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityRunner::record($db,$result['state']);echo json_encode($result,JSON_THROW_ON_ERROR),"\n";
}catch(Throwable){fwrite(STDERR,"Nicode quality worker unavailable. Review the Central installation, cron, provider configuration and current job.\n");exit(2);}
