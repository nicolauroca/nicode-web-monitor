<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

/** Local ClamAV only, fixed arguments, official databases, no shell and no remove/quarantine options. */
final class SecurityAntivirus
{
    public function __construct(private string $executable,private string $database,private ?\Closure $execute=null){}
    private function paths():void{
        foreach([$this->executable,$this->database] as $path){if($path===''||str_contains($path,"\0")||!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',$path)||str_starts_with($path,'//')||is_link($path))throw new \RuntimeException('security_av_configuration');$real=realpath($path);if(!$real)throw new \RuntimeException('security_av_configuration');
            $current=$path;while(($parent=dirname($current))!==$current){if(is_link($current))throw new \RuntimeException('security_av_configuration');$current=$parent;}}
        if(!is_file($this->executable)||!is_dir($this->database)||!in_array(strtolower(basename($this->executable)),['clamscan','clamscan.exe'],true))throw new \RuntimeException('security_av_configuration');
        $web=strtolower(rtrim(str_replace('\\','/',realpath(JPATH_ROOT)),'/')).'/';foreach([$this->executable,$this->database] as $p)if(str_starts_with(strtolower(str_replace('\\','/',realpath($p))).'/',$web))throw new \RuntimeException('security_av_configuration');
    }
    public function facts():array{
        $this->paths();$headers=[];$date=0;$daily=false;
        foreach(['daily.cvd','daily.cld','main.cvd','main.cld'] as $name){$p=$this->database.'/'.$name;if(!file_exists($p))continue;if(is_link($p)||!is_file($p)||!is_readable($p))throw new \RuntimeException('security_av_database');$f=fopen($p,'rb');if(!$f)throw new \RuntimeException('security_av_database');try{$header=fread($f,512);}finally{fclose($f);}
            if(!is_string($header)||!str_starts_with($header,'ClamAV-VDB:'))throw new \RuntimeException('security_av_database');$parts=explode(':',trim($header));$headers[$name]=hash('sha256',$header);
            if(str_starts_with($name,'daily.')){$daily=true;$v=$parts[8]??'';if(ctype_digit($v)&&(int)$v>946684800&&(int)$v<=time()+86400)$date=max($date,(int)$v);}
        }
        if(!$daily)throw new \RuntimeException('security_av_database');
        return ['mode'=>'clamav','engine'=>'ClamAV','database_at'=>$date,'fresh'=>$date>0&&$date>=time()-7*86400,'fingerprint'=>SecurityContract::hash($headers)];
    }
    private function run(array $arguments,int $timeout):array{
        if($this->execute)return ($this->execute)($arguments,$timeout);
        if(PHP_SAPI!=='cli'||!function_exists('proc_open'))throw new \RuntimeException('security_av_unavailable');
        $p=proc_open($arguments,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_new_console'=>false]);if(!is_resource($p))throw new \RuntimeException('security_av_unavailable');fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$out='';$err='';$last=-1;$deadline=hrtime(true)+$timeout*1000000000;
        try{while(true){$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);if(strlen($out)>131072||strlen($err)>65536)throw new \RuntimeException('security_av_output_limit');$s=proc_get_status($p);if(!$s['running']){$last=$s['exitcode'];break;}if(hrtime(true)>$deadline)throw new \RuntimeException('security_av_timeout');usleep(10000);}
            $out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);return ['exit'=>$last,'stdout'=>$out,'stderr'=>$err];
        }finally{if(is_resource($p)){if((proc_get_status($p)['running']??false))proc_terminate($p);foreach([1,2] as $i)if(is_resource($pipes[$i]))fclose($pipes[$i]);proc_close($p);}}
    }
    public function scan(array $files):array{
        $facts=$this->facts();if(!$files||count($files)>150)throw new \RuntimeException('security_av_batch_limit');$map=[];
        foreach($files as $key=>$p){if(!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key)||is_link($p)||!is_file($p)||basename($p)!=='stage-'.$key.'.bin'||filesize($p)>16777216)throw new \RuntimeException('security_av_batch_invalid');$map[strtolower(str_replace('\\','/',realpath($p)))]=$key;}
        $v=$this->run([$this->executable,'--version'],10);if($v['exit']!==0||!preg_match('/^ClamAV ([0-9]+\.[0-9]+\.[0-9]+)(?:\/|\s|$)/',$v['stdout'],$m))throw new \RuntimeException('security_av_engine');$facts['engine']='ClamAV '.$m[1];
        $args=[$this->executable,'--database='.$this->database,'--official-db-only=yes','--bytecode=no','--scan-archive=no','--scan-mail=no','--follow-file-symlinks=0','--follow-dir-symlinks=0','--max-filesize=16M','--max-scansize=32M','--max-recursion=4','--max-files=150','--max-scantime=10000','--no-summary','--stdout',...array_values($files)];
        $r=$this->run($args,120);if(!in_array($r['exit'],[0,1],true))throw new \RuntimeException('security_av_scan_failed');$results=[];
        foreach(preg_split('/\r?\n/',$r['stdout']) as $line){if(!preg_match('/^(.+): (.+)$/D',trim($line),$m))continue;$path=strtolower(str_replace('\\','/',$m[1]));if(!isset($map[$path]))continue;$key=$map[$path];$state=$m[2];
            if($state==='OK')$results[$key]=['state'=>'checked','signals'=>[]];
            elseif(preg_match('/^([A-Za-z0-9_.-]{1,160}) FOUND$/D',$state,$match))$results[$key]=['state'=>'checked','signals'=>[['kind'=>'signature','rule'=>'ClamAV:'.$match[1],'severity'=>'critical']]];
            else $results[$key]=['state'=>'error','signals'=>[]];
        }
        foreach($files as $key=>$p)if(!isset($results[$key]))$results[$key]=['state'=>'error','signals'=>[]];if($this->facts()['fingerprint']!==$facts['fingerprint'])throw new \RuntimeException('security_signatures_changed');
        return ['facts'=>$facts,'files'=>$results];
    }
}
