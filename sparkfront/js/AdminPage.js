/**
 * The admin frame (SparkAdminPage): the menu handles - a button after each section with sub items opens or closes
 * them without leaving the page (phones too; the section's own link still opens its page); the height of the sticky header of the main pane (actions, title, filters - it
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
     * A handle (button) for each item of the admin menu with sub items: open / closed (aria-expanded) - the active
     * section starts open. The opened sections are kept for the session (sessionStorage) - a page later they are open.
     */
    menuHandles() {
        const menu = document.querySelector(".admin_menu");
        if (!menu) return;
        const key = "AdminMenu:open";
        let stored = [];
        try { stored = JSON.parse(sessionStorage.getItem(key) || "[]"); } catch (e) { stored = []; }
        const opened = new Set(Array.isArray(stored) ? stored : []);
        const save = () => { try { sessionStorage.setItem(key, JSON.stringify(Array.from(opened))); } catch (e) {} };

        menu.querySelectorAll(".Item[have_submenu]").forEach((item, index) => {
            const link = item.querySelector(":scope > .Link");
            const submenu = item.querySelector(":scope > .Submenu");
            if (!link || !submenu) return;
            const name = link.getAttribute("href") || String(index);
            if (!submenu.id) submenu.id = "admin-menu-" + index;

            const handle = document.createElement("button");
            handle.type = "button";
            handle.className = "handle";
            handle.setAttribute("aria-controls", submenu.id);
            const caption = (link.textContent || "").trim();
            handle.setAttribute("aria-label", caption);
            link.after(handle);

            const active = item.getAttribute("active") === "1";
            const isOpen = () => active ? !item.hasAttribute("closed") : item.hasAttribute("open");
            const set = (open) => {
                if (active) {
                    if (open) item.removeAttribute("closed"); else item.setAttribute("closed", "");
                }
                else {
                    if (open) item.setAttribute("open", ""); else item.removeAttribute("open");
                }
                handle.setAttribute("aria-expanded", open ? "true" : "false");
            };
            //the active section open unless closed in this session, the others as left
            set(active ? !opened.has("-" + name) : opened.has(name));

            handle.addEventListener("click", (event) => {
                //the item's own click opens its page (MenuBar)
                event.preventDefault();
                event.stopPropagation();
                const open = !isOpen();
                set(open);
                opened.delete(name);
                opened.delete("-" + name);
                if (active && !open) opened.add("-" + name);
                if (!active && open) opened.add(name);
                save();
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
