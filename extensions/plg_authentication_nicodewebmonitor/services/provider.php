<?php
defined('_JEXEC') or die;
use Joomla\CMS\Extension\PluginInterface;use Joomla\CMS\Plugin\PluginHelper;use Joomla\Database\DatabaseInterface;use Joomla\DI\Container;use Joomla\DI\ServiceProviderInterface;
return new class implements ServiceProviderInterface{
 public function register(Container $c):void{$c->set(PluginInterface::class,fn(Container $c)=>new \Nicode\Plugin\Authentication\NicodeWebMonitor\Extension\NicodeWebMonitor((array)PluginHelper::getPlugin('authentication','nicodewebmonitor'),$c->get(DatabaseInterface::class)));}
};
