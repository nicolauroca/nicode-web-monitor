<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Unknown, incomplete, imported or stale observations never recover an existing quality incident. */
final class QualityAlerts
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    public function evaluate(int $site):void
    {
        SiteAccess::permit($this->user,$site,'nwm.quality');$policy=$this->db->setQuery('SELECT definition FROM #__nwm_quality_policies WHERE site='.$site)->loadResult();if(!$policy)return;
        $policy=json_decode($policy,true,24,JSON_THROW_ON_ERROR);if(($policy['alerts']??false)!==true)return;$unknown=false;$fault=false;$evaluated=0;
        foreach($policy['reviewed_jobs']??[] as $expected){
            if($expected['provider']==='crux_history')continue;$evaluated++;
            // Filter in SQL: a frequently analysed home must not hide another page's latest result.
            $where='site='.$site.' AND site_identity='.$this->db->quote($expected['site_identity']).' AND provider='.$this->db->quote($expected['provider']).' AND device='.$this->db->quote($expected['device'])
                ." AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.requested_url'))=".$this->db->quote($expected['target'])
                ." AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(data,'$.context.scope')),'url')=".$this->db->quote($expected['options']['scope']??'url');
            $row=$this->db->setQuery('SELECT data FROM #__nwm_quality_reports WHERE '.$where.' ORDER BY observed_at DESC,id DESC',0,1)->loadResult();$match=$row?json_decode($row,true,64,JSON_THROW_ON_ERROR):null;$previous=null;
            if($match){$old=$this->db->setQuery('SELECT data FROM #__nwm_quality_reports WHERE '.$where.' AND profile_key='.$this->db->quote($match['profile_key']).' AND observed_at<'.$this->db->quote($match['observed_at']).' ORDER BY observed_at DESC,id DESC',0,1)->loadResult();if($old)$previous=json_decode($old,true,64,JSON_THROW_ON_ERROR);}
            if(!$match||strtotime($match['observed_at'])<time()-10*86400){$unknown=true;continue;}
            if($match['status']!=='complete')$unknown=true;
            if($match['kind']==='field'){
                $state=$match['field']['cwv']??'insufficient_data';if($state==='not_passed')$fault=true;elseif($state!=='passed')$unknown=true;
            }elseif($match['kind']==='lab'){
                $score=$match['scores']['performance']??null;if($score===null)$unknown=true;elseif($score<$policy['minimum_score'])$fault=true;
                if($previous&&QualityContract::comparison($match,$previous)['comparable']&&$score!==null&&($previous['scores']['performance']??null)!==null&&$previous['scores']['performance']-$score>=$policy['regression_points'])$fault=true;
            }
        }
        (new Incidents($this->db,$this->user))->observe($site,'quality',$fault?true:($unknown||$evaluated===0?null:false),'warning');
    }
}
