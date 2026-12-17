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

test("manifest blocks: the managed lines into one block where the first was - comments kept, secrets and others left", function () {
    $source = "<?php\ninclude_once(\"config.php\");\n\nSpark::Set(Config::SITE_TITLE, \"Old\");\n\n"
        . "//the mail frame\nSpark::Set(Config::MAIL_ACCENT_COLOR, \"#111111\"); //the site colour\n"
        . "//Spark::Set(Config::THEME, \"dark\");\nSpark::Set(Config::PHPMAILER_SMTP_PASSWORD, \"secret\");\n"
        . "Spark::Set(Config::CACHE_PATH, __DIR__ . \"/cache\");\n";
    $lines = SiteManifest::SettingLines("Config", array("SITE_TITLE" => "New", "MAIL_ACCENT_COLOR" => "#222222"));
    $managed = fn(string $line) => SiteManifest::IsSettingLine($line, "Config");
    $written = SiteManifest::WriteBlock($source, $lines, $managed);
    $expected = "<?php\ninclude_once(\"config.php\");\n\n" . SiteManifest::BLOCK_BEGIN
        . " - from config/manifest.php: change the manifest, then deploy.php --update --write\n"
        . "Spark::Set(Config::SITE_TITLE, \"New\");\n//the mail frame\nSpark::Set(Config::MAIL_ACCENT_COLOR, \"#222222\"); //the site colour\n"
        . SiteManifest::BLOCK_END . "\n\n//Spark::Set(Config::THEME, \"dark\");\nSpark::Set(Config::PHPMAILER_SMTP_PASSWORD, \"secret\");\n"
        . "Spark::Set(Config::CACHE_PATH, __DIR__ . \"/cache\");\n";
    assertSame($expected, $written);
    assertSame($written, SiteManifest::WriteBlock($written, $lines, $managed), "a second write changes nothing");

    //the block replaced: the new values, the comments of its lines kept
    $lines = SiteManifest::SettingLines("Config", array("SITE_TITLE" => "Newer", "MAIL_ACCENT_COLOR" => "#333333", "THEME" => "light"));
    $again = SiteManifest::WriteBlock($written, $lines, $managed);
    assertTrue(str_contains($again, "//the mail frame\nSpark::Set(Config::MAIL_ACCENT_COLOR, \"#333333\"); //the site colour\nSpark::Set(Config::THEME, \"light\");"), $again);
    assertTrue(str_contains($again, "Spark::Set(Config::PHPMAILER_SMTP_PASSWORD, \"secret\");"), "the secret stays");

    //a file without managed lines: the block at its end; a new file
    assertSame("<?php\n//x\n\n" . SiteManifest::BLOCK_BEGIN . " - from config/manifest.php: change the manifest, then deploy.php --update --write\n"
        . "Module::AddRoute(\"news\");\n" . SiteManifest::BLOCK_END . "\n",
        SiteManifest::WriteBlock("<?php\n//x\n", array("Module::AddRoute(\"news\");"), fn($l) => str_starts_with($l, "Module::AddRoute(")));
    assertTrue(str_starts_with(SiteManifest::WriteBlock("", array("x();"), fn($l) => false), "<?php\n"), "a new file");
});

