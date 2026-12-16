<?php


include_once("BeanList.php");
include_once("components/NestedSetTreeView.php");
include_once("components/renderers/items/TextTreeItem.php");
include_once("templates/content/BeanList.php");
include_once("responders/ChangePositionResponder.php");
include_once("responders/DeleteItemResponder.php");
include_once("templates/TemplateBeanContent.php");
include_once("pages/SparkAdminPage.php");

class BeanTree extends BeanList
{

    public function __construct()
    {
        parent::__construct();
    }

    public function initItemActions(ActionCollection $act): void
    {
        $h_repos = new ChangePositionResponder($this->bean);

        $h_delete = new DeleteItemResponder($this->bean);
        $h_delete->setConfirmDialogText("<div class='alert'>" . tr("All related items will also be deleted.") . "</div>");

        $actionUp = $h_repos->createAction("Up");
        $actionUp->getURL()->add(new URLParameter("type", "left"));
        $actionUp->getURL()->add(new DataParameter("item_id", $this->bean->key()));

        $actionDown = $h_repos->createAction("Down");
        $actionDown->getURL()->add(new URLParameter("type", "right"));
        $actionDown->getURL()->add(new DataParameter("item_id", $this->bean->key()));

        $act->append($actionUp);
        $act->append($actionDown);

        $editAction = TemplateBeanContent::CreateAction(SparkAdminPage::ACTION_EDIT, tr(SparkAdminPage::ACTION_EDIT));
        $editAction->getURL()->add(new DataParameter("editID", $this->bean->key()));
        $act->append($editAction);

        $act->append($h_delete->createAction());

    }

    public function initialize(): void
    {

        $beanClass = get_class($this->bean);
        if (!($this->bean instanceof NestedSetBean)) throw new Exception("Incorrect bean[$beanClass] - expecting NestedSetBean.");
        $view = new NestedSetTreeView();

        $ir = new TextTreeItem();
        $ir->setMenu(true);
        //places the menus (the components' scripts are listed when they are made - before the menu was set)
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ActionsMenu.js");

        $view->setItemRenderer($ir);

        $this->initItemActions($ir->getActions());

        $view->setBranchRenderMode(NestedSetTreeView::MODE_BRANCHES_UNFOLDED);

        $view->setName($beanClass);

        $select = $this->bean->selectTree(array_keys($this->fields));

        $query = new SelectQuery($select, $this->bean->key(), $this->bean->table());

        $view->setIterator($query);
        $view->getItemRenderer()->setLabelKey(array_keys($this->fields)[0]);

        //drag and drop: a node before / after another, or into it (TreeOrder - ListOrder.js; ChangePositionResponder 'place')
        $view->setAttribute("reorder", "tree");
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ListOrder.js");
        SparkPage::Instance()->head()->addCSS(Spark::Get(Config::SPARK_LOCAL) . "/css/admin/ListOrder.css");

        $this->cmp = $view;

    }


    public function treeView(): NestedSetTreeView
    {
        if ($this->cmp instanceof NestedSetTreeView) return $this->cmp;
        throw new Exception("Incorrect component class - expected NestedSetTreeView");
    }

    protected function getContentTitle(): string
    {
        return "Tree";
    }
}