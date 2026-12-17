<?php

if (!defined("APP_PATH")) throw new Exception("APP_PATH is not defined");

if (file_exists(APP_PATH."/config/boot.php")) include_once(APP_PATH."/config/boot.php");

//crawler rate limit - only when the site config/boot.php defines REQUEST_THROTTLE_USERAGENT (ratelimit.php);
//regular browsers do not load the limiter
if (defined("REQUEST_THROTTLE_USERAGENT")) {
    $userAgent = trim((string)($_SERVER["HTTP_USER_AGENT"] ?? ""));
    if ($userAgent === "" || preg_match("/" . REQUEST_THROTTLE_USERAGENT . "/i", $userAgent)) {
        include_once("ratelimit.php");
        RateLimiter::Boot();
    }
    unset($userAgent);
}

//auto https redirect
include("redirect.php");

//config constants
include_once("config.php");

//Spark config and utility functions
include_once("spark.php");

//debugging helper
include_once("debug.php");

if (getenv("DEBUG_LEVEL", true)!==false) {
    Debug::$traceDepth = intval(getenv("DEBUG_LEVEL", true));
}
if (defined("DEBUG_LEVEL")) {
    Debug::$traceDepth = intval(DEBUG_LEVEL);
}
//Debug::$traceDepth = -1;
Debug::ErrorLog("-");
Debug::ErrorLog("---- NEW REQUEST ----");
Debug::ErrorLog("-");

Spark::Set(Config::SPARKBOX_PATH, realpath(dirname(__DIR__)), true);

//append sparkbox/lib to include_path and loader locations
Spark::IncludePath(Spark::PathParts(Spark::GetString(Config::SPARKBOX_PATH),"lib"), "");

Spark::Initialize();

//call local deployment configuration
if (is_file(APP_PATH."/config/settings.php")) include_once(APP_PATH."/config/settings.php");

//merge get/post into the request array prevent cookie mix in
$_REQUEST = array_merge($_GET, $_POST);

// error_reporting(E_ALL & ~E_WARNING);
error_reporting(E_ALL);

ini_set("display_errors", 1);
//storage (binary) and JSON responses are not read by people - a displayed warning would corrupt the
//image bytes / the JSON and can stop header() from working. Errors are still logged.
if (Spark::isStorageRequest() || Spark::isJSONRequest()) {
    ini_set("display_errors", 0);
}
ini_set("display_startup_errors", 0);

ini_set('intl.default_locale', Locale::canonicalize(Spark::Get(Config::DEFAULT_LOCALE)??"en_US"));
//PHP time zone - PDODriver sets the DB session time_zone to the same zone
//mysql driver uses date.timezone to set the mysql timezone
ini_set("date.timezone", Spark::Get(Config::TIMEZONE));

//disable automatic output buffering this is handled manually in SparkPage
//in php.ini
//ini_get("output_buffering", 0);

//set path and create folder if not exists
Spark::Set(Config::CACHE_PATH, Spark::CachePath(), true);

if (Spark::GetBoolean(Config::PHPMAILER_ENABLED)) {
    //the SMTP login (deploy.php writes it) - without it the mails go with PHP mail(), logged; the pages keep working
    if (is_file(APP_PATH."/config/mailer.php")) {
        require_once(APP_PATH."/config/mailer.php");
    }
    else {
        Debug::ErrorLog("PHPMAILER_ENABLED without config/mailer.php - the mails go with PHP mail() (dist/mailer.php.dist)");
        Spark::Set(Config::PHPMAILER_ENABLED, false);
    }
}

//creating a default connection to DB
if (Spark::GetBoolean(Config::DB_ENABLED)) {
    include_once("dbdriver/DBDriver.php");
    include_once("dbdriver/DBManager.php");

    //fetch local config
    require_once(APP_PATH."/config/dbconfig.php");
}

if (!Spark::isStorageRequest()) {

    ini_set("zlib.output_compression", 1);

    if (Spark::GetBoolean(Config::DB_ENABLED)) {
        include_once("objects/SparkObserver.php");
        SparkEventManager::register(DBDriverEvent::class, new SparkObserver(DBManager::DriverEvent(...)));
    }

    include_once("utils/language.php");
    //a change of the language redirects - before any output (the translator starts at its first use otherwise)
    if (isset($_GET[Translator::KEY_CHANGE_LANGUAGE])) Translator::Instance();

    if (!Spark::isJSONRequest()) {
        include_once("objects/SparkEventManager.php");
        include_once("pages/HTMLHead.php");
        include_once("pages/HTMLBody.php");
        SparkEventManager::register(ComponentEvent::class, HTMLHead::Instance());
        SparkEventManager::register(ComponentEvent::class, HTMLBody::Instance());
    }

    register_shutdown_function(function(){
        include_once("storage/CacheFactory.php");
        CacheFactory::CleanupPageCache();
    });

    include_once("utils/ErrorHandler.php");
    function exception_error_handler(int $errNo, string $errStr, string $errFile, int $errLine) {
        throw new ErrorHandler($errNo, $errStr, $errFile, $errLine);
    }
    //make all errors an exception even the warnings
    //set_error_handler("exception_error_handler", E_ALL);
}


//other libs initialization - allow searching app path last; the features of the site are enabled there (Features)
include_once("features/Features.php");
if (is_file(APP_PATH."/config/include.php")) include_once(APP_PATH."/config/include.php");

//add app include path under class/ folder
Spark::IncludePath(Spark::PathParts(APP_PATH), "class");

//boot complete local app initialization
if (is_file(APP_PATH."/config/app.php")) include_once(APP_PATH."/config/app.php");

if (Spark::isStorageRequest()) {
    include_once("sparkstorage.php");
    exit;
}