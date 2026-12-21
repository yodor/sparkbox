<?php

/**
 * The manifest of a site - the saved description of what the deploy tool builds: config/manifest.php in the site
 * root (in its repo), a PHP file returning an array. It holds no secrets (passwords stay in config/dbconfig.php,
 * the settings, the command line) and no code (the site classes stay in class/); the css of the site is its own.
 * The site never reads it while serving a page - only tools/deploy.php does.
 *
 *   return array(
 *       "version"  => 1,
 *       "face"     => "store",                      //what the site is: core, store (later blog, news ...)
 *       "title"    => "BookShopBG",
 *       "host"     => "bookshopbg.com",             //the canonical host (robots.txt, sitemap)
 *       "locale"   => "bg-bg",
 *       "features" => array("shop", "fast_order"),  //Features::Enable() - config/include.php
 *       "plugins"  => array("unicredit"),          //Plugins::Enable() - config/include.php (sparkplugins)
 *       "catalog"  => array("disabled" => array("brands", "variants")),   //a store face: CatalogParts::Disable()
 *       "routes"   => array("news", "faq"),         //Module::AddRoute() - config/routes.php
 *       "settings" => array("DEFAULT_SERVICE_EMAIL" => "info@bookshopbg.com", "StoreConfig::ORDER_EMAIL" => "..."),
 *       "seed"     => array(                        //the content of a new site (written once - keyed, never replaced)
 *           "pages"      => array(array("title" => "Общи условия", "file" => "seed/terms.html", "roles" => array("terms", "footer_page"),
 *                                     "group" => "Помощ", "css" => "terms_page")),
 *           "menu"       => array(array("title" => "Начало", "link" => "/", "seo_title" => "...", "items" => array(...))),
 *           "categories" => array("Книги" => array("Романи", "Поезия"), "Подаръци"),      //the store face
 *           "config"     => array("seo" => array("meta_description" => "..."), "store_config" => array(...)),
 *       ),
 *   );
 *
 * The settings are the Spark::Set() lines of config/settings.php (Config::NAME) and of config/store.php
 * (StoreConfig::NAME) - by the name of the constant, so the manifest grows with the layers.
 */
class SiteManifest
{
    const int VERSION = 1;
    const string FILE = "config/manifest.php";

    public string $face = "core";
    public string $title = "";
    public string $host = "";
    public string $locale = "en-us";
    /** @var array<string> */
    public array $features = array();

    /**
     * The plugins of the site (Plugins::Enable - config/include.php), folders of the sparkplugins checkout
     * @var array<string>
     */
    public array $plugins = array();
    /** @var array<string, mixed> */
    public array $catalog = array();
    /** @var array<string> */
    public array $routes = array();
    /** @var array<string, string|int|float|bool|null> */
    public array $settings = array();
    /** @var array<string, mixed> */
    public array $seed = array();

    /**
     * The seed entries a layer adds (the store: brands, sections, classes, options, products, category_photos) - it
     * checks them itself (its deployment); the core knows pages, menu, categories, config
     * @var string[]
     */
    public static array $LayerSeedKeys = array();

    /**
     * The settings that are lifted to their own entries of the manifest (title, locale)
     */
    const array LIFTED = array("Config::SITE_TITLE", "Config::DEFAULT_LOCALE");

    /**
     * A setting with one of these in its name is a secret - never in a manifest
     */
    const array SECRET_WORDS = array("PASSWORD", "PASS", "SECRET", "TOKEN", "PRIVATE");

    /**
     * Load a manifest file
     * @throws Exception
     */
    public static function Load(string $file) : SiteManifest
    {
        if (!is_file($file)) throw new Exception("No manifest at '$file'");
        $data = (function (string $file) { return include($file); })($file);
        if (!is_array($data)) throw new Exception("'$file' does not return an array");
        return SiteManifest::FromArray($data);
    }

