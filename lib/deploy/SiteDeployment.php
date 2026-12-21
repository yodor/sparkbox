<?php
include_once("deploy/SiteManifest.php");

/**
 * The deployment of a site of the core layer: a new site in an empty folder (create) or the SparkBox part of an
 * existing site root again (update). Run from tools/deploy.php of the layer (the store extends it: StoreDeployment).
 *
 * The description of the site - title, folder, database, root administrator, theme, language - comes from the
 * arguments of tools/deploy.php; the manifest of a site (prompt to site) is the saved form of the same description.
 *
 * create: a core site - sparkboot.php, the front controller index.php, the SparkBox block of .htaccess, config/
 * (boot, settings, dbconfig with --db, routes), the frame of the site (class/pages/<Name>Page.php on SparkSitePage,
 * the init.php of its modules), css/site.css (the site layer), robots.txt, .gitignore, the links of the public files
 * (sparkfront); with --db the database is enabled and --admin creates the root administrator (userID 1 - it can not
 * be deleted, suspended or limited).
 *
 * A new site is written from its manifest (--manifest=<file>, else one made from the arguments) and keeps it as
 * config/manifest.php; the lines the manifest describes stand in a marked block of their file (SiteManifest::WriteBlock).
 *
 * check: where the files of the site and its config/manifest.php disagree - nothing is changed.
 *
 * adopt: the manifest of an existing site (config/manifest.php - SiteManifest) read from its config files and site
 * init - shown, or written with --write.
 *
 * install: a site from its own repository - a checkout of it (class/, css/, config/manifest.php ...) on a new server:
 * only what the repository does not hold is written - the missing files (config/dbconfig.php ...), the paths of
 * this server (the .htaccess block), the links, the manifest blocks, the tables (also of the site's own beans), the
 * root administrator, the seed. A file of the checkout is never replaced, only its marked blocks.
 *
 * update: the SparkBox part of an existing root - the .htaccess block (the site's own lines stay), the front
 * controller, config/routes.php from the module links when there is none, the module links removed
 * (--remove-links), the public file links. A dry run unless --write.
 */
class SiteDeployment
{
    //the description of the site --------------------------------------------------------------------------------
    public string $title = "";
    public string $folder = "";
    public string $dbName = "";
    public string $dbPass = "";
    /**
     * The user of the database when its name is not the database's (--dbuser) - else the database name
     */
    public string $dbUser = "";
    public string $dbHost = "localhost";
    public string $dbPort = "3306";
    //the SMTP server of config/mailer.php (--smtp=<host>[:<port>]) and the password of the sender mailbox
    public string $smtpHost = "smtp.hostinger.com";
    public int $smtpPort = 465;
    public string $smtpPassword = "";
    public string $adminEmail = "";
    public string $adminPass = "";
    public string $theme = "light";
    //two-letter (ISO 639-1) - the locale follows it unless --locale is given
    public string $languageCode = "en";
    public string $locale = "en-us";
    protected bool $localeGiven = false;
    public string $timezone = "Europe/Sofia";

    //the paths as the web server sees them (default: this checkout, the folder)
    public string $sparkboxPath = "";

    /**
     * The plugins of the site (the manifest) - linked as plugins/<id>, enabled in config/include.php
     * @var array<string>
     */
    protected array $plugins = array();

    /**
     * The sparkplugins checkout - --plugins-path=, default next to sparkbox
     */
    protected string $pluginsPath = "";
    public string $appPath = "";

    //update: a dry run unless write; remove the module links; also a site whose root is not the main module
    public bool $update = false;
    public bool $write = false;
    public bool $removeLinks = false;
    public bool $force = false;
    //adopt: write the manifest of an existing site from its files
    public bool $adopt = false;
    //check: compare the files of the site with its manifest
    public bool $check = false;
    //seed: the content of the manifest's seed into an existing site (what is there stays)
    public bool $seed = false;
    //install: a site from a checkout of its repository (its config/manifest.php)
    public bool $install = false;
    //validate: a manifest checked and shown, nothing built (a manifest written from a site brief - docs/site-brief.md)
    public bool $validate = false;
    //a new site from this manifest file
    public string $manifestFile = "";
    protected ?SiteManifest $manifest = null;
    //the arguments describing the site that were given - not together with --manifest
    protected array $described = array();
    //the routes of the manifest (null: the defaults of the tool)
    protected ?array $manifestRoutes = null;

    protected int $changes = 0;
    protected int $warnings = 0;

    public function __construct()
    {
        $this->sparkboxPath = (string)realpath(__DIR__ . "/../..");
    }

    /**
     * The name of the layer in the messages and the usage
     */
    protected function layer() : string
    {
        return "sparkbox";
    }

    public function usage() : string
    {
        $tool = $this->layer() . "/tools/deploy.php";
        return "Usage:\n"
            . "  php $tool --title=\"Site Title\" --folder=<empty folder> [--db=<name>:<password>] [--dbuser=<user>]\n"
            . "        [--dbhost=<host>[:<port>]] [--smtp=<host>[:<port>]] [--smtp-password=<password>] [--admin=<email>:<password>] [--theme=light] [--language=en] [--locale=en-us]\n"
            . "        [--timezone=Europe/Sofia] [--sparkbox=<path>] [--app=<path>]\n"
            . "      a new site in an empty (or new) folder - the database name is also its user unless --dbuser;\n"
            . "      the host 'localhost' that refuses is tried as 127.0.0.1 (the server sees a socket and TCP as two hosts)\n"
            . "  php $tool --update --folder=<site root> [--write] [--remove-links] [--force] [--sparkbox=<path>] [--app=<path>]\n"
            . "      the SparkBox part of an existing site root again - a dry run without --write\n"
            . "  php $tool --manifest=<file> --folder=<empty folder> [--db=<name>:<password>] [--admin=<email>:<password>] ...\n"
            . "      a new site from a manifest (title, locale, features, routes, settings ...) - kept as " . SiteManifest::FILE . "\n"
            . "  php $tool --install --folder=<checkout> [--db=<name>:<password>] [--admin=<email>:<password>] ...\n"
            . "      a site from a checkout of its repository (" . SiteManifest::FILE . "): only what the repository does not\n"
            . "      hold - the missing files, the paths of this server, the links, the tables, the administrator, the seed\n"
            . "  php $tool --validate --manifest=<file>\n"
            . "      a manifest checked and shown - what a new site from it would be; nothing is built (docs/site-brief.md)\n"
            . "  php $tool --seed --folder=<site root>\n"
            . "      the content of the manifest's seed (pages, menu, config and the layer's: the catalog) - what is there stays\n"
            . "  php $tool --check --folder=<site root>\n"
            . "      where the files of the site and its " . SiteManifest::FILE . " disagree - nothing is changed\n"
            . "  php $tool --adopt --folder=<site root> [--write] [--force]\n"
            . "      the manifest of an existing site (" . SiteManifest::FILE . ") from its files - shown, written with --write\n"
            . "  --plugins-path=<path>: the sparkplugins checkout (the manifest's plugins) - default next to sparkbox\n";
    }

    /**
     * The description from the command line arguments
     * @param array $args
     * @return void
     * @throws Exception
     */
    public function parseArguments(array $args) : void
    {
        foreach ($args as $arg) {
            if (!preg_match("/^--([a-z-]+)(?:=(.*))?$/s", $arg, $m)) throw new Exception("Unknown argument: $arg");
            $name = $m[1];
            $value = $m[2] ?? null;
            $this->argument($name, $value);
        }
        if ($this->validate) {
            if ($this->manifestFile === "") throw new Exception("--validate needs --manifest=<file>");
            if ($this->update || $this->adopt || $this->check || $this->seed || $this->install || $this->folder !== "") throw new Exception("--validate: only --manifest");
            $this->manifest = SiteManifest::Load($this->manifestFile);
            $this->title = $this->manifest->title;
            return;
        }
        if ($this->folder === "") throw new Exception("--folder is required");
        if ((int)$this->update + (int)$this->adopt + (int)$this->check + (int)$this->seed + (int)$this->install > 1) throw new Exception("one of --update, --adopt, --check, --seed, --install");
        if ($this->install && count($this->described) > 0) throw new Exception("--" . implode(", --", $this->described) . ": in the checkout's " . SiteManifest::FILE . ", not on the command line");
        if ($this->manifestFile !== "") {
            if ($this->update || $this->adopt || $this->check || $this->seed || $this->install) throw new Exception("--manifest is for a new site - --update and --check read the site's own " . SiteManifest::FILE);
            if (count($this->described) > 0) throw new Exception("--" . implode(", --", $this->described) . ": in the manifest, not on the command line");
            $this->manifest = SiteManifest::Load($this->manifestFile);
            $this->title = $this->manifest->title;
        }
        if ($this->creating() && trim($this->title) === "") throw new Exception("--title is required");
        //--install takes the database of the folder's config/dbconfig.php when there is one (a deploy stopped at the database)
        $haveConfig = $this->install && is_file($this->folder . "/config/dbconfig.php");
        if ($this->adminEmail !== "" && $this->dbName === "" && !$haveConfig) throw new Exception("--admin needs --db (the administrators are in the database)");
    }

    /**
     * A new site (not --update, --adopt, --check or --seed of an existing one)
     */
    protected function creating() : bool
    {
        return !$this->update && !$this->adopt && !$this->check && !$this->seed && !$this->install && !$this->validate;
    }

