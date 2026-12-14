<?php
/**
 * The pages module (the route pages of tests/app/config/routes.php): dynamic pages, their group menu, the module addresses.
 * Adds pages to the test database and removes them.
 */
include_once(__DIR__ . "/../harness/http.php");

/**
 * A request the way the module rewrite passes it: /pages/<dpID>/<slug>/ → index.php?path=/view&dpID=
 */
function pagesRequest(string $query, string $uri) : array
{
    return httpRequest("pages/index.php", $query, array(), $uri);
}

/**
 * Test pages of a group of their own (the tag): two of the group, one of another group, a hidden one; the first takes
 * the place 'terms' - returns [tag, ids by title]
 */
function pagesSeed(PDO $pdo) : array
{
    //the bean creates the table on a fresh database
    pagesRequest("", "/pages/");
    $tag = "pg" . bin2hex(random_bytes(3));
    $rows = array(
        array("First Page", "terms", $tag, "first_page $tag", 2, "2026-01-01"),
        array("Second Page", "", $tag, "", 1, "2026-02-01"),
        array("Other Group", "", "{$tag}x", "", 3, "2026-03-01"),
        array("Hidden Page", "terms", $tag, "", 4, "2026-04-01"),
    );
    $insert = $pdo->prepare("INSERT INTO dynamic_pages (item_title, item_date, visible, content, roles, page_group, css_class, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $ids = array();
    foreach ($rows as [$title, $roles, $group, $css, $position, $date]) {
        $insert->execute(array($title, $date, ($title === "Hidden Page") ? 0 : 1, "<p>Content of $title</p>", $roles, $group, $css, $position));
        $ids[$title] = (int)$pdo->lastInsertId();
    }
    return array($tag, $ids);
}

function pagesClean(PDO $pdo, string $tag) : void
{
    $pdo->exec("DELETE FROM dynamic_pages WHERE page_group LIKE '$tag%'");
}

test("pages: a page at its address - title, content, the group menu (admin position), its CSS classes, canonical", function () {
    $pdo = TestPDO();
    [$tag, $ids] = pagesSeed($pdo);
    try {
        $id = $ids["First Page"];
        [$status, , $body] = pagesRequest("path=%2Fview&dpID=$id", "/pages/$id/first-page/");
        assertSame(200, $status, "page");
        assertTrue(str_contains($body, "<title>First Page"), "title");
        assertTrue(str_contains($body, "<p>Content of First Page</p>"), "content");
        assertTrue((bool)preg_match("#<link rel='canonical' href='[^']*//localhost/pages/$id/first-page/'>#", $body), "canonical address");
        //one language: no hreflang alternates (they come with the language in the address)
        assertTrue(!str_contains($body, "hreflang") && !str_contains($body, "change_language"), "language links");
        assertTrue(str_contains($body, "page_menu first_page $tag"), "the menu with the CSS classes of the page");
        assertTrue(str_contains($body, "page_data first_page $tag"), "the page with its CSS classes");
        //the group of the page: the Other Group (<tag>x) is not the same group, the hidden page is not listed
        preg_match_all("#<a class='item[^']*' href='/pages/(\\d+)/#", $body, $m);
        assertSame(array($ids["Second Page"], $id), array_map("intval", $m[1]), "menu items in admin position order");
        assertTrue(str_contains($body, "class='item selected'"), "current page marked");

        //a page alone in its group: no menu, no classes
        [, , $other] = pagesRequest("path=%2Fview&dpID=" . $ids["Other Group"], "/pages/" . $ids["Other Group"] . "/other-group/");
        assertTrue(!str_contains($other, "page_menu"), "no menu for a single page");
    }
    finally {
        pagesClean($pdo, $tag);
    }
});

test("pages: old and other addresses - 301 to the page address, a place / a group to its page, unknown to home", function () {
    $pdo = TestPDO();
    [$tag, $ids] = pagesSeed($pdo);
    try {
        $id = $ids["First Page"];
        foreach (array("id=$id" => "/pages/index.php?id=$id", "page_id=$id" => "/pages/?page_id=$id") as $query => $uri) {
            [$status, $headers] = pagesRequest($query, $uri);
            assertSame(301, $status, $uri);
            assertTrue(str_ends_with($headers["location"] ?? "", "/pages/$id/first-page/"), "$uri: " . ($headers["location"] ?? ""));
        }
        //a wrong slug
        [$status, $headers] = pagesRequest("path=%2Fview&dpID=$id", "/pages/$id/old-title/");
        assertSame(301, $status, "old slug");
        assertTrue(str_ends_with($headers["location"] ?? "", "/pages/$id/first-page/"), "old slug: " . ($headers["location"] ?? ""));

        //a place with the group: the visible page that takes it (the hidden one does not count)
        $expect = function (array $params, int $target, string $label) {
            [$status, $headers] = pagesRequest(http_build_query($params), "/pages/?" . http_build_query($params));
            assertSame(302, $status, $label);
            assertTrue(str_contains($headers["location"] ?? "", "/pages/$target/"), "$label: " . ($headers["location"] ?? ""));
        };
        $expect(array("role" => "terms", "group" => $tag), $id, "place");
        //a group: its first page in the admin order
        $expect(array("group" => $tag), $ids["Second Page"], "group");
        //the old addresses: ';' levels - the known places, the first other level the group
        $expect(array("page_class" => "$tag;terms"), $id, "old page_class");
        $expect(array("class" => $tag), $ids["Second Page"], "old class");

        //hidden, unknown: the 404 page (a redirect to the home loops when the home is that page); a link to a group
        //with markup: to the home
        foreach (array("path=%2Fview&dpID=" . $ids["Hidden Page"], "path=%2Fview&dpID=999999") as $query) {
            [$status, $headers, $body] = pagesRequest($query, "/pages/?$query");
            assertSame(404, $status, $query);
            assertTrue(str_contains($body, "noindex"), "$query: noindex");
        }
        $query = http_build_query(array("group" => "x' onmouseover='1"));
        [$status, $headers] = pagesRequest($query, "/pages/?$query");
        assertSame(302, $status, $query);
        assertSame("/", $headers["location"] ?? "", "$query: to home");
    }
    finally {
        pagesClean($pdo, $tag);
    }
});

test("page places: core 'terms' registered, a layer adds its own, a stored value parsed", function () {
    include_once("utils/DynamicPageRoles.php");
    assertTrue(DynamicPageRoles::Known(DynamicPageRoles::TERMS));
    DynamicPageRoles::Register("returns_test", "Returns", "A test place");
    assertSame(array("Returns", "A test place"), DynamicPageRoles::All()["returns_test"]);
    assertThrows(fn() => DynamicPageRoles::Register("Bad Name", "x"), "lowercase");
    assertSame(array("terms", "footer_page"), DynamicPageRoles::Parse(" terms; footer_page;;terms; Bad! "));
    include_once("beans/DynamicPagesBean.php");
    assertSame(array("MyClass", "AndThisToo"), DynamicPagesBean::CssClasses(".MyClass  AndThisToo, 9bad x<y"));
    assertSame("Помощ и доставка", DynamicPagesBean::GroupName("  Помощ   и доставка "));
    assertSame("", DynamicPagesBean::GroupName("x' onmouseover='1"));
});

test("pages: the SEO group of the page first - else its own title and text", function () {
    $pdo = TestPDO();
    [$tag, $ids] = pagesSeed($pdo);
    try {
        $id = $ids["First Page"];
        [, , $body] = pagesRequest("path=%2Fview&dpID=$id", "/pages/$id/first-page/");
        assertTrue(str_contains($body, "<title>First Page</title>"), "its own title");
        assertTrue((bool)preg_match("#<meta name='description' content='Content of First Page'#", $body), "its own text");

        $pdo->exec("UPDATE dynamic_pages SET seo_title = 'First - SEO', seo_description = 'The SEO text' WHERE dpID = $id");
        [, , $body] = pagesRequest("path=%2Fview&dpID=$id", "/pages/$id/first-page/");
        assertTrue(str_contains($body, "<title>First - SEO</title>"), "the SEO title");
        assertTrue((bool)preg_match("#<meta name='description' content='The SEO text'#", $body), "the SEO description");
        assertTrue(str_contains($body, ">First Page<"), "the heading keeps the name");
    }
    finally {
        pagesClean($pdo, $tag);
    }
});

test("pages: a path showing a missing dynamic page (the home of an empty site) - 404, no redirect loop", function () {
    [$status, $headers, $body] = httpRequest("routetest/index.php", "path=%2Fmissingpage", array(), "/routetest/missingpage");
    assertSame(404, $status);
    assertSame("", $headers["location"] ?? "", "no redirect");
    assertTrue(str_contains($body, "noindex"), "noindex");
});
