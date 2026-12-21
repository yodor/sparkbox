# The site recipe

How a site is built on SparkBox (and sparkstore): what its folders hold, where each kind of change goes, and the
checks it passes. The examples are the live sites:
- saturnosoft.org - a core site with a module of its own;
- the bookshop and mobilevrati - stores with their own pages;
- store-demo - a store with no code of its own.

A new site starts from the deploy tool or from a manifest (README, "Setting up a site"). This page is what comes after:
the site's own code.

The rules in one line each:
- **Change by adding, not by editing a layer.** A site file replaces or patches a layer's file of the same path.
- **Every class through `include_once`** - no autoloader (`tests/check_includes.php`).
- **Sizes in rem, colours from the theme tokens, photos through `Image`.**
- **Texts in English in the code, `tr()`, the site's wording in its language pack.**
- **Secrets stay out of git** (`config/dbconfig.php`, `config/mailer.php`, API accounts).


## The folders of a site

```
<site root>/
  index.php, sparkboot.php, .htaccess     the front controller and the boot (written by the deploy tool)
  config/                                 the settings (below)
  class/                                  the site's code - on the include path as "class/..."
    templates/init.php                    the site init: runs before every module's init
    templates/modules/<module>/           init.php, path/*.php, content/*.php, scripts/*.php - per module
    pages/                                the site's frame (a core site)
    beans/  forms/  components/  utils/   the site's classes
    lang/<code>.php                       the site's language pack
  css/                                    the site's stylesheets (the 'site' CSS layer)
  images/                                 the logo, the favicon, the site's own images
  tests/                                  the site's tests (*.test.php)
  sparkfront, storefront                  links to the layers' public files (made by the deploy tool)
  plugins/<id>                            links to the public files of its plugins (made by the deploy tool)
```

**`config/`** - loaded in this order:

