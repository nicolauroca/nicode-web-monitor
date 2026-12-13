<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\PublicAddress;

final class DeploymentProvider
{
    public function __construct(private DatabaseInterface $db,private array $settings,private ?SafeHttp $http=null) {}
    public function handle(string $action,array $fields,?string $localArchive=null): array
    {
        $provider=new DeploymentDispatch($this->db,$this->settings);$op=$fields['operation']??'';
        if (!is_string($op)||!preg_match('/^deploy-[a-f0-9]{32}$/D',$op)) throw new \InvalidArgumentException('invalid_operation');
        if ($action==='deploy_status') return $provider->status($op);
        if ($action==='deploy_queue') return $provider->queue($op,$fields['review_hash']);
        if ($action==='deploy_cancel') return $provider->cancel($op,$fields['review_hash']);
        if ($action!=='deploy_prepare'||!is_array($fields['profile']??null)||!is_string($fields['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$fields['sha256'])) throw new \InvalidArgumentException('invalid_preparation');
        DeploymentPlan::profile($fields['profile']);
        if ($localArchive!==null) return PreparationQuota::run($this->settings['update_storage']??'',fn()=>$provider->prepare($op,$localArchive,$fields['sha256'],$fields['profile']),67108864);
        $connection=json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadResult()??'{}',true);
        $central=PublicAddress::url($connection['central_url']??'');$url=$fields['url']??'';
        $expected=$central.'/index.php?option=com_nicodewebmonitor&task=deployment.artifact&lease=';
        if (($connection['connection_state']??'')!=='connected'||($connection['connection_type']??'')==='local'||!is_string($url)||!str_starts_with($url,$expected)||!preg_match('/^[a-f0-9]{32}$/D',substr($url,strlen($expected)))||!preg_match('/^[a-f0-9]{64}$/D',$fields['download_token']??'')) throw new \RuntimeException('artifact_origin_denied');
        return PreparationQuota::run($this->settings['update_storage']??'',function()use($provider,$fields,$op,$url){
            $known=$provider->status($op);
            if ($known['status']!=='unknown') return $provider->prepare($op,'',$fields['sha256'],$fields['profile']);
            $path=$this->settings['update_storage'].'/download-deploy-'.bin2hex(random_bytes(16)).'.zip';
            try {
                $reply=($this->http??new SafeHttp())->request($url,'GET',['Authorization'=>'Bearer '.$fields['download_token']],null,67108864,30000,0,$path);
                if ($reply['status']!==200) throw new \RuntimeException('artifact_unavailable');
                return $provider->prepare($op,$path,$fields['sha256'],$fields['profile']);
            } finally { if (is_file($path)&&!is_link($path)) unlink($path); }
        },67108864);
    }
}
