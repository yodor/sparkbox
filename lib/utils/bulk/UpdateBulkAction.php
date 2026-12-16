<?php
include_once("utils/bulk/BulkAction.php");
include_once("dbdriver/DBManager.php");

/**
 * Sets fields of the selected rows to fixed values - Show / Hide, Suspend / Enable:
 *
 *   $bulk->addAction(new UpdateBulkAction("hide", tr("Hide"), array("visible" => 0)));
 */
class UpdateBulkAction extends BulkAction
{
    protected array $values;

    public function __construct(string $name, string $label, array $values, string $confirm = "")
    {
        if (count($values) < 1) throw new Exception("No fields to set");
        parent::__construct($name, $label, $confirm);
        $this->values = $values;
    }

    public function getValues() : array
    {
        return $this->values;
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        foreach (array_keys($this->values) as $field) {
            if (!$bean->haveColumn($field)) throw new Exception("Unknown field: $field");
        }

        //the bean's connection, one transaction for all
        $db = DBManager::Driver($bean->getDB()->getConfig()->getName());
        try {
            $db->transaction();
            foreach ($ids as $id) {
                $bean->update((int)$id, $this->values, $db);
            }
            $db->commit();
        }
        catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
        return tr("Updated: %s", count($ids));
    }
}