    /**
     * One argument - a layer adds its own and calls this for the rest
     * @throws Exception
     */
    protected function argument(string $name, ?string $value) : void
    {
        $pair = function (?string $value, string $what) : array {
            $parts = explode(":", (string)$value, 2);
            if (count($parts) < 2 || $parts[0] === "" || $parts[1] === "") throw new Exception("--$what=<a>:<b> expected");
            return $parts;
        };
        switch ($name) {
            case "title": $this->title = (string)$value; $this->described[] = $name; break;
            case "folder": $this->folder = rtrim((string)$value, "/"); break;
            case "db": [$this->dbName, $this->dbPass] = $pair($value, "db"); break;
            case "dbuser": $this->dbUser = trim((string)$value); break;
            case "smtp":
                $parts = explode(":", (string)$value, 2);
                if (trim($parts[0]) !== "") $this->smtpHost = trim($parts[0]);
                if (isset($parts[1])) $this->smtpPort = (int)$parts[1];
                break;
            case "smtp-password": $this->smtpPassword = (string)$value; break;
            case "dbhost":
                $parts = explode(":", (string)$value, 2);
                $this->dbHost = $parts[0];
                if (isset($parts[1])) $this->dbPort = $parts[1];
                break;
            case "admin":
                [$this->adminEmail, $this->adminPass] = $pair($value, "admin");
                if (!filter_var($this->adminEmail, FILTER_VALIDATE_EMAIL)) throw new Exception("--admin: not an email address");
                break;
            case "theme": $this->theme = (string)$value; $this->described[] = $name; break;
            case "language":
                //the two-letter code ('bg'; the earlier '<name>:<code>' form is understood)
                $parts = explode(":", (string)$value);
                $this->languageCode = strtolower(trim((string)end($parts)));
                if (!preg_match("/^[a-z]{2}$/", $this->languageCode)) throw new Exception("--language: a two-letter code (bg)");
                if (!$this->localeGiven) $this->locale = $this->languageCode . "-" . $this->languageCode;
                $this->described[] = $name;
                break;
            case "locale": $this->locale = (string)$value; $this->localeGiven = true; $this->described[] = $name; break;
            case "timezone": $this->timezone = (string)$value; $this->described[] = $name; break;
            case "sparkbox": $this->sparkboxPath = rtrim((string)$value, "/"); break;
            case "plugins-path": $this->pluginsPath = rtrim((string)$value, "/"); break;
            case "app": $this->appPath = rtrim((string)$value, "/"); break;
            case "update": $this->update = true; break;
            case "write": $this->write = true; break;
            case "remove-links": $this->removeLinks = true; break;
            case "force": $this->force = true; break;
            case "adopt": $this->adopt = true; break;
            case "check": $this->check = true; break;
            case "seed": $this->seed = true; break;
            case "install": $this->install = true; break;
            case "manifest": $this->manifestFile = (string)$value; break;
            case "validate": $this->validate = true; break;
            default: throw new Exception("Unknown argument: --$name");
        }
    }

    /**
     * create or update - false when it stopped
     * @return bool
     */
    public function run() : bool
    {
        try {
            if ($this->validate) return $this->validateManifest();
            if ($this->adopt) return $this->adoptSite();
            if ($this->check) return $this->checkSite();
            if ($this->seed) return $this->seedSite();
            if ($this->install) return $this->installSite();
            return $this->update ? $this->updateSite() : $this->createSite();
        }
        catch (Exception $e) {
            $this->say("\nStopped: " . $e->getMessage());
            return false;
        }
    }

    //output ----------------------------------------------------------------------------------------------------------

    protected function say(string $text) : void
    {
        echo $text . "\n";
    }

    protected function warn(string $text) : void
    {
        $this->warnings++;
        echo "  ! " . $text . "\n";
    }

    /**
     * Write '$content' to '$file' - in update mode only with --write, keeping a copy of the old file
     */
    protected function put(string $file, string $content) : void
    {
        $this->changes++;
        if ($this->update && !$this->write) return;
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
        if ($this->update && is_file($file)) copy($file, $file . ".before-deploy");
        if (file_put_contents($file, $content) === false) throw new Exception("Unable to write $file");
    }

    //create ----------------------------------------------------------------------------------------------------------

    /**
     * A new site in an empty (or new) folder
     * @return bool
     * @throws Exception
     */
    protected function createSite() : bool
    {
        $this->write = true;
        //the manifest first: a refused one leaves no folder behind
        $manifest = $this->newManifest();
        $this->applyManifest($manifest);

        if (file_exists($this->folder)) {
            if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
            $entries = array_diff(scandir($this->folder), array(".", ".."));
            if (count($entries) > 0) throw new Exception("'$this->folder' is not empty - a new site goes into an empty folder (--update for an existing site)");
        }
        else if (!mkdir($this->folder, 0755, true)) {
            throw new Exception("Unable to create '$this->folder'");
        }
        $this->folder = (string)realpath($this->folder);
        if ($this->appPath === "") $this->appPath = $this->folder;

        $this->say("New " . $this->siteKind() . ": '$this->title' in $this->folder" . (($this->manifestFile !== "") ? " - from $this->manifestFile" : ""));
        $this->say("  " . $this->pathsLine());

        $files = $this->siteFiles();
        foreach ($this->manifestFiles($manifest) as $file => [$lines, $isManaged]) {
            $files[$file] = SiteManifest::WriteBlock($files[$file] ?? "", $lines, $isManaged);
        }
        $files["robots.txt"] = $this->robotsText($files["robots.txt"] ?? "", $manifest->host);
        $files[SiteManifest::FILE] = $manifest->toPHP($this->layer() . "/tools/deploy.php");
        //the seed files next to the kept manifest (config/seed/...) - --seed reads them from there later
        foreach ($this->seedFiles($manifest) as $file) {
            $source = dirname((string)realpath($this->manifestFile)) . "/" . $file;
            if (!is_file($source)) throw new Exception("seed file '$file' not found next to the manifest");
            $files["config/" . $file] = (string)file_get_contents($source);
        }

        foreach ($files as $file => $content) {
            $this->put($this->folder . "/" . $file, $content);
            $this->say("  $file");
        }

        $this->say("\nLinks");
        foreach ($this->frontLinks() as $name => $target) $this->link($target, $this->folder . "/" . $name);

        if ($this->dbName !== "") {
            $this->say("\nDatabase '$this->dbName'");
            if ($this->database() && count($manifest->seed) > 0) {
                $this->say("\nSeed");
                $this->seedContent($manifest, $this->folder . "/config");
            }
        }

        $this->say("\nDone" . (($this->warnings > 0) ? " - $this->warnings warning(s) above" : "") . ". Next:");
        $this->say("  - the web root of the domain to this folder (public_html as a link: ln -s $this->folder <public_html>)");
        $this->say("  - " . $this->cacheNote());
        $mail = $this->mailNote($manifest);
        if ($mail !== "") $this->say("  - " . $mail);
        $this->say("  - git init in the folder (.gitignore keeps config/dbconfig.php and the links out)");
        if ($this->adminEmail !== "") $this->say("  - the admin: /admin/ with $this->adminEmail");
        return true;
    }

    /**
     * A site from a checkout of its repository: the files it lacks, the paths of this server, the links, the
     * database - what the checkout holds stays (only its marked blocks are written again)
     * @throws Exception
     */
    protected function installSite() : bool
    {
        if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
        $this->folder = (string)realpath($this->folder);
        if ($this->appPath === "") $this->appPath = $this->folder;
        if (!is_file($this->folder . "/" . SiteManifest::FILE)) {
            throw new Exception("no " . SiteManifest::FILE . " in '$this->folder' - --install is for a checkout of a site repository"
                . " (a new site: --manifest=<file> into an empty folder)");
        }
        $manifest = SiteManifest::Load($this->folder . "/" . SiteManifest::FILE);
        $this->checkManifest($manifest, true);
        $this->applyManifest($manifest);
        $this->write = true;

        $this->say("Install " . $this->siteKind() . ": '$this->title' from the checkout $this->folder");
        $this->say("  " . $this->pathsLine());

        //the files of a new site the checkout lacks (config/dbconfig.php - never in a repository); class/ and css/
        //are the site's own code - what it does not have it does not use
        $this->say("\nFiles the checkout does not hold");
        $files = $this->siteFiles();
        foreach ($this->manifestFiles($manifest) as $file => [$lines, $isManaged]) {
            $files[$file] = SiteManifest::WriteBlock($files[$file] ?? "", $lines, $isManaged);
        }
        $files["robots.txt"] = $this->robotsText($files["robots.txt"] ?? "", $manifest->host);
        $written = 0;
        foreach ($files as $file => $content) {
            if (file_exists($this->folder . "/" . $file) || preg_match("#^(class|css)/#", $file)) continue;
            $this->put($this->folder . "/" . $file, $content);
            $this->say("  $file");
            $written++;
        }
        if ($written === 0) $this->say("  none - all there");
        foreach ($this->seedFiles($manifest) as $file) {
            if (!is_file($this->folder . "/config/" . $file)) $this->warn("seed file 'config/$file' is not in the checkout");
        }

        //the parts of this server: the manifest blocks, the .htaccess paths, the front controller, routes, links
        $index = is_file($this->folder . "/index.php") ? (string)file_get_contents($this->folder . "/index.php") : "";
        $this->updateManifestBlocks($manifest);
        $this->updateHtaccess();
        $this->updateIndex($index);
        $routes = $this->updateRoutes();
        $this->updateLinks($routes);

        if (is_file($this->folder . "/config/dbconfig.php")) {
            $this->say("\nDatabase" . (($this->dbName !== "") ? " '$this->dbName'" : " (config/dbconfig.php of the checkout)"));
            if ($this->database() && count($manifest->seed) > 0) {
                $this->say("\nSeed");
                $this->seedContent($manifest, $this->folder . "/config");
            }
        }
        else {
            $this->say("\nDatabase: none - --db=<name>:<password> (or a config/dbconfig.php) for the tables and the administrator");
        }

        $this->say("\nDone" . (($this->warnings > 0) ? " - $this->warnings warning(s) above" : "") . ". Next:");
        $this->say("  - the web root of the domain to this folder (public_html as a link: ln -s $this->folder <public_html>)");
        $this->say("  - " . $this->cacheNote());
        $mail = $this->mailNote($manifest);
        if ($mail !== "") $this->say("  - " . $mail);
        $this->say("  - the content: the seed of the manifest is in; the rest from the admin or a dump of the live database");
        if ($this->adminEmail !== "") $this->say("  - the admin: /admin/ with $this->adminEmail");
        return true;
    }

