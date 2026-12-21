<?php
include_once("components/Component.php");
include_once("beans/FooterMenuItemsBean.php");
include_once("utils/menu/BeanMenuFactory.php");

/**
 * The footer menu of a frame (Content > Menus > Footer menu, FooterMenuItemsBean): the top items with sub items as
 * columns - the item a heading (a link, plain text when its link is '#'), its sub items the links under it; the top items without sub
 * items together in the first column. Drawn items ('{categories}' ... - MenuServiceLinks) work as in the main menu.
 * Empty (no items, or no table yet) - renders nothing: FooterMenu::Items() tells a frame to use its fallback.
 *
 *   nav.FooterMenu > div.column(.links) > (div.heading >) a.item
 */
class FooterMenu extends Component
{
    protected ?MenuItemList $items = null;

    public function __construct()
    {
        parent::__construct(false);
        $this->setTagName("nav");
        $this->setComponentClass("FooterMenu");
        $this->setAttribute("aria-label", tr("Footer menu"));
        $this->items = FooterMenu::Items();
    }

    /**
     * The items of the footer menu - null when there are none (or the menu can not be read - logged)
     */
    public static function Items() : ?MenuItemList
    {
        try {
            $factory = new BeanMenuFactory(new FooterMenuItemsBean());
            $items = $factory->menu();
            return ($items->count() > 0) ? $items : null;
        }
        catch (Exception $e) {
            Debug::ErrorLog("Footer menu not read: " . $e->getMessage());
            return null;
        }
    }

    public function isEmpty() : bool
    {
        return !($this->items instanceof MenuItemList);
    }

    public function render() : void
    {
        if ($this->isEmpty()) return;
        parent::render();
    }

    protected function renderImpl() : void
    {
        $links = array();
        $columns = array();
        $iterator = $this->items->iterator();
        while ($item = $iterator->next()) {
            if (!($item instanceof MenuItem)) continue;
            if ($item->count() > 0) $columns[] = $item; else $links[] = $item;
        }
        if (count($links) > 0) {
            echo "<div class='column links'>";
            foreach ($links as $item) echo FooterMenu::Link($item);
            echo "</div>";
        }
        foreach ($columns as $column) {
            echo "<div class='column'>";
            //a heading that leads nowhere: the link '#'
            $href = $column->getHref();
            $plain = ($href === "" || str_ends_with($href, "#"));
            $heading = $plain ? Spark::AttributeValue($column->getName()) : FooterMenu::Link($column);
            echo "<div class='heading'>$heading</div>";
            $children = $column->iterator();
            while ($child = $children->next()) {
                if ($child instanceof MenuItem) echo FooterMenu::Link($child);
            }
            echo "</div>";
        }
    }

    protected static function Link(MenuItem $item) : string
    {
        $title = Spark::AttributeValue($item->getName());
        $href = Spark::AttributeValue($item->getHref());
        $target = ($item->getTarget() !== "") ? " target='" . Spark::AttributeValue($item->getTarget()) . "'" : "";
        return "<a class='item' href='$href'$target>$title</a>";
    }
}
