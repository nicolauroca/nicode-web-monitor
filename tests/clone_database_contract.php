<?php
require __DIR__.'/../tools/CloneDatabaseContract.php';use Nicode\Maintenance\CloneDatabaseContract as D;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$ddl="CREATE TABLE `abc_content` (\n `id` int(11) NOT NULL AUTO_INCREMENT,\n `title` varchar(255) DEFAULT 'A ; DROP TABLE is only text',\n `modified` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),\n PRIMARY KEY (`id`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
check(D::schema('abc_content','abc_',$ddl)===$ddl,'canonical table schema and quoted text accepted');
check(D::schema('abc_content','abc_',str_replace('InnoDB','MEMORY',$ddl))!=='','quiesced MEMORY schemas remain representable for Joomla cache tables');
check(D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','FOREIGN KEY (`id`) REFERENCES `abc_parent` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT',$ddl))!=='','local foreign key with bounded referential actions accepted');
check(D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)',"PRIMARY KEY (`id`) COMMENT 'references other.table'",$ddl))!=='','quoted references text is not interpreted as a SQL relationship');
foreach(['; DROP TABLE `abc_users`',' /* executable comment */',' PARTITION BY HASH(id) PARTITIONS 2',' DATA DIRECTORY=\'/tmp/x\'',' CONNECTION=\'anything\''] as $suffix)reject(fn()=>D::schema('abc_content','abc_',$ddl.$suffix),'reject dangerous or unsupported schema tail '.substr($suffix,0,24));
reject(fn()=>D::schema('abc_content','abc_',str_replace('InnoDB','FEDERATED',$ddl)),'external storage engine cannot create connections');
reject(fn()=>D::schema('abc_content','abc_',str_replace("DEFAULT current_timestamp()", "DEFAULT (sys_exec('x'))",$ddl)),'unrecognised function cannot run as a schema default');
reject(fn()=>D::schema('abc_content','abc_',str_replace("DEFAULT current_timestamp()", "DEFAULT (`sys_exec`('x'))",$ddl)),'quoted function cannot hide inside a schema default');
reject(fn()=>D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','KEY `functional` ((`sleep`(1000)))',$ddl)),'quoted numeric function cannot masquerade as an index prefix');
check(D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','KEY `title_prefix` (`title`(100))',$ddl))!=='','ordinary column prefix indexes remain supported');
reject(fn()=>D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','CONSTRAINT `check_title` CHECK (`sys_exec`(1))',$ddl)),'quoted function cannot hide inside a check constraint');
reject(fn()=>D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','FOREIGN KEY (`id`) REFERENCES `other`.`users` (`id`)',$ddl)),'cross-database reference rejected');
reject(fn()=>D::schema('abc_content','abc_',str_replace('PRIMARY KEY (`id`)','FOREIGN KEY (`id`) REFERENCES `foreign_users` (`id`)',$ddl)),'foreign prefix references rejected');
reject(fn()=>D::schema('abc_nwm_sites','abc_',str_replace('abc_content','abc_nwm_sites',$ddl)),'monitor credentials and inventory tables are not part of a clone payload');
reject(fn()=>D::table('other_content','abc_'),'table namespace cannot escape source Joomla');
reject(fn()=>D::schema('abc_content','abc_',str_replace('`id` int(11)','`id` int(11) GENERATED ALWAYS AS (1)',$ddl)),'generated columns require a separate supported contract');
$grants=["GRANT USAGE ON *.* TO `clone`@`localhost`",'GRANT ALL PRIVILEGES ON `clone\\_site`.* TO `clone`@`localhost`'];check(D::grants('clone_site',$grants)['restricted'],'account explicitly restricted to exact escaped database accepted');
reject(fn()=>D::grants('clone_site',[...$grants,'GRANT FILE ON *.* TO `clone`@`localhost`']),'global file privilege rejected');
reject(fn()=>D::grants('clone_site',[...$grants,'GRANT ALL PRIVILEGES ON `other`.* TO `clone`@`localhost`']),'access to another database rejected');
reject(fn()=>D::grants('clone_site',['GRANT ALL PRIVILEGES ON `clone_site`.* TO `clone`@`localhost`']),'wildcard underscore grant does not prove exact isolation');
check(D::grants('clone_site',['GRANT ALL PRIVILEGES ON `clone_site`.* TO `clone`@`localhost`'],true)['restricted'],'literal wildcard mode explicitly acknowledged when server proves it');
reject(fn()=>D::grants('clone_site',[$grants[1].' WITH GRANT OPTION']),'grant delegation rejected');reject(fn()=>D::grants('clone_site',[...$grants,'GRANT `administrator` TO `clone`@`localhost`']),'inherited roles do not bypass scope proof');
reject(fn()=>D::grants('clone_site',['GRANT SELECT ON `clone\\_site`.* TO `clone`@`localhost`']),'incomplete importer privileges reported before import');
reject(fn()=>D::prefix('abc_;DROP'),'prefix is a fixed identifier, never SQL');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
