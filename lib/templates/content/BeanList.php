<?php
include_once("templates/BeanConfig.php");
include_once("templates/TemplateBeanContent.php");
include_once("components/KeywordSearch.php");
include_once("components/TableView.php");

include_once("responders/ChangePositionResponder.php");
include_once("responders/DeleteItemResponder.php");
include_once("responders/ToggleFieldResponder.php");
include_once("pages/SparkAdminPage.php");
include_once("responders/BulkActionResponder.php");
include_once("utils/bulk/DeleteBulkAction.php");
include_once("components/renderers/cells/SelectCell.php");
include_once("dialogs/ConfirmMessageDialog.php");

class BeanList extends TemplateBeanContent
{

    /**
     * The config of a list of the bean '$beanClass' (BeanConfig: listFields, searchField, iterator ...) - also for
     * the subclasses (BeanTree, BeanGallery, the store lists)
     * @param string $beanClass
     * @return BeanConfig
     */
    public static function Configure(string $beanClass = "") : BeanConfig
    {
        $config = parent::Configure();
        $config->beanClass = $beanClass;
        return $config;
    }


    /**
     * @var array
     */
    protected array $fields = array();

    /**
     * @var SelectQuery|null
     */
    protected ?SelectQuery $query = null;


    protected ?KeywordSearch $search = null;

    /**
     * Page action "Add"
     * @var bool
     */
    protected bool $addEnabled = true;

    /**
     * Item action "Edit"
     * @var bool
     */
    protected bool $editEnabled = true;

    public function __construct()
    {
        parent::__construct();
        $this->search = new KeywordSearch();
    }

    /**
     * Show the "Add" page action - set before the page fills its actions (CONTENT_SETUP / CONTENT_INITIALIZED)
     * @param bool $mode
     * @return void
     */
    public function setAddEnabled(bool $mode) : void
    {
        $this->addEnabled = $mode;
    }

    /**
     * Show the "Edit" item action - set before initialize() (CONTENT_SETUP)
     * @param bool $mode
     * @return void
     */
    public function setEditEnabled(bool $mode) : void
    {
        $this->editEnabled = $mode;
    }

    /**
     * The bulk actions of the selection - null while the list has no selection (enableSelection())
     */
    protected ?BulkActionResponder $bulk = null;

    /**
     * Rows can be selected (a checkbox column first) for the actions of the selection bar - Delete (when the list
     * deletes), and the actions the list adds (addAction() of the returned responder). Call after initialize()
     * (the list's query and view are made): a path file's observer on CONTENT_INITIALIZED, or a subclass at the end
     * of its initialize().
     * @return BulkActionResponder
     * @throws Exception
     */
    public function enableSelection() : BulkActionResponder
    {
        if ($this->bulk instanceof BulkActionResponder) return $this->bulk;
        if (!($this->cmp instanceof TableView) || !($this->query instanceof SelectQuery)) {
            throw new Exception("The selection needs the list's view and query - call it after initialize()");
        }

        $this->bulk = new BulkActionResponder($this->query, $this->bean, $this->cmp);
        //as the row action Delete (every list of a bean) - a list removes it with removeAction("delete")
        $this->bulk->addAction(new DeleteBulkAction());

        $column = new TableColumn("select", "", TableColumn::ALIGN_CENTER);
        $column->setSortable(false);
        $column->setCellRenderer(new SelectCell($this->query->key()));
        $column->setHeaderCellRenderer(new SelectHeaderCell($this->bulk));
        $this->cmp->prependColumn($column);

        //the question of the actions; the bar, the selection kept while paging
        new ConfirmMessageDialog();
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ListSelection.js");
        SparkPage::Instance()->head()->addCSS(Spark::Get(Config::SPARK_LOCAL) . "/css/admin/ListSelection.css");
        return $this->bulk;
    }

    /**
     * The bulk actions of the selection (null without a selection)
     */
    public function bulkActions() : ?BulkActionResponder
    {
        return $this->bulk;
    }

    public function getIterator(): SelectQuery
    {
        return $this->query;
    }

    /**
     * Called just before rendering is about to start to process the user input
     * Default implementation processed the keyword search
     */
    public function processInput(): void
    {

        //keyword is not enabled?
        if (count($this->search->getForm()->getColumns()) < 1) return;

        $this->search->processInput();

        if ($this->search->isProcessed()) {

            //WHERE when the search columns are columns of the tables (filtered before the select list is computed);
            //HAVING only for an alias of the select list (an expression - a subquery, CONCAT ...). The values of the
            //clauses are bound to the statement.
            $clauses = $this->search->getForm()->prepareClauseCollection("OR");
            $sql = $clauses->getSQL();
            if ($sql === "") return;
            if ($this->searchNeedsHaving()) {
                $this->query->stmt->having($sql);
            }
            else {
                $this->query->stmt->where()->expression("(" . $sql . ")");
            }
            foreach ($clauses->getBindings() as $key => $value) {
                $this->query->stmt->bind($key, $value);
            }

        }
    }

