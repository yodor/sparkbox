<?php
include_once("utils/language.php");

/**
 * An action on the selected rows of an admin list (the selection bar - BeanList::enableSelection()).
 * The ids it gets are those of the list: the selected ones, or all the rows of the filtered list, always checked
 * against the list's own query (BulkActionResponder) - an id outside the list never reaches it.
 * A subclass gives the name (the request parameter), the label and the question asked first; process() does the
 * work and returns the message shown after, or answers the request itself (a download) and exits.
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

    abstract public function process(array $ids, DBTableBean $bean) : string;
}
