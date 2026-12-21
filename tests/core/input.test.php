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

test("HTML fields: the paragraphs inside an element that is not allowed stay paragraphs, typed markup stays text", function () {
    include_once("utils/InputSanitizer.php");
    foreach (array("<div><p>One</p><p>Two</p></div>", "<table><tr><td><p>One</p><p>Two</p></td></tr></table>",
                   "<font face=x><p>One</p><p>Two</p></font>", "<!--StartFragment--><p class=MsoNormal>One<o:p></o:p></p><p>Two</p>") as $pasted) {
        assertSame(1, preg_match("#<p[^>]*>One</p><p>Two</p>#", Spark::SanitizeInput($pasted, true)), $pasted);
    }
    assertSame("<ul><li>One</li><li>Two</li></ul>", Spark::SanitizeInput("<ul><li>One</li><li>Two</li></ul>", true));
    //a typed "<script>" (the editor sends it escaped) is text, never markup
    assertSame("<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>", Spark::SanitizeInput("<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>", true));
    assertSame("<p>Цена&nbsp;10 € &amp; „кавички“</p>", Spark::SanitizeInput("<p>Цена&nbsp;10 € &amp; „кавички“</p>", true));
    //removed with their content: scripts, styles; attributes: events, script addresses, embeds from other hosts
    assertSame("<p>A<a>l</a></p>", Spark::SanitizeInput("<p onclick=\"x()\">A<script>alert(1)</script><style>p{}</style><a href=\"javascript:x\">l</a></p>", true));
    assertSame("<iframe></iframe><iframe src=\"https://www.youtube-nocookie.com/embed/1\" loading=\"lazy\" referrerpolicy=\"strict-origin-when-cross-origin\" title=\"YouTube\"></iframe>",
               Spark::SanitizeInput("<iframe src=\"https://evil.com/x\"></iframe><iframe src=\"https://www.youtube.com/embed/1\"></iframe>", true));
});

test("a YouTube player from the editor: the privacy-enhanced address, lazy, the referrer - its size and start kept", function () {
    $saved = Spark::SanitizeInput("<p>Видео:<iframe src=\"https://www.youtube.com/embed/aqz-KE-bpKQ?start=30\" width=\"560\" height=\"314\" allowfullscreen=\"allowfullscreen\"></iframe></p>", true);
    assertSame("<p>Видео:<iframe src=\"https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?start=30\" width=\"560\" height=\"314\" allowfullscreen=\"allowfullscreen\" loading=\"lazy\" referrerpolicy=\"strict-origin-when-cross-origin\" title=\"YouTube\"></iframe></p>", $saved);
    //saved again: the same
    assertSame($saved, Spark::SanitizeInput($saved, true));
});

test("the editor schema comes from the same allow list", function () {
    include_once("utils/InputSanitizer.php");
    $schema = InputSanitizer::EditorElements();
    foreach (array("p/div", "ul", "li", "h2", "blockquote", "strong/b", "a[href|title|target|rel]") as $part) {
        assertTrue(in_array($part, explode(",", $schema), true), "$part in $schema");
    }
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
    //the same check without a form (the store admin boards)
    $thrown = "";
    try { SingleScriptValidator::Check("Черен, Бял, Чeрвен"); } catch (Exception $e) { $thrown = $e->getMessage(); }
    assertTrue(str_contains($thrown, "'Чeрвен'"), "Check names the word: $thrown");
    SingleScriptValidator::Check("S, M, XL, Черен");
    //required: the empty value first
    $required = DataInputFactory::Create(InputType::TEXT, "name", "Name", 1);
    $required->setValidator(new SingleScriptValidator());
    $required->setValue("");
    $required->validate();
    assertTrue($required->haveError(), "a required name");
});