    /**
     * The mail of the site: over SMTP (PHPMAILER_ENABLED) the sender mailbox and its password in config/mailer.php
     */
    protected function mailNote(SiteManifest $manifest) : string
    {
        if (!($manifest->settings["PHPMAILER_ENABLED"] ?? false)) return "";
        $file = $this->folder . "/config/mailer.php";
        $content = is_file($file) ? (string)file_get_contents($file) : "";
        if (!preg_match('/PHPMAILER_SMTP_PASSWORD,\s*([\'"])\1\s*\)/', $content)) return "";
        $sender = (string)($manifest->settings["DEFAULT_SERVICE_EMAIL"] ?? "DEFAULT_SERVICE_EMAIL");
        return "the mails go over SMTP: the mailbox $sender in the hosting panel, its password in config/mailer.php"
            . " (--smtp-password=, or edit the file)";
    }

    /**
     * The cache folder of the site - the web server makes it on the first request, in the folder above the site
     */
    protected function cacheNote() : string
    {
        $app = ($this->appPath !== "") ? $this->appPath : $this->folder;
        $cache = dirname($app) . "/sparkcache/" . basename($app);
        if (is_dir($cache)) return "the cache folder: $cache (there already - the web server writes in it)";
        return "the cache folder $cache is made by the site on its first request; if the web server can not write in "
            . dirname($cache, 2) . ": mkdir -p $cache and make it the web server's (chown, or chmod 0777) - else the site"
            . " uses a folder in the system temp and logs it";
    }

    /**
     * The paths of the deployment (as the web server sees them)
     */
    protected function pathsLine() : string
    {
        return "sparkbox: $this->sparkboxPath    app path: $this->appPath";
    }

    /**
     * "core site" / "store site"
     */
    protected function siteKind() : string
    {
        return "core site";
    }

    /**
     * The files of a new site: path => content
     * @return array<string, string>
     */
    protected function siteFiles() : array
    {
        $files = array();
        $files["sparkboot.php"] = (string)file_get_contents($this->sparkboxPath . "/dist/sparkboot.php.dist");
        $files["index.php"] = (string)file_get_contents($this->sparkboxPath . "/modules/main/index.php");
        $files[".htaccess"] = $this->htaccessBlock() . "\n";
        $files["robots.txt"] = (string)file_get_contents($this->sparkboxPath . "/dist/robots.txt.dist");
        $files[".gitignore"] = implode("\n", $this->gitIgnore()) . "\n";
        $files["config/boot.php"] = (string)file_get_contents($this->sparkboxPath . "/dist/boot.php.dist");
        $files["config/settings.php"] = $this->settingsFile();
        if ($this->dbName !== "") $files["config/dbconfig.php"] = $this->dbconfigFile();
        $files["config/mailer.php"] = $this->mailerFile();
        $files["config/routes.php"] = $this->routesFile();
        foreach ($this->frameFiles() as $file => $content) $files[$file] = $content;
        $files["css/site.css"] = $this->siteCss();
        //the logo of the mails (MailView::LOGO_FILES) - the SparkBox logo until the site has its own (or uploads one
        //in the admin: the store's Content > Logo)
        $files["images/logo_mail.png"] = (string)file_get_contents($this->sparkboxPath . "/sparkfront/images/sparkbox/sparkbox-logo-mail.png");
        return $files;
    }

    /**
     * The frame of the site: its page class (on SparkSitePage) and the init.php of its modules that set it
     * @return array<string, string>
     */
    protected function frameFiles() : array
    {
        $page = $this->pageClassName();
        $files = array("class/pages/$page.php" => $this->pageClassFile($page));
        foreach ($this->moduleInits($page) as $module => $content) {
            $files["class/templates/modules/$module/init.php"] = $content;
        }
        return $files;
    }

    protected function gitIgnore() : array
    {
        $lines = array("config/dbconfig.php", "config/mailer.php", "*.before-deploy");
        foreach (array_keys($this->frontLinks()) as $link) $lines[] = "/" . $link;
        return $lines;
    }

    /**
     * The modules of a new site (config/routes.php) - without a database only the main module
     * @return array
     */
    protected function routes() : array
    {
        if (!is_null($this->manifestRoutes)) return $this->manifestRoutes;
        if ($this->dbName === "") return array();
        return array("admin", "pages", "news", "faq");
    }

    /**
     * The links of the public files: name in the site root => target
     * @return array<string, string>
     */
    protected function frontLinks() : array
    {
        $links = array("sparkfront" => $this->sparkboxPath . "/sparkfront");
        //the public files of the plugins: plugins/<id> -> <sparkplugins>/<id>/public
        foreach ($this->plugins as $id) {
            if (is_dir($this->pluginsFolder() . "/$id/public")) $links["plugins/$id"] = $this->pluginsFolder() . "/$id/public";
        }
        return $links;
    }

    /**
     * The page class of the site from its title: "My Site" → MySitePage
     */
    protected function pageClassName() : string
    {
        $words = preg_split("/[^A-Za-z0-9]+/", iconv("UTF-8", "ASCII//TRANSLIT//IGNORE", $this->title) ?: "");
        $name = "";
        foreach ($words as $word) $name .= ucfirst(strtolower($word));
        $name = preg_replace("/^[0-9]+/", "", $name);
        if ($name === "") $name = "Site";
        return $name . "Page";
    }

    protected function settingsFile() : string
    {
        $lines = array(
            "<?php",
            "//the settings of the site - the block from config/manifest.php; secrets and computed values below it",
            "include_once(\"config.php\");",
            "",
        );
        return implode("\n", $lines) . "\n";
    }

    protected function dbconfigFile() : string
    {
        return implode("\n", array(
            "<?php",
            "//the database of the site - keep this file out of git",
            "\$prop = new DBConfig();",
            "\$prop->driverClass = \"PDO\";",
            "\$prop->database = " . var_export($this->dbName, true) . ";",
            "\$prop->user = " . var_export(($this->dbUser !== "") ? $this->dbUser : $this->dbName, true) . ";",
            "\$prop->pass = " . var_export($this->dbPass, true) . ";",
            "\$prop->host = " . var_export($this->dbHost, true) . ";",
            "\$prop->port = " . var_export($this->dbPort, true) . ";",
            "DBManager::Add(\$prop);",
        )) . "\n";
    }

    /**
     * config/mailer.php - the SMTP server (Hostinger's by default) and the password of the sender mailbox
     * (--smtp-password, else empty: set it in the file); never in git
     */
    protected function mailerFile() : string
    {
        return implode("\n", array(
            "<?php",
            "//the SMTP login of the site's mails (PHPMAILER_ENABLED) - keep this file out of git",
            "//the user is DEFAULT_SERVICE_EMAIL (config/settings.php) - the mailbox made in the hosting panel; its password here",
            "Spark::Set(Config::PHPMAILER_SMTP_HOST, " . var_export($this->smtpHost, true) . ");",
            "Spark::Set(Config::PHPMAILER_SMTP_PORT, " . (int)$this->smtpPort . ");",
            "Spark::Set(Config::PHPMAILER_SMTP_PASSWORD, " . var_export($this->smtpPassword, true) . ");",
        )) . "\n";
    }

    protected function routesFile() : string
    {
        return "<?php\n//the modules of the site by their address folder - the root index.php (Module::Route)\n";
    }

    /**
     * The frame of the site: the core site frame (SparkSitePage) with the site css
     */
    protected function pageClassFile(string $class) : string
    {
        $menu = "";
        if ($this->dbName === "") {
            //no database - the menu of the admin (Content > Menus) is not there: the home only
            $menu = "\n    protected function createMenu() : MenuItemList\n    {\n        \$menu = new MenuItemList();\n"
                . "        \$menu->append(new MenuItem(\"Home\", Spark::Get(Config::LOCAL) . \"/\"));\n        return \$menu;\n    }\n";
        }
        return "<?php\ninclude_once(\"pages/SparkSitePage.php\");\n" . (($menu !== "") ? "include_once(\"utils/menu/MenuItem.php\");\n" : "") . "\n"
            . "/**\n * The frame of the site - the core site frame (header, the main menu, the content, the footer) with the site css.\n"
            . " * The page class of the modules of the site (class/templates/modules/<module>/init.php).\n */\n"
            . "class $class extends SparkSitePage\n{\n"
            . "    public function __construct()\n    {\n        parent::__construct();\n"
            . "        \$this->head()->addCSS(Spark::Get(Config::LOCAL) . \"/css/site.css\");\n    }\n"
            . "\n    protected function headerLine() : string\n    {\n        return \"\";\n    }\n"
            . $menu . "}\n";
    }

    /**
     * The init.php of the modules of the site: the page class of the site - module => content
     * @return array<string, string>
     */
    protected function moduleInits(string $class) : array
    {
        $inits = array();
        foreach (array_merge(array("main"), array_diff($this->routes(), array("admin"))) as $module) {
            $inits[$module] = "<?php\n//$module module - the site frame\ninclude_once(\"class/pages/$class.php\");\n\n"
                . "Module::Active()->pageClass = $class::class;\n";
        }
        return $inits;
    }

    protected function siteCss() : string
    {
        return "/*\n * The css of the site - the site layer: it wins over the core and the store. The theme '$this->theme' gives the\n"
            . " * tokens (sparkfront/css/themes/$this->theme.css); set the ones this site changes here.\n */\n"
            . "@layer site {\n\n:root {\n    /* --theme-accent: #b9b3a3; */\n}\n\n}\n";
    }

    //the manifest of a new site, the blocks ---------------------------------------------------------------------------

