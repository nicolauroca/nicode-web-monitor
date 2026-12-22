<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

use Joomla\CMS\Table\Tuf as MetadataTable;
use Joomla\CMS\TUF\DatabaseStorage;
use Joomla\CMS\Updater\ConstraintChecker;
use Joomla\CMS\Updater\Updater as JoomlaUpdater;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;
use Tuf\Client\Updater;
use Tuf\Loader\SizeCheckingLoader;

/** Registered core sources only. All trust decisions stay in Joomla's installed TUF library. */
final class CoreTufProvider
{
    public function __construct(private DatabaseInterface $db,private \Closure $request) {}

    public function offers(array $source,array $installed,string $from):array
    {
        if(($installed['type']??'')!=='file'||($installed['element']??'')!=='joomla'
            ||!JoomlaRuntime::supported($from)||(int)($source['update_site_id']??0)<1) {
            throw new \RuntimeException('unsupported_extension');
        }
        $url=SafeHttp::url($source['location']);
        if(parse_url($url,PHP_URL_QUERY)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null) {
            throw new \RuntimeException('provider_metadata_invalid');
        }
        $status=$this->db->setQuery('SHOW TABLE STATUS WHERE Name='.$this->db->quote($this->db->replacePrefix('#__tuf_metadata')))->loadAssoc();
        if(strtoupper((string)($status['Engine']??''))!=='INNODB')throw new \RuntimeException('provider_transactional_storage_required');
        $table=new MetadataTable($this->db);
        if(!$table->load(['update_site_id'=>(int)$source['update_site_id']])
            ||!is_string($table->root)||$table->root==='') {
            throw new \RuntimeException('provider_trusted_root_required');
        }
        $before=[];
        foreach(DatabaseStorage::METADATA_COLUMNS as $column) {
            $value=$table->$column;
            if($value!==null&&(!is_string($value)||strlen($value)>4194304)) {
                throw new \RuntimeException('provider_metadata_invalid');
            }
            $before[$column]=$value;
        }
        try {
            $storage=new DatabaseStorage($table);
            $loader=new CoreTufLoader(rtrim($url,'/').'/', $this->request);
            (new Updater(new SizeCheckingLoader($loader),$storage))->refresh();
            $bytes=$storage->read('targets');
            if(!is_string($bytes)||strlen($bytes)>4194304)throw new \RuntimeException('Missing verified targets');
            $metadata=json_decode($bytes,true,128,JSON_THROW_ON_ERROR);
            if(!is_array($metadata['signed']['targets']??null)||count($metadata['signed']['targets'])>1000) {
                throw new \RuntimeException('Invalid verified targets');
            }
            // Network I/O is outside this short transaction. Never overwrite another refresh.
            $this->persist($table,$storage,$before);
            return self::select($metadata['signed']['targets'],$installed,$from);
        } catch(\Throwable $e) {
            if($e instanceof \RuntimeException&&$e->getMessage()==='provider_metadata_changed')throw $e;
            throw new \RuntimeException('provider_signed_metadata_unconfirmed');
        }
    }

    private function persist(MetadataTable $table,DatabaseStorage $storage,array $before):void
    {
        $this->db->transactionStart(true);
        try {
            $row=$this->db->setQuery('SELECT * FROM #__tuf_metadata WHERE id='.(int)$table->id.' FOR UPDATE')->loadAssoc();
            if(!$row||(int)$row['update_site_id']!==(int)$table->update_site_id)throw new \RuntimeException('provider_metadata_changed');
            $total=0;
            foreach($before as $column=>$value) {
                if($row[$column]!==$value)throw new \RuntimeException('provider_metadata_changed');
                $next=$storage->read($column);
                if($next!==null&&strlen($next)>4194304)throw new \RuntimeException('Metadata too large');
                $total+=strlen($next??'');
            }
            if($total>8388608||!$storage->persist())throw new \RuntimeException('Metadata persistence unavailable');
            $this->db->transactionCommit(true);
        } catch(\Throwable $e) {
            $this->db->transactionRollback(true);
            throw $e;
        }
    }

    /** Only call with targets returned by the native verifier, never request JSON. */
    public static function select(array $targets,array $installed,string $from):array
    {
        $offers=[];$channel=explode('.',$from)[0].'.x';
        foreach($targets as $target) {
            if(!is_array($target))continue;
            $custom=$target['custom']??null;
            if(!is_array($custom)||($custom['type']??'')!=='file'||($custom['element']??'')!=='joomla'
                ||($custom['client']??'')!=='site'||($custom['channel']??'')!==$channel
                ||!is_string($custom['version']??null)||!JoomlaRuntime::sameMajor($from,$custom['version'])
                ||!version_compare($custom['version'],$from,'>')||!is_string($custom['stability']??null)
                ||strtolower($custom['stability'])!=='stable'||!is_int($target['length']??null)
                ||$target['length']<1||$target['length']>134217728||!is_array($target['hashes']??null)
                ||!is_array($custom['downloads']??null)||count($custom['downloads'])>16
                ||!is_array($custom['targetplatform']??null)||!is_string($custom['targetplatform']['version']??null)
                ||($custom['targetplatform']['name']??'')!=='joomla'
                ||strlen($custom['targetplatform']['version'])>256||str_contains($custom['targetplatform']['version'],'/')
                ||!is_array($custom['supported_databases']??null)||!is_string($custom['php_minimum']??null)
                ||strlen($custom['php_minimum'])>20||!preg_match('/^[0-9]+(?:\.[0-9]+){1,2}$/D',$custom['php_minimum'])
                ||!empty($custom['dependencies']))continue;
            if(array_filter($custom['supported_databases'],static fn($value)=>!is_string($value)||strlen($value)>20
                ||!preg_match('/^[0-9]+(?:\.[0-9]+){0,3}$/D',$value)))continue;
            $limit=ini_set('pcre.backtrack_limit','10000');
            try {$compatible=@preg_match('/'.$custom['targetplatform']['version'].'/','')!==false
                &&(new ConstraintChecker($channel))->check($custom,JoomlaUpdater::STABILITY_STABLE)===true;}
            catch(\Throwable) {$compatible=false;}
            finally {if($limit!==false)ini_set('pcre.backtrack_limit',$limit);}
            if(!$compatible)continue;
            $algorithm=$hash='';
            foreach(['sha512'=>128,'sha384'=>96,'sha256'=>64] as $name=>$length) {
                $value=$target['hashes'][$name]??null;
                if(is_string($value)&&preg_match('/^[a-f0-9]{'.$length.'}$/D',$value)) {$algorithm=$name;$hash=$value;break;}
            }
            if($algorithm==='')continue;
            $downloads=[];
            foreach($custom['downloads'] as $candidate) {
                if(!is_array($candidate)||($candidate['type']??'')!=='full'||($candidate['format']??'')!=='zip'
                    ||!is_string($candidate['url']??null))continue;
                try {$download=SafeHttp::url($candidate['url']);$downloads[$download]=$download;}catch(\Throwable) {}
            }
            if(!$downloads)continue;$downloads=array_values($downloads);
            $offers[]=['extension_id'=>(int)$installed['extension_id'],'name'=>$installed['name'],'type'=>'file','element'=>'joomla',
                'from'=>$from,'to'=>$custom['version'],'download_url'=>$downloads[0],'download_sources'=>$downloads,'hash_algorithm'=>$algorithm,
                'expected_hash'=>$hash,'expected_bytes'=>$target['length']];
        }
        return $offers;
    }
}
