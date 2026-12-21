<?php
/**
 * Plugins: a folder of the plugins path enabled as a feature - the include path, the checks of the name and the
 * folder, the settings form and section, the address of its public files; the manifest 'plugins' key
 */
include_once("features/Plugins.php");
include_once("deploy/SiteManifest.php");

function pluginThrows(Closure $code, string $message) : void
{
    try {
        $code();
    }
    catch (Exception $e) {
        assertTrue(str_contains($e->getMessage(), $message), "message: " . $e->getMessage());
        return;
    }
    throw new Exception("no exception - expected '$message'");
}

test("plugins: enabled from the plugins path - its classes by folder, its settings form and section, its public address", function () {
    $path = TestCachePath() . "/plugins";
    @mkdir("$path/tplug/forms", 0777, true);
    @mkdir("$path/wrongid", 0777, true);
    file_put_contents("$path/tplug/feature.php", "<?php\nreturn new Feature(id: 'tplug', title: 'Test plugin', version: '1.2', description: 'A test', settings: 'TplugConfigForm');\n");
    file_put_contents("$path/tplug/forms/TplugConfigForm.php", "<?php\ninclude_once('forms/InputForm.php');\nclass TplugConfigForm extends InputForm {}\n");
    file_put_contents("$path/tplug/TplugHelper.php", "<?php\nclass TplugHelper {}\n");
    file_put_contents("$path/wrongid/feature.php", "<?php\nreturn new Feature(id: 'other');\n");
    Spark::Set(Config::PLUGINS_PATH, $path);

    assertSame($path, Plugins::Path(), "the path of the setting");
    pluginThrows(fn() => Plugins::Enable("Bad-Name"), "a name like");
    pluginThrows(fn() => Plugins::Enable("missing"), "'missing' not found");
    pluginThrows(fn() => Plugins::Enable("wrongid"), "its feature.php names 'other'");

    Plugins::Enable("tplug");
    Plugins::Enable("tplug"); //once
    assertTrue(Plugins::Enabled("tplug") && Features::Enabled("tplug"), "a plugin is an enabled feature");
    assertSame(array("tplug"), array_keys(Plugins::All()), "listed once");
    assertSame("1.2", Plugins::All()["tplug"]->version, "the version");
    assertTrue(in_array($path, explode(PATH_SEPARATOR, get_include_path()), true), "the plugins path on the include path");
    include_once("tplug/TplugHelper.php");
    assertTrue(class_exists("TplugHelper", false), "its classes included by its folder");

    assertSame("plugin_tplug", Plugins::Section("tplug"), "its config section");
    assertTrue(Plugins::SettingsForm("tplug") instanceof TplugConfigForm, "its settings form");
    assertSame(null, Plugins::SettingsForm("missing"), "no form of a plugin not enabled");
    assertSame(Spark::Get(Config::LOCAL) . "/plugins/tplug", Plugins::URL("tplug"), "its public files");
});

test("plugins: the manifest key - read, written when set, its names checked", function () {
    $manifest = SiteManifest::FromArray(array("version" => 1, "face" => "core", "title" => "T", "plugins" => array("unicredit", "tbi")));
    assertSame(array("unicredit", "tbi"), $manifest->plugins, "read");
    assertSame(array("unicredit", "tbi"), $manifest->toArray()["plugins"] ?? null, "written");
    assertTrue(!array_key_exists("plugins", SiteManifest::FromArray(array("version" => 1, "face" => "core", "title" => "T"))->toArray()), "none - not written");
    pluginThrows(fn() => SiteManifest::FromArray(array("version" => 1, "face" => "core", "title" => "T", "plugins" => array("Bad Name")))->validate(), "Bad Name");
});