    /**
     * The face this tool builds (core / store)
     */
    protected function face() : string
    {
        $faces = $this->faces();
        return (string)end($faces);
    }

    /**
     * The settings a new site gets unless its manifest sets them: NAME (Config) / Class::NAME => value
     * @return array<string, mixed>
     */
    protected function defaultSettings() : array
    {
        return array(
            "THEME" => $this->theme,
            "DB_ENABLED" => ($this->dbName !== ""),
            "TRANSLATOR_ENABLED" => false,
            "TIMEZONE" => $this->timezone,
            //authenticated SMTP: mail() from shared hosting lands in spam - config/mailer.php holds the server and the
            //password of the DEFAULT_SERVICE_EMAIL mailbox
            "PHPMAILER_ENABLED" => true,
        );
    }

    /**
     * The features of a new site made from the arguments (the core face: none)
     * @return array<string>
     */
    protected function siteFeatures() : array
    {
        return array();
    }

    /**
     * The manifest of a new site: --manifest (with the default settings it does not set), else made from the
     * arguments - the face of this tool, checked
     * @throws Exception
     */
    protected function newManifest() : SiteManifest
    {
        if (!is_null($this->manifest)) {
            $manifest = $this->manifest;
            $manifest->settings = array_merge($this->defaultSettings(), $manifest->settings);
        }
        else {
            $manifest = new SiteManifest();
            $manifest->face = $this->face();
            $manifest->title = $this->title;
            $manifest->locale = strtolower($this->locale);
            $manifest->features = $this->siteFeatures();
            $manifest->routes = $this->routes();
            $manifest->settings = $this->defaultSettings();
        }
        $this->checkManifest($manifest, true);
        return $manifest;
    }

    /**
     * A manifest this tool can build: its face, known settings, features the face has
     * @param bool $create a new site: only the face of this tool
     * @throws Exception
     */
    protected function checkManifest(SiteManifest $manifest, bool $create) : void
    {
        $manifest->validate();
        if (!in_array($manifest->face, $this->faces(), true) || ($create && $manifest->face !== $this->face())) {
            throw new Exception("the manifest is of the '$manifest->face' face - " . (($manifest->face === "store") ? "sparkstore" : "sparkbox") . "/tools/deploy.php builds it");
        }
        $this->loadSettingClasses();
        $unknown = $manifest->unknownSettings();
        if (count($unknown) > 0) throw new Exception("unknown settings in the manifest: " . implode(", ", $unknown));
        if ($manifest->face === "core" && count($manifest->features) > 0) throw new Exception("features: the store face (config/include.php)");
        foreach ($manifest->plugins as $id) {
            if (!is_file($this->pluginsFolder() . "/$id/feature.php")) throw new Exception("plugin '$id': no $id/feature.php in " . $this->pluginsFolder() . " (--plugins-path=)");
        }
    }

    /**
     * --validate: the manifest as a new site would take it - its face, settings, features, routes, the seed files and
     * the links of the seed menu - and what it describes. Nothing is built, no database is needed.
     * @throws Exception
     */
    protected function validateManifest() : bool
    {
        $manifest = $this->manifest;
        $this->checkManifest($manifest, true);

        //the routes: modules of the layers
        $modules = $this->routeModules();
        foreach ($manifest->routes as $route) {
            if (!in_array($route, $modules, true)) throw new Exception("manifest route '$route': a module - " . implode(", ", $modules));
        }
        //the seed files next to the manifest
        $base = dirname((string)realpath($this->manifestFile));
        foreach ($this->seedFiles($manifest) as $file) {
            SiteManifest::CheckSeedFile($file);
            if (!is_file("$base/$file")) throw new Exception("seed file '$file' not found next to the manifest");
        }
        //the links of the menu: a page or a category of the seed, an address
        $check = function (array $items) use (&$check, $manifest) : void {
            foreach ($items as $item) {
                $this->checkSeedLink((string)$item["link"], $manifest);
                $check($item["items"] ?? array());
            }
        };
        $check($manifest->seed["menu"] ?? array());

        $list = fn(array $values) : string => (count($values) > 0) ? implode(", ", $values) : "-";
        $this->say("The manifest $this->manifestFile - valid");
        $this->say("  face:      $manifest->face (" . $this->layer() . "/tools/deploy.php)");
        $this->say("  title:     $manifest->title");
        $this->say("  host:      " . (($manifest->host !== "") ? $manifest->host : "-"));
        $this->say("  locale:    $manifest->locale (language " . $manifest->language() . ")");
        $this->say("  features:  " . $list($manifest->features));
        $this->say("  catalog:   " . (count($manifest->catalog["disabled"] ?? array()) > 0 ? "without " . $list($manifest->catalog["disabled"]) : "all the parts"));
        $this->say("  routes:    " . $list($manifest->routes));
        $this->say("  settings:  " . $list(array_map(fn($name, $value) => "$name = " . var_export($value, true), array_keys($manifest->settings), $manifest->settings)));
        $seed = $manifest->seed;
        $this->say("  seed:");
        foreach ($seed["pages"] ?? array() as $page) {
            $roles = (array)($page["roles"] ?? array());
            $this->say("    page '" . $page["title"] . "'" . (count($roles) > 0 ? " (" . implode(", ", $roles) . ")" : "") . (isset($page["file"]) ? " - " . $page["file"] : ""));
        }
        $menu = function (array $items, int $level) use (&$menu) : void {
            foreach ($items as $item) {
                $this->say(str_repeat("  ", $level + 2) . "menu '" . $item["title"] . "' -> " . $item["link"]);
                $menu($item["items"] ?? array(), $level + 1);
            }
        };
        $menu($seed["menu"] ?? array(), 0);
        $this->sayLayerSeed($manifest);
        foreach ($seed["config"] ?? array() as $section => $values) {
            $this->say("    config $section: " . implode(", ", array_keys($values)));
        }
        $this->say("\nBuild it: php " . $this->layer() . "/tools/deploy.php --manifest=$this->manifestFile --folder=<empty folder> --db=<name>:<password> --admin=<email>:<password>");
        return true;
    }

    /**
     * The modules a manifest can route (the folders of templates/modules of the layers)
     * @return string[]
     */
    protected function routeModules() : array
    {
        $modules = array();
        foreach (glob($this->sparkboxPath . "/lib/templates/modules/*", GLOB_ONLYDIR) as $folder) $modules[] = basename($folder);
        return $modules;
    }

    /**
     * A link of the seed menu: page:<a seed page title>, an address (/, /contacts, https://...)
     * @throws Exception
     */
    protected function checkSeedLink(string $link, SiteManifest $manifest) : void
    {
        if (str_starts_with($link, "page:")) {
            $titles = array_map(fn($page) => trim((string)$page["title"]), $manifest->seed["pages"] ?? array());
            if (!in_array(trim(substr($link, 5)), $titles, true)) throw new Exception("seed menu link '$link': no such page in the seed");
            return;
        }
        if (!preg_match("#^(/|https?://|mailto:|tel:)#", $link)) throw new Exception("seed menu link '$link': " . $this->linkKinds());
    }

    /**
     * The kinds of seed menu links (the message of a wrong one)
     */
    protected function linkKinds() : string
    {
        return "page:<title>, /<path>, https://...";
    }

    /**
     * The seed of the layer in the --validate summary (the store: the categories)
     */
    protected function sayLayerSeed(SiteManifest $manifest) : void
    {
    }

    /**
     * The classes of the settings (their constants are the setting names)
     */
    protected function loadSettingClasses() : void
    {
        include_once("config.php");
    }

    /**
     * The description of the manifest into the deployment (the page class name, the module inits follow it)
     */
    protected function applyManifest(SiteManifest $manifest) : void
    {
        $this->title = $manifest->title;
        $this->locale = $manifest->locale;
        $this->languageCode = $manifest->language();
        $this->manifestRoutes = $manifest->routes;
        $this->plugins = $manifest->plugins;
    }

    /**
     * The folder of the plugins on this server
     */
    protected function pluginsFolder() : string
    {
        return ($this->pluginsPath !== "") ? $this->pluginsPath : dirname($this->sparkboxPath) . "/sparkplugins";
    }

    /**
     * The block of config/include.php the plugins of the manifest take (none: no line)
     * @return array<string>
     */
    protected function pluginLines(SiteManifest $manifest) : array
    {
        if (count($manifest->plugins) < 1) return array();
        $lines = array("include_once(\"features/Plugins.php\");", "Plugins::Enable(\"" . implode("\", \"", $manifest->plugins) . "\");");
        if ($this->pluginsPath !== "") array_unshift($lines, "Spark::Set(Config::PLUGINS_PATH, \"" . $this->pluginsPath . "\");");
        return $lines;
    }

    /**
     * A line of the plugins block of config/include.php
     */
    protected static function IsPluginLine(string $line) : bool
    {
        return str_starts_with($line, "Plugins::Enable(") || str_starts_with($line, "include_once(\"features/Plugins.php\")")
            || str_starts_with($line, "Spark::Set(Config::PLUGINS_PATH");
    }

    /**
     * The files with a manifest block: file => array(the block lines, fn(string $line) : bool - a line it replaces)
     * @return array<string, array{0: array<string>, 1: Closure}>
     */
    protected function manifestFiles(SiteManifest $manifest) : array
    {
        $settings = array_merge(array("SITE_TITLE" => $manifest->title, "DEFAULT_LOCALE" => $manifest->locale), $manifest->settingsOf("Config"));
        $routes = array();
        foreach ($manifest->routes as $route) $routes[] = "Module::AddRoute(\"$route\");";
        if (count($routes) < 1) $routes[] = "//only the main module (the admin and the other modules need the database)";
        $files = array(
            "config/settings.php" => array(SiteManifest::SettingLines("Config", $settings), fn(string $line) => SiteManifest::IsSettingLine($line, "Config")),
            "config/routes.php" => array($routes, fn(string $line) => str_starts_with($line, "Module::AddRoute(")),
        );
        //the plugins (a core site: config/include.php only when it has some)
        $plugins = $this->pluginLines($manifest);
        if (count($plugins) > 0) $files["config/include.php"] = array($plugins, fn(string $line) => static::IsPluginLine($line));
        return $files;
    }

