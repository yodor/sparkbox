<?php
include_once("templates/TemplateContent.php");
include_once("beans/DynamicPagesBean.php");
include_once("utils/url/DynamicPageURL.php");
include_once("utils/DynamicPageRoles.php");

/**
 * The module address itself (/pages/, /pages/index.php):
 *  - ?id= / ?page_id= / ?dpID= (old links, menu items): 301 to the page address
 *  - ?role= (a place of the site - 'terms'): the newest visible page with it; ?group=: the first page of the group
 *    (302 - the page can change)
 *  - ?page_class= / ?class= (the old ';' levels - 'footer_page;terms'): the registered places among them, the first
 *    other level as the group
 *  - otherwise the site home
 */
class DynamicPageLink extends TemplateContent
{
    public function initialize() : void
    {
        $pages = new DynamicPagesBean();

        $dpID = (int)($_GET["dpID"] ?? $_GET["id"] ?? $_GET["page_id"] ?? 0);
        if ($dpID > 0) {
            $row = $pages->getResult($pages->key(), (string)$dpID, "item_title", "visible");
            if (is_array($row) && (int)$row["visible"] > 0) {
                header("Location: " . DynamicPageURL::Page($dpID, (string)$row["item_title"])->toString(), true, 301);
                exit;
            }
            $this->home(tr("Page not found"));
        }

        //the places and the group asked for - the old levels: the registered places, the first other one the group
        $roles = DynamicPageRoles::Parse((string)($_GET["role"] ?? ""));
        $group = DynamicPagesBean::GroupName((string)($_GET["group"] ?? ""));
        foreach (Spark::Split((string)($_GET["page_class"] ?? $_GET["class"] ?? ""), ";") as $level) {
            $level = trim($level);
            if (DynamicPageRoles::Known($level)) $roles[] = $level;
            else if ($group === "") $group = DynamicPagesBean::GroupName($level);
        }
        if (count($roles) > 0 || $group !== "") {
            $query = (count($roles) > 0) ? $pages->roleQuery($roles, false, "item_title") : $pages->groupQuery($group, true, "item_title");
            if (count($roles) > 0 && $group !== "") $query->stmt->where()->match("page_group", $group);
            $query->stmt->limit(1);
            $query->exec();
            $row = $query->nextResult();
            $query->free();
            if ($row instanceof RawResult) {
                header("Location: " . DynamicPageURL::Page((int)$row->get($pages->key()), (string)$row->get("item_title"))->toString(), true, 302);
                exit;
            }
            $this->home(tr("Page not found"));
        }

        $this->home();
    }

    protected function home(string $alert = "") : never
    {
        if ($alert !== "") Session::SetAlert($alert);
        header("Location: " . Spark::Get(Config::LOCAL) . "/");
        exit;
    }

    protected function getContentTitle() : string
    {
        return "Page";
    }
}
