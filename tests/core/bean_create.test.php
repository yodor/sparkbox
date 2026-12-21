<?php
include_once("sql/RawSQLSelect.php");
/**
 * DBTableBean creates its missing table from the create string - also when the table references a table that
 * does not exist yet (beans created in any order on a fresh install); the foreign key works once both exist.
 */
include_once("beans/DBTableBean.php");

class TestFKChildBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `test_fk_child` (
  `cID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `pID` int(11) unsigned NOT NULL,
  PRIMARY KEY (`cID`),
  KEY `pID` (`pID`),
  CONSTRAINT `test_fk_child_ibfk_1` FOREIGN KEY (`pID`) REFERENCES `test_fk_parent` (`pID`) ON DELETE CASCADE
) ENGINE=InnoDB";

    public function __construct()
    {
        parent::__construct("test_fk_child");
    }
}

class TestFKParentBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `test_fk_parent` (
  `pID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`pID`)
) ENGINE=InnoDB";

    public function __construct()
    {
        parent::__construct("test_fk_parent");
    }
}

test("a table referencing a table that does not exist yet is created; the foreign key works after", function () {
    $pdo = TestPDO();
    $pdo->exec("DROP TABLE IF EXISTS test_fk_child");
    $pdo->exec("DROP TABLE IF EXISTS test_fk_parent");

    new TestFKChildBean();
    assertTrue((bool)$pdo->query("SHOW TABLES LIKE 'test_fk_child'")->fetch(), "child table not created");
    new TestFKParentBean();

    //foreign key checks are back on for the connection
    $row = DBManager::Driver()->query(new RawSQLSelect("SELECT @@foreign_key_checks AS c"));
    assertSame(1, (int)$row->fetch()["c"]);
    $row->free();

    $pdo->exec("INSERT INTO test_fk_parent (pID) VALUES (1)");
    $pdo->exec("INSERT INTO test_fk_child (pID) VALUES (1)");
    assertThrows(function () use ($pdo) {
        $pdo->exec("INSERT INTO test_fk_child (pID) VALUES (99)");
    }, "foreign key constraint");
    $pdo->exec("DELETE FROM test_fk_parent WHERE pID = 1");
    assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM test_fk_child")->fetchColumn(), "cascade");

    $pdo->exec("DROP TABLE test_fk_child");
    $pdo->exec("DROP TABLE test_fk_parent");
});

class TestGrowBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `test_grow` (
  `gID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL DEFAULT '',
  `working_hours` text DEFAULT NULL,
  `footer` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`gID`),
  KEY `footer` (`footer`)
) ENGINE=InnoDB";

    public function __construct()
    {
        parent::__construct("test_grow");
    }
}

test("the columns a later create string brings are added to an existing table - only added, its rows kept", function () {
    $pdo = TestPDO();
    $pdo->exec("DROP TABLE IF EXISTS test_grow");
    $pdo->exec("CREATE TABLE test_grow (gID int(11) unsigned NOT NULL AUTO_INCREMENT, name varchar(255) NOT NULL DEFAULT '', legacy int DEFAULT 7, PRIMARY KEY (gID)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO test_grow (name) VALUES ('a')");

    assertSame(array("gID", "name", "working_hours", "footer"), array_keys(DBTableBean::CreateColumns((new ReflectionClass(TestGrowBean::class))->getDefaultProperties()["createString"])));

    $bean = new TestGrowBean();
    assertTrue($bean->haveColumn("working_hours") && $bean->haveColumn("footer"), "the new columns");
    assertTrue($bean->haveColumn("legacy"), "a column of the table only stays");
    $row = $pdo->query("SELECT name, footer, working_hours, legacy FROM test_grow")->fetch(PDO::FETCH_ASSOC);
    assertSame(array("name" => "a", "footer" => 0, "working_hours" => null, "legacy" => 7), array_map(fn($v) => is_numeric($v) ? (int)$v : $v, $row));
    $id = $bean->insert(array("name" => "b", "working_hours" => "9-18", "footer" => 1));
    assertSame("9-18", $bean->getValue($id, "working_hours"));
    $pdo->exec("DROP TABLE test_grow");
});

class TestCountBean extends DBTableBean
{
    protected string $createString = "CREATE TABLE `test_count` (
  `cID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`cID`)
) ENGINE=InnoDB";

    public function __construct()
    {
        parent::__construct("test_count");
    }
}

test("DBTableBean::count(): the rows of the table (it answered 0 - a LIMIT 0 in its count query)", function () {
    $bean = new TestCountBean();
    $first = $bean->insert(array("name" => "one"));
    $second = $bean->insert(array("name" => "two"));
    try {
        assertTrue($bean->count() >= 2, "the rows: " . $bean->count());
        $before = $bean->count();
        $bean->delete($second);
        assertSame($before - 1, $bean->count(), "one row less");
    }
    finally {
        DBManager::Driver()->query(new RawSQLSelect("DROP TABLE IF EXISTS test_count"))->free();
    }
});
