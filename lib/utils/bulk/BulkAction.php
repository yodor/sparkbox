<?php
include_once("utils/language.php");

/**
 * An action on the selected rows of an admin list (the selection bar - BeanList::enableSelection()).
 * The ids it gets are those of the list: the selected ones, or all the rows of the filtered list, always checked
 * against the list's own query (BulkActionResponder) - an id outside the list never reaches it.
 * A subclass gives the name (the request parameter), the label and the question asked first; process() does the
 * work and returns the message shown after, or answers the request itself (a download) and exits.
 * An action may ask for one of a list first (setChoices - 'Add to section...': the sections): the selection bar shows
 * a dialog with the list, the chosen value is checked against it and given to process() as $this->choice.
 */
abstract class BulkAction
{
    protected string $name;
    protected string $label;
    protected string $confirm = "";
    //the selection stays after the action (a download - the page stays)
    protected bool $keepSelection = false;
    //the whole list was asked for ('select all', or nothing selected) - not the rows picked one by one
    protected bool $wholeList = false;
    //where to go after the action (set by process()) - "" back to the list
    protected string $successURL = "";
    //value => label - one is chosen before the action runs; the question of the dialog
    protected array $choices = array();
    protected string $choicePrompt = "";
    //the chosen value (a key of $choices), set by the responder before process()
    protected string $choice = "";

    public function __construct(string $name, string $label, string $confirm = "")
    {
        $this->name = $name;
        $this->label = $label;
        $this->confirm = $confirm;
    }

    public function getName() : string
    {
        return $this->name;
    }

    public function getLabel() : string
    {
        return $this->label;
    }

    /**
     * The question asked before the action ("%s" - the number of the rows); "" - none
     */
    public function getConfirm() : string
    {
        return $this->confirm;
    }

    public function keepsSelection() : bool
    {
        return $this->keepSelection;
    }

    /**
     * Process the rows '$ids' (the keys of the list's bean) - return the message for the page (Session alert)
     * @param array $ids int
     * @param DBTableBean $bean the bean of the list
     * @return string
     * @throws Exception
     */
    /**
     * Set by the responder before process(): the whole (filtered) list, not single rows
     */
    public function setWholeList(bool $wholeList) : void
    {
        $this->wholeList = $wholeList;
    }

    public function isWholeList() : bool
    {
        return $this->wholeList;
    }

    /**
     * Where the responder goes after process() - "" back to the list
     */
    public function getSuccessURL() : string
    {
        return $this->successURL;
    }

    /**
     * The action asks for one of '$choices' (value => label) first - '$prompt' the question of the dialog
     */
    public function setChoices(array $choices, string $prompt) : void
    {
        $this->choices = array();
        foreach ($choices as $value => $label) $this->choices[(string)$value] = (string)$label;
        $this->choicePrompt = $prompt;
    }

    public function getChoices() : array
    {
        return $this->choices;
    }

    public function getChoicePrompt() : string
    {
        return $this->choicePrompt;
    }

    /**
     * Set by the responder: '$choice' must be one of the choices
     * @throws Exception
     */
    public function setChoice(string $choice) : void
    {
        if (!array_key_exists($choice, $this->choices)) throw new Exception(tr("Choose one of the list"));
        $this->choice = $choice;
    }

    public function getChoice() : string
    {
        return $this->choice;
    }

    abstract public function process(array $ids, DBTableBean $bean) : string;
}
