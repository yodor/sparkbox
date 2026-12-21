<?php
include_once("responders/RequestResponder.php");
include_once("utils/bulk/BulkAction.php");
include_once("iterators/SelectQuery.php");
include_once("utils/Session.php");
include_once("components/AbstractResultView.php");

/**
 * The bulk actions of an admin list (BeanList::enableSelection()): a POST to the list's own address -
 * responder=BulkActionResponder&bulk=<action name>, with 'ids' (the selected keys, comma separated) or 'all' (every
 * row of the list as filtered now - its address carries the filters). The ids are taken from the list's own query
 * (the filters, the search): an id that is not in the list is left out. The action's message is the session alert;
 * the page is shown again (an action can answer itself - a download - and exit).
 */
class BulkActionResponder extends RequestResponder
{
    protected SelectQuery $query;
    protected DBTableBean $bean;
    //the view of the list - its order (the ?orderby of the address, else its default) is the order of the ids
    protected ?AbstractResultView $view = null;

    /**
     * @var array BulkAction by name
     */
    protected array $actions = array();

    protected ?BulkAction $action = null;
    protected array $ids = array();
    protected bool $all = false;

    /**
     * @param SelectQuery $query the query of the list (its key the bean's key)
     * @param DBTableBean $bean
     * @param AbstractResultView|null $view the view of the list - the ids in its order (the exports)
     */
    public function __construct(SelectQuery $query, DBTableBean $bean, ?AbstractResultView $view = null)
    {
        parent::__construct();
        $this->query = $query;
        $this->bean = $bean;
        $this->view = $view;
    }

    public function addAction(BulkAction $action) : void
    {
        $this->actions[$action->getName()] = $action;
    }

    public function removeAction(string $name) : void
    {
        unset($this->actions[$name]);
    }

    /**
     * @return array BulkAction
     */
    public function getActions() : array
    {
        return $this->actions;
    }

    public function getParameterNames() : array
    {
        $result = parent::getParameterNames();
        $result[] = "bulk";
        return $result;
    }

    public function accept() : bool
    {
        //the changes come as POST only (a link can not delete)
        return parent::accept() && ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
    }

    protected function parseParams() : void
    {
        $name = $this->url->contains("bulk") ? (string)$this->url->get("bulk")->value() : "";
        if (!isset($this->actions[$name])) throw new Exception(tr("Unknown action"));
        $this->action = $this->actions[$name];
        //an action with choices: the chosen one, from its list
        if (count($this->action->getChoices()) > 0) $this->action->setChoice((string)($_POST["choice"] ?? ""));

        $this->all = ($_POST["all"] ?? "") === "1";
        if (!$this->all) {
            $ids = array_filter(array_map("intval", explode(",", (string)($_POST["ids"] ?? ""))), fn($id) => $id > 0);
            $this->ids = array_values(array_unique($ids));
            if (count($this->ids) < 1) throw new Exception(tr("Nothing is selected"));
        }
    }

    /**
     * The keys of the list's rows - all, or those of '$ids' that are in the list
     * @return array int
     * @throws Exception
     */
    public function listKeys() : array
    {
        $key = $this->query->key();
        //the list query joins other tables and orders its rows - its keys read from it as a derived table
        $select = clone $this->query->stmt;
        $select->limitClear();
        $derived = $select->getAsDerived("bulk_list");
        $derived->columns("bulk_list.$key");
        if (!$this->all) {
            $derived->where()->expression("bulk_list.$key IN (" . implode(",", array_map("intval", $this->ids)) . ")");
        }
        //the order of the list as it shows (its columns are the derived table's), the key last
        if ($this->view instanceof AbstractResultView) {
            $this->view->getPaginator()->applyOrder($derived, $this->view->getDefaultOrder());
        }
        if (!$derived->isOrderedBy($key)) $derived->order($key, OrderDirection::ASC);
        $query = new SelectQuery($derived, $key);
        $query->exec();
        $keys = array();
        while ($result = $query->nextResult()) {
            $keys[] = (int)$result->get($key);
        }
        $query->free();
        return array_values(array_unique($keys));
    }

    protected function processImpl() : void
    {
        $keys = $this->listKeys();
        if (count($keys) < 1) throw new Exception(tr("Nothing is selected"));
        $this->action->setWholeList($this->all);
        $message = $this->action->process($keys, $this->bean);
        if ($message !== "") Session::SetAlert($message);
        if ($this->action->getSuccessURL() !== "") $this->setSuccessUrl($this->action->getSuccessURL());
    }
}
