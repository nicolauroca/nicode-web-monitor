<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Fixed text-file contract. No generic filesystem, download or execution API. */
final class RemoteFiles
{
    public const MAX_BYTES = 131072;
    public const ERRORS = [
        'files_not_allowed'=>'El Conector no autoriza este archivo o esta acción. Revisa sus permisos de archivos.',
        'files_invalid'=>'El archivo o el texto no cumplen el formato admitido (UTF-8, hasta 128 KiB).',
        'files_changed'=>'El archivo, su carpeta o los permisos han cambiado. Abre de nuevo el archivo y prepara otra revisión.',
        'files_busy'=>'Hay otro cambio pendiente o una reserva de mantenimiento. Consulta los intentos existentes.',
        'files_window'=>'Prepara en Conector una ventana manual vigente: sitio offline, escritores detenidos y recuperación comprobada.',
        'files_syntax'=>'El texto no supera la comprobación de sintaxis PHP, JSON o XML. Revisa el contenido.',
        'files_unavailable'=>'No se ha confirmado el resultado. Consulta el mismo intento antes de repetir el cambio.',
        'files_confirmation'=>'Revisa el archivo y confirma exactamente este cambio.',
        'files_unchanged'=>'El texto coincide con el archivo actual; no hay cambios que guardar.',
        'files_restore_changed'=>'La copia previa no corresponde al contenido actual o ya no está disponible. Revisa el archivo localmente.',
    ];
    public static function hash(array $value):string { return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR)); }
    public static function operation(string $op):string {
        if(!preg_match('/^files-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('files_invalid');return $op;
    }
    public static function digest(string $hash):string {
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \InvalidArgumentException('files_invalid');return $hash;
    }
    public static function receiptPlan(array $p):void {
        $keys=['root','path','before','after','before_hash','after_hash','intent','restores'];
        if(array_diff(array_keys($p),$keys)||array_diff($keys,array_keys($p)))throw new \RuntimeException('files_changed');
        foreach($keys as $key)if(!is_string($p[$key]))throw new \RuntimeException('files_changed');
        self::root($p['root']);self::path($p['path']);self::extension($p['path'],true);
        foreach(['before','after'] as $side)if(strlen($p[$side])>self::MAX_BYTES||!mb_check_encoding($p[$side],'UTF-8')||hash('sha256',$p[$side])!==$p[$side.'_hash'])throw new \RuntimeException('files_changed');
        if(!in_array($p['intent'],['edit','restore'],true)||($p['intent']==='edit'?($p['restores']!==''):!preg_match('/^files-[a-f0-9]{32}$/D',$p['restores'])))throw new \RuntimeException('files_changed');
    }
    public static function path(string $path,bool $directory=false):string {
        if($path===''&&$directory)return '';
        if(strlen($path)>512||!preg_match('~^[A-Za-z0-9_-][A-Za-z0-9_. /-]*$~D',$path))throw new \InvalidArgumentException('files_invalid');
        foreach(explode('/',$path) as $part){
            if($part===''||$part==='.'||$part==='..'||$part!==trim($part)||str_starts_with($part,'.')||str_ends_with($part,'.')||str_contains($part,':')||preg_match('/^(con|prn|aux|nul|com[0-9]|lpt[0-9])(?:\.|$)/i',$part))throw new \InvalidArgumentException('files_invalid');
            if(in_array(strtolower($part),['vendor','node_modules','.git','configuration.php','templatedetails.xml','manifest.xml','composer.json','composer.lock','package.json','package-lock.json','web.config'],true)||str_contains(strtolower($part),'nicode'))throw new \InvalidArgumentException('files_not_allowed');
        }
        return $path;
    }
    public static function root(string $root):string {
        self::path($root,true);
        if(!preg_match('~^(templates|media)/[a-zA-Z0-9_-]+$~D',$root))throw new \InvalidArgumentException('files_not_allowed');
        $name=strtolower(explode('/',$root)[1]);
        if(in_array($name,['system','cassiopeia','atum','templates','vendor','media','cache','layouts','legacy','mailto','editors','jui','cms','joomla'],true)||preg_match('/^(com_|plg_|mod_|lib_|pkg_)/',$name))throw new \InvalidArgumentException('files_not_allowed');return $root;
    }
    public static function extension(string $path,bool $php):string {
        self::path($path);$ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
        if(!in_array($ext,['css','js','json','html','htm','txt','xml',...($php?['php']:[])],true))throw new \InvalidArgumentException('files_not_allowed');return $ext;
    }
    public static function text(#[\SensitiveParameter] string $text,string $ext):string {
        if(strlen($text)>self::MAX_BYTES||!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$text))throw new \InvalidArgumentException('files_invalid');
        try{
            if($ext==='php'){
                if(!function_exists('token_get_all')||!defined('TOKEN_PARSE'))throw new \RuntimeException('files_syntax');
                token_get_all($text,TOKEN_PARSE); // Parse only. Never include/eval the editor payload.
            }
            if($ext==='json')json_decode($text,true,128,JSON_THROW_ON_ERROR);
            if($ext==='xml'){
                if(preg_match('/<!\s*(DOCTYPE|ENTITY)/i',$text))throw new \RuntimeException('files_syntax');
                $prior=libxml_use_internal_errors(true);try{$doc=new \DOMDocument();if(!$doc->loadXML($text,LIBXML_NONET))throw new \RuntimeException('files_syntax');}finally{libxml_clear_errors();libxml_use_internal_errors($prior);}
            }
        }catch(\Throwable){throw new \RuntimeException('files_syntax');}return $text;
    }
    /** Every existing ancestor is checked, with exact spelling and no links. */
    public static function resolve(string $web,string $relative,bool $directory=false):string {
        self::path($relative,$directory);$base=realpath($web);if(!$base||is_link($web))throw new \RuntimeException('files_changed');$current=$base;
        foreach(explode('/',$relative) as $part){if($part==='')continue;
            $names=@scandir($current);if(!$names||!in_array($part,$names,true))throw new \RuntimeException('files_changed');$current.=DIRECTORY_SEPARATOR.$part;clearstatcache(true,$current);
            if(is_link($current)||!file_exists($current))throw new \RuntimeException('files_changed');
        }
        $real=realpath($current);$normal=static fn($p)=>strtolower(str_replace('\\','/',$p));
        if(!$real||!str_starts_with($normal($real),rtrim($normal($base),'/').'/')||($directory?!is_dir($real):!is_file($real)))throw new \RuntimeException('files_changed');return $real;
    }
    public static function read(string $web,string $relative):array {
        $path=self::resolve($web,$relative);$f=@fopen($path,'rb');if(!$f)throw new \RuntimeException('files_changed');
        try{
            if(!flock($f,LOCK_SH|LOCK_NB))throw new \RuntimeException('files_busy');$before=fstat($f);
            if(!$before||($before['mode']&0170000)!==0100000||$before['nlink']!==1||$before['size']>self::MAX_BYTES)throw new \RuntimeException('files_invalid');
            $content=stream_get_contents($f,self::MAX_BYTES+1);$after=fstat($f);clearstatcache(true,$path);$now=@lstat($path);
            foreach(['dev','ino','size','mtime','ctime','mode','uid','gid','nlink'] as $key)if(!$after||!$now||$before[$key]!==$after[$key]||$after[$key]!==$now[$key])throw new \RuntimeException('files_changed');
            if(self::resolve($web,$relative)!==$path||!is_string($content)||strlen($content)!==$before['size'])throw new \RuntimeException('files_changed');
            if(!mb_check_encoding($content,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$content))throw new \RuntimeException('files_invalid');
            return ['text'=>$content,'sha256'=>hash('sha256',$content),'bytes'=>strlen($content),'stamp'=>array_intersect_key($now,array_flip(['dev','ino','size','mtime','ctime','mode','uid','gid','nlink']))];
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
    /** Bounded line comparison, rendered exclusively as escaped text by the administrator. */
    public static function diff(string $before,string $after):array {
        $a=explode("\n",str_replace("\r\n","\n",$before));$b=explode("\n",str_replace("\r\n","\n",$after));$head=0;$tail=0;
        while($head<min(count($a),count($b))&&$a[$head]===$b[$head])$head++;
        while($tail<min(count($a),count($b))-$head&&$a[count($a)-1-$tail]===$b[count($b)-1-$tail])$tail++;
        return ['start'=>$head+1,'removed'=>array_slice($a,$head,count($a)-$head-$tail),'added'=>array_slice($b,$head,count($b)-$head-$tail),'newline_only'=>$a===$b&&$before!==$after];
    }
}
