/**
 * The tooltips of the page: an element with a 'tooltip' attribute shows its text next to the pointer.
 * The panel is a popover (popover="manual") - in the top layer of the page, above the menus (ActionsMenu), the
 * dialogs and anything with a z-index, without competing with them; placed inside the window; closed by a click.
 */
class ToolTip {
    constructor() {
        this.tipElement = document.templateFactory.nodeList("<div class='TooltipPanel'></div>")[0];
        //the top layer where the browser has it (popover), else above the page by its z-index
        this.topLayer = typeof this.tipElement.showPopover === "function";
        if (this.topLayer) this.tipElement.setAttribute("popover", "manual");

        window.addEventListener("load", (event) => this.assignListeners(document));
        document.addEventListener(SparkEvent.DOM_UPDATED, (event) => this.assignListeners(event.source));
        //a click (opening a menu, a dialog) ends the tooltip
        document.addEventListener("pointerdown", () => this.hide(null, null), true);
        this.timerID = null;
    }

    /**
     *
     * @param element {HTMLElement}
     * @param event
     */
    show(element, event) {

        this.hide(element, event);

        //text, not markup: a tooltip can carry what people typed (a caption, a file name)
        this.tipElement.textContent = element.getAttribute("tooltip");

        //measured hidden, then next to the pointer inside the window: to the other side of the pointer where it
        //would leave the window
        this.tipElement.style.left = "0px";
        this.tipElement.style.top = "0px";
        this.tipElement.style.visibility = "hidden";
        if (!this.tipElement.isConnected) document.body.append(this.tipElement);
        if (this.topLayer) {
            this.tipElement.showPopover();
        }
        else {
            this.tipElement.style.display = "block";
        }

        const margin = 8;
        const gap = 20;
        const width = this.tipElement.offsetWidth;
        const height = this.tipElement.offsetHeight;
        const viewWidth = document.documentElement.clientWidth;
        const viewHeight = document.documentElement.clientHeight;

        let left = event.clientX + gap;
        if (left + width > viewWidth - margin) left = event.clientX - gap - width;
        left = Math.max(margin, Math.min(left, viewWidth - margin - width));

        let top = event.clientY + gap;
        if (top + height > viewHeight - margin) top = event.clientY - gap - height;
        top = Math.max(margin, Math.min(top, viewHeight - margin - height));

        //position: fixed - the window's coordinates
        this.tipElement.style.left = left + "px";
        this.tipElement.style.top = top + "px";
        this.tipElement.style.visibility = "";

        this.timerID = setTimeout(() => this.hide(element, null), 3000);
    }

    /**
     *
     * @param element {HTMLElement}
     * @param event
     */
    hide(element, event) {
        clearTimeout(this.timerID);
        if (this.topLayer) {
            if (this.tipElement.matches(":popover-open")) this.tipElement.hidePopover();
        }
        else {
            this.tipElement.style.display = "none";
        }
    }


    assignListeners(parentNode) {

        parentNode.querySelectorAll("[tooltip]").forEach( (element) => {
            //once per element - DOM_UPDATED comes again for the same parts
            if (element.tooltipBound) return;
            element.tooltipBound = true;

            element.addEventListener("mouseenter", (event)=>document.tooltip.show(element,event));
            element.addEventListener("mouseleave", (event)=>document.tooltip.hide(element,event));

        });
    }

}

document.tooltip = new ToolTip();
