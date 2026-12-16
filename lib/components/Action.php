<?php
include_once("utils/url/URL.php");
include_once("utils/url/URLParameter.php");
include_once("utils/url/DataParameter.php");
include_once("components/renderers/items/DataIteratorItem.php");
include_once("utils/language.php");

class Action extends DataIteratorItem
{
    /**
     * @var Closure|null
     */
    protected ?Closure $check_code = NULL;

    /**
     * @var URL
     */
    protected URL $url;

    /**
     * Render the action as contents of this Action if contents are not set
     * @var bool
     */
    public bool $action_as_contents = TRUE;


    /**
     * Construct new A HTML component
     * @param string $action Inner contents and 'action' attribute value if not empty
     * @param string $href Set the URL and the 'href' attribute value
     * @param array $parameters Array of URLParameters to append to the URL of this Action
     * @param Closure|null $check_code If set controls rendering from its return value true/false. Used during setData
     */
    public function __construct(string $action = "", string $href = "", array $parameters = array(), ?Closure $check_code = NULL)
    {
        parent::__construct();
        $this->setComponentClass("Action");

        $this->setTagName("a");

        $this->url = new URL($href);

        if ($action) {
            $this->setAction($action);
            $this->setContents($action);
        }

        foreach ($parameters as $parameter) {

            $this->url->add($parameter);

        }

        $this->check_code = $check_code;
    }

    public function requiredStyle() : array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/css/Action.css";
        return $arr;
    }

    public function getURL(): URL
    {
        return $this->url;
    }

    public function setURL(URL $url) : void
    {
        $this->url = $url;
    }

    public function setData(array $data) : void
    {
        parent::setData($data);

        if ($this->check_code) {
            Debug::ErrorLog("Action has check_code anonymous function set: " . $this->getContents());
            $check_code = $this->check_code;
            if (!$check_code($this, $data)) {
                Debug::ErrorLog("check_code disabled rendering of this action");
                $this->render_enabled = FALSE;
                return;
            }
            else {
                $this->render_enabled = TRUE;
            }
        }

        $this->url->setData($data);

        //set contents from DataIteratorItem
        if ($this->value_key) {
            $this->setContents($this->value);
        }


    }

    /**
     * The tooltip is also the accessible name of the action (aria-label) - most actions are an icon only
     */
    public function setTooltip(string $text) : void
    {
        parent::setTooltip($text);
        if ($text !== "") {
            $this->setAttribute("aria-label", $text);
        }
        else {
            $this->removeAttribute("aria-label");
        }
    }

    protected function syncAttrs(): void
    {
        parent::syncAttrs();

        $finalUrl = $this->url->toString();
        if ($finalUrl) {
            $this->setAttribute("href", $finalUrl);
        }
        else {
            $this->removeAttribute("href");
        }
    }

    public function getCheckCode() : ?Closure
    {
        return $this->check_code;
    }

    public function setCheckCode(?Closure $check_code) : void
    {
        $this->check_code = $check_code;
    }

    public static function RenderActions(array $actions, bool $separator = FALSE, bool $translate = FALSE) : void
    {
        foreach ($actions as $item) {
            if ($item instanceof MenuItem) {
                $action = new Action();
                $action->getURL()->fromString($item->getHref());
                $action->setContents($item->getName());
                $action->render();
            }
            else if ($item instanceof Action) {

                $item->render();
            }

            if ($separator) {
                echo "<span class='separator'> | </span>";
            }
        }
    }

    //the ids of the action menus of a page
    protected static int $menuCount = 0;

    /**
     * The actions of a row as a menu (the admin lists and trees): the actions named in '$inline' as buttons (Edit - an
     * icon), the others in the menu of the '⋯' button (a popover - the page adds ActionsMenu.js: BeanList, BeanTree), in three groups: the
     * position (previous, next, first, last, fixed; Up, Down in the trees), the others in their order, Delete. The
     * separators are for the old layout and are left out, as are the actions disabled for the row (check code).
     *
     * @param array $actions Action
     * @param array $inline the names of the actions shown as buttons
     */
    public static function RenderActionsMenu(array $actions, array $inline = array("Edit")) : void
    {
        $positions = array("previous", "next", "first", "last", "fixed", "Up", "Down");
        $buttons = array();
        $position = array();
        $others = array();
        $last = array();
        foreach ($actions as $item) {
            if (!($item instanceof Action)) continue;
            $name = $item->getAction();
            if ($name === "Row" || $name === "Pipe" || !$item->isRenderEnabled()) continue;
            if (in_array($name, $inline, true)) $buttons[] = $item;
            else if (in_array($name, $positions, true)) $position[] = $item;
            else if ($name === "Delete") $last[] = $item;
            else $others[] = $item;
        }
        $groups = array_values(array_filter(array($position, $others, $last), fn($group) => count($group) > 0));

        echo "<div class='ActionsMenu'>";
        foreach ($buttons as $item) {
            $item->addClassName("button");
            $item->render();
        }
        if (count($groups) > 0) {
            $id = "ActionsMenu" . (++Action::$menuCount);
            $label = Spark::AttributeValue(tr("More actions"));
            echo "<button type='button' class='more' popovertarget='$id' aria-label='$label' title='$label'>";
            echo "<svg viewBox='0 0 24 24' width='18' height='18' fill='currentColor' aria-hidden='true'><circle cx='5' cy='12' r='2'/><circle cx='12' cy='12' r='2'/><circle cx='19' cy='12' r='2'/></svg>";
            echo "</button>";
            echo "<div class='list' id='$id' popover>";
            foreach ($groups as $index => $group) {
                if ($index > 0) echo "<hr>";
                foreach ($group as $item) $item->render();
            }
            echo "</div>";
        }
        echo "</div>";
    }

    public function setAction(string $action) : void
    {
        $this->setAttribute("action", $action);
    }
    public function getAction() : string
    {
        return $this->getAttribute("action");
    }

    public static function PipeSeparator() : Action
    {
        $action = new Action();
        $action->action_as_contents = false;
        $action->setTagName("span");
        $action->setContents(" | ");
        $action->setAction("Pipe");
        return $action;
    }

    public static function RowSeparator() : Action
    {
        $action = new Action();
        $action->action_as_contents = false;
        $action->setTagName("span");
        $action->setAction("Row");
        return $action;
    }
}