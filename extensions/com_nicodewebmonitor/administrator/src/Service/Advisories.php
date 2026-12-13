<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;
/** Exact package identity only. OSV coverage is limited and never a clean-site certificate. */
final class Advisories
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?SafeHttp $http=null){}
    public function read(int $site):?array{SiteAccess::permit($this->user,$site);return $this->db->setQuery('SELECT checked_at,version,findings,status FROM #__nwm_advisories WHERE site='.$site)->loadAssoc()?:null;}
    public function refresh(int $site):void{
        SiteAccess::permit($this->user,$site,'nwm.monitor');$latest=(new InventoryStore($this->db))->latest($site);$i=$latest['inventory']??[];
        $at=strtotime($i['collected_at']??'');$version=$i['sections']['joomla']['data']['version']??'';
        if(($i['capabilities']['external_advisories']??false)!==true||!$at||$at<time()-900||$at>time()+60||!is_string($version)||!preg_match('/^6\.\d+\.\d+$/D',$version))throw new \RuntimeException('Recent local consent and version required');
        $old=$this->read($site);if($old&&(int)$old['checked_at']>time()-300)throw new \RuntimeException('Advisory query cooldown');
        $r=($this->http??new SafeHttp())->request('https://api.osv.dev/v1/query','POST',['Content-Type'=>'application/json','Accept'=>'application/json'],json_encode(['package'=>['ecosystem'=>'Packagist','name'=>'joomla/joomla-cms'],'version'=>$version],JSON_THROW_ON_ERROR),1048576,5000,0);
        if($r['status']!==200)throw new \RuntimeException('Advisory provider unavailable');$data=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data)||isset($data['next_page_token'])||!is_array($data['vulns']??[])||count($data['vulns']??[])>100)throw new \RuntimeException('Incomplete advisory response');
        $findings=self::match($data['vulns']??[],$version);$row=(object)['site'=>$site,'checked_at'=>time(),'version'=>$version,'findings'=>json_encode($findings,JSON_THROW_ON_ERROR),'status'=>'limited_coverage'];
        $this->db->transactionStart();try{$this->db->setQuery('DELETE FROM #__nwm_advisories WHERE site='.$site)->execute();$this->db->insertObject('#__nwm_advisories',$row);$this->db->transactionCommit();}catch(\Throwable $e){$this->db->transactionRollback();throw $e;}
    }
    public static function match(array $records,string $version):array{
        $result=[];foreach($records as $record){
            if(!is_array($record)||isset($record['withdrawn'])||!is_string($record['id']??null)||!preg_match('/^[A-Za-z0-9._-]{1,80}$/D',$record['id']))continue;$matches=false;
            foreach($record['affected']??[] as $affected){
                if(($affected['package']['ecosystem']??'')!=='Packagist'||($affected['package']['name']??'')!=='joomla/joomla-cms')continue;
                if(in_array($version,$affected['versions']??[],true))$matches=true;
                foreach($affected['ranges']??[] as $range){if(($range['type']??'')!=='SEMVER')continue;$inside=false;
                    foreach($range['events']??[] as $event){
                        if(isset($event['introduced'])&&is_string($event['introduced'])&&($event['introduced']==='0'||preg_match('/^\d+(?:\.\d+){1,2}$/D',$event['introduced'])))$inside=$event['introduced']==='0'||version_compare($version,$event['introduced'],'>=');
                        if(isset($event['fixed'])&&is_string($event['fixed'])&&preg_match('/^\d+(?:\.\d+){1,2}$/D',$event['fixed'])){if($inside&&version_compare($version,$event['fixed'],'<'))$matches=true;$inside=false;}
                        if(isset($event['last_affected'])&&is_string($event['last_affected'])&&preg_match('/^\d+(?:\.\d+){1,2}$/D',$event['last_affected'])){if($inside&&version_compare($version,$event['last_affected'],'<='))$matches=true;$inside=false;}
                        if(isset($event['limit'])&&is_string($event['limit'])&&preg_match('/^\d+(?:\.\d+){1,2}$/D',$event['limit'])){if($inside&&version_compare($version,$event['limit'],'<'))$matches=true;$inside=false;}
                    }if($inside)$matches=true;
                }
            }
            if($matches)$result[]=['id'=>$record['id'],'summary'=>mb_substr(preg_replace('/[\x00-\x1f\x7f]/',' ',is_string($record['summary']??null)?$record['summary']:'Aviso de seguridad'),0,240),'modified'=>is_string($record['modified']??null)?substr($record['modified'],0,32):null];
        }return $result;
    }
}