    /**
     * robots.txt with the sitemap line of '$host' (the host of the manifest) - as it is when there is no host
     */
    protected function robotsText(string $robots, string $host) : string
    {
        if ($host === "") return $robots;
        $line = "Sitemap: https://$host/sitemap.xml";
        $count = 0;
        $robots = (string)preg_replace("/^#?[ \t]*Sitemap:.*$/mi", $line, $robots, 1, $count);
        if ($count === 0) $robots = rtrim($robots) . "\n\n$line\n";
        return $robots;
    }

    /**
     * The files of the site as its manifest writes them: file => array(now, with the manifest) - only the changed
     * @return array<string, array{0: string, 1: string}>
     */
    protected function manifestChanges(SiteManifest $manifest, string $root) : array
    {
        $changes = array();
        foreach ($this->manifestFiles($manifest) as $file => [$lines, $isManaged]) {
            $now = is_file("$root/$file") ? (string)file_get_contents("$root/$file") : "";
            $new = SiteManifest::WriteBlock($now, $lines, $isManaged);
            if ($new !== $now) $changes[$file] = array($now, $new);
        }
        $now = is_file("$root/robots.txt") ? (string)file_get_contents("$root/robots.txt") : "";
        $new = $this->robotsText($now, $manifest->host);
        if ($new !== $now) $changes["robots.txt"] = array($now, $new);
        return $changes;
    }

    /**
     * The manifest of an existing site (config/manifest.php) - null when it has none
     * @throws Exception
     */
    protected function siteManifest(string $root) : ?SiteManifest
    {
        if (!is_file("$root/" . SiteManifest::FILE)) return null;
        $manifest = SiteManifest::Load("$root/" . SiteManifest::FILE);
        $this->checkManifest($manifest, false);
        return $manifest;
    }

    /**
     * --check: the files of the site read as --adopt reads them, against its manifest - false when they disagree
     * @throws Exception
     */
    protected function checkSite() : bool
    {
        if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
        $root = (string)realpath($this->folder);
        $manifest = $this->siteManifest($root);
        if (is_null($manifest)) throw new Exception("no " . SiteManifest::FILE . " - " . $this->layer() . "/tools/deploy.php --adopt --write writes it from the site");
        $this->say("Site: $root - the $manifest->face face, " . SiteManifest::FILE);

        $notes = array();
        $files = new SiteManifest();
        $files->face = $this->siteFace($root);
        $this->readManifest($root, $files, $notes);
        $differences = $manifest->differences($files);
        foreach ($differences as $line) $this->say("  ! $line");

        $blocks = count($this->manifestChanges($manifest, $root));
        if (count($differences) === 0) {
            $this->say("The files agree with the manifest." . (($blocks > 0) ? " ($blocks file(s) without the manifest block yet - --update --write puts it in.)" : ""));
            return true;
        }
        $this->say("\n" . count($differences) . " difference(s): --update --write writes the manifest into the files, --adopt --write --force takes the files into the manifest.");
        return false;
    }

    /**
     * --update: the manifest blocks of the files (a dry run shows the changes)
     */
    protected function updateManifestBlocks(?SiteManifest $manifest) : void
    {
        $this->say("\n0. " . SiteManifest::FILE);
        if (is_null($manifest)) {
            $this->say("  none - " . $this->layer() . "/tools/deploy.php --adopt --write writes it from the site");
            return;
        }
        $changes = $this->manifestChanges($manifest, $this->folder);
        if (count($changes) === 0) $this->say("  the files agree with the manifest");
        foreach ($changes as $file => [$now, $new]) {
            $this->say("  $file:");
            foreach (SiteManifest::LineChanges($now, $new) as $line) $this->say("    $line");
            $this->put($this->folder . "/" . $file, $new);
        }
    }

    //adopt ------------------------------------------------------------------------------------------------------------

    /**
     * The faces this tool builds - the store adds 'store' (a later face: a preset of the layers, e.g. blog, news)
     * @return array<string>
     */
    protected function faces() : array
    {
        return array("core");
    }

    /**
     * The face of an existing site from its files
     */
    protected function siteFace(string $root) : string
    {
        return str_contains(SiteManifest::Source("$root/config/include.php"), "sparkstore.php") ? "store" : "core";
    }

    /**
     * The manifest of an existing site from its files - shown, or written to config/manifest.php with --write
     * @throws Exception
     */
    protected function adoptSite() : bool
    {
        if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
        $root = (string)realpath($this->folder);
        $face = $this->siteFace($root);
        if (!in_array($face, $this->faces(), true)) {
            throw new Exception("'$root' is a $face site - adopt it with the tool of its layer (" . (($face === "store") ? "sparkstore" : $face) . "/tools/deploy.php)");
        }

        $notes = array();
        $manifest = new SiteManifest();
        $manifest->face = $face;
        $this->readManifest($root, $manifest, $notes);
        $manifest->validate();

        $file = $root . "/" . SiteManifest::FILE;
        $php = $manifest->toPHP($this->layer() . "/tools/deploy.php --adopt");
        $this->say("Site: $root - the $face face" . ($this->write ? "" : "   (shown only; --write to save " . SiteManifest::FILE . ")"));
        $this->say("");
        echo $php;
        if (count($notes) > 0) {
            $this->say("\nNot in the manifest:");
            foreach ($notes as $note) $this->say("  - $note");
        }
        if (!$this->write) return true;
        if (is_file($file) && !$this->force) throw new Exception(SiteManifest::FILE . " exists - --force to replace it");
        if (is_file($file)) copy($file, $file . ".before-deploy");
        if (file_put_contents($file, $php) === false) throw new Exception("Unable to write $file");
        $this->say("\nWritten: $file");
        return true;
    }

    /**
     * Read the description of a site from its files into the manifest - a layer reads its own files after this
     * @param string $root
     * @param SiteManifest $manifest
     * @param array $notes what was not taken (secrets, values that are not literal)
     * @return void
     */
    protected function readManifest(string $root, SiteManifest $manifest, array &$notes) : void
    {
        $settings = SiteManifest::ReadSettings("$root/config/settings.php", $notes);
        $manifest->title = (string)($settings["Config::SITE_TITLE"] ?? "");
        if (isset($settings["Config::DEFAULT_LOCALE"])) $manifest->locale = strtolower((string)$settings["Config::DEFAULT_LOCALE"]);
        $this->takeSettings($manifest, $settings, $notes);

        $manifest->features = SiteManifest::ReadCallArguments("$root/config/include.php", "Features::Enable");
        $manifest->plugins = SiteManifest::ReadCallArguments("$root/config/include.php", "Plugins::Enable");
        $manifest->routes = SiteManifest::ReadCallArguments("$root/config/routes.php", "Module::AddRoute");

        //the canonical host: the sitemap line of robots.txt
        if (preg_match("#^Sitemap:\s*https?://([^/\s]+)#mi", is_file("$root/robots.txt") ? (string)file_get_contents("$root/robots.txt") : "", $m)) {
            $manifest->host = strtolower($m[1]);
        }
        else {
            $notes[] = "the host - robots.txt has no Sitemap line";
        }
    }

    /**
     * The settings read from a file into the manifest: the lifted ones out, the secrets out (noted);
     * 'Config::NAME' as 'NAME', the other classes with their name ('StoreConfig::NAME')
     */
    protected function takeSettings(SiteManifest $manifest, array $settings, array &$notes) : void
    {
        foreach ($settings as $name => $value) {
            if (in_array($name, SiteManifest::LIFTED, true)) continue;
            [$class, $constant] = explode("::", $name, 2);
            if (SiteManifest::IsSecret($constant)) {
                $notes[] = "$name - a secret, it stays in the settings file";
                continue;
            }
            $manifest->settings[($class === "Config") ? $constant : $name] = $value;
        }
    }

    //the database ----------------------------------------------------------------------------------------------------

    /**
     * Connect with config/dbconfig.php and create the root administrator (--admin)
     */
    protected function database() : bool
    {
        if (!$this->connect()) {
            //the files are written - the rest (tables, administrator, seed) from the same folder once it connects
            $this->warn("then: php " . $this->layer() . "/tools/deploy.php --install --folder=$this->folder"
                . (($this->adminEmail !== "") ? " --admin=$this->adminEmail:<password>" : "")
                . " - the tables, the administrator and the seed; the files there stay");
            return false;
        }
        $this->say("  connected");

        $this->createTables();
        $this->databaseDefaults();

        if ($this->adminEmail === "") return true;

        $admins = new AdminUsersBean();
        $count = $admins->query($admins->key());
        $count->stmt->limit(1);
        if ($count->count() > 0) {
            $this->warn("the database has administrators already - the root administrator is not added");
            return true;
        }
        $hash = new PasswordHash($this->adminPass);
        $admins->insert(array(
            "userID" => 1,
            "email" => $this->adminEmail,
            "password" => $hash->getValue(),
            "context" => "",
            "access_level" => "Full Access",
            "fullname" => "Administrator",
        ));
        $this->say("  the root administrator $this->adminEmail (userID 1 - can not be deleted, suspended or limited)");
        return true;
    }

    /**
     * The settings a new site starts with that differ from those an existing site has without them (a layer's): set
     * only when not set - the database of a new site or of an install. Nothing in the core
     */
    protected function databaseDefaults() : void
    {
    }

