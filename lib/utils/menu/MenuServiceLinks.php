<?php
//MenuItem first: it includes MenuItemList, which includes it back (MenuItemList first fails - MenuItem extends it)
include_once("utils/menu/MenuItem.php");

/**
 * Menu items drawn from the content of the site instead of a fixed address - a layer registers the kinds (the store:
 * a category, all the top categories, the sections, the brands). The kind is kept in the item's link:
 * '{kind}', '{kind:target}', '{kind:target:sub}' ('sub' - with the items under them: the sub categories). The admin
 * menu editor (MenuItemForm) offers the registered kinds as its 'Type'; Expand() draws them when the menu is built.
 */
class MenuServiceLinks
{
    /**
     * kind => array("label" => string, "targets" => ?Closure(): array<string, string>, "sub" => bool, "draw" => Closure)
     * @var array<string, array>
     */
    protected static array $kinds = array();

    /**
     * Register a kind of item.
     * '$targets' - the choices of its target (id => title; null for a kind without one: all the top categories),
     * '$sub' - offers 'with the items under them',
     * '$draw' - function (MenuItem $item, string $target, bool $sub) : ?array: fills the item in place (its address,
     * its sub items) and returns null, or returns the items that replace it (empty - the item is dropped),
     * '$available' - function () : bool, asked when the kind is offered or drawn (a part the site switched off later
     * than the registration)
     */
    public static function Register(string $kind, string $label, ?Closure $targets, bool $sub, Closure $draw, ?Closure $available = null) : void
    {
        MenuServiceLinks::$kinds[$kind] = array("label" => $label, "targets" => $targets, "sub" => $sub, "draw" => $draw,
                                                "available" => $available);
    }

    protected static function Available(string $kind) : bool
    {
        if (!isset(MenuServiceLinks::$kinds[$kind])) return false;
        $available = MenuServiceLinks::$kinds[$kind]["available"];
        return !($available instanceof Closure) || (bool)$available();
    }

    /**
     * @return array<string, string> kind => label
     */
    public static function Kinds() : array
    {
        $result = array();
        foreach (MenuServiceLinks::$kinds as $kind => $data) {
            if (MenuServiceLinks::Available($kind)) $result[$kind] = (string)$data["label"];
        }
        return $result;
    }

    public static function Have(string $kind) : bool
    {
        return MenuServiceLinks::Available($kind);
    }

    /**
     * The choices of the target of '$kind' - null when it has none
     * @return array<string, string>|null
     */
    public static function Targets(string $kind) : ?array
    {
        $targets = MenuServiceLinks::$kinds[$kind]["targets"] ?? null;
        return ($targets instanceof Closure) ? $targets() : null;
    }

    public static function OffersSub(string $kind) : bool
    {
        return (bool)(MenuServiceLinks::$kinds[$kind]["sub"] ?? false);
    }

    /**
     * The kind, target and 'sub' of a link - null for an ordinary link
     * @return array{0:string, 1:string, 2:bool}|null
     */
    public static function Parse(string $link) : ?array
    {
        if (!preg_match('/^\{([a-z_]+)(?::([^:}]*))?(?::(sub))?\}$/', trim($link), $match)) return null;
        return array($match[1], (string)($match[2] ?? ""), ($match[3] ?? "") === "sub");
    }

    public static function Link(string $kind, string $target = "", bool $sub = false) : string
    {
        $link = "{" . $kind;
        if ($target !== "" || $sub) $link .= ":" . $target;
        if ($sub) $link .= ":sub";
        return $link . "}";
    }

    /**
     * Draw the items of the registered kinds in '$menu' (any depth) - an item of a kind no layer registered is
     * dropped (its link is no address)
     */
    public static function Expand(MenuItemList $menu) : void
    {
        foreach (array_reverse($menu->toArray(), true) as $index => $item) {
            if (!($item instanceof MenuItem)) continue;
            $parsed = MenuServiceLinks::Parse($item->getHref());
            if (is_null($parsed)) {
                MenuServiceLinks::Expand($item);
                continue;
            }
            [$kind, $target, $sub] = $parsed;
            $replace = MenuServiceLinks::Available($kind) ? (MenuServiceLinks::$kinds[$kind]["draw"])($item, $target, $sub) : array();
            if (is_array($replace)) {
                $menu->remove((int)$index);
                foreach (array_reverse($replace) as $new) {
                    if ($new instanceof MenuItem) $menu->insert($new, (int)$index);
                }
            }
            else {
                MenuServiceLinks::Expand($item);
            }
        }
    }
}
