<?php
/**
 * NestedSetBean: the moves keep a valid tree - re-parenting (update with parentID), the moves among siblings
 * (moveLeft / moveRight) and the moves to a place (moveTo - the drag and drop of the admin trees): lft / rgt agree
 * with parentID, the siblings keep their order, a node is not moved into itself.
 */
include_once("beans/NestedSetBean.php");

class TestTreeBean extends NestedSetBean
{
    public function __construct(string $table)
    {
        $this->createString = "CREATE TABLE `$table` (`nID` int(11) unsigned NOT NULL AUTO_INCREMENT, `title` varchar(20) NOT NULL DEFAULT '',
            `parentID` int(11) unsigned NOT NULL DEFAULT 0, `lft` int(11) unsigned NOT NULL DEFAULT 0, `rgt` int(11) unsigned NOT NULL DEFAULT 0,
            `visible` tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY (`nID`)) ENGINE=InnoDB";
        parent::__construct($table);
    }
}

/**
 * The tree as the lft / rgt make it: "id(children...)" in order - and checks that it agrees with parentID and that
 * the numbers are 1..2n without gaps
 */
function nestedTree(PDO $pdo, string $table) : string
{
    $rows = $pdo->query("SELECT nID, parentID, lft, rgt FROM `$table` ORDER BY lft")->fetchAll(PDO::FETCH_ASSOC);
    $numbers = array();
    foreach ($rows as $row) { $numbers[] = (int)$row["lft"]; $numbers[] = (int)$row["rgt"]; }
    sort($numbers);
    if ($numbers !== range(1, 2 * count($rows))) throw new Exception("lft / rgt not 1..2n: " . implode(",", $numbers));
    $stack = array();
    $out = "";
    foreach ($rows as $row) {
        while (count($stack) > 0 && (int)end($stack)["rgt"] < (int)$row["lft"]) { array_pop($stack); $out .= ")"; }
        $parent = count($stack) > 0 ? (int)end($stack)["nID"] : 0;
        if ($parent !== (int)$row["parentID"]) throw new Exception("node {$row["nID"]}: parentID {$row["parentID"]}, inside $parent");
        $out .= ($out !== "" && !str_ends_with($out, "(") ? " " : "") . $row["nID"] . "(";
        $stack[] = $row;
    }
    while (count($stack) > 0) { array_pop($stack); $out .= ")"; }
    return str_replace("()", "", $out);
}

test("nested set: re-parenting keeps the tree valid (random moves), updates without parentID do not move", function () {
    $table = "test_tree_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    try {
        $bean = new TestTreeBean($table);
        $ids = array();
        //1(2(3 4) 5) 6(7)
        $ids[1] = $bean->insert(array("title" => "1"));
        $ids[2] = $bean->insert(array("title" => "2", "parentID" => $ids[1]));
        $ids[3] = $bean->insert(array("title" => "3", "parentID" => $ids[2]));
        $ids[4] = $bean->insert(array("title" => "4", "parentID" => $ids[2]));
        $ids[5] = $bean->insert(array("title" => "5", "parentID" => $ids[1]));
        $ids[6] = $bean->insert(array("title" => "6"));
        $ids[7] = $bean->insert(array("title" => "7", "parentID" => $ids[6]));
        assertSame("1(2(3 4) 5) 6(7)", nestedTree($pdo, $table));

        //a field only - no move (no parentID in the row)
        $bean->update($ids[3], array("visible" => 0));
        assertSame("1(2(3 4) 5) 6(7)", nestedTree($pdo, $table), "update without parentID");

        //under another parent - the last child
        $bean->update($ids[2], array("parentID" => $ids[6]));
        assertSame("1(5) 6(7 2(3 4))", nestedTree($pdo, $table), "to the right");
        $bean->update($ids[2], array("parentID" => $ids[1]));
        assertSame("1(5 2(3 4)) 6(7)", nestedTree($pdo, $table), "to the left");
        $bean->update($ids[7], array("parentID" => 0));
        assertSame("1(5 2(3 4)) 6 7", nestedTree($pdo, $table), "to the top");
        $bean->update($ids[1], array("parentID" => $ids[7]));
        assertSame("6 7(1(5 2(3 4)))", nestedTree($pdo, $table), "a subtree down");

        $failed = false;
        try { $bean->update($ids[7], array("parentID" => $ids[3])); } catch (Exception $e) { $failed = true; }
        assertTrue($failed, "not into its own subtree");
        $failed = false;
        try { $bean->update($ids[7], array("parentID" => $ids[7])); } catch (Exception $e) { $failed = true; }
        assertTrue($failed, "not under itself");

        //random moves: the tree stays valid
        mt_srand(7);
        for ($i = 0; $i < 120; $i++) {
            $node = $ids[mt_rand(1, 7)];
            $parent = (mt_rand(0, 4) === 0) ? 0 : $ids[mt_rand(1, 7)];
            try { $bean->update($node, array("parentID" => $parent)); } catch (Exception $e) { }
            nestedTree($pdo, $table);
        }
        assertTrue(true);
    }
    finally {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});

