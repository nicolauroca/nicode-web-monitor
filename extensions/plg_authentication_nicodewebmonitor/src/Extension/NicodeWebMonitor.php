<?php
declare(strict_types=1);
namespace Nicode\Plugin\Authentication\NicodeWebMonitor\Extension;
use Joomla\CMS\Authentication\Authentication;use Joomla\CMS\Event\User\AuthenticationEvent;use Joomla\CMS\Factory;use Joomla\CMS\Plugin\CMSPlugin;use Joomla\Database\DatabaseInterface;use Joomla\Event\SubscriberInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AccessLoginContext;use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess;
defined('_JEXEC') or die;

/** Native authentication plugin. An HTTP credential alone can never arm this handler. */
final class NicodeWebMonitor extends CMSPlugin implements SubscriberInterface
{
 public function __construct(array $config,private DatabaseInterface $db){parent::__construct($config);}
 public static function getSubscribedEvents():array{return ['onUserAuthenticate'=>'authenticate'];}
 public function authenticate(AuthenticationEvent $event):void{
  $credentials=$event->getCredentials();if(!isset($credentials['nicode_access'])||!is_string($credentials['nicode_access']))return;$response=$event->getAuthenticationResponse();$response->status=Authentication::STATUS_FAILURE;
  try{$app=Factory::getApplication();if(!$app->isClient('administrator')||!$app->getIdentity()->guest||($event->getOptions()['action']??'')!=='core.login.admin'||!class_exists(AccessLoginContext::class))return;
   $context=AccessLoginContext::take($credentials['nicode_access']);if(!$context)return;$user=(new NativeAdminAccess($this->db,$app->get('secret')))->authentication($context['operation'],$context['user']);if(($credentials['username']??'')!==$user->username||($credentials['password']??'')!=='')return;
   $response->type='NicodeAccess';$response->username=$user->username;$response->fullname=$user->name;$response->email=$user->email;$response->password='';$response->status=Authentication::STATUS_SUCCESS;$response->error_message='';
  }catch(\Throwable){$response->status=Authentication::STATUS_FAILURE;$response->error_message='Acceso temporal no disponible.';}
 }
}
