<?php
include_once("beans/FooterMenuItemsBean.php");
include_once("forms/MenuItemForm.php");
include_once("templates/content/BeanEditor.php");
include_once("objects/events/TemplateEvent.php");
include_once("templates/content/BeanTree.php");

//the footer menu - a tree like the main menu (content.menus.php), in its own table
if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(FooterMenuItemsBean::class, "");
    $config->title = tr("Footer Menu Item");
    $config->observer = function (TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_SETUP)) return;
        $content = $event->getSource();
        if (!($content instanceof BeanEditor)) throw new Exception("Incorrect event source - expecting BeanEditor");
        $bean = $content->getBean();
        if (!($bean instanceof NestedSetBean)) throw new Exception("FooterMenuItemsBean expected");
        $content->setForm(new MenuItemForm($bean));
    };
}
else {
    $config = BeanTree::Configure(FooterMenuItemsBean::class);
    $config->title = tr("Footer Menu");
    $config->listFields = array("menu_title" => "Menu Title");
    $config->clearNavigation = true;
}
