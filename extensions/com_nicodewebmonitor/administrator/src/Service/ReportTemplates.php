<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Designs are private to their author. Data access is checked separately for every report. */
final class ReportTemplates
{
    public function __construct(private DatabaseInterface $db,private User $user) {}
    private function permit(): void
    {
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
    }
    public function all(): array
    {
        $this->permit();return $this->db->setQuery('SELECT id,label,revision,updated_at FROM #__nwm_report_templates WHERE actor='.(int)$this->user->id.' ORDER BY label,id',0,25)->loadAssocList();
    }
    public function get(int $id): array
    {
        $this->permit();$row=$this->db->setQuery('SELECT * FROM #__nwm_report_templates WHERE id='.$id.' AND actor='.(int)$this->user->id)->loadAssoc();
        if(!$row)throw new \RuntimeException('Template unavailable',403);
        $row['design']=ReportDesign::clean(json_decode($row['definition'],true,16,JSON_THROW_ON_ERROR));unset($row['definition']);return $row;
    }
    public function design(int $id): array { $this->permit();return $id===0?ReportDesign::defaults():$this->get($id)['design']; }
    public function save(int $id,string $label,array $design,string $expected): int
    {
        $this->permit();$label=ReportDesign::text($label,120);$design=ReportDesign::clean($design);
        if($label==='')throw new \InvalidArgumentException('Template name required');
        $definition=json_encode($design,JSON_THROW_ON_ERROR);$revision=hash('sha256',$label."\0".$definition);
        $this->db->transactionStart(true);
        try {
            if($id>0) {
                $row=$this->db->setQuery('SELECT revision FROM #__nwm_report_templates WHERE id='.$id.' AND actor='.(int)$this->user->id.' FOR UPDATE')->loadAssoc();
                if(!$row)throw new \RuntimeException('Template unavailable',403);
                if(!hash_equals($row['revision'],$expected))throw new \RuntimeException('Template changed; reload before saving');
                $this->db->setQuery('UPDATE #__nwm_report_templates SET label='.$this->db->quote($label).',definition='.$this->db->quote($definition).',revision='.$this->db->quote($revision).',updated_at='.time().' WHERE id='.$id)->execute();
            } else {
                // Serialize the per-author limit, including concurrent new tabs.
                $this->db->setQuery('SELECT id FROM #__users WHERE id='.(int)$this->user->id.' FOR UPDATE')->loadResult();
                if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_report_templates WHERE actor='.(int)$this->user->id)->loadResult()>=25)throw new \RuntimeException('Template limit');
                $record=(object)['actor'=>(int)$this->user->id,'label'=>$label,'definition'=>$definition,'revision'=>$revision,'updated_at'=>time()];
                $this->db->insertObject('#__nwm_report_templates',$record);$id=(int)$this->db->insertid();
            }
            $this->db->transactionCommit(true);return $id;
        } catch(\Throwable $error) { $this->db->transactionRollback(true);throw $error; }
    }
    public function remove(int $id,string $revision,bool $confirmed): void
    {
        $this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->db->setQuery('DELETE FROM #__nwm_report_templates WHERE id='.$id.' AND actor='.(int)$this->user->id.' AND revision='.$this->db->quote($revision))->execute();
        if($this->db->getAffectedRows()!==1)throw new \RuntimeException('Template changed or unavailable');
    }
}
