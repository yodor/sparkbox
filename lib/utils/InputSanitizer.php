<?php

/**
 * Cleaning of input: the HTML of the editors (InputSanitizer::HTML - an allow list of elements and attributes,
 * parsed as HTML5 by Dom\HTMLDocument) and the names of SQL columns (SafeSQLColumn).
 * The same allow list gives the editor its schema (EditorElements), so the editor keeps what is saved.
 */
class InputSanitizer
{
    /**
     * Default allowed tags (as a concatenated string with angle brackets)
     * @var string
     */
    public static string $defaultAllowedTags =
        "<br><p><a><ul><ol><li><b><u><s><i><h1><h2><h3><h4><h5><h6><sub><sup><hr><blockquote><strong><em><span><img><video><iframe>";

    /**
     * Default allowed domains for embedded content (iframes, video src, etc.)
     * @var array<string>
     */
    public static array $allowedDomains = [
        'www.youtube.com',
        'www.youtube-nocookie.com',
        'youtube.com',
        'youtu.be',
    ];

    /**
     * The attributes kept per element ('*' - on every allowed element)
     */
    const array ALLOWED_ATTRIBUTES = array(
        "a"      => array("href", "title", "target", "rel"),
        "img"    => array("src", "alt", "title", "width", "height", "loading"),
        "iframe" => array("src", "width", "height", "frameborder", "allow", "allowfullscreen", "title", "loading", "referrerpolicy"),
        "video"  => array("src", "width", "height", "controls", "poster", "preload", "title"),
        "*"      => array("class", "id", "style"),
    );

    /**
     * Elements removed together with their content - any other element that is not allowed is unwrapped (its content
     * stays: the paragraphs inside a pasted <div>, <table> or <font> remain paragraphs)
     */
    const array DROPPED = array("script", "style", "noscript", "template", "object", "embed", "head", "title", "meta",
                                "link", "base", "form", "input", "button", "select", "textarea", "svg", "math");

    /**
     * Attribute names and values starting with these are removed
     */
    const array DANGEROUS_PREFIXES = array("javascript:", "vbscript:", "data:", "file:", "about:",
                                           "on", "xmlns", "formaction", "action", "background");

    /**
     * Sanitizes an HTML fragment: allowed elements and attributes only, comments out, the text as it is - the result
     * is serialized HTML (special characters stay escaped: a typed "&lt;script&gt;" stays text)
     *
     * @param string      $html           Raw (potentially unsafe) HTML
     * @param string|null $allowedTags    Optional override of allowed tags string
     * @param array|null  $allowedDomains Optional override of allowed domains
     * @return string                     Sanitized HTML fragment
     */
    public static function HTML(string $html, ?string $allowedTags = null, ?array $allowedDomains = null): string
    {
        $html = trim($html);
        if ($html === "") return "";

        $allowedElements = self::parseAllowedTags($allowedTags ?? self::$defaultAllowedTags);
        $allowedDomains = $allowedDomains ?? self::$allowedDomains;

        $doc = Dom\HTMLDocument::createFromString("<!DOCTYPE html><html><head></head><body>" . $html . "</body></html>",
                                                  LIBXML_NOERROR, "UTF-8");
        $body = $doc->body;
        if ($body === null) return "";

        foreach (iterator_to_array((new Dom\XPath($doc))->query(".//comment()", $body)) as $comment) {
            $comment->remove();
        }

        foreach (iterator_to_array($body->querySelectorAll("*")) as $element) {
            if (!$element->isConnected) continue;
            $tag = strtolower($element->localName);
            if (in_array($tag, self::DROPPED, true)) {
                $element->remove();
                continue;
            }
            if (!in_array($tag, $allowedElements, true)) {
                $element->replaceWith(...iterator_to_array($element->childNodes));
                continue;
            }
            self::cleanAttributes($element, $tag, $allowedDomains);
            if ($tag === "iframe") self::YouTubeEmbed($element);
        }

        return trim($body->innerHTML);
    }

    /**
     * A YouTube player (the editor's 'media' button makes it from a video link): the privacy-enhanced address
     * (youtube-nocookie.com - no YouTube cookies before the visitor plays the video, as the cookie consent asks),
     * loaded when it comes into view, with the referrer YouTube asks for (it refuses to play without one)
     */
    protected static function YouTubeEmbed(Dom\Element $iframe) : void
    {
        $src = (string)$iframe->getAttribute("src");
        $parts = parse_url($src);
        $host = strtolower((string)($parts["host"] ?? ""));
        if (!in_array($host, array("youtube.com", "www.youtube.com", "www.youtube-nocookie.com"), true)) return;
        if (!str_starts_with((string)($parts["path"] ?? ""), "/embed/")) return;

        $iframe->setAttribute("src", "https://www.youtube-nocookie.com" . $parts["path"] . (isset($parts["query"]) ? "?" . $parts["query"] : ""));
        if (!$iframe->hasAttribute("loading")) $iframe->setAttribute("loading", "lazy");
        $iframe->setAttribute("referrerpolicy", "strict-origin-when-cross-origin");
        if (!$iframe->hasAttribute("title")) $iframe->setAttribute("title", "YouTube");
    }

