<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneFiles.php';

/** Private journals. Roles have independent locks and AEAD contexts, including on the same Joomla. */
final class CloneStore
{
    private string $root;
    public function __construct(string $storage,array $webRoots,private \Closure $seal,private \Closure $open) {
        $this->root=self::privateRoot($storage,$webRoots);
    }
    private static function normal(string $path):string {return strtolower(str_replace('\\','/',rtrim($path,'/\\')));}
    public static function privateRoot(string $path,array $webRoots):string {
        $path=str_replace('\\','/',$path);
        if(!preg_match('~^(?:[A-Za-z]:/|/)~',$path)||str_starts_with($path,'//')||str_contains($path,"\0")||is_link($path))throw new \RuntimeException('clone_storage_invalid');
        $actual=realpath($path);if(!$actual||!is_dir($actual)||self::normal($actual)!==self::normal($path))throw new \RuntimeException('clone_storage_invalid');
        $parent=$path;while($parent!==dirname($parent)){if(is_link($parent))throw new \RuntimeException('clone_storage_invalid');$parent=dirname($parent);}
        foreach($webRoots as $web){if(!is_string($web)||!($root=realpath($web)))throw new \RuntimeException('clone_storage_invalid');$a=self::normal($actual);$b=self::normal($root);if($a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/'))throw new \RuntimeException('clone_storage_invalid');}
        if(PHP_OS_FAMILY!=='Windows'){$s=lstat($actual);if(!$s||($s['mode']&0077)!==0||(function_exists('posix_geteuid')&&$s['uid']!==posix_geteuid()))throw new \RuntimeException('clone_storage_invalid');}
        return str_replace('\\','/',$actual);
    }
    public static function operation(string $op):string {if(!preg_match('/^clone-[a-f0-9]{32}$/D',$op))throw new \RuntimeException('clone_plan_invalid');return $op;}
    private static function role(string $role):string {if(!in_array($role,['source','target'],true))throw new \RuntimeException('clone_plan_invalid');return $role;}
    private function key(string $role,string $op):string {return self::role($role).'-'.self::operation($op);}
    private function context(string $role,string $op):string {return 'clone:'.self::role($role).':'.self::operation($op);}
    private static function regular(string $path,int $limit):void {
        clearstatcache(true,$path);$s=lstat($path);if(!$s||is_link($path)||($s['mode']&0170000)!==0100000||$s['nlink']!==1||$s['size']>$limit)throw new \RuntimeException('clone_journal_invalid');
    }
    private function directoryLocked(\Closure $callback):mixed {
        $path=$this->root.'/.store.lock';if(file_exists($path)||is_link($path))self::regular($path,0);$f=fopen($path,'c+b');if(!$f)throw new \RuntimeException('clone_busy');try{if(!chmod($path,0600)||!flock($f,LOCK_EX|LOCK_NB))throw new \RuntimeException('clone_busy');clearstatcache(true,$path);$opened=fstat($f);$named=lstat($path);if(!$opened||!$named||($opened['mode']&0170000)!==0100000||$opened['nlink']!==1||$opened['size']!==0||$opened['ino']!==$named['ino']||$opened['dev']!==$named['dev']||is_link($path))throw new \RuntimeException('clone_journal_invalid');return $callback();}finally{flock($f,LOCK_UN);fclose($f);}
    }
    private function jobLock(string $role,string $op) {
        $path=$this->root.'/'.$this->key($role,$op).'.lock';if(file_exists($path)||is_link($path))self::regular($path,0);$lock=fopen($path,'c+b');if(!$lock)throw new \RuntimeException('clone_busy');
        try{if(!chmod($path,0600)||!flock($lock,LOCK_EX|LOCK_NB))throw new \RuntimeException('clone_busy');$s=fstat($lock);$named=lstat($path);if(!$s||!$named||$s['nlink']!==1||$s['ino']!==$named['ino']||$s['dev']!==$named['dev']||is_link($path))throw new \RuntimeException('clone_journal_invalid');return $lock;}catch(\Throwable $e){fclose($lock);throw $e;}
    }
    public function directory(string $role,string $op):string {
        $path=$this->root.'/'.$this->key($role,$op);if(is_link($path)||!is_dir($path)||self::normal(realpath($path)?:'')!==self::normal($path))throw new \RuntimeException('clone_journal_invalid');return $path;
    }
    public function artifact(string $role,string $op,string $name):string {
        if(!in_array($name,['tree.zip','source.jsonl','archive.zip','encrypted.bin','received.bin','database.jsonl'],true)&&!preg_match('/^chunk-[0-9]{1,5}$/D',$name))throw new \RuntimeException('clone_journal_invalid');return $this->directory($role,$op).'/'.$name;
    }
    /** The lock belongs to a role/operation, not to the whole connector's consent parameters. */
    public function locked(string $role,string $op,\Closure $callback):mixed {
        $lock=$this->directoryLocked(fn()=>$this->jobLock($role,$op));
        try{return $callback();}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public function read(string $role,string $op):?array {
        $key=$this->key($role,$op);$dir=$this->root.'/'.$key;if(!file_exists($dir)&&!is_link($dir))return null;$path=$this->directory($role,$op).'/journal';if(!file_exists($path)&&!is_link($path))throw new \RuntimeException('clone_journal_invalid');self::regular($path,4194304);
        $cipher=file_get_contents($path);if(!is_string($cipher))throw new \RuntimeException('clone_journal_invalid');$v=json_decode(($this->open)($this->context($role,$op),$cipher),true,64,JSON_THROW_ON_ERROR);
        if(!is_array($v)||array_diff(array_keys($v),['role','operation','revision','data'])||$v['role']!==$role||$v['operation']!==$op||!is_int($v['revision'])||$v['revision']<1||!is_array($v['data']))throw new \RuntimeException('clone_journal_invalid');return $v;
    }
    /** Called under locked(). Exclusive creation plus compare-and-swap prevents stale state writes. */
    public function save(string $role,string $op,array $data,int $expectedRevision):array {
        $old=$this->read($role,$op);if(($old['revision']??0)!==$expectedRevision)throw new \RuntimeException('clone_journal_changed');$dir=$this->root.'/'.$this->key($role,$op);$owned=false;$stage=null;
        if(!$old){if(count($this->operations($role))>=50)throw new \RuntimeException('clone_limit');if(file_exists($dir)||is_link($dir)||!mkdir($dir,0700))throw new \RuntimeException('clone_journal_invalid');}
        $next=['role'=>$role,'operation'=>$op,'revision'=>$expectedRevision+1,'data'=>$data];$cipher=($this->seal)($this->context($role,$op),json_encode($next,JSON_THROW_ON_ERROR));if(!is_string($cipher)||strlen($cipher)>4194304)throw new \RuntimeException('clone_limit');$file=$this->directory($role,$op).'/journal';$stage=$dir.'/journal-'.bin2hex(random_bytes(16));$f=fopen($stage,'xb');if(!$f)throw new \RuntimeException('clone_journal_invalid');$owned=true;
        try{if(!chmod($stage,0600)||fwrite($f,$cipher)!==strlen($cipher)||!fflush($f)||!fsync($f))throw new \RuntimeException('clone_journal_invalid');fclose($f);$f=null;if($old)self::regular($file,4194304);elseif(file_exists($file)||is_link($file))throw new \RuntimeException('clone_journal_changed');if(!rename($stage,$file))throw new \RuntimeException('clone_journal_invalid');$owned=false;return $next;}
        finally{if(is_resource($f))fclose($f);if($owned&&is_file($stage)&&!is_link($stage))unlink($stage);}
    }
    /** Advisory list only; callers read each authenticated journal before acting. */
    public function operations(string $role):array {
        self::role($role);$out=[];$count=0;foreach(new \DirectoryIterator($this->root) as $entry){if($entry->isDot())continue;if(++$count>512)throw new \RuntimeException('clone_limit');$name=$entry->getFilename();if(preg_match('/^'.preg_quote($role,'/').'-(clone-[a-f0-9]{32})$/D',$name,$m)){if($entry->isLink()||!$entry->isDir())throw new \RuntimeException('clone_journal_invalid');$out[]=$m[1];}}sort($out,SORT_STRING);return $out;
    }
    /** Cancellation is durable even before preparation, and never waits on the worker's job lock. */
    public function requestStop(string $role,string $op):void {
        $this->directoryLocked(fn()=>$this->writeStop($role,$op));
    }
    private function writeStop(string $role,string $op):void {
        $path=$this->root.'/'.$this->key($role,$op).'.stop';if(file_exists($path)||is_link($path)){self::regular($path,0);return;}
        $count=0;foreach(new \DirectoryIterator($this->root) as $entry)if(!$entry->isDot()&&++$count>=500)throw new \RuntimeException('clone_limit');
        $f=@fopen($path,'xb');if(!$f){if(file_exists($path)&&!is_link($path)){self::regular($path,0);return;}throw new \RuntimeException('clone_journal_invalid');}
        try{if(!chmod($path,0600)||!fflush($f)||!fsync($f))throw new \RuntimeException('clone_journal_invalid');}finally{fclose($f);}
    }
    public function stopped(string $role,string $op):bool {
        $path=$this->root.'/'.$this->key($role,$op).'.stop';if(!file_exists($path)&&!is_link($path))return false;self::regular($path,0);return true;
    }
    /** Remove one known private artifact only. Never remove a target tree or database. */
    public function removeArtifact(string $role,string $op,string $name):void {
        $path=$this->artifact($role,$op,$name);if(!file_exists($path)&&!is_link($path))return;self::regular($path,CloneFiles::MAX_BYTES+1048576);if(!unlink($path))throw new \RuntimeException('clone_journal_invalid');
    }
    private static function terminal(array $row,string $role):void {
        $d=$row['data'];if(!in_array($d['state']??'',['complete','exported','cancelled','revoked','reviewed','expired'],true)||($d['state']==='exported'&&($d['binding']['expires_at']??PHP_INT_MAX)>=time()))throw new \RuntimeException('clone_busy');
    }
    private static function artifactName(string $name):bool {return in_array($name,['tree.zip','source.jsonl','archive.zip','encrypted.bin','received.bin','database.jsonl'],true)||(bool)preg_match('/^(?:chunk-[0-9]{1,5}|journal-[a-f0-9]{32})$/D',$name);}
    /** Bounded cleanup of tracked private files. The clone directory and database are never visited. */
    public function pruneArtifacts(string $role,string $op):array {
        return $this->locked($role,$op,function()use($role,$op){$row=$this->read($role,$op)??throw new \RuntimeException('clone_unavailable');self::terminal($row,$role);$dir=$this->directory($role,$op);$names=scandir($dir);if(!$names||count($names)>8204)throw new \RuntimeException('clone_journal_invalid');$candidates=[];
            foreach($names as $name){if(in_array($name,['.','..','journal'],true))continue;if(!self::artifactName($name))throw new \RuntimeException('clone_journal_invalid');self::regular($dir.'/'.$name,CloneFiles::MAX_BYTES+1048576);$candidates[]=$name;}
            $removed=0;foreach(array_slice($candidates,0,64) as $name){if(!unlink($dir.'/'.$name))throw new \RuntimeException('clone_journal_invalid');$removed++;}return ['removed'=>$removed,'remaining'=>count($candidates)-$removed];
        });
    }
    /** Expired terminal receipt only, after artifacts and local initial-access credentials have been retired. */
    public function retire(string $role,string $op,int $expectedRevision):void {
        $this->directoryLocked(function()use($role,$op,$expectedRevision){$lock=$this->jobLock($role,$op);try{$row=$this->read($role,$op)??throw new \RuntimeException('clone_unavailable');if($row['revision']!==$expectedRevision)throw new \RuntimeException('clone_journal_changed');self::terminal($row,$role);if(($row['data']['updated_at']??time())>time()-2592000||($role==='target'&&($row['data']['local_password']??'')!==''))throw new \RuntimeException('clone_busy');$dir=$this->directory($role,$op);if(scandir($dir)!==['.','..','journal'])throw new \RuntimeException('clone_journal_invalid');self::regular($dir.'/journal',4194304);$stop=$this->root.'/'.$this->key($role,$op).'.stop';if(file_exists($stop)||is_link($stop))self::regular($stop,0);if(!unlink($dir.'/journal')||!rmdir($dir))throw new \RuntimeException('clone_journal_invalid');if(file_exists($stop)&&!unlink($stop))throw new \RuntimeException('clone_journal_invalid');}finally{flock($lock,LOCK_UN);fclose($lock);}$path=$this->root.'/'.$this->key($role,$op).'.lock';self::regular($path,0);if(!unlink($path))throw new \RuntimeException('clone_journal_invalid');});
    }
}
