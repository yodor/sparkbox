<?php
include_once("responders/json/JSONResponder.php");
include_once("templates/Module.php");
include_once("utils/Translator.php");

class TemplateHelpResponder extends JSONResponder
{

    /**
     * Early processing - reads the path from the request
     */
    public static function EarlyProcessing() : bool
    {
        return true;
    }


    public function __construct()
    {
        parent::__construct();
    }

    protected function parseParams(): void
    {
        parent::parseParams();
        if (Module::RequestPath() === "") throw new Exception("No path specified");
    }

    /**
     * Help of the path from the module 'help/<language>/' folders - site, feature, store, core (first found):
     * templates/modules/<module>/help/bg/store.products.html. The language of the site (DEFAULT_LOCALE), else
     * English; a path without its own help takes the help of the path above it (orders.active - orders).
     */
    public function _fetch(JSONResponse $response) : void
    {
        $file = TemplateHelpResponder::HelpFile(Module::FormatPath(Module::RequestPath(), ".", false));
        if ($file !== "") {
            $response->message = (string)file_get_contents($file);
        }
        else {
            $response->message = "<div class='error'>" . tr("Help is not available for this page") . "</div>";
        }
    }

    /**
     * The help file of the module path '$path' (dots: store.products) - "" when there is none
     */
    public static function HelpFile(string $path) : string
    {
        $languages = array_unique(array(Translator::LocaleLanguage((string)Spark::Get(Config::DEFAULT_LOCALE)), "en"));
        $parts = explode(".", $path);
        //the path, then the paths above it - in the site language, then English
        foreach ($languages as $language) {
            $loader = SparkLoader::Factory(Module::Active()->getPrefix() . "/help/" . $language);
            for ($count = count($parts); $count > 0; $count--) {
                $file = $loader->find(implode(".", array_slice($parts, 0, $count)), "html");
                if ($file !== "") return $file;
            }
        }
        return "";
    }

}