| File | What | In git |
|---|---|---|
| `boot.php` | before anything: `DEBUG_LEVEL`, the crawler rate limit | yes |
| `routes.php` | the modules by address folder: `Module::AddRoute("projects")` | yes |
| `settings.php` | `Spark::Set(Config::...)`: title, locale, theme, mailer, image sizes | yes |
| `include.php` | a store: `sparkstore.php` and `Features::Enable(...)`; the plugins: `Plugins::Enable(...)` | yes |
| `store.php` | a store: `StoreConfig` - the orders e-mail, the currency | yes |
| `manifest.php` | the description of the site (the deploy tool's) and `seed/` | yes |
| `dbconfig.php` | the database connection | **no** |
| `mailer.php` | the SMTP account (PHPMailer) | **no** |
| `plugins/<id>/` | the files a plugin keeps out of its settings (the UniCredit certificate and key) | **no** |

The lines a manifest describes stand in a marked block (`//manifest: begin` ... `//manifest: end`). The deploy tool
writes them, so change the manifest and run `deploy.php --update --write`. The other lines of a file are the site's own.


## The site init: `class/templates/init.php`

Runs at every request, before the module's `init.php` - framed pages, JSON responders, the admin. This is where a
site sets the layer's defaults to its own, with the static setters the layers offer. The bookshop:

```php
Cart::SetDefaultDiscount(new FixedDiscount());                      // its own discount rule
ProductsTape::SetDefaultItemRenderer(new BookshopListItem());       // its own list item
SellableItem::SetDefaultDataParser(new BookshopSellableDataParser());
CatalogParts::Disable(CatalogParts::BRANDS, CatalogParts::VARIANTS); // books: no brands, no variants

StoreFrame::Stylesheet(Spark::Get(Config::LOCAL) . "/css/store.css");
StoreFrame::HomeAction("Начало", Spark::Get(Config::LOCAL) . "/");
StoreFrame::Disable(StoreFrame::PAGE_FOOTER);

ProductListContent::Use("BookshopProductList", "class/templates/modules/products/content/BookshopProductList.php");
ProductDetailsContent::Use("BookshopProductDetails", "class/templates/modules/products/content/BookshopProductDetails.php");
```

Keep it to set-up: no output, no queries that every request does not need.


## The frame

- **A core site** has a page class on `SparkSitePage`, a header, the main menu of Content > Menus, the content and a
  footer. saturnosoft's `class/pages/SaturnoPage.php` gives the logo (`logoURL()`), the line under the name
  (`headerLine()`), the footer text and its stylesheet. Each module's `init.php` names it:
  `$module->pageClass = SaturnoPage::class;`.
- **A store site** uses the store frame (`StorePage`) and sets up its sections with `StoreFrame` in the site init:
  - `Stylesheet()`, `HomeAction()`, `Disable()`;
  - `Use(StoreFrame::HEADER, MyHeader::class)` for a section of its own (a subclass);
  - `StoreFrame::Header()->setVideo(...)`, `StoreFrame::Menu()->setCustomerGroup(false)` for the parts of a section.


## Pages: modules, path files, contents

Every address belongs to a module: a top-level folder (`/projects`), or `main` for the root. A module is a list of
path files (`path/<path>.php`; `/projects/section` is `section.php`, the module's own address is `home.php`), each
configuring a content. `docs/module-engine.md` has the whole engine. For a site:

- **Change a layer's page** - put a file of the same path in the site: `class/templates/modules/<module>/path/<path>.php`.
  - It runs after the layer's (every layer's file of that name runs, the site's last). It patches the
    `TemplateConfig` the layer set: `$config = TemplateConfig::Active();`, then a title, the list fields, or an
    observer on the content.
  - mobilevrati's `store.products.php` relabels the brand 'Partner' and adds a buy price input in a
    `TemplateEvent::CONTENT_INITIALIZED` observer.
  - Wrap an existing observer with `TemplateConfig::WrapObserver()` so the layer's keeps working.
- **Replace a content** - a subclass in `class/templates/modules/<module>/content/`, named in its path file (or with
  `Use()` where the layer offers it: the store's product list and product page).
- **A module of the site's own** (saturnosoft's projects):
  1. the tables: a `DBTableBean` per table in `class/beans/`. Their create strings are the schema; the deploy tool
     creates them;
  2. the route: `Module::AddRoute("projects")` in `config/routes.php`;
  3. `class/templates/modules/projects/init.php`:
     - the frame;
     - the addresses with ids (`$module->addPattern("([0-9]+)/(.*)", "view", "prjID")`);
     - the old addresses (`addRedirect`);
  4. the path files, and their contents in `content/` (a list on an `ItemView` of the bean's query, a details view of
     one row);
  5. the admin (below); the SEO fields (`SEOInputGroup::AddTo($form)`, `SEOData::Title()`);
  6. the sitemap, if the site has its own (`class/templates/modules/main/scripts/sitemap.xml.php`).
- **A page of text** needs no code: Content > Pages, with its place (`roles`), group and SEO, linked from the menu.


## The admin

- **The menu** - `class/templates/modules/admin/menu.php` runs after the layers' menus:

  ```php
  $menu = SparkAdminPage::Menu() ?? new MenuItemList();
  $projects = new MenuItem("Projects", "projects");
  $projects->append(new MenuItem("Sections", "sections"));
  $menu->prepend($projects);
  SparkAdminPage::SetMenu($menu);
  Template::DisablePath("/content/news");     // a part the site does not use: 404 and out of the menu
  ```

- **The pages** - `class/templates/modules/admin/path/<menu path>.php` (`projects.php`, `projects.sections.php`):
  - `BeanList::Configure(ProjectsBean::class)` for the list (`listFields`, `searchField`, an `iterator` with joins);
  - `BeanEditor::Configure(ProjectsBean::class, ProjectInputForm::class)` when the address has `editID`;
  - `BeanGallery` for photos.

  The forms are `InputForm`s in `class/forms/`. A long settings form gets tabs with
  `$renderer->setGroupTabs(true)` (`FormRenderer`). Lists get the row actions menu, the selection
  (`enableSelection()`) and drag ordering (an `OrderedDataBean`) from the core.
- **Help** - `class/templates/modules/admin/help/<language>/<path>.html` (summary and long). A path without its own
  takes the one above it.


## The look

- **CSS layers.** The site's stylesheets are in the `site` layer (`@layer site { ... }`): they win over the store and
  the core without heavier selectors or `!important`.
- **The theme tokens.** Colours and the font come from the theme (`sparkfront/css/themes/light.css`):
  `--theme-text`, `--theme-background`, `--theme-accent` (and `-light`, `-dark`), `--theme-link`, `--theme-surface`,
  `--theme-error`, `--theme-font-family`. A site sets them in its `:root`. The store adds its own tokens (the page
  width, the grids, the icon colour, the photo fit - sparkstore README).
- **Sizes in rem.** The theme's text size (`--theme-font-size`) is 16px up to a 1920px window and grows to 125% at
  3840px. Everything in rem grows with it, so a wide screen shows the same page larger.
  - Width, height, font-size and grid columns are in rem (`px / 16`).
  - Borders, shadows and small offsets stay in px. So do the media queries: they measure the window.
  - A site that wants no growth sets `--theme-font-size: 100%`.
- **Photos through `Image`** (`setStorageItem()`, `setPhotoSize()`), not a hand-written `<img src=...>`. `Image`
  writes the srcset of the larger enabled sizes, so phones and HiDPI screens get sharp photos. Ask by name:
  `ImageSize::Thumbnail`, `StoreImageSize::Item`. A size the site needs is enabled in `config/settings.php`
  (`ImageSizes::Enable(...)`).
- **Phones.** The admin and the frames handle them. A site's own layout checks 390px.


## Texts

The code is in English, through `tr("...")`. The site's pack `class/lang/<code>.php` (`return array('English' =>
'Български', ...)`) holds its own texts and its own wording of the layers' texts; a later layer wins. The site's
language is `Config::DEFAULT_LOCALE`. `php sparkbox/tools/lang.php bg --store=sparkstore/lib --site=<site root>`
lists every text without a translation.


## Tests and checks

- `php sparkbox/tests/check_includes.php <site root> [sparkstore/lib] [sparkplugins]` - every class a file uses is
  included (the site's and, when it enables some, the plugins'). Run it after every change.
- The site's tests: `tests/*.test.php`, run with `php sparkbox/tests/run.php --dir=<site root>/tests` and the
  settings in the environment (`SPARK_SITE_DSN`, `SPARK_ADMIN_EMAIL` / `SPARK_ADMIN_PASSWORD`; see
  `tests/README.md`).
  - Read-only smoke tests of the pages and the admin paths: no notices, the right status, the old addresses redirect.
  - A save in an editor.
- After a deploy or an address change: purge the hosting cache / CDN - it keeps the 301s.


## Checklist of a new site

1. A brief (`docs/site-brief.md`) → a manifest → `deploy.php --validate --manifest=...` → the site
   (`--manifest` / `--install`).
2. The face:
   - the theme tokens and the logo;
   - a core site: its page class;
   - a store: the `StoreFrame` setup.
3. The catalog parts it does not use (a store), its features (shop, fast order) and plugins (the credit buttons -
   sparkplugins next to sparkbox; their settings in Settings > Plugins).
4. Its own modules and admin pages; the texts and the help.
5. `check_includes`, `lang.php`, its tests; the robots.txt sitemap line; Settings > SEO; Settings > Mails (a test send).
6. The DNS, the SSL and the CDN in the hosting panel. Its repository holds the code and the manifest, never the secrets.
