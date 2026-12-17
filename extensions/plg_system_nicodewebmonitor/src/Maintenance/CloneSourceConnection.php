<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

/** A separately owned source connection: consent reads must not share an unbuffered capture query. */
final class CloneSourceConnection extends \Joomla\Database\Mysqli\MysqliDriver
{
    public static function open(\Joomla\Registry\Registry $configuration):\mysqli {
        if(PHP_SAPI!=='cli'||$configuration->get('dbtype')!=='mysqli')throw new \RuntimeException('clone_source_database_unsupported');
        $tls=(bool)$configuration->get('dbencryption',false);$driver=new self([
            'host'=>(string)$configuration->get('host'),'user'=>(string)$configuration->get('user'),'password'=>(string)$configuration->get('password'),'database'=>(string)$configuration->get('db'),'prefix'=>(string)$configuration->get('dbprefix'),'utf8mb4'=>true,
            'ssl'=>['enable'=>$tls,'verify_server_cert'=>true,'key'=>$configuration->get('dbsslkey')?:null,'cert'=>$configuration->get('dbsslcert')?:null,'ca'=>$configuration->get('dbsslca')?:null,'cipher'=>$configuration->get('dbsslcipher')?:null],
        ]);
        $local=in_array(strtolower((string)$driver->options['host']),['localhost','127.0.0.1','::1','[::1]'],true)||($driver->options['host']===null&&$driver->options['socket']!==null);
        if(!$local&&(!$tls||!(bool)$configuration->get('dbsslverifyservercert',false)))throw new \RuntimeException('clone_source_tls_required');
        try{
            $driver->connect();$connection=$driver->connection;if(!$connection instanceof \mysqli)throw new \RuntimeException();
            if($tls&&empty($connection->query("SHOW STATUS LIKE 'Ssl_cipher'")->fetch_assoc()['Value']))throw new \RuntimeException();
            // The caller, not Joomla's original driver or this temporary wrapper, now owns this handle.
            $driver->connection=null;return $connection;
        }catch(\Throwable){$driver->disconnect();throw new \RuntimeException('clone_database_connection');}
    }
}