test("manifest: a new core site from a manifest, --check, a change by hand found, --update --write", function () {
    $base = sys_get_temp_dir() . "/spark-manifest-site-" . getmypid() . "-" . bin2hex(random_bytes(4));
    register_shutdown_function(fn() => exec("rm -rf " . escapeshellarg($base)));
    mkdir($base);
    $manifest = new SiteManifest();
    $manifest->face = "core";
    $manifest->title = "Manifest Site";
    $manifest->host = "manifest.example.org";
    $manifest->locale = "bg-bg";
    $manifest->settings = array("PAGE_CACHE_TTL" => 600, "DEFAULT_SERVICE_NAME" => "Сайт");
    file_put_contents("$base/site.manifest.php", $manifest->toPHP("the test"));

    $tool = PHP_BINARY . " " . escapeshellarg(dirname(__DIR__, 2) . "/tools/deploy.php");
    $run = function (string $arguments) use ($tool) : array {
        exec("$tool $arguments 2>&1", $output, $code);
        return array($code, implode("\n", $output));
    };
    $site = "$base/site";
    [$code, $output] = $run("--manifest=" . escapeshellarg("$base/site.manifest.php") . " --folder=" . escapeshellarg($site));
    assertSame(0, $code, $output);
    $settings = (string)file_get_contents("$site/config/settings.php");
    foreach (array("Spark::Set(Config::SITE_TITLE, \"Manifest Site\");", "Spark::Set(Config::DEFAULT_LOCALE, \"bg-bg\");",
                   "Spark::Set(Config::PAGE_CACHE_TTL, 600);", "Spark::Set(Config::DB_ENABLED, false);", SiteManifest::BLOCK_BEGIN) as $line) {
        assertTrue(str_contains($settings, $line), "$line in\n$settings");
    }
    assertTrue(str_contains((string)file_get_contents("$site/robots.txt"), "Sitemap: https://manifest.example.org/sitemap.xml"), "the host");
    $kept = SiteManifest::Load("$site/" . SiteManifest::FILE);
    assertSame("Manifest Site", $kept->title);
    assertSame(false, $kept->settings["DB_ENABLED"], "the defaults are kept with the manifest");

    [$code, $output] = $run("--check --folder=" . escapeshellarg($site));
    assertSame(0, $code, $output);
    assertTrue(str_contains($output, "The files agree with the manifest."), $output);

    //a change by hand: --check names it and fails, --update --write puts the manifest back
    file_put_contents("$site/config/settings.php", str_replace("PAGE_CACHE_TTL, 600", "PAGE_CACHE_TTL, 30", $settings));
    [$code, $output] = $run("--check --folder=" . escapeshellarg($site));
    assertSame(1, $code, $output);
    assertTrue(str_contains($output, "setting PAGE_CACHE_TTL: the files 30, the manifest 600"), $output);
    [$code, $output] = $run("--update --write --folder=" . escapeshellarg($site));
    assertSame(0, $code, $output);
    [$code, $output] = $run("--check --folder=" . escapeshellarg($site));
    assertSame(0, $code, $output);

    //refused: the description twice, another face, an unknown setting
    [$code, $output] = $run("--manifest=" . escapeshellarg("$base/site.manifest.php") . " --title=X --folder=" . escapeshellarg("$base/two"));
    assertTrue($code !== 0 && str_contains($output, "--title: in the manifest"), $output);
    $manifest->face = "store";
    file_put_contents("$base/store.manifest.php", $manifest->toPHP("the test"));
    [$code, $output] = $run("--manifest=" . escapeshellarg("$base/store.manifest.php") . " --folder=" . escapeshellarg("$base/three"));
    assertTrue($code !== 0 && str_contains($output, "sparkstore/tools/deploy.php builds it"), $output);
    $manifest->face = "core";
    $manifest->settings = array("NO_SUCH_SETTING" => 1);
    file_put_contents("$base/typo.manifest.php", $manifest->toPHP("the test"));
    [$code, $output] = $run("--manifest=" . escapeshellarg("$base/typo.manifest.php") . " --folder=" . escapeshellarg("$base/four"));
    assertTrue($code !== 0 && str_contains($output, "unknown settings in the manifest: NO_SUCH_SETTING"), $output);
    assertTrue(!file_exists("$base/four") && !file_exists("$base/three"), "a refused manifest leaves no folder");
});

test("manifest seed: the format is checked - pages, menu, categories, config", function () {
    $base = array("version" => 1, "face" => "core", "title" => "T", "locale" => "en-us");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("products" => array()))), "pages, menu, categories, config");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("pages" => array(array("title" => "A"))))), "a file or a content");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("pages" => array(array("title" => "A", "file" => "../x.html"))))), "next to the manifest");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("menu" => array(array("title" => "A"))))), "a title and a link");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("config" => array("seo" => array("x" => array()))))), "a single value");
    assertThrows(fn() => SiteManifest::FromArray($base + array("seed" => array("config" => array("store_config" => array("uncr_otp_pass" => "x"))))), "is a secret");
    assertSame(array(array("Книги", array()), array("Романи", array("Книги")), array("Поезия", array("Книги")), array("Подаръци", array())),
        SiteManifest::CategoryList(array("Книги" => array("Романи", "Поезия"), "Подаръци")));
});

