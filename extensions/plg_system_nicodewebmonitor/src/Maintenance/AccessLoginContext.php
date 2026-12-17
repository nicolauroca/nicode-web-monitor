<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

/** A consumed DB ticket arms exactly one authentication inside this PHP request. Never populated from credentials. */
final class AccessLoginContext
{
    private static ?array $value=null;
    public static function arm(int $user,string $operation):string{if(self::$value!==null)throw new \RuntimeException('access_busy');$nonce=bin2hex(random_bytes(32));self::$value=['user'=>$user,'operation'=>$operation,'nonce'=>$nonce];return $nonce;}
    public static function take(string $nonce):?array{$v=self::$value;self::$value=null;return $v&&hash_equals($v['nonce'],$nonce)?$v:null;}
    public static function clear():void{self::$value=null;}
}
