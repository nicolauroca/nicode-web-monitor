<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneDatabaseContract.php';

/** Fresh destination configuration. No source JConfig is evaluated, serialized or copied here. */
final class CloneConfiguration
{
    public static function database(#[\SensitiveParameter] array $input):array {
        $keys=['host','port','user','password','database','ca'];if(array_diff(array_keys($input),$keys)||array_diff($keys,array_keys($input))||!is_int($input['port'])||$input['port']<1||$input['port']>65535)throw new \RuntimeException('clone_database_configuration');
        foreach(['host','user','password','database','ca'] as $key)if(!is_string($input[$key])||!mb_check_encoding($input[$key],'UTF-8')||strlen($input[$key])>2048||preg_match('/[\x00\r\n]/',$input[$key]))throw new \RuntimeException('clone_database_configuration');
        $host=strtolower($input['host']);if($host===''||(!filter_var($host,FILTER_VALIDATE_IP)&&!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D',$host))||$input['user']===''||strlen($input['user'])>128||$input['password']==='')throw new \RuntimeException('clone_database_configuration');CloneDatabaseContract::identifier($input['database']);
        $local=in_array($host,['localhost','127.0.0.1','::1'],true);if(!$local&&$input['ca']==='')throw new \RuntimeException('clone_database_tls_required');
        if($input['ca']!==''&&(!preg_match('~^(?:[A-Za-z]:[\\/]|/)~',$input['ca'])||is_link($input['ca'])||!is_file($input['ca'])||filesize($input['ca'])>1048576||!str_contains((string)file_get_contents($input['ca']),'-----BEGIN CERTIFICATE-----')))throw new \RuntimeException('clone_database_tls_required');
        return ['host'=>$host,'port'=>$input['port'],'user'=>$input['user'],'password'=>$input['password'],'database'=>$input['database'],'ca'=>$input['ca']];
    }
    public static function connect(#[\SensitiveParameter] array $profile):\mysqli {
        $p=self::database($profile);$db=mysqli_init();$db->options(MYSQLI_OPT_CONNECT_TIMEOUT,10);if(defined('MYSQLI_OPT_READ_TIMEOUT'))$db->options(MYSQLI_OPT_READ_TIMEOUT,30);$flags=0;
        try{if($p['ca']!==''){$db->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT,true);$db->ssl_set(null,null,$p['ca'],null,null);$flags=MYSQLI_CLIENT_SSL;if(defined('MYSQLI_CLIENT_SSL_VERIFY_SERVER_CERT'))$flags|=MYSQLI_CLIENT_SSL_VERIFY_SERVER_CERT;}
            if(!$db->real_connect($p['host'],$p['user'],$p['password'],$p['database'],$p['port'],null,$flags))throw new \RuntimeException();$db->set_charset('utf8mb4');
            if($p['ca']!==''&&empty($db->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch_assoc()['Value']))throw new \RuntimeException();return $db;
        }catch(\Throwable){$db->close();throw new \RuntimeException('clone_database_connection');}
    }
    public static function publicSettings(array $values):array {
        $allowed=['sitename','MetaDesc','MetaKeys','sef','sef_suffix','unicodeslugs','offset','list_limit','feed_limit'];if(array_diff(array_keys($values),$allowed))throw new \RuntimeException('clone_configuration_invalid');$out=[];
        foreach($values as $key=>$value){
            if(in_array($key,['sef','sef_suffix','unicodeslugs'],true)){if(!is_bool($value))throw new \RuntimeException('clone_configuration_invalid');}
            elseif(in_array($key,['list_limit','feed_limit'],true)){if(!is_int($value)||$value<1||$value>100)throw new \RuntimeException('clone_configuration_invalid');}
            else{if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>($key==='sitename'?255:2048)||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \RuntimeException('clone_configuration_invalid');if($key==='offset'&&!in_array($value,\DateTimeZone::listIdentifiers(),true)&&$value!=='UTC')throw new \RuntimeException('clone_configuration_invalid');}$out[$key]=$value;
        }return $out;
    }
    public static function render(#[\SensitiveParameter] array $database,string $prefix,string $targetRoot,#[\SensitiveParameter] string $newSecret,array $public=[]):string {
        $p=self::database($database);CloneDatabaseContract::prefix($prefix);$root=realpath($targetRoot);if(!$root||is_link($targetRoot)||!is_dir($root)||!preg_match('/^[a-f0-9]{64}$/D',$newSecret))throw new \RuntimeException('clone_configuration_invalid');$public=self::publicSettings($public);
        $host=str_contains($p['host'],':')?'['.$p['host'].']':$p['host'];if($p['port']!==3306)$host.=':'.$p['port'];
        $values=[
            'offline'=>true,'offline_message'=>'Copia privada pendiente de revisión local.','display_offline_message'=>1,'offline_image'=>'',
            'sitename'=>$public['sitename']??'Clon privado','editor'=>'tinymce','captcha'=>'0','list_limit'=>$public['list_limit']??20,'access'=>1,
            'debug'=>false,'debug_lang'=>false,'debug_lang_const'=>true,'dbtype'=>'mysqli','host'=>$host,'user'=>$p['user'],'password'=>$p['password'],'db'=>$p['database'],'dbprefix'=>$prefix,
            'dbencryption'=>$p['ca']!==''?1:0,'dbsslverifyservercert'=>$p['ca']!=='','dbsslkey'=>'','dbsslcert'=>'','dbsslca'=>$p['ca'],'dbsslcipher'=>'',
            'live_site'=>'','secret'=>$newSecret,'gzip'=>false,'error_reporting'=>'none','helpurl'=>'','offset'=>$public['offset']??'UTC',
            'caching'=>0,'cache_handler'=>'file','cachetime'=>15,'cache_platformprefix'=>false,'cache_path'=>$root.'/cache',
            'MetaDesc'=>$public['MetaDesc']??'','MetaKeys'=>$public['MetaKeys']??'','MetaTitle'=>true,'MetaAuthor'=>false,'MetaVersion'=>false,'robots'=>'noindex,nofollow',
            'sef'=>$public['sef']??true,'sef_rewrite'=>false,'sef_suffix'=>$public['sef_suffix']??false,'unicodeslugs'=>$public['unicodeslugs']??false,'feed_limit'=>$public['feed_limit']??10,'feed_email'=>'none',
            'log_path'=>$root.'/administrator/logs','tmp_path'=>$root.'/tmp','lifetime'=>15,'session_handler'=>'database','session_metadata'=>true,'session_metadata_for_guest'=>false,'shared_session'=>false,
            'cookie_domain'=>'','cookie_path'=>'','force_ssl'=>2,'behind_loadbalancer'=>false,
            'mailonline'=>false,'mailer'=>'mail','mailfrom'=>'no-reply@example.invalid','fromname'=>'Clon privado','sendmail'=>'','smtpauth'=>false,'smtpuser'=>'','smtppass'=>'','smtphost'=>'localhost','smtpsecure'=>'','smtpport'=>25,
            'ftp_enable'=>false,'ftp_host'=>'','ftp_port'=>21,'ftp_user'=>'','ftp_pass'=>'','ftp_root'=>'',
        ];
        $php="<?php\n/** Fresh private clone configuration; review before serving this site. */\nclass JConfig\n{\n";foreach($values as $key=>$value)$php.='    public $'.$key.' = '.var_export($value,true).";\n";$php.="}\n";token_get_all($php,TOKEN_PARSE);return $php;
    }
}
