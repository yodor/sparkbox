<?php
include_once("utils/url/URL.php");

final class SparkLoader
{

    const string PREFIX_BEANS = "beans";
    const string PREFIX_FORMS = "forms";
    const string PREFIX_PAGES = "pages";
    const string PREFIX_AUTH = "auth";
    const string PREFIX_EVENTS = "objects/events";
    /**
     * Locations to search during include:
     * 'key' => Hold the absolute path to search
     * 'value' => prefix to append to the path
     * @var array
     */
    protected static array $locations = array();

    /**
     * Current search prefix ex: 'beans', 'auth', 'forms'
     * @var string
     */
    protected string $prefix = "";


    /**
     *  Default search locations are initialized from SparkBox::IncludePath using
     *  $location = "/sparkbox_path/lib", prefix = "";
     *  $location = "/spark_module_path/lib", prefix = "module";
     *  $location = "/app_path", prefix = "class";
     *
     * @param string $searchPrefix
     * @return SparkLoader
     */
    public static function Factory(string $searchPrefix): SparkLoader
    {
        return new SparkLoader($searchPrefix);
    }

    public static function ClassMap(object $object, array &$result, array &$visited = [] ): void
    {
        // Use object identity (spl_object_id) to detect cycles
        $oid = spl_object_id($object);

        // Already visited → prevent recursion loop
        if (isset($visited[$oid])) return;

        // Mark as visited before processing
        $visited[$oid] = true;

        $ref = new ReflectionObject($object);
        $file = $ref->getFileName();

        //Record only classes with a valid source file
        if (!$file) return;

        $result[get_class($object)] = $file;

        foreach ($ref->getProperties() as $prop) {
            $type = $prop->getType();
            if (!$type) continue;

            // Optional safeguard: skip uninitialized properties (PHP 7.4+)
            if (!$prop->isInitialized($object)) continue;

            $value = $prop->getValue($object);
            if (!is_object($value)) continue;

            SparkLoader::ClassMap($value, $result, $visited);
        }
    }

    public static function GetPrefix(string $className, string $filePath) : string
    {

        $result = "";
        foreach (SparkLoader::$locations as $location => $prefix) {
            if (str_starts_with($filePath, $location)) {
                $result = str_replace($location, "", $filePath);
                $result = str_replace($prefix, "", $result);
                $result = str_replace($className, "", $result);
                $result = str_replace(".php", "", $result);
            }
        }
        $result = trim($result, " /");
        //Debug::ErrorLog("Loader prefix [$result] -> $className");
        return $result;
    }

    /**
     * Add $location to the loader search locations using prefix $prefix
     * $location is made absolute using PathParts and realpath
     * $prefix is mb_trimmed for space and / so is always not absolute
     * @param string $location
     * @param string $prefix
     * @return void
     */
    public static function AddLocation(string $location, string $prefix): void
    {
        $location = Spark::PathParts(realpath($location));

        //TODO: mb_trim in 8.4
        SparkLoader::$locations[$location] = trim(Spark::PathParts($prefix), "/");
        //Debug::ErrorLog("Loader locations: " , SparkLoader::$locations);
    }

    /**
     * True when a search location of the prefix '$prefix' was added ("store" - the store layer, "class" - the site)
     */
    public static function HasPrefix(string $prefix) : bool
    {
        return in_array(trim($prefix, " /"), SparkLoader::$locations, true);
    }

    /**
     * Setup Class loader to search all enabled locations and using current search prefix - $prefix
     *
     * @param string $prefix
     */
    private function __construct(string $prefix)
    {
        //TODO: mb_trim in 8.4
        $prefix = trim($prefix," /");
        if (!$prefix) throw new Exception("No loader prefix specified");

        $this->prefix = $prefix;
        //Debug::ErrorLog("Using prefix [$this->prefix]: ", SparkLoader::$locations);
    }

    /**
     * Absolute filename of '$fileName.$extension' under this loader prefix - most specific location first
     * (site, then store, then core - the reverse of the include order) so a site file replaces the library one.
     * @param string $fileName
     * @param string $extension
     * @return string Empty string if not found in any location
     */
    public function find(string $fileName, string $extension = "php") : string
    {
        if (!$fileName) return "";
        foreach (array_reverse(SparkLoader::$locations, true) as $includePath => $includePrefix) {
            $file = Spark::PathParts($includePath, $includePrefix, $this->prefix, $fileName . "." . $extension);
            if (is_file($file)) return $file;
        }
        return "";
    }