    public function isProcessed(): bool
    {
        return $this->search->isProcessed();
    }

    /**
     * A search column is an alias of the select list (an expression) - only HAVING can read it
     */
    protected function searchNeedsHaving() : bool
    {
        $columns = $this->query->stmt->columns();
        if (!($columns instanceof SQLColumnSet)) return true;
        foreach ($this->search->getForm()->getColumns() as $name) {
            $column = $columns->get((string)$name);
            if ($column instanceof SQLColumn && $column->getExpression() !== "") return true;
        }
        return false;
    }

    /**
     * Return the KeywordSearch component used
     * @return KeywordSearch
     */
    public function getSearch(): KeywordSearch
    {
        return $this->search;
    }

    public function removeListFields(string ...$names): void
    {
        foreach ($names as $name) {
            if (isset($this->fields[$name])) {
                unset($this->fields[$name]);
            }
        }
    }

    /**
     * Set the list view column names and labels using the list_fields array.
     * Array keys are used as column names and values as column labels.
     * Try to set bean query fields using the names.
     * @param array $list_fields
     */
    public function setListFields(array $list_fields): void
    {
        $this->fields = $list_fields;

        //query is already set
        if ($this->query instanceof SelectQuery) return;

        //no bean is set yet
        if (!$this->bean) return;

        //try set the bean query
        $this->setBeanQuery();
    }

    public function getListFields(): array
    {
        return $this->fields;
    }

    protected function setBeanQuery(): void
    {
        //copy of bean select
        $query = $this->bean->query($this->bean->key());

        //append available columns
        foreach ($this->fields as $name => $label) {
            if ($this->bean->haveColumn($name)) {
                $query->stmt->column($name);
            }
        }

        $this->query = $query;
    }

    /**
     * Set the bean instance to '$bean'
     * If the view iterator is not set and listFields are set - create iterator using setBeanQuery
     *
     * @param DBTableBean $bean
     */
    public function setBean(DBTableBean $bean): void
    {

        parent::setBean($bean);

        //query is already setup nothing to do
        if ($this->query instanceof SelectQuery) return;

        //no list fields set yet. query fields will be set when setListFields is called
        if (count($this->fields) < 1) return;

        $this->setBeanQuery();
    }

    /**
     * Set the iterator that will be used
     * @param SelectQuery $itr
     * @throws Exception
     */
    public function setIterator(IDataIterator $itr): void
    {
        if (!$itr instanceof SelectQuery) throw new Exception("Incorrect IDataIterator - expected SelectQuery");
        $this->query = $itr;
    }

    /**
     * Fill the required actions
     */
    public function fillPageActions(ActionCollection $collection): void
    {
        if (!$this->addEnabled) return;

        $actionCreate = TemplateBeanContent::CreateAction(SparkAdminPage::ACTION_ADD, tr(SparkAdminPage::ACTION_ADD));
        $actionCreate->getURL()->add(new URLParameter("editID", -1));
        $actionCreate->setTooltip(tr("Add new element to this collection"));

        $collection->append($actionCreate);
    }

    public function fillPageFilters(Container $filters): void
    {
        if (count($this->search->getForm()->getColumns()) > 0) {
            $filters->items()->append($this->search);
        }
    }


