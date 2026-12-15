/**
 * The admin frame (SparkAdminPage): the height of the sticky header of the main pane (actions, title, filters - it
 * wraps on narrow screens) as --admin-header-height on the main pane - the lists use it to fit their box to the screen
 * (sticky column titles, the pager always in view: AdminMainPane.css)
 */
class AdminPage {
    constructor() {
        document.addEventListener("DOMContentLoaded", () => this.watchHeader());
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
