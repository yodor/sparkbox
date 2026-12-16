<?php
include_once("forms/InputForm.php");
include_once("input/DataInputFactory.php");

/**
 * A photo of a gallery: its caption and the photo (the banners have a link too - BannerForm)
 */
class PhotoForm extends InputForm
{

    public function __construct()
    {
        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT, "caption", "Caption", 0);
        $field->enableTranslator(true);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::SESSION_IMAGE, "photo", "Photo", 1);
        $this->addInput($field);

    }

}