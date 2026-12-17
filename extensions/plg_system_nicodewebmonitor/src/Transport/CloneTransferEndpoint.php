<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Transport;

/** Job leases authorize attestation/ciphertext only; they never accept the connector's general tokens. */
final class CloneTransferEndpoint
{
    public function __construct(private string $site) {}
    public function handle(array $server,array $query,string $body,\Closure $provider):array {
        if(!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true))return [403,['ok'=>false,'error'=>'https_required']];
        if(($server['REQUEST_METHOD']??'')!=='GET')return [405,['ok'=>false,'error'=>'method_not_allowed']];
        if($body!=='')return [400,['ok'=>false,'error'=>'invalid_request']];unset($query['option'],$query['task']);
        if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)($server['HTTP_AUTHORIZATION']??''),$match))return [401,['ok'=>false,'error'=>'unauthorized']];
        try{
            if(!is_string($query['site_id']??null)||$query['site_id']!==$this->site||!is_string($query['operation']??null)||!preg_match('/^clone-[a-f0-9]{32}$/D',$query['operation'])||!in_array($query['action']??null,['attest','chunk'],true))throw new \InvalidArgumentException();$keys=['site_id','operation','action',...($query['action']==='chunk'?['index']:[])];if(array_diff(array_keys($query),$keys)||array_diff($keys,array_keys($query)))throw new \InvalidArgumentException();
            $index=null;if($query['action']==='chunk'){if(!is_scalar($query['index'])||!preg_match('/^(?:0|[1-9][0-9]{0,3})$/D',(string)$query['index'])||(int)$query['index']>8193)throw new \InvalidArgumentException();$index=(int)$query['index'];}
            $result=$provider($query['action'],$query['operation'],$match[1],$index);return [200,['ok'=>true,'site_id'=>$this->site,'action'=>$query['action'],'result'=>$result]];
        }catch(\InvalidArgumentException){return [400,['ok'=>false,'error'=>'invalid_request']];}catch(\Throwable){return [403,['ok'=>false,'error'=>'clone_transfer_denied']];}
    }
}
