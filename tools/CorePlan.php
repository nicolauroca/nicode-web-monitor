<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/JoomlaRuntime.php';
final class CorePlan
{
    public static function clean(array $plan):array{
        if(!is_int($plan['extension_id']??null)||$plan['extension_id']<1||!is_string($plan['from']??null)||!is_string($plan['to']??null)||!JoomlaRuntime::sameMajor($plan['from'],$plan['to'])||!version_compare($plan['to'],$plan['from'],'>')||!is_string($plan['package_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$plan['package_sha256']))throw new \InvalidArgumentException('Invalid core plan');
        return array_intersect_key(['extension_id'=>$plan['extension_id'],'from'=>$plan['from'],'to'=>$plan['to'],'package_sha256'=>$plan['package_sha256']],$plan);
    }
    public static function hash(array $plan):string{return hash('sha256',json_encode(self::clean($plan),JSON_THROW_ON_ERROR));}
}