    /**
     * Remove the attributes of '$element' that are not allowed or carry a dangerous name / value
     */
    protected static function cleanAttributes(Dom\Element $element, string $tag, array $allowedDomains) : void
    {
        $allowed = array_merge(self::ALLOWED_ATTRIBUTES[$tag] ?? array(), self::ALLOWED_ATTRIBUTES["*"]);
        foreach ($element->getAttributeNames() as $name) {
            $lower = strtolower($name);
            $value = strtolower(trim((string)$element->getAttribute($name)));
            $remove = !in_array($lower, $allowed, true);
            foreach (self::DANGEROUS_PREFIXES as $prefix) {
                if (str_starts_with($lower, $prefix) || str_starts_with($value, $prefix)) $remove = true;
            }
            //embedded media only from the allowed hosts
            if (!$remove && $lower === "src" && in_array($tag, array("iframe", "video"), true) && $value !== "") {
                $host = parse_url($value, PHP_URL_HOST);
                if (!is_string($host) || !in_array($host, $allowedDomains, true)) $remove = true;
            }
            if ($remove) $element->removeAttribute($name);
        }
    }

    /**
     * The schema of the editor (TinyMCE valid_elements) from the same allow list - the editor keeps only what the
     * save keeps (<div> becomes <p>, <b> <strong>, <i> <em>)
     * @return string
     */
    public static function EditorElements() : string
    {
        $aliases = array("p" => "p/div", "strong" => "strong/b", "em" => "em/i");
        $elements = array("@[" . implode("|", self::ALLOWED_ATTRIBUTES["*"]) . "]");
        foreach (self::parseAllowedTags(self::$defaultAllowedTags) as $tag) {
            if (in_array($tag, array("b", "i"), true)) continue;
            $name = $aliases[$tag] ?? $tag;
            $attributes = self::ALLOWED_ATTRIBUTES[$tag] ?? array();
            $elements[] = $name . (count($attributes) > 0 ? "[" . implode("|", $attributes) . "]" : "");
        }
        return implode(",", $elements);
    }

    /**
     * Parses tag string like "<p><br><a>" into array of lowercase tag names
     *
     * @param string $tagString
     * @return array<string>
     */
    private static function parseAllowedTags(string $tagString): array
    {
        preg_match_all('/[a-zA-Z0-9]+/', $tagString, $matches);
        $tags = array_map('strtolower', $matches[0]);
        return array_values(array_unique($tags));
    }

    /**
     * Checks if the provided string is suitable as a single-word SQL column name.
     *
     * Validation rules:
     * 1. Must be a non-empty string
     * 2. Must contain exactly one word (no whitespace characters)
     * 3. Must start with a letter or underscore
     * 4. May contain only letters (a-z / A-Z), digits (0-9), underscore '_' and dot '.' but not starting with '.'
     * 5. Must not match common SQL reserved keywords
     * 6. Length should not exceed 64 characters
     *
     * @param mixed $input The value to validate
     * @return bool
     */
    static public function SafeSQLColumn(string $input, bool $allowDot = false): bool
    {

        $s = trim($input);
        if ($s === '') {
            return false;
        }

        if ($input === "*") return true;

        // Reasonable length limit (can be adjusted per database)
        if (strlen($s) > 64) {
            return false;
        }

        // No whitespace allowed (ensures exactly one "word")
        if (preg_match('/\s/', $s)) {
            return false;
        }

        $dot = "";
        if ($allowDot) {
            $dot = ".";
        }

        // Must match: starts with letter or _, then letters/digits/_/
        if (!preg_match("/^[a-zA-Z_][a-zA-Z0-9_*{$dot}]*$/", $s)) {
            return false;
        }

        // Basic list of common reserved words (case-insensitive)
        $reserved = [
            'select', 'insert', 'update', 'delete', 'from', 'where', 'group', 'by',
            'having', 'order', 'limit', 'offset', 'join', 'inner', 'left', 'right',
            'full', 'outer', 'on', 'as', 'and', 'or', 'not', 'null', 'true', 'false',
            'user', 'table', 'index', 'view', 'trigger', 'function', 'column', 'key',
            'default', 'constraint', 'primary', 'foreign', 'unique', 'check'
        ];

        if (in_array(strtolower($s), $reserved, true)) {
            return false;
        }

        return true;
    }
}