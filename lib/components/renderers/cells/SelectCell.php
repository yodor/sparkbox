<?php
include_once("components/renderers/cells/TableCell.php");
include_once("components/renderers/cells/HeaderCell.php");
include_once("components/ClosureComponent.php");
include_once("components/TableColumn.php");
include_once("responders/BulkActionResponder.php");

/**
 * The checkboxes of a list with a selection (BeanList::enableSelection()) - ListSelection.js keeps the selection.
 * In the first column of the list (Attach - the ID, or the # of an ordered list: the checkbox before the value),
 * else a column of their own (SelectCell, SelectHeaderCell).
 */
class SelectCell extends TableCell
{
    protected string $keyName = "";
    protected string $value = "";

    public function __construct(string $keyName)
    {
        parent::__construct();
        $this->keyName = $keyName;
        $this->setAttribute("selection", "");
        $this->items()->append(new ClosureComponent(function () {
            echo SelectCell::Checkbox($this->value);
        }, false));
    }

    public function setData(array $data) : void
    {
        parent::setData($data);
        $this->value = (string)(int)($data[$this->keyName] ?? 0);
        $this->setContents("");
    }

    /**
     * The checkbox of the row of the key '$value'
     */
    public static function Checkbox(string $value) : string
    {
        $label = Spark::AttributeValue(tr("Select"));
        $value = Spark::AttributeValue($value);
        return "<input type='checkbox' class='select' value='$value' aria-label='$label'>";
    }

    /**
     * The checkbox of the page (all its rows)
     */
    public static function PageCheckbox() : string
    {
        $label = Spark::AttributeValue(tr("Select the page"));
        return "<input type='checkbox' class='select_page' aria-label='$label'>";
    }

    /**
     * The settings of the selection bar - the actions and the texts (ListSelection.js), as a JSON script element.
     * Written when the list renders: every action is added by then.
     */
    public static function Settings(BulkActionResponder $bulk) : string
    {
        $actions = array();
        foreach ($bulk->getActions() as $action) {
            $item = array("name" => $action->getName(), "label" => $action->getLabel(),
                          "confirm" => $action->getConfirm(), "keep" => $action->keepsSelection());
            if (count($action->getChoices()) > 0) {
                //a list keeps its order in JSON: pairs, not an object of numeric keys
                $item["choices"] = array_map(fn($value, $label) => array((string)$value, $label), array_keys($action->getChoices()), $action->getChoices());
                $item["prompt"] = $action->getChoicePrompt();
            }
            $actions[] = $item;
        }
        $settings = array(
            "responder" => $bulk->getName(),
            "actions" => $actions,
            "texts" => array("selected" => tr("Selected: %s"), "all" => tr("Select all %s"),
                             "allSelected" => tr("All %s are selected"), "clear" => tr("Clear"),
                             "confirm" => tr("Confirm"), "ok" => tr("OK"), "cancel" => tr("Cancel")),
        );
        //JSON in a script element - '<' escaped, it can not end the element
        return "<script type='application/json' class='ListSelectionSettings'>" . Spark::ScriptValue($settings) . "</script>";
    }

    /**
     * The checkboxes in the column '$column' (its cells a plain TableCell - the ID, the # of an ordered list): before
     * the value of each row, the checkbox of the page before its title. False - the column can not take them.
     */
    public static function Attach(TableColumn $column, string $keyName, BulkActionResponder $bulk) : bool
    {
        $cell = $column->getCellRenderer();
        //a cell of its own kind may write its contents after setData() - the checkbox would be lost
        if (!($cell instanceof TableCell) || get_class($cell) !== TableCell::class) return false;

        $cell->setPrefix(fn(array $data) : string => SelectCell::Checkbox((string)(int)($data[$keyName] ?? 0)));
        $cell->setAttribute("selection", "");
        $header = $column->getHeaderCellRenderer();
        $header->setAttribute("selection", "");
        $header->items()->prepend(new ClosureComponent(function () use ($bulk) {
            echo SelectCell::PageCheckbox();
            echo SelectCell::Settings($bulk);
        }, false));
        return true;
    }
}

/**
 * The title of the column of the checkboxes (when they have one of their own): the checkbox of the page, the settings
 */
class SelectHeaderCell extends HeaderCell
{
    protected BulkActionResponder $bulk;

    public function __construct(BulkActionResponder $bulk)
    {
        parent::__construct();
        $this->bulk = $bulk;
        $this->setAttribute("selection", "");
        $this->items()->append(new ClosureComponent(function () {
            echo SelectCell::Settings($this->bulk);
        }, false));
    }

    protected function finalize(): void
    {
        parent::finalize();
        $this->label->translation_enabled = false;
        $this->label->setContents(SelectCell::PageCheckbox());
        $this->label->setURL(new URL());
        $this->orderDirection->setRenderEnabled(false);
    }
}