    /**
     * @throws Exception
     */
    public static function FromArray(array $data) : SiteManifest
    {
        $version = (int)($data["version"] ?? 0);
        if ($version !== SiteManifest::VERSION) throw new Exception("manifest version $version - this tool reads version " . SiteManifest::VERSION);
        $known = array("version", "face", "title", "host", "locale", "features", "plugins", "catalog", "routes", "settings", "seed");
        $unknown = array_diff(array_keys($data), $known);
        if (count($unknown) > 0) throw new Exception("unknown manifest entries: " . implode(", ", $unknown));

        $manifest = new SiteManifest();
        foreach (array("face", "title", "host", "locale") as $name) {
            if (!isset($data[$name])) continue;
            if (!is_string($data[$name])) throw new Exception("manifest '$name': a string");
            $manifest->$name = $data[$name];
        }
        foreach (array("features", "plugins", "catalog", "routes", "settings", "seed") as $name) {
            if (!isset($data[$name])) continue;
            if (!is_array($data[$name])) throw new Exception("manifest '$name': an array");
            $manifest->$name = $data[$name];
        }
        $manifest->validate();
        return $manifest;
    }

    /**
     * @throws Exception
     */
    public function validate() : void
    {
        if (!preg_match("/^[a-z][a-z0-9_]*$/", $this->face)) throw new Exception("manifest 'face': a name like 'store' - '$this->face'");
        if (trim($this->title) === "") throw new Exception("manifest 'title' is empty");
        if (!preg_match("/^[a-z]{2}-[a-z]{2}$/", $this->locale)) throw new Exception("manifest 'locale': like 'bg-bg' - '$this->locale'");
        if ($this->host !== "" && !preg_match("/^[a-z0-9.-]+$/i", $this->host)) throw new Exception("manifest 'host': a host name - '$this->host'");
        foreach (array_merge($this->features, $this->plugins, $this->routes) as $name) {
            if (!is_string($name) || !preg_match("/^[a-z][a-z0-9_]*$/", $name)) throw new Exception("manifest: '$name' is not a feature / module name");
        }
        foreach ($this->settings as $name => $value) {
            SiteManifest::CheckSettingName((string)$name);
            if (!is_scalar($value) && !is_null($value)) throw new Exception("manifest setting '$name': a single value");
        }
        $this->checkSeed();
    }

    /**
     * The seed: pages (title + file or content, keywords), menu (title, link, seo_title, seo_description, items),
     * categories (a tree of names), config (section => key => value)
     * @throws Exception
     */
    protected function checkSeed() : void
    {
        $known = array_merge(array("pages", "menu", "categories", "config"), SiteManifest::$LayerSeedKeys);
        $unknown = array_diff(array_keys($this->seed), $known);
        if (count($unknown) > 0) throw new Exception("manifest 'seed': " . implode(", ", $known) . " - not " . implode(", ", $unknown));
        foreach ($this->seed["pages"] ?? array() as $page) {
            if (!is_array($page) || trim((string)($page["title"] ?? "")) === "") throw new Exception("manifest seed 'pages': each a title");
            if (isset($page["file"])) SiteManifest::CheckSeedFile((string)$page["file"]);
            else if (!isset($page["content"])) throw new Exception("manifest seed page '{$page["title"]}': a file or a content");
            $unknown = array_diff(array_keys($page), array("title", "file", "content", "roles", "group", "css"));
            if (count($unknown) > 0) throw new Exception("manifest seed page '{$page["title"]}': title, file / content, roles, group, css - not " . implode(", ", $unknown));
            if (isset($page["roles"]) && !is_array($page["roles"]) && !is_string($page["roles"])) throw new Exception("manifest seed page '{$page["title"]}': roles - a list of places");
        }
        $checkMenu = function (array $items) use (&$checkMenu) : void {
            foreach ($items as $item) {
                if (!is_array($item) || trim((string)($item["title"] ?? "")) === "" || !isset($item["link"])) {
                    throw new Exception("manifest seed 'menu': each a title and a link");
                }
                if (mb_strlen((string)$item["title"]) > 50) throw new Exception("manifest seed menu '{$item["title"]}': at most 50 characters");
                $checkMenu($item["items"] ?? array());
            }
        };
        $checkMenu($this->seed["menu"] ?? array());
        foreach (SiteManifest::CategoryList($this->seed["categories"] ?? array()) as [$name]) {
            if (trim($name) === "" || mb_strlen($name) > 50) throw new Exception("manifest seed category '$name': a name of 1 to 50 characters");
        }
        foreach ($this->seed["config"] ?? array() as $section => $values) {
            if (!is_array($values)) throw new Exception("manifest seed 'config': section => array(key => value)");
            foreach ($values as $key => $value) {
                if (!is_scalar($value)) throw new Exception("manifest seed config '$section.$key': a single value");
                //a password of a service (uncr_otp_pass) is set in the admin, not kept in the site's repository
                if (SiteManifest::IsSecret(strtoupper((string)$key))) throw new Exception("manifest seed config '$section.$key' is a secret - set it in the admin");
            }
        }
    }

