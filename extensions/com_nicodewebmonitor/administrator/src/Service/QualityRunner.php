<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;

/** Completion heartbeat of the independent Central CLI; never inferred from an administrator GET. */
final class QualityRunner
{
    public static function record(DatabaseInterface $db,string $state):void
    {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent quality CLI required');
        if(!preg_match('/^[a-z_]{1,24}$/D',$state))$state='attention_required';
        $db->setQuery('INSERT INTO #__nwm_quality_runner (id,last_seen,last_state) VALUES (1,'.time().','.$db->quote($state).') ON DUPLICATE KEY UPDATE last_seen=VALUES(last_seen),last_state=VALUES(last_state)')->execute();
    }
    public static function status(DatabaseInterface $db):array
    {
        $row=$db->setQuery('SELECT last_seen,last_state FROM #__nwm_quality_runner WHERE id=1')->loadAssoc();
        return ['seen'=>(int)($row['last_seen']??0),'state'=>$row['last_state']??'never','recent'=>$row&&(int)$row['last_seen']>=time()-300&&(int)$row['last_seen']<=time()+60];
    }
}
