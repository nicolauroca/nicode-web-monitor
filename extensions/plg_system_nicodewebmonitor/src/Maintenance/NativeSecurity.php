<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Durable CLI observation. HTTP queues/reads; reference recognition never edits a site file. */
final class NativeSecurity
{
    private SecurityStore $store;
    public function __construct(private DatabaseInterface $db,private array $settings,private ?\Closure $referenceFactory=null,private ?\Closure $avFactory=null){$this->store=new SecurityStore($settings['security_storage']??'');}
    private function scope():array{$s=$this->settings['security_scopes']??[];if(!is_array($s)||array_keys($s)!==SecurityContract::SCOPES)throw new \RuntimeException('security_not_prepared');foreach($s as $v)if(!is_bool($v))throw new \RuntimeException('security_not_prepared');return $s;}
    private function authorized(bool $local=false):void{
        $u=new User((int)($this->settings['security_runner']??0));if($u->guest||$u->block||!$u->authorise('core.admin')||!preg_match('/^[a-f0-9]{64}$/D',$this->settings['security_revision']??'')||(!$local&&!preg_match('/^[a-f0-9]{64}$/D',$this->settings['security_token_hash']??'')))throw new \RuntimeException('security_not_prepared');$this->scope();
    }
    private function antivirus():SecurityAntivirus{return $this->avFactory?($this->avFactory)():new SecurityAntivirus($this->settings['security_clamav']??'',$this->settings['security_clamav_database']??'');}
    private function avFacts():array{
        $base=['mode'=>$this->scope()['malware']?'heuristic':'off','engine'=>$this->scope()['malware']?'Nicode static indicators '.SecuritySignatures::VERSION:'','database_at'=>0,'fresh'=>false,'fingerprint'=>''];
        if($this->scope()['malware']&&!empty($this->settings['security_clamav']))$base=$this->antivirus()->facts();return $base;
    }
    public function options(bool $local=false):array{
        $this->authorized($local);$baseline=$this->store->read('baseline.json',['revision'=>'','files'=>[]]);$facts=$this->avFacts();unset($facts['fingerprint']);
        return ['revision'=>$this->settings['security_revision'],'scopes'=>$this->scope(),'av'=>$facts,'baseline_files'=>count($baseline['files']),'baseline_at'=>(int)($baseline['updated_at']??0),'limits'=>['files'=>SecurityContract::MAX_FILES,'findings'=>SecurityContract::MAX_FINDINGS,'bytes_per_file'=>16777216]];
    }
    private function stopped(string $op):bool{return isset($this->store->read('cancelled.json',[])[$op]);}
    private function controls(\Closure $f):mixed{
        $key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('security_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function start(string $op,int $issuedAt,string $revision,bool $local=false):array{
        SecurityContract::operation($op);$this->authorized($local);
        return $this->store->locked(function()use($op,$issuedAt,$revision,$local){$old=$this->store->read('scan.json',[]);if(($old['operation']??'')===$op)return $this->public($old);$history=$this->store->read('history.json',[]);if(isset($history[$op]))return SecurityContract::receipt($history[$op],$op);
            if($issuedAt<time()-600||$issuedAt>time()+60||!hash_equals($this->settings['security_revision'],$revision))throw new \RuntimeException('security_scope_changed');
            if($old&&(in_array($old['status'],['queued','discovering','scanning','verifying'],true)||in_array($old['review']['state'],['queued','verifying'],true)))throw new \RuntimeException('security_busy');
            $baseline=$this->store->read('baseline.json',['revision'=>'','files'=>[],'groups'=>[]]);$facts=$this->avFacts();$catalog=(new SecurityOwnership($this->db))->catalog();
            $r=['operation'=>$op,'status'=>$this->stopped($op)?'cancelled':'queued','version'=>JVERSION,'created_at'=>time(),'completed_at'=>0,'last_tick'=>0,'checked'=>0,'total'=>0,'discovery_errors'=>0,
                'counts'=>array_fill_keys(SecurityContract::COUNTS,0),'signals'=>['signature'=>0,'suspicious'=>0],'findings'=>[],'groups'=>[],'scopes'=>$this->scope(),
                'av'=>array_intersect_key($facts,array_flip(['mode','engine','database_at','fresh']))+['checked'=>0,'errors'=>0,'skipped'=>0,'rule_checked'=>0,'rule_skipped'=>0],'review'=>['state'=>'none','reason'=>'','completed_at'=>0],'review_hash'=>str_repeat('0',64),'coverage'=>'pending','reason'=>'',
                '_credential'=>$local?'':$this->settings['security_token_hash'],'_local'=>$local,'_scope_revision'=>$revision,'_catalog'=>$catalog,'_baseline_revision'=>$baseline['revision'],'_av_fingerprint'=>$facts['fingerprint'],
                '_source'=>null,'_directories'=>[''],'_frame'=>null,'_dir_stamps'=>[],'_plan'=>[],'_cursor'=>0,'_observations'=>[],'_groups'=>[],'_accepted_groups'=>[]];
            if($r['status']==='cancelled')$r['completed_at']=time();$this->store->write('scan.json',$r);return $this->public($r);
        });
    }
    private function public(array $r):array{$r['groups']=array_values(array_map(static fn($g)=>array_intersect_key($g,array_flip(['id','label','files','reviewable','reviewed'])),array_slice($r['_groups']??[],0,200,true)));return SecurityContract::receipt($r,$r['operation']);}
    public function current():?array{$r=$this->store->read('scan.json',[]);return $r?$this->public($r):null;}
    public function status(string $op):array{
        SecurityContract::operation($op);$r=$this->store->read('scan.json',[]);if(($r['operation']??'')===$op)return $this->public($r);$history=$this->store->read('history.json',[]);return isset($history[$op])?SecurityContract::receipt($history[$op],$op):throw new \RuntimeException('security_record_unavailable');
    }
    /** Independent short lock permits a stop request while the CLI is in ClamAV. */
    public function cancel(string $op):array{
        SecurityContract::operation($op);$this->controls(function()use($op){$all=$this->store->read('cancelled.json',[]);foreach($all as $key=>$at)if($at<time()-86400)unset($all[$key]);if(count($all)>5000)throw new \RuntimeException('security_busy');$all[$op]=time();$this->store->write('cancelled.json',$all);});
        try{$r=$this->status($op);$r['reason']='security_stop_requested';return $r;}catch(\Throwable){$now=time();return SecurityContract::receipt(['operation'=>$op,'status'=>'cancelled','version'=>JVERSION,'created_at'=>$now,'completed_at'=>$now,'last_tick'=>0,'checked'=>0,'total'=>0,'discovery_errors'=>0,'counts'=>array_fill_keys(SecurityContract::COUNTS,0),'signals'=>['signature'=>0,'suspicious'=>0],'findings'=>[],'groups'=>[],'scopes'=>$this->scope(),'av'=>['mode'=>'off','engine'=>'','fresh'=>false,'database_at'=>0,'checked'=>0,'errors'=>0,'skipped'=>0,'rule_checked'=>0,'rule_skipped'=>0],'review'=>['state'=>'none','reason'=>'','completed_at'=>0],'review_hash'=>str_repeat('0',64),'coverage'=>'incomplete','reason'=>'security_stop_requested'],$op);}
    }
    private function freshPermit(array $r,bool $review=false):void{
        $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();$p=$raw!==null?json_decode($raw,true,32,JSON_THROW_ON_ERROR):[];
        $local=$review?($r['_review']['local']??$r['_local']):$r['_local'];$u=new User((int)($p['security_runner']??0));
        if($u->guest||$u->block||!$u->authorise('core.admin')||($p['security_revision']??'')!==$r['_scope_revision']||(!$local&&($p['security_token_hash']??'')!==$r['_credential'])||(!$local&&$review&&($p['security_scopes']['remote_review']??false)!==true))throw new \RuntimeException('security_permission_revoked');
        if($this->stopped($r['operation']))throw new \RuntimeException('security_cancelled');
        if(JVERSION!==$r['version']||(new SecurityOwnership($this->db))->catalog()['fingerprint']!==$r['_catalog']['fingerprint'])throw new \RuntimeException('security_identity_changed');
    }
    private function includePath(string $path,array $r,array $official):bool{
        if(!SecurityContract::eligible($path,$r['scopes']))return false;$owner=SecurityOwnership::identify($path,$r['_catalog'],$official,$r['version']);
        return $owner['basis']==='official'?$r['scopes']['core']:($owner['id']===hash('sha256','unassigned')?$r['scopes']['added']:$r['scopes']['extensions']);
    }
    private function discover(array &$r,array $official,int $budgetMs):void{
        $deadline=hrtime(true)+$budgetMs*1000000;$entries=0;
        while($r['_directories']||$r['_frame']!==null){
            if($r['_frame']===null){$dir=array_shift($r['_directories']);try{$list=SecurityFiles::directory(JPATH_ROOT,$dir);$r['_dir_stamps'][$dir]=$list['stamp'];$r['_frame']=['path'=>$dir,'names'=>$list['names'],'position'=>0];}catch(\Throwable){$r['discovery_errors']++;continue;}}
            $frame=&$r['_frame'];while($frame['position']<count($frame['names'])){
                if(++$entries>1500||hrtime(true)>$deadline){unset($frame);return;}$name=$frame['names'][$frame['position']++];$relative=$frame['path']!==''?$frame['path'].'/'.$name:$name;
                if(SecurityContract::excluded($relative))continue;$path=JPATH_ROOT.'/'.$relative;clearstatcache(true,$path);
                if(!is_link($path)&&is_dir($path)){
                    try{SecurityFiles::resolve(JPATH_ROOT,$relative,true);if(count(explode('/',$relative))>32||count($r['_directories'])+count($r['_dir_stamps'])>20000)throw new \RuntimeException();$r['_directories'][]=$relative;}catch(\Throwable){$r['discovery_errors']++;}continue;
                }
                if($this->includePath($relative,$r,$official))$r['_plan'][$relative]=true;if(count($r['_plan'])>SecurityContract::MAX_FILES)throw new \RuntimeException('security_file_limit');
            }unset($frame);$r['_frame']=null;
        }
        $baseline=$this->store->read('baseline.json',['revision'=>'','files'=>[],'groups'=>[]]);if($baseline['revision']!==$r['_baseline_revision'])throw new \RuntimeException('security_review_changed');
        foreach(array_keys($official) as $path)if($this->includePath($path,$r,$official))$r['_plan'][$path]=true;
        foreach($baseline['files'] as $path=>$observed){if(!$this->includePath($path,$r,$official))continue;$owner=SecurityOwnership::identify($path,$r['_catalog'],$official,$r['version']);if($owner['fingerprint']===$observed['fingerprint'])$r['_plan'][$path]=true;}
        if(count($r['_plan'])>SecurityContract::MAX_FILES)throw new \RuntimeException('security_file_limit');$r['_plan']=array_keys($r['_plan']);sort($r['_plan'],SORT_STRING);$r['total']=count($r['_plan']);$r['status']='scanning';
    }
    private function finding(array &$r,string $path,array $owner,string $kind,string $rule='',string $severity='warning'):void{
        $priority=['signature'=>100,'suspicious'=>90,'unsafe'=>80,'modified'=>70,'missing'=>70,'unreadable'=>60,'unstable'=>60,'too_large'=>60,'added'=>50,'unreviewed'=>10];
        if(count($r['findings'])>=SecurityContract::MAX_FINDINGS){$lowest=PHP_INT_MAX;$index=null;foreach($r['findings'] as $i=>$f){$p=$priority[$f['kind']]??0;if($p<$lowest){$lowest=$p;$index=$i;}}if(($priority[$kind]??0)<=$lowest)return;array_splice($r['findings'],$index,1);}
        $r['findings'][]=['id'=>substr(hash('sha256',$r['operation'].':'.$path.':'.$kind.':'.$rule),0,32),'path'=>$path,'group'=>$owner['id'],'kind'=>$kind,'rule'=>SecurityContract::text($rule,160),'severity'=>$severity];
    }
    private function record(array &$r,string $path,array $v,array $official,array $baseline):void{
        $owner=SecurityOwnership::identify($path,$r['_catalog'],$official,$r['version']);$key=$owner['id'];$r['_groups'][$key]??=$owner+['files'=>0,'reviewable'=>true,'reviewed'=>false];$r['_groups'][$key]['files']++;
        $prior=$baseline['files'][$path]??null;if($prior&&$prior['fingerprint']!==$owner['fingerprint'])$prior=null;$expected=$official[$path]??null;
        if($v['state']==='observed'){
            if($expected&&$v['sha256']===$expected['sha256']&&$v['bytes']===$expected['bytes'])$kind='official_match';
            elseif($prior&&($prior['sha256']??null)===$v['sha256']&&$prior['bytes']===$v['bytes'])$kind=$expected?'accepted':'baseline_match';
            elseif($expected||$prior)$kind='modified';
            elseif($owner['id']===hash('sha256','unassigned')||($baseline['groups'][$key]??'')===$owner['fingerprint'])$kind='added';else $kind='unreviewed';
        }elseif($v['state']==='missing'){$kind=$prior&&($prior['sha256']??null)===null?'accepted':($expected||$prior?'missing':'unstable');}
        else $kind=in_array($v['state'],['unsafe','unreadable','unstable','too_large'],true)?$v['state']:'unreadable';
        $r['counts'][$kind]++;$r['checked']++;if(!in_array($kind,['official_match','baseline_match','accepted'],true))$this->finding($r,$path,$owner,$kind);
        if(in_array($kind,['unsafe','unreadable','unstable','too_large'],true))$r['_groups'][$key]['reviewable']=false;
        foreach($v['signals']??[] as $signal){$r['signals'][$signal['kind']]++;$r['_groups'][$key]['reviewable']=false;$this->finding($r,$path,$owner,$signal['kind'],$signal['rule'],$signal['severity']);}
        if(($v['av_state']??'')==='error')$r['_groups'][$key]['reviewable']=false;
        if($r['scopes']['malware']&&$r['av']['mode']==='clamav'&&!$r['av']['fresh'])$r['_groups'][$key]['reviewable']=false;
        $r['_observations'][$path]=['state'=>$v['state'],'sha256'=>$v['sha256']??null,'bytes'=>$v['bytes']??0,'group'=>$key,'fingerprint'=>$owner['fingerprint'],'kind'=>$kind,'signals'=>count($v['signals']??[])];
    }
    private function cleanStages():void{foreach(new \DirectoryIterator($this->store->root) as $f)if(preg_match('/^stage-[a-f0-9]{32}\.bin$/D',$f->getFilename()))$this->store->remove($f->getFilename());}
    private function scan(array &$r,array $official,int $limit,int $budgetMs):void{
        $baseline=$this->store->read('baseline.json',['revision'=>'','files'=>[],'groups'=>[]]);if($baseline['revision']!==$r['_baseline_revision'])throw new \RuntimeException('security_review_changed');$batch=[];$stages=[];$bytes=0;$deadline=hrtime(true)+$budgetMs*1000000;
        try{
            for($i=0;$i<$limit&&$r['_cursor']<$r['total'];$i++){
                if($i>0&&(hrtime(true)>$deadline||$bytes>=16777216))break;$path=$r['_plan'][$r['_cursor']++];$key=substr(hash('sha256',$r['operation'].':'.$path),0,32);$stage=$r['av']['mode']==='clamav'?$this->store->file('stage-'.$key.'.bin'):null;
                $v=SecurityFiles::observe(JPATH_ROOT,$path,$r['scopes']['malware'],$stage);$batch[$key]=['path'=>$path,'value'=>$v];if($v['state']==='observed'){$bytes+=$v['bytes'];if($stage!==null)$stages[$key]=$stage;}
            }
            if($stages){try{$reply=$this->antivirus()->scan($stages);if($reply['facts']['fingerprint']!==$r['_av_fingerprint'])throw new \RuntimeException('security_signatures_changed');$r['av']['engine']=$reply['facts']['engine'];
                    foreach($stages as $key=>$stage){$v=&$batch[$key]['value'];$a=$reply['files'][$key];$again=SecurityFiles::observe(JPATH_ROOT,$batch[$key]['path'],false);if($again['state']!=='observed'||$again['sha256']!==$v['sha256'])$v['state']='unstable';
                        $v['av_state']=$a['state'];$v['signals']=[...($v['signals']??[]),...$a['signals']];if($a['state']==='checked')$r['av']['checked']++;else $r['av']['errors']++;unset($v);}
                }catch(\Throwable $e){if($e->getMessage()==='security_signatures_changed')throw $e;foreach($stages as $key=>$stage){$batch[$key]['value']['av_state']='error';$r['av']['errors']++;}$r['reason']=isset(SecurityContract::ERRORS[$e->getMessage()])?$e->getMessage():'security_av_scan_failed';}
            }
            foreach($batch as $v){if($r['scopes']['malware']){if($v['value']['heuristic_complete']??false)$r['av']['rule_checked']++;else $r['av']['rule_skipped']++;if($v['value']['state']==='observed'&&($r['av']['mode']==='heuristic'||($v['value']['av_state']??'')===''))$r['av']['skipped']++;}$this->record($r,$v['path'],$v['value'],$official,$baseline);}
        }finally{foreach($stages as $p)$this->store->remove(basename($p));}
        if($r['_cursor']===$r['total']){$r['status']='verifying';$r['_verify_dirs']=array_keys($r['_dir_stamps']);$r['_verify_cursor']=0;}
    }
    private function verifyDirectories(array &$r,int $limit):void{
        for($i=0;$i<$limit&&$r['_verify_cursor']<count($r['_verify_dirs']);$i++){$dir=$r['_verify_dirs'][$r['_verify_cursor']++];try{$path=SecurityFiles::resolve(JPATH_ROOT,$dir,true);clearstatcache(true,$path?:JPATH_ROOT);$stamp=$path?@lstat($path):false;if(!$stamp||SecurityFiles::stamp($stamp)!==$r['_dir_stamps'][$dir])$r['discovery_errors']++;}catch(\Throwable){$r['discovery_errors']++;}}
        if($r['_verify_cursor']===count($r['_verify_dirs'])){$r['status']='complete';$r['completed_at']=time();$r['coverage']=!$r['total']||$r['discovery_errors']||array_sum(array_intersect_key($r['counts'],array_flip(['unsafe','unreadable','unstable','too_large'])))?'incomplete':'complete';
            if(count($r['_groups'])>200){$r['coverage']='incomplete';$r['reason']='security_file_limit';}if($r['coverage']!=='complete')foreach($r['_groups'] as &$g)$g['reviewable']=false;unset($g);$r['review_hash']=SecurityContract::hash([$r['operation'],$r['_scope_revision'],$r['_baseline_revision'],$r['_observations']]);}
    }
    private function save(array $r):array{
        $this->store->write('scan.json',$r);$public=$this->public($r);if(in_array($r['status'],['complete','failed','cancelled','revoked','interrupted'],true)){$history=$this->store->read('history.json',[]);unset($history[$r['operation']]);$history[$r['operation']]=$public;$this->store->write('history.json',array_slice($history,-20,null,true));}return $public;
    }
    public function tick(int $limit=150,int $budgetMs=2000):array{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent security CLI required');$limit=max(1,min(150,$limit));$budgetMs=max(10,min(2000,$budgetMs));
        return $this->store->locked(function()use($limit,$budgetMs){$r=$this->store->read('scan.json',[]);if(!$r)return ['status'=>'idle'];$r['last_tick']=time();$review=in_array($r['review']['state'],['queued','verifying'],true);if(!in_array($r['status'],['queued','discovering','scanning','verifying'],true)&&!$review)return $this->public($r);$gate=null;
            try{
                $this->freshPermit($r,$review);$this->cleanStages();
                if(!empty($this->settings['maintenance_storage'])){$m=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);$p=$this->settings['maintenance_storage'].'/maintenance.lock';if(is_link($p))throw new \RuntimeException('security_maintenance_busy');$gate=fopen($p,'c');if(!$gate||!flock($gate,LOCK_EX|LOCK_NB)||$m->currentOwner()!==null){$r['reason']='security_maintenance_busy';return $this->save($r);}}
                if($review){$this->reviewTick($r,$limit);return $this->save($r);}
                if($r['status']==='queued'){$ref=$r['scopes']['core']?(new SecurityReference($this->store,fixture:$this->referenceFactory))->obtain($r['version']):['files'=>[],'source'=>null];$r['_source']=$ref['source'];$r['status']='discovering';return $this->save($r);}
                $ref=$r['scopes']['core']?$this->store->read('reference.json'):['files'=>[],'source'=>null];if(($ref['source']??null)!==$r['_source'])throw new \RuntimeException('security_reference_unavailable');$official=$ref['files'];
                if($r['status']==='discovering')$this->discover($r,$official,$budgetMs);elseif($r['status']==='scanning')$this->scan($r,$official,$limit,$budgetMs);else $this->verifyDirectories($r,$limit);
                if($this->stopped($r['operation']))throw new \RuntimeException('security_cancelled');return $this->save($r);
            }catch(\Throwable $e){$reason=$e->getMessage();$reason=isset(SecurityContract::ERRORS[$reason])||$reason==='security_cancelled'?$reason:'security_scan_failed';
                if($review){$r['review']['state']='failed';$r['review']['reason']=$reason;}
                else{$r['status']=match($reason){'security_cancelled'=>'cancelled','security_permission_revoked'=>'revoked','security_identity_changed','security_signatures_changed'=>'interrupted',default=>'failed'};$r['completed_at']=time();$r['coverage']='incomplete';$r['reason']=$reason;}
                return $this->save($r);
            }finally{if(is_resource($gate)){flock($gate,LOCK_UN);fclose($gate);}}
        });
    }
    public function review(string $op,string $id,string $reviewHash,array $groups,string $reason,bool $local=false):array{
        SecurityContract::operation($op);$this->authorized($local);if(!$local&&!$this->scope()['remote_review'])throw new \RuntimeException('security_remote_review_denied');
        if(!preg_match('/^review-[a-f0-9]{32}$/D',$id)||!array_is_list($groups)||!$groups||count($groups)>20)throw new \RuntimeException('security_review_required');foreach($groups as $g)if(!is_string($g)||!preg_match('/^[a-f0-9]{64}$/D',$g))throw new \RuntimeException('security_review_required');$groups=array_values(array_unique($groups));sort($groups);$reason=SecurityContract::text($reason,240);if(mb_strlen($reason)<8)throw new \RuntimeException('security_review_required');
        return $this->store->locked(function()use($op,$id,$reviewHash,$groups,$reason,$local){$r=$this->store->read('scan.json');if($r['operation']!==$op)throw new \RuntimeException('security_review_changed');$request=SecurityContract::hash([$op,$id,$reviewHash,$groups,$reason,$local]);
            if(($r['_review']['id']??'')===$id){if(($r['_review']['request']??'')!==$request)throw new \RuntimeException('security_review_changed');return $this->public($r);}
            if($r['status']!=='complete'||$r['coverage']!=='complete'||!hash_equals($r['review_hash'],$reviewHash)||in_array($r['review']['state'],['queued','verifying'],true))throw new \RuntimeException('security_review_changed');if($r['completed_at']<time()-86400)throw new \RuntimeException('security_review_expired');
            foreach($groups as $g)if(($r['_groups'][$g]['reviewable']??false)!==true)throw new \RuntimeException('security_review_required');
            $targets=[];foreach($r['_observations'] as $path=>$v)if(in_array($v['group'],$groups,true))$targets[]=$path;
            $r['_review']=['id'=>$id,'request'=>$request,'groups'=>$groups,'reason'=>$reason,'local'=>$local,'targets'=>$targets,'cursor'=>0,'verified'=>[]];$r['review']=['state'=>'queued','reason'=>'','completed_at'=>0];return $this->save($r);
        });
    }
    private function reviewTick(array &$r,int $limit):void{
        $job=&$r['_review'];$baseline=$this->store->read('baseline.json',['revision'=>'','files'=>[],'groups'=>[],'audit'=>[]]);
        foreach($baseline['audit']??[] as $entry)if(($entry['request']??'')===$job['request']){$this->accepted($r,$baseline);unset($job);return;}
        if($baseline['revision']!==$r['_baseline_revision']||$r['completed_at']<time()-86400)throw new \RuntimeException('security_review_changed');$r['review']['state']='verifying';
        for($i=0;$i<$limit&&$job['cursor']<count($job['targets']);$i++){$path=$job['targets'][$job['cursor']++];$was=$r['_observations'][$path];$now=SecurityFiles::observe(JPATH_ROOT,$path,false);
            if($was['signals']||($was['state']==='missing'?$now['state']!=='missing':($now['state']!=='observed'||$now['sha256']!==$was['sha256']||$now['bytes']!==$was['bytes'])))throw new \RuntimeException('security_review_changed');$job['verified'][$path]=array_intersect_key($was,array_flip(['sha256','bytes','group','fingerprint']));}
        if($job['cursor']!==count($job['targets'])){unset($job);return;}unset($job);
        $this->controls(function()use(&$r,$baseline){$this->freshPermit($r,true);if($this->store->read('baseline.json',['revision'=>''])['revision']!==$baseline['revision'])throw new \RuntimeException('security_review_changed');$next=$baseline;
            foreach($next['files'] as $p=>$v)if(in_array($v['group'],$r['_review']['groups'],true))unset($next['files'][$p]);foreach($r['_review']['verified'] as $p=>$v)$next['files'][$p]=$v;
            foreach($r['_review']['groups'] as $g)$next['groups'][$g]=$r['_groups'][$g]['fingerprint'];$next['updated_at']=time();$next['revision']=bin2hex(random_bytes(32));$next['audit']=array_slice([...($next['audit']??[]),['id'=>$r['_review']['id'],'request'=>$r['_review']['request'],'operation'=>$r['operation'],'at'=>time(),'channel'=>$r['_review']['local']?'local':'central','reason'=>$r['_review']['reason'],'groups'=>$r['_review']['groups']]],-200);
            $this->store->write('baseline.json',$next);$this->accepted($r,$next);
        });
    }
    private function accepted(array &$r,array $baseline):void{
        $r['_baseline_revision']=$baseline['revision'];foreach($r['_review']['groups'] as $g){$r['_accepted_groups'][$g]=true;$r['_groups'][$g]['reviewable']=false;$r['_groups'][$g]['reviewed']=true;}$r['review']=['state'=>'accepted','reason'=>$r['_review']['reason'],'completed_at'=>time()];$r['_review']['verified']=[];$r['review_hash']=SecurityContract::hash([$r['operation'],$r['_scope_revision'],$r['_baseline_revision'],$r['_observations']]);
    }
    public function handle(string $action,array $fields):array{
        $this->authorized();return match($action){'security_options'=>$this->options(),'security_start'=>$this->start($fields['operation'],filter_var($fields['issued_at'],FILTER_VALIDATE_INT)?:0,$fields['scope_revision']),
            'security_status'=>$this->status($fields['operation']),'security_cancel'=>$this->cancel($fields['operation']),
            'security_review'=>$this->review($fields['operation'],$fields['review_id'],$fields['review_hash'],$fields['groups'],$fields['reason']),default=>throw new \InvalidArgumentException('Invalid security action')};
    }
}
