class ToolTip {
    constructor() {
        this.tipElement = document.templateFactory.nodeList("<div class='TooltipPanel'></div>")[0];

        window.addEventListener("load", (event) => this.assignListeners(document));
        document.addEventListener(SparkEvent.DOM_UPDATED, (event) => this.assignListeners(event.source));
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

        //next to the pointer, inside the window: to the other side of the pointer where it would leave the window
        this.tipElement.style.left = "0px";
        this.tipElement.style.top = "0px";
        this.tipElement.style.visibility = "hidden";
        this.tipElement.style.display = "block";
        document.body.append(this.tipElement);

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

        //the panel is placed in the page (position: absolute)
        this.tipElement.style.left = (left + window.scrollX) + "px";
        this.tipElement.style.top = (top + window.scrollY) + "px";
        this.tipElement.style.visibility = "";

        this.timerID = setTimeout((event) => {
             this.hide(element, event);
        }, 3000);
    }

    /**
     *
     * @param element {HTMLElement}
     * @param event
     */
    hide(element, event) {
        clearTimeout(this.timerID);

        document.querySelector(".TooltipPanel")?.remove();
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