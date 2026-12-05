<?php
include_once("templates/TemplateContent.php");
include_once("components/TextComponent.php");

/**
 * Test content: its name 'Titles' (getContentTitle - a default); ?mode=code sets the title and the description in
 * code (SparkPage::setTitle / setMetaDescription in initialize - they win over everything)
 */
class RouteTitleContent extends TemplateContent
{
    public function initialize() : void
    {
        $this->cmp = new TextComponent("titles content");
        if (($_GET["mode"] ?? "") === "code") {
            SparkPage::Instance()?->setTitle("Coded Title");
            SparkPage::Instance()?->setMetaDescription("Coded description");
        }
    }

    protected function getContentTitle() : string
    {
        return "Titles";
    }
}
