<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

final class ReportExports
{
    public const FORMATS=['csv'=>'text/csv; charset=utf-8','html'=>'text/html; charset=utf-8','pdf'=>'application/pdf'];
    public function __construct(private DatabaseInterface $db,private User $user) {}
    public function site(int $site,int $days,string $format,array $design):string
    { return self::render([(new Reports($this->db,$this->user))->summary($site,$days)],$format,$design); }
    public function portfolio(string $client,int $days,string $format,array $design):string
    { return self::render((new Reports($this->db,$this->user))->portfolioRows($client,$days),$format,$design); }
    public static function render(array $reports,string $format,array $design):string
    {
        if(!isset(self::FORMATS[$format]))throw new \InvalidArgumentException('Invalid report format');
        $design=ReportDesign::clean($design);
        if(!$reports||count($reports)>100)throw new \InvalidArgumentException('Invalid report scope');
        if($format==='pdf')return ReportDocument::pdf($reports,$design);
        if($format==='html')return ReportDocument::html($reports,$design);
        $keys=ReportDocument::columns($design);$file=fopen('php://temp','w+');
        try {
            fwrite($file,"\xEF\xBB\xBF");fputcsv($file,array_map(Reports::cell(...),$keys),',','"','');
            foreach($reports as $report){$values=array_map(static fn($key)=>$report[$key]??'unknown',$keys);fputcsv($file,array_map(Reports::cell(...),$values),',','"','');}
            rewind($file);return stream_get_contents($file);
        } finally { fclose($file); }
    }
}
