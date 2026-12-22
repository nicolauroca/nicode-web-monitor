<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Transport;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy;

/** Narrow actions only. Authentication and local policy precede every provider call. */
final class ControlEndpoint
{
    public function __construct(private array $settings){}
    public function handle(array $server,array $query,string $body,\Closure $provider):array{
        if(!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true))return [403,['ok'=>false,'error'=>'https_required']];
        if(strlen($body)>1048576)return [413,['ok'=>false,'error'=>'request_too_large']];
        unset($query['option'],$query['task']);$method=$server['REQUEST_METHOD']??'';
        try{
            if($method==='POST'){
                if($query||strtolower(trim(explode(';',$server['CONTENT_TYPE']??'')[0]))!=='application/json')throw new \InvalidArgumentException();
                $r=json_decode($body,true,16,JSON_THROW_ON_ERROR);
            }else{if($body!=='')throw new \InvalidArgumentException();$r=$query;}
            if(!is_array($r)||array_is_list($r)||($r['site_id']??'')!==($this->settings['site_id']??null)||!is_string($r['action']??null))throw new \InvalidArgumentException();
            [$cap,$verb]=CapabilityPolicy::ACTIONS[$r['action']]??throw new \InvalidArgumentException();
            if(strlen($body)>8192&&$r['action']!=='files_prepare')return [413,['ok'=>false,'error'=>'request_too_large']];
            if($method!==$verb)return [405,['ok'=>false,'error'=>'method_not_allowed']];
            if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)($server['HTTP_AUTHORIZATION']??''),$m)||!CapabilityPolicy::authenticate($cap,$m[1],$this->settings))return [401,['ok'=>false,'error'=>'unauthorized']];
            if($method==='POST'&&($r['confirmed']??null)!==true)throw new \InvalidArgumentException();
            $allowed=match($r['action']){
                'clone_source_options','clone_target_options'=>[], 'clone_source_prepare'=>['operation','target_url','target_site','attestation_token'], 'clone_target_prepare'=>['operation','slot','source'], 'clone_target_receive'=>['operation','export'], 'clone_source_status','clone_target_status','clone_source_cancel','clone_target_cancel'=>['operation'], 'clone_source_queue','clone_target_queue'=>['operation','review_hash'],
                'files_roots'=>[],'files_list'=>['root','path','page'],'files_read'=>['root','path'],'files_prepare'=>['operation','root','path','before_hash','text'],'files_restore'=>['operation','prior'],'files_status','files_cancel'=>['operation'],'files_queue'=>['operation','review_hash'],
                'users_list'=>['page','search'],'users_detail'=>['user'],'users_options'=>[],'users_prepare'=>['operation','intent','user','data'],'users_status','users_cancel'=>['operation'],'users_queue'=>['operation','review_hash'],
                'activity_feed'=>['after'], 'access_options'=>[], 'access_issue'=>['operation','challenge','actor','revision','fingerprint','issued_at'], 'access_status','access_cancel'=>['operation'],
                'security_options'=>[], 'security_start'=>['operation','issued_at','scope_revision'], 'security_status','security_cancel'=>['operation'], 'security_review'=>['operation','review_id','review_hash','groups','reason'],
                'integrity_start','integrity_status','integrity_cancel'=>['operation'],
                'lifecycle_catalog'=>[], 'lifecycle_prepare'=>['operation','extension_id','intent'], 'lifecycle_status'=>['operation'], 'lifecycle_queue','lifecycle_cancel'=>['operation','review_hash'],
                'automatic_status'=>[], 'automatic_offers'=>['revision','extension_id'], 'automatic_begin','automatic_prepare'=>['revision','period','extension_id','from','to'], 'automatic_queue'=>['revision','operation','review_hash'],
                'offers'=>['extension_id'], 'prepare_update'=>['extension_id','from','to'], 'core_offers'=>[],'core_prepare'=>['from','to'],'core_cancel'=>['operation','expected_plan'],'cache_clear'=>['groups'],
                'config_preview'=>[], 'config_apply'=>['before_hash','changes'], 'backup_profiles'=>[],
                'backup_start'=>['operation','profile'], 'backup_step'=>['operation','expected_step'], 'backup_status'=>['operation'],
                'deploy_prepare'=>['operation','url','download_token','sha256','profile'], 'deploy_status'=>['operation'],
                'deploy_queue','deploy_cancel'=>['operation','review_hash'],
            };
            $keys=['site_id','action',...$allowed,...($method==='POST'?['confirmed']:[])];
            if(array_diff(array_keys($r),$keys)||array_diff($keys,array_keys($r)))throw new \InvalidArgumentException();
            if(str_starts_with($r['action'],'clone_'))foreach($allowed as $field)if(in_array($field,['source','export'],true)?!is_array($r[$field]):!is_string($r[$field]))throw new \InvalidArgumentException();
            if($r['action']==='users_list'&&(!is_int($r['page'])||!is_string($r['search'])))throw new \InvalidArgumentException();
            if($r['action']==='users_prepare'&&(!is_int($r['user'])||!is_array($r['data'])||!is_string($r['operation'])||!is_string($r['intent'])))throw new \InvalidArgumentException();
            if(str_starts_with($r['action'],'files_'))foreach($allowed as $field)if($field==='page'?!is_int($r[$field]):!is_string($r[$field]))throw new \InvalidArgumentException();
            $result=$provider($r['action'],$r);
            return [200,['ok'=>true,'site_id'=>$this->settings['site_id'],'action'=>$r['action'],'result'=>$result]];
        }catch(\InvalidArgumentException|\JsonException){return strlen($body)>8192?[413,['ok'=>false,'error'=>'request_too_large']]:[400,['ok'=>false,'error'=>'invalid_request']];}
        catch(\Throwable $e){
            $known=['local_maintenance_window_required','provider_checksum_required','provider_checksum_mismatch','provider_size_mismatch','provider_download_unavailable','provider_trusted_root_required','provider_transactional_storage_required','provider_signed_metadata_unconfirmed','provider_metadata_changed','provider_metadata_invalid','provider_metadata_unavailable','provider_budget_exhausted','offer_changed_or_ambiguous','compatible_offer_unavailable','unsupported_extension','configuration_changed','action_not_permitted','provider_not_available'];
            return [409,['ok'=>false,'error'=>in_array($e->getMessage(),[...$known,...(str_starts_with($r['action']??'','clone_')?array_keys(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\PrivateClone::ERRORS):[]),...array_keys(CapabilityPolicy::LIFECYCLE_ERRORS),...(str_starts_with($r['action']??'','files_')?array_keys(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\RemoteFiles::ERRORS):[]),...(str_starts_with($r['action']??'','users_')?array_keys(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\RemoteUsers::ERRORS):[]),...array_keys(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AdminAccess::ERRORS),...(str_starts_with($r['action']??'','security_')?array_keys(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\SecurityContract::ERRORS):[])],true)?$e->getMessage():'action_not_confirmed']];
        }
    }
}
