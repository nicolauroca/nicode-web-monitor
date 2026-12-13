<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
/** Filters the complete authorised directory before sorting and pagination. */
final class Fleet
{
    public static function context(array $input):array{
        $r=[];foreach(['search','client','tag'] as $key){$v=$input[$key]??'';if(is_string($v)&&strlen($v)<=200&&!preg_match('/[\x00-\x1f\x7f]/',$v)&&trim($v)!=='')$r[$key]=trim($v);}
        foreach(['state'=>['all','recent','review','never'],'sort'=>['label','label_desc','priority','last'],'health'=>['all','critical','review','updates','php','joomla','security','storage','unknown']] as $key=>$values){if(in_array($input[$key]??'', $values,true))$r[$key]=$input[$key];}
        if(isset($input['page'])&&is_scalar($input['page']))$r['page']=max(1,min(100000,(int)$input['page']));return $r;
    }
    public static function select(array $rows,array $context):array{
        $rows=array_values(array_filter($rows,static function($row)use($context){
            $search=mb_strtolower($context['search']??'');$text=mb_strtolower($row['label'].' '.$row['base_url'].' '.($row['client']??'').' '.($row['tags']??'[]').' '.($row['server_group']??''));
            $state=match($row['check_state']){'never_checked'=>'never','recent_complete'=>'recent',default=>'review'};
            return ($search===''||str_contains($text,$search))&&(!isset($context['client'])||($row['client']??'')===$context['client'])&&(!isset($context['tag'])||in_array($context['tag'],json_decode($row['tags']??'[]',true)?:[],true))&&(($context['state']??'all')==='all'||$context['state']===$state)&&SiteHealth::matches($row['health'],$context['health']??'all');
        }));
        usort($rows,static function($a,$b)use($context){$sort=$context['sort']??'label';$comparison=match($sort){'priority'=>(['danger'=>0,'warning'=>1,'neutral'=>2,'success'=>3][$a['health']['tone']]??2)<=>(['danger'=>0,'warning'=>1,'neutral'=>2,'success'=>3][$b['health']['tone']]??2),'last'=>(int)($b['checks'][0]['checked_at']??0)<=>(int)($a['checks'][0]['checked_at']??0),'label_desc'=>strnatcasecmp($b['label'],$a['label']),default=>strnatcasecmp($a['label'],$b['label'])};return $comparison?:((int)$a['id']<=>(int)$b['id']);});
        $total=count($rows);$page=min(max(1,(int)($context['page']??1)),max(1,(int)ceil($total/25)));return ['rows'=>array_slice($rows,($page-1)*25,25),'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/25))];
    }
}
