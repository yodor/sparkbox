<?php
include_once("templates/TemplateContent.php");
include_once("components/Container.php");
include_once("components/TextComponent.php");
include_once("components/InlineScript.php");
include_once("dialogs/json/JSONFormDialog.php");
include_once("beans/DynamicPagesBean.php");
include_once("utils/DynamicPageRoles.php");
include_once("responders/json/ContactRequestFormResponder.php");

/**
 * The contacts page of a core site: the title, the text of the page marked 'Contacts page' (Content > Pages, the
 * place DynamicPageRoles::CONTACTS - the address, the phone, a map ...), the enquiry button - the dialog of
 * ContactRequestFormResponder (name, e-mail, phone, the enquiry; mailed to the site's DEFAULT_SERVICE_EMAIL with
 * Reply-To the visitor, nothing stored).
 * A site opts in with its own path file (main/path/contacts.php) - a core path file would run on the store sites too:
 *
 *   include_once("templates/modules/main/content/ContactPageContent.php");
 *   $config = ContactPageContent::Configure();
 *   $config->requireAuth = false;
 *
 * Path file settings (TemplateConfig data): button - the text of the enquiry button, default "Send an enquiry".
 * The title is the page's title (else "Contacts"); a stale address of the page (/pages/<id>/) is not redirected here -
 * the menu links /contacts/.
 *
 * Markup: section.ContactPage > h1.Caption, div.text (the page's HTML), a.ColorButton.ContactsButton
 */
class ContactPageContent extends TemplateContent
{
    protected string $pageTitle = "";

    public function initialize() : void
    {
        //the enquiry dialog: its template on the page, its JSON requests processed with the page
        new JSONFormDialog();
        new ContactRequestFormResponder();

        $text = "";
        $bean = new DynamicPagesBean();
        $query = $bean->roleQuery(array(DynamicPageRoles::CONTACTS), true, "item_title", "content");
        $query->stmt->limit(1);
        $query->exec();
        if ($row = $query->next()) {
            $this->pageTitle = (string)$row["item_title"];
            $text = (string)$row["content"];
        }
        $query->free();
        $this->config->title = ($this->pageTitle !== "") ? $this->pageTitle : tr("Contacts");

        $this->cmp = new Container(false);
        $this->cmp->setTagName("section");
        $this->cmp->setComponentClass("ContactPage");

        $caption = new TextComponent("", "Caption");
        $caption->setTagName("h1");
        $caption->setText($this->config->title);
        $this->cmp->items()->append($caption);

        if (trim($text) !== "") {
            $body = new TextComponent($text, "text");
            $body->setTagName("div");
            $this->cmp->items()->append($body);
        }

        $button = tr((string)($this->config->data["button"] ?? "Send an enquiry"));
        $enquiry = new TextComponent("", "ColorButton ContactsButton");
        $enquiry->setTagName("button");
        $enquiry->setAttribute("type", "button");
        $enquiry->setAttribute("onClick", "showContactRequest()");
        $enquiry->setText($button);
        $this->cmp->items()->append($enquiry);

        $title = Spark::ScriptValue($button);
        $script = new InlineScript();
        $script->setCode(<<<JS
function showContactRequest()
{
    let dialog = new JSONFormDialog();
    dialog.setResponder("ContactRequestFormResponder");
    dialog.setTitle($title);
    dialog.show();
}
JS);
        $this->cmp->items()->append($script);
    }

    public function component() : Component
    {
        return $this->cmp;
    }

    protected function getContentTitle() : string
    {
        return ($this->pageTitle !== "") ? $this->pageTitle : tr("Contacts");
    }
}