    /**
     * Search all SparkLoader::$locations and try to include $fileName from there using the current search prefix
     * Stop searching on first match if $includeAll is false
     * Filename is appended with suffix with .php
     * @param string $fileName
     * @param bool $includeAll Default True - include all files named $fileName searching all locations
     * @return void
     * @throws Exception
     */
    /**
     * Every '$fileName' of the search locations, in their order (core, store, the site) - the language packs
     * @return array<string>
     */
    public function findAll(string $fileName, string $extension = "php") : array
    {
        $files = array();
        if (!$fileName) return $files;
        foreach (SparkLoader::$locations as $includePath => $includePrefix) {
            $file = Spark::PathParts($includePath, $includePrefix, $this->prefix, $fileName . "." . $extension);
            if (is_file($file)) $files[] = $file;
        }
        return $files;
    }

    public function include(string $fileName, bool $includeAll) : void
    {

        if (!$fileName) throw new Exception("Parameter mismatch - fileName empty");
        Debug::ErrorLog("Searching: [{$this->prefix}] -> $fileName.php | Include all: ".($includeAll ? "Yes" : "No"));

        $found = 0;
        foreach (SparkLoader::$locations as $includePath => $includePrefix) {

            $includeFile = Spark::PathParts($includePath, $includePrefix, $this->prefix, $fileName . ".php");
            //Debug::ErrorLog("Trying: $includeFile");

            if (is_file($includeFile)) {
                $found++;
                Debug::ErrorLog("Including: ".$includeFile);
                include_once($includeFile);

                if (!$includeAll) break;
            }

        }

        Debug::ErrorLog("Included [$found] files");
    }

    /**
     * Load class definition $className
     *
     * @param string $className
     * @return void
     * @throws Exception Throws if class_exists($className) returns false
     */
    public function define(string $className) : void
    {
        if (class_exists($className, FALSE)) {
            Debug::ErrorLog("Class already defined: ".$className);
            return;
        }

        //stop on first match
        $this->include($className, false);

        if (!class_exists($className, FALSE)) {
            Debug::ErrorLog("Class load failed: $className");
            throw new Exception("Class load failed: " . $className);
        }
        Debug::ErrorLog("Class definition loaded: ".$className);
    }

    /**
     * Load class definition for $className and create a new instance checking type is $classType
     *
     * @param string $className
     * @param string $classType
     * @return mixed
     * @throws Exception
     */
    public function instance(string $className, string $classType) : object
    {
        //class names come from configuration and from requests - check before any constructor runs
        if (!Spark::ValidClassName($className)) throw new Exception("Incorrect class name");
        $this->define($className);
        if (!is_a($className, $classType, true)) throw new Exception("Class $className is not $classType");
        $object = new $className();
        Debug::ErrorLog("Created object[".get_class($object)."] - Requested instance of $classType");
        if (!($object instanceof $classType)) throw new Exception("Object is not instance of $classType");
        return $object;
    }
}
final class Marshall {

    private function __construct() {}

    final static public function String(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_null($value)) {
            return '';
        }

        // Let PHP perform standard string conversion for scalars & objects with __toString()
        return (string) $value;
    }

    final static public function Boolean(mixed $value): bool
    {
        if (is_string($value)) {
            $value = trim(strtolower($value));
            if (in_array($value, ['0', 'false', 'no', 'off', ''], true)) {
                return false;
            }
        }

        return (bool) $value;
    }

    final static public function Float(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $clean = str_replace(',', '', trim($value));
            if (is_numeric($clean)) {
                return (float) $clean;
            }
        }

        throw new Exception("Invalid float: " . $value);
    }

    final static public function Integer(mixed $value): int
    {
        if (is_numeric($value)) {
            return (int) $value;
        }

        if (is_string($value)) {
            $clean = str_replace(',', '', trim($value));
            if (is_numeric($clean)) {
                return (int) $clean;
            }
        }

        throw new Exception("Invalid integer: " . $value);
    }

    /**
     * Return integer value from string of format 'number KB, MB, GB, TB, PB'
     * Ex 1M = 1 * 1024^2
     * @param string $umf
     * @return int
     */
    final static public function FromByteLabel(string $umf) : int
    {
        $result = 0;
        $sizes = array("K", "M", "G", "T", "P", "E", "Z", "Y");
        $umf = trim($umf);
        foreach ($sizes as $idx => $size) {
            if (str_ends_with($umf, $size) || str_ends_with($umf, $size."B") || str_ends_with($umf, $size."Bytes")) {
                $result = intval($umf) * pow(1024, ($idx+1));
                break;
            }
        }
        return $result;
    }

}

final class Spark {

    static array $defines = array();
    static array $constDefines = array();

    final private function __construct() {}

    /**
     * Combine '$parts' using '/' and return absolute path starting with '/'
     *
     * @param string ...$parts
     * @return string
     */
    final static function PathParts(string ... $parts) : string
    {
        $pathParts = Spark::Split(implode("/", $parts), "/");

        $result = array();
        foreach ($pathParts as $idx => $part) {
            $part=trim($part);
            if ($part) $result[] = $part;
        }
        return "/".implode("/", $result);
    }

