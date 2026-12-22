<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Component\NicodeWebMonitor\Site\Dispatcher;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\PairingService;

final class Dispatcher extends \Joomla\CMS\Dispatcher\ComponentDispatcher
{
    public function dispatch()
    {
        $status=400; $response=['ok'=>false,'error'=>'connection_failed'];$retryAfter=0;
        $task=$this->input->getCmd('task', '');
        if($task==='api'){
            $raw=file_get_contents('php://input',false,null,0,16385);
            [$status,$response]=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ApiEndpoint(Factory::getContainer()->get(DatabaseInterface::class),$this->app->get('secret')))->handle($_SERVER,$_GET,$raw===false?'':$raw);
            http_response_code($status);$this->app->setHeader('Content-Type','application/json; charset=utf-8',true);$this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);$this->app->setHeader('X-Content-Type-Options','nosniff',true);
            if($status===401)$this->app->setHeader('WWW-Authenticate','Bearer realm="Nicode Web Monitor API"',true);if($status===405)$this->app->setHeader('Allow','GET, POST',true);if($status===429)$this->app->setHeader('Retry-After',(string)$response['retry_after'],true);
            $this->app->sendHeaders();echo json_encode($response,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);$this->app->close();return;
        }
        if($task==='deployment.artifact'){
            $db=Factory::getContainer()->get(DatabaseInterface::class);$status=403;
            try{
                $limit=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\RequestBudget($db,'central',$this->app->get('secret')))->consume('artifact',(string)($_SERVER['REMOTE_ADDR']??''));
                if(!$limit['ok']){$status=429;throw new \RuntimeException();}
                $download=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ArtifactStore($db,$this->app->get('secret')))->download($_SERVER,$_GET);
                $this->app->setHeader('Content-Type','application/zip',true);$this->app->setHeader('Content-Disposition','attachment; filename="approved-package.zip"',true);$this->app->setHeader('Content-Length',(string)$download['bytes'],true);$this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('X-Content-Type-Options','nosniff',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);$this->app->sendHeaders();
                try{fpassthru($download['file']);}finally{fclose($download['file']);}$this->app->close();return;
            }catch(\Throwable){}
            http_response_code($status);$this->app->setHeader('Content-Type','application/json',true);$this->app->setHeader('Cache-Control','no-store, private',true);$this->app->sendHeaders();echo '{"ok":false}';$this->app->close();return;
        }
        if($task==='health'){
            $db=Factory::getContainer()->get(DatabaseInterface::class);$status=503;$response=['ok'=>false];
            try{
                $budget=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\RequestBudget($db,'central',$this->app->get('secret')))->consume('health',(string)($_SERVER['REMOTE_ADDR']??''));
                if(!$budget['ok']){$status=429;$this->app->setHeader('Retry-After',(string)$budget['retry_after'],true);}
                else [$status,$response]=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CentralHealth($db))->read($_SERVER,$_GET);
            }catch(\Throwable){}
            http_response_code($status);$this->app->setHeader('Content-Type','application/json; charset=utf-8',true);$this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('X-Content-Type-Options','nosniff',true);$this->app->sendHeaders();echo json_encode($response,JSON_THROW_ON_ERROR);$this->app->close();return;
        }
        if (!in_array($task,['connection.claim','capability.claim'],true)) { $status=404; }
        elseif (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) { $status=403; }
        elseif ($this->input->getMethod()!=='POST') { $status=405; $this->app->setHeader('Allow','POST',true); }
        else {
            try {
                if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json') throw new \RuntimeException();
                try{
                    $budget=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\RequestBudget(
                        Factory::getContainer()->get(DatabaseInterface::class),'central',$this->app->get('secret')))
                        ->consume('pairing',(string)($_SERVER['REMOTE_ADDR']??''));
                }catch(\Throwable){throw new \RuntimeException('security_unavailable');}
                if(!$budget['ok']){$retryAfter=$budget['retry_after'];throw new \RuntimeException('rate_limited');}
                $raw=file_get_contents('php://input',false,null,0,4097);
                if ($raw===false || strlen($raw)>4096) throw new \RuntimeException();
                $payload=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
                if (!is_array($payload)) throw new \RuntimeException();
                if($task==='capability.claim'){
                    if(count($payload)!==4||!preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)($_SERVER['HTTP_AUTHORIZATION']??''),$m))throw new \RuntimeException('grant_denied');
                    $response=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CapabilityGrants(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret'))))->claim($payload,$m[1]);
                }else $response=(new PairingService(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret'))))->claim($payload);
                $status=200;
            } catch (\Throwable $e) {
                $response['error']=in_array($e->getMessage(),['code_unavailable','verification_failed','rate_limited','security_unavailable'],true) ? $e->getMessage() : 'connection_failed';
                if($response['error']==='rate_limited')$status=429;
                elseif($response['error']==='security_unavailable')$status=503;
            }
        }
        $this->app->setHeader('Status',(string)$status,true);
        http_response_code($status);
        $this->app->setHeader('Content-Type','application/json; charset=utf-8',true);
        $this->app->setHeader('Cache-Control','no-store, private',true);
        $this->app->setHeader('Referrer-Policy','no-referrer',true);
        $this->app->setHeader('X-Content-Type-Options','nosniff',true);
        if($retryAfter>0)$this->app->setHeader('Retry-After',(string)$retryAfter,true);
        $this->app->sendHeaders();
        echo json_encode($response,JSON_THROW_ON_ERROR); $this->app->close();
    }
}
