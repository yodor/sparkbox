SparkBox
========

PHP object-oriented library for building CMS, web portals and web applications.

SparkBox is the core layer. It is used as is by sites, and as the base of **sparkstore**
(e-commerce layer, separate repository). A site sits on top of one or both:

```
site (APP_PATH)      class/, config/, index.php (front controller), .htaccess
  └─ sparkstore      lib/store — products, cart, checkout, store admin   (module "store/")
      └─ sparkbox    lib — pages, components, forms, DB, SQL, storage, cache
```

Each layer is a separate checkout. A site points to SparkBox with `include_path`, sparkstore is added
to the include path from the site configuration.

Where to read next:
- [docs/module-engine.md](docs/module-engine.md) - the engine: layers, modules, path files, contents, frames,
  features, CSS layers;
- [docs/site-recipe.md](docs/site-recipe.md) - how a site is built on it;
- [docs/site-brief.md](docs/site-brief.md) - what a new site needs to be described;
- the sparkstore README - the store layer.

Developed using [Kate](https://kate-editor.org/) and [PHPStorm](https://www.jetbrains.com/?from=sparkbox).


Requirements
------------

- PHP 8.3 or newer (typed class constants) — tested with 8.3, 8.4 and 8.5
- Extensions: pdo_mysql, gd, fileinfo, intl (transliteration of slugs), mbstring
- MariaDB or MySQL — load the time zone tables (`mysql_tzinfo_to_sql /usr/share/zoneinfo | mysql mysql`)
  so the DB session follows the configured PHP time zone
- Apache or LiteSpeed with mod_rewrite (and mod_headers for the long caching of versioned CSS / JS)
- OPcache enabled (on Hostinger: per website in the PHP configuration) - a page takes about 2.5 times as
  long without it


Setting up a site
-----------------

**A new site** - from the checkout on the server (SSH), into an empty folder; the web root of the domain is then
pointed to it (public_html as a link):

```
php sparkbox/tools/deploy.php --title="My Site" --folder=/home/<user>/sites/mysite \
    --db=<name>:<password> --admin=<email>:<password>          # a core site
php sparkstore/tools/deploy.php --title="My Shop" --folder=/home/<user>/sites/myshop \
    --db=<name>:<password> --admin=<email>:<password>          # a store site (sparkbox next to sparkstore)
```

It writes the site: `sparkboot.php`, the front controller `index.php` (`Module::Route()`), the SparkBox block of
`.htaccess` (`dist/htaccess.dist` with the paths of the server), `config/` (boot, settings, dbconfig, routes; a
store site also include and store), the frame of the site (a core site: `class/pages/<Name>Page.php` on
`SparkSitePage`; a store site: the `StoreFrame` setup in `class/templates/init.php`), `css/site.css` (the site
layer), `robots.txt` (`dist/robots.txt.dist` - set the sitemap line to the address of the site), `.gitignore`; it links `sparkfront` (and `storefront` - with `symlink()`, else `ln -s`, else
it prints the command); it creates every table of the beans and the root administrator (userID 1 - it can not be
deleted, suspended or limited). The database name is also its user (`--dbhost=` for another host). Options:
`--theme=light`, `--language=en` (two-letter; the locale follows it), `--locale=en-us`, `--timezone=Europe/Sofia`; run it without arguments
for the list. The mail goes through SMTP (PHPMailer) by default: `config/mailer.php` (not in git) gets the server
from `--smtp=<host>[:<port>]` (Hostinger's by default) and the mailbox password from `--smtp-password=`. Without the
file, mails go with `mail()` and are logged.

**The manifest** - every site keeps its description in `config/manifest.php` (in its repo; no secrets, no code):
its face (`core`, `store`), title, host (the sitemap line of `robots.txt`), locale, features, plugins (sparkplugins),
the catalog parts it switches off, routes and settings (the `Spark::Set` lines of `config/settings.php` / `config/store.php` by the name
of the constant). A new site is written from it - `--manifest=<file>` instead of `--title` and the other options of
the site, else one is made from the options - and keeps it. The lines it describes stand in a marked block of their
file (`//manifest: begin` ... `//manifest: end`); the other lines of a file are the site's own.

```
php sparkstore/tools/deploy.php --manifest=shop.manifest.php --folder=<empty folder> --db=<name>:<password> --admin=<email>:<password>
php sparkstore/tools/deploy.php --check --folder=<site root>            # the files against the manifest - nothing changes
php sparkstore/tools/deploy.php --update --write --folder=<site root>   # the manifest into the files (the blocks)
php sparkstore/tools/deploy.php --adopt --write --force --folder=<site root>   # the files into the manifest
```

An existing site without a manifest gets one with `--adopt --write`; its first `--update --write` gathers the lines
into the blocks (their comments go with them; secrets and computed values stay where they are).

**The seed** - the content a new site opens with, written once after its tables and the root administrator
(`--seed` adds what a later manifest brings): `pages` (a title, its text from a file next to the manifest -
`seed/terms.html`, copied to `config/seed/` - or `content`; `roles` - the places of the site it takes such as
`array("terms", "footer_page")` (DynamicPageRoles), `group`, `css`), `menu`
(title, link, `seo_title`, `seo_description`, `items`; a link `page:<title>` or, on a store, `category:<name>/<sub>`
is the address of the seeded page / category), `categories` (a store: a tree of names), `config` (section => key =>
value - `seo` `meta_description`, `store_config` `phone_text` ...). Each item once - a page by its title, a menu
item by its link under its parent, a category by its name under its parent, a value by its key: what is there
(also edited in the admin) is never replaced.

**A site from a brief** - `docs/site-brief.md` is what a "make me a site" request needs to say (the name, the address,
the language, store or not, the pages, the menu, the contacts); a filled brief becomes the manifest and its seed
files (the demo store: `sparkstore/dist/store-demo/brief.md` → `manifest.php`). `--validate --manifest=<file>` checks
a manifest before anything is built - the settings, the routes, the page files, the menu links - and shows the site
it describes.

**A site from its repository** - the repo of a site holds its code and its manifest (`class/`, `css/`,
`config/manifest.php`, `config/seed/` ...); on a new server, in a checkout of it:

```
git clone <the site repo> /home/<user>/sites/mysite
php sparkbox/tools/deploy.php --install --folder=/home/<user>/sites/mysite --db=<name>:<password> --admin=<email>:<password>
```

`--install` writes only what the repository does not hold: the files the checkout lacks (`config/dbconfig.php` -
never in a repository; `class/` and `css/` are the site's own and are not added), the paths of this server (the
`.htaccess` block), the front controller, the manifest blocks, the links, the tables (also of the beans of the site,
`class/beans/`), the root administrator and the seed. A file of the checkout is not replaced, only its blocks; run
again, it finds nothing to do. Moving a live site: `--install`, then the dump of its database (or the dump first -
the tables and the administrators that are there stay).

The tables of a feature (`beans:` in its `feature.php` - the shop: orders, clients' addresses, couriers ...) are
created only when the site enables it; enabling it later in the manifest and `--update --write` creates them. A table that
lacks columns its bean's create string has gets them on the first request (`ALTER TABLE ... ADD COLUMN` - columns are
only added), so a new version of a layer that adds a column needs no upgrade step.

**An existing site** - the SparkBox part again (the `.htaccess` block, the front controller, `config/routes.php`
from the module links, the links): `php tools/deploy.php --update --folder=<site root>` is a dry run, `--write`
applies it, `--remove-links` removes the module links the routes answer. The site's own `.htaccess` lines stay;
changed files keep a copy (`<file>.before-deploy`). `--sparkbox=` and `--app=` give the paths as the web server
sees them. PHP-FPM / CGI servers read `include_path` and `auto_prepend_file` from `.user.ini` instead
(`dist/user.ini.dist`).

**The configuration files** in `APP_PATH/config/` (deploy writes them; all optional except `dbconfig.php` when the
database is enabled). They are loaded in this order:

| File | Purpose |
|---|---|
| `boot.php` | before anything else — `DEBUG_LEVEL`, the crawler rate limit, off unless set (`dist/boot.php.dist`) |
| `routes.php` | the modules of the site by address folder: `Module::AddRoute("admin")` (`dist/routes.php.dist`) |
| `settings.php` | `Spark::Set(Config::...)` values — site title, paths, caches, image scaler, mailer |
| `dbconfig.php` | `DBManager::Add(DBConfig)` connections (`dist/dbconfig.php.dist`) — keep out of git |
| `include.php` | extra include paths (e.g. sparkstore `lib`), the features and plugins of the site |
| `store.php` | a store site: `StoreConfig` (the orders e-mail, the currency) |
| `mailer.php` | the SMTP server and password of PHPMailer - keep out of git |
| `manifest.php` | the description of the site (above), with `seed/` |
| `app.php` | site initialisation after SparkBox is ready |

Site classes go to `APP_PATH/class/`, which is added to the include path — site code includes them as
`include_once("class/pages/MyPage.php")`.

Keep secrets (database, SMTP, payment providers) in files listed in `.gitignore`.


How a request works
-------------------

![Anatomy of a request](docs/anatomy-of-a-request.svg)

Every request is short lived: `sparkboot.php` → `sparkbox.php` bootstrap → configuration → either a
**storage request** (images and files, answered from the storage cache and exits) or a **module**: the front
controller (the site's `index.php`, `Module::Route()`) picks the module by the first folder of the address
(`config/routes.php`; the rest is `main`) and `Module::Run()` authorizes, takes the path file of the requested
path, creates its content in the frame (the page class of the module), processes the input and renders.
The `<head>` is sent before the body is built.

The module engine (layers, init files, path files, contents, frames, the CSS layers) is described in
[docs/module-engine.md](docs/module-engine.md).


Pages and components
--------------------

![Anatomy of rendering](docs/anatomy-of-rendering.svg)

- `Component` — one HTML element. `render()` = `startRender()` (opening tag) → `renderImpl()` (contents)
  → `finishRender()` (closing tag). Override `syncAttrs()` / `finalize()` to map state to attributes
  and structure just before rendering.
- `Container` — a component with child components (`items()`).
- Components announce their CSS/JS with `requiredStyle()` / `requiredScript()`; `HTMLHead` collects
  them when the component is created.
- `AbstractResultView` (`ItemView`, `TableView`) — renders an `IDataIterator` (usually a `SelectQuery`)
  with paging and sorting (`Paginator`). **One** item renderer (`DataIteratorItem`) instance renders
  every row: everything row specific must be set in `setData($row)`.
- Components can be cached as HTML (`setCacheable(true)`, `PAGE_CACHE_ENABLED`).


The page head: title, description, search engines
-------------------------------------------------

![Anatomy of the page head](docs/anatomy-of-the-page-head.svg)

A title or a description set in code is used as it is; an empty one goes through the fallbacks, so a page always
has both:

- **`<title>`** - set in code: `SparkPage::Instance()->setTitle()` in the content's `initialize()` (wins over
  everything), the path file's `$config->title`, the content's `$this->config->title` (a product's or category's SEO
  title, a page's SEO title ...) → the SEO title of the selected menu item (Content > Menu) → the content's own:
  `fallbackTitle()` - by default its name (`getContentTitle()`: 'Контакти', 'Проекти'), a product list 'All
  Products', a page its title → the store frame: the names of the selected menu path → `Config::SITE_TITLE`.
  The content's name is a default, not a title set in code: the menu's SEO group wins over it.
- **`<meta name="description">`** - the content (`setMetaDescription()`) → the SEO description of the selected menu
  item → the content's `fallbackDescription()` (a dynamic page: its text) → Settings > SEO → the title; written as
  plain text of at most 160 characters (`Spark::MetaDescription`).
- **A dynamic page** - its SEO group first, then the SEO group of the menu item that selects it, then its own title
  (`fallbackTitle()`) and text (`fallbackDescription()`).
- The `<h1>` shows the names; the SEO titles go only to `<title>`. SEO inputs: `SEOInputGroup::AddTo($form)`, read
  back with `SEOData::Title()` / `SEOData::Description()`.
- Also in the head: `robots` (the store: index, follow; noindex for not found, search, preview), the canonical
  address (`addCanonicalParameter()`, `Module::RedirectCanonical()`), Open Graph (the store frame, products, pages),
  JSON-LD (`LinkedData`: Organization, Product, CollectionPage, NewsArticle, FAQPage).


Dynamic pages (Content > Pages)
-------------------------------

Besides its title, text and photo a page has:

- **Place on the site** (`roles`) - the places the code looks for, checkboxes in the editor with their description.
  Core registers `terms` (the cookies notice, the registration, the checkout link it -
  `DynamicPageURL::Role(DynamicPageRoles::TERMS)`), the store `footer_page` (the page footer lists them). A layer, a
  feature or a site adds its own: `DynamicPageRoles::Register("returns", "Returns policy", "Linked from ...")`, then
  `DynamicPageURL::Role("returns")` / `(new DynamicPagesBean())->roleQuery(array("returns"))`.
- **Group** (`page_group`) - the admin's own: the pages of one group get a side menu linking each other
  (`DynamicPageURL::Group("Помощ")` - its first page).
- **CSS classes** (`css_class`) - added to the page's columns (`.page_data.MyClass`).
- **SEO** (`seo_title`, `seo_description`) - first; then the menu item's SEO group; then the page's title and text.

The old addresses `/pages/?page_class=footer_page;terms` still answer (the known places, then the group).


Forms
-----

![Anatomy of a form](docs/anatomy-of-a-form.svg)

- `InputForm` holds `DataInput`s (created with `DataInputFactory`), in `InputGroup`s. Each `DataInput` has an
  `InputProcessor` (load and transact the value), an `IInputValidator` and an `InputField` renderer.
- `FormRenderer::setGroupTabs(true)` shows the groups as tabs (`FormTabsScript`): one Save sends them all. It opens
  on the tab with an error, else the one of the address (`#group`), else the last one of the session. Without
  scripts the groups stay one under another.
- `BeanFormEditor` edits one row of a `DBTableBean`: GET loads the row and renders the form, POST
  loads, validates, transacts in one DB transaction (`BeanTransactor`) and redirects back in edit mode.
- Values that live in other tables (photos, attributes) use a *transact bean* on the input processor.


Database
--------

- `DBManager::Driver()` returns a pooled `PDODriver` connection (native prepares, unbuffered results,
  `utf8mb4`, session time zone = PHP time zone). A connection streaming a result is busy — the pool
  hands out another one (usually at most two per request).
- Transactions nest: an inner `transaction()` is a savepoint, only the outermost `commit()` commits.
  `rollback()` outside a transaction is ignored. While a transaction is open, the pool returns its
  connection, and bean writes join it.
- `DBDriver::onCommit()` runs code after the outermost commit — used for cache invalidation.
- `DBTableBean` — one table: `getByID()`, `query()`, `insert()`, `update()`, `delete()`.


SQL builder
-----------

`SQLSelect`, `SQLInsert`, `SQLUpdate`, `SQLDelete` build statements from columns, clause collections
(`where()`, `having()`) and joins. Values are always bound — `match("price", 10, ">=")` adds a bound
clause; the same column with the same operator replaces the clause, a different operator adds one.

`SQLSelect::lateLookup($table, $key)` (`SelectQuery::$execLateLookup`) runs the filtering, ordering
and paging on the key only and reads the selected columns for the found rows. The selected columns
must be readable from `$table` — qualify them with the table name.


Storage and caching
-------------------

- Blob columns (images, files) are answered at boot, before any page (`Spark::isStorageRequest()`) — query
  style `/?StorageRequest=1&cmd=image&class=ProductPhotosBean&id=12&width=640&height=640` or slug style
  `/assets/image/ProductPhotosBean/12/640/640/<version>/<name>.12.webp` (`STORAGE_ITEM_SLUG`).
- `StorageItem` builds the URLs. Every URL carries a **version token** that changes only when the row
  is written through its bean (`StorageVersion` marker files next to the bean cache). Responses with
  the current token are cached by browsers for a year (`immutable`), outdated tokens get a 301 to the
  current URL, URLs without a token get one day.
- **Image sizes.** Each positive number is an upper limit and the proportions are kept: width 640 — at most
  640 wide; height 640 — at most 640 high; both (equal only) — fits inside the square; none — the stored image.
  Nothing is cut and nothing is enlarged (`IMAGE_SCALER_UPSCALE`, default off). Fit or crop into a box is
  the page's CSS (`object-fit: contain | cover`; the store reads `--store-photo-fit`).
- **Photo galleries** are one component, `ImageSlider` (`lib/components/ImageSlider.php`, `sparkfront/js|css/ImageSlider`):
  photos from StorageItems or a query (`addImage`, `addRows`), each opening the ImagePopup of its slider or a link;
  slide or fade, arrows, dots (none, plain, or photo dots at `ImageSize::Small`), autoplay; after the last photo it
  returns to the first. CSS: `--slider-per-view`, `--slider-gap`; `setStrip(true)` shows the photos in their own
  widths at `--slider-photo-height` (a tape). The store's product gallery (`SellableImageGallery`) and home banners
  (`NavigationListItem`) are built on it.
- The storage answers only the **enabled sizes** (`ImageSizes`): the core enables `ImageSize` Tiny 64,
  Small 128, Thumbnail 256, Medium 512, the store `StoreImageSize` Item 275, Large 640, Zoom 1280. Any other size gets a 301 to the
  next larger enabled one (the largest above them all), so the cache holds only those sizes. A site adds or
  removes sizes in `config/settings.php` (`ImageSizes::Enable(680)`, `ImageSizes::Disable(ImageSize::Tiny)`;
  a disabled size stays disabled). Code asks by name: `setPhotoSize(ImageSize::Small)`,
  `setPhotoSize(0, StoreImageSize::Large)`. Uploads are fitted inside `IMAGE_UPLOAD_DEFAULT_WIDTH/HEIGHT`.
- **srcset.** `Image` offers the same photo in the larger enabled sizes, up to twice the asked one
  (`ImageSizes::Candidates`), and the browser takes what the screen needs. A 1x screen gets the asked size; a phone,
  a Retina or a 4K screen gets the larger ones.
  - A width or a square box: widths (`275w, 512w, 640w`) and `sizes` = the asked width in rem (`setSizes()` for a
    box of another width).
  - A height alone: densities (`1x, 2x`).
  - `setSrcset(false)` turns it off.

  A site writes photos through `Image`, not a hand-written `<img>`, so they get it.
- Generated images and files are cached in `CACHE_PATH/<BeanClass>/<id>/` (`STORAGE_CACHE_ENABLED`);
  writes through the bean clear them after commit.
- Rows with an `auth_context` column are authorized on every request and sent `private, no-cache`.
- Stored objects use one format (`StorageObject::__serialize`, with `Serial`). The format before August 2024
  is refused with an error; `tools/storage_upgrade.php <site root> [--list] [--write]` converts a database.


The admin
---------

The admin module (`SparkAdminPage`) is the same for every site. A layer, a feature or a site adds its menu items
(`templates/modules/admin/menu.php`) and its pages (path files with `BeanList`, `BeanEditor`, `BeanGallery`,
`ConfigEditor`).
- **The menu.** The active section is open. A handle next to a section opens or closes its items without leaving the
  page, on phones too (`AdminPage.js`). The pane is as wide as its longest item.
- **Lists** (`BeanList`, `BeanTree`):
  - the row actions as a menu (Edit, then '⋯': moves, the other actions, Delete last);
  - sticky column titles and pager;
  - the selection (`enableSelection()` → `BulkActionResponder` with `BulkAction`s: Delete, Show / Hide, downloads ...);
  - drag and drop ordering of an `OrderedDataBean` list, a gallery or a tree (`ListOrder.js`,
    `ChangePositionResponder`).
- **Editors.** Ctrl+S / Cmd+S saves (`SubmitShortcutScript`). The back arrow returns to the page the editor was
  opened from (`Navigation`, by path).
- **Plugins.** Settings > Plugins lists the plugins of the site (sparkplugins) with their version and a Settings button
  that opens the plugin's own settings ([docs/module-engine.md](docs/module-engine.md#plugins)).
- **One alphabet per word.** The names people search for and that make addresses (products, categories, brands,
  sections, options and their values, classes, attributes, pages, news, menu items) refuse a word that mixes Latin and
  Cyrillic letters - a look-alike 'е' or 'С' from the other keyboard (`SingleScriptValidator`, `::Check()` outside a
  form).
- **Help and tooltips.** The ? of a page shows `templates/modules/<module>/help/<language>/<path>.html` (a path
  without its own takes the one above it). Every icon action has a translated tooltip and `aria-label`.
- **Content > Menus.** The menu items of the site. Besides links, an item can be drawn from the content
  (`MenuServiceLinks`, the Type of an item): a layer registers kinds with `MenuServiceLinks::Register()` (the store: a
  category with its sub categories, all the top categories, the sections, the brands). The link keeps the kind
  (`{category:5:sub}`), and the items are drawn when the menu is built.
  Content > Menus > Footer menu is a second tree (`FooterMenuItemsBean`, `FooterMenu`): a top item with sub items is a
  column of the footer (its heading - plain text for the link '#'), the others its plain links; the core and the store
  frames show it, a store without one shows the pages marked for the footer.
- **Settings > Mails.** A preview and a test send of every mail (`<layer>/mails/previews.php`, `MailPreviews`). The
  mails are templates in one frame (`MailView`: the logo, `MAIL_ACCENT_COLOR`). Lines set there, plain text: a note
  at the end of a mail and the footer of every mail (ConfigBean section `mails`, `MailView::Line()`).


Modules
-------

Every page of a site belongs to a module: one top-level folder (`/admin`, `/products`, `/news`, listed in
`config/routes.php`; the site root is `main`) with a linear list of path files (`path/store.products.gallery.php`) that configure the
contents of its paths. The core has the admin, main, pages, news and faq modules; the store adds products,
account, checkout and its admin parts; a site adds or patches paths in its `class/templates/modules`.
See [docs/module-engine.md](docs/module-engine.md).


Runtime rules
-------------

What a request costs and the rules that keep it cheap - measured on the bookshop (a page 10-25 ms with
OPcache, about a third of it in the database).

- **Sessions start at the first write.** `Session::Get()` / `Contains()` without a session cookie return
  nothing and start no session; `Session::Set()` starts it (it must run before the page output - the
  session is closed before the head is sent). A value that only matters next to other session data (the
  page to go back to, the last list) uses `Session::SetIfActive()`: stored only for a visitor who has a
  session already. A public page that only reads sends no session cookie - it stays cacheable and opens no
  session file. `SessionData` stores at its first value.
- **Configuration values** (`ConfigBean`): a section is read with one query per request, values over 16 KB
  (an image) when asked for. Reading a missing key is free - ask for what you need.
- **Translation** (`tr()`, `trbean()`): the texts of the code come from the language packs
  (`<layer>/lang/<code>.php`, read once per request); `trbean()` (content translations, with
  `Config::TRANSLATOR_ENABLED`) loads one query per table field. The language of the site is the language of
  `Config::DEFAULT_LOCALE` ('bg-bg' - 'bg'); the language cookie is sent only when it changes.
- **Table checks**: a bean checks its table once per request (`DESCRIBE`, shared by the beans of a table)
  - about 5 ms a page. A cache of the column types across requests is measured and planned (it took a page
  set from 101 to 74 ms), not built yet.
- **Rate limit**: off by default (`lib/ratelimit.php`, `REQUEST_THROTTLE_*` in `boot.php`). A 429 to a
  search engine slows its indexing.


Shared code
-----------

`Spark::` is the one place for code blocks used in more than one class. Look there before writing a helper, and
extend it rather than duplicate it:
- `Spark::Hash()` (xxh3) for keys and versions, `CryptoHash()` for tokens, `RandomToken()`;
- `ScriptValue()` for any PHP value written into page JavaScript (never a bare `json_encode`);
- `AttributeValue()`, `PlainText()`, `MetaDescription()`;
- `Base64URLEncode()` / `Decode()`, `DateFormat()` / `MonthName()` (the site language).
- `Slugify()` / `Transliterate()` - the words of an address, by the rules of the site's language (`DEFAULT_LOCALE`,
  `LocaleLanguage()`): Bulgarian by the streamlined system ('Общи условия' → `obshti-uslovia`), Russian, Ukrainian,
  Greek and other alphabets by their ICU transliterator, then anything else by ICU. The pages find their item by its id
  and answer a stale slug with a 301 to the current one, so a new slug never breaks an old link.


Tools
-----

- `php tests/run.php` - the core tests; `php tests/run.php --dir=<site>/tests` with the site settings in
  the environment - a site's tests (see [tests/README.md](tests/README.md)).
- `php tests/check_includes.php <site root>` - every class a file uses is reachable through its own
  `include_once` chain (no autoloader).
- `php tools/storage_upgrade.php <site root> [--list] [--write]` - stored photos / files of the old format.
- `php tools/deploy.php` - a new site, or `--update` the SparkBox part of an existing one (see Setting up a site);
  sparkstore has its own for a store site.
- `php tools/lang.php <code> [--store=<sparkstore lib>] [--site=<site root>] [--unused]` - the texts of the code
  without a translation in the language packs.


Tests
-----

`tests/` holds regression tests for the core and a runner for site smoke tests — see
[tests/README.md](tests/README.md). Run `php tests/run.php` before pushing.


Diagrams
--------

The diagrams in `docs/` are plain SVG and can be edited in Inkscape. Each has a generator
(`docs/*.gen.py`, Python 3) that rewrites the SVG — easier for moving boxes than editing by hand.
