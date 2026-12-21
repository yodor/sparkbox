<?php
/**
 * FooterMenu: the footer menu of Content > Menus > Footer menu (FooterMenuItemsBean, its own table) - the top items
 * without sub items in the first column, the others a column each (a heading - plain text for the link '#'), escaped;
 * empty - nothing rendered
 */
include_once("components/FooterMenu.php");

function footerMenuClear() : void
{
    $delete = SQLDelete::Table("footer_menu_items");
    $delete->where()->expression("menuID > 0");
    DBManager::Driver()->query($delete)->free();
}

test("footer menu: columns from the tree, '#' a plain heading, escaped; nothing without items", function () {
    $bean = new FooterMenuItemsBean();
    footerMenuClear();
    try {
        assertTrue((new FooterMenu())->isEmpty(), "no items - empty");
        ob_start();
        (new FooterMenu())->render();
        assertSame("", ob_get_clean(), "nothing rendered");

        $help = $bean->insert(array("menu_title" => "Help <b>", "link" => "#", "parentID" => 0));
        $bean->insert(array("menu_title" => "Delivery", "link" => "/pages/3/", "parentID" => $help));
        $bean->insert(array("menu_title" => "Contacts", "link" => "/contacts/", "parentID" => 0));

        $menu = new FooterMenu();
        assertTrue(!$menu->isEmpty(), "items");
        ob_start();
        $menu->render();
        $html = ob_get_clean();
        assertTrue(str_contains($html, "<div class='column links'><a class='item' href='" . Spark::Get(Config::LOCAL) . "/contacts/'>Contacts</a></div>"), "the plain links first: $html");
        assertTrue(str_contains($html, "<div class='heading'>Help &lt;b&gt;</div>"), "'#' - a plain heading, escaped: $html");
        assertTrue(str_contains($html, "href='" . Spark::Get(Config::LOCAL) . "/pages/3/'>Delivery</a>"), "the sub item under it");
    }
    finally {
        footerMenuClear();
    }
});
