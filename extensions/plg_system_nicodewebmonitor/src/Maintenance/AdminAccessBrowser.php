<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\HTML\HTMLHelper;use Joomla\CMS\Session\Session;use Joomla\Database\DatabaseInterface;

/** Top-level HTTPS GET keeps SameSite cookies. Secret travels in a fragment, then in a same-origin CSRF protected POST. */
final class AdminAccessBrowser
{
 public function __construct(private DatabaseInterface $db,private object $app){}
 public function run():void{
  $service=new NativeAdminAccess($this->db,$this->app->get('secret'));$input=$this->app->getInput();$op=$input->get->getString('operation','');$message='';$canEnter=true;
  try{
   AdminAccess::operation($op);if(!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true))throw new \RuntimeException('https_required');$budget=(new \Nicode\Plugin\System\NicodeWebMonitor\Transport\RequestBudget($this->db,'connector',$this->app->get('secret')))->consume('maintenance',(string)($_SERVER['REMOTE_ADDR']??''));if(!$budget['ok']){http_response_code(429);$this->app->setHeader('Retry-After',(string)$budget['retry_after'],true);throw new \RuntimeException('access_rate_limited');}$p=$service->settings();$url=rtrim($p['access_url']??'','/');$expected=parse_url($url);$actual=parse_url(\Joomla\CMS\Uri\Uri::root());
   if(!$expected||($expected['scheme']??'')!=='https'||strtolower($expected['host']??'')!==strtolower($actual['host']??'')||($expected['port']??443)!==($actual['port']??443)||rtrim($expected['path']??'','/')!==rtrim($actual['path']??'','/'))throw new \RuntimeException('access_ticket_unavailable');
   $receipt=$service->status($op);if($receipt['state']!=='issued'||$receipt['expires_at']<time())throw new \RuntimeException('access_ticket_unavailable');
   if(!$this->app->getIdentity()->guest){$canEnter=false;$message=AdminAccess::ERRORS['access_existing_session'];}
   elseif($input->getMethod()==='POST'){
    $origin=$_SERVER['HTTP_ORIGIN']??'';$originExpected='https://'.strtolower($expected['host']).(isset($expected['port'])&&$expected['port']!==443?':'.$expected['port']:'');
    // A no-referrer document can produce Origin: null. It confers no authority:
    // the same browser session, native CSRF token and explicit confirmation remain mandatory.
    if(!Session::checkToken('post')||($origin!==''&&$origin!=='null'&&rtrim(strtolower($origin),'/')!==$originExpected)||$input->post->getString('confirmed', '')!=='1'||$this->app->getSession()->get('nwm.access.landing.'.$op,0)<time()-300)throw new \RuntimeException('access_confirmation_required');
    $r=$service->consume($op,$input->post->getString('verifier', ''));$nonce=AccessLoginContext::arm((int)$r['target'],$op);
    try{
     $ok=$this->app->login(['username'=>$r['account'],'password'=>'','nicode_access'=>$nonce],['remember'=>false,'autoregister'=>false,'silent'=>false]);
     if($ok!==true||$this->app->getIdentity()->guest||(int)$this->app->getIdentity()->id!==(int)$r['target'])throw new \RuntimeException('access_login_failed');
     // Never let an authentication type configured as "silent" suppress native MFA.
     $session=$this->app->getSession();$session->set('com_users.mfa_checked',0);$session->set('com_users.remember_deferred',0);$marker=$service->bind($op,(int)$r['target'],$session->getId());$session->set('com_nicodeconnector.access_session',$marker);$session->remove('nwm.access.landing.'.$op);$this->headers();$this->app->redirect('index.php',303);return;
    }catch(\Throwable $e){$this->app->getSession()->destroy();$this->app->loadIdentity(new \Joomla\CMS\User\User());$service->fail($op);throw $e;}finally{AccessLoginContext::clear();}
   }elseif($input->getMethod()!=='GET')throw new \RuntimeException('access_confirmation_required');
   if($input->getMethod()==='GET')$this->app->getSession()->set('nwm.access.landing.'.$op,time());
  }catch(\Throwable $e){$canEnter=false;$message=AdminAccess::ERRORS[$e->getMessage()]??'No se ha confirmado el acceso temporal. Vuelve a Central para revisar el mismo intento.';}
  $nonce=base64_encode(random_bytes(24));$this->headers();$this->app->setHeader('Content-Security-Policy',"default-src 'none'; script-src 'nonce-".$nonce."'; style-src 'self' 'nonce-".$nonce."'; img-src 'self'; font-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",true);$this->app->sendHeaders();
  $escape=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$base='components/com_nicodeconnector/tmpl/';
  echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acceso temporal · Nicode Web Monitor</title><link rel="stylesheet" href="'.$base.'brand/brand.css"><link rel="stylesheet" href="'.$base.'brand/admin-shell.css"><style nonce="'.$nonce.'">body{margin:0;background:#f5f3f8;color:#201429;font-family:Arial,sans-serif}.nicode-admin{width:100%;box-sizing:border-box;padding:16px}main{max-width:680px;margin:32px auto;background:#fff;padding:24px;border:1px solid #e1dce7;border-radius:12px;box-sizing:border-box}input:not([type=checkbox]){width:100%;box-sizing:border-box;padding:10px}p{line-height:1.6}button{background:#7023df;color:white;border:0;border-radius:6px;padding:12px 18px;font:inherit;cursor:pointer}code{overflow-wrap:anywhere}</style><script nonce="'.$nonce.'">const accessCode=location.hash.slice(1);history.replaceState(null,"",location.pathname+location.search);addEventListener("DOMContentLoaded",()=>{const input=document.getElementById("access-code");if(input&&/^[a-f0-9]{64}$/.test(accessCode))input.value=accessCode;});</script></head><body><div class="nicode-admin">';
  $adminBar=['product'=>'Nicode Web Monitor','section'=>'Acceso temporal','version'=>'1.2.0-dev.21','status'=>'Desarrollo','productIcon'=>$base.'brand/web-monitor.svg','studioSymbol'=>$base.'brand/isotipo-dark.svg','links'=>[]];require JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/tmpl/brand/admin-bar.php';echo '<main><h1>Acceso al administrador</h1>';
  if($canEnter){echo '<p>Vas a utilizar la cuenta <strong>'.$escape($receipt['account']).'</strong>, autorizada por el propietario de este Joomla. Joomla pedirá su MFA. El pase solo puede usarse una vez.</p><form method="post"><label for="access-code">Código de acceso temporal</label><input id="access-code" type="password" name="verifier" autocomplete="off" spellcheck="false" pattern="[a-f0-9]{64}" required><noscript><p>Copia aquí el código temporal que muestra Central. JavaScript está desactivado; el código no se envía en la URL de la petición.</p></noscript><p><label><input type="checkbox" name="confirmed" value="1" required> Confirmo el acceso con esta cuenta y la verificación MFA.</label></p>'.HTMLHelper::_('form.token').'<button>Continuar con MFA de Joomla</button></form>';}
  else echo '<p role="status">'.$escape($message).'</p>';echo '<p><a href="index.php">Abrir el administrador con mi sesión actual</a></p></main></div></body></html>';$this->app->close();
 }
 private function headers():void{$this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);$this->app->setHeader('X-Content-Type-Options','nosniff',true);$this->app->setHeader('X-Frame-Options','DENY',true);}
}
