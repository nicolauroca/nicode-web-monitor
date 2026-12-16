<?php
declare(strict_types=1);
namespace Nicode\Connection;

/** HTTPS only, bounded bodies/headers/time, public DNS validation and per-hop pinning. */
final class SafeHttp
{
    public function __construct(private ?string $caFile=null, private array $testAddresses=[], private ?\Closure $resolve=null,private int $timeoutCeilingMs=30000) {
        if(!in_array($timeoutCeilingMs,[30000,120000],true)||($timeoutCeilingMs>30000&&PHP_SAPI!=='cli'))throw new \InvalidArgumentException('invalid_limits');
    }

    public static function url(string $url): string
    {
        if (strlen($url)>8192 || preg_match('/[\x00-\x20\x7f\\\\]/',$url)) { throw new \InvalidArgumentException('invalid_url'); }
        $p=parse_url($url);
        if (!$p || ($p['scheme']??'')!=='https' || array_intersect(['user','pass','fragment'],array_keys($p))) { throw new \InvalidArgumentException('invalid_url'); }
        PublicAddress::url('https://'.($p['host']??'').(isset($p['port'])?':'.$p['port']:''));
        return $url;
    }

    /** A sink is a new application-owned private file; callers never accept remote paths. */
    public function request(#[\SensitiveParameter] string $url, string $method='GET', #[\SensitiveParameter] array $headers=[], #[\SensitiveParameter] ?string $body=null,
        int $maxBytes=1048576, int $timeoutMs=10000, int $redirects=0, ?string $sink=null, ?string $pinnedAddress=null): array
    {
        if (!in_array($method,['GET','POST','HEAD'],true) || $maxBytes<1 || $maxBytes>134217728 || $timeoutMs<100 || $timeoutMs>$this->timeoutCeilingMs
            || $redirects<0 || $redirects>3 || ($body!==null && strlen($body)>2097152)) { throw new \InvalidArgumentException('invalid_limits'); }
        foreach($headers as $name=>$value) {
            if (!is_string($name)||!preg_match('/^[A-Za-z0-9-]+$/D',$name)||!is_string($value)||strlen($value)>8192||preg_match('/[\r\n\x00]/',$value)
                || in_array(strtolower($name),['host','cookie','proxy-authorization','content-length','connection','referer'],true)) { throw new \InvalidArgumentException('invalid_header'); }
        }
        $deadline=hrtime(true)+$timeoutMs*1000000; $initialHost=null;
        for($hop=0;;$hop++) {
            self::url($url); $p=parse_url($url); $host=strtolower($p['host']); $port=$p['port']??443;
            $origin=$host.':'.$port;
            if ($initialHost!==null && $origin!==$initialHost) {
                foreach(array_keys($headers) as $key)if(in_array(strtolower($key),['authorization','x-joomla-token'],true))unset($headers[$key]);
            }
            $initialHost??=$origin;
            $address=$hop===0 && $pinnedAddress!==null ? $pinnedAddress
                : ($this->resolve ? ($this->resolve)('https://'.$host.($port!==443?':'.$port:'')) : (new PublicAddress())->resolve('https://'.$host.($port!==443?':'.$port:'')));
            if (!filter_var($address,FILTER_VALIDATE_IP) || (!filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)
                && !in_array($address,$this->testAddresses,true))) { throw new \RuntimeException('public_address_required'); }
            $remaining=(int)(($deadline-hrtime(true))/1000000);
            if($remaining<100)throw new \RuntimeException('timeout');
            $response='';$responseHeaders=[];$headerBytes=0;$size=0;$tooLarge=false;$status=0;$file=null;$digest=hash_init('sha256');
            $curl=curl_init($url);$success=false;
            try {
                $options=[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',
                    CURLOPT_RESOLVE=>[$host.':'.$port.':'.(str_contains($address,':')?'['.$address.']':$address)],
                    CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CERTINFO=>true,
                    CURLOPT_CONNECTTIMEOUT_MS=>min(5000,$remaining),CURLOPT_TIMEOUT_MS=>$remaining,
                    CURLOPT_HTTPHEADER=>array_map(static fn($k,$v)=>$k.': '.$v,array_keys($headers),array_values($headers)),
                    CURLOPT_USERAGENT=>'Nicode-Web-Monitor/1.2 development',
                    CURLOPT_HEADERFUNCTION=>static function($c,string $line)use(&$headerBytes,&$tooLarge,&$responseHeaders,&$status):int{
                        if(($headerBytes+=strlen($line))>32768){$tooLarge=true;return 0;}
                        if(preg_match('~^HTTP/\S+ (\d{3})~',$line,$m)){$status=(int)$m[1];$responseHeaders=[];}
                        elseif(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$k=strtolower(trim($k));if(in_array($k,['content-type','location','retry-after'],true))$responseHeaders[$k]=trim($v);}
                        return strlen($line);
                    },
                    CURLOPT_WRITEFUNCTION=>static function($c,string $chunk)use(&$response,&$size,&$tooLarge,$maxBytes,$sink,&$file,&$digest,&$status):int{
                        $size+=strlen($chunk);
                        if($size>$maxBytes){$tooLarge=true;return 0;}
                        if($sink!==null && $status===200){
                            if($file===null){$file=@fopen($sink,'x+b');if($file===false)return 0;}
                            if(fwrite($file,$chunk)!==strlen($chunk))return 0;
                            hash_update($digest,$chunk);
                        }elseif($sink===null){$response.=$chunk;}
                        return strlen($chunk);
                    }];
                if($method==='POST'){$options[CURLOPT_POST]=true;$options[CURLOPT_POSTFIELDS]=$body??'';}
                if($method==='HEAD')$options[CURLOPT_NOBODY]=true;
                if($this->caFile!==null)$options[CURLOPT_CAINFO]=$this->caFile;
                if(!curl_setopt_array($curl,$options))throw new \RuntimeException('transport_configuration_failed');
                $ok=curl_exec($curl);$errno=curl_errno($curl);
                if($tooLarge)throw new \RuntimeException('response_too_large');
                if($ok===false)throw new \RuntimeException(match($errno){60,77=>'tls_verification_failed',CURLE_OPERATION_TIMEDOUT=>'timeout',default=>'connection_failed'});
                $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
                if($status>=300 && $status<400){
                    if($hop>=$redirects || !in_array($method,['GET','HEAD'],true))throw new \RuntimeException('redirect_rejected');
                    $next=$responseHeaders['location']??'';
                    if(str_starts_with($next,'/')&&!str_starts_with($next,'//'))$next='https://'.$host.($port!==443?':'.$port:'').$next;
                    self::url($next);$url=$next;continue;
                }
                if($sink!==null){
                    if($status!==200)throw new \RuntimeException('download_failed');
                    if($file===null)$file=@fopen($sink,'x+b');
                    if(!$file||!fflush($file)||!fsync($file))throw new \RuntimeException('storage_failed');
                }
                $certificate=curl_getinfo($curl,CURLINFO_CERTINFO);$expiry=null;
                if(is_array($certificate)&&isset($certificate[0]['Expire date'])){$date=strtotime($certificate[0]['Expire date']);if($date!==false)$expiry=$date;}
                $success=true;
                return ['status'=>$status,'body'=>$response,'headers'=>$responseHeaders,'bytes'=>$size,
                    'sha256'=>$sink!==null?hash_final($digest):hash('sha256',$response),'tls_expires_at'=>$expiry,
                    'ttfb_ms'=>(int)round(curl_getinfo($curl,CURLINFO_STARTTRANSFER_TIME)*1000),
                    'duration_ms'=>(int)round(($timeoutMs-($deadline-hrtime(true))/1000000))];
            }finally{
                $ownedFile=is_resource($file);
                if($ownedFile)fclose($file);
                if(!$success && $sink!==null && $ownedFile && is_file($sink))unlink($sink);
                curl_close($curl);
            }
        }
    }
}
