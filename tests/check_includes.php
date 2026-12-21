<?php
/**
 * Strict includes of a site before a deploy: the classes its class/ files use without their include_once
 * (the module contents are no longer loaded by name - a path file includes its content class).
 *
 *   php tests/check_includes.php <site root> [<sparkstore lib>] [<sparkplugins>]
 *
 * The store lib defaults to ../sparkstore/lib next to this sparkbox, when the site uses it (config/include.php).
 * The plugins (sparkplugins, default ../sparkplugins next to this sparkbox) are checked too, when the site enables
 * some (Plugins::Enable in config/include.php).
 * Prints "file: Class" lines; exit code 1 when something is missing.
 */
include_once(__DIR__ . "/harness/includes.php");

$site = realpath((string)($argv[1] ?? ""));
if (!$site || !is_dir("$site/class")) {
    fwrite(STDERR, "usage: php tests/check_includes.php <site root> [<sparkstore lib>] [<sparkplugins>]\n");
    exit(2);
}
$core = realpath(__DIR__ . "/../lib");
$roots = array($core);
$store = realpath((string)($argv[2] ?? "$core/../../sparkstore/lib"));
$include = is_file("$site/config/include.php") ? (string)file_get_contents("$site/config/include.php") : "";
if ($store && str_contains($include, "sparkstore")) $roots[] = $store;
$plugins = realpath((string)($argv[3] ?? "$core/../../sparkplugins"));
$usesPlugins = $plugins && str_contains($include, "Plugins::Enable");
if ($usesPlugins) $roots[] = $plugins;
$roots[] = $site;

$missing = includesMissing($roots, "$site/class");
if ($usesPlugins) {
    foreach (includesMissing($roots, $plugins) as $line) $missing[] = str_replace("$plugins/", "sparkplugins/", $line);
}
foreach ($missing as $line) echo str_replace("$site/", "", $line), "\n";
echo count($missing) ? count($missing) . " missing\n" : "ok\n";
exit(count($missing) ? 1 : 0);