    /**
     * Connect with config/dbconfig.php of the site - false (warned) without a connection
     */
    protected function connect() : bool
    {
        set_include_path($this->sparkboxPath . "/lib" . PATH_SEPARATOR . $this->folder . PATH_SEPARATOR . get_include_path());
        include_once("config.php");
        include_once("spark.php");
        include_once("debug.php");
        include_once("dbdriver/DBManager.php");
        include_once("dbdriver/PDODriver.php");
        include_once("auth/PasswordHash.php");
        include_once("beans/AdminUsersBean.php");
        include_once("iterators/SelectQuery.php");
        include_once("sql/RawSQLSelect.php");

        Spark::Set(Config::PASSWORD_TYPE, PASSWORD_BCRYPT);
        Spark::SetObject(Config::PASSWORD_OPTIONS, array("cost" => 12));
        if (!is_file($this->folder . "/config/dbconfig.php")) {
            $this->warn("no config/dbconfig.php");
            return false;
        }
        include_once($this->folder . "/config/dbconfig.php");

        try {
            DBManager::Driver();
            return true;
        }
        catch (Exception $e) {
            $error = $e;
        }

        //'localhost' is the socket of the server and 127.0.0.1 is TCP - MySQL / MariaDB match them as two hosts
        //(two accounts of one user, a socket path the PHP of the command line does not know)
        $props = DBManager::Get(DBConfig::DEFAULT_NAME);
        if ($props->host === "localhost") {
            $props->host = "127.0.0.1";
            try {
                DBManager::Driver();
                $file = $this->folder . "/config/dbconfig.php";
                $count = 0;
                $content = preg_replace('/(\$prop->host\s*=\s*)([\'"])localhost\2\s*;/', '${1}\'127.0.0.1\';',
                                        (string)file_get_contents($file), 1, $count);
                if ($count === 1 && file_put_contents($file, $content) !== false) {
                    $this->say("  'localhost' refused (" . $this->connectionError($error) . ") - 127.0.0.1 connects: config/dbconfig.php has it now");
                }
                else {
                    $this->warn("'localhost' refused, 127.0.0.1 connects - set it as the host in config/dbconfig.php");
                }
                return true;
            }
            catch (Exception $e) {
                $props->host = "localhost";
            }
        }

        $this->warn("no connection (" . $error->getMessage() . ")");
        $this->warn($this->connectionHint($error, $props));
        return false;
    }

    /**
     * The MySQL error code of a connection error ('SQLSTATE[HY000] [1044] ...') - 0 if it has none
     */
    protected function connectionCode(Exception $e) : int
    {
        return preg_match('/\[(\d{4})\]/', $e->getMessage(), $match) ? (int)$match[1] : 0;
    }

    protected function connectionError(Exception $e) : string
    {
        $code = $this->connectionCode($e);
        return ($code > 0) ? "error $code" : "no connection";
    }

    /**
     * What to do about a connection error - from its code
     */
    protected function connectionHint(Exception $e, DBConfig $props) : string
    {
        return match ($this->connectionCode($e)) {
            1044 => "the user '$props->user' has no rights on the database '$props->database': in the hosting panel the user"
                    . " is added to that database (hPanel: both names carry the account prefix - u123456789_name; --dbuser="
                    . " when the user's name is not the database's)",
            1045 => "the user '$props->user' or its password is wrong (hPanel: the user name carries the account prefix)",
            1049 => "there is no database '$props->database' - create it in the hosting panel (hPanel: with the account prefix)",
            2002, 2005, 2006 => "no server at '$props->host:$props->port' - the host of the panel: --dbhost=<host>[:<port>]",
            default => "check config/dbconfig.php - the database, the user, the password and the host of the hosting panel",
        };
    }

    //the seed ----------------------------------------------------------------------------------------------------

    /**
     * The files the seed reads (pages) - relative to the manifest
     * @return array<string>
     */
    protected function seedFiles(SiteManifest $manifest) : array
    {
        $files = array();
        foreach ($manifest->seed["pages"] ?? array() as $page) {
            if (isset($page["file"])) $files[] = (string)$page["file"];
        }
        return array_values(array_unique($files));
    }

    /**
     * --seed: the seed of config/manifest.php into the site - what is there already stays
     * @throws Exception
     */
    protected function seedSite() : bool
    {
        if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
        $this->folder = (string)realpath($this->folder);
        $manifest = $this->siteManifest($this->folder);
        if (is_null($manifest)) throw new Exception("no " . SiteManifest::FILE . " - " . $this->layer() . "/tools/deploy.php --adopt --write writes it from the site");
        $this->applyManifest($manifest);
        $this->say("Site: $this->folder - the seed of " . SiteManifest::FILE);
        if (count($manifest->seed) === 0) {
            $this->say("  the manifest has no seed");
            return true;
        }
        if (!$this->connect()) return false;
        $this->seedContent($manifest, $this->folder . "/config");
        return true;
    }

    /**
     * The seed into the database: each item once - a page by its title, a menu item by its link under its parent,
     * a config value by its section and key; what is there (also edited in the admin) is never replaced
     * @param SiteManifest $manifest
     * @param string $baseDir the folder the seed files are relative to
     * @throws Exception
     */
    protected function seedContent(SiteManifest $manifest, string $baseDir) : void
    {
        Spark::Set(Config::DEFAULT_LOCALE, $manifest->locale);
        //the writes of rows with files move their version markers (StorageVersion) under the cache path - never the
        //cache folder of the site: made by the user of this command, the web server could not write in it. The seed
        //only adds rows (new ids, no markers yet) - the site makes their markers itself; these are thrown away
        if (Spark::Get(Config::CACHE_PATH) === "") {
            $cache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "sparkdeploy-" . getmypid();
            Spark::Set(Config::CACHE_PATH, $cache);
            register_shutdown_function(function () use ($cache) {
                if (!is_dir($cache)) return;
                $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS),
                                                       RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($items as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
                @rmdir($cache);
            });
        }
        //the pages and the layer's content first: the menu links to them (page:<title>, category:<names>)
        $this->seedPages($manifest, $baseDir);
        $this->seedLayerContent($manifest, $baseDir);
        $this->seedMenu($manifest);
        $this->seedConfig($manifest);
    }

    /**
     * The content of a layer (the store: the catalog) - before the menu
     * @param SiteManifest $manifest
     * @param string $baseDir the folder the seed files are relative to
     */
    protected function seedLayerContent(SiteManifest $manifest, string $baseDir) : void
    {
    }

    /**
     * A menu link of the seed: 'page:<title>' - the address of the seeded page; another layer adds its own
     * ('category:<names>'); any other link as it is
     * @throws Exception
     */
    protected function seedLink(string $link) : string
    {
        if (!str_starts_with($link, "page:")) return $link;
        include_once("beans/DynamicPagesBean.php");
        include_once("utils/url/DynamicPageURL.php");
        $title = trim(substr($link, 5));
        $pages = new DynamicPagesBean();
        $row = $pages->getResult("item_title", $title, $pages->key());
        if (!is_array($row)) throw new Exception("seed menu link '$link': no such page");
        return DynamicPageURL::Page((int)$row[$pages->key()], $title)->toString();
    }

    /**
     * The pages of the seed: a title once
     * @throws Exception
     */
    protected function seedPages(SiteManifest $manifest, string $baseDir) : void
    {
        include_once("beans/DynamicPagesBean.php");
        $pages = new DynamicPagesBean();
        $added = $present = 0;
        foreach ($manifest->seed["pages"] ?? array() as $page) {
            $title = trim((string)$page["title"]);
            if (is_array($pages->getResult("item_title", $title, $pages->key()))) {
                $present++;
                continue;
            }
            if (isset($page["file"])) {
                $file = $baseDir . "/" . $page["file"];
                if (!is_file($file)) throw new Exception("seed file '{$page["file"]}' not found in $baseDir");
                $content = (string)file_get_contents($file);
            }
            else {
                $content = (string)$page["content"];
            }
            //the places of the site the page takes (DynamicPageRoles - a place no layer registered is noted and kept)
            $roles = is_array($page["roles"] ?? null) ? implode(";", $page["roles"]) : (string)($page["roles"] ?? "");
            $roles = DynamicPageRoles::Parse($roles);
            foreach ($roles as $role) {
                if (!DynamicPageRoles::Known($role)) $this->warn("seed page '$title': the place '$role' is not registered by a layer");
            }
            $pages->insert(array("item_title" => $title, "item_date" => date("Y-m-d"), "visible" => 1, "subtitle" => "",
                                 "content" => $content, "roles" => implode(";", $roles),
                                 "page_group" => DynamicPagesBean::GroupName((string)($page["group"] ?? "")),
                                 "css_class" => implode(" ", DynamicPagesBean::CssClasses((string)($page["css"] ?? "")))));
            $added++;
        }
        $this->seedSay("pages", $added, $present);
    }

    /**
     * The menu of the seed: an item by its link under its parent once (the link as the seed gives it)
     * @throws Exception
     */
    protected function seedMenu(SiteManifest $manifest) : void
    {
        include_once("beans/MenuItemsBean.php");
        $menu = new MenuItemsBean();
        $added = $present = 0;
        $seedMenu = function (array $items, int $parentID) use (&$seedMenu, $menu, &$added, &$present) : void {
            //the items of a level in the order of the seed (a nested set: each one after the ones before)
            foreach ($items as $item) {
                $link = $this->seedLink((string)$item["link"]);
                $menuID = static::SeedFind($menu, array("parentID" => $parentID, "link" => $link));
                if ($menuID > 0) {
                    $present++;
                }
                else {
                    $row = array("menu_title" => trim((string)$item["title"]), "link" => $link, "parentID" => $parentID);
                    foreach (array("seo_title", "seo_description") as $column) {
                        if (isset($item[$column])) $row[$column] = (string)$item[$column];
                    }
                    $menuID = $menu->insert($row);
                    $added++;
                }
                $seedMenu($item["items"] ?? array(), $menuID);
            }
        };
        $seedMenu($manifest->seed["menu"] ?? array(), 0);
        $this->seedSay("menu items", $added, $present);
    }

