<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Local CLI alone opens scheduled windows. Remote calls cannot attest quiescence. */
final class AutomaticWindow
{
    public function __construct(private DatabaseInterface $db,private array $settings){}
    private function path():string{
        $root=$this->settings['update_storage']??'';BackupEndpoint::privateDirectory($root,JPATH_ROOT);return $root.'/automatic-window.json';
    }
    public function state():?array{
        $file=$this->path();if(!file_exists($file)&&!is_link($file))return null;
        if(!is_file($file)||is_link($file)||filesize($file)>8192)throw new \RuntimeException('automatic_window_invalid');
        $s=json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR);
        if(!is_array($s)||!is_string($s['id']??null)||!preg_match('/^[a-f0-9]{64}$/D',$s['id'])||!in_array($s['state']??'', ['available','opening','active','closing','finished','uncertain'],true)
            ||!is_int($s['until']??null)||!is_bool($s['was_offline']??null)||!preg_match('/^[a-f0-9]{64}$/D',$s['before']??'')||!preg_match('/^[a-f0-9]{64}$/D',$s['offline_hash']??'')
            ||!is_string($s['operation']??null)||($s['operation']!==''&&!preg_match('/^automatic-[a-f0-9]{32}$/D',$s['operation'])))throw new \RuntimeException('automatic_window_invalid');
        return $s;
    }
    private function write(array $state):void{
        $path=$this->path();$tmp=$path.'.'.bin2hex(random_bytes(12));$f=fopen($tmp,'xb');if(!$f)throw new \RuntimeException('automatic_window_unavailable');
        try{$bytes=json_encode($state,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('automatic_window_not_durable');}finally{fclose($f);}
        try{if(!rename($tmp,$path))throw new \RuntimeException('automatic_window_unavailable');}finally{if(is_file($tmp))unlink($tmp);}
    }
    public function locked(\Closure $action):mixed{
        $path=dirname($this->path()).'/automatic.lock';if(is_link($path))throw new \RuntimeException('automatic_window_unavailable');$f=fopen($path,'c');
        if(!$f||!flock($f,LOCK_EX|LOCK_NB)){if($f)fclose($f);throw new \RuntimeException('automatic_window_busy');}
        try{return $action();}finally{flock($f,LOCK_UN);fclose($f);}
    }
    public function policy():array{
        $p=AutomaticUpdatePolicy::clean($this->settings['automatic_policy']??[]);
        $actor=new User($p['actor']);
        if($actor->guest||$actor->block||!$actor->authorise('core.admin')||$p['expires_at']<=time()
            ||!hash_equals($p['update_hash'],(string)($this->settings['update_token_hash']??''))||!hash_equals($p['automatic_hash'],(string)($this->settings['automatic_token_hash']??'')))throw new \RuntimeException('automatic_consent_required');
        return $p;
    }
    public function extension(int $id):array{
        $p=$this->policy();$expected=null;foreach($p['extensions'] as $item)if($item['id']===$id)$expected=$item;
        $row=$this->db->setQuery('SELECT extension_id,type,element,folder,client_id,package_id,protected,locked,manifest_cache FROM #__extensions WHERE extension_id='.$id)->loadAssoc();
        if(!$expected||!$row||(int)$row['protected']||(int)$row['locked']||$expected!==['id'=>(int)$row['extension_id'],'type'=>$row['type'],'element'=>$row['element'],'folder'=>$row['folder'],'client_id'=>(int)$row['client_id'],'package_id'=>(int)$row['package_id']])throw new \RuntimeException('automatic_extension_changed');
        return $expected;
    }
    public function status():array{
        try{$p=$this->policy();}catch(\Throwable){return ['allowed'=>false];}
        $window=AutomaticUpdatePolicy::window($p,time());$state=$this->state();
        $names=[];$ids=array_column($p['extensions'],'id');foreach($this->db->setQuery('SELECT extension_id,name FROM #__extensions WHERE extension_id IN ('.implode(',',$ids).')')->loadAssocList() as $item)$names[(int)$item['extension_id']]=mb_substr($item['name'],0,160);
        return ['allowed'=>true,'consent'=>AutomaticUpdatePolicy::summary($p),'names'=>$names,'window'=>$window,
            'active'=>$window&&$state&&$state['id']===$window['id']&&in_array($state['state'],['available','active'],true),
            'operation'=>$state&&$window&&$state['id']===$window['id']?$state['operation']:'',
            'state'=>$state['state']??'waiting','last'=>$state?['period'=>$state['id'],'operation'=>$state['operation'],'outcome'=>$state['outcome']??'']:null];
    }
    public function begin(string $revision,string $period,int $id,string $from,string $to):array{
        return $this->locked(function()use($revision,$period,$id,$from,$to){
            $p=$this->policy();$this->extension($id);$w=AutomaticUpdatePolicy::window($p,time());$s=$this->state();
            if(!hash_equals($p['revision'],$revision)||!$w||$w['id']!==$period||!$s||$s['id']!==$period||$s['state']!=='available'||$w['until']<time()+300||!AutomaticUpdatePolicy::version($from,$to,$p['level']))throw new \RuntimeException('automatic_window_required');
            $s['operation']='automatic-'.bin2hex(random_bytes(16));$s['offer']=['id'=>$id,'from'=>$from,'to'=>$to];$s['revision']=$revision;$s['state']='opening';$this->write($s);
            return ['operation'=>$s['operation'],'status'=>'opening'];
        });
    }
    public function claim(string $revision,string $period,int $id,string $from,string $to):array{
        $p=$this->policy();$this->extension($id);$w=AutomaticUpdatePolicy::window($p,time());$s=$this->state();
        if(!hash_equals($p['revision'],$revision)||!$w||$w['id']!==$period||!$s||$s['id']!==$period||$s['state']!=='active'||$w['until']<time()+120
            ||($s['offer']??null)!==['id'=>$id,'from'=>$from,'to'=>$to]||!AutomaticUpdatePolicy::version($from,$to,$p['level'])||!(bool)Factory::getConfig()->get('offline'))throw new \RuntimeException('automatic_window_required');
        return ['operation'=>$s['operation'],'until'=>$w['until'],'authority'=>['revision'=>$revision,'period'=>$period,'automatic_hash'=>$p['automatic_hash'],'update_hash'=>$p['update_hash']]];
    }
    public function assertPermit(array $permit):void{
        $a=$permit['automatic']??null;if(!is_array($a))throw new \RuntimeException('automatic_consent_required');
        $p=$this->policy();$w=AutomaticUpdatePolicy::window($p,time());$s=$this->state();$this->extension((int)($permit['plan']['extension_id']??0));
        if($a!==['revision'=>$p['revision'],'period'=>$w['id']??'','automatic_hash'=>$p['automatic_hash'],'update_hash'=>$p['update_hash']]
            ||!$w||!$s||$s['id']!==$w['id']||$s['state']!=='active'||$s['operation']!==($permit['operation']??'')
            ||!AutomaticUpdatePolicy::version($permit['plan']['from']??'',$permit['plan']['to']??'',$p['level']))throw new \RuntimeException('automatic_consent_changed');
        if(!hash_equals($s['offline_hash'],hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php')))throw new \RuntimeException('automatic_configuration_changed');
    }
    /** A fresh DB read at dispatch prevents an old object retaining revoked consent. */
    public static function check(DatabaseInterface $db,array $permit):void{
        if(!isset($permit['automatic']))return;
        $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();
        (new self($db,json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR)))->assertPermit($permit);
    }
    private function finish(array $s,string $outcome='cancelled'):void{
        $s['outcome']=$outcome;
        $file=JPATH_CONFIGURATION.'/configuration.php';$config=Factory::getConfig();
        if(!$s['was_offline']){
            // Never overwrite another administrator's concurrent configuration change.
            if(!hash_equals($s['offline_hash'],hash_file('sha256',$file))){$s['state']='uncertain';$this->write($s);return;}
            $s['state']='closing';$next=new Registry($config->toArray());$next->set('offline',false);$s['online_hash']=hash('sha256',$next->toString('PHP',['class'=>'JConfig','closingtag'=>false]));$this->write($s);
            SafeConfiguration::apply($file,$config,$s['offline_hash'],['offline'=>false]);
        }
        $s['state']='finished';$this->write($s);
    }
    /** Local root recovery only; an installed/uncertain journal can never be cancelled as unsent. */
    public function abort(string $period):void{
        $this->locked(function()use($period){
            $s=$this->state();if(!$s||!hash_equals($s['id'],$period))throw new \RuntimeException('Window changed');
            if($s['state']==='finished')return;
            $root=dirname($this->path());$op=$s['operation'];
            foreach(['prepared','journal'] as $name)BackupEndpoint::privateDirectory($root.'/'.$name,JPATH_ROOT);
            if($op===''){$s['state']='finished';$s['outcome']='cancelled';$this->write($s);return;}
            if(is_dir($root.'/journal/'.$op))throw new \RuntimeException('Read the existing installation first');
            $dir=$root.'/prepared/'.$op;
            if(is_file($dir.'/queued.json')){
                $dispatch=new ExtensionDispatch($this->db,$this->settings);$receipt=$dispatch->status($op);$dispatch->cancel($op,DeploymentPlan::hash($receipt['plan']));
            }
            (new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT))->run('extension:'.$op,function()use($dir,$op,$s){
                if(is_dir(dirname($this->path()).'/journal/'.$op))throw new \RuntimeException('Execution already reserved');
                if(is_file($dir.'/permit.json')&&!is_file($dir.'/cancelled.json')){
                    if(is_link($dir)||is_link($dir.'/permit.json')||filesize($dir.'/permit.json')>65536)throw new \RuntimeException('Invalid preparation');
                    $permit=json_decode(file_get_contents($dir.'/permit.json'),true,32,JSON_THROW_ON_ERROR);
                    $receipt=UpdateCancellation::validate(['operation'=>$op,'status'=>'cancelled','plan'=>array_intersect_key($permit['plan'],array_flip(['extension_id','from','to','package_sha256']))],$op);
                    $f=fopen($dir.'/cancelled.json','xb');if(!$f)throw new \RuntimeException('Cancellation unavailable');
                    try{$bytes=json_encode($receipt,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('Cancellation not durable');}finally{fclose($f);}
                }
                if(empty($s['opening_reserved'])){$next=$s;$next['state']='finished';$next['outcome']='cancelled';$this->write($next);}else $this->finish($s);
                return ['status'=>'cancelled'];
            });
        });
    }
    /** A local reviewed closure never changes configuration or guesses the outcome of an installer. */
    public function resolve(string $period,string $configurationHash):void{
        $this->locked(function()use($period,$configurationHash){
            $s=$this->state();$file=JPATH_CONFIGURATION.'/configuration.php';
            if(!$s||$s['id']!==$period||$s['state']!=='uncertain'||!preg_match('/^[a-f0-9]{64}$/D',$configurationHash)||!hash_equals($configurationHash,hash_file('sha256',$file)))throw new \RuntimeException('Review the current local configuration');
            $op=$s['operation'];$root=dirname($this->path());foreach(['prepared','journal'] as $name)BackupEndpoint::privateDirectory($root.'/'.$name,JPATH_ROOT);
            $receipt=null;
            if($op!==''&&is_dir($root.'/journal/'.$op)){
                $receipt=(new NativeExtensionUpdate($this->db,$root,JPATH_ROOT,(bool)Factory::getConfig()->get('offline'),$this->settings['maintenance_storage']))->handle($op,false);
                if(($receipt['status']??'')!=='updated')throw new \RuntimeException('Resolve the uncertain installation first');
            }elseif($op!==''&&is_file($root.'/prepared/'.$op.'/permit.json')){
                $receipt=UpdateCancellation::read($root.'/prepared/'.$op,$op);if(!$receipt)throw new \RuntimeException('Cancel the unstarted preparation first');
            }
            $gate=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);$owner=$gate->currentOwner();
            $finish=function()use($s,$receipt,$configurationHash,$file):array{
                if(!hash_equals($configurationHash,hash_file('sha256',$file)))throw new \RuntimeException('Configuration changed');
                $s['state']='finished';$s['outcome']=$receipt['status']??'cancelled';$this->write($s);
                return ['status'=>$s['outcome']==='updated'?'updated':'cancelled'];
            };
            if($owner!==null){if(!$receipt||$owner!=='extension:'.$op)throw new \RuntimeException('Maintenance still reserved');$gate->run($owner,$finish);}else $finish();
        });
    }
    /** Must be called before and after independent CLI execution. No remote endpoint opens windows. */
    public function tick():void{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent CLI required');
        $key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Connection busy');
        try{
        $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();
        $current=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
        if(($current['update_storage']??'')!==($this->settings['update_storage']??''))throw new \RuntimeException('Automatic storage changed');$this->settings=$current;
        $this->locked(function(){
            $s=$this->state();$file=JPATH_CONFIGURATION.'/configuration.php';$config=Factory::getConfig();
            // A crash can persist closure before releasing its gate. Require a local
            // receipt review instead of silently abandoning or taking over that owner.
            if($s&&$s['state']==='finished'&&$s['operation']!==''){
                $gate=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);
                if($gate->currentOwner()==='extension:'.$s['operation']){$s['state']='uncertain';$this->write($s);return;}
            }
            if($s&&$s['state']==='closing'){
                if(hash_equals($s['online_hash']??'',hash_file('sha256',$file))){$s['state']='finished';$this->write($s);}else $this->finish($s,$s['outcome']??'cancelled');return;
            }
            if($s&&$s['state']==='uncertain')return;
            if($s&&$s['state']==='active'){
                if($s['operation']!==''){
                    $dir=dirname($this->path());$journal=$dir.'/journal/'.$s['operation'];
                    if(is_dir($journal)){
                        $receipt=(new NativeExtensionUpdate($this->db,$dir,JPATH_ROOT,true,$this->settings['maintenance_storage']))->handle($s['operation'],false);
                        if(($receipt['status']??'')==='updated'){$this->finish($s,'updated');return;}
                        $s['state']='uncertain';$this->write($s);return;
                    }
                    if(is_file($dir.'/prepared/'.$s['operation'].'/cancelled.json')){$this->finish($s);return;}
                }
                if(!hash_equals($s['offline_hash'],hash_file('sha256',$file))){$s['state']='uncertain';$this->write($s);return;}
                if($s['until']<=time()){
                    $gate=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);
                    if($gate->currentOwner()!==null){$s['state']='uncertain';$this->write($s);return;}
                    $this->finish($s);
                }return;
            }
            $p=$this->policy();$w=AutomaticUpdatePolicy::window($p,time());if(!$w||$w['until']<time()+300||($s&&$s['id']===$w['id']&&in_array($s['state'],['finished','available'],true)))return;
            $gate=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);$owner=$gate->currentOwner();if($owner!==null&&(! $s||$s['state']!=='opening'||$owner!=='extension:'.$s['operation']))return;
            if(!$s||in_array($s['state'],['finished','available'],true)){
                $s=['id'=>$w['id'],'until'=>$w['until'],'state'=>'available','operation'=>'','was_offline'=>(bool)$config->get('offline'),
                    'before'=>hash_file('sha256',$file),'offline_hash'=>hash_file('sha256',$file)];$this->write($s);return;
            }
            if($s['state']==='opening'){
                if(($s['revision']??'')!==$p['revision']||$s['id']!==$w['id'])throw new \RuntimeException('automatic_consent_changed');
                // Persist the exact before/after hashes before the first configuration write.
                if(empty($s['opening_reserved'])){
                    $next=new Registry($config->toArray());$next->set('offline',true);$s['was_offline']=(bool)$config->get('offline');
                    $s['before']=hash_file('sha256',$file);$s['offline_hash']=hash('sha256',$next->toString('PHP',['class'=>'JConfig','closingtag'=>false]));$s['opening_reserved']=true;$this->write($s);
                }
                $gate->run('extension:'.$s['operation'],function()use(&$s,$file,$config){
                    if(!$s['was_offline']&&!hash_equals($s['offline_hash'],hash_file('sha256',$file)))SafeConfiguration::apply($file,$config,$s['before'],['offline'=>true]);
                    if($s['was_offline'])$s['offline_hash']=hash_file('sha256',$file);
                    $s['state']='active';$this->write($s);return ['status'=>'complete'];
                });
            }
        });
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
}
