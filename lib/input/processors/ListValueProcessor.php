<?php
include_once("input/processors/InputProcessor.php");

/**
 * A list of values (the checkboxes of a CheckField with an iterator - posted as name[]) stored in one column as
 * 'a;b;c' - the page places (DynamicPagesBean 'roles'). Only the '$allowed' values are kept (all when empty).
 */
class ListValueProcessor extends InputProcessor
{
    const string SEPARATOR = ";";

    /**
     * @var array<string>
     */
    protected array $allowed = array();

    /**
     * @param DataInput $input
     * @param array<string> $allowed the values that can be stored (empty: any)
     */
    public function __construct(DataInput $input, array $allowed = array())
    {
        parent::__construct($input);
        $this->allowed = $allowed;
    }

    /**
     * The values of '$value' (an array or 'a;b') - trimmed, allowed, each once
     * @return array<string>
     */
    public function values(mixed $value) : array
    {
        $list = is_array($value) ? $value : Spark::Split((string)$value, ListValueProcessor::SEPARATOR);
        $result = array();
        foreach ($list as $item) {
            $item = trim((string)$item);
            if ($item === "" || in_array($item, $result, true)) continue;
            if (count($this->allowed) > 0 && !in_array($item, $this->allowed, true)) continue;
            $result[] = $item;
        }
        return $result;
    }

    public function loadBeanData(int $editID, DBTableBean $bean, array $data) : void
    {
        $name = $this->input->getName();
        if (!array_key_exists($name, $data)) return;
        $this->input->setValue($this->values($data[$name]));
    }

    /**
     * No box checked posts nothing: an empty list
     */
    public function loadPostData(array $data) : void
    {
        $value = $data[$this->input->getName()] ?? array();
        $this->input->setValue($this->values(Spark::SanitizeInput(is_array($value) ? $value : (string)$value)));
    }

    public function transactValue(IValueTransactor $transactor) : void
    {
        if ($this->skip_transaction) return;
        $transactor->appendValue($this->transact_column, implode(ListValueProcessor::SEPARATOR, $this->values($this->input->getValue())));
    }
}