    /**
     * Add '$path' to the current include_path and SparkLoader locations with loader prefix '$loaderPrefix'
     * @param string $path
     * @param string $loaderPrefix
     * @return void
     */
    final static function IncludePath(string $path, string $loaderPrefix) : void
    {
        $includes = array_flip(explode(PATH_SEPARATOR, get_include_path()));
        $includes[realpath($path)] = true;
        unset($includes["."]);
        $includes["."] = true;
        set_include_path(implode(PATH_SEPARATOR, array_keys($includes)));

        SparkLoader::AddLocation($path, $loaderPrefix);
    }

    final static public function Initialize() : void
    {


        Spark::Set(Config::APP_PATH, constant("APP_PATH"), true);

        $doc_full = realpath($_SERVER['DOCUMENT_ROOT']);
        $location = rtrim(trim(preg_replace("!^{$doc_full}!", "", constant("APP_PATH"))), "/");

        //relative path
        $locationURL = new URL($location);

        Spark::Set(Config::LOCAL, $location, true);

        Spark::Set(Config::SPARK_LOCAL, $location . "/sparkfront", true);

        Spark::Set(Config::ADMIN_LOCAL, $location . "/admin", true);

        $storageURL = new URL($locationURL);
        $storageURL->add(new URLParameter("StorageRequest", 1));
        Spark::Set(Config::STORAGE_URL, $storageURL, true);

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
        Spark::Set(Config::SITE_PROTOCOL, $protocol, true);

        $site_domain = $_SERVER["HTTP_HOST"];
        Spark::Set(Config::SITE_DOMAIN, $site_domain, true);


        Spark::Set(Config::SITE_URL, $locationURL->fullURL()->toString() , true);

        //the cookies are the site's own (host-only) - see Config::COOKIE_DOMAIN, Config::COOKIE_PREFIX
        Spark::Set(Config::COOKIE_DOMAIN, "");
        Spark::Set(Config::COOKIE_PREFIX, "sb_");

        //$umf = Marshall::FromByteLabel(ini_get("upload_max_filesize"));
        Spark::Set(Config::UPLOAD_MAX_SIZE, Marshall::FromByteLabel(ini_get("post_max_size")), true);
        Spark::Set(Config::MEMORY_LIMIT, Marshall::FromByteLabel(ini_get("memory_limit")), true);
        Spark::Set(Config::UPLOAD_MAX_FILESIZE, Marshall::FromByteLabel(ini_get("upload_max_filesize")), true);
        //end static values

        Spark::Set(Config::PASSWORD_TYPE, PASSWORD_BCRYPT);
        Spark::SetObject(Config::PASSWORD_OPTIONS, array('cost' => 12));
        //
        Spark::Set(Config::TITLE_PATH_SEPARATOR, " :: ");

        Spark::Set(Config::IMAGE_UPLOAD_DEFAULT_WIDTH, 1920);
        Spark::Set(Config::IMAGE_UPLOAD_DEFAULT_HEIGHT, 1080);
        Spark::Set(Config::IMAGE_UPLOAD_DOWNSCALE, FALSE);
        Spark::Set(Config::IMAGE_UPLOAD_UPSCALE, FALSE);
        Spark::Set(Config::IMAGE_UPLOAD_STORE_QUALITY, 100);

        include_once("storage/WatermarkPosition.php");
        include_once("utils/ImageType.php");
        Spark::Set(Config::IMAGE_SCALER_WATERMARK_ENABLED, false);
        Spark::Set(Config::IMAGE_SCALER_WATERMARK_FILENAME, "");
        Spark::Set(Config::IMAGE_SCALER_WATERMARK_POSITION, WatermarkPosition::BOTTOM_RIGHT->value);

        //force output to webp
        Spark::Set(Config::IMAGE_SCALER_OUTPUT_FORMAT, ImageType::TYPE_WEBP->value);
        Spark::Set(Config::IMAGE_SCALER_OUTPUT_QUALITY, 80);
        Spark::Set(Config::IMAGE_SCALER_UPSCALE, FALSE);

        //the image sizes the storage answers - the core ones (the store and the site add theirs: ImageSizes)
        include_once("utils/ImageSizes.php");
        ImageSizes::Enable(...ImageSize::cases());

        //mail domain: the requested host without a port and a leading 'www.' (www.domain.com and domain.com send
        //from the same address). Only a fallback - set DEFAULT_SERVICE_NAME and DEFAULT_SERVICE_EMAIL in
        //config/settings.php: with PHPMailer the sender is also the SMTP login and must be a real mailbox.
        $mail_domain = preg_replace("/^www\\./i", "", explode(":", $site_domain)[0]);
        /**
         * Sender Name for emails sent from this site using the Mailer class
         * Default: the mail domain (SITE_DOMAIN without port and 'www.')
         */
        Spark::Set(Config::DEFAULT_SERVICE_NAME, $mail_domain);
        Spark::Set(Config::MAIL_ACCENT_COLOR, "#333333");
        Spark::Set(Config::MAIL_HEADER_BACKGROUND, "#ffffff");
        /**
         * Sender email for emails sent from this site using the Mailer class
         * Default: info@ + the mail domain
         */
        Spark::Set(Config::DEFAULT_SERVICE_EMAIL, "info@" . $mail_domain);

        Spark::Set(Config::TRANSLATOR_ENABLED, FALSE);
        Spark::Set(Config::DB_ENABLED, FALSE);

        Spark::Set(Config::DEFAULT_LOCALE, "en-us");

        Spark::Set(Config::STORAGE_CACHE_ENABLED, TRUE);
        Spark::Set(Config::EMAIL_DOMAIN_CHECK, TRUE);

        Spark::Set(Config::PAGE_CACHE_ENABLED, FALSE);
        Spark::Set(Config::PAGE_CACHE_TTL, 86400);
        Spark::Set(Config::PAGE_CACHE_CLEANUP_DELTA, 3600);

        Spark::Set(Config::BEAN_CACHE_BACKEND, "filesystem");
        Spark::Set(Config::PAGE_CACHE_BACKEND, "filesystem");

        Spark::Set(Config::STORAGE_ITEM_SLUG, FALSE);

        Spark::Set(Config::TIMEZONE, "Europe/Sofia");

        Spark::Set(Config::THEME, "light");
        Spark::Set(Config::ASSET_BUNDLES, true);

        Spark::Set(Config::SITE_TITLE, "Default SparkBox Site");
    }

