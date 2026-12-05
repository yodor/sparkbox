<?php
/**
 * The title and the description of a page (docs/anatomy-of-the-page-head.svg): set in code - used as it is; else the
 * frame (the menu item), the content's own (its name), the site; the description never empty (the title last)
 */
include_once(__DIR__ . "/../harness/http.php");

function titlesPage(string $path, string $query = "") : array
{
    $params = "path=" . urlencode($path) . (($query !== "") ? "&$query" : "");
    [$status, , $body] = httpRequest("routetest/index.php", $params, array(), "/routetest$path" . (($query !== "") ? "?$query" : ""));
    preg_match("#<title>([^<]*)</title>#", $body, $title);
    preg_match("#<meta name='description' content='([^']*)'#", $body, $description);
    return array($status, $title[1] ?? null, $description[1] ?? null);
}

test("page title: set in code (setTitle / setMetaDescription in the content) - used as it is", function () {
    assertSame(array(200, "Coded Title", "Coded description"), titlesPage("/titles", "mode=code"));
});

test("page title: set by the path file - used as it is", function () {
    [$status, $title] = titlesPage("/titled");
    assertSame(200, $status);
    assertSame("Path Title", $title);
});

test("page title: none set - the content's own name (after the menu), the description never empty", function () {
    [$status, $title, $description] = titlesPage("/titles");
    assertSame(200, $status);
    assertSame("Titles", $title, "the content's name - a default, not a title set in code");
    assertTrue(trim((string)$description) !== "", "a description");
});

test("page title: the content's fallbackTitle() over its name", function () {
    [, $title, $description] = titlesPage("/fallback");
    assertSame("Route Fallback", $title);
    assertSame("Route description", $description);
});
