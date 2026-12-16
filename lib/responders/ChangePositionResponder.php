<?php
include_once("responders/RequestResponder.php");
include_once("dialogs/InputMessageDialog.php");
include_once("components/Action.php");

class InputPositionResponderScript extends InlineScript implements IPageComponent
{
    protected string $cancelURL;

    public function setCancelURL(string $cancelURL) : void
    {
        $this->cancelURL = $cancelURL;
    }

    protected function finalize() : void
    {
        $this->enableOnPageLoad();

        $alertText = Spark::ScriptValue(tr("Incorrect position"));
        $code = <<<JS
let input_position = new InputMessageDialog();
input_position.buttonAction = function(action) {
    if (action === "confirm") {

        let position = parseInt(input_position.input.value);
        if (position > 0) {
            let url = new URL(window.location.href);
            url.searchParams.set("position", position);

            window.location.href = url.href;
        }
        else {
            showAlert($alertText);
        }

    } 
    else if (action == "cancel") {
        //console.log("Cancel");
        document.location.replace("{$this->cancelURL}");
    }
};

input_position.initialize();
input_position.show();
JS;
        $this->setCode($code);
        parent::finalize();
    }
}
class ChangePositionResponder extends RequestResponder
{
    /**
     * The position moves of a row (an OrderedDataBean list, a gallery): previous, next, first, last, fixed (the
     * position asked in a dialog) - '$create' makes each action with its address (the list's page), the moves add
     * this responder, the type and the row's key '$key'
     * @param ActionCollection $actions
     * @param string $key the key of the rows
     * @param Closure $create fn(string $name, string $label) : Action
     */
    public static function AppendActions(ActionCollection $actions, string $key, Closure $create) : void
    {
        $moves = array(
            "previous" => array(tr("Previous"), tr("Move element one position backward")),
            "next" => array(tr("Next"), tr("Move element one position forward")),
            "first" => array(tr("First"), tr("Move element to first position")),
            "last" => array(tr("Last"), tr("Move element to last position")),
            "fixed" => array(tr("Set Position"), tr("Specify element position")),
        );
        foreach ($moves as $name => [$label, $tooltip]) {
            if ($name === "previous" || $name === "first" || $name === "fixed") $actions->append(Action::RowSeparator());
            else $actions->append(Action::PipeSeparator());
            $action = $create($name, $label);
            if (!($action instanceof Action)) throw new Exception("Incorrect action");
            $action->getURL()->add(new URLParameter(RequestResponder::KEY_COMMAND, ChangePositionResponder::class));
            $action->getURL()->add(new URLParameter("type", $name));
            $action->getURL()->add(new DataParameter("item_id", $key));
            $action->setTooltip($tooltip);
            $actions->append($action);
        }
    }


    protected int $item_id = -1;
    protected DBTableBean $bean;
    protected string $type = "";

    protected int $position = -1;

    //type 'place' of a tree
    protected int $parent_id = 0;
    protected int $before_id = 0;

    protected array $supported_content = array();

    public function __construct(DBTableBean $bean)
    {
        parent::__construct();

        if ($bean instanceof OrderedDataBean) {
            $this->supported_content = array("first", "last", "previous", "next", "fixed");
        }
        else if ($bean instanceof NestedSetBean) {
            //place: under parent_id (0 the top level), before its child before_id (0 the last) - the drag and drop
            $this->supported_content = array("left", "right", "place");
        }
        else {
            throw new Exception("Responder requires OrderedDataBean or NestedSetBean");
        }

        $this->bean = $bean;

    }

    /**
     * @return void
     * @throws Exception
     */
    protected function parseParams() : void
    {
        if (!$this->url->contains("item_id")) {
            throw new Exception("Item ID not passed");
        }

        $this->item_id = (int)$this->url->get("item_id")->value();

        if (!$this->url->contains("type")) {
            throw new Exception("Position not passed");
        }

        $type = $this->url->get("type")->value();

        if (!in_array($type, $this->supported_content)) throw new Exception("Type not supported");

        $this->type = $type;

        if ($this->url->contains("position")) {
            $this->position = (int)$this->url->get("position")->value();

            if ($this->position < 1) {
                Session::SetAlert(tr("Incorrect position"));
            }
        }

        if ($this->bean instanceof NestedSetBean && $this->type === "place") {
            if (!$this->url->contains("parent_id")) throw new Exception("Parent not passed");
            $this->parent_id = (int)$this->url->get("parent_id")->value();
            $this->before_id = $this->url->contains("before_id") ? (int)$this->url->get("before_id")->value() : 0;
        }

        if ($this->bean instanceof OrderedDataBean) {
            if (strcmp($this->type, "fixed") === 0) {
                if ($this->position < 1) {
                    $this->need_redirect = FALSE;
                }
            }
        }
    }

    public function getParameterNames() : array
    {
        $result = parent::getParameterNames();
        $result[] = "item_id";
        $result[] = "type";
        $result[] = "position";
        $result[] = "parent_id";
        $result[] = "before_id";
        return $result;
    }

    protected function processImpl() : void
    {

        if ($this->bean instanceof NestedSetBean) {
            if (strcmp($this->type, "left") === 0) {
                $this->bean->moveLeft($this->item_id);

            }
            else if (strcmp($this->type, "right") === 0) {
                $this->bean->moveRight($this->item_id);
            }
            else if ($this->type === "place") {
                $this->bean->moveTo($this->item_id, $this->parent_id, $this->before_id);
            }
        }

        else if ($this->bean instanceof OrderedDataBean) {

            if (strcmp($this->type, "first") === 0) {
                $this->bean->reorderTop($this->item_id);
            }
            else if (strcmp($this->type, "last") === 0) {
                $this->bean->reorderBottom($this->item_id);
            }
            else if (strcmp($this->type, "previous") === 0) {
                $this->bean->reorderUp($this->item_id);
            }
            else if (strcmp($this->type, "next") === 0) {
                $this->bean->reorderDown($this->item_id);
            }
            else if (strcmp($this->type, "fixed") === 0) {
                if ($this->position > 0) {
                    $this->bean->reorderFixed($this->item_id, $this->position);
                }
                else {
                    //dialog is added as page_component
                    $dialog = new InputMessageDialog();
                    $dialog->getInput()->setName("position");
                    $dialog->getInput()->setLabel("Input new position");

                    $script = new InputPositionResponderScript();
                    $script->setCancelURL($this->cancel_url);

                }
            }

        }

    }

}