<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;

/** Independent copy of the exact official reference, owned by this security consent. */
final class SecurityReference
{
    public function __construct(private SecurityStore $store,private ?SafeHttp $http=null,private ?\Closure $fixture=null){}
    public function obtain(string $version):array{
        CoreIntegrity::version($version);if($this->fixture){$ref=($this->fixture)($version);$this->store->write('reference.json',$ref);return $ref;}
        $ref=$this->store->read('reference.json',[]);if(($ref['source']['version']??'')===$version)return $ref;$http=$this->http??new SafeHttp();
        $r=$http->request('https://api.github.com/repos/joomla/joomla-cms/releases/tags/'.$version,'GET',['Accept'=>'application/vnd.github+json'],null,1048576,15000);if($r['status']!==200)throw new \RuntimeException('security_reference_unavailable');
        $source=CoreIntegrity::source($version,json_decode($r['body'],true,32,JSON_THROW_ON_ERROR));$zip=$this->store->file('reference-download.zip');$this->store->remove('reference-download.zip');
        try{$r=$http->request($source['url'],'GET',[],null,134217728,30000,3,$zip);if($r['status']!==200)throw new \RuntimeException('security_reference_unavailable');$ref=CoreIntegrity::reference($zip,$source);$this->store->write('reference.json',$ref);return $ref;}
        finally{$this->store->remove('reference-download.zip');}
    }
}
