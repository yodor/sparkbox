<?php
/**
 * The row actions of the admin lists and trees as a menu (Action::RenderActionsMenu) and the ordered beans the
 * position actions move (an unsigned position column - the dynamic pages).
 */
include_once("components/Action.php");
include_once("components/renderers/cells/ActionsCell.php");
include_once("beans/OrderedDataBean.php");

function rowAction(string $name, string $href) : Action
{
    $action = new Action($name, $href);
    $action->setContents($name);
    return $action;
}

test("row actions menu: Edit a button; in the menu the position, then the others, then Delete; separators and disabled ones out", function () {
    $hidden = rowAction("Hidden", "/h");
    $hidden->setRenderEnabled(false);
    $actions = array(rowAction("Edit", "/e"), Action::PipeSeparator(), rowAction("Delete", "/d"), Action::RowSeparator(),
                     rowAction("previous", "/p"), Action::PipeSeparator(), rowAction("next", "/n"), Action::RowSeparator(),
                     rowAction("Preview", "/v"), Action::RowSeparator(), $hidden, rowAction("fixed", "/f"), rowAction("Photo Gallery", "/g"));
    ob_start();
    Action::RenderActionsMenu($actions);
    $html = (string)ob_get_clean();

    //Edit before the menu button, as a button
    assertTrue((bool)preg_match("#^<div class='ActionsMenu'><a class='Action button' action='Edit'[^>]*href='/e'>Edit</a><button type='button' class='more' popovertarget='(ActionsMenu\d+)'#", $html), $html);
    preg_match("#popovertarget='(ActionsMenu\d+)'#", $html, $match);
    assertTrue(str_contains($html, "<div class='list' id='{$match[1]}' popover>"), "the menu of the button");
    //the order in the menu and the groups
    preg_match_all("#action='([^']+)'#", substr($html, strpos($html, "class='list'")), $names);
    assertSame(array("previous", "next", "fixed", "Preview", "Photo Gallery", "Delete"), $names[1]);
    assertSame(2, substr_count($html, "<hr>"), "three groups");
    assertTrue(!str_contains($html, "Hidden") && !str_contains($html, "Pipe") && !str_contains($html, "'Row'"), "no separators, no disabled action");
});

test("row actions menu: no Edit - the first action is the button (Details of the orders); two actions - two buttons, no menu of one", function () {
    $details = rowAction("details", "/d");
    $sent = rowAction("Sent", "/s");
    ob_start();
    Action::RenderActionsMenu(array($details, Action::RowSeparator(), $sent, rowAction("Completed", "/c"), rowAction("Canceled", "/x")));
    $html = (string)ob_get_clean();
    assertTrue(str_starts_with($html, "<div class='ActionsMenu'><a class='Action button' action='details'"), $html);
    preg_match_all("#action='([^']+)'#", substr($html, strpos($html, "class='list'")), $names);
    assertSame(array("Sent", "Completed", "Canceled"), $names[1]);
    //the actions are the same objects in every row - the button class only while it renders
    ob_start();
    $details->render();
    $again = (string)ob_get_clean();
    assertTrue(str_contains($again, "class='Action'"), "the class taken off after the row: $again");

    ob_start();
    Action::RenderActionsMenu(array(rowAction("Edit", "/e"), Action::PipeSeparator(), rowAction("Delete", "/d")));
    $html = (string)ob_get_clean();
    assertTrue(str_contains($html, "action='Edit'") && str_contains($html, "class='Action button' action='Delete'") && !str_contains($html, "popover"), $html);
});

test("row actions menu: only Edit - no menu button; a cell without menu renders as before", function () {
    ob_start();
    Action::RenderActionsMenu(array(rowAction("Edit", "/e")));
    $html = (string)ob_get_clean();
    assertTrue(str_contains($html, "action='Edit'") && !str_contains($html, "popover"), $html);

    ob_start();
    Action::RenderActions(array(rowAction("Edit", "/e"), Action::PipeSeparator(), rowAction("Delete", "/d")));
    $plain = (string)ob_get_clean();
    assertTrue(!str_contains($plain, "ActionsMenu") && str_contains($plain, " | "), "the plain rendering stays: $plain");
});

class TestUnsignedOrderedBean extends OrderedDataBean
{
    public function __construct(string $table)
    {
        $this->createString = "CREATE TABLE `$table` (`oID` int(11) unsigned NOT NULL AUTO_INCREMENT, `title` varchar(50) NOT NULL,
            `position` int(11) unsigned DEFAULT NULL, PRIMARY KEY (`oID`)) ENGINE=InnoDB";
        parent::__construct($table);
    }
}

test("ordered bean with an unsigned position (dynamic pages): previous / next move the row - they were rolled back", function () {
    $table = "test_ordered_" . bin2hex(random_bytes(3));
    $pdo = TestPDO();
    try {
        $bean = new TestUnsignedOrderedBean($table);
        $ids = array();
        foreach (array("A", "B", "C") as $title) $ids[$title] = $bean->insert(array("title" => $title));
        $order = fn() => implode("", $pdo->query("SELECT title FROM `$table` ORDER BY position")->fetchAll(PDO::FETCH_COLUMN));
        assertSame("ABC", $order());
        $bean->reorderDown($ids["A"]);
        assertSame("BAC", $order(), "next");
        $bean->reorderUp($ids["C"]);
        assertSame("BCA", $order(), "previous");
        assertSame("1,2,3", implode(",", $pdo->query("SELECT position FROM `$table` ORDER BY position")->fetchAll(PDO::FETCH_COLUMN)), "no gaps, none parked");
    }
    finally {
        $pdo->exec("DROP TABLE IF EXISTS `$table`");
    }
});
