<?php
include_once("pages/SparkPage.php");
include_once("utils/ImageSizes.php");
include_once("beans/DBTableBean.php");
include_once("components/ItemView.php");

include_once("components/renderers/items/GalleryViewItem.php");

include_once("components/renderers/IPhotoRenderer.php");
include_once("responders/DeleteItemResponder.php");
include_once("responders/ChangePositionResponder.php");

class GalleryView extends Container
{
    /**
     * @var DBTableBean|null
     */
    protected ?DBTableBean $bean = null;

    protected ?AbstractResultView $view = null;


    protected ?ActionCollection $actions = null;


    public function __construct(DBTableBean $bean, ?SelectQuery $query=NULL)
    {
        parent::__construct();

        $this->bean = $bean;

        if (!is_null($query)) {
            $qry = $query;
        }
        else {
            $qry = $this->bean->query($this->bean->key(), "position", "caption", "date_upload");
        }

        //the photos in a grid (the list mode is gone - the grid has all: the order, the actions, the caption)
        $view = new ItemView($qry);
        $view->addClassName("GalleryView");
        $view->addClassName("GridMode");

        $renderer = new GalleryViewItem($this);
        $renderer->setPhotoSize(ImageSize::Thumbnail);
        $this->actions = $renderer->getActions();
        $view->setItemRenderer($renderer);
        //no list / grid, no sort fields
        $view->getHeader()->setRenderEnabled(false);

        $this->view = $view;

        if ($this->bean instanceof OrderedDataBean) {
            $view->setDefaultOrder(new OrderColumn("position", OrderDirection::ASC));

            //drag and drop ordering (ListOrder.js): the photos, by their grip or the photo itself
            $view->setAttribute("reorder", $this->bean->key());
            SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ListOrder.js");
            SparkPage::Instance()->head()->addCSS(Spark::Get(Config::SPARK_LOCAL) . "/css/admin/ListOrder.css");
        }

        //the menus of the items (Action::RenderActionsMenu)
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ActionsMenu.js");

        $this->initActions();

        $this->wrapper_enabled = false;

        $this->items()->append($this->view);

    }

    public function requiredStyle() : array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/css/GalleryView.css";
        return $arr;
    }

    public function getItemActions(): ?ActionCollection
    {
        return $this->actions;
    }

    /**
     * @return DBTableBean
     */
    public function getBean() : DBTableBean
    {
        return $this->bean;
    }

    protected function initActions() : void
    {

        //the editor of the row: the same page (module path) with editID
        $url = (SparkPage::Instance()?->currentURL() ?? URL::Current());
        $url->add(new DataParameter("editID", $this->bean->key()));
        $action_edit = new Action("Edit");
        $action_edit->setContents(tr("Edit"));
        $action_edit->setTooltip(tr("Edit element"));
        $action_edit->setURL($url);
        $this->actions->append($action_edit);

        $this->actions->append(Action::PipeSeparator());

        $url = (SparkPage::Instance()?->currentURL() ?? URL::Current());
        $url->add(new URLParameter(RequestResponder::KEY_COMMAND, DeleteItemResponder::class));
        $url->add(new DataParameter("item_id", $this->bean->key()));
        $delete_action = new Action("Delete");
        $delete_action->setContents(tr("Delete"));
        $delete_action->setURL($url);
        $this->actions->append($delete_action);


        //the moves - as in the lists (the menu of the item; the photos are also dragged - ListOrder.js)
        if ($this->bean instanceof OrderedDataBean) {
            ChangePositionResponder::AppendActions($this->actions, $this->bean->key(), function (string $name, string $label) : Action {
                $action = new Action($name);
                $action->setContents($label);
                $action->setURL((SparkPage::Instance()?->currentURL() ?? URL::Current()));
                return $action;
            });
        }
    }

    /**
     * @return AbstractResultView
     */
    public function getView() : AbstractResultView
    {
        return $this->view;
    }


}