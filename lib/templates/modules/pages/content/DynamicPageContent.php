<?php
include_once("templates/Template.php");
include_once("templates/TemplateContent.php");
include_once("beans/DynamicPagesBean.php");
include_once("utils/url/DynamicPageURL.php");
include_once("storage/StorageItem.php");
include_once("pages/SparkPage.php");
include_once("templates/Module.php");
include_once("utils/SEOData.php");
include_once("forms/SEOInputGroup.php");

/**
 * A dynamic page (?dpID= - /pages/<dpID>/<slug>/): its title, photo and content, and the local menu of its group.
 * A path file of another module can show one page at its own address (the home, /contacts): config data 'dpID'
 * (TemplateConfig::$data) - no canonical redirect to the pages module then.
 *
 * The group of a page (page_group - the admin's own): the menu lists the visible pages of the group (admin position,
 * then the newest) when there is more than one. The CSS classes of the page (css_class) go on both columns.
 * Markup: 'column side page_menu <classes>' > 'menu_links' > a.item, and 'column page_data <classes>' > Caption,
 * page_photo, summary.
 */
class DynamicPageContent extends TemplateContent
{
    protected ?RawResult $result = null;

    protected ?DynamicPagesBean $pages = null;

    public function initialize() : void
    {
        $this->pages = new DynamicPagesBean();
        //the page of the path (config data) - else the page of the address
        $fixedID = (int)($this->config->data["dpID"] ?? 0);
        $dpID = ($fixedID > 0) ? $fixedID : (int)($_GET["dpID"] ?? 0);

        $query = $this->pages->query($this->pages->key(), "item_title", "content", "page_group", "css_class", "item_date",
                                     SEOInputGroup::TITLE, SEOInputGroup::DESCRIPTION);
        $query->stmt->alias("(photo IS NOT NULL)", "have_photo");
        $query->stmt->where()->match($this->pages->key(), $dpID);
        $query->stmt->where()->match("visible", 1);
        $query->stmt->limit(1);
        $query->exec();
        $this->result = $query->nextResult();
        $query->free();

        //no such page (or not visible): the 404 page - not a redirect to the home, which is often this page itself
        if (!($this->result instanceof RawResult)) throw new TemplatePathNotFound("dynamic page $dpID: not found or not visible");

        $title = (string)$this->result->get("item_title");
        $url = DynamicPageURL::Page($dpID, $title);

        $page = SparkPage::Instance();
        if ($fixedID < 1) {
            //one address per page: an old slug or the script address → 301
            Module::RedirectCanonical($url);
            $page?->setContentURL($url);
            //the canonical link - the page address (currentURL)
            $page?->head()->addCanonicalParameter("dpID", "item_title");
        }

        //the title and the description: the SEO group of the page, else the SEO group of the menu item selecting the
        //page (the frame), else the page's own title and text (fallbackTitle(), fallbackDescription())
        $row = $this->result->toArray();
        $this->config->title = SEOData::Title($row);
        $description = SEOData::Description($row);
        if ($description !== "") $page?->setMetaDescription($description);

        $css = Spark::AttributeValue(implode(" ", DynamicPagesBean::CssClasses((string)$this->result->get("css_class"))));

        $this->cmp = new Container(false);

        $menu = $this->createMenu((string)$this->result->get("page_group"), $dpID);
        if ($menu instanceof Container) {
            if ($css !== "") $menu->addClassName($css);
            $this->cmp->items()->append($menu);
        }

        $column = new Container(false);
        $column->setComponentClass("column page_data");
        if ($css !== "") $column->addClassName($css);

        $caption = new Component(false);
        $caption->setComponentClass("Caption");
        $caption->setText($title);
        $column->items()->append($caption);

        if ($this->result->get("have_photo")) {
            $photo = new StorageItem($dpID, get_class($this->pages));
            $image = new Container(false);
            $image->setComponentClass("page_photo");
            $img = new Component(false);
            $img->setTagName("img");
            $img->setAttribute("src", $photo->hrefImage()->toString());
            $img->setAttribute("alt", $title);
            $image->items()->append($img);
            $column->items()->append($image);
            $page?->head()->addOGTag("image", $photo->hrefImage()->fullURL()->toString());
        }

        $summary = new Component(false);
        $summary->setComponentClass("summary");
        //the page content is the HTML of the admin editor
        $summary->setContents((string)$this->result->get("content"));
        $column->items()->append($summary);

        $this->cmp->items()->append($column);
    }

    /**
     * The local menu of the page group - null without a group or with only this page in it
     * @param string $group
     * @param int $dpID
     * @return Container|null
     */
    protected function createMenu(string $group, int $dpID) : ?Container
    {
        if (trim($group) === "") return null;

        $query = $this->pages->groupQuery($group, true, "item_title");
        $query->stmt->alias("(photo IS NOT NULL)", "have_photo");
        $query->exec();

        $links = new Container(false);
        $links->setComponentClass("menu_links");
        $count = 0;
        while ($row = $query->nextResult()) {
            $itemID = (int)$row->get($this->pages->key());
            $itemTitle = (string)$row->get("item_title");

            $item = new Container(false);
            $item->setTagName("a");
            $item->setComponentClass("item");
            $item->setAttribute("href", DynamicPageURL::Page($itemID, $itemTitle)->toString());
            $item->setAttribute("title", $itemTitle);
            if ($itemID == $dpID) {
                $item->addClassName("selected");
                $item->setAttribute("aria-current", "page");
            }

            if ($row->get("have_photo")) {
                $photo = new Container(false);
                $photo->setComponentClass("photo");
                $img = new Component(false);
                $img->setTagName("img");
                $img->setAttribute("src", StorageItem::Image($itemID, get_class($this->pages))->toString());
                $img->setAttribute("alt", $itemTitle);
                $photo->items()->append($img);
                $item->items()->append($photo);
            }

            $label = new Component(false);
            $label->setTagName("span");
            $label->setText($itemTitle);
            $item->items()->append($label);

            $links->items()->append($item);
            $count++;
        }
        $query->free();
        if ($count < 2) return null;

        $menu = new Container(false);
        $menu->setComponentClass("column side page_menu");
        $menu->items()->append($links);
        return $menu;
    }

    public function component() : Component
    {
        return $this->cmp;
    }

    /**
     * The page's own title - after its SEO title and the menu item's
     */
    public function fallbackTitle() : string
    {
        return ($this->result instanceof RawResult) ? (string)$this->result->get("item_title") : "";
    }

    /**
     * The page's own text - after its SEO description and the menu item's
     */
    public function fallbackDescription() : string
    {
        return ($this->result instanceof RawResult) ? Spark::MetaDescription((string)$this->result->get("content"), 150) : "";
    }

    /**
     * None: the title is the page's SEO title, the menu item's, or its own (fallbackTitle)
     */
    protected function getContentTitle() : string
    {
        return "";
    }
}