    /**
     * Initialize the item actions collection
     * Append the default "Edit" and "Delete" actions
     * If the bean instance is null the delete action is not added
     * Append reordering actions if Bean is of type OrderedDataBean
     * @param ActionCollection $act
     * @return void
     * @throws Exception
     */
    protected function initItemActions(ActionCollection $act): void
    {

        if ($this->editEnabled) {
            $editAction = TemplateBeanContent::CreateAction(SparkAdminPage::ACTION_EDIT, tr(SparkAdminPage::ACTION_EDIT));
            $editAction->setTooltip(tr("Edit element"));
            $editAction->getURL()->add(new DataParameter("editID", $this->getIterator()->key()));

            $act->append($editAction);

            $act->append(Action::PipeSeparator());
        }

        if ($this->bean instanceof DBTableBean) {
            $h_delete = new DeleteItemResponder($this->bean);
            $deleteAction = $h_delete->createAction();
            $deleteAction->setURL(Module::PathURL("", $deleteAction->getURL()));
            $act->append($deleteAction);
        }

        if ($this->bean instanceof OrderedDataBean) {

            $h_repos = new ChangePositionResponder($this->bean);

            $bkey = $this->bean->key();

            $paramCmd = new URLParameter(RequestResponder::KEY_COMMAND, ChangePositionResponder::class);
            $paramItemId = new DataParameter("item_id", $bkey);
            $paramType = new URLParameter("type", "");
            //
            $act->append(Action::RowSeparator());

            $actionPrev = TemplateBeanContent::CreateAction("previous", tr("Previous"));
            $paramType->setValue($actionPrev->getAction());
            $actionPrev->getURL()->add($paramCmd);
            $actionPrev->getURL()->add(clone $paramType);
            $actionPrev->getURL()->add($paramItemId);
            $actionPrev->setTooltip(tr("Move element one position backward"));
            $act->append($actionPrev);

            $act->append(Action::PipeSeparator());

            $actionNext = TemplateBeanContent::CreateAction("next", tr("Next"));
            $paramType->setValue($actionNext->getAction());
            $actionNext->getURL()->add($paramCmd);
            $actionNext->getURL()->add(clone $paramType);
            $actionNext->getURL()->add($paramItemId);
            $actionNext->setTooltip(tr("Move element one position forward"));
            $act->append($actionNext);

            $act->append(Action::RowSeparator());

            $actionFirst = TemplateBeanContent::CreateAction("first", tr("First"));
            $paramType->setValue($actionFirst->getAction());
            $actionFirst->getURL()->add($paramCmd);
            $actionFirst->getURL()->add(clone $paramType);
            $actionFirst->getURL()->add($paramItemId);
            $actionFirst->setTooltip(tr("Move element to first position"));
            $act->append($actionFirst);

            $act->append(Action::PipeSeparator());

            $actionLast = TemplateBeanContent::CreateAction("last", tr("Last"));
            $paramType->setValue($actionLast->getAction());
            $actionLast->getURL()->add($paramCmd);
            $actionLast->getURL()->add(clone $paramType);
            $actionLast->getURL()->add($paramItemId);
            $actionLast->setTooltip(tr("Move element to last position"));
            $act->append($actionLast);

            $act->append(Action::RowSeparator());

            $actionPos = TemplateBeanContent::CreateAction("fixed", tr("Set Position"));
            $paramType->setValue($actionPos->getAction());
            $actionPos->getURL()->add($paramCmd);
            $actionPos->getURL()->add(clone $paramType);
            $actionPos->getURL()->add($paramItemId);
            $actionPos->setTooltip(tr("Specify element position"));
            $act->append($actionPos);

        }


    }

    /**
     * Initialize the contents of the tableview
     * @throws Exception
     */
    public function initialize(): void
    {

        if (!$this->query) throw new Exception("Query not set yet");

        //echo $this->query->select->getSQL();

        $this->cmp = new TableView($this->query);

        $this->cmp->setDefaultOrder(new OrderColumn($this->query->key() , OrderDirection::DESC));

        $this->cmp->addColumn(new TableColumn($this->query->key(), "ID", TableColumn::ALIGN_CENTER));

        foreach ($this->fields as $name => $label) {
            $this->cmp->addColumn(new TableColumn($name, $label));
        }

        $act = new ActionsCell();
        $act->setMenu(true);
        //places the menus (the components' scripts are listed when they are made - before the menu was set)
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ActionsMenu.js");
        $itemActions = $act->getActions();
        $this->initItemActions($itemActions);

        if ($itemActions->count() > 0) {
            $this->cmp->addColumn(new TableColumn("actions", "Actions", TableColumn::ALIGN_CENTER));
            $this->cmp->getColumn("actions")->setCellRenderer($act);
        }

        if ($this->bean instanceof OrderedDataBean) {
            $this->cmp->setDefaultOrder(new OrderColumn("position" , OrderDirection::ASC));

            $idColumn = $this->cmp->getColumn($this->query->key());
            if ($this->cmp->haveColumn("position")) {
                if (strcmp($idColumn->getLabel(), "ID") === 0) {
                    $this->cmp->removeColumn($this->query->key());
                }
                $this->cmp->getColumn("position")->setAlignClass("center");

                //drag the position cell to move the row (ListOrder.js - the 'fixed' position of
                //ChangePositionResponder); the row's id on the cell
                $cell = $this->cmp->getColumn("position")->getCellRenderer();
                if ($cell instanceof TableCell) {
                    $cell->addDataAttribute($this->query->key());
                    $cell->setTooltip(tr("Drag to move"));
                    $this->cmp->setAttribute("reorder", $this->query->key());
                    SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/ListOrder.js");
                    SparkPage::Instance()->head()->addCSS(Spark::Get(Config::SPARK_LOCAL) . "/css/admin/ListOrder.css");
                }
            }

        }

    }

    public function getItemActions() : ActionsCell
    {
        $tableView = $this->tableView();
        $actionsColumn = $tableView->getColumn("actions");
        $actionsCell = $actionsColumn->getCellRenderer();
        if ($actionsCell instanceof ActionsCell) return $actionsCell;
        throw new Exception("ActionsCell not set");

    }

    public function tableView(): TableView
    {
        if ($this->cmp instanceof TableView) return $this->cmp;
        throw new Exception("Incorrect component class - expected TableView");
    }

    public function setup(TemplateConfig $config): void
    {
        if ($config->iterator) $this->setIterator($config->iterator);
        if ($config->listFields) $this->setListFields($config->listFields);
        if ($config->searchField) $this->getSearch()->getForm()->setColumns($config->searchField);

        parent::setup($config);


    }

    protected function getContentTitle(): string
    {
        return "List";
    }
}