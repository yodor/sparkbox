# The site brief

A site brief is what a "make me a site" request needs to say. It is filled once, by the client or by whoever takes
the order, and becomes the site's manifest (`config/manifest.php`) and its seed files - the text of the first pages.
The deploy tool builds the site from the manifest: the files, the database tables, the administrator, the pages, the
menu, the categories.

```
brief (this template) → config/manifest.php + seed/*.html → deploy.php --validate → deploy.php --manifest (a new site)
                                                                                   or --install (from the site's repository)
```

The manifest format is in `lib/deploy/SiteManifest.php`; a complete example is the demo store:
`sparkstore/dist/store-demo/` (its `brief.md` is this template filled in, `manifest.php` what it became).

## What a brief does not hold

- **Passwords** - the database, the administrator, the mail server (SMTP), a courier or a payment account. They are
  given to the deploy tool on the command line or set in the admin later; the manifest is kept in the site's
  repository and must never carry one (the tool refuses a manifest with a setting named like a password).
- **The look** - the logo, the colours, the fonts. The site's own CSS (`css/<site>.css`) sets them after the build:
  the theme tokens of `sparkfront/css/themes`, the store sizes of `storefront/css/store.css` (the page width, the
  product grids - see the sparkstore README).
- **The products** - they are added in the admin (or imported: Store > Products > Export / Import).

## The template

Answer what applies; an empty answer takes the default in brackets.

### 1. The site

| Question | The manifest | Notes |
|---|---|---|
| The name of the site | `title` | Shown in the page titles, the mails, the header. |
| Its address | `host` | `example.com` - no `https://`, no `www` unless it is the address. |
| Its language | `locale` | `bg-bg`, `en-us` (the language is its first part). One language. |
| A store or a presentation site? | `face` | `store` - a catalog of products (with or without orders); `core` - pages, news, FAQ. |

### 2. What the site has

| Question | The manifest | Notes |
|---|---|---|
| News? | `routes`: `news` | A list of news with dates. |
| Frequently asked questions? | `routes`: `faq` | Questions in sections. |
| (core) Pages of its own at /pages? | `routes`: `pages` | The store has them always. |

A store only:

| Question | The manifest | Notes |
|---|---|---|
| Can visitors order online (a cart, a checkout, accounts)? | `features`: `shop` | Without it the store is a catalog: a phone and an enquiry button. |
| An order with one form (name, phone) from the product page? | `features`: `fast_order` | Next to the cart or alone. |
| Buying on credit or on installments from the product page (UniCredit, tbi bank)? | `plugins`: `unicredit`, `tbi` | The bank's account goes in Settings > Plugins after the deploy, not in the manifest. |
| Do the products have brands? | `catalog.disabled`: `brands` when not | A brand filter, a brand page. |
| Are the products grouped in sections (Promotions, New, Top...) besides the categories? | `catalog.disabled`: `sections` when not | The home page shows a tape of each section. |
| Do products have properties to filter by (size, material, author)? | `catalog.disabled`: `classes` when not | A class of products with its attributes. |
| Does a product come in variants (a colour, a size) with their own price or stock? | `catalog.disabled`: `variants` when not | |
| The categories, as a tree | `seed.categories` | `"Books" => array("Novels", "Poetry"), "Gifts"` - at most 50 characters a name. |

### 2a. The catalog (a store, optional)

The first products can come with the brief - for a demo, or a small shop that starts with its own list. Everything
is optional and added once (a second seed keeps what is there).

| What | The manifest | Example |
|---|---|---|
| Brands, with a line of text | `seed.brands` | `"Acme" => "Tools since 1950"` (or only the names) |
| Sections | `seed.sections` | `array("New", "Promotions")` |
| Options of every product (main options) | `seed.options` | `"Wrapping" => array("Standard", "Gift")` |
| Classes: the properties (with a unit) and the options of a kind of product | `seed.classes` | `"Book" => array("attributes" => array("Author", "Pages" => "p."), "options" => array("Cover" => array("Soft", "Hard")))` |
| A photo of a top category (its banner) | `seed.category_photos` | `"Books" => array("seed/catalog/books.webp")` |
| The products | `seed.products` | below |

