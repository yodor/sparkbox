<?php
include_once("utils/bulk/BulkAction.php");
include_once("dbdriver/DBManager.php");

/**
 * Delete the selected rows - each with the bean's delete() (as the row action Delete: the ordered beans close the
 * gap of the positions, the foreign keys remove what belongs to the row), all or none (one transaction)
 */
class DeleteBulkAction extends BulkAction
{
    public function __construct()
    {
        parent::__construct("delete", tr("Delete"), tr("Delete the selected items (%s)?"));
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        //the bean's connection, one transaction for all
        $db = DBManager::Driver($bean->getDB()->getConfig()->getName());
        try {
            $db->transaction();
            foreach ($ids as $id) {
                $bean->delete((int)$id, $db);
            }
            $db->commit();
        }
        catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
        return tr("Deleted: %s", count($ids));
    }
}