test("manifest seed: --seed writes pages, menu (page: links), config once - a second run keeps what is there", function () {
    $config = TestConfig();
    $tag = "seed" . bin2hex(random_bytes(4));
    $root = manifestSite(array(
        "config/dbconfig.php" => "<?php\n\$prop = new DBConfig();\n\$prop->driverClass = \"PDO\";\n"
            . "\$prop->database = " . var_export($config["db_name"], true) . ";\n\$prop->user = " . var_export($config["db_user"], true) . ";\n"
            . "\$prop->pass = " . var_export($config["db_pass"], true) . ";\n\$prop->host = " . var_export($config["db_host"], true) . ";\n"
            . "\$prop->port = " . var_export((string)$config["db_port"], true) . ";\nDBManager::Add(\$prop);\n",
        "config/seed/about.html" => "<p>One</p><p>Two</p>",
    ));
    $manifest = new SiteManifest();
    $manifest->title = "Seed Site";
    $manifest->seed = array(
        "pages" => array(array("title" => "About $tag", "file" => "seed/about.html", "group" => $tag, "css" => "about_page"),
                         array("title" => "Terms $tag", "content" => "<p>Terms</p>", "roles" => array("terms"), "group" => $tag)),
        "menu" => array(array("title" => "Home", "link" => "/$tag/", "seo_title" => "Home of $tag", "items" => array(
                            array("title" => "About", "link" => "page:About $tag")))),
        "config" => array($tag => array("phone" => "0888 000 000")),
    );
    file_put_contents("$root/" . SiteManifest::FILE, $manifest->toPHP("the test"));

    $tool = PHP_BINARY . " " . escapeshellarg(dirname(__DIR__, 2) . "/tools/deploy.php");
    $pdo = TestPDO();
    $homeID = 0;
    try {
        exec("$tool --seed --folder=" . escapeshellarg($root) . " 2>&1", $output, $code);
        assertSame(0, $code, implode("\n", $output));
        $text = implode("\n", $output);
        foreach (array("pages: 2 added", "menu items: 2 added", "config values: 1 added") as $line) assertTrue(str_contains($text, $line), $text);

        $about = $pdo->query("SELECT dpID, content, visible FROM dynamic_pages WHERE item_title = 'About $tag'")->fetch(PDO::FETCH_ASSOC);
        assertSame("<p>One</p><p>Two</p>", $about["content"]);
        $terms = $pdo->query("SELECT roles, page_group FROM dynamic_pages WHERE item_title = 'Terms $tag'")->fetch(PDO::FETCH_ASSOC);
        assertSame(array("terms", $tag), array($terms["roles"], $terms["page_group"]), "the place and the group");
        assertSame(1, (int)$about["visible"]);
        $home = $pdo->query("SELECT menuID, seo_title FROM menu_items WHERE link = '/$tag/'")->fetch(PDO::FETCH_ASSOC);
        assertSame("Home of $tag", $home["seo_title"]);
        $homeID = (int)$home["menuID"];
        $child = $pdo->query("SELECT link FROM menu_items WHERE parentID = " . (int)$home["menuID"])->fetchColumn();
        assertTrue(str_starts_with((string)$child, "/pages/" . (int)$about["dpID"] . "/"), "the page: link - $child");
        assertSame("0888 000 000", $pdo->query("SELECT config_val FROM config WHERE section = '$tag' AND config_key = 'phone'")->fetchColumn());

        //edited in the admin, then seeded again: kept
        $pdo->exec("UPDATE dynamic_pages SET content = '<p>Edited</p>' WHERE dpID = " . (int)$about["dpID"]);
        $output = array();
        exec("$tool --seed --folder=" . escapeshellarg($root) . " 2>&1", $output, $code);
        assertTrue(str_contains(implode("\n", $output), "pages: 0 added, 2 there already (kept)"), implode("\n", $output));
        assertSame("<p>Edited</p>", $pdo->query("SELECT content FROM dynamic_pages WHERE dpID = " . (int)$about["dpID"])->fetchColumn());
        assertSame(2, (int)$pdo->query("SELECT COUNT(*) FROM menu_items WHERE link = '/$tag/' OR parentID = " . (int)$home["menuID"])->fetchColumn());
    }
    finally {
        $pdo->exec("DELETE FROM dynamic_pages WHERE page_group = '$tag'");
        $pdo->exec("DELETE FROM menu_items WHERE link = '/$tag/'" . (($homeID > 0) ? " OR parentID = $homeID" : ""));
        $pdo->exec("DELETE FROM config WHERE section = '$tag'");
    }
});