    /**
     * The config values of the seed: a section key once
     */
    protected function seedConfig(SiteManifest $manifest) : void
    {
        include_once("beans/ConfigBean.php");
        $added = $present = 0;
        foreach ($manifest->seed["config"] ?? array() as $section => $values) {
            $config = new ConfigBean();
            $config->setSection((string)$section);
            foreach ($values as $key => $value) {
                if (!is_null($config->get((string)$key, null))) {
                    $present++;
                    continue;
                }
                $config->set((string)$key, $value);
                $added++;
            }
        }
        $this->seedSay("config values", $added, $present);
    }

    protected function seedSay(string $what, int $added, int $present) : void
    {
        if ($added + $present === 0) return;
        $this->say("  $what: $added added" . (($present > 0) ? ", $present there already (kept)" : ""));
    }

    /**
     * The key of the row of '$bean' matching '$columns' (column => value; null: IS NULL) - 0 for none
     */
    public static function SeedFind(DBTableBean $bean, array $columns) : int
    {
        $query = $bean->query($bean->key());
        foreach ($columns as $column => $value) {
            if (is_null($value)) $query->stmt->where()->expression("$column IS NULL");
            else $query->stmt->where()->match($column, $value);
        }
        $query->stmt->limit(1);
        $query->exec();
        $row = $query->next();
        $query->free();
        return is_array($row) ? (int)$row[$bean->key()] : 0;
    }

    //the tables of the features ----------------------------------------------------------------------------------

    /**
     * The folders of the features of the layers (each feature a folder with its feature.php) - the store adds its own
     * @return array<string>
     */
    protected function featureFolders() : array
    {
        return array();
    }

    /**
     * The features of the layers: id => Feature (read from their feature.php - data only)
     * @return array<string, Feature>
     */
    protected function layerFeatures() : array
    {
        include_once("features/Feature.php");
        $features = array();
        foreach ($this->featureFolders() as $folder) {
            foreach (glob($folder . "/*/feature.php") as $file) {
                $feature = (function (string $file) { return include($file); })($file);
                if ($feature instanceof Feature) $features[$feature->id] = $feature;
            }
        }
        return $features;
    }

    /**
     * The features the site enables (the manifest; a new site from the options: its --features)
     * @return array<string>
     */
    protected function enabledFeatures() : array
    {
        return array();
    }

    /**
     * The beans of the features that are off: class => the feature - their tables are not created (a bean shared with
     * an enabled feature is created)
     * @return array<string, string>
     */
    protected function featureOffBeans() : array
    {
        $enabled = $this->enabledFeatures();
        $off = array();
        $on = array();
        foreach ($this->layerFeatures() as $id => $feature) {
            foreach ($feature->beans as $bean) {
                if (in_array($id, $enabled, true)) $on[$bean] = true;
                else $off[$bean] = $id;
            }
        }
        return array_diff_key($off, $on);
    }

    /**
     * The table of a bean from its create string (the bean file) - "" when it has none
     */
    protected static function BeanTable(string $include) : string
    {
        $file = stream_resolve_include_path($include);
        if ($file === false) return "";
        return preg_match("/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i", (string)file_get_contents($file), $m) ? $m[1] : "";
    }

    /**
     * --update: the tables of the enabled features that are missing - a feature enabled later (the manifest) gets
     * its tables; a dry run names them
     */
    protected function updateFeatureTables(?SiteManifest $manifest) : void
    {
        $this->say("\n5. the tables of the features");
        if (is_null($manifest)) {
            $this->say("  no manifest - the features are not known");
            return;
        }
        $beans = array();
        foreach ($this->layerFeatures() as $id => $feature) {
            if (!in_array($id, $manifest->features, true)) continue;
            foreach ($feature->beans as $bean) $beans[$bean] = $id;
        }
        if (count($beans) === 0) {
            $this->say("  the enabled features own no tables");
            return;
        }
        if (!$this->connect()) return;

        $includes = $this->beanIncludes();
        $missing = array();
        foreach ($beans as $bean => $id) {
            $table = isset($includes[$bean]) ? static::BeanTable($includes[$bean]) : "";
            if ($table === "") {
                $this->warn("$bean ($id): no create string found");
                continue;
            }
            $query = new SelectQuery(new RawSQLSelect("SHOW TABLES LIKE '$table'"));
            $query->exec();
            $exists = ($query->next() !== null);
            $query->free();
            if (!$exists) $missing[$bean] = "$table ($id)";
        }
        if (count($missing) === 0) {
            $this->say("  every table of the enabled features is there");
            return;
        }
        $this->say("  missing: " . implode(", ", $missing));
        $this->changes += count($missing);
        if (!$this->write) return;
        Spark::Set(Config::DEFAULT_LOCALE, $manifest->locale);
        foreach (array_keys($missing) as $bean) {
            include_once($includes[$bean]);
            new $bean();
            $this->say("  created: " . $missing[$bean]);
        }
    }

    /**
     * The beans of the layers: class => include (a later layer replaces a bean of the same name)
     * @return array<string, string>
     */
    protected function beanIncludes() : array
    {
        $beans = array();
        //the site's own beans last (class/beans of a checkout - included as the site includes them, from its root)
        $folders = $this->beanFolders() + array($this->folder . "/class/beans" => "class/beans/");
        foreach ($folders as $folder => $prefix) {
            foreach (glob($folder . "/*.php") as $file) $beans[basename($file, ".php")] = $prefix . basename($file);
        }
        return $beans;
    }

    /**
     * The folders of the beans of the layers: folder => include prefix ("beans/") - the store adds its own
     * @return array<string, string>
     */
    protected function beanFolders() : array
    {
        return array($this->sparkboxPath . "/lib/beans" => "beans/");
    }

    /**
     * The tables of every bean of the layers - a bean creates its table when it is first used, but a query can join
     * a table whose bean was not used yet (the admin product list on a new store): all of them now
     */
    protected function createTables() : void
    {
        //the values a table creation reads (the languages: English and the language of the site)
        Spark::Set(Config::DEFAULT_LOCALE, $this->locale);

        //one file per bean class - a later layer replaces a bean of the same name (the store FAQItemsBean)
        $beans = $this->beanIncludes();
        //the tables of the features that are off are not created (Feature::$beans)
        $off = array_intersect_key($this->featureOffBeans(), $beans);
        $beans = array_diff_key($beans, $off);

        //a view needs the tables it reads - the failed ones again while that creates more
        $created = 0;
        $failed = array();
        do {
            $retry = $failed;
            $failed = array();
            $before = $created;
            foreach ($beans as $class => $include) {
                try {
                    include_once($include);
                    if (!class_exists($class, false)) continue;
                    $reflection = new ReflectionClass($class);
                    if (!$reflection->isInstantiable() || !$reflection->isSubclassOf(DBTableBean::class)) continue;
                    $constructor = $reflection->getConstructor();
                    if ($constructor && $constructor->getNumberOfRequiredParameters() > 0) continue;
                    new $class();
                    $created++;
                    unset($beans[$class]);
                }
                catch (Throwable $e) {
                    $failed[$class] = "$class (" . $e->getMessage() . ")";
                }
            }
        } while (count($failed) > 0 && $created > $before && $failed !== $retry);
        $this->say("  the tables of $created beans");
        if (count($off) > 0) {
            $byFeature = array();
            foreach ($off as $bean => $feature) $byFeature[$feature][] = $bean;
            foreach ($byFeature as $feature => $list) $this->say("  not created - the feature '$feature' is off: " . implode(", ", $list));
        }
        foreach ($failed as $item) $this->warn("not created: $item");
    }

        //links -----------------------------------------------------------------------------------------------------------

    /**
     * The link '$link' to '$target': symlink(), else 'ln -s' as a process, else the command to run by hand
     */
    protected function link(string $target, string $link) : void
    {
        $name = basename($link);
        if (is_link($link) || file_exists($link)) {
            $this->say("  $name - present");
            return;
        }
        if (!file_exists($target)) {
            $this->warn("$name: the target '$target' does not exist");
            return;
        }
        if ($this->update && !$this->write) {
            $this->changes++;
            $this->say("  $name -> $target - to create");
            return;
        }
        $this->changes++;
        //a link in a folder of its own (plugins/<id>)
        if (!is_dir(dirname($link))) @mkdir(dirname($link), 0755, true);
        if (function_exists("symlink") && @symlink($target, $link)) {
            $this->say("  $name -> $target");
            return;
        }
        $command = "ln -s " . escapeshellarg($target) . " " . escapeshellarg($link);
        if (function_exists("exec")) {
            $output = array();
            $code = 1;
            @exec($command . " 2>&1", $output, $code);
            if ($code === 0 && is_link($link)) {
                $this->say("  $name -> $target (ln -s)");
                return;
            }
        }
        $this->warn("$name: links can not be created from PHP here - run:  $command");
    }

    //update ----------------------------------------------------------------------------------------------------------

