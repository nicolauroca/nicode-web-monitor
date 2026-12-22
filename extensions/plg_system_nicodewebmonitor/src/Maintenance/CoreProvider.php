<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;
final class CoreProvider
{
    public function __construct(private DatabaseInterface $db,private array $settings,private SafeHttp $http){}
    public function offers():array{
        $id=(int)$this->db->setQuery("SELECT extension_id FROM #__extensions WHERE type='file' AND element='joomla'")->loadResult();
        return array_values(array_filter((new ProviderUpdates($this->db,$this->http,JVERSION))->offers($id,true),static fn($offer)=>is_string($offer['from']??null)&&is_string($offer['to']??null)&&JoomlaRuntime::sameMajor($offer['from'],$offer['to'])));
    }
    public function prepare(string $from,string $to,bool $offline):array{
        return PreparationQuota::run($this->settings['update_storage']??'',fn()=>$this->prepareUnlocked($from,$to,$offline));
    }
    private function prepareUnlocked(string $from,string $to,bool $offline):array{
        $deadline=hrtime(true)+30000000000;
        $until=(int)($this->settings['maintenance_window_until']??0);
        if(!$offline||$until<time()||$until>time()+900||empty($this->settings['writers_stopped'])||empty($this->settings['recovery_verified']))throw new \RuntimeException('local_maintenance_window_required');
        $offers=array_values(array_filter($this->offers(),static fn($o)=>$o['from']===$from&&$o['to']===$to));if(count($offers)!==1)throw new \RuntimeException('offer_changed_or_ambiguous');$offer=$offers[0];
        if($offer['hash_algorithm']==='')throw new \RuntimeException('provider_checksum_required');
        $storage=(string)($this->settings['update_storage']??'');BackupEndpoint::privateDirectory($storage,JPATH_ROOT);
        $base=$storage.'/core';if(!is_dir($base)&&!mkdir($base,0700))throw new \RuntimeException('Private directory unavailable');BackupEndpoint::privateDirectory($base,JPATH_ROOT);
        $path=$storage.'/download-core-'.bin2hex(random_bytes(16)).'.zip';
        try{
            $downloaded=false;
            foreach($offer['download_sources']??[$offer['download_url']] as $url){
                $remaining=(int)(($deadline-hrtime(true))/1000000);if($remaining<1000)throw new \RuntimeException('provider_budget_exhausted');
                try{$reply=$this->http->request($url,'GET',[],null,134217728,$remaining,3,$path);$downloaded=$reply['status']===200;}
                catch(\Throwable){$downloaded=false;}
                if($downloaded)break;
                if(is_link($path))throw new \RuntimeException('provider_download_unavailable');
                if(is_file($path)&&!unlink($path))throw new \RuntimeException('provider_download_unavailable');
            }
            if(!$downloaded)throw new \RuntimeException('provider_download_unavailable');
            if(isset($offer['expected_bytes'])&&filesize($path)!==$offer['expected_bytes'])throw new \RuntimeException('provider_size_mismatch');
            if(!hash_equals($offer['expected_hash'],hash_file($offer['hash_algorithm'],$path)))throw new \RuntimeException('provider_checksum_mismatch');
            $hash=hash_file('sha256',$path);$package=CoreUpdatePreflight::package($path,$hash);$before=InstalledCore::inspect();
            if($package['version']!==$to||$before['runtime_version']!==$from||CoreUpdatePreflight::assess($before,$package)['status']!=='preflight_passed')throw new \RuntimeException('Core preparation blocked');
            $op='core-'.bin2hex(random_bytes(16));$dir=$base.'/'.$op;if(!mkdir($dir,0700))throw new \RuntimeException('Preparation unavailable');
            foreach(['journal','snapshot'] as $name)if(!mkdir($dir.'/'.$name,0700))throw new \RuntimeException('Preparation unavailable');
            if(!rename($path,$dir.'/package.zip'))throw new \RuntimeException('Package unavailable');
            $plan=['extension_id'=>$before['extension_id'],'from'=>$from,'to'=>$to,'package_sha256'=>$hash];
            $permit=['operation'=>$op,'kind'=>'core','writers_stopped'=>true,'recovery_verified'=>true,'expires_at'=>$until,'root_sha256'=>hash('sha256',strtolower(str_replace('\\','/',realpath(JPATH_ROOT)))),'plan'=>$plan];
            $f=fopen($dir.'/permit.json','xb');if(!$f)throw new \RuntimeException('Permit unavailable');
            try{$bytes=json_encode($permit,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('Permit not durable');}finally{fclose($f);}
            return ['operation'=>$op,'plan'=>$plan,'expires_at'=>$until,'status'=>'prepared'];
        }finally{if(is_file($path)&&!is_link($path))unlink($path);}
    }
}
