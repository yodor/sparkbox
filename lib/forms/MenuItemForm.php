<?php
include_once("forms/InputForm.php");
include_once("forms/SEOInputGroup.php");
include_once("beans/MenuItemsBean.php");
include_once("beans/DynamicPagesBean.php");
include_once("utils/url/DynamicPageURL.php");
include_once("utils/menu/MenuServiceLinks.php");
include_once("iterators/ArrayDataIterator.php");
include_once("input/validators/SingleScriptValidator.php");

class MenuItemForm extends InputForm
{

    public function __construct(NestedSetBean $source)
    {

        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT, "menu_title", "Menu Title", 1);
        $field->setValidator(new SingleScriptValidator());
        $field->enableTranslator(true);
        $this->addInput($field);

        //the Type: a link, or an item drawn from the content of the site (the kinds a layer registered -
        //MenuServiceLinks: one category, all the top categories, sections, brands) - kept in the link ('{kind...}')
        $kinds = MenuServiceLinks::Kinds();
        if (count($kinds) > 0) {
            $field = DataInputFactory::Create(InputType::SELECT, "menu_type", "Type", 0);
            $field->getProcessor()->skip_transaction = true;
            $rend = $field->getRenderer();
            $rend->setDefaultOption(tr("Link"), "");
            $rend->setIterator(new ArrayDataIterator(array_map(fn(string $label) => tr($label), $kinds)));
            $rend->getItemRenderer()->setValueKey(ArrayDataIterator::KEY_ID);
            $rend->getItemRenderer()->setLabelKey(ArrayDataIterator::KEY_VALUE);
            $this->addInput($field);

            //the target of the kinds that have one (the category): 'kind:id'
            $targets = array();
            foreach (array_keys($kinds) as $kind) {
                foreach (MenuServiceLinks::Targets($kind) ?? array() as $id => $title) $targets[$kind . ":" . $id] = $title;
            }
            if (count($targets) > 0) {
                $field = DataInputFactory::Create(InputType::SELECT, "menu_target", "Shows", 0);
                $field->getProcessor()->skip_transaction = true;
                $rend = $field->getRenderer();
                $rend->setIterator(new ArrayDataIterator($targets));
                $rend->getItemRenderer()->setValueKey(ArrayDataIterator::KEY_ID);
                $rend->getItemRenderer()->setLabelKey(ArrayDataIterator::KEY_VALUE);
                $this->addInput($field);
            }

            $field = DataInputFactory::Create(InputType::CHECKBOX, "menu_sub", "With the sub items (the sub categories)", 0);
            $field->getProcessor()->skip_transaction = true;
            $field->setValue(0);
            $this->addInput($field);
        }

        $field = DataInputFactory::Create(InputType::TEXT, "link", "Link", 1);

        //the dynamic pages list of the admin in chooser mode - its 'Choose Page' comes back here with page_id
        $back = URL::Current();
        $back->remove("page_id");
        $choose = Module::PathURL("/content/pages");
        $choose->add(new URLParameter("chooser", base64_encode($back->toString())));
        $action = new Action("Choose Dynamic Page", $choose->toString());
        $action->setContents(tr("Choose Dynamic Page"));
        $field->getRenderer()->getAddonContainer()->items()->append($action);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::NESTED_SELECT, "parentID", "Parent Menu", 1);

        $rend = $field->getRenderer();

        $rend->setDefaultOption("--- TOP ---", "0");

        $rend->setIterator(new SelectQuery($source->selectTree(array("menu_title")), "menuID", $source->table()));
        $rend->getItemRenderer()->setValueKey("menuID");
        $rend->getItemRenderer()->setLabelKey("menu_title");

        $this->addInput($field);

        SEOInputGroup::AddTo($this);

        $this->load();
    }

    public function loadBeanData($editID, DBTableBean $bean): array
    {
        $result = parent::loadBeanData($editID, $bean);
        //a drawn item: its Type, target and 'sub' from the link
        if ($this->haveInput("menu_type")) {
            $parsed = MenuServiceLinks::Parse((string)$this->getInput("link")->getValue());
            if (is_array($parsed)) {
                [$kind, $target, $sub] = $parsed;
                $this->getInput("menu_type")->setValue($kind);
                if ($target !== "" && $this->haveInput("menu_target")) $this->getInput("menu_target")->setValue($kind . ":" . $target);
                $this->getInput("menu_sub")->setValue($sub ? 1 : 0);
            }
        }
        $this->load();
        return $result;
    }

    public function loadPostData(array $data) : void
    {
        parent::loadPostData($data);
        //a drawn item: its link from the Type, the target and 'sub'
        if ($this->haveInput("menu_type")) {
            $kind = (string)$this->getInput("menu_type")->getValue();
            if ($kind !== "" && MenuServiceLinks::Have($kind)) {
                $target = "";
                if ($this->haveInput("menu_target")) {
                    $chosen = (string)$this->getInput("menu_target")->getValue();
                    if (str_starts_with($chosen, $kind . ":")) $target = substr($chosen, strlen($kind) + 1);
                }
                $sub = MenuServiceLinks::OffersSub($kind) && (int)$this->getInput("menu_sub")->getValue() > 0;
                $this->getInput("link")->setValue(MenuServiceLinks::Link($kind, $target, $sub));
            }
        }
        $this->load();

    }

    public function load() : void
    {
        //chosen in the dynamic pages list: the address of the page (the pages module)
        if (isset($_GET["page_id"])) {
            $page_id = (int)$_GET["page_id"];
            $pages = new DynamicPagesBean();
            $row = $pages->getResult($pages->key(), (string)$page_id, "item_title");
            if (is_array($row)) {
                //stored from the site root like the other links - the menu adds LOCAL (BeanMenuFactory)
                $link = DynamicPageURL::Page($page_id, (string)$row["item_title"])->toString();
                $local = Spark::Get(Config::LOCAL);
                if ($local !== "" && $local !== "/" && str_starts_with($link, $local . "/")) {
                    $link = substr($link, strlen($local));
                }
                $this->getInput("link")->setValue($link);
            }
        }


    }

    public function validate(): void
    {
        parent::validate();
        //a kind with a target (one category) needs it
        if ($this->haveInput("menu_type")) {
            $kind = (string)$this->getInput("menu_type")->getValue();
            if ($kind !== "" && is_array(MenuServiceLinks::Targets($kind)) && $this->haveInput("menu_target")
                && !str_starts_with((string)$this->getInput("menu_target")->getValue(), $kind . ":")) {
                $this->getInput("menu_target")->setError(tr("Choose what the item shows"));
            }
        }
        $editID = $this->getEditID();
        if ($editID > 0) {
            $parentID = $this->getInput("parentID")->getValue();
            if ($parentID == $editID) {
                $this->getInput("parentID")->setError("Can not reparent to self");
            }
        }
    }
}