test("manifest: --install a site from a checkout of its repository - only what the repository does not hold", function () {
    $config = TestConfig();
    $tag = "inst" . bin2hex(random_bytes(4));
    $base = sys_get_temp_dir() . "/spark-install-" . getmypid() . "-" . bin2hex(random_bytes(4));
    register_shutdown_function(fn() => exec("rm -rf " . escapeshellarg($base)));
    mkdir($base);
    $tool = PHP_BINARY . " " . escapeshellarg(dirname(__DIR__, 2) . "/tools/deploy.php");
    $run = function (string $arguments) use ($tool) : array {
        exec("$tool $arguments 2>&1", $output, $code);
        return array($code, implode("\n", $output));
    };

    //the site as it was made on another server, then its repository checked out here: no dbconfig.php, no links,
    //the .htaccess paths of the other server, a bean of the site's own, no css/site.css (the site does not use one)
    $manifest = new SiteManifest();
    $manifest->face = "core";
    $manifest->title = "Install Site";
    $manifest->locale = "en-us";
    file_put_contents("$base/site.manifest.php", $manifest->toPHP("the test"));
    [$code, $output] = $run("--manifest=" . escapeshellarg("$base/site.manifest.php") . " --folder=" . escapeshellarg("$base/made"));
    assertSame(0, $code, $output);
    $checkout = "$base/checkout";
    exec("cp -a " . escapeshellarg("$base/made") . " " . escapeshellarg($checkout));
    @unlink("$checkout/sparkfront");
    unlink("$checkout/config/boot.php");
    unlink("$checkout/css/site.css");
    $htaccess = str_replace("$base/made/", "/old/server/", (string)file_get_contents("$checkout/.htaccess"));
    file_put_contents("$checkout/.htaccess", "# the site's own line\n" . $htaccess);
    @mkdir("$checkout/class/beans", 0755, true);
    file_put_contents("$checkout/class/beans/InstallTestBean.php", "<?php\ninclude_once(\"beans/DBTableBean.php\");\n"
        . "class InstallTestBean extends DBTableBean\n{\n    protected string \$createString = \"CREATE TABLE `$tag` (`id` int(11) unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB\";\n"
        . "    public function __construct()\n    {\n        parent::__construct(\"$tag\");\n    }\n}\n");
    file_put_contents("$checkout/config/dbconfig.php", "<?php\n\$prop = new DBConfig();\n\$prop->driverClass = \"PDO\";\n"
        . "\$prop->database = " . var_export($config["db_name"], true) . ";\n\$prop->user = " . var_export($config["db_user"], true) . ";\n"
        . "\$prop->pass = " . var_export($config["db_pass"], true) . ";\n\$prop->host = " . var_export($config["db_host"], true) . ";\n"
        . "\$prop->port = " . var_export((string)$config["db_port"], true) . ";\nDBManager::Add(\$prop);\n");

    $pdo = TestPDO();
    try {
        [$code, $output] = $run("--install --folder=" . escapeshellarg($checkout));
        assertSame(0, $code, $output);
        assertTrue(str_contains($output, "  config/boot.php"), "the missing file written: $output");
        assertTrue(!file_exists("$checkout/css/site.css"), "class/ and css/ are the site's own - not written");
        $htaccess = (string)file_get_contents("$checkout/.htaccess");
        assertTrue(str_contains($htaccess, "auto_prepend_file \"$checkout/sparkboot.php\""), "the paths of this server:\n$htaccess");
        assertTrue(!str_contains($htaccess, "/old/server/") && str_contains($htaccess, "# the site's own line"), "the site's lines kept");
        assertTrue(is_link("$checkout/sparkfront"), "the link");
        assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$tag'")->fetchColumn(), "the table of the site's bean");

        //again: nothing more to write
        [$code, $output] = $run("--install --folder=" . escapeshellarg($checkout));
        assertSame(0, $code, $output);
        assertTrue(str_contains($output, "none - all there") && str_contains($output, "up to date"), $output);

        //refused: not a checkout of a site, the description on the command line
        [$code, $output] = $run("--install --folder=" . escapeshellarg($base));
        assertTrue($code !== 0 && str_contains($output, "--install is for a checkout"), $output);
        [$code, $output] = $run("--install --title=X --folder=" . escapeshellarg($checkout));
        assertTrue($code !== 0 && str_contains($output, "--title: in the checkout's"), $output);
    }
    finally {
        $pdo->exec("DROP TABLE IF EXISTS `$tag`");
    }
});

