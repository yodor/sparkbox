<?php
include_once("components/InlineScript.php");

class SessionAlertScript extends InlineScript implements IPageComponent
{

    public function __construct()
    {
        parent::__construct();

        $this->enableOnPageLoad();

        $alert = Session::GetAlert();
        Session::ClearAlert();

        if ($alert) {
            $alert = Spark::ScriptValue($alert);
            $this->setCode("showAlert($alert)");
        }
        else {
            $this->setRenderEnabled(false);
        }

    }

}