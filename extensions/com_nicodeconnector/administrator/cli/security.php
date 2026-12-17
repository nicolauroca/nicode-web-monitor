<?php
/** One independent file-security turn. Never callable over HTTP. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit(2);}$_SERVER['HTTP_HOST']='joomla.invalid';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',dirname(__DIR__,4));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
try{
    $c=Joomla\CMS\Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Joomla\CMS\Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodeconnector');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(Joomla\Database\DatabaseInterface::class);
    $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();$p=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);$r=(new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeSecurity($db,$p))->tick();
    echo json_encode(array_intersect_key($r,array_flip(['operation','status','checked','total','coverage','reason','review'])),JSON_THROW_ON_ERROR),"\n";
}catch(Throwable){fwrite(STDERR,"Nicode security worker unavailable. Review local scope, private storage, PHP CLI, permissions and existing results.\n");exit(2);}
