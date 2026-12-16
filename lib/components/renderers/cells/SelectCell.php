<?php
include_once("components/renderers/cells/TableCell.php");
include_once("components/renderers/cells/HeaderCell.php");
include_once("components/ClosureComponent.php");
include_once("responders/BulkActionResponder.php");

/**
 * The checkbox of a row of a list with a selection (BeanList::enableSelection()) - its value the key of the row;
 * ListSelection.js keeps the selection
 */
class SelectCell extends TableCell
{
    protected string $keyName = "";
    protected string $value = "";

    public function __construct(string $keyName)
    {
        parent::__construct();
        $this->keyName = $keyName;
        $this->items()->append(new ClosureComponent(function () {
            $label = Spark::AttributeValue(tr("Select"));
            $value = Spark::AttributeValue($this->value);
            echo "<input type='checkbox' class='select' value='$value' aria-label='$label'>";
        }, false));
    }

    public function setData(array $data) : void
    {
        parent::setData($data);
        $this->value = (string)(int)($data[$this->keyName] ?? 0);
        $this->setContents("");
    }
}

/**
 * The title of the selection column: the checkbox of the page (all its rows), and the settings of the selection
 * bar - the actions and texts (ListSelection.js), written when the list renders: every action is added by then
 */
class SelectHeaderCell extends HeaderCell
{
    protected BulkActionResponder $bulk;

    public function __construct(BulkActionResponder $bulk)
    {
        parent::__construct();
        $this->bulk = $bulk;
        $this->items()->append(new ClosureComponent(function () {
            $actions = array();
            foreach ($this->bulk->getActions() as $action) {
                $actions[] = array("name" => $action->getName(), "label" => $action->getLabel(),
                                   "confirm" => $action->getConfirm(), "keep" => $action->keepsSelection());
            }
            $settings = array(
                "responder" => $this->bulk->getName(),
                "actions" => $actions,
                "texts" => array("selected" => tr("Selected: %s"), "all" => tr("Select all %s"),
                                 "allSelected" => tr("All %s are selected"), "clear" => tr("Clear"),
                                 "confirm" => tr("Confirm")),
            );
            //JSON in a script element - '<' escaped, it can not end the element
            echo "<script type='application/json' class='ListSelectionSettings'>" . Spark::ScriptValue($settings) . "</script>";
        }, false));
    }

    protected function finalize(): void
    {
        parent::finalize();
        $this->label->translation_enabled = false;
        $label = Spark::AttributeValue(tr("Select the page"));
        $this->label->setContents("<input type='checkbox' class='select_page' aria-label='$label'>");
        $this->label->setURL(new URL());
        $this->orderDirection->setRenderEnabled(false);
    }
}
