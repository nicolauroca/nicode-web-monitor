<?php
require __DIR__.'/../tools/JoomlaRuntime.php';require __DIR__.'/../tools/CorePlan.php';
use Nicode\Maintenance\JoomlaRuntime as R;use Nicode\Maintenance\CorePlan;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
foreach(['5.4.0','5.4.12','6.0.0','6.2.2'] as $v)check(R::supported($v),'stable supported branch '.$v);
foreach(['4.4.0','5.3.9','5.5.0','7.0.0','6.2.2-dev','6.3.0-rc1','05.4.12','5.4.012','6.2.2 extra','6.2','6.2.2.1'] as $v)check(!R::supported($v),'unrecognized or unsupported version '.$v);
check(R::sameMajor('5.4.11','5.4.12'),'Joomla 5 patch remains in its supported major');check(R::sameMajor('6.1.0','6.2.2'),'Joomla 6 minor remains in its supported major');check(!R::sameMajor('5.4.12','6.2.2'),'supporting both branches never grants a major upgrade');
$plan=['extension_id'=>700,'from'=>'5.4.11','to'=>'5.4.12','package_sha256'=>str_repeat('a',64)];check(CorePlan::clean($plan)===$plan,'exact Joomla 5 core plan is accepted');try{CorePlan::clean([...$plan,'to'=>'6.2.2']);throw new RuntimeException('Major upgrade was accepted');}catch(InvalidArgumentException){check(true,'core plan rejects cross-major substitution before queue admission');}
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
