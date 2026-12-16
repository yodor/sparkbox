<?php
include_once("beans/DBTableBean.php");
include_once("sql/SQLUpdate.php");

/**
 * A table whose rows have an order: 'position' 1..n. A scope (setPositionScope) - a column whose rows are ordered
 * among themselves: the photos of a product (prodID) - each product's photos 1..n; the moves, inserts and deletes of
 * a row change the positions of its scope only, also when the bean's select is not narrowed to it (the photos of
 * the product editor). Without a scope - the rows of the bean's select.
 */
abstract class OrderedDataBean extends DBTableBean
{
    protected string $positionScope = "";

    public function __construct(string $table_name, ?DBDriver $dbdriver = NULL)
    {
        parent::__construct($table_name, $dbdriver);

        if (!$this->haveColumn("position")) {
            throw new Exception("Incorrect table fields for OrderedDataBean");
        }
        $this->select->order("position", OrderDirection::ASC);
    }

    /**
     * The rows are ordered within the values of '$column' (the photos of a product: prodID)
     * @throws Exception
     */
    public function setPositionScope(string $column) : void
    {
        if (!$this->haveColumn($column)) throw new Exception("Incorrect position scope column: $column");
        $this->positionScope = $column;
    }

    public function getPositionScope() : string
    {
        return $this->positionScope;
    }

    /**
     * The position of the row '$id' and the value of its scope ('position', and the scope column)
     * @throws Exception
     */
    protected function positionRow(int $id) : array
    {
        $row = array("position" => (int)$this->getValue($id, "position"));
        if ($this->positionScope !== "") $row[$this->positionScope] = $this->getValue($id, $this->positionScope);
        return $row;
    }

    /**
     * The select of the rows ordered with '$row' - those of its scope (the bean's select without a scope)
     */
    protected function scopeSelect(array $row = array()) : SQLSelect
    {
        $select = clone $this->select;
        if ($this->positionScope !== "" && isset($row[$this->positionScope])) {
            $select->where()->match($this->positionScope, $row[$this->positionScope]);
        }
        return $select;
    }

    public function delete(int $id, ?DBDriver $db = NULL) : int
    {

        $code = function (DBDriver $db) use ($id) {

            $row = $this->positionRow($id);
            $pos = $row["position"];

            Debug::ErrorLog("Deleting item with position: $pos");

            parent::delete($id, $db);

            $update = new SQLUpdate($this->scopeSelect($row));
            $update->column("position")->set("position - 1");
            $update->where()->expression("position > :pos");
            $update->where()->bind(":pos", $pos);

            $db->query($update)->free();

        };

        return $this->handleTransaction($code, $db);

    }

    public function insert(array $row, ?DBDriver $db = NULL): int
    {
        if (!isset($row["position"])) {
            Debug::ErrorLog("Position field is missing - using max(position) + 1");
            $pos = $this->getMaxPosition($db, $row);
            $row["position"] = ($pos + 1);
        }
        return parent::insert($row, $db);
    }

    public function reorderFixed(int $id, int $new_pos, ?DBDriver $db = NULL) : void
    {

        $row = $this->positionRow($id);
        $pos = $row["position"];
        $select = $this->scopeSelect($row);

        $maxp = $this->getMaxPosition($db, $row);

        if ($new_pos < 1) $new_pos = 1;

        Debug::ErrorLog("ID[$id] position $pos -> $new_pos | MAX: $maxp");

        $code = function (DBDriver $db) use ($id, $pos, $new_pos, $select) {

            $update = new SQLUpdate($select);
            $update->column("position")->set("position - 1");
            $update->where()->expression("position > :pos");
            $update->where()->bind(":pos", $pos);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->column("position")->set("position + 1");
            $update->where()->expression("position >= :new_pos");
            $update->where()->bind(":new_pos", $new_pos);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->set("position", $new_pos);
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();
        };

        $this->handleTransaction($code, $db);

    }