    /**
     * The cache folder of the site: <parent of the app>/sparkcache/<app folder>, created when missing.
     * When the user of the web server can not create it or write in it (the folder above belongs to another user),
     * a folder of the site in the system temp folder - logged, the site keeps working; an exception only if that
     * one fails too
     * @return string
     * @throws Exception
     */
    final static public function CachePath() : string
    {
        $appPath = (string)Spark::Get(Config::APP_PATH);
        $appFolder = basename($appPath);
        $result = dirname($appPath) . DIRECTORY_SEPARATOR . "sparkcache" . DIRECTORY_SEPARATOR . $appFolder;

        if (Spark::UsableFolder($result)) return $result;

        $fallback = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "sparkcache-" . Spark::Hash($appPath, "xxh3", 8) . DIRECTORY_SEPARATOR . $appFolder;
        Debug::ErrorLog("Cache folder '$result' can not be created or written by this process (uid "
            . (function_exists("posix_geteuid") ? posix_geteuid() : getmyuid()) . ") - using '$fallback'. Create it writable for the web server: mkdir -p $result; chmod 0777 $result");
        if (Spark::UsableFolder($fallback)) return $fallback;

        throw new Exception("Unable to create cache folder: " . $result);
    }

    /**
     * A folder that exists (created when missing) and this process can write in
     */
    final static public function UsableFolder(string $folder) : bool
    {
        if (!is_dir($folder)) {
            @mkdir($folder, 0777, true);
            if (!is_dir($folder)) return false;
        }
        return is_writable($folder);
    }

    static private function CheckStatic(string $name) : void
    {
        if (isset(Spark::$constDefines[$name])) {
            throw new Exception("Static '$name' already assigned");
        }
    }

    final static public function SetObject(string $name, object|array|null $object, bool $isStatic=false) : void
    {
        Spark::CheckStatic($name);
        Spark::$defines[$name] = $object;
        if ($isStatic) {
            Spark::$constDefines[$name] = true;
        }
    }

    final static public function GetObject(string $name, object|array|null $default=null) : object|array|null
    {
        return Spark::$defines[$name] ?? $default;
    }

    /**
     * Assign global variable. If static is set value can be set only once.
     * @param string $name
     * @param string|float|int|bool $value
     * @param bool $isStatic
     * @return void
     * @throws Exception
     */
    final static public function Set(string $name, string|float|int|bool $value, bool $isStatic=false) : void
    {
        Spark::CheckStatic($name);
        Spark::$defines[$name] = $value;
        if ($isStatic) {
            Spark::$constDefines[$name] = true;
        }
    }

    final static public function Get(string $name, string $default="") : string|float|int|bool
    {
        return Spark::$defines[$name] ?? $default;

    }

    final static public function GetBoolean(string $name) : bool
    {
        $result = Spark::Get($name);
        return Marshall::Boolean($result);
    }

    final static public function GetString(string $name) : string
    {
        $result = Spark::Get($name);
        return Marshall::String($result);
    }

