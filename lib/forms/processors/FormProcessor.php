<?php
include_once("utils/language.php");
include_once("forms/processors/IFormProcessor.php");
include_once("beans/IBeanEditor.php");
include_once("utils/SessionData.php");
include_once("forms/renderers/FormRenderer.php");

class FormProcessor implements IFormProcessor, IBeanEditor
{

    protected int $status = IFormProcessor::STATUS_NOT_PROCESSED;

    protected string $message = "";

    protected int $editID = -1;
    protected ?DBTableBean $bean = NULL;

    protected bool $sessionEnabled = false;

    /**
     * Store/Restore the form input values to session during process call
     *
     * @param bool $mode
     */
    public function enableSession(bool $mode) : void
    {
        $this->sessionEnabled = $mode;
    }

    public function isSessionEnabled() : bool
    {
        return $this->sessionEnabled;
    }

    /**
     * @return string
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message) : void
    {
        $this->message = $message;
    }

    public function setStatus(int $status) : void
    {
        $this->status = $status;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function setEditID(int $editID): void
    {
        $this->editID = $editID;
    }

    /**
     * @return int
     */
    public function getEditID(): int
    {
        return $this->editID;
    }

    public function setBean(DBTableBean $bean) : void
    {
        $this->bean = $bean;
    }

    /**
     * @return DBTableBean|null
     */
    public function getBean(): ?DBTableBean
    {
        return $this->bean;
    }

    public function __construct()
    {
        $this->status = IFormProcessor::STATUS_NOT_PROCESSED;

    }

    /**
     * Load post data into form fields using each field processor and call validate
     * @param InputForm $form
     * @return void
     */
    public function process(InputForm $form) : void
    {
        $this->status = IFormProcessor::STATUS_NOT_PROCESSED;

        $submitKey = FormRenderer::SUBMIT_NAME;
        $submitValue = "";

        if (isset($_REQUEST[$submitKey])) {
            $submitValue = $_REQUEST[$submitKey];
        }

        $form_name = $form->getName();

        if (strcmp($submitValue, $form_name) !== 0) {
            Debug::ErrorLog("STATUS_NOT_PROCESSED - _REQUEST[$submitKey] not equal to '$form_name' ");
            return;
        }

        if ($this->sessionEnabled) {
            $this->restoreSessionData($form);
        }

        Debug::ErrorLog("Loading _REQUEST data - _REQUEST[$submitKey] match form name '$form_name'");

        try {

            //validate values coming from user input
            $form->loadPostData($_REQUEST);
            $form->validate();

            $this->processImpl($form);

            $this->setStatus(IFormProcessor::STATUS_OK);

            if ($this->sessionEnabled) {
                $this->storeSessionData($form);
            }

        }
        catch (Exception $e) {

            $this->setMessage($e->getMessage());
            $this->status = IFormProcessor::STATUS_ERROR;
        }


    }

    protected function restoreSessionData(InputForm $form) : void
    {

        $form_name = $form->getName();
        Debug::ErrorLog("Restoring values from session - InputForm['$form_name']");

        try {

            $sessionData = new SessionData($form_name);

            foreach($sessionData->keys() as $inputName=>$inputValue) {
                if ($form->haveInput($inputName)) {
                    $form->getInput($inputName)->setValue($inputValue);
                }
            }

            $form->validate();

        }
        catch (Exception $e) {
            $form->clear();

            Debug::ErrorLog("Error restoring SessionData - Form:'$form_name' - ".$e->getMessage());
        }

    }

    protected function storeSessionData(InputForm $form) : void
    {

        $form_name = $form->getName();
        Debug::ErrorLog("Storing values to session - InputForm['$form_name']");

        $sessionData = new SessionData($form_name);
        $sessionData->removeAll();

        foreach ($form->inputNames() as $inputName) {
            $input = $form->getInput($inputName);
            $sessionData->set($inputName, $input->getValue());
        }

    }

    protected function processImpl(InputForm $form) : void
    {

        if ($form->haveErrors()) {

            $this->status = IFormProcessor::STATUS_ERROR;

            $error_inputs = array();
            foreach ($form->inputs() as $field_name => $field) {
                if ($field->haveError()) {
                    $error_inputs[] = $field->getName();
                }
            }
            Debug::ErrorLog("STATUS_ERROR - Form '{$form->getName()}' - error found in DataInput(s): ", $error_inputs);

            throw new Exception(tr("Please make input in all required fields"));

        }
        else {

            $this->status = IFormProcessor::STATUS_OK;

            Debug::ErrorLog("STATUS_OK - Form '{$form->getName()}' ");

        }
    }

}