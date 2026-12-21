<?php
include_once("forms/InputForm.php");
include_once("iterators/ArrayDataIterator.php");
include_once("input/processors/ListValueProcessor.php");
include_once("input/renderers/CheckField.php");
include_once("utils/DynamicPageRoles.php");
include_once("forms/SEOInputGroup.php");
include_once("input/validators/SingleScriptValidator.php");

/**
 * A dynamic page (Content > Pages): title, text, the places of the site it takes (the registered DynamicPageRoles -
 * checkboxes with their description), its group (the side menu of the pages of one group), its CSS classes, date,
 * visibility, photo
 */
class DynamicPageForm extends InputForm
{
    public function __construct()
    {
        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT,"item_title", "Title", 1);
        $field->setValidator(new SingleScriptValidator());
        $field->enableTranslator(true);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::MCE_TEXTAREA, "content", "Content", 1);
        $field->enableTranslator(true);
        $this->addInput($field);

        //the places of the site: one checkbox each, the description as its tooltip
        $field = DataInputFactory::Create(InputType::CHECKBOX, "roles", "Place on the site", 0);
        $roles = array();
        foreach (DynamicPageRoles::All() as $id => [$title, $description]) {
            $roles[$id] = tr($title) . (($description !== "") ? " - " . tr($description) : "");
        }
        $renderer = $field->getRenderer();
        if ($renderer instanceof CheckField) {
            $renderer->setIterator(new ArrayDataIterator($roles));
            $renderer->getItemRenderer()->setValueKey(ArrayDataIterator::KEY_ID);
            $renderer->getItemRenderer()->setLabelKey(ArrayDataIterator::KEY_VALUE);
        }
        new ListValueProcessor($field, array_keys($roles));
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::TEXT, "page_group", "Group (the pages of one group link each other)", 0);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::TEXT, "css_class", "CSS classes (separated by spaces)", 0);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::DATE,"item_date", "Date", 0);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::CHECKBOX, "visible", "Visible", 0);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::SESSION_IMAGE, "photo", "Photo", 0);
        $this->addInput($field);

        //the title and the description of the page for search engines - first, before the menu item's and the page's own
        SEOInputGroup::AddTo($this);
    }
}
