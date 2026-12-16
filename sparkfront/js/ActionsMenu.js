/**
 * The '⋯' menus of the row actions (Action::RenderActionsMenu - the admin lists and trees): the browser opens and
 * closes them (popover - Esc, a click outside); here they are placed under their button, inside the window (above
 * it near the bottom), and closed when the page or a list scrolls (they would stay where they opened)
 */
class ActionsMenu {
    constructor() {
        //'toggle' does not bubble - listened to while it goes down (capture)
        document.addEventListener("toggle", (event) => this.onToggle(event), true);
        document.addEventListener("scroll", (event) => this.closeOpen(event), true);
        //an action chosen: the menu closes before it goes (a dialog it opens - the sections of a product - stays alone)
        document.addEventListener("click", (event) => {
            const action = event.target instanceof Element ? event.target.closest(".ActionsMenu > .list .Action") : null;
            action?.closest(".list")?.hidePopover();
        });
        window.addEventListener("resize", () => this.closeOpen(null));
    }

    onToggle(event) {
        const list = event.target;
        if (!(list instanceof HTMLElement) || !list.matches(".ActionsMenu > .list")) return;
        if (event.newState !== "open") return;
        const button = list.parentElement.querySelector("button.more");
        if (!button) return;
        this.place(list, button);
    }

    place(list, button) {
        const margin = 8;
        const gap = 4;
        const box = button.getBoundingClientRect();
        const width = list.offsetWidth;
        const height = list.offsetHeight;
        const viewWidth = document.documentElement.clientWidth;
        const viewHeight = document.documentElement.clientHeight;

        //by the button's edge on its side of the window (the rows' menus on the right, the page menus on the left),
        //under it - above it when there is no room
        let left = (box.left + box.width / 2 < viewWidth / 2) ? box.left : box.right - width;
        left = Math.max(margin, Math.min(left, viewWidth - margin - width));
        let top = box.bottom + gap;
        if (top + height > viewHeight - margin) top = Math.max(margin, box.top - gap - height);

        list.style.left = left + "px";
        list.style.top = top + "px";
    }

    closeOpen(event) {
        //a scroll inside the open menu itself (a long menu) keeps it
        if (event && event.target instanceof Element && event.target.closest(".ActionsMenu > .list")) return;
        document.querySelectorAll(".ActionsMenu > .list:popover-open").forEach((list) => list.hidePopover());
    }
}

document.actionsMenu = new ActionsMenu();