    /**
     * A seed file: a path relative to the manifest, no '..'
     * @throws Exception
     */
    public static function CheckSeedFile(string $file) : void
    {
        if (!preg_match("#^[A-Za-z0-9_][A-Za-z0-9_./-]*$#", $file) || str_contains($file, "..")) {
            throw new Exception("manifest seed file '$file': a path next to the manifest (seed/terms.html)");
        }
    }

    /**
     * The categories of the seed in tree order: array(name, parent name path) - "Книги" => array("Романи"), "Подаръци"
     * @return array<array{0: string, 1: array<string>}>
     */
    public static function CategoryList(array $tree, array $parents = array()) : array
    {
        $result = array();
        foreach ($tree as $key => $value) {
            $name = is_int($key) ? (string)$value : (string)$key;
            if (is_int($key) && is_array($value)) throw new Exception("manifest seed 'categories': a name => its sub categories");
            $result[] = array($name, $parents);
            if (!is_int($key) && is_array($value)) {
                foreach (SiteManifest::CategoryList($value, array_merge($parents, array($name))) as $child) $result[] = $child;
            }
        }
        return $result;
    }

    /**
     * 'NAME' (a Config constant) or 'StoreConfig::NAME' - never a secret
     * @throws Exception
     */
    public static function CheckSettingName(string $name) : void
    {
        if (!preg_match("/^(?:([A-Za-z]+Config)::)?([A-Z][A-Z0-9_]*)$/", $name, $m)) throw new Exception("manifest setting '$name': NAME or StoreConfig::NAME");
        if (SiteManifest::IsSecret($m[2])) throw new Exception("manifest setting '$name' is a secret - it stays in the config files");
    }

    public static function IsSecret(string $name) : bool
    {
        foreach (explode("_", $name) as $word) {
            if (in_array($word, SiteManifest::SECRET_WORDS, true)) return true;
        }
        return false;
    }

    /**
     * The language of the locale: "bg-bg" → "bg"
     */
    public function language() : string
    {
        return explode("-", $this->locale)[0];
    }

    public function toArray() : array
    {
        $data = array("version" => SiteManifest::VERSION, "face" => $this->face, "title" => $this->title, "host" => $this->host,
                      "locale" => $this->locale, "features" => $this->features);
        if ($this->plugins) $data["plugins"] = $this->plugins;
        if ($this->catalog) $data["catalog"] = $this->catalog;
        $data["routes"] = $this->routes;
        $data["settings"] = $this->settings;
        $data["seed"] = $this->seed;
        return $data;
    }

    /**
     * The manifest file
     */
    public function toPHP(string $writtenBy) : string
    {
        return "<?php\n//The manifest of the site - written by $writtenBy, read by its --update / --check.\n"
            . "//No secrets here (they stay in config/dbconfig.php and the settings files) and no code (class/, css/).\n"
            . "return " . SiteManifest::Export($this->toArray(), 0) . ";\n";
    }

