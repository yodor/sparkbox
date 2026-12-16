<?php
/**
 * The selection of the admin lists: BulkActionResponder takes the ids of the list's own query only (the filter),
 * 'all' is the filtered list, POST only; DeleteBulkAction deletes them in one transaction, UpdateBulkAction sets fields;
 * an action knows the whole list was asked for and can go elsewhere after.
 */
include_once("pages/SparkPage.php");
include_once("responders/BulkActionResponder.php");
include_once("utils/bulk/DeleteBulkAction.php");
include_once("utils/bulk/UpdateBulkAction.php");
include_once("beans/DBTableBean.php");

class TestSelectionBean extends DBTableBean
{
    public function __construct(string $table)
    {
        $this->createString = "CREATE TABLE `$table` (`sID` int(11) unsigned NOT NULL AUTO_INCREMENT, `title` varchar(50) NOT NULL,
            PRIMARY KEY (`sID`)) ENGINE=InnoDB";
        parent::__construct($table);
    }
}

/**
 * A responder for the list of '$bean' filtered to the titles starting with 'A', as the request '$get' / '$post' asks
 */
function selectionResponder(TestSelectionBean $bean, array $get, array $post) : BulkActionResponder
{
    $query = $bean->query($bean->key(), "title");
    $query->stmt->where()->expression("title LIKE 'A%'");
    $query->stmt->limit(1);
    $_GET = $get;
    $_POST = $post;
    $_REQUEST = $get + $post;
    $_SERVER["REQUEST_METHOD"] = count($post) > 0 ? "POST" : "GET";
    $_SERVER["QUERY_STRING"] = http_build_query($get);
    $responder = new BulkActionResponder($query, $bean);
    $responder->addAction(new DeleteBulkAction());
    return $responder;
}

test("selection: the ids of the list only (its filter, not its page), 'all' the filtered list, POST only; Delete in one go", function () {
    $table = "test_selection_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    $saved = array($_GET, $_POST, $_REQUEST, $_SERVER["REQUEST_METHOD"] ?? null, $_SERVER["QUERY_STRING"] ?? null);
    try {
        $bean = new TestSelectionBean($table);
        $ids = array();
        foreach (array("A1", "A2", "A3", "B1") as $title) $ids[$title] = $bean->insert(array("title" => $title));
        $get = array("responder" => BulkActionResponder::class, "bulk" => "delete");

        //a link (GET) is not accepted
        assertTrue(!selectionResponder($bean, $get, array())->accept(), "GET refused");

        //the selected ids: one outside the filter (B1) left out; the page limit of the list does not apply
        $responder = selectionResponder($bean, $get, array("ids" => $ids["A1"] . "," . $ids["A3"] . "," . $ids["B1"] . ",x,-5"));
        assertTrue($responder->accept(), "POST accepted");
        $responder->process();
        $left = $pdo->query("SELECT title FROM `$table` ORDER BY title")->fetchAll(PDO::FETCH_COLUMN);
        assertSame(array("A2", "B1"), $left);

        //all of the filtered list
        selectionResponder($bean, $get, array("all" => "1"))->process();
        $left = $pdo->query("SELECT title FROM `$table` ORDER BY title")->fetchAll(PDO::FETCH_COLUMN);
        assertSame(array("B1"), $left, "B1 is not in the list");

        //an unknown action
        $failed = false;
        try { selectionResponder($bean, array("responder" => BulkActionResponder::class, "bulk" => "drop"), array("all" => "1"))->process(); }
        catch (Exception $e) { $failed = true; }
        assertTrue($failed, "unknown action refused");
    }
    finally {
        [$_GET, $_POST, $_REQUEST] = $saved;
        $_SERVER["REQUEST_METHOD"] = $saved[3];
        $_SERVER["QUERY_STRING"] = $saved[4];
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});

test("selection: UpdateBulkAction sets the fields of the selected; an action learns 'the whole list' and where to go after", function () {
    $table = "test_selection_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    $saved = array($_GET, $_POST, $_REQUEST, $_SERVER["REQUEST_METHOD"] ?? null, $_SERVER["QUERY_STRING"] ?? null);
    try {
        $bean = new TestSelectionBean($table);
        $ids = array();
        foreach (array("A1", "A2", "B1") as $title) $ids[$title] = $bean->insert(array("title" => $title));

        $responder = selectionResponder($bean, array("responder" => BulkActionResponder::class, "bulk" => "rename"), array("ids" => $ids["A2"] . "," . $ids["B1"]));
        $responder->addAction(new UpdateBulkAction("rename", "Rename", array("title" => "Z")));
        $responder->process();
        $left = $pdo->query("SELECT title FROM `$table` ORDER BY sID")->fetchAll(PDO::FETCH_COLUMN);
        assertSame(array("A1", "Z", "B1"), $left, "B1 is not in the list");

        //an unknown field
        $failed = false;
        try { (new UpdateBulkAction("x", "X", array("nope" => 1)))->process(array($ids["A1"]), $bean); }
        catch (Exception $e) { $failed = true; }
        assertTrue($failed, "unknown field refused");

        //the whole list, and the address after
        $probe = new class extends BulkAction {
            public ?bool $whole = null;
            public function __construct() { parent::__construct("probe", "Probe"); }
            public function process(array $ids, DBTableBean $bean) : string
            {
                $this->whole = $this->wholeList;
                $this->successURL = "/after";
                return "";
            }
        };
        $responder = selectionResponder($bean, array("responder" => BulkActionResponder::class, "bulk" => "probe"), array("all" => "1"));
        $responder->addAction($probe);
        $responder->process();
        assertSame(true, $probe->whole, "all=1 is the whole list");
        assertSame("/after", $responder->getSuccessUrl());

        $responder = selectionResponder($bean, array("responder" => BulkActionResponder::class, "bulk" => "probe"), array("ids" => (string)$ids["A1"]));
        $responder->addAction($probe);
        $responder->process();
        assertSame(false, $probe->whole, "picked rows");
    }
    finally {
        [$_GET, $_POST, $_REQUEST] = $saved;
        $_SERVER["REQUEST_METHOD"] = $saved[3];
        $_SERVER["QUERY_STRING"] = $saved[4];
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});
