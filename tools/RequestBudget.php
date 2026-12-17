<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Security;

use Joomla\Database\DatabaseInterface;

/** Bounded fixed-window counters. No IPs, credentials or visitor-controlled keys. */
final class RequestBudget
{
    private string $table;
    private array $limits;

    public function __construct(private DatabaseInterface $db, string $owner,
        #[\SensitiveParameter] private string $secret)
    {
        if (strlen($secret)<16) throw new \RuntimeException('security_unavailable');
        [$this->table,$this->limits]=match($owner){
            'central'=>['#__nwm_central_limits',['pairing'=>[30,240],'health'=>[60,240],'artifact'=>[30,240],'api'=>[120,600]]],
            'connector'=>['#__nwm_connector_limits',['inventory'=>[120,600],'maintenance'=>[600,1200],'clone_transfer'=>[240,1200]]],
            default=>throw new \InvalidArgumentException('Invalid budget owner'),
        };
    }

    /** Server REMOTE_ADDR only; never accept an IP or clock from the HTTP payload. */
    public function consume(string $scope,string $remoteAddress,?int $now=null): array
    {
        if(!isset($this->limits[$scope]))throw new \InvalidArgumentException('Invalid budget scope');
        $now??=time();
        if($now<0)throw new \InvalidArgumentException('Invalid budget clock');
        $window=intdiv($now,60)*60;
        $ip=filter_var($remoteAddress,FILTER_VALIDATE_IP)?bin2hex(inet_pton($remoteAddress)):'unknown';
        // At most 257 rows per scope, even with arbitrarily many source addresses.
        $slot=1+hexdec(substr(hash_hmac('sha256',$scope."\n".$ip,$this->secret),0,2));
        [$perAddress,$global]=$this->limits[$scope];
        // An exhausted address bucket must not continue consuming the global one.
        foreach([[$slot,$perAddress],[0,$global]] as [$bucket,$limit]){
            $where='scope='.$this->db->quote($scope).' AND slot='.(int)$bucket;
            $written=$this->db->setQuery('INSERT INTO '.$this->table.' (scope,slot,window_start,hits) VALUES ('
                .$this->db->quote($scope).','.(int)$bucket.','.$window.',1) ON DUPLICATE KEY UPDATE '
                .'hits=IF(window_start<'.$window.',1,LEAST(hits+1,'.($limit+1).')),window_start=GREATEST(window_start,'.$window.')')->execute();
            if(!$written)throw new \RuntimeException('security_unavailable');
            $hits=$this->db->setQuery('SELECT hits FROM '.$this->table.' WHERE '.$where)->loadResult();
            if(!is_scalar($hits)||!ctype_digit((string)$hits)||(int)$hits<1)throw new \RuntimeException('security_unavailable');
            if((int)$hits>$limit)
                return ['ok'=>false,'retry_after'=>60-($now-$window)];
        }
        return ['ok'=>true,'retry_after'=>0];
    }
}
