<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
/** Durable cancellation is authoritative before effects, through every extension entry point. */
final class UpdateCancellation
{
    public static function validate(array $data,string $operation):array{
        $p=$data['plan']??null;
        if(($data['operation']??'')!==$operation||($data['status']??'')!=='cancelled'||!is_array($p)
            ||array_keys($p)!==['extension_id','from','to','package_sha256']||!is_int($p['extension_id'])||$p['extension_id']<1
            ||!is_string($p['from'])||!is_string($p['to'])||strlen($p['from'])>80||strlen($p['to'])>80
            ||!version_compare($p['to'],$p['from'],'>')||!is_string($p['package_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$p['package_sha256']))throw new \RuntimeException('Invalid cancellation');
        return ['operation'=>$operation,'status'=>'cancelled','plan'=>$p];
    }
    public static function read(string $directory,string $operation):?array{
        $file=$directory.'/cancelled.json';if(!file_exists($file)&&!is_link($file))return null;
        if(!is_file($file)||is_link($file)||filesize($file)>4096)throw new \RuntimeException('Invalid cancellation');
        return self::validate(json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR),$operation);
    }
}
