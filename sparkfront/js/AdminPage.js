/**
 * The admin frame (SparkAdminPage): the menu handles - a button after each section with sub items opens or closes
 * them without leaving the page, one branch at a time (phones too; the section's own link opens its page, its branch
 * open); the height of the sticky header of the main pane (actions, title, filters - it
 * wraps on narrow screens) as --admin-header-height on the main pane - the lists use it to fit their box to the screen
 * (sticky column titles, the pager always in view: AdminMainPane.css)
 */
class AdminPage {
    constructor() {
        document.addEventListener("DOMContentLoaded", () => {
            this.watchHeader();
            this.menuHandles();
        });
    }

    /**
     * A handle (button) for each item of the admin menu with sub items: open / closed (aria-expanded). One branch at a
     * time: opening a section closes the open sections beside it (and so everything under them). Each page starts with
     * the branch of its own section open - a click on a section opens its page with its sub items shown.
     */
    menuHandles() {
        const menu = document.querySelector(".admin_menu");
        if (!menu) return;
        const setters = new Map();

        menu.querySelectorAll(".Item[have_submenu]").forEach((item, index) => {
            const link = item.querySelector(":scope > .Link");
            const submenu = item.querySelector(":scope > .Submenu");
            if (!link || !submenu) return;
            if (!submenu.id) submenu.id = "admin-menu-" + index;

            const handle = document.createElement("button");
            handle.type = "button";
            handle.className = "handle";
            handle.setAttribute("aria-controls", submenu.id);
            handle.setAttribute("aria-label", (link.textContent || "").trim());
            link.after(handle);

            //[active] - the branch of this page, open unless [closed]; the others open with [open]
            const active = item.getAttribute("active") === "1";
            const isOpen = () => active ? !item.hasAttribute("closed") : item.hasAttribute("open");
            const set = (open) => {
                item.toggleAttribute(active ? "closed" : "open", active ? !open : open);
                handle.setAttribute("aria-expanded", open ? "true" : "false");
            };
            setters.set(item, { isOpen, set });
            set(active);

            handle.addEventListener("click", (event) => {
                //the item's own click opens its page (MenuBar)
                event.preventDefault();
                event.stopPropagation();
                const open = !isOpen();
                if (open) {
                    //one branch: the sections beside this one close
                    item.parentElement?.querySelectorAll(":scope > .Item[have_submenu]").forEach((other) => {
                        if (other === item) return;
                        setters.get(other)?.set(false);
                        other.querySelectorAll(".Item[have_submenu]").forEach((inner) => setters.get(inner)?.set(false));
                    });
                }
                set(open);
            });
        });
    }

    watchHeader() {
        const pane = document.querySelector(".basePane .mainPane");
        const header = pane?.querySelector(":scope > .header");
        if (!pane || !header) return;
        const update = () => pane.style.setProperty("--admin-header-height", header.offsetHeight + "px");
        update();
        new ResizeObserver(update).observe(header);
    }
}

document.adminPage = new AdminPage();
