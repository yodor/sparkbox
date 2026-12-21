<?php
include_once("features/Features.php");
include_once("forms/InputForm.php");

/**
 * Plugins - features from outside the layers: a folder of the sparkplugins checkout (Config::PLUGINS_PATH, default
 * 'sparkplugins' next to sparkbox) laid out like a feature (feature.php, templates/, mails/, lang/, its classes),
 * plus 'public/' (its css, js, images - linked into the site as plugins/<id> by the deploy tool). Its classes are
 * included by the plugin's folder ('unicredit/UniCreditPaymentButton.php' - the plugins path is on the include
 * path). The site enables
 * the plugins it uses in config/include.php, after its layers and features:
 *
 *   include_once("features/Plugins.php");
 *   Plugins::Enable("unicredit", "tbi");
 *
 * Enabled, a plugin is an enabled feature: one more loader location (its module files, admin pages, menu.php,
 * templates/init.php - where it registers itself in the layers' registries, ProductButtons of the store -, mails and
 * language packs are found like those of a layer). Its settings (Feature::$settings - a form) are edited in
 * Settings > Plugins and kept in the ConfigBean section 'plugin_<id>' (Plugins::Config()).
 */
class Plugins
{
    /**
     * @var array<string, Feature> the enabled plugins by id, in their order
     */
    protected static array $enabled = array();

    private function __construct()
    {
    }

    /**
     * The folder of the plugins
     */
    public static function Path() : string
    {
        $path = (string)Spark::Get(Config::PLUGINS_PATH);
        if ($path === "") $path = dirname(rtrim((string)Spark::Get(Config::SPARKBOX_PATH), "/")) . "/sparkplugins";
        return rtrim($path, "/");
    }

    /**
     * Register and enable the plugins '$ids' (the folders of the plugins path) - in config/include.php
     * @throws Exception no such plugin, its layer or required features missing, called after the site location
     */
    public static function Enable(string ...$ids) : void
    {
        //the classes of a plugin are included by their folder: include_once("unicredit/UniCreditPaymentButton.php")
        $path = Plugins::Path();
        if (is_dir($path) && !in_array($path, explode(PATH_SEPARATOR, get_include_path()), true)) {
            set_include_path(get_include_path() . PATH_SEPARATOR . $path);
        }
        foreach ($ids as $id) {
            if (isset(Plugins::$enabled[$id])) continue;
            if (!preg_match("/^[a-z][a-z0-9_]*$/", $id)) throw new Exception("Plugin: a name like 'unicredit' - '$id'");
            $folder = Plugins::Path() . "/" . $id;
            if (!is_dir($folder)) throw new Exception("Plugin '$id' not found in " . Plugins::Path());
            $feature = Features::Register($folder);
            if ($feature->id !== $id) throw new Exception("Plugin '$id': its feature.php names '{$feature->id}'");
            Features::Enable($id);
            Plugins::$enabled[$id] = $feature;
        }
    }

    public static function Enabled(string $id) : bool
    {
        return isset(Plugins::$enabled[$id]);
    }

    /**
     * The enabled plugins by id
     * @return array<string, Feature>
     */
    public static function All() : array
    {
        return Plugins::$enabled;
    }

    /**
     * The address of the public files of the plugin '$id' (its public/ folder, linked as plugins/<id>)
     */
    public static function URL(string $id) : string
    {
        return Spark::Get(Config::LOCAL) . "/plugins/" . $id;
    }

    /**
     * The settings of the plugin '$id' (Settings > Plugins) - the ConfigBean of its section
     */
    public static function Config(string $id) : ConfigBean
    {
        include_once("beans/ConfigBean.php");
        $config = ConfigBean::Factory();
        $config->setSection(Plugins::Section($id));
        return $config;
    }

    public static function Section(string $id) : string
    {
        return "plugin_" . $id;
    }

    /**
     * The settings form of the plugin '$id' - null when it has none
     * @throws Exception the form file or class is missing
     */
    public static function SettingsForm(string $id) : ?InputForm
    {
        $feature = Plugins::$enabled[$id] ?? null;
        if (is_null($feature) || $feature->settings === "") return null;
        $file = $feature->folder . "/forms/" . $feature->settings . ".php";
        if (!is_file($file)) throw new Exception("Plugin '$id': no settings form $file");
        include_once($file);
        $class = $feature->settings;
        if (!class_exists($class, false) || !is_subclass_of($class, InputForm::class)) throw new Exception("Plugin '$id': '$class' is not an InputForm");
        return new $class();
    }
}
