<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Supported stable branches; sharing a branch never authorizes a major upgrade. */
final class JoomlaRuntime
{
    public static function supported(string $version):bool {return (bool)preg_match('/^(?:5\.4|6\.(?:0|[1-9][0-9]{0,2}))\.(?:0|[1-9][0-9]{0,2})$/D',$version);}
    public static function sameMajor(string $from,string $to):bool {return self::supported($from)&&self::supported($to)&&explode('.',$from)[0]===explode('.',$to)[0];}
}
