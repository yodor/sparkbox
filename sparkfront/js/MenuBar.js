function isMob() {
    if (navigator.userAgent.match(/Android/i)
        || navigator.userAgent.match(/webOS/i)
        || navigator.userAgent.match(/iPhone/i)
        || navigator.userAgent.match(/iPad/i)
        || navigator.userAgent.match(/iPod/i)
        || navigator.userAgent.match(/BlackBerry/i)
        || navigator.userAgent.match(/Windows Phone/i)
    ) {
        return true;
    } else {
        return false;
    }
}

class Point {
    constructor(x, y) {
        this.x = x;
        this.y = y;
    }
}

class MenuBar extends Component {

    constructor() {
        super();
        this.class = ".MenuBar";

        this.menu = "";
        /**
         *
         * @type {HTMLElement} .MenuBar .ItemList
         */
        this.itemList = null;
        /**
         *
         * @type {HTMLElement} .MenuBar .toggle
         */
        this.toggle = null;

        /**
         * The sub menus waiting to close: item => timer - the mouse can leave an item and come back in this time
         * @type {Map<HTMLElement, number>}
         */
        this.leaveTimers = new Map();

        /**
         * How long an open sub menu stays after the mouse leaves its item (ms)
         * @type {number}
         */
        this.leaveDelay = 300;

    }
    isTouchEnabled() {
        return ('ontouchstart' in window) || (navigator.maxTouchPoints > 0) || (navigator.msMaxTouchPoints > 0);
    }

    initialize() {

        super.initialize();

        if (!this.element) {
            //console.log("Not initializing for having noattach attribute");
            return;
        }

        this.itemList = this.element.querySelector(".ItemList");

        if (this.itemList) {

            this.toggle = this.element.querySelector(".toggle");
            this.toggle.addEventListener("click", ()=>this.toggleMenu());

            this.itemList.querySelectorAll(".Item").forEach((barItem)=>{

                if (!this.isTouchEnabled() && !this.element.hasAttribute("noattach")) {
                    barItem.addEventListener("mouseenter", () => this.menuEnter(barItem));
                    barItem.addEventListener("mouseleave", () => this.menuLeave(barItem));
                }

                barItem.addEventListener("click", (event)=>this.menuAction(barItem, event));

            });

        }

    }

    toggleMenu() {

        if (this.element.hasAttribute("open")) {
            this.element.removeAttribute("open");
        }
        else {
            this.element.setAttribute("open", "");
        }

    }

    /**
     *
     * @param item {HTMLElement}
     * @param event {Event}
     */
    menuAction(item, event)
    {
        event.preventDefault();
        event.stopPropagation();

        const href = item.querySelector("[href]")?.getAttribute("href");
        //console.log(link);
        if (href) {
            window.location.href = href;
        }
    }



    leaveAll() {

        this.itemList.querySelectorAll(".Item").forEach((barItem)=>{
            this.closeItem(barItem);
        });

    }

    /**
     * Add/Remove css class Hover to 'item'
     * @param item {HTMLElement} .Item
     * @param mode {boolean}
     */
    setItemSelected(item, mode) {

        if (!item) return;

        if (mode) {
            item.classList.add("Hover");
        }
        else {
            item.classList.remove("Hover");
        }
    }

    /**
     * Set selected and open submenu if any
     * @param item {HTMLElement} .Item
     */
    menuEnter(item) {

        //back in time: the item (and the items it is under) stay open
        this.cancelLeave(item);
        //another item of the same list: its sub menu closes now - one sub menu open at a time
        item.parentElement?.querySelectorAll(":scope > .Item").forEach((other) => {
            if (other !== item && (this.leaveTimers.has(other) || other.classList.contains("Hover"))) this.closeItem(other);
        });

        //show in-front of the others
        this.element.style.zIndex = "100";

        //selected first: the hover style can change the item's border, the sub menu is placed by it
        this.setItemSelected(item, true);

        const subMenu = item.querySelector(".ItemList.Submenu");

        if (subMenu?.childNodes.length>0) {

            //'left' and 'top' of an absolute box count from the padding edge of the item - inside its border:
            //take the border off, so the sub menu starts right at the item's edge (a gap closed it on the way down)
            const pos = new Point(0,0);

            if (item.closest(".ItemList.Submenu")) {
                //open submenu to the right
                pos.x = item.offsetWidth - item.clientLeft;
                pos.y = -item.clientTop;
            }
            else {
                //open submenu down below
                pos.x = -item.clientLeft;
                pos.y = item.offsetHeight - item.clientTop;
            }

            subMenu.setAttribute("open", "");

            subMenu.style.left = pos.x + "px";
            subMenu.style.top = pos.y + "px";

        }

    }


    /**
     * The mouse left the item: an open sub menu closes after leaveDelay (entering another item of the list closes it
     * at once), an item without one now
     * @param mitem {HTMLElement}
     */
    menuLeave(mitem) {

        if (!mitem.querySelector(".ItemList.Submenu[open]")) {
            this.closeItem(mitem);
            return;
        }
        this.cancelLeave(mitem);
        this.leaveTimers.set(mitem, window.setTimeout(() => this.closeItem(mitem), this.leaveDelay));
    }

    /**
     * Stop the pending close of the item and of the items it is under
     * @param item {HTMLElement}
     */
    cancelLeave(item) {
        for (let node = item; node && node !== this.element; node = node.parentElement) {
            if (!this.leaveTimers.has(node)) continue;
            window.clearTimeout(this.leaveTimers.get(node));
            this.leaveTimers.delete(node);
        }
    }

    /**
     * Close the item now - its sub menus, its hover
     * @param mitem {HTMLElement}
     */
    closeItem(mitem) {

        if (this.leaveTimers.has(mitem)) {
            window.clearTimeout(this.leaveTimers.get(mitem));
            this.leaveTimers.delete(mitem);
        }

        mitem.querySelectorAll(".ItemList.Submenu").forEach((item)=> {
            item.removeAttribute("open");
        });
        mitem.querySelectorAll(".Item.Hover").forEach((item)=> this.setItemSelected(item, false));

        this.setItemSelected(mitem, false);

        //remove the inline z-index when nothing is open
        if (!this.element.querySelector(".ItemList.Submenu[open]")) this.element.style.zIndex = "";
    }

}