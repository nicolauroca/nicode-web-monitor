<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
/** Native Joomla nested-set algorithms using an InnoDB row lock, without LOCK TABLES' implicit commit. */
final class TransactionalAsset extends \Joomla\CMS\Table\Asset
{
    protected function _lock(){
        $db=$this->getDatabase();
        $db->setQuery('SELECT id FROM #__assets WHERE id=1 FOR UPDATE')->loadResult();return true;
    }
    protected function _unlock(){return true;}
}