    /**
     * A value as PHP: array(...) - a list of scalars on one line, a map one entry per line
     */
    public static function Export(mixed $value, int $level) : string
    {
        if (!is_array($value)) {
            if (is_string($value)) return "\"" . addcslashes($value, "\\\"\$\n\r\t") . "\"";
            if (is_null($value)) return "null";
            return var_export($value, true);
        }
        if (count($value) === 0) return "array()";
        $pad = str_repeat("    ", $level + 1);
        if (array_is_list($value) && count(array_filter($value, "is_array")) === 0) {
            $line = "array(" . implode(", ", array_map(fn($item) => SiteManifest::Export($item, 0), $value)) . ")";
            if (strlen($line) <= 100) return $line;
        }
        $width = 0;
        if (!array_is_list($value)) foreach (array_keys($value) as $key) $width = max($width, strlen(SiteManifest::Export($key, 0)));
        $lines = array();
        foreach ($value as $key => $item) {
            $prefix = array_is_list($value) ? "" : str_pad(SiteManifest::Export($key, 0), $width) . " => ";
            $lines[] = $pad . $prefix . SiteManifest::Export($item, $level + 1);
        }
        return "array(\n" . implode(",\n", $lines) . ",\n" . str_repeat("    ", $level) . ")";
    }

    //the marked blocks of the site files (written by --update / a new site) -----------------------------------------

    const string BLOCK_BEGIN = "//manifest: begin";
    const string BLOCK_END = "//manifest: end";

    /**
     * '$source' with its manifest block holding '$lines': the block replaced when the file has one; else the lines
     * '$isManaged' accepts (single-line statements, not commented) are taken out and the block goes where the first
     * of them was - at the end of the file when there is none. The other lines of the file stay as they are.
     * @param string $source the file ("" - a new file)
     * @param array<string> $lines the lines of the block
     * @param Closure $isManaged fn(string $trimmedLine) : bool - a line the block replaces
     * @return string
     */
    public static function WriteBlock(string $source, array $lines, Closure $isManaged) : string
    {
        if ($source === "") $source = "<?php\n";
        $fileLines = explode("\n", rtrim($source, "\n"));

        //the comments of a line it replaces stay with its new line: at its end ('//senders name') and the comment
        //lines right above it ('//the mail frame: the colour of the site')
        $comments = array();
        $above = array();
        $keep = function (string $line, array $lead) use (&$comments, &$above) : void {
            $line = trim($line);
            $statement = preg_match("#^(.*?;)\s*(//.*)$#", $line, $m) ? $m[1] : $line;
            if (isset($m[2])) $comments[SiteManifest::StatementKey($statement)] = $m[2];
            if (count($lead) > 0) $above[SiteManifest::StatementKey($statement)] = $lead;
        };
        //the comment lines at the end of '$list' (right above the next line), taken out of it
        $takeLead = function (array &$list) : array {
            $lead = array();
            while (count($list) > 0 && str_starts_with(trim((string)end($list)), "//")
                   && !str_starts_with(trim((string)end($list)), SiteManifest::BLOCK_BEGIN)) {
                array_unshift($lead, trim((string)array_pop($list)));
            }
            return $lead;
        };
        $block = function () use ($lines, &$comments, &$above) : array {
            $result = array(SiteManifest::BLOCK_BEGIN . " - from config/manifest.php: change the manifest, then deploy.php --update --write");
            foreach ($lines as $line) {
                $key = SiteManifest::StatementKey($line);
                foreach ($above[$key] ?? array() as $lead) $result[] = $lead;
                $comment = $comments[$key] ?? "";
                $result[] = ($comment !== "") ? "$line $comment" : $line;
            }
            $result[] = SiteManifest::BLOCK_END;
            return $result;
        };

        $begin = $end = -1;
        foreach ($fileLines as $index => $line) {
            if ($begin < 0 && str_starts_with(trim($line), SiteManifest::BLOCK_BEGIN)) $begin = $index;
            else if ($begin >= 0 && trim($line) === SiteManifest::BLOCK_END) { $end = $index; break; }
        }
        if ($begin >= 0 && $end > $begin) {
            $inside = array();
            for ($index = $begin + 1; $index < $end; $index++) {
                $line = trim($fileLines[$index]);
                if (str_starts_with($line, "//") || $line === "") {
                    $inside[] = $line;
                    continue;
                }
                $keep($line, $takeLead($inside));
                $inside = array();
            }
            array_splice($fileLines, $begin, $end - $begin + 1, $block());
            return implode("\n", $fileLines) . "\n";
        }

        $result = array();
        $at = -1;
        foreach ($fileLines as $line) {
            $trimmed = trim($line);
            if ($trimmed !== "" && !str_starts_with($trimmed, "//") && $isManaged($trimmed)) {
                $lead = $takeLead($result);
                if ($at < 0) $at = count($result);
                $keep($trimmed, $lead);
                continue;
            }
            $result[] = $line;
        }
        if ($at < 0) {
            if (end($result) !== "") $result[] = "";
            $at = count($result);
        }
        array_splice($result, $at, 0, $block());
        //the empty lines the taken lines leave: one at most
        $text = (string)preg_replace("/\n(?:[ \t]*\n){2,}/", "\n\n", implode("\n", $result));
        return rtrim($text) . "\n";
    }