A product: `name`, `category` (`Books/Novels`), `price`, and optionally `promo_price`, `stock`, `brand`, `class`,
`sections`, `description` (HTML), `features` (lines), `seo_title`, `seo_description`, `photos` (files next to the manifest),
`attributes` (property => value, of its class), `options` (an option of the product alone => its values) and
`variants` - option => the values it is sold in, of its class, its own or the main ones. A value can carry photos:
`"Colour" => array("White", "Blue" => array("seed/catalog/tee-blue.webp"))` - choosing Blue shows that photo.

### 3. The pages

The text of each page (a draft is fine - it is edited in the admin later). One page per row:

| Title | Text | Where it is linked |
|---|---|---|
| About us | ... | the menu |
| Terms and conditions | ... | `terms`: the cookie notice, the registration, the checkout |
| Delivery and payment | ... | `footer_page` (a store): the page footer |

In the manifest: `seed.pages` - `title`, `file` (an HTML file next to the manifest: `seed/about.html`) or `content`
(a short text), `roles` (the places above), `group` (pages that belong together, e.g. "Help").

A store needs the terms page: the checkout links to it.

### 4. The menu

The items in order, each with where it goes - a page of the brief (`page:About us`), a category (`category:Books`,
`category:Books/Novels`), an address of the site (`/`, `/contacts`, `/news`) or of another one (`https://...`).
Sub items under an item. At most 50 characters a title.

A store's item can also be drawn from the catalog, so the menu follows it (Content > Menu, the Type of an item):
`{categories}` - the item becomes the top categories (`{categories::sub}` - each with its sub categories as a sub menu),
`{category:Books:sub}` - the item opens Books, its sub categories under it, `{sections}` / `{brands}` - the item with
the sections / brands under it.

The home item can carry the title and the description of the home page for the search engines (`seo_title`,
`seo_description`).

In the manifest: `seed.menu`.

### 5. Contacts and mail

| Question | The manifest |
|---|---|
| The name the mails are sent as | `settings.DEFAULT_SERVICE_NAME` |
| The e-mail of the site (contact form, replies) | `settings.DEFAULT_SERVICE_EMAIL` |
| (a store) Where the orders and enquiries go | `settings.StoreConfig::ORDER_EMAIL` |
| The colour of the mails (buttons, links) | `settings.MAIL_ACCENT_COLOR` - `#8a3b12` |
| (a store) The phone and the e-mail for orders | `seed.config.store_config`: `phone_orders`, `email_orders` |
| (a store) The addresses: the contacts page and the page footer | `seed.addresses`: a list of `city`, `address`, `phone`, `email`, `working_hours`, `map_url` (the Google Maps embed address), `footer` (true - shown in the page footer) |
| (a store) Facebook, Instagram, YouTube | `seed.config.store_config`: `facebook_url`, `instagram_url`, `youtube_url` |

The mailboxes themselves are made on the server (the hPanel), with their passwords - not in the brief.

### 6. The search engines

| Question | The manifest |
|---|---|
| A description of the site (up to 150 characters) | `seed.config.seo.meta_description` |
| The title and the description of the home page | the home menu item: `seo_title`, `seo_description` |

## From the brief to a site

1. **Write the manifest** - `config/manifest.php` (a PHP array) and the page texts in `seed/` next to it. Claude
   writes them from a filled brief; the demo store's are the model.
2. **Check it** - nothing is built, no database is needed:
   `php sparkstore/tools/deploy.php --validate --manifest=<file>` (a store; a core site: `sparkbox/tools/deploy.php`).
   It refuses an unknown setting, a secret, a route that is no module, a missing page file, a menu link to a page or
   a category the seed does not have - and shows what the site will be.
3. **On the server (hPanel)** - the database and its user, the mailboxes of the brief, the SSL certificate of the
   address. The PHP extensions the store needs: `zip` (the catalog archive), `intl`, `gd` (on by default at Hostinger).
4. **Build it** - in an empty folder:
   `php sparkstore/tools/deploy.php --manifest=<file> --folder=<empty folder> --db=<name>:<password> --admin=<email>:<password>`;
   or keep the manifest in the site's repository, check it out on the server and
   `php sparkstore/tools/deploy.php --install --folder=<checkout> --db=<name>:<password> --admin=<email>:<password>`.
5. **The rest in the admin** - the logo and the colours in the site CSS, the products, the mail server settings, the
   courier and payment accounts. Then the CDN cache purged after the first deploy.

Later changes to the manifest go into the site with `--update --write`; `--check` shows where the site's files and
its manifest differ.
