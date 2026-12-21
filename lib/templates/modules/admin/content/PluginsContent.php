<?php
include_once("templates/TemplateContent.php");
include_once("features/Plugins.php");
include_once("components/Container.php");
include_once("components/TextComponent.php");
include_once("templates/Module.php");
include_once("utils/url/URLParameter.php");

/**
 * Settings > Plugins: the plugins the site enabled (config/include.php, Plugins::Enable) - each with its version,
 * what it does and the link to its settings (settings.plugins.php?plugin=<id> - its form in a ConfigEditor).
 */
class PluginsContent extends TemplateContent
{
    protected function getContentTitle(): string
    {
        return "Plugins";
    }

    public function initialize(): void
    {
        $e = fn(string $text) : string => Spark::AttributeValue($text);
        $html = "<p class='help'>" . $e(tr("The plugins of the site - parts from outside sparkbox and sparkstore. A plugin is switched on in the site's config/include.php (Plugins::Enable), its public files are linked by the deploy tool.")) . "</p>";
        $plugins = Plugins::All();
        if (count($plugins) < 1) {
            $html .= "<p>" . $e(tr("No plugins are enabled.")) . "</p>";
        }
        else {
            $html .= "<table class='Plugins'><thead><tr><th>" . $e(tr("Plugin")) . "</th><th>" . $e(tr("Version")) . "</th><th>" . $e(tr("Description")) . "</th><th></th></tr></thead><tbody>";
            foreach ($plugins as $id => $feature) {
                $settings = "";
                if ($feature->settings !== "") {
                    $url = Module::PathURL("/settings/plugins");
                    $url->add(new URLParameter("plugin", $id));
                    $settings = "<a class='ColorButton' href='" . $e($url->toString()) . "'>" . $e(tr("Settings")) . "</a>";
                }
                $html .= "<tr><td><strong>" . $e(tr($feature->title !== "" ? $feature->title : $id)) . "</strong><br><code>" . $e($id) . "</code></td>"
                    . "<td>" . $e($feature->version) . "</td><td>" . $e(tr($feature->description)) . "</td><td>" . $settings . "</td></tr>";
            }
            $html .= "</tbody></table>";
        }
        $text = new TextComponent("", "PluginsList");
        $text->setTagName("div");
        $text->setContents($html);
        $this->cmp = $text;
    }
}
