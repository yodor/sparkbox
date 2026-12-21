<?php
include_once("features/Plugins.php");
include_once("templates/content/ConfigEditor.php");
include_once("templates/modules/admin/content/PluginsContent.php");

//the plugins of the site (Plugins) - ?plugin=<id>: its settings (its form, ConfigBean section plugin_<id>)
$id = (string)($_GET["plugin"] ?? "");
$form = Plugins::Enabled($id) ? Plugins::SettingsForm($id) : null;
if ($form instanceof InputForm) {
    $config = ConfigEditor::Configure(Plugins::Section($id), get_class($form));
    $config->title = tr(Plugins::All()[$id]->title !== "" ? Plugins::All()[$id]->title : $id);
}
else {
    $config = PluginsContent::Configure();
    $config->title = tr("Plugins");
    $config->clearNavigation = true;
}