    /**
     * What a block line stands for: a setting by its name ("Spark::Set(Config::NAME"), a route by itself
     * ('Module::AddRoute("news")'), another call by its name - the one line of its kind ("Features::Enable(")
     */
    public static function StatementKey(string $statement) : string
    {
        $statement = rtrim(trim($statement), ";");
        if (preg_match("/^(Spark::Set\(\s*[A-Za-z]*Config::[A-Z0-9_]+)/", $statement, $m)) return $m[1];
        if (str_starts_with($statement, "Module::AddRoute(")) return $statement;
        $parenthesis = strpos($statement, "(");
        return ($parenthesis !== false) ? substr($statement, 0, $parenthesis + 1) : $statement;
    }

    /**
     * The block lines of settings: "Spark::Set(<Class>::NAME, value);"
     * @param array<string, mixed> $settings NAME => value
     */
    public static function SettingLines(string $class, array $settings) : array
    {
        $lines = array();
        foreach ($settings as $name => $value) {
            $lines[] = "Spark::Set($class::$name, " . SiteManifest::Export($value, 0) . ");";
        }
        return $lines;
    }

    /**
     * A line the settings block of '$class' replaces: a Spark::Set of a literal value that is not a secret
     */
    public static function IsSettingLine(string $line, string $class) : bool
    {
        if (!preg_match("/^Spark::Set\(\s*" . preg_quote($class, "/") . "::([A-Z0-9_]+)\s*,\s*(.+?)\s*\)\s*;\s*(\/\/.*)?$/", $line, $m)) return false;
        if (SiteManifest::IsSecret($m[1])) return false;
        SiteManifest::Literal($m[2], $ok);
        return (bool)$ok;
    }

    /**
     * The Config (no class prefix) or '$class::' settings of the manifest: NAME => value
     */
    public function settingsOf(string $class) : array
    {
        $result = array();
        foreach ($this->settings as $name => $value) {
            $parts = explode("::", (string)$name, 2);
            if (count($parts) === 1 && $class === "Config") $result[$name] = $value;
            else if (count($parts) === 2 && $parts[0] === $class) $result[$parts[1]] = $value;
        }
        return $result;
    }

    /**
     * The setting names that are not constants of their class (a typo, a setting of a layer that is not there)
     * - the classes must be loaded
     * @return array<string>
     */
    public function unknownSettings() : array
    {
        $unknown = array();
        foreach (array_keys($this->settings) as $name) {
            $constant = str_contains((string)$name, "::") ? (string)$name : "Config::$name";
            if (!defined($constant)) $unknown[] = (string)$name;
        }
        return $unknown;
    }

    /**
     * What differs between this manifest and '$files' (the manifest read from the files of the site): one line each
     * - the seed is left aside (it is the content of a new site)
     * @return array<string>
     */
    public function differences(SiteManifest $files) : array
    {
        $result = array();
        $show = fn(mixed $value) : string => is_null($value) ? "(none)" : SiteManifest::Export($value, 0);
        $mine = $this->toArray();
        $theirs = $files->toArray();
        foreach (array("face", "title", "host", "locale", "features", "plugins", "catalog", "routes") as $name) {
            $a = $mine[$name] ?? null;
            $b = $theirs[$name] ?? null;
            if ($a != $b) $result[] = "$name: the files " . $show($b) . ", the manifest " . $show($a);
        }
        foreach (array_unique(array_merge(array_keys($this->settings), array_keys($files->settings))) as $name) {
            $a = $this->settings[$name] ?? null;
            $b = $files->settings[$name] ?? null;
            if ($a !== $b) $result[] = "setting $name: the files " . $show($b) . ", the manifest " . $show($a);
        }
        return $result;
    }

