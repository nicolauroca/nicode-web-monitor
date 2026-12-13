<?php
require __DIR__.'/../tools/connection/PublicAddress.php';require __DIR__.'/../tools/connection/SafeHttp.php';
class_alias(Nicode\Connection\SafeHttp::class,'Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp');
require __DIR__.'/../extensions/plg_system_nicodewebmonitor/src/Maintenance/ProviderUpdates.php';
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
$row=['extension_id'=>100,'name'=>'Synthetic plugin','type'=>'plugin','element'=>'example','folder'=>'system','client_id'=>0];
$xml='<updates><update><type>plugin</type><element>example</element><folder>system</folder><client>site</client><version>2.0.0</version><tags><tag>stable</tag></tags><targetplatform name="joomla" version="6\\." min_dev_level="0" max_dev_level="9"/><php_minimum>8.3.0</php_minimum><supported_databases mysql="8.0.13" mariadb="10.4"/><downloads><downloadurl type="full" format="zip">https://vendor.example.invalid/update.zip</downloadurl></downloads><sha256>'.str_repeat('a',64).'</sha256></update></updates>';
$parse=fn($document,$php='8.3.37',$db='10.4.28-MariaDB')=>ProviderUpdates::parse($document,$row,'1.0.0','6.2.0',$php,'mysql',$db);
check(count($parse($xml))===1,'stable offer matches exact plugin identity and platform');
check($parse(str_replace('<folder>system</folder>','<folder>user</folder>',$xml))===[],'different plugin group is a different identity');
check($parse(str_replace('<client>site</client>','<client>administrator</client>',$xml))===[],'different client cannot supply an offer');
check($parse(str_replace('<tag>stable</tag>','<tag>dev</tag>',$xml))===[],'development tag cannot masquerade as stable');
check($parse(str_replace('2.0.0','2.0.0-beta1',$xml))===[],'prerelease version cannot masquerade as stable');
check($parse($xml,'8.2.0')===[],'unsupported PHP version blocks offer');
check($parse($xml,'8.3.37','10.3.0-MariaDB')===[],'unsupported database version blocks offer');
check($parse(str_replace('min_dev_level="0"','min_dev_level="1"',$xml))===[],'malformed or unsupported patch constraint cannot produce an offer');
check($parse(str_replace('https://vendor.example.invalid','http://vendor.example.invalid',$xml))===[],'plaintext package URL is never offered');
check($parse(str_replace('</update>','<dependencies><dependency>unknown</dependency></dependencies></update>',$xml))===[],'unknown dependency contract blocks automatic preparation');
$withoutHash=$parse(str_replace('<sha256>'.str_repeat('a',64).'</sha256>','',$xml));check($withoutHash[0]['hash_algorithm']==='','missing provider digest remains explicit and cannot enable preparation');
try{$parse('<!DOCTYPE updates [<!ENTITY x SYSTEM "file:///not-allowed">]>'.$xml);throw new LogicException('Entity accepted');}catch(RuntimeException){check(true,'DTD and entity declarations rejected before parsing');}
$collection='<extensionset><extension type="plugin" element="example" folder="system" detailsurl="https://vendor.example.invalid/details.xml"/><extension type="plugin" element="another" folder="system" detailsurl="https://wrong.example.invalid/details.xml"/></extensionset>';
check(ProviderUpdates::collection($collection,$row)===['https://vendor.example.invalid/details.xml'],'collection traverses only the registered installed identity');
echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
