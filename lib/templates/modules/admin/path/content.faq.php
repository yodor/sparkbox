<?php
include_once("beans/FAQItemsBean.php");
include_once("forms/FAQItemInputForm.php");
include_once("templates/content/BeanEditor.php");
include_once("templates/content/BeanList.php");
include_once("objects/events/TemplateEvent.php");

if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(FAQItemsBean::class, FAQItemInputForm::class);
}
else {
    $bean = new FAQItemsBean();
    $query = $bean->query("fi.fID", "fs.section_name", "fi.question", "fi.answer");
    $query->stmt->from()->append(" fi ")->leftJoin("faq_sections fs")->on("fs.fqsID = fi.fqsID");

    $config = BeanList::Configure(FAQItemsBean::class);
    $config->title = tr("FAQ");
    $config->iterator = $query;
    $config->listFields = array("section_name" => "Section", "question" => "Question", "answer" => "Answer");
    $config->clearNavigation = true;

    $config->observer = function (TemplateEvent $event) {
        if (!$event->isEvent(TemplateEvent::CONTENT_INITIALIZED)) return;
        $content = $event->getSource();
        if (!($content instanceof BeanList)) throw new Exception("Incorrect event source - expecting BeanList");
        $content->enableSelection();
    };
}
