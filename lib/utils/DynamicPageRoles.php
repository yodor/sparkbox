<?php

/**
 * The places of the site a dynamic page can take (DynamicPagesBean 'roles') - the pages the code looks for by name:
 * the terms of the cookies notice, the registration and the checkout (core 'terms'), the pages of the store's page
 * footer (store 'footer_page' - sparkstore.php) ... A layer, a feature or a site registers its own (in its boot or
 * site init); the page editor shows them as checkboxes with their description.
 *
 *   DynamicPageRoles::Register("returns", "Returns policy", "Linked from the order confirmation mail");
 *   DynamicPageURL::Role("returns")                 //the address of the newest visible page with the place
 *   (new DynamicPagesBean())->roleQuery("returns")  //its pages
 *
 * A place has a meaning only when code reads it - the admin's own grouping of pages is the page group (page_group).
 */
final class DynamicPageRoles
{
    /**
     * The terms and conditions page
     */
    const string TERMS = "terms";

    /**
     * The text of the contacts page (ContactPageContent - a core site's /contacts/)
     */
    const string CONTACTS = "contacts";

    /**
     * id => array(title, description) - the texts in English, translated where they are shown (tr)
     * @var array<string, array{0: string, 1: string}>
     */
    protected static array $roles = array(
        DynamicPageRoles::TERMS => array("Terms and conditions", "Linked from the cookies notice, the registration and the checkout"),
        DynamicPageRoles::CONTACTS => array("Contacts page", "Its text is shown on the contacts page, above the enquiry button"),
    );

    private function __construct()
    {
    }

    /**
     * Register the place '$id' (lowercase letters, digits, '_') - again: its texts are replaced
     * @throws Exception
     */
    public static function Register(string $id, string $title, string $description = "") : void
    {
        if (!preg_match("/^[a-z][a-z0-9_]{0,31}$/", $id)) throw new Exception("Page place: lowercase letters, digits and '_' - '$id'");
        DynamicPageRoles::$roles[$id] = array($title, $description);
    }

    /**
     * The registered places: id => array(title, description)
     * @return array<string, array{0: string, 1: string}>
     */
    public static function All() : array
    {
        return DynamicPageRoles::$roles;
    }

    public static function Known(string $id) : bool
    {
        return isset(DynamicPageRoles::$roles[$id]);
    }

    /**
     * The places of a stored value ('terms;footer_page') - the registered ones and the unknown ones alike, each once
     * @return array<string>
     */
    public static function Parse(string $value) : array
    {
        $result = array();
        foreach (Spark::Split($value, ";") as $part) {
            $part = trim($part);
            if (preg_match("/^[a-z][a-z0-9_]{0,31}$/", $part) && !in_array($part, $result, true)) $result[] = $part;
        }
        return $result;
    }
}
