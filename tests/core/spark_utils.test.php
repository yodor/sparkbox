<?php
/**
 * The shared functions of Spark:: - hashing (Hash, CryptoHash), tokens, base64url, plain text of HTML, escaping
 */

test("Spark::Hash: xxh3 by default, another algorithm by name, a length", function () {
    assertSame(hash("xxh3", "abc"), Spark::Hash("abc"));
    assertSame(16, strlen(Spark::Hash("abc")));
    assertSame(substr(hash("xxh3", "abc"), 0, 12), Spark::Hash("abc", "xxh3", 12));
    assertSame(hash("sha256", "abc"), Spark::Hash("abc", "sha256"));
});

test("Spark::CryptoHash: the crypto algorithm of the framework", function () {
    assertSame(hash(Spark::CRYPTO_ALGORITHM, "token"), Spark::CryptoHash("token"));
    assertSame(substr(hash(Spark::CRYPTO_ALGORITHM, "token"), 0, 16), Spark::CryptoHash("token", 16));
    assertTrue(Spark::CryptoHash("a") !== Spark::CryptoHash("b"));
});

test("Spark::Base64URLEncode / Decode: no '+', '/', '='; strict refuses other characters", function () {
    $data = "\xff\xfe\xfd binary ? / +";
    $encoded = Spark::Base64URLEncode($data);
    assertSame(0, preg_match("#[+/=]#", $encoded), $encoded);
    assertSame($data, Spark::Base64URLDecode($encoded, true));
    assertSame(false, Spark::Base64URLDecode("**", true));
});

test("Spark::PlainText: paragraphs and list items keep a space, scripts out, entities as characters", function () {
    assertSame("Първи абзац Втори Бук & „х“ Едно Две",
        Spark::PlainText("<p>Първи&nbsp;абзац</p><p>Втори <b>Б</b>ук &amp; „х“</p><script>x()</script><STYLE>p{}</STYLE><ul><li>Едно</li><li>Две</li></ul>"));
    assertSame("ред 1 ред 2", Spark::PlainText("ред 1<br>\r\n\tред 2"));
    assertSame("", Spark::PlainText("<p></p>"));
});

test("Spark::MetaDescription: plain text cut at a space", function () {
    assertSame("Първи абзац", Spark::MetaDescription("<p>Първи абзац</p><p>Втори абзац</p>", 15));
});

test("Spark::AttributeValue: an entity kept by default, escaped again with doubleEncode", function () {
    assertSame("a &amp; b &lt;", Spark::AttributeValue("a &amp; b <"));
    assertSame("a &amp;amp; b", Spark::AttributeValue("a &amp; b", true));
});

test("Spark::ScriptValue: a JavaScript literal no text can break out of - script end, quotes, &; letters and '/' kept", function () {
    assertSame('"\u003C/script\u003E\u003Cb\u003E \u0022a\u0027 \u0026 Книги/Подаръци"', Spark::ScriptValue("</script><b> \"a' & Книги/Подаръци"));
    assertSame('{"name":"Form","n":3,"on":true,"none":null}', Spark::ScriptValue(["name" => "Form", "n" => 3, "on" => true, "none" => null]));
    $thrown = false;
    try { Spark::ScriptValue("\xB1\x31"); } catch (JsonException $e) { $thrown = true; }
    assertSame(true, $thrown, "broken UTF-8 throws");
});

test("Spark::Slugify: by the rules of the language - Bulgarian streamlined, other alphabets by ICU, the site's language by default", function () {
    $locale = Spark::Get(Config::DEFAULT_LOCALE);
    try {
        Spark::Set(Config::DEFAULT_LOCALE, "bg-bg");
        assertSame("bg", Spark::LocaleLanguage(), "the site's language");
        assertSame("obshti-uslovia", Spark::Slugify("Общи условия"), "щ sht, ия at the end ia");
        assertSame("gradat-pod-maglata", Spark::Slugify("Градът под мъглата"), "ъ a");
        assertSame("lisitsata-koyato-broeshe-oblatsi", Spark::Slugify("Лисицата, която броеше облаци"), "ц ts, я ya, punctuation out");
        assertSame("tsvete-yuzhna-yabalka-yordan", Spark::Slugify("Цвете ЮЖНА Ябълка Йордан"), "upper case, ю yu, ж zh, й y");
        assertSame("istoria-na-bulgaria", Spark::Slugify("История на България"), "the law's exception");
        assertSame("iphone-15-pro", Spark::Slugify("iPhone 15 Про"), "Latin, digits");
        assertSame("cafe-muller", Spark::Slugify("Café Müller"), "accents");
        assertSame("hey", Spark::Slugify("  --Хей!!  "), "no dashes at the ends");
        //another language
        assertSame("shchi-i-kasha", Spark::Slugify("Щи и каша", "ru"), "Russian: щ shch");
        assertSame("lviv", Spark::Slugify("Львів", "uk"), "Ukrainian");
        assertSame("athina", Spark::Slugify("Αθήνα", "el"), "Greek");
        Spark::Set(Config::DEFAULT_LOCALE, "ru-ru");
        assertSame("shchi", Spark::Slugify("Щи"), "the site's language: Russian");
        Spark::Set(Config::DEFAULT_LOCALE, "en-us");
        assertSame("cafe", Spark::Slugify("Café"), "no rules of its own: ICU");
    }
    finally {
        Spark::Set(Config::DEFAULT_LOCALE, $locale);
    }
});
