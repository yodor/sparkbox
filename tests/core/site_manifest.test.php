<?php
/**
 * The site manifest (deploy/SiteManifest.php): the literal values of the settings, reading the settings and the calls
 * of a site's files (comments and secrets left out), the PHP file written and read back, the checks on loading -
 * and tools/deploy.php --adopt on a site folder made here.
 */
include_once("deploy/SiteManifest.php");

/**
 * A folder with the given files: path => content
 */
function manifestSite(array $files) : string
{
    $root = sys_get_temp_dir() . "/spark-manifest-" . getmypid() . "-" . bin2hex(random_bytes(4));
    register_shutdown_function(fn() => exec("rm -rf " . escapeshellarg($root)));
    foreach ($files as $path => $content) {
        @mkdir(dirname("$root/$path"), 0755, true);
        file_put_contents("$root/$path", $content);
    }
    return $root;
}

test("manifest: literal values - strings, numbers, booleans, null; anything else is not read", function () {
    assertSame("a\"b", SiteManifest::Literal('"a\"b"', $ok));
    assertTrue($ok);
    assertSame("it's", SiteManifest::Literal("'it\\'s'", $ok));
    assertSame(465, SiteManifest::Literal("465", $ok));
    assertSame(-1.5, SiteManifest::Literal("-1.5", $ok));
    assertSame(false, SiteManifest::Literal("FALSE", $ok));
    assertSame(null, SiteManifest::Literal("null", $ok));
    assertTrue($ok);
    SiteManifest::Literal('"x$y"', $ok);
    assertSame(false, $ok, "a string with a variable");
    SiteManifest::Literal("PHP_INT_MAX", $ok);
    assertSame(false, $ok, "a constant");
    SiteManifest::Literal('__DIR__ . "/x"', $ok);
    assertSame(false, $ok, "an expression");
});

test("manifest: the settings and the calls of a file - comments left out, expressions noted", function () {
    $root = manifestSite(array(
        "config/settings.php" => "<?php\ninclude_once(\"config.php\");\nSpark::Set(Config::SITE_TITLE, \"My Site\"); //the title\n"
            . "//Spark::Set(Config::THEME, \"dark\");\n/* Spark::Set(Config::PAGE_CACHE_TTL, 1); */\n"
            . "Spark::Set(Config::PHPMAILER_SMTP_PORT, 465);\nSpark::Set(Config::CACHE_PATH, __DIR__ . \"/cache\");\n",
        "config/include.php" => "<?php\n//Features::Enable(\"old\");\nFeatures::Enable(\"shop\", 'fast_order');\n",
    ));
    $unread = array();
    $settings = SiteManifest::ReadSettings("$root/config/settings.php", $unread);
    assertSame(array("Config::SITE_TITLE" => "My Site", "Config::PHPMAILER_SMTP_PORT" => 465), $settings);
    assertSame(1, count($unread));
    assertTrue(str_contains($unread[0], "Config::CACHE_PATH"), "the expression is noted");
    assertSame(array("shop", "fast_order"), SiteManifest::ReadCallArguments("$root/config/include.php", "Features::Enable"));
    assertSame(array(), SiteManifest::ReadCallArguments("$root/config/none.php", "Features::Enable"), "a missing file: none");
});

test("manifest: the PHP file is read back the same", function () {
    $manifest = new SiteManifest();
    $manifest->face = "store";
    $manifest->title = "Книги \"и\" $ неща";
    $manifest->host = "example.com";
    $manifest->locale = "bg-bg";
    $manifest->features = array("shop");
    $manifest->catalog = array("disabled" => array("brands"));
    $manifest->routes = array("news");
    $manifest->settings = array("PAGE_CACHE_TTL" => 7200, "PHPMAILER_ENABLED" => false, "StoreConfig::ORDER_EMAIL" => "o@example.com");
    $root = manifestSite(array(SiteManifest::FILE => $manifest->toPHP("the test")));
    $loaded = SiteManifest::Load("$root/" . SiteManifest::FILE);
    assertSame($manifest->toArray(), $loaded->toArray());
    assertSame("bg", $loaded->language());
});

test("manifest: loading checks the version, the entries, the names and the secrets", function () {
    $base = array("version" => 1, "face" => "core", "title" => "T", "locale" => "en-us");
    assertSame("T", SiteManifest::FromArray($base)->title);
    assertThrows(fn() => SiteManifest::FromArray(array("version" => 2) + $base), "version");
    assertThrows(fn() => SiteManifest::FromArray($base + array("tokens" => array())), "unknown manifest entries: tokens");
    assertThrows(fn() => SiteManifest::FromArray(array("title" => " ") + $base), "title");
    assertThrows(fn() => SiteManifest::FromArray(array("locale" => "bg") + $base), "locale");
    assertThrows(fn() => SiteManifest::FromArray(array("face" => "Store!") + $base), "face");
    assertThrows(fn() => SiteManifest::FromArray($base + array("features" => array("Shop"))), "feature");
    assertThrows(fn() => SiteManifest::FromArray($base + array("settings" => array("PHPMAILER_SMTP_PASSWORD" => "x"))), "secret");
    assertThrows(fn() => SiteManifest::FromArray($base + array("settings" => array("StoreConfig::API_TOKEN" => "x"))), "secret");
    assertThrows(fn() => SiteManifest::FromArray($base + array("settings" => array("lower" => 1))), "setting");
    assertThrows(fn() => SiteManifest::FromArray($base + array("settings" => array("LIST" => array(1)))), "single value");
});

test("manifest: deploy --adopt reads a core site, keeps the secrets out, writes only with --write", function () {
    $root = manifestSite(array(
        "config/settings.php" => "<?php\nSpark::Set(Config::SITE_TITLE, \"Adopted\");\nSpark::Set(Config::DEFAULT_LOCALE, \"BG-BG\");\n"
            . "Spark::Set(Config::PHPMAILER_SMTP_PASSWORD, \"hunter2\");\nSpark::Set(Config::PAGE_CACHE_ENABLED, false);\n",
        "config/routes.php" => "<?php\nModule::AddRoute(\"admin\");\nModule::AddRoute(\"news\");\n",
        "robots.txt" => "User-agent: *\nSitemap: https://Example.org/sitemap.xml\n",
    ));
    $tool = escapeshellarg(dirname(__DIR__, 2) . "/tools/deploy.php");
    $run = fn(string $more) => (string)shell_exec(PHP_BINARY . " $tool --adopt --folder=" . escapeshellarg($root) . " $more 2>&1");

    $shown = $run("");
    assertTrue(str_contains($shown, "\"title\"    => \"Adopted\""), $shown);
    assertTrue(str_contains($shown, "\"locale\"   => \"bg-bg\""), "the locale in lower case");
    assertTrue(str_contains($shown, "\"host\"     => \"example.org\""), "the host from robots.txt");
    assertTrue(!str_contains($shown, "hunter2"), "the secret is not shown");
    assertTrue(str_contains($shown, "PHPMAILER_SMTP_PASSWORD - a secret"), "the secret is noted");
    assertTrue(!is_file("$root/" . SiteManifest::FILE), "a dry run writes nothing");

    $run("--write");
    $manifest = SiteManifest::Load("$root/" . SiteManifest::FILE);
    assertSame("core", $manifest->face);
    assertSame(array("admin", "news"), $manifest->routes);
    assertSame(array("PAGE_CACHE_ENABLED" => false), $manifest->settings);
    assertTrue(str_contains($run("--write"), "exists - --force"), "an existing manifest is kept without --force");
});
