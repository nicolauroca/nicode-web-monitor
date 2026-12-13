<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
final class CentralHealth
{
    public function __construct(private DatabaseInterface $db){}
    public function rotate(User $user,bool $confirmed):string{
        if($user->guest||$user->block||!$user->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Access denied',403);
        $token=bin2hex(random_bytes(32));$this->db->transactionStart(true);try{
            $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_nicodewebmonitor' FOR UPDATE")->loadResult();$p=new Registry($raw);$p->set('observer_hash',hash('sha256',$token));
            $this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($p->toString())." WHERE type='component' AND element='com_nicodewebmonitor'")->execute();$this->db->transactionCommit(true);return $token;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function read(array $server,array $query):array{
        if(!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true))return [403,['ok'=>false]];
        if(($server['REQUEST_METHOD']??'')!=='GET'||array_diff(array_keys($query),['option','task']))return [405,['ok'=>false]];
        $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_nicodewebmonitor'")->loadResult();$p=new Registry($raw);$hash=$p->get('observer_hash','');
        if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)($server['HTTP_AUTHORIZATION']??''),$m)||!hash_equals($hash,hash('sha256',$m[1])))return [401,['ok'=>false]];
        $state=(new MonitoringSetup($this->db))->status();return [200,['ok'=>true,'schema'=>1,'observed_at'=>time(),'scheduler'=>$state['state']]];
    }
}