    /**
     * The differences of two versions of a file as lines: "- old", "+ new" (order left aside)
     * @return array<string>
     */
    public static function LineChanges(string $old, string $new) : array
    {
        $oldLines = array_filter(array_map("rtrim", explode("\n", $old)), fn($l) => trim($l) !== "");
        $newLines = array_filter(array_map("rtrim", explode("\n", $new)), fn($l) => trim($l) !== "");
        $changes = array();
        foreach (array_diff($oldLines, $newLines) as $line) $changes[] = "- " . trim($line);
        foreach (array_diff($newLines, $oldLines) as $line) $changes[] = "+ " . trim($line);
        return $changes;
    }

    //reading the files of an existing site (--adopt) ------------------------------------------------------------------

    /**
     * The PHP source without its comments
     */
    public static function Source(string $file) : string
    {
        if (!is_file($file)) return "";
        $source = "";
        foreach (token_get_all((string)file_get_contents($file)) as $token) {
            if (is_array($token) && in_array($token[0], array(T_COMMENT, T_DOC_COMMENT), true)) continue;
            $source .= is_array($token) ? $token[1] : $token;
        }
        return $source;
    }

    /**
     * The Spark::Set() lines of a file: "Config::NAME" => value - only literal values; the others go to $unread
     * @param string $file
     * @param array $unread the lines that are not a literal value
     * @return array<string, string|int|float|bool|null>
     */
    public static function ReadSettings(string $file, array &$unread) : array
    {
        $result = array();
        preg_match_all("/Spark::Set\(\s*([A-Za-z]*Config)::([A-Z0-9_]+)\s*,\s*(.+?)\s*\)\s*;/s", SiteManifest::Source($file), $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $name = $m[1] . "::" . $m[2];
            $literal = SiteManifest::Literal($m[3], $ok);
            if (!$ok) {
                $unread[] = basename($file) . ": $name = $m[3]";
                continue;
            }
            $result[$name] = $literal;
        }
        return $result;
    }

    /**
     * The string arguments of the calls '$call(' in a file - "Features::Enable" → array("shop", "fast_order")
     * @return array<string>
     */
    public static function ReadCallArguments(string $file, string $call) : array
    {
        $result = array();
        preg_match_all("/" . preg_quote($call, "/") . "\(([^)]*)\)/", SiteManifest::Source($file), $matches);
        foreach ($matches[1] as $arguments) {
            preg_match_all("/\"([^\"]*)\"|'([^']*)'|([A-Za-z]+::[A-Z0-9_]+)/", $arguments, $parts, PREG_SET_ORDER);
            foreach ($parts as $part) {
                if (isset($part[3]) && $part[3] !== "") $result[] = $part[3];
                else $result[] = ($part[1] !== "") ? $part[1] : ($part[2] ?? "");
            }
        }
        return $result;
    }

    /**
     * A PHP literal: a string, a number, true / false / null - $ok false for anything else
     */
    public static function Literal(string $code, ?bool &$ok) : string|int|float|bool|null
    {
        $ok = true;
        $code = trim($code);
        $lower = strtolower($code);
        if ($lower === "true") return true;
        if ($lower === "false") return false;
        if ($lower === "null") return null;
        if (preg_match("/^-?[0-9]+$/", $code)) return (int)$code;
        if (preg_match("/^-?[0-9]*\.[0-9]+$/", $code)) return (float)$code;
        if (preg_match("/^'((?:[^'\\\\]|\\\\.)*)'$/s", $code, $m)) return str_replace(array("\\'", "\\\\"), array("'", "\\"), $m[1]);
        if (preg_match("/^\"((?:[^\"\\\\\$]|\\\\.)*)\"$/s", $code, $m)) return stripcslashes($m[1]);
        $ok = false;
        return null;
    }
}
