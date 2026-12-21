<?php
include_once("beans/MenuItemsBean.php");

/**
 * The footer menu (Content > Menus > Footer menu): a tree like the main menu (MenuItemsBean), in its own table.
 * Top items with sub items are the columns of the footer (the item - its title), the others its plain links
 * (FooterMenu).
 */
class FooterMenuItemsBean extends MenuItemsBean
{
    protected string $createString = "CREATE TABLE `footer_menu_items` (
  `menuID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `menu_title` varchar(50) NOT NULL,
  `seo_title` varchar(512) DEFAULT NULL,
  `seo_description` varchar(512) DEFAULT NULL,
  `link` varchar(255) NOT NULL,
  `parentID` int(11) unsigned NOT NULL DEFAULT 0,
  `lft` int(11) unsigned NOT NULL,
  `rgt` int(11) unsigned NOT NULL,
  PRIMARY KEY (`menuID`),
  KEY `lft` (`lft`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    public function __construct()
    {
        parent::__construct("footer_menu_items");
    }
}