test("manifest: --validate checks a manifest without building - routes, seed files, menu links; shows what it describes", function () {
    $base = sys_get_temp_dir() . "/spark-manifest-validate-" . getmypid() . "-" . bin2hex(random_bytes(4));
    register_shutdown_function(fn() => exec("rm -rf " . escapeshellarg($base)));
    mkdir("$base/seed", 0755, true);
    file_put_contents("$base/seed/about.html", "<p>About</p>");
    $tool = PHP_BINARY . " " . escapeshellarg(dirname(__DIR__, 2) . "/tools/deploy.php");
    $run = function (array $data) use ($tool, $base) : array {
        file_put_contents("$base/m.php", "<?php\nreturn " . var_export($data, true) . ";\n");
        exec("$tool --validate --manifest=" . escapeshellarg("$base/m.php") . " 2>&1", $output, $code);
        return array($code, implode("\n", $output));
    };
    $good = array("version" => 1, "face" => "core", "title" => "Brief Site", "locale" => "en-us", "routes" => array("pages", "news"),
                  "seed" => array("pages" => array(array("title" => "About", "file" => "seed/about.html")),
                                  "menu" => array(array("title" => "Home", "link" => "/"), array("title" => "About", "link" => "page:About"))));
    [$code, $output] = $run($good);
    assertSame(0, $code, $output);
    foreach (array("valid", "title:     Brief Site", "routes:    pages, news", "page 'About' - seed/about.html", "menu 'About' -> page:About") as $text) {
        assertTrue(str_contains($output, $text), "'$text' in\n$output");
    }
    assertTrue(!file_exists("$base/site"), "nothing built");

    $wrong = array(
        "a route that is no module" => array(array("routes" => array("blog")), "manifest route 'blog'"),
        "a missing seed file" => array(array("seed" => array("pages" => array(array("title" => "About", "file" => "seed/none.html")))), "not found next to the manifest"),
        "a link to no seed page" => array(array("seed" => array("pages" => $good["seed"]["pages"], "menu" => array(array("title" => "X", "link" => "page:Contacts")))), "no such page in the seed"),
        "a link that is no address" => array(array("seed" => array("pages" => $good["seed"]["pages"], "menu" => array(array("title" => "X", "link" => "contacts")))), "seed menu link 'contacts'"),
        "a store manifest" => array(array("face" => "store"), "sparkstore/tools/deploy.php builds it"),
    );
    foreach ($wrong as $what => [$change, $message]) {
        [$code, $output] = $run(array_replace($good, $change));
        assertSame(1, $code, $what);
        assertTrue(str_contains($output, $message), "$what: '$message' in\n$output");
    }
});
