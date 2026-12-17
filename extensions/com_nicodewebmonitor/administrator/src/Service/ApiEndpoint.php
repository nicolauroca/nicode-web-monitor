<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;

/** JSON only, independent authentication, strict resources and field whitelists. */
final class ApiEndpoint
{
    public function __construct(private DatabaseInterface $db,private string $secret){}
    public function handle(array $server,array $query,#[\SensitiveParameter] string $body):array
    {
        $keys=new ApiKeys($this->db);$key=null;$action='request';$status=500;
        try{
            if(!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true))return [403,['ok'=>false,'error'=>'https_required']];
            $budget=(new RequestBudget($this->db,'central',$this->secret))->consume('api',(string)($server['REMOTE_ADDR']??''));if(!$budget['ok'])return [429,['ok'=>false,'error'=>'rate_limited','retry_after'=>$budget['retry_after']]];
            $key=$keys->authenticate((string)($server['HTTP_AUTHORIZATION']??''));$keys->prune();
            if(($server['HTTP_ORIGIN']??'')!==''||strlen($body)>16384)throw new \RuntimeException('api_invalid_request',400);
            if(array_diff(array_keys($query),['option','task','route','page']))throw new \InvalidArgumentException('api_invalid_request');
            $route=$query['route']??'v1';if(!is_string($route)||strlen($route)>200||!preg_match('/^v1(?:\/[A-Za-z0-9_-]+)*$/D',$route))throw new \InvalidArgumentException('api_invalid_request');
            $method=$server['REQUEST_METHOD']??'';if(!in_array($method,['GET','POST'],true)){$status=405;return [405,['ok'=>false,'error'=>'method_not_allowed']];}
            $page=filter_var($query['page']??1,FILTER_VALIDATE_INT);if($page===false||$page<1||$page>100000)throw new \InvalidArgumentException('api_invalid_request');
            if($method==='GET'&&$body!=='')throw new \InvalidArgumentException('api_invalid_request');
            $input=[];if($method==='POST'){
                if(strtolower(trim(explode(';',$server['CONTENT_TYPE']??'')[0]))!=='application/json'||isset($query['page']))throw new \InvalidArgumentException('api_invalid_request');
                $input=json_decode($body,true,16,JSON_THROW_ON_ERROR);if(!is_array($input)||array_is_list($input))throw new \InvalidArgumentException('api_invalid_request');
            }
            $vault=new CredentialVault($this->secret);$commands=new ApiCommands($this->db,$vault,$keys);
            if($method==='GET'&&$route==='v1'){$action='discovery';$result=['version'=>1,'server_time'=>time(),'capabilities'=>['request_lookup','intent_hash'],'scopes'=>$key['scopes'],'expires_at'=>(int)$key['expires_at'],'commands'=>array_keys(ManagementApi::KINDS)];}
            elseif($method==='GET'&&$route==='v1/sites'){$action='sites';$keys->grant($key['id']);if(!in_array('sites.read',$key['scopes'],true))throw new \RuntimeException('api_forbidden',403);$rows=[];foreach($key['sites'] as $site){try{$keys->permit($key,$site,'sites.read');$r=$this->db->setQuery('SELECT id,label,base_url,connection_type FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if($r)$rows[]=$this->summary($r,$key['user'],$vault);}catch(\Throwable $e){if(!in_array((int)$e->getCode(),[403,404],true))throw $e;}}$result=['items'=>array_slice($rows,($page-1)*25,25),'page'=>$page,'pages'=>max(1,(int)ceil(count($rows)/25)),'total'=>count($rows)];}
            elseif($method==='GET'&&preg_match('/^v1\/sites\/([1-9][0-9]*)(?:\/(inventory|changes|incidents|quality|security|activity|updates|lifecycle|backups))?$/D',$route,$m)){
                $site=(int)$m[1];$resource=$m[2]??'sites';$action=$resource;$keys->permit($key,$site,['updates'=>'updates.queue','lifecycle'=>'lifecycle.queue','backups'=>'backups.create'][$resource]??$resource.'.read');$u=$key['user'];
                $result=match($resource){
                    'sites'=>$this->summary($this->db->setQuery('SELECT id,label,base_url,connection_type FROM #__nwm_sites WHERE id='.$site)->loadAssoc(),$u,$vault),
                    'inventory'=>(new SiteRegistry($this->db,$vault,$u))->latest($site),
                    'changes'=>$this->changes($site,$u,$page),
                    'quality'=>(new QualityCoordinator($this->db,$vault,$u))->history($site,$page),
                    'updates'=>['items'=>(new UpdateCoordinator($this->db,$vault,$u))->recent($site)],
                    'lifecycle'=>['items'=>$this->lifecycle($site,$u,$vault)],
                    'backups'=>(new GuidedMaintenance($this->db,$vault,$u,new ControlClient(timeoutMs:5000)))->call($site,'backups','backup_profiles'),
                    'security'=>['items'=>(new SecurityCoordinator($this->db,$vault,$u))->history($site)],
                    'activity'=>(new AdminActivity($this->db,$vault,$u))->history($site,$page),
                    'incidents'=>['items'=>array_values(array_filter((new Incidents($this->db,$u))->recent($site),fn($e)=>$this->incident($key,$site,$e['code'],$keys)))],
                };
            }
            elseif($method==='POST'&&$route==='v1/commands'){$action='command_prepare';$result=$commands->create($key,(string)($server['HTTP_IDEMPOTENCY_KEY']??''),$input,(string)($server['HTTP_X_NICODE_INTENT']??''));}
            elseif($method==='GET'&&preg_match('/^v1\/requests\/([A-Za-z0-9_-]{16,80})$/D',$route,$m)){$action='request_lookup';$result=$commands->lookup($key,$m[1]);}
            elseif(preg_match('/^v1\/commands\/([a-f0-9]{32})(?:\/(confirm|cancel))?$/D',$route,$m)){
                $action='command_'.($m[2]??'read');$result=match(true){$method==='GET'&&!isset($m[2])=>$commands->view($key,$m[1]),$method==='POST'&&($m[2]??'')==='confirm'=>$commands->confirm($key,$m[1],$input),$method==='POST'&&($m[2]??'')==='cancel'=>$commands->cancel($key,$m[1],$input),default=>throw new \RuntimeException('api_not_found',404)};
            }else throw new \RuntimeException('api_not_found',404);
            $this->db->setQuery('UPDATE #__nwm_api_keys SET last_at='.time().' WHERE id='.$this->db->quote($key['id']))->execute();$status=200;return [200,['ok'=>true,'api_version'=>1,'result'=>$result]];
        }catch(\JsonException|\InvalidArgumentException){$status=400;return [400,['ok'=>false,'error'=>'api_invalid_request']];}
        catch(\Throwable $e){$status=in_array((int)$e->getCode(),[400,401,403,404,409],true)?(int)$e->getCode():409;$code=isset(ManagementApi::ERRORS[$e->getMessage()])?$e->getMessage():($status===403?'api_forbidden':'api_operation_blocked');return [$status,['ok'=>false,'error'=>$code]];}
        finally{if($key)try{$keys->audit($key['id'],$action,$status,(int)$key['actor']);}catch(\Throwable){}}
    }
    private function changes(int $site,\Joomla\CMS\User\User $user,int $page):array{$r=(new InventoryChanges($this->db,$user))->listing($site,'all',$page);$r['items']=$r['rows'];unset($r['rows']);return $r;}
    private function lifecycle(int $site,\Joomla\CMS\User\User $user,CredentialVault $vault):array
    {
        $service=new LifecycleCoordinator($this->db,$vault,$user);$out=[];
        foreach($service->rows() as $r)if((int)$r['site']===$site){$hash='';try{$hash=$service->approvalHash($r['operation']);}catch(\Throwable){}$out[]=['operation'=>$r['operation'],'intent'=>$r['intent'],'status'=>$r['status'],'updated_at'=>(int)$r['updated_at'],'plan'=>$r['receipt']['plan']??null,'approval_hash'=>$hash];}return $out;
    }
    private function summary(?array $row,\Joomla\CMS\User\User $user,CredentialVault $vault):array{if(!$row)throw new \RuntimeException('api_not_found',404);$row['id']=(int)$row['id'];$s=(new SiteRegistry($this->db,$vault,$user))->find((int)$row['id']);$row['check_state']=$s['check_state'];$row['inventory_received_at']=$s['inventory_received_at']===null?null:(int)$s['inventory_received_at'];return $row;}
    private function incident(array $key,int $site,string $code,ApiKeys $keys):bool
    {
        $scope=str_starts_with($code,'admin_')?'activity.read':(str_starts_with($code,'security_')||$code==='extension_vulnerabilities'?'security.read':($code==='quality'?'quality.read':'incidents.read'));try{$keys->permit($key,$site,$scope);return true;}catch(\Throwable $e){if(!in_array((int)$e->getCode(),[403,404],true))throw $e;return false;}
    }
}