    final static public function GetInteger(string $name) : int
    {
        $result = Spark::Get($name);
        return Marshall::Integer($result);
    }

    final static public function GetFloat(string $name) : float
    {
        $result = Spark::Get($name);
        return Marshall::Float($result);
    }


    /**
     * True if '$className' is a plain PHP class name (letters, digits, underscore, not starting with a digit).
     * Use before a class name from a request ends up in a file path or a loader call - rejects '/', '.', '..'
     * @param string $className
     * @return bool
     */
    final static public function ValidClassName(string $className) : bool
    {
        return (bool)preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $className);
    }

    /**
     * File name extension for a MIME type - common web and office types. Empty string if unknown.
     * @param string $mime
     * @return string extension without the dot
     */
    final static public function MimeExtension(string $mime) : string
    {
        $mime = strtolower(trim(explode(";", $mime)[0]));
        $map = array(
            "image/webp" => "webp", "image/jpeg" => "jpg", "image/jpg" => "jpg", "image/png" => "png",
            "image/gif" => "gif", "image/svg+xml" => "svg", "image/avif" => "avif",
            "application/pdf" => "pdf", "application/zip" => "zip", "application/json" => "json",
            "text/plain" => "txt", "text/csv" => "csv", "text/html" => "html", "application/xml" => "xml", "text/xml" => "xml",
            "application/msword" => "doc", "application/vnd.ms-excel" => "xls", "application/vnd.ms-powerpoint" => "ppt",
            "application/vnd.openxmlformats-officedocument.wordprocessingml.document" => "docx",
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" => "xlsx",
            "application/vnd.openxmlformats-officedocument.presentationml.presentation" => "pptx",
            "application/vnd.oasis.opendocument.text" => "odt", "application/vnd.oasis.opendocument.spreadsheet" => "ods",
            "audio/mpeg" => "mp3", "video/mp4" => "mp4", "video/webm" => "webm",
        );
        return $map[$mime] ?? "";
    }

    /**
     * The algorithm of Spark::CryptoHash() - one place to move to a stronger one (sha512 ...)
     */
    const string CRYPTO_ALGORITHM = "sha256";

    /**
     * The hashing of the framework - keys, versions, cache names: fast, not cryptographic (xxh3, 16 hex characters).
     * Tokens and secrets use Spark::CryptoHash().
     * @param string $data
     * @param string $algorithm Default algorithm xxh3 (a protocol that fixes its algorithm names it here)
     * @param int $length The first '$length' characters of the hash (0 - all of it)
     * @return string
     */
    final static public function Hash(string $data, string $algorithm="xxh3", int $length=0) : string
    {
        $hash = hash($algorithm, $data);
        return ($length > 0) ? substr($hash, 0, $length) : $hash;
    }

    /**
     * Cryptographic hashing - the stored form of tokens (reset links ...): Spark::CRYPTO_ALGORITHM.
     * Moving the default to another algorithm makes the hashes stored before it unknown - fine for short-lived
     * tokens; something kept longer stores its algorithm with it.
     * @param string $data
     * @param int $length The first '$length' characters of the hash (0 - all of it)
     * @return string
     */
    final static public function CryptoHash(string $data, int $length=0) : string
    {
        return Spark::Hash($data, Spark::CRYPTO_ALGORITHM, $length);
    }

    /**
     * Random hex string from a cryptographically secure source - login challenges, auth cookies, reset links,
     * confirmation codes, order references
     * @param int $length number of hex characters
     * @return string
     */
    final static public function RandomToken(int $length) : string
    {
        if ($length < 1) return "";
        return substr(bin2hex(random_bytes((int)ceil($length / 2))), 0, $length);
    }

    /**
     * The Bulgarian streamlined system (Закон за транслитерацията, 2009) - lower case
     */
    const array TRANSLIT_BG = array(
        "а" => "a", "б" => "b", "в" => "v", "г" => "g", "д" => "d", "е" => "e", "ж" => "zh", "з" => "z", "и" => "i",
        "й" => "y", "к" => "k", "л" => "l", "м" => "m", "н" => "n", "о" => "o", "п" => "p", "р" => "r", "с" => "s",
        "т" => "t", "у" => "u", "ф" => "f", "х" => "h", "ц" => "ts", "ч" => "ch", "ш" => "sh", "щ" => "sht", "ъ" => "a",
        "ь" => "y", "ю" => "yu", "я" => "ya",
    );

    /**
     * The ICU transliterators of the languages with an alphabet of their own (two-letter code => ICU id)
     */
    const array TRANSLIT_ICU = array(
        "ru" => "Russian-Latin/BGN", "uk" => "Ukrainian-Latin/BGN", "be" => "Belarusian-Latin/BGN",
        "mk" => "Macedonian-Latin/BGN", "sr" => "Serbian-Latin/BGN", "kk" => "Kazakh-Latin/BGN",
        "ky" => "Kirghiz-Latin/BGN", "mn" => "Mongolian-Latin/BGN", "el" => "Greek-Latin/UNGEGN",
        "ka" => "Georgian-Latin/BGN", "hy" => "Armenian-Latin/BGN", "ar" => "Arabic-Latin/BGN",
        "fa" => "Persian-Latin/BGN", "he" => "Hebrew-Latin/BGN", "az" => "Azerbaijani-Latin/BGN",
        "uz" => "Uzbek-Latin/BGN", "tk" => "Turkmen-Latin/BGN", "ko" => "Korean-Latin/BGN",
    );

    /**
     * The two-letter code of a locale ('bg-bg', 'bg_BG' - 'bg'); the site's (Config::DEFAULT_LOCALE) when null,
     * "en" for none
     */
    final static public function LocaleLanguage(?string $locale = null) : string
    {
        $locale ??= (string)Spark::Get(Config::DEFAULT_LOCALE);
        $code = strtolower(substr(trim($locale), 0, 2));
        return preg_match("/^[a-z]{2}$/", $code) ? $code : "en";
    }

    /**
     * '$text' in Latin letters, lower case, by the rules of its language - the site's (Config::DEFAULT_LOCALE) when
     * not given:
     *  - bg: the Bulgarian streamlined system - 'щ' sht, 'ъ' a, 'ц' ts, 'ия' at the end of a word ia, 'България'
     *    Bulgaria (the law's exception);
     *  - ru, uk, mk, sr, el ... : their ICU transliterator (BGN/PCGN, Greek UNGEGN - Spark::TRANSLIT_ICU);
     *  - then any other letters by ICU (Any-Latin; Latin-ASCII) - 'Café' cafe, Cyrillic on an English site too.
     */
    final static public function Transliterate(string $text, string $language = "") : string
    {
        $text = mb_strtolower($text, "UTF-8");
        if ($language === "") $language = Spark::LocaleLanguage();
        $id = "Any-Latin; Latin-ASCII";
        if ($language === "bg") {
            $text = preg_replace("/(?<!\\p{L})българия(?!\\p{L})/u", "bulgaria", $text);
            $text = preg_replace("/ия(?!\\p{L})/u", "ia", $text);
            $text = strtr($text, Spark::TRANSLIT_BG);
        }
        else if (isset(Spark::TRANSLIT_ICU[$language])) {
            $id = Spark::TRANSLIT_ICU[$language] . "; " . $id;
        }
        $latin = transliterator_transliterate("$id; Lower();", $text);
        return ($latin === false) ? $text : $latin;
    }

    /**
     * '$text' as a part of an address: lower case Latin words and digits joined by '-', transliterated by the rules of
     * '$language' (the site's when not given - Spark::Transliterate). Only the look of an address - the pages find
     * their item by its id and 301 a stale slug to the current one.
     */
    final static public function Slugify(string $text, string $language = "") : string
    {
        $text = preg_replace("/[^a-z0-9\\s-]/", "", Spark::Transliterate($text, $language));
        return trim(preg_replace("/[\\s-]+/", "-", trim($text)), "-");
    }

    /**
     * Escapes a string to be safe for HTML attribute values and element content.
     *
     * Existing entities are kept as they are (no double escaping - imported text may already contain
     * '&amp;' or '&quot;'), everything else is escaped HTML5-safe.
     * The one escaping function of the framework: Component attributes, Component::setText() and markup
     * assembled from data all use it.
     * Safe to use in: attribute values (value="", data-*, title="") and between html tags like <textarea>.
     *
     * @param string $value Input string (possibly previously escaped)
     * @param bool $doubleEncode true: escape every '&', also of an entity already in '$value' - text that is shown
     *                           as it is (a whole HTML document in srcdoc, the values of a mail template)
     * @return string       Escaped string safe for HTML output
     */
    final static public function AttributeValue(string $value, bool $doubleEncode = false) : string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, "UTF-8", $doubleEncode);
    }

    /**
     * '$value' as a JavaScript literal (JSON) for code written into the page - an inline <script>, an onclick=""
     * attribute: '<', '>', '&' and both quotes come out as \u003C, \u003E, \u0026, \u0027, \u0022 - a text holding
     * '</script>' or a quote cannot end the script or the attribute. Letters (Cyrillic) and '/' stay as they are.
     * A value that cannot be encoded (broken UTF-8, a resource) throws - JsonException - instead of writing 'false'.
     *
     * @param mixed $value a string, number, boolean, null or an array / JsonSerializable of them
     * @return string the literal - quoted for a string ("name"), as it is for a number ...
     * @throws JsonException
     */
    final static public function ScriptValue(mixed $value) : string
    {
        return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT |
                                   JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    final static public function AttributeName(string $name) : string
    {
        return preg_replace('/[^\w\-:]/', '', $name);
    }

    final static public function ReplaceTags(string $text, string $replacement=" ") : string
    {

        // ----- remove HTML TAGs -----
        $text = preg_replace ('/<[^>]*>/', $replacement, $text);

        // ----- remove control characters -----
        $text = str_replace("\r", $replacement, $text);    // --- replace with empty space
        $text = str_replace("\n", $replacement, $text);   // --- replace with space
        $text = str_replace("\t", $replacement, $text);   // --- replace with space

        // ----- remove multiple spaces -----
        $text = trim(preg_replace('/ {2,}/', $replacement, $text));

        return $text;

    }

    /**
     * The text of HTML: scripts and styles out, a space where a block or line ends ('<p>One</p><p>Two</p>' - 'One Two',
     * not 'OneTwo'), the tags out, the entities as their characters, control characters and runs of spaces as one space.
     * Plain text for feeds, JSON-LD, mail subjects, labels, meta tags - escape it again where it is written.
     * @param string $html
     * @return string
     */
    final static public function PlainText(string $html) : string
    {
        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', " ", $html) ?? $html;
        $text = preg_replace("#<(br|hr|/?(p|div|li|ul|ol|h[1-6]|blockquote|tr|td|th|table|section|article))\b[^>]*>#i", " ", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, "UTF-8");
        //literal '\r\n' of old escaped data, control and format characters, the spaces (also no-break) as one
        $text = str_replace("\\r\\n", " ", $text);
        $text = preg_replace("/[\p{Cc}\p{Cf}\s\x{00A0}]+/u", " ", $text) ?? $text;
        return trim($text);
    }

    final static public function MetaDescription(string $value, int $max_length = -1) : string
    {

        $value = Spark::PlainText($value);
        //longer than max_length: cut to the size, then back to the last space (when there is one)
        if ($max_length > 0 && mb_strlen($value) > $max_length) {
            $value = mb_substr($value, 0, $max_length);
            $space = mb_strrpos($value, " ");
            if ($space !== false && $space > 0) $value = mb_substr($value, 0, $space);
        }
        return $value;
    }

    final static public function DeleteFolder(string $dirPath) : void
    {
        if (!is_dir($dirPath)) {
            throw new RuntimeException("$dirPath must be a directory");
        }
        if (!str_ends_with($dirPath, '/')) {
            $dirPath .= '/';
        }
        $files = glob($dirPath . '*', GLOB_MARK);
        foreach ($files as $file) {
            if (is_dir($file)) {
                Spark::DeleteFolder($file);
            }
            else {
                unlink($file);
            }
        }
        rmdir($dirPath);
    }

    /**
     * '2026-11-25 10:15:00' as '25 ноември 2026, 10:15' - the month in the language of the site (Config::DEFAULT_LOCALE)
     * @param string $date
     * @param bool $time with the time of the day
     * @return string '$date' as it is when it is not a date
     */
    final static public function DateFormat(string $date, bool $time = TRUE) : string
    {
        $stamp = strtotime($date);
        if ($stamp === false) return $date;
        return date("j ", $stamp) . Spark::MonthName((int)date("n", $stamp)) . date(" Y", $stamp) . ($time ? date(", H:i", $stamp) : "");
    }

    /**
     * The name of the month (1 - 12) in the language of the site (Config::DEFAULT_LOCALE): 'ноември', short 'ное'
     * @param int $month
     * @param bool $short
     * @return string
     */
    final static public function MonthName(int $month, bool $short = false) : string
    {
        if ($month < 1 || $month > 12) throw new InvalidArgumentException("Month must be between 1 and 12");
        static $formatters = array();
        $key = Spark::Get(Config::DEFAULT_LOCALE) . ($short ? "-short" : "");
        if (!isset($formatters[$key])) {
            $formatters[$key] = new IntlDateFormatter((string)Spark::Get(Config::DEFAULT_LOCALE), IntlDateFormatter::NONE,
                IntlDateFormatter::NONE, "UTC", IntlDateFormatter::GREGORIAN, $short ? "LLL" : "LLLL");
        }
        $name = $formatters[$key]->format(gmmktime(12, 0, 0, $month, 15, 2000));
        return is_string($name) ? $name : "";
    }

    /**
     * Check if key '$key' of the associative array '$arr' is set and have value equal to '$val'.
     * If $arr is NULL or not specified the $_GET array is used.
     * @param string $key
     * @param string $val
     * @param array|null $arr
     * @return bool
     */
    final static public function strcmp_isset(string $key, string $val, ?array $arr = NULL): bool
    {
        if (!$arr) $arr = $_GET;
        return (isset($arr[$key]) && (strcmp($arr[$key], $val) === 0));
    }


    final static public function SanitizeInput(array|string $value, bool $allowHTML = false) : array|string
    {
        if (is_array($value)) return Spark::SafeArray($value, $allowHTML);
        return Spark::SafeValue($value, $allowHTML);
    }

    static private function SafeArray(array $arr, bool $allowHTML = false) : array
    {
        $safe_ret = array();
        foreach ($arr as $key => $val) {
            if (is_array($val)) {
                $safe_ret[$key] = Spark::SafeArray($val, $allowHTML);
            }
            else {
                $safe_ret[$key] = Spark::SafeValue($val, $allowHTML);
            }
        }
        return $safe_ret;
    }

    private static function SafeValue(string $input, bool $allowHTML = false): string
    {
        include_once("utils/InputSanitizer.php");

        $input = trim($input);

        //$input = html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $nohtml = strip_tags($input);
        //html content check
        if ($input !== $nohtml) {
            // HTML path: preserve allowed formatting, remove dangerous attributes
            if ($allowHTML) {
                $input = InputSanitizer::HTML($input);
            }
            else {
                $input = $nohtml;
            }
        }

        //no SQL keyword filtering here: queries bind their values (PDO), and removing words like 'where',
        //'select' or 'order by' corrupted ordinary text ("Where the Crawdads Sing" -> "the Crawdads Sing")
        return $input;

    }


    final static public function ByteLabel($size) : string
    {
        $filesizename = array(" Bytes", " KB", " MB", " GB", " TB", " PB", " EB", " ZB", " YB");
        return $size ? round($size / pow(1024, ($i = floor(log($size, 1024)))), 2) . $filesizename[$i] : '0 Bytes';
    }


    /**
     * base64 for addresses: '-' '_' instead of '+' '/', no '=' padding
     */
    final static public function Base64URLEncode(string $data) : string
    {
        return rtrim(strtr(base64_encode($data), "+/", "-_"), "=");
    }

    /**
     * @param string $input base64url (Spark::Base64URLEncode)
     * @param bool $strict false on a character outside the alphabet (base64_decode strict)
     */
    final static public function Base64URLDecode(string $input, bool $strict = false) : false|string
    {
        return base64_decode(strtr($input, '-_', '+/'), $strict);
    }

    static private function SiteTitleArray(array $path) : array
    {
        $path = array_reverse($path);
        $title = array();
        foreach ($path as $key => $item) {
            if ($item instanceof MenuItem) {
                //a menu of the code: its translation as written (title case is English - 'ЧЗВ', 'Офиси на куриерите')
                if ($item->needTranslate()) $title[] = strip_tags(tr($item->getName()));
                else $title[] = mb_convert_case(strip_tags($item->getName()), MB_CASE_TITLE, "UTF-8");
            }
            else {
                $title[] = mb_convert_case($item, MB_CASE_TITLE, "UTF-8");
            }
        }
        return $title;
    }

    final static public function SiteTitle(array $path) : string
    {
        $title = Spark::SiteTitleArray($path);

        return implode(Spark::Get(Config::TITLE_PATH_SEPARATOR), $title);
    }

    final static public function isStorageRequest() : bool
    {
        return isset($_GET["StorageRequest"]) || (strcasecmp(Spark::RequestScript(), "storage.php")===0);
    }

    final static public function isJSONRequest() : bool
    {
        return isset($_REQUEST[Config::KEY_JSON_REQUEST]);
    }

    final static public function RequestScript() : string
    {
        return isset($_SERVER['SCRIPT_FILENAME'])
            ? basename($_SERVER['SCRIPT_FILENAME'])
            : 'unknown';
    }

    /**
     * '$value' with the ASCII letters only ('Orders-2' → 'Orders')
     * @param string $value
     * @return string
     */
    final static public function AsciiLetters(string $value) : string
    {
        return preg_replace('/[^A-Za-z]/', '', $value);
    }

    final static public function Split(string $text, string $separator="/"): array
    {
        // Split by / and filter out empty elements
        $parts = array_filter(
            explode($separator, $text),
            fn($segment) => $segment !== ''
        );

        // Re-index the array (optional but cleaner)
        return array_values($parts);
    }

    final static public function ClassChain(object $object) : array
    {
        $class_chain = class_parents($object, false);
        array_pop($class_chain);
        $class_chain = array_reverse($class_chain);
        $class_chain[] = get_class($object);
        return $class_chain;
    }

    final static public function Benchmark(Closure $closure) : float
    {
        $start = microtime(true);
        $closure();
        $end = microtime(true);
        //execution time
        return (float)number_format($end - $start, 4);
    }
}