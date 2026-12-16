<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
/** Exports a dated summary, never secrets or raw inventory. Spreadsheet formulas are escaped. */
final class Reports
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    public static function cell(mixed $value):string{$s=(string)$value;return preg_match('/^[\x00-\x20]*[=+@-]/',$s)||preg_match('/^[\t\r\n]/',$s)?"'".$s:$s;}
    public function summary(int $site,int $days):array{
        SiteAccess::permit($this->user,$site);if($days<1||$days>90)throw new \InvalidArgumentException('Invalid report period');
        $row=$this->db->setQuery('SELECT s.label,s.base_url,i.received_at,i.summary FROM #__nwm_sites s LEFT JOIN #__nwm_inventory i ON i.site=s.id WHERE s.id='.$site)->loadAssoc();if(!$row)throw new \RuntimeException('Site missing');
        $summary=json_decode($row['summary']??'{}',true)?:[];$from=time()-$days*86400;
        $checks=$this->db->setQuery("SELECT COUNT(*) AS observations,SUM(outcome='received') AS successful FROM #__nwm_checks WHERE site=".$site.' AND checked_at>='.$from)->loadAssoc();
        $incidents=(int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_incident_events WHERE site=".$site." AND state='open' AND created_at>=".$from)->loadResult();
        $p=$this->db->setQuery('SELECT interval_seconds FROM #__nwm_probe_settings WHERE site='.$site)->loadResult();
        $observations=$this->db->setQuery('SELECT observed_at,state FROM #__nwm_probes WHERE site='.$site.' AND observed_at>='.($from-2*(int)($p?:300)).' ORDER BY observed_at,id',0,10000)->loadAssocList();
        $quality=array_fill_keys(['quality_observed_at','quality_page','quality_source','quality_performance','quality_cwv'],'unknown');
        if(SiteAccess::allows($this->user,$site,'nwm.quality')){
            $latest=$this->db->setQuery('SELECT r.data,r.page_label FROM #__nwm_quality_reports r JOIN #__nwm_sites s ON s.id=r.site AND s.site_id=r.site_identity WHERE r.site='.$site.' ORDER BY r.observed_at DESC,r.id DESC',0,1)->loadAssoc();
            if($latest){$q=json_decode($latest['data'],true,64,JSON_THROW_ON_ERROR);$quality=['quality_observed_at'=>$q['observed_at'],'quality_page'=>$latest['page_label'].' · '.($q['context']['scope']??'url'),
                'quality_source'=>QualityContract::PROVIDERS[$q['provider']].' · '.($q['device']==='mobile'?'Móvil':'Escritorio').' · '.($q['kind']==='lab'?'Laboratorio':'Usuarios reales').' · '.$q['status'],
                'quality_performance'=>$q['scores']['performance']??'unknown','quality_cwv'=>['passed'=>'Cumple','not_passed'=>'Fuera del umbral bueno','insufficient_data'=>'Sin datos suficientes'][$q['field']['cwv']??'']??'unknown'];}
        }
        return ['site'=>$row['label'],'url'=>$row['base_url'],'generated_at'=>gmdate('c'),'period_days'=>$days,'inventory_observed_at'=>$row['received_at']?gmdate('c',(int)$row['received_at']):'unknown',
            'joomla_current_observation'=>$summary['joomla']['version']??'unknown','php_current_observation'=>$summary['runtime']['php_version']??'unknown',
            'pending_current_observation'=>$summary['updates']['pending_extensions']??'unknown','inventory_checks'=>(int)$checks['observations'],'successful_inventory_checks'=>(int)$checks['successful'],
            'incident_openings'=>$incidents]+PublicMonitor::coverage($observations,$from,time(),(int)($p?:300))+$quality;
    }
    public function csv(int $site,int $days):string{
        $report=$this->summary($site,$days);$file=fopen('php://temp','w+');fwrite($file,"\xEF\xBB\xBF");
        fputcsv($file,array_map(self::cell(...),array_keys($report)),',','"','');fputcsv($file,array_map(self::cell(...),array_values($report)),',','"','');rewind($file);$bytes=stream_get_contents($file);fclose($file);return $bytes;
    }
    public function portfolio(string $client,int $days):string{
        $rows=(new SiteRegistry($this->db,new CredentialVault(\Joomla\CMS\Factory::getApplication()->get('secret')),$this->user))->all();
        $rows=array_values(array_filter($rows,static fn($r)=>$client===''||($r['client']??'')===$client));if(!$rows||count($rows)>100)throw new \RuntimeException('Choose a portfolio with one to one hundred sites');
        $file=fopen('php://temp','w+');fwrite($file,"\xEF\xBB\xBF");$first=true;
        foreach($rows as $row){$report=$this->summary((int)$row['id'],$days);if($first){fputcsv($file,array_map(self::cell(...),array_keys($report)),',','"','');$first=false;}fputcsv($file,array_map(self::cell(...),array_values($report)),',','"','');}
        rewind($file);$bytes=stream_get_contents($file);fclose($file);return $bytes;
    }
    public function portfolioRows(string $client,int $days):array{
        $client=ReportDesign::text($client,120);
        $sites=(new SiteRegistry($this->db,new CredentialVault(\Joomla\CMS\Factory::getApplication()->get('secret')),$this->user))->all();
        $sites=array_values(array_filter($sites,static fn($site)=>$client===''||($site['client']??'')===$client));
        if(!$sites||count($sites)>100)throw new \RuntimeException('Choose between one and one hundred authorized sites');
        return array_map(fn($site)=>$this->summary((int)$site['id'],$days),$sites);
    }
    public function extensions(string $query):array{
        if($this->user->guest||!$this->user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $query=trim($query);if(strlen($query)<2||strlen($query)>120)return [];$found=[];
        $sites=(new SiteRegistry($this->db,new CredentialVault(\Joomla\CMS\Factory::getApplication()->get('secret')),$this->user))->all();
        foreach($sites as $site){$latest=(new InventoryStore($this->db))->latest((int)$site['id']);$section=$latest['inventory']['sections']['extensions']??[];
            if(($section['status']??'')!=='available')continue;
            foreach($section['data']['items']??[] as $extension){
                if(mb_stripos(($extension['name']??'').' '.($extension['element']??''),$query)===false)continue;
                $found[]=['site'=>(int)$site['id'],'label'=>$site['label'],'observed_at'=>$site['inventory_received_at'],'name'=>$extension['name'],'element'=>$extension['element'],'version'=>$extension['version']??null,'type'=>$extension['type']];if(count($found)>=1000)return $found;
            }
        }return $found;
    }
}
