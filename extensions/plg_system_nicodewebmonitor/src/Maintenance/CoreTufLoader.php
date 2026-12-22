<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Utils;
use Tuf\Exception\RepoFileNotFound;
use Tuf\Loader\LoaderInterface;

/** Supplies untrusted bytes to Joomla's verifier; the callback is a trusted SafeHttp adapter. */
final class CoreTufLoader implements LoaderInterface
{
    public function __construct(private string $base,private \Closure $request) {}

    public function load(string $locator,int $maxBytes):PromiseInterface
    {
        if(strlen($locator)>256||!preg_match('~^(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.json$~D',$locator)
            ||array_intersect(explode('/',$locator),['.','..'])||$maxBytes<1) {
            throw new \RuntimeException('provider_metadata_invalid');
        }
        $reply=($this->request)($this->base.$locator,'GET',[],null,min(4194304,$maxBytes),5000,0);
        if($reply['status']===404)throw new RepoFileNotFound();
        if($reply['status']!==200)throw new \RuntimeException('provider_metadata_unavailable');
        return Create::promiseFor(Utils::streamFor($reply['body']));
    }
}