    /**
     * The SparkBox part of an existing site root again
     * @return bool
     * @throws Exception
     */
    protected function updateSite() : bool
    {
        if (!is_dir($this->folder)) throw new Exception("'$this->folder' is not a folder");
        $this->folder = (string)realpath($this->folder);
        if ($this->appPath === "") $this->appPath = $this->folder;
        $root = $this->folder;

        $this->say("Site: $root" . ($this->write ? "" : "   (dry run - nothing is changed; --write to apply)"));
        $this->say("  " . $this->pathsLine());
        if (!is_file("$root/sparkboot.php")) $this->warn("no sparkboot.php in the site root - copy dist/sparkboot.php.dist");
        if (!is_file("$root/robots.txt")) $this->warn("no robots.txt in the site root - copy dist/robots.txt.dist (the sitemap line: the address of the site)");

        //a site with its own root script (not the main module) does not get the front controller
        $index = is_file("$root/index.php") ? (string)file_get_contents("$root/index.php") : "";
        $mainModule = ($index === "" || str_contains($index, "Module::Route()") || str_contains($index, 'Module::Run("main")'));
        if (!$mainModule && !$this->force) {
            $this->warn("index.php is not the main module (a root script of the site) - the front controller would send its unknown"
                . " addresses there. Nothing changed; --force when the site is on the main module.");
            return false;
        }

        $manifest = $this->siteManifest($root);
        if (!is_null($manifest)) $this->plugins = $manifest->plugins;
        $this->updateManifestBlocks($manifest);
        $this->updateHtaccess();
        $this->updateIndex($index);
        if (!is_null($manifest)) $this->manifestRoutes = $manifest->routes;
        $routes = $this->updateRoutes();
        $this->updateLinks($routes);
        $this->updateFeatureTables($manifest);

        $this->say("\n" . (($this->changes === 0) ? "Nothing to change." : ($this->write ? "$this->changes change(s) made." : "$this->changes change(s) to make - run again with --write.")));
        if ($this->warnings > 0) $this->say("$this->warnings warning(s) above.");
        if ($this->write && $this->changes > 0) $this->say("Copies of the changed files: <file>.before-deploy. OPcache may serve the old index.php for its revalidate time; purge the CDN cache after a change of addresses.");
        return true;
    }

    /**
     * The SparkBox block of .htaccess (dist/htaccess.dist) with the paths of this server
     */
    protected function htaccessBlock() : string
    {
        $template = (string)file_get_contents($this->sparkboxPath . "/dist/htaccess.dist");
        return trim(str_replace(array("_SPARKBOX_LIB_", "_APP_PATH_"), array($this->sparkboxPath . "/lib", $this->appPath), $template));
    }

    protected function updateHtaccess() : void
    {
        $this->say("\n1. .htaccess");
        $block = $this->htaccessBlock();

        //the lines of the template - the same lines in a hand-made file are SparkBox lines (moved into the block)
        $normalize = fn(string $line) : string => preg_replace("/\s+/", " ", trim($line));
        $ours = array();
        foreach (explode("\n", $block) as $line) {
            $line = $normalize($line);
            if ($line === "" || in_array($line, array("RewriteEngine On", "Options +FollowSymLinks"), true)) continue;
            if (str_starts_with($line, "<") || str_starts_with($line, "#")) continue;
            $ours[$line] = true;
        }
        $isOurs = function (string $line) use ($ours, $normalize) : bool {
            $line = $normalize($line);
            if (isset($ours[$line])) return true;
            //the paths of another checkout or the placeholders of the old template
            return (bool)preg_match("/^php_value (include_path|auto_prepend_file) /i", $line);
        };
        //the comments of the old templates (dist/htaccess.dist, modules/main/root.htaccess)
        $oldComment = function (string $line) : bool {
            $line = trim($line);
            if (!str_starts_with($line, "#")) return false;
            return (bool)preg_match("/SparkBox|sparkbox|main module|front controller|storage: images|versioned CSS|so browsers and the CDN|"
                . "Addresses that are not a file|Missing static files|code and configuration folders|PHP settings: web servers|"
                . "them from here|PHP-FPM \/ CGI servers|cp dist\/htaccess|rules of the site root|after the other rewrite/", $line);
        };

        $file = $this->folder . "/.htaccess";
        $current = is_file($file) ? (string)file_get_contents($file) : "";
        //the site lines: the file without its SparkBox block
        $site = preg_replace("/^# BEGIN SparkBox$.*?^# END SparkBox$\n?/ms", "", $current);

        $kept = array();
        $moved = array();
        foreach (explode("\n", $site) as $line) {
            if ($isOurs($line) || $oldComment($line)) {
                if (trim($line) !== "" && !str_starts_with(trim($line), "#")) $moved[] = trim($line);
                continue;
            }
            $kept[] = $line;
        }
        //IfModule sections left empty (or with only RewriteEngine / Options / comments) go too
        $text = implode("\n", $kept);
        do {
            $before = $text;
            $text = preg_replace("/^[ \t]*<IfModule [^>]+>\s*((RewriteEngine On|Options \+FollowSymLinks|#[^\n]*)\s*)*<\/IfModule>[ \t]*\n?/mi", "", $text);
        } while ($text !== $before);
        $text = trim(preg_replace("/\n{3,}/", "\n\n", $text));

        $new = (($text !== "") ? $text . "\n\n" : "") . $block . "\n";
        if ($new === $current) {
            $this->say("  up to date");
            return;
        }
        if (count($moved) > 0) {
            $this->say("  SparkBox lines of the file moved into the block:");
            foreach ($moved as $line) $this->say("    - $line");
        }
        if ($text !== "") $this->say("  the site's own lines kept above the block (" . count(explode("\n", $text)) . " lines)");
        $this->say(($current === "") ? "  written new" : "  the block written");
        $this->put($file, $new);
        if (!$this->write) {
            $this->say("  ---- the new .htaccess ----");
            foreach (explode("\n", rtrim($new)) as $line) $this->say("  | $line");
            $this->say("  ---------------------------");
        }
    }

    protected function updateIndex(string $index) : void
    {
        $this->say("\n2. index.php");
        $controller = (string)file_get_contents($this->sparkboxPath . "/modules/main/index.php");
        if ($index === $controller) {
            $this->say("  up to date (Module::Route)");
            return;
        }
        $this->say("  " . (($index === "") ? "written" : "replaced") . " with the front controller (modules/main/index.php)");
        $this->put($this->folder . "/index.php", $controller);
    }

    /**
     * The module folders of the root: folder => module - links to a module entry folder (also when its target is
     * gone: .../modules/<name>) and folders with an index.php that runs a module
     * @return array<string, string>
     */
    protected function moduleFolders() : array
    {
        $root = $this->folder;
        $folders = array();
        foreach (scandir($root) as $entry) {
            if ($entry[0] === ".") continue;
            if (is_link("$root/$entry") && preg_match('#modules/([a-z0-9_]+)/?$#', (string)readlink("$root/$entry"), $m)) {
                $folders[$entry] = $m[1];
                continue;
            }
            if (!is_dir("$root/$entry")) continue;
            $entryIndex = "$root/$entry/index.php";
            if (!is_file($entryIndex)) continue;
            if (preg_match('/Module::Run\("([a-z0-9_]+)"\)/', (string)file_get_contents($entryIndex), $m)) $folders[$entry] = $m[1];
        }
        return $folders;
    }

    /**
     * config/routes.php - written from the module folders when the site has none; the routes: folder => module
     * @return array<string, string>
     */
    protected function updateRoutes() : array
    {
        $this->say("\n3. config/routes.php");
        $moduleFolders = $this->moduleFolders();
        $routesFile = $this->folder . "/config/routes.php";
        $routes = array();
        if (!is_null($this->manifestRoutes)) {
            //the routes block of the manifest (step 0)
            foreach ($this->manifestRoutes as $route) $routes[$route] = $route;
            $this->say("  routes (the manifest): " . ((count($routes) > 0) ? implode(", ", $routes) : "none"));
        }
        else if (is_file($routesFile)) {
            if (preg_match_all('/Module::AddRoute\(\s*"([^"]+)"\s*(?:,\s*"([^"]+)"\s*)?\)/', (string)file_get_contents($routesFile), $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) $routes[$m[1]] = (($m[2] ?? "") !== "") ? $m[2] : $m[1];
            }
            $this->say("  routes: " . ((count($routes) > 0) ? implode(", ", array_map(fn($f, $n) => ($f === $n) ? $f : "$f -> $n", array_keys($routes), $routes)) : "none"));
        }
        else if (count($moduleFolders) > 0) {
            $lines = array("<?php", "//the modules of the site by their address folder - the root index.php (Module::Route)",
                           "//written by " . $this->layer() . "/tools/deploy.php from the module folders of the root");
            foreach ($moduleFolders as $folder => $name) {
                $lines[] = ($folder === $name) ? "Module::AddRoute(\"$folder\");" : "Module::AddRoute(\"$folder\", \"$name\");";
                $routes[$folder] = $name;
            }
            $this->say("  written from the module folders of the root: " . implode(", ", array_keys($moduleFolders)));
            $this->put($routesFile, implode("\n", $lines) . "\n");
        }
        else {
            $this->warn("no config/routes.php and no module folders - only the main module answers (dist/routes.php.dist)");
        }
        foreach ($moduleFolders as $folder => $name) {
            if (!isset($routes[$folder])) $this->warn("the module folder '$folder' ($name) has no route - it works only while the folder exists");
        }
        return $routes;
    }

    /**
     * The module links the routes answer (--remove-links), the links of the public files
     */
    protected function updateLinks(array $routes) : void
    {
        $this->say("\n4. links");
        $root = $this->folder;
        $moduleFolders = $this->moduleFolders();
        foreach ($moduleFolders as $folder => $name) {
            if (!isset($routes[$folder])) continue;
            $path = "$root/$folder";
            if (!is_link($path)) {
                $this->say("  $folder/ - a real folder (not a link): left; remove it by hand when the route works");
                continue;
            }
            if ($this->removeLinks) {
                $this->say("  $folder -> " . readlink($path) . " - removed (the route answers it)");
                $this->changes++;
                if ($this->write) unlink($path);
            }
            else {
                $this->say("  $folder -> " . readlink($path) . " - can go (--remove-links): the route answers it");
            }
        }
        foreach (scandir($root) as $entry) {
            if ($entry[0] !== "." && is_link("$root/$entry") && !file_exists("$root/$entry") && !isset($moduleFolders[$entry])) {
                $this->warn("'$entry' is a link to nothing (" . readlink("$root/$entry") . ")");
            }
        }
        foreach ($this->frontLinks() as $name => $target) $this->link($target, "$root/$name");
    }
}
