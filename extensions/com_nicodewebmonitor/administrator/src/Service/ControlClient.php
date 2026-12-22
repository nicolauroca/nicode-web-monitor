<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;
final class ControlClient
{
    public function __construct(private ?SafeHttp $http=null,private int $timeoutMs=30000){}
    public function call(array $site,string $token,string $action,array $fields=[],bool $write=false):array{
        $payload=['site_id'=>$site['site_id'],'action'=>$action]+$fields;
        $url=$site['base_url'].'/index.php?option=com_nicodewebmonitor&task=control';
        $headers=['Accept'=>'application/json','Authorization'=>'Bearer '.$token];$body=null;
        if($write){$payload['confirmed']=true;$headers['Content-Type']='application/json';$body=json_encode($payload,JSON_THROW_ON_ERROR);}
        else $url.='&'.http_build_query($payload,'','&',PHP_QUERY_RFC3986);
        $reply=($this->http??new SafeHttp())->request($url,$write?'POST':'GET',$headers,$body,str_starts_with($action,'files_')?2097152:1048576,max(1000,min(30000,$this->timeoutMs)),0,null,$site['address']);
        $data=json_decode($reply['body'],true,32,JSON_THROW_ON_ERROR);
        if($reply['status']!==200||!is_array($data)||($data['ok']??false)!==true||($data['site_id']??'')!==$site['site_id']||($data['action']??'')!==$action||!is_array($data['result']??null)){
            $code=$data['error']??'';
            $known=['local_maintenance_window_required','provider_checksum_required','provider_checksum_mismatch','provider_size_mismatch','provider_download_unavailable','provider_trusted_root_required','provider_transactional_storage_required','provider_signed_metadata_unconfirmed','provider_metadata_changed','provider_metadata_invalid','provider_metadata_unavailable','provider_budget_exhausted','offer_changed_or_ambiguous','compatible_offer_unavailable','configuration_changed','action_not_permitted','provider_not_available',...(str_starts_with($action,'clone_')?array_keys(PrivateClone::ERRORS):[]),...array_keys(CapabilityPolicy::LIFECYCLE_ERRORS),...(str_starts_with($action,'files_')?array_keys(RemoteFiles::ERRORS):[]),...(str_starts_with($action,'users_')?array_keys(RemoteUsers::ERRORS):[]),...array_keys(AdminAccess::ERRORS),...(str_starts_with($action,'security_')?array_keys(SecurityContract::ERRORS):[])];
            throw new \RuntimeException(in_array($code,$known,true)?$code:'remote_action_not_confirmed');
        }
        return $data['result'];
    }
}
