<?php
//
// admin module - core menu. Store and site menu.php run after it and extend
// SparkAdminPage::Menu() (prepend / append / insert) or disable paths.
//
include_once("utils/menu/MenuItem.php");

$menu = new MenuItemList();

$content = new MenuItem("Content", "content");
$menu->append($content);

$content->append(new MenuItem("Pages", "pages"));
$content->append(new MenuItem("News", "news"));
$faq = new MenuItem("FAQ", "faq");
$faq->append(new MenuItem("Sections", "sections"));
$content->append($faq);
$menus = new MenuItem("Menus", "menus");
//the main menu (the page) and the footer menu
$menus->append(new MenuItem("Footer menu", "footer"));
$content->append($menus);

$settings = new MenuItem("Settings", "settings");
$menu->append($settings);

$settings->append(new MenuItem("Admins", "admins"));
$settings->append(new MenuItem("SEO", "seo"));
$settings->append(new MenuItem("Marketing", "marketing"));
$settings->append(new MenuItem("Mails", "mails"));
//the languages of the site (the content translations) - the texts of the code come from the language packs
$settings->append(new MenuItem("Languages", "languages"));
//the plugins the site enabled (Plugins::Enable in config/include.php) and their settings
include_once("features/Plugins.php");
if (count(Plugins::All()) > 0) $settings->append(new MenuItem("Plugins", "plugins"));

include_once("pages/SparkAdminPage.php");

SparkAdminPage::SetMenu($menu);
