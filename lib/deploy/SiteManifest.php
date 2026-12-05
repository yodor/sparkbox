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
 *       "catalog"  => array("disabled" => array("brands", "variants")),   //a store face: CatalogParts::Disable()
 *       "routes"   => array("news", "faq"),         //Module::AddRoute() - config/routes.php
 *       "settings" => array("DEFAULT_SERVICE_EMAIL" => "info@bookshopbg.com", "StoreConfig::ORDER_EMAIL" => "..."),
 *       "seed"     => array(),                      //the content of a new site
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
    /** @var array<string, mixed> */
    public array $catalog = array();
    /** @var array<string> */
    public array $routes = array();
    /** @var array<string, string|int|float|bool|null> */
    public array $settings = array();
    /** @var array<string, mixed> */
    public array $seed = array();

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
        $known = array("version", "face", "title", "host", "locale", "features", "catalog", "routes", "settings", "seed");
        $unknown = array_diff(array_keys($data), $known);
        if (count($unknown) > 0) throw new Exception("unknown manifest entries: " . implode(", ", $unknown));

        $manifest = new SiteManifest();
        foreach (array("face", "title", "host", "locale") as $name) {
            if (!isset($data[$name])) continue;
            if (!is_string($data[$name])) throw new Exception("manifest '$name': a string");
            $manifest->$name = $data[$name];
        }
        foreach (array("features", "catalog", "routes", "settings", "seed") as $name) {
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
        foreach (array_merge($this->features, $this->routes) as $name) {
            if (!is_string($name) || !preg_match("/^[a-z][a-z0-9_]*$/", $name)) throw new Exception("manifest: '$name' is not a feature / module name");
        }
        foreach ($this->settings as $name => $value) {
            SiteManifest::CheckSettingName((string)$name);
            if (!is_scalar($value) && !is_null($value)) throw new Exception("manifest setting '$name': a single value");
        }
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
