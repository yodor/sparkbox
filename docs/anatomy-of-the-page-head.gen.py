# Generates anatomy-of-the-page-head.svg (plain SVG, Inkscape friendly: no CSS vars, real <text>)
# The title, the description and the other search engine tags of a page: who sets them, in which order.
from xml.sax.saxutils import escape as esc
W,H=1600,1400
out=[]
F="font-family:'DejaVu Sans',Arial,sans-serif"
C=dict(ink="#1f2933",muted="#52606d",line="#3e4c59",content="#e8eef7",menu="#eaf5ec",frame="#fdf3e3",
       site="#f6e9f3",box="#ffffff",admin="#00796b",code="#1e88e5",accent="#c0392b",store="#7b1fa2")
def t(x,y,s,size=14,w="normal",fill=None,anchor="start",italic=False):
    st=f"{F};font-size:{size}px;font-weight:{w};fill:{fill or C['ink']}"+(";font-style:italic" if italic else "")
    out.append(f'<text x="{x}" y="{y}" xml:space="preserve" style="{st}" text-anchor="{anchor}">{esc(s)}</text>')
def box(x,y,w,h,title,lines=(),fill=None,stroke=None,tsize=15,lsize=12.5,dash=False,rx=8):
    d=' stroke-dasharray="6 4"' if dash else ''
    out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{rx}" fill="{fill or C["box"]}" stroke="{stroke or C["line"]}" stroke-width="1.6"{d}/>')
    t(x+12,y+22,title,tsize,"bold")
    for i,l in enumerate(lines): t(x+12,y+42+i*17,l,lsize,fill=C["muted"])
def arrow(x1,y1,x2,y2,color=None,dash=False,label=None,lx=None,ly=None):
    c=color or C["line"]; d=' stroke-dasharray="7 5"' if dash else ''
    mid={C["line"]:"a",C["accent"]:"r",C["admin"]:"g",C["code"]:"b",C["store"]:"p"}[c]
    out.append(f'<line x1="{x1}" y1="{y1}" x2="{x2}" y2="{y2}" stroke="{c}" stroke-width="2"{d} marker-end="url(#m{mid})"/>')
    if label: t(lx if lx is not None else (x1+x2)/2+8, ly if ly is not None else (y1+y2)/2+4, label,12,fill=c)
def step(n,x,y,w,h,title,lines,fill,stroke=None):
    box(x,y,w,h,f"{n}. {title}",lines,fill=fill,stroke=stroke)

t(24,44,"SparkBox — anatomy of the page head: title, description, search engine tags",28,"bold")
t(24,72,"Set in code: used as it is. Empty: the menu, the content's own, the site defaults - a page always has both. Green: set in the admin; blue: set in code.",14,fill=C["muted"])

# ---- the title
TX=40; TW=740
t(TX,118,"<title>   —   SparkPage::$preferred_title",20,"bold")
step(1,TX,135,TW,190,"Set in code — used as it is (frame setContent(): applyContentTitle())",[
  "SparkPage::Instance()->setTitle(...) in the content's initialize() - wins over everything",
  "the path file:  $config->title = ...   /   the content's code:  $this->config->title = ...",
  "  product: its SEO title, else the title rule (productTitle())",
  "  product list: SEO title of the deepest category, the section before it, 'Search results - ...' first",
  "  page: its SEO title  ·  news item: its title",
  "not set in code: the content's name setup() puts in its config (getContentTitle(): 'Contacts',",
  "  'List') - a default, it comes at step 3"],C["content"],C["code"])
arrow(TX+TW/2,325,TX+TW/2,348)
step(2,TX,348,TW,95,"The SEO group of the selected menu item (Content > Menu)",[
  "MenuItemList::seoTitleDescription(): the deepest selected item with a value",
  "the store frame and the core frame (SparkSitePage) alike  —  the live bookshop home: the 'home' item",
  "the item is selected by the address of the page (selectActive)"],C["menu"],C["admin"])
arrow(TX+TW/2,443,TX+TW/2,466)
step(3,TX,466,TW,78,"The content's own — fallbackTitle()",[
  "by default its name (getContentTitle(): 'Контакти', 'Проекти')",
  "product list: 'All Products'  ·  a page: its title"],C["content"],C["code"])
arrow(TX+TW/2,544,TX+TW/2,567)
step(4,TX,567,TW,62,"The store frame: the names of the selected menu path — pathTitle()",["Spark::SiteTitle(path): 'Books :: Novels' - a content without a name of its own"],C["frame"],C["store"])
arrow(TX+TW/2,629,TX+TW/2,652)
step(5,TX,652,TW,62,"The site title — Config::SITE_TITLE (the manifest 'title')",["SparkPage::applyTitleDescription(): a page always has a title"],C["site"],C["line"])
arrow(TX+TW/2,714,TX+TW/2,737)
box(TX,737,TW,78,"<title>  (SparkPage::headFinalize, tags stripped)",[
  "the store frame copies it: og:title, twitter:title",
  "a paged list adds ' | Page N' (AbstractResultView::AppendHeadLinks)"],fill="#ffffff",stroke=C["accent"])

# ---- the description
DX=820; DW=740
t(DX,118,"<meta name=\"description\">   —   SparkPage::$description",20,"bold")
step(1,DX,135,DW,160,"Set in code: SparkPage::Instance()->setMetaDescription(...)",[
  "product: its SEO description, else its description, else its title",
  "product list: SEO description (else description) of the deepest category that has one,",
  "  the section's SEO description over it",
  "page: its SEO description (none: the menu, then its text)  ·  news item: its text",
  "site contents: SEOData::Description($row, text)"],C["content"],C["code"])
