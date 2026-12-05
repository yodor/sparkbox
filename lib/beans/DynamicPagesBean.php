<?php
include_once("beans/OrderedDataBean.php");
include_once("utils/DynamicPageRoles.php");

/**
 * The dynamic pages (the pages module, Content > Pages). Besides its title and text a page has:
 *  - roles: the places of the site it takes, 'terms;footer_page' (DynamicPageRoles - the code looks for them)
 *  - page_group: the admin's own group - the pages of one group get a side menu linking each other
 *  - css_class: class names added to the page's columns ('MyClass AndThisToo')
 *  - seo_title, seo_description: the SEO group (SEOInputGroup) - first; then the SEO group of the menu item that
 *    selects the page; then its title and text
 */
class DynamicPagesBean extends OrderedDataBean
{
    protected string $createString = "CREATE TABLE `dynamic_pages` (
  `dpID` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `item_title` varchar(255) NOT NULL DEFAULT '',
  `item_date` date DEFAULT '0000-00-00',
  `visible` tinyint(1) DEFAULT 0,
  `subtitle` text DEFAULT NULL,
  `content` text NOT NULL,
  `roles` varchar(255) NOT NULL DEFAULT '',
  `page_group` varchar(64) NOT NULL DEFAULT '',
  `css_class` varchar(255) NOT NULL DEFAULT '',
  `seo_title` varchar(512) DEFAULT NULL,
  `seo_description` varchar(512) DEFAULT NULL,
  `position` int(11) unsigned DEFAULT NULL,
  `photo` longblob DEFAULT NULL,
  PRIMARY KEY (`dpID`),
  KEY `page_group` (`page_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
";

    public function __construct()
    {
        parent::__construct("dynamic_pages");
    }

    /**
     * A page group name as it is stored: letters (any alphabet), digits, space, '_' and '-', at most 64 - "" otherwise
     */
    public static function GroupName(string $value) : string
    {
        $value = trim((string)preg_replace("/\s+/u", " ", $value));
        return preg_match("/^[\p{L}\p{N} _-]{1,64}$/u", $value) ? $value : "";
    }

    /**
     * The class names of a css_class value - valid CSS class names only, each once
     * @return array<string>
     */
    public static function CssClasses(string $value) : array
    {
        $result = array();
        foreach (preg_split("/[\\s,]+/", trim($value)) ?: array() as $name) {
            $name = ltrim($name, ".");
            if (preg_match("/^-?[_a-zA-Z][_a-zA-Z0-9-]{0,63}$/", $name) && !in_array($name, $result, true)) $result[] = $name;
        }
        return $result;
    }

    /**
     * The visible pages with every place of '$roles' - order: newest first ($byPosition: the admin position first)
     * @param array<string> $roles
     * @param bool $byPosition
     * @param string ...$columns
     * @return SelectQuery
     * @throws Exception
     */
    public function roleQuery(array $roles, bool $byPosition = false, string ...$columns) : SelectQuery
    {
        $query = $this->visibleQuery($byPosition, ...$columns);
        foreach (array_values($roles) as $pos => $role) {
            //';' around the places - a whole place matches, LIKE wildcards in the name are literal
            $query->stmt->where()->expression("CONCAT(';', roles, ';') LIKE :role$pos");
            $query->stmt->where()->bind(":role$pos", "%;" . addcslashes($role, "%_\\") . ";%");
        }
        return $query;
    }

    /**
     * The visible pages of the group '$group' - order: the admin position first ($byPosition), then the newest
     * @throws Exception
     */
    public function groupQuery(string $group, bool $byPosition = true, string ...$columns) : SelectQuery
    {
        $query = $this->visibleQuery($byPosition, ...$columns);
        $query->stmt->where()->match("page_group", $group);
        return $query;
    }

    /**
     * @throws Exception
     */
    protected function visibleQuery(bool $byPosition, string ...$columns) : SelectQuery
    {
        $query = $this->query($this->key(), ...$columns);
        $query->stmt->where()->match("visible", 1);
        if ($byPosition) $query->stmt->order("position", OrderDirection::ASC);
        $query->stmt->order("item_date", OrderDirection::DESC);
        $query->stmt->order($this->key(), OrderDirection::DESC);
        return $query;
    }
}
