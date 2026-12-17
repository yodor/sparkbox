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
            this.menuLeave(barItem);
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
     *
     * @param mitem {HTMLElement}
     */
    menuLeave(mitem) {

        mitem.querySelectorAll(".ItemList.Submenu").forEach((item)=> {
            item.removeAttribute("open");
        });

        //remove the inline z-index
        this.element.style.zIndex = "";

        this.setItemSelected(mitem, false);
    }




}