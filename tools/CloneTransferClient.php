<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/PrivateClone.php';
use Nicode\Connection\PublicAddress;use Nicode\Connection\SafeHttp;

/** Verified direct HTTPS reads only, with public DNS pinning and no redirects/proxies/cookies. */
final class CloneTransferClient
{
    public function __construct(private ?SafeHttp $http=null) {}
    public function read(string $base,string $site,string $action,string $operation,#[\SensitiveParameter] string $token,?int $index=null):array {
        if(PublicAddress::url($base)!==$base||!in_array($action,['attest','chunk'],true)||!preg_match('/^[a-f0-9]{64}$/D',$token)||($action==='attest'?$index!==null:(!is_int($index)||$index<0||$index>8193)))throw new \RuntimeException('clone_plan_invalid');PrivateClone::operation($operation);
        $fields=['site_id'=>$site,'action'=>$action,'operation'=>$operation];if($index!==null)$fields['index']=$index;$url=$base.'/index.php?option=com_nicodewebmonitor&task=clone.transfer&'.http_build_query($fields,'','&',PHP_QUERY_RFC3986);
        $reply=($this->http??new SafeHttp())->request($url,'GET',['Accept'=>'application/json','Authorization'=>'Bearer '.$token],null,524288,10000,0);$data=json_decode($reply['body'],true,32,JSON_THROW_ON_ERROR);
        if($reply['status']!==200||!is_array($data)||($data['ok']??false)!==true||($data['site_id']??'')!==$site||($data['action']??'')!==$action||!is_array($data['result']??null))throw new \RuntimeException('clone_transfer_unavailable');return $data['result'];
    }
}
