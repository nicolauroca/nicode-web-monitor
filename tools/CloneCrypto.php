<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Encrypted streaming transport for an explicitly bound receiver. Never executes archive content. */
final class CloneCrypto
{
    public const BLOCK=262144;
    public const MAX_BYTES=2147483648;
    private const FORMAT='nwm-clone-stream-1';

    private static function digest(string $value):void {
        if(!preg_match('/^[a-f0-9]{64}$/D',$value))throw new \InvalidArgumentException('clone_crypto_invalid');
    }
    private static function openInput(string $path,int $limit):array {
        clearstatcache(true,$path);if(is_link($path)||!is_file($path))throw new \RuntimeException('clone_crypto_invalid');
        $f=fopen($path,'rb');if(!$f)throw new \RuntimeException('clone_crypto_invalid');$stat=fstat($f);$now=lstat($path);
        if(!$stat||!$now||($stat['mode']&0170000)!==0100000||$stat['nlink']!==1||$stat['size']>$limit||$stat['size']<0||$stat['ino']!==$now['ino']||$stat['dev']!==$now['dev']){fclose($f);throw new \RuntimeException('clone_crypto_invalid');}
        if(!flock($f,LOCK_SH|LOCK_NB)){fclose($f);throw new \RuntimeException('clone_crypto_invalid');}return [$f,$stat];
    }
    private static function unchanged($f,string $path,array $before):void {
        clearstatcache(true,$path);$after=fstat($f);$now=lstat($path);if(is_link($path))throw new \RuntimeException('clone_crypto_invalid');
        foreach(['size','mtime','ctime','ino','dev','nlink'] as $key)if(!$after||!$now||$before[$key]!==$after[$key]||$after[$key]!==$now[$key])throw new \RuntimeException('clone_crypto_invalid');
    }
    private static function output(string $path) {
        if(file_exists($path)||is_link($path))throw new \RuntimeException('clone_crypto_invalid');$f=fopen($path,'xb');if(!$f)throw new \RuntimeException('clone_crypto_invalid');
        if(!chmod($path,0600)){fclose($f);unlink($path);throw new \RuntimeException('clone_crypto_invalid');}return $f;
    }
    private static function write($f,string $bytes):void {
        $offset=0;while($offset<strlen($bytes)){$n=fwrite($f,substr($bytes,$offset));if(!$n)throw new \RuntimeException('clone_crypto_invalid');$offset+=$n;}
    }
    private static function exact($f,int $length):string {
        $bytes='';while(strlen($bytes)<$length){$part=fread($f,$length-strlen($bytes));if(!is_string($part)||$part==='')throw new \RuntimeException('clone_crypto_invalid');$bytes.=$part;}return $bytes;
    }
    private static function flush($f):void {if(!fflush($f)||!fsync($f))throw new \RuntimeException('clone_crypto_invalid');}
    public static function receiverKey(string $base64):string {
        $raw=base64_decode($base64,true);if(!is_string($raw)||strlen($raw)!==SODIUM_CRYPTO_BOX_PUBLICKEYBYTES||base64_encode($raw)!==$base64)throw new \InvalidArgumentException('clone_crypto_invalid');return $raw;
    }
    /** The receiver public key is obtained from its verified attestation, not accepted from an arbitrary relay. */
    public static function encrypt(string $input,string $output,string $receiverPublicKey,string $binding,?\Closure $guard=null):array {
        if($guard)$guard();self::digest($binding);$public=self::receiverKey($receiverPublicKey);$in=$out=null;$owned=false;$ok=false;$key='';$state='';
        try{
            [$in,$stat]=self::openInput($input,self::MAX_BYTES);$key=sodium_crypto_secretstream_xchacha20poly1305_keygen();[$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            $envelope=['format'=>self::FORMAT,'binding'=>$binding,'receiver'=>hash('sha256',$public),'key'=>base64_encode(sodium_crypto_box_seal($key,$public)),'header'=>base64_encode($header),'bytes'=>$stat['size']];
            $line=json_encode($envelope,JSON_THROW_ON_ERROR)."\n";$out=self::output($output);$owned=true;self::write($out,$line);$digest=hash_init('sha256');hash_update($digest,$line);$sequence=0;$read=0;$cipherBytes=strlen($line);
            while(true){
                if($guard)$guard();$chunk=fread($in,self::BLOCK);if(!is_string($chunk))throw new \RuntimeException('clone_crypto_invalid');$final=$chunk==='';if($final&&!feof($in))throw new \RuntimeException('clone_crypto_invalid');$read+=strlen($chunk);if($read>self::MAX_BYTES)throw new \RuntimeException('clone_crypto_invalid');
                $encrypted=sodium_crypto_secretstream_xchacha20poly1305_push($state,$chunk,$line.pack('N',$sequence++),$final?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                $frame=pack('N',strlen($encrypted)).$encrypted;self::write($out,$frame);hash_update($digest,$frame);$cipherBytes+=strlen($frame);if($final)break;
            }
            if($read!==$stat['size'])throw new \RuntimeException('clone_crypto_invalid');self::unchanged($in,$input,$stat);self::flush($out);$ok=true;return ['format'=>self::FORMAT,'binding'=>$binding,'sha256'=>hash_final($digest),'bytes'=>$cipherBytes,'plain_bytes'=>$read];
        }catch(\Throwable){throw new \RuntimeException('clone_crypto_invalid');}
        finally{if(is_resource($in)){flock($in,LOCK_UN);fclose($in);}if(is_resource($out))fclose($out);if($key!=='')sodium_memzero($key);if(is_string($state)&&$state!=='')sodium_memzero($state);if($owned&&!$ok&&is_file($output)&&!is_link($output))unlink($output);}
    }
    public static function decrypt(string $input,string $output,#[\SensitiveParameter] string $receiverKeypair,string $binding,string $expectedSha256,int $maxBytes=self::MAX_BYTES,?\Closure $guard=null):array {
        if($guard)$guard();self::digest($binding);self::digest($expectedSha256);if(strlen($receiverKeypair)!==SODIUM_CRYPTO_BOX_KEYPAIRBYTES||$maxBytes<0||$maxBytes>self::MAX_BYTES)throw new \InvalidArgumentException('clone_crypto_invalid');
        $in=$out=null;$key='';$state='';$owned=false;$ok=false;
        try{
            $overhead=(int)ceil(self::MAX_BYTES/self::BLOCK)*32+8192;[$in,$stat]=self::openInput($input,self::MAX_BYTES+$overhead);$line=fgets($in,4097);if(!is_string($line)||strlen($line)>4096||!str_ends_with($line,"\n"))throw new \RuntimeException('clone_crypto_invalid');$e=json_decode($line,true,8,JSON_THROW_ON_ERROR);
            $keys=['format','binding','receiver','key','header','bytes'];if(!is_array($e)||array_diff(array_keys($e),$keys)||array_diff($keys,array_keys($e))||$e['format']!==self::FORMAT||$e['binding']!==$binding||!is_int($e['bytes'])||$e['bytes']<0||$e['bytes']>$maxBytes||!is_string($e['key'])||!is_string($e['header']))throw new \RuntimeException('clone_crypto_invalid');
            $public=sodium_crypto_box_publickey($receiverKeypair);if($e['receiver']!==hash('sha256',$public))throw new \RuntimeException('clone_crypto_invalid');$wrapped=base64_decode($e['key'],true);$header=base64_decode($e['header'],true);
            if(!is_string($wrapped)||strlen($wrapped)!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES+SODIUM_CRYPTO_BOX_SEALBYTES||!is_string($header)||strlen($header)!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES||base64_encode($wrapped)!==$e['key']||base64_encode($header)!==$e['header'])throw new \RuntimeException('clone_crypto_invalid');
            $key=sodium_crypto_box_seal_open($wrapped,$receiverKeypair);if(!is_string($key))throw new \RuntimeException('clone_crypto_invalid');$state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,$key);$out=self::output($output);$owned=true;$digest=hash_init('sha256');hash_update($digest,$line);$plain=hash_init('sha256');$written=0;$sequence=0;
            while(true){
                if($guard)$guard();$lengthBytes=self::exact($in,4);$length=unpack('Nlength',$lengthBytes)['length'];if($length<SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$length>self::BLOCK+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)throw new \RuntimeException('clone_crypto_invalid');
                $encrypted=self::exact($in,$length);hash_update($digest,$lengthBytes.$encrypted);$pulled=sodium_crypto_secretstream_xchacha20poly1305_pull($state,$encrypted,$line.pack('N',$sequence++));if($pulled===false)throw new \RuntimeException('clone_crypto_invalid');[$chunk,$tag]=$pulled;
                if(!in_array($tag,[SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL],true)||($written+=strlen($chunk))>$e['bytes'])throw new \RuntimeException('clone_crypto_invalid');self::write($out,$chunk);hash_update($plain,$chunk);
                if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){if(fread($in,1)!==''||!feof($in))throw new \RuntimeException('clone_crypto_invalid');break;}
            }
            if($written!==$e['bytes']||!hash_equals($expectedSha256,hash_final($digest)))throw new \RuntimeException('clone_crypto_invalid');self::unchanged($in,$input,$stat);self::flush($out);$ok=true;return ['bytes'=>$written,'sha256'=>hash_final($plain),'binding'=>$binding];
        }catch(\Throwable){throw new \RuntimeException('clone_crypto_invalid');}
        finally{if(is_resource($in)){flock($in,LOCK_UN);fclose($in);}if(is_resource($out))fclose($out);if(is_string($key)&&$key!=='')sodium_memzero($key);if(is_string($state)&&$state!=='')sodium_memzero($state);if($owned&&!$ok&&is_file($output)&&!is_link($output))unlink($output);}
    }
}
