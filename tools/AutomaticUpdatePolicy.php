<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Shared, data-only contract. A standing approval is bounded in time, identity and versions. */
final class AutomaticUpdatePolicy
{
    public static function clean(array $p):array{
        if(array_keys($p)!==['revision','actor','timezone','days','start','minutes','expires_at','level','extensions','update_hash','automatic_hash'])throw new \InvalidArgumentException('Invalid automatic policy');
        if(!is_string($p['revision'])||!preg_match('/^[a-f0-9]{32}$/D',$p['revision'])||!is_int($p['actor'])||$p['actor']<1
            ||!is_string($p['timezone'])||!in_array($p['timezone'],\DateTimeZone::listIdentifiers(),true)
            ||!is_array($p['days'])||!array_is_list($p['days'])||!$p['days']||count($p['days'])>7||count(array_unique($p['days']))!==count($p['days'])
            ||!is_string($p['start'])||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$p['start'])||!in_array($p['minutes'],[60,240],true)
            ||!is_int($p['expires_at'])||$p['expires_at']<1||!in_array($p['level'],['patch','minor'],true)
            ||!is_array($p['extensions'])||!array_is_list($p['extensions'])||!$p['extensions']||count($p['extensions'])>25)throw new \InvalidArgumentException('Invalid automatic policy');
        foreach($p['days'] as $day)if(!is_int($day)||$day<1||$day>7)throw new \InvalidArgumentException('Invalid weekday');
        foreach(['update_hash','automatic_hash'] as $key)if(!is_string($p[$key])||!preg_match('/^[a-f0-9]{64}$/D',$p[$key]))throw new \InvalidArgumentException('Invalid automatic grant');
        if(hash_equals($p['update_hash'],$p['automatic_hash']))throw new \InvalidArgumentException('Separate automatic grant required');
        $seen=[];
        foreach($p['extensions'] as $item){
            if(!is_array($item)||array_keys($item)!==['id','type','element','folder','client_id','package_id']||!is_int($item['id'])||$item['id']<1
                ||!in_array($item['type'],['plugin','module','component','template','library','package'],true)||!is_string($item['element'])||!preg_match('/^[a-z0-9_]{1,100}$/D',$item['element'])
                ||!is_string($item['folder'])||!preg_match('/^[a-z0-9_-]{0,100}$/D',$item['folder'])||!in_array($item['client_id'],[0,1],true)||!is_int($item['package_id'])||$item['package_id']<0||isset($seen[$item['id']]))throw new \InvalidArgumentException('Invalid automatic extension');
            $seen[$item['id']]=true;
        }
        return $p;
    }
    public static function version(string $from,string $to,string $level):bool{
        if(!in_array($level,['patch','minor'],true)||!preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/D',$from,$a)
            ||!preg_match('/^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$/D',$to,$b)||strlen($from)>64||strlen($to)>64)return false;
        return $a[1]===$b[1]&&($level==='minor'||$a[2]===$b[2])&&version_compare($to,$from,'>');
    }
    /** DST gaps are skipped; a repeated wall-clock start maps to one period, never two. */
    public static function window(array $p,int $now):?array{
        self::clean($p);if($now>=$p['expires_at'])return null;
        $zone=new \DateTimeZone($p['timezone']);$local=(new \DateTimeImmutable('@'.$now))->setTimezone($zone);
        foreach([0,1] as $days){
            $date=$local->modify('-'.$days.' days')->format('Y-m-d');
            $start=new \DateTimeImmutable($date.' '.$p['start'].':00',$zone);
            if($start->format('H:i')!==$p['start']||!in_array((int)$start->format('N'),$p['days'],true))continue;
            $at=$start->getTimestamp();$until=min($p['expires_at'],$at+60*$p['minutes']);
            if($now>=$at&&$now<$until)return ['id'=>hash('sha256',$p['revision'].':'.$date.':'.$p['start']), 'start'=>$at,'until'=>$until];
        }return null;
    }
    public static function summary(array $p):array{
        self::clean($p);return array_diff_key($p,array_flip(['actor','update_hash','automatic_hash']));
    }
    public static function validateSummary(array $p):array{
        if(array_keys($p)!==['revision','timezone','days','start','minutes','expires_at','level','extensions'])throw new \InvalidArgumentException('Invalid automatic consent');
        self::clean(['revision'=>$p['revision'],'actor'=>1,'timezone'=>$p['timezone'],'days'=>$p['days'],'start'=>$p['start'],'minutes'=>$p['minutes'],'expires_at'=>$p['expires_at'],'level'=>$p['level'],'extensions'=>$p['extensions'],'update_hash'=>str_repeat('0',64),'automatic_hash'=>str_repeat('1',64)]);
        return $p;
    }
    public static function summaryWindow(array $p,int $now):?array{
        self::validateSummary($p);
        return self::window(['revision'=>$p['revision'],'actor'=>1,'timezone'=>$p['timezone'],'days'=>$p['days'],'start'=>$p['start'],'minutes'=>$p['minutes'],'expires_at'=>$p['expires_at'],'level'=>$p['level'],'extensions'=>$p['extensions'],'update_hash'=>str_repeat('0',64),'automatic_hash'=>str_repeat('1',64)],$now);
    }
    public static function nextStart(array $p,int $now):int{
        self::validateSummary($p);$zone=new \DateTimeZone($p['timezone']);$local=(new \DateTimeImmutable('@'.$now))->setTimezone($zone);
        for($i=0;$i<=8;$i++){
            $date=$local->modify('+'.$i.' days')->format('Y-m-d');$start=new \DateTimeImmutable($date.' '.$p['start'].':00',$zone);
            if($start->format('H:i')===$p['start']&&in_array((int)$start->format('N'),$p['days'],true)&&$start->getTimestamp()>$now)return min($p['expires_at'],$start->getTimestamp());
        }return $p['expires_at'];
    }
}
