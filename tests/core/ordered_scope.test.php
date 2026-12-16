<?php
/**
 * OrderedDataBean with a position scope (the photos of each product): the positions of each scope 1..n - inserts,
 * moves and deletes change the rows of the same scope only, also with the bean's select not narrowed to it.
 */
include_once("beans/OrderedDataBean.php");

class TestScopedOrderBean extends OrderedDataBean
{
    public function __construct(string $table)
    {
        $this->createString = "CREATE TABLE `$table` (`oID` int(11) unsigned NOT NULL AUTO_INCREMENT, `grp` int(11) unsigned NOT NULL,
            `position` int(11) unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`oID`)) ENGINE=InnoDB";
        parent::__construct($table);
        $this->setPositionScope("grp");
    }
}

test("ordered bean: a position scope - each group 1..n; moves, inserts and deletes stay in the group", function () {
    $table = "test_order_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    try {
        $bean = new TestScopedOrderBean($table);
        $ids = array();
        foreach (array("a1" => 1, "b1" => 2, "a2" => 1, "b2" => 2, "a3" => 1) as $name => $grp) {
            $ids[$name] = $bean->insert(array("grp" => $grp));
        }
        $order = function () use ($pdo, $table, $ids) : string {
            $names = array_flip($ids);
            $rows = $pdo->query("SELECT oID, grp, position FROM `$table` ORDER BY grp, position")->fetchAll(PDO::FETCH_ASSOC);
            return implode(" ", array_map(fn($r) => $names[$r["oID"]] . ":" . $r["position"], $rows));
        };
        assertSame("a1:1 a2:2 a3:3 b1:1 b2:2", $order(), "inserts: 1..n in each group");

        $bean->reorderFixed($ids["a1"], 3);
        assertSame("a2:1 a3:2 a1:3 b1:1 b2:2", $order(), "fixed");
        $bean->reorderTop($ids["a1"]);
        assertSame("a1:1 a2:2 a3:3 b1:1 b2:2", $order(), "top");
        $bean->reorderBottom($ids["b1"]);
        assertSame("a1:1 a2:2 a3:3 b2:1 b1:2", $order(), "bottom - the group's last");
        $bean->reorderDown($ids["a2"]);
        assertSame("a1:1 a3:2 a2:3 b2:1 b1:2", $order(), "down");
        $bean->reorderUp($ids["a2"]);
        assertSame("a1:1 a2:2 a3:3 b2:1 b1:2", $order(), "up");

        $failed = false;
        try { $bean->reorderDown($ids["a3"]); } catch (Exception $e) { $failed = true; }
        assertTrue($failed, "the last of its group does not move down");

        $bean->delete($ids["a1"]);
        assertSame("a2:1 a3:2 b2:1 b1:2", $order(), "delete renumbers its group");
    }
    finally {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});
