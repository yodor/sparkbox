<?php
include_once("utils/language.php");
include_once("input/validators/IInputValidator.php");

class EmailValidator implements IInputValidator
{
    protected bool $domain_check_enabled = TRUE;

    /**
     * @param bool|null $domain_check_enabled null uses Config::EMAIL_DOMAIN_CHECK
     */
    public function __construct(?bool $domain_check_enabled = null)
    {
        $this->domain_check_enabled = $domain_check_enabled ?? Spark::GetBoolean(Config::EMAIL_DOMAIN_CHECK);
    }

    public function validate(DataInput $input) : void
    {

        $value = trim($input->getValue());

        if (strlen($value) == 0) throw new Exception(tr("Input value"));

        if (filter_var($value, FILTER_VALIDATE_EMAIL) === FALSE) {
            throw new Exception(tr("Incorrect email syntax"));
        }

        if ($this->domain_check_enabled) {

            list($username, $domain) = explode('@', $value);

            if (!$this->checkMX($domain)) throw new Exception(tr("Unrecognized email domain"));

        }

    }

    //checkdnsrr and getmxrr are really very slow on the current server use this
    protected function checkMX($domain) : bool
    {

        return checkdnsrr($domain . ".", "MX");

    }

}