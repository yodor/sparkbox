<?php
/**
 * Input normalisation (Spark::SanitizeInput, used by InputProcessor::loadPostData) and output escaping
 * (Component::setText)
 */
include_once("components/Component.php");

test("ordinary text is kept as typed - no SQL word filtering", function () {
    foreach (array("Where the Crawdads Sing", "Order by phone after 18:00 -- thanks", "Тайната на Union Square",
                 "Select Poems 1950-1960", "Колекция 0x1F", "x < 5 and y > 3", "Tom & Jerry \"special\"") as $text) {
        assertSame($text, Spark::SanitizeInput($text));
    }
});

test("plain fields lose tags, HTML fields keep allowed tags only", function () {
    //strip_tags keeps the text between tags - harmless as text
    assertSame("Helloalert(1)", Spark::SanitizeInput("<b>Hello</b><script>alert(1)</script>"));
    $html = Spark::SanitizeInput("<p>Hello <b>world</b></p><script>alert(1)</script>", true);
    assertTrue(str_contains($html, "<b>world</b>"), $html);
    assertTrue(!str_contains($html, "<script"), $html);
});

test("Component::setText escapes, setContents keeps HTML", function () {
    $cmp = new Component(false);
    $cmp->setText("<img src=x onerror=alert(1)> & \"q\"");
    assertSame("&lt;img src=x onerror=alert(1)&gt; &amp; &quot;q&quot;", $cmp->getContents());
    $cmp->setContents("<b>bold</b>");
    assertSame("<b>bold</b>", $cmp->getContents());
});

test("SingleScriptValidator: a word mixing Latin and Cyrillic letters is refused, the word named", function () {
    include_once("input/DataInputFactory.php");
    include_once("input/validators/SingleScriptValidator.php");
    $check = function (string $value) : string {
        $input = DataInputFactory::Create(InputType::TEXT, "name", "Name", 0);
        $input->setValidator(new SingleScriptValidator());
        $input->setValue($value);
        $input->validate();
        return $input->haveError() ? $input->getError() : "";
    };
    foreach (array("Скутери", "LED-лампа", "iPhone 15 Про", "Книга за C++", "Viki Lux AC/DC") as $fine) {
        assertSame("", $check($fine), $fine);
    }
    assertTrue(str_contains($check("Ckутeри"), "'Ckутeри'"), "a mixed word");
    assertTrue(str_contains($check("Апарат WSЕ 250"), "'WSЕ'"), "the Cyrillic Е in a Latin word");
    //required: the empty value first
    $required = DataInputFactory::Create(InputType::TEXT, "name", "Name", 1);
    $required->setValidator(new SingleScriptValidator());
    $required->setValue("");
    $required->validate();
    assertTrue($required->haveError(), "a required name");
});
