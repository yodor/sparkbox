<?php
include_once("forms/PhotoForm.php");

/**
 * A banner: a photo of a gallery with the address it opens (the banners of the categories and the sections)
 */
class BannerForm extends PhotoForm
{
    public function __construct()
    {
        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT, "link", "Link", 0);
        $this->addInput($field);
    }
}