test("nested set: moveTo a place (before a sibling, last child, top level), moveLeft / moveRight, delete - the tree stays valid", function () {
    $table = "test_tree_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    try {
        $bean = new TestTreeBean($table);
        $ids = array();
        $ids[1] = $bean->insert(array("title" => "1"));
        $ids[2] = $bean->insert(array("title" => "2", "parentID" => $ids[1]));
        $ids[3] = $bean->insert(array("title" => "3", "parentID" => $ids[2]));
        $ids[4] = $bean->insert(array("title" => "4", "parentID" => $ids[2]));
        $ids[5] = $bean->insert(array("title" => "5", "parentID" => $ids[1]));
        $ids[6] = $bean->insert(array("title" => "6"));
        $ids[7] = $bean->insert(array("title" => "7", "parentID" => $ids[6]));
        $name = fn(string $tree) : string => preg_replace_callback("/\\d+/", fn($m) => (string)array_search((int)$m[0], $ids), $tree);

        $bean->moveTo($ids[4], $ids[2], $ids[3]);
        assertSame("1(2(4 3) 5) 6(7)", $name(nestedTree($pdo, $table)), "before its sibling");
        $bean->moveTo($ids[4], $ids[2], 0);
        assertSame("1(2(3 4) 5) 6(7)", $name(nestedTree($pdo, $table)), "the last child");
        $bean->moveTo($ids[5], $ids[6], $ids[7]);
        assertSame("1(2(3 4)) 6(5 7)", $name(nestedTree($pdo, $table)), "under another parent, before its child");
        $bean->moveTo($ids[6], 0, $ids[1]);
        assertSame("6(5 7) 1(2(3 4))", $name(nestedTree($pdo, $table)), "the top level, first");
        $bean->moveTo($ids[3], 0, 0);
        assertSame("6(5 7) 1(2(4)) 3", $name(nestedTree($pdo, $table)), "the top level, last");
        $bean->moveTo($ids[3], $ids[3 - 1], $ids[4]);
        assertSame("6(5 7) 1(2(3 4))", $name(nestedTree($pdo, $table)), "back");
        $bean->moveTo($ids[4], $ids[2], 0);
        assertSame("6(5 7) 1(2(3 4))", $name(nestedTree($pdo, $table)), "at its place - nothing");

        foreach (array(array($ids[1], $ids[3], 0), array($ids[2], $ids[2], 0), array($ids[3], $ids[2], $ids[7])) as [$id, $parent, $before]) {
            $failed = false;
            try { $bean->moveTo($id, $parent, $before); } catch (Exception $e) { $failed = true; }
            assertTrue($failed, "refused: $id under $parent before $before");
        }
        assertSame("6(5 7) 1(2(3 4))", $name(nestedTree($pdo, $table)), "unchanged after the refused moves");

        $bean->moveRight($ids[5]);
        assertSame("6(7 5) 1(2(3 4))", $name(nestedTree($pdo, $table)), "moveRight");
        $bean->moveLeft($ids[1]);
        assertSame("1(2(3 4)) 6(7 5)", $name(nestedTree($pdo, $table)), "moveLeft of a subtree");

        //random places
        mt_srand(11);
        for ($i = 0; $i < 200; $i++) {
            $node = $ids[mt_rand(1, 7)];
            $parent = (mt_rand(0, 4) === 0) ? 0 : $ids[mt_rand(1, 7)];
            $children = $pdo->query("SELECT nID FROM `$table` WHERE parentID = " . (int)$parent . " ORDER BY lft")->fetchAll(PDO::FETCH_COLUMN);
            $before = (count($children) > 0 && mt_rand(0, 2) > 0) ? (int)$children[array_rand($children)] : 0;
            try { $bean->moveTo($node, $parent, $before); } catch (Exception $e) { }
            nestedTree($pdo, $table);
        }

        //delete - the children go to its parent
        $bean->moveTo($ids[2], 0, 0);
        $bean->moveTo($ids[1], 0, 0);
        $bean->moveTo($ids[2], $ids[1], 0);
        $bean->moveTo($ids[3], $ids[2], 0);
        $bean->delete($ids[2]);
        nestedTree($pdo, $table);
        assertSame((string)$pdo->query("SELECT parentID FROM `$table` WHERE nID = " . $ids[3])->fetchColumn(), (string)$ids[1], "the child of the deleted under its parent");
    }
    finally {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});