arrow(DX+DW/2,295,DX+DW/2,348)
step(2,DX,348,DW,62,"The SEO group of the selected menu item (Content > Menu)",["the same item as the title (each value on its own)"],C["menu"],C["admin"])
arrow(DX+DW/2,410,DX+DW/2,430)
step(3,DX,430,DW,55,"The content's fallbackDescription()",["a page: its text (Spark::MetaDescription(..., 150))"],C["content"],C["code"])
arrow(DX+DW/2,485,DX+DW/2,500)
step(4,DX,500,DW,55,"Settings > SEO — the default description",["config section 'seo', meta_description (a site with a database)"],C["site"],C["admin"])
arrow(DX+DW/2,555,DX+DW/2,567)
box(DX,567,DW,78,"<meta name=\"description\">  (SparkPage::headFinalize)",[
  "5. still none: the title - a page always has a description",
  "Spark::MetaDescription(text, 160): plain text, cut at a space; the store frame: og:description"],fill="#ffffff",stroke=C["accent"])

box(DX,668,DW,147,"The heading is not the title",[
  "<h1> = the names (category, section, product, page title)",
  "<title> = the SEO titles of the same things",
  "SEO title / description inputs: SEOInputGroup::AddTo(form) — products, categories,",
  "  sections (store), menu items, dynamic pages (core), a site's own editors (projects)",
  "  read back with SEOData::Title() / SEOData::Description()"],fill="#ffffff")

# ---- other tags
Y=860
t(40,Y,"The other search engine parts of a page",20,"bold")
CW=365
box(40,Y+20,CW,215,"robots",[
  "<meta name=\"robots\">",
  "store frame: index, follow, snippet",
  "noindex: page not found (Module),",
  "  a product not available,",
  "  the keyword search (noindex, follow),",
  "  the preview (noindex, nofollow)",
  "robots.txt: the manifest host →",
  "  the Sitemap line; /sitemap.xml (store)"],fill=C["site"])
box(40+CW+20,Y+20,CW,215,"one address",[
  "<link rel=\"canonical\">: the current address",
  "  with only the parameters the content",
  "  names: addCanonicalParameter(...)",
  "Module::RedirectCanonical(url): 301 to",
  "  the one address (the product slug)",
  "paged lists: rel=prev / rel=next",
  "  (AbstractResultView::AppendHeadLinks)"],fill=C["content"])
box(40+2*(CW+20),Y+20,CW,215,"Open Graph",[
  "store frame: og:title, og:description,",
  "  og:url, twitter:title / description",
  "product: og:type product, og:image,",
  "  og:image:alt, product:price:amount,",
  "  product:price:currency",
  "page, news item: og:image (its photo)"],fill=C["frame"])
box(40+3*(CW+20),Y+20,CW,215,"JSON-LD (LinkedData)",[
  "store frame: Organization (every page)",
  "product: Product + Offer (+ Brand)",
  "  (SellableDataParser::linkedData)",
  "product list: CollectionPage",
  "core: NewsArticle (news), FAQPage (faq)",
  "microdata in the page: the breadcrumb",
  "  (BreadcrumbList - itemprop: store lists,",
  "  product page)"],fill=C["menu"])

# ---- where it is set
Y2=1120
t(40,Y2,"Where to set what",20,"bold")
box(40,Y2+20,750,125,"In the admin (green)",[
  "Content > Menu — an item's SEO group: the title and description of the pages it selects",
  "  (the home page of the store: the 'home' item)",
  "Settings > SEO — the default description of every page that sets none",
  "Content > Pages, Store > Products / Categories / Sections — their SEO group",
  "Settings > Marketing — GA4, Google Ads, Meta pixel (not the head tags above)"],fill=C["menu"],stroke=C["admin"])
box(810,Y2+20,750,125,"In code (blue)",[
  "a path file: $config->title — a fixed title for the path",
  "a content: setTitle() / setMetaDescription() in initialize() - used as it is",
  "  its name (getContentTitle()) is a default: the menu's SEO group wins over it",
  "a frame: applyTitleDescription() — the menu step and the defaults",
  "the manifest: the site title (Config::SITE_TITLE) and the host (robots.txt)"],fill=C["content"],stroke=C["code"])
t(40,Y2+175,"Code: pages/SparkPage.php (applyTitleDescription, headFinalize) · pages/SparkSitePage.php · store/pages/StorePage.php · utils/menu/MenuItemList.php (seoTitleDescription) · utils/SEOData.php · forms/SEOInputGroup.php",12.5,fill=C["muted"])

defs=["<defs>"]
for k,c in (("a",C["line"]),("r",C["accent"]),("g",C["admin"]),("b",C["code"]),("p",C["store"])):
    defs.append(f'<marker id="m{k}" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="{c}"/></marker>')
defs.append("</defs>")
svg=[f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}">',
     f'<rect x="0" y="0" width="{W}" height="{H}" fill="#ffffff"/>']+defs+out+["</svg>"]
import os
open(os.path.join(os.path.dirname(os.path.abspath(__file__)),"anatomy-of-the-page-head.svg"),"w").write("\n".join(svg)+"\n")
print("written")