    public function reorderTop(int $id, ?DBDriver $db = NULL) : void
    {

        $row = $this->positionRow($id);
        $pos = $row["position"];
        $select = $this->scopeSelect($row);

        if ($pos == 1) {
            throw new Exception("Already at top position");
        }

        Debug::ErrorLog("ID[$id] reposition: $pos -> 1");

        $code = function (DBDriver $db) use ($id, $pos, $select) {
            $update = new SQLUpdate($select);
            $update->column("position")->set("position + 1");
            $update->where()->expression("position < :pos");
            $update->where()->bind(":pos", $pos);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->set("position", 1);
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();
        };

        $this->handleTransaction($code, $db);

    }

    public function reorderBottom(int $id, ?DBDriver $db = NULL) : void
    {

        $row = $this->positionRow($id);
        $pos = $row["position"];
        $select = $this->scopeSelect($row);
        $max_pos = $this->getMaxPosition($db, $row);

        if ($pos == $max_pos) {
            throw new Exception("Already at bottom position");
        }

        Debug::ErrorLog("ID[$id] reposition: $pos -> $max_pos");

        $code = function (DBDriver $db) use ($id, $pos, $max_pos, $select) {
            $update = new SQLUpdate($select);
            $update->column("position")->set("position - 1");
            $update->where()->expression("position > :pos");
            $update->where()->bind(":pos", $pos);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->set("position", $max_pos);
            $update->where()->match($this->prkey , $id);
            $db->query($update)->free();

        };

        $this->handleTransaction($code, $db);

    }

    public function reorderUp(int $id, ?DBDriver $db = NULL) : void
    {

        $row = $this->positionRow($id);
        $pos = $row["position"];
        $select = $this->scopeSelect($row);

        if ($pos - 1 < 1) {
            //already at top
            throw new Exception("Already at top position");
        }

        Debug::ErrorLog("ID[$id] - reposition $pos -> " . ($pos - 1));

        $code = function (DBDriver $db) use ($id, $pos, $select) {
            //parked at 0 while the neighbour moves - positions start at 1, and an unsigned position column
            //(dynamic_pages, brands) refuses -1 (the move was rolled back)
            $update = new SQLUpdate($select);
            $update->set("position", 0);
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->column("position")->set("position + 1");
            $update->where()->match("position", ($pos - 1));
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->set("position", ($pos - 1));
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();
        };

        $this->handleTransaction($code, $db);

    }

    public function reorderDown(int $id, ?DBDriver $db = NULL) : void
    {
        $row = $this->positionRow($id);
        $pos = $row["position"];
        $select = $this->scopeSelect($row);

        $max_pos = $this->getMaxPosition($db, $row);
        if ($pos + 1 > $max_pos) {
            throw new Exception("Already at bottom position");
        }

        Debug::ErrorLog("ID[$id] reposition $pos -> " . ($pos + 1));

        $code = function (DBDriver $db) use ($id, $pos, $select) {

            //parked at 0 while the neighbour moves - positions start at 1, and an unsigned position column
            //(dynamic_pages, brands) refuses -1 (the move was rolled back)
            $update = new SQLUpdate($select);
            $update->set("position", 0);
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->column("position")->set("position - 1");
            $update->where()->match("position", ($pos + 1));
            $db->query($update)->free();

            $update = new SQLUpdate($select);
            $update->set("position", ($pos + 1));
            $update->where()->match($this->prkey, $id);
            $db->query($update)->free();

        };

        $this->handleTransaction($code, $db);

    }

    /**
     * The last position - of the scope of '$row' (its scope column's value) when the bean has a scope
     */
    public function getMaxPosition(?DBDriver $db = null, array $row = array()): int
    {
        $db = $db ?? $this->db;

        $selectMax = $this->scopeSelect($row);
        $selectMax->alias("MAX(position)", "max_position");
        $selectMax->setMeta("GET_MAX");

        $query = new SelectQuery($selectMax);
        $query->exec(null, $db);
        if ($result = $query->nextResult()) {
            $query->free();
            return (int)$result->get("max_position");
        }
        return -1;
    }

}