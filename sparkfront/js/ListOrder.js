/**
 * Drag and drop ordering of an admin list of an OrderedDataBean: drag a row to its place (a line shows where), drop:
 * the row's 'fixed' position (ChangePositionResponder), the page reloads in place. Pointer events - the mouse, a
 * finger, a pen; Escape cancels, as a release away from the list (or at the row's own place). Only while the list shows the positions in their order (the default order, or the
 * position ascending). The menus keep the moves by steps.
 *
 *  - a list (TableView[reorder] - BeanList): the position cell is the handle; 'reorder' is the key of the rows, each
 *    position cell carries the key's value of its row
 *  - a gallery in its grid (.GridMode[reorder] - GalleryView): the photo is the handle (its links work as before);
 *    the items carry 'itemid' and 'pos', the place is before / after the photo under the pointer
 */
class ListOrder {

    /**
     * @param view {HTMLElement} .TableView[reorder]
     */
    constructor(view) {
        this.view = view;
        this.viewport = view.querySelector(".viewport") ?? view;
        this.key = view.getAttribute("reorder");
        this.grid = view.classList.contains("GridMode");
        this.drag = null;

        view.classList.add("Reorder");
        this.viewport.addEventListener("pointerdown", (event) => this.start(event));
        //no click after a drag (the photo opens on a click)
        this.viewport.addEventListener("click", (event) => {
            if (!this.dropped) return;
            this.dropped = false;
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
    }

    /**
     * The list shows the positions in their order (no other column is the order)
     * @returns {boolean}
     */
    static Ordered() {
        const params = new URL(location.href).searchParams;
        const column = params.get("orderby");
        if (column === null || column === "") return true;
        return column === "position" && (params.get("orderdir") ?? "ASC").toUpperCase() === "ASC";
    }

    /**
     * The handle of '$element' (its row / item) - null if none
     */
    handle(element) {
        if (!(element instanceof Element)) return null;
        //the checkbox of the selection (in the same cell), the links and buttons stay what they are
        if (element.closest("input, a:not(.ImagePopup), button, select, textarea")) return null;
        if (this.grid) {
            const item = element.closest(".GalleryViewItem[itemid]");
            return (item && item.parentElement === this.viewport) ? item : null;
        }
        const cell = element.closest(".Cell[column='position']:not(.Header)");
        return (cell && cell.parentElement === this.viewport) ? cell : null;
    }

    /**
     * The rows: their handles, the id and the position of each
     * @returns {{cell: HTMLElement, id: string, position: number}[]}
     */
    rows() {
        if (this.grid) {
            return [...this.viewport.querySelectorAll(":scope > .GalleryViewItem[itemid]")]
                .map((item) => ({cell: item, id: item.getAttribute("itemid"), position: parseInt(item.getAttribute("pos") ?? "", 10)}))
                .filter((row) => row.id && row.position > 0);
        }
        return [...this.viewport.querySelectorAll(":scope > .Cell[column='position']:not(.Header)")]
            .map((cell) => ({cell: cell, id: cell.getAttribute(this.key), position: parseInt(cell.textContent.trim(), 10)}))
            .filter((row) => row.id && row.position > 0);
    }

    /**
     * The elements of the row of the handle '$cell' - the grid of a list has no row elements: its cells at that height
     */
    rowCells(cell) {
        if (this.grid) return [cell];
        const top = cell.offsetTop;
        return [...this.viewport.querySelectorAll(":scope > .Cell:not(.Header)")].filter((item) => item.offsetTop === top);
    }

    start(event) {
        if (event.button !== 0 || this.drag) return;
        const cell = this.handle(event.target);
        if (!cell) return;
        const rows = this.rows();
        const index = rows.findIndex((row) => row.cell === cell);
        if (index < 0 || rows.length < 2) return;

        event.preventDefault();
        cell.setPointerCapture(event.pointerId);
        this.drag = {cell: cell, rows: rows, index: index, startY: event.clientY, startX: event.clientX, moving: false, target: index, y: event.clientY, x: event.clientX, pointer: event.pointerId};

        const move = (e) => this.move(e);
        const end = (e) => this.end(e, true);
        const cancel = (e) => this.end(e, false);
        const key = (e) => { if (e.key === "Escape") this.end(e, false); };
        this.drag.listeners = () => {
            cell.removeEventListener("pointermove", move);
            cell.removeEventListener("pointerup", end);
            cell.removeEventListener("pointercancel", cancel);
            document.removeEventListener("keydown", key);
        };
        cell.addEventListener("pointermove", move);
        cell.addEventListener("pointerup", end);
        cell.addEventListener("pointercancel", cancel);
        document.addEventListener("keydown", key);
    }

    move(event) {
        const drag = this.drag;
        if (!drag) return;
        drag.y = event.clientY;
        drag.x = event.clientX;
        if (!drag.moving) {
            if (Math.abs(event.clientY - drag.startY) < 4 && Math.abs(event.clientX - drag.startX) < 4) return;
            drag.moving = true;
            this.view.classList.add("dragging");
            drag.cells = this.rowCells(drag.cell);
            drag.cells.forEach((item) => item.classList.add("dragged"));
            drag.line = document.createElement("div");
            drag.line.className = "ListOrderLine";
            document.body.append(drag.line);
            this.scroll();
        }
        this.place();
    }

    /**
     * The gap under the pointer: before row 'target' (rows.length - after the last), the line there
     */
    place() {
        const drag = this.drag;
        const rects = drag.rows.map((row) => row.cell.getBoundingClientRect());
        let target = rects.length;
        if (this.grid) {
            //the photo under the pointer (else the nearest): before it, or after it on its right half
            let best = 0, distance = Infinity;
            rects.forEach((rect, i) => {
                const dx = Math.max(rect.left - drag.x, 0, drag.x - rect.right);
                const dy = Math.max(rect.top - drag.y, 0, drag.y - rect.bottom);
                const d = dx * dx + dy * dy;
                if (d < distance) { distance = d; best = i; }
            });
            const rect = rects[best];
            target = (drag.x < rect.left + rect.width / 2) ? best : best + 1;
            const x = (target === best) ? rect.left : rect.right;
            drag.line.classList.add("vertical");
            drag.line.style.left = (x - 2) + "px";
            drag.line.style.top = rect.top + "px";
            drag.line.style.height = rect.height + "px";
            drag.line.style.width = "";
        }
        else {
            for (let i = 0; i < rects.length; i++) {
                if (drag.y < rects[i].top + rects[i].height / 2) {
                    target = i;
                    break;
                }
            }
            const list = this.viewport.getBoundingClientRect();
            const y = (target < rects.length) ? rects[target].top : rects[rects.length - 1].bottom;
            drag.line.style.left = list.left + "px";
            drag.line.style.width = Math.min(list.width, this.viewport.clientWidth || list.width) + "px";
            drag.line.style.top = (Math.max(list.top, Math.min(list.bottom, y)) - 1) + "px";
        }
        //released away from the list - no move (a way to cancel, as Escape)
        //the box of the rows (a gallery's photos may not fill its width)
        const box = this.grid ? {
            left: Math.min(...rects.map((r) => r.left)), right: Math.max(...rects.map((r) => r.right)),
            top: Math.min(...rects.map((r) => r.top)), bottom: Math.max(...rects.map((r) => r.bottom)),
        } : this.viewport.getBoundingClientRect();
        const margin = 48;
        const away = drag.x < box.left - margin || drag.x > box.right + margin || drag.y < box.top - margin || drag.y > box.bottom + margin;
        if (away) target = drag.index;
        this.view.classList.toggle("cancel", away);

        drag.target = target;
        drag.line.hidden = (target === drag.index || target === drag.index + 1);
    }

    /**
     * Near the edges of the list's box (or of the window) the list scrolls - while dragging
     */
    scroll() {
        const drag = this.drag;
        if (!drag || !drag.moving) return;
        const edge = 40;
        const box = this.viewport.getBoundingClientRect();
        const boxScrolls = this.viewport.scrollHeight > this.viewport.clientHeight + 1;
        const top = boxScrolls ? Math.max(box.top, 0) : 0;
        const bottom = boxScrolls ? Math.min(box.bottom, window.innerHeight) : window.innerHeight;
        let step = 0;
        if (drag.y < top + edge) step = -Math.ceil((top + edge - drag.y) / 4);
        else if (drag.y > bottom - edge) step = Math.ceil((drag.y - (bottom - edge)) / 4);
        if (step !== 0) {
            if (boxScrolls) this.viewport.scrollTop += step; else window.scrollBy(0, step);
            this.place();
        }
        drag.frame = requestAnimationFrame(() => this.scroll());
    }

    end(event, drop) {
        const drag = this.drag;
        if (!drag) return;
        this.drag = null;
        drag.listeners();
        if (drag.frame) cancelAnimationFrame(drag.frame);
        if (drag.cell.hasPointerCapture?.(drag.pointer)) drag.cell.releasePointerCapture(drag.pointer);
        drag.line?.remove();
        drag.cells?.forEach((item) => item.classList.remove("dragged"));
        this.view.classList.remove("dragging", "cancel");
        //the click that ends a drag is not a click on the item
        if (drag.moving) {
            this.dropped = true;
            setTimeout(() => this.dropped = false, 0);
        }
        if (!drop || !drag.moving) return;

        const position = ListOrder.NewPosition(drag.rows.map((row) => row.position), drag.index, drag.target);
        if (position < 1) return;
        const url = new URL(location.href);
        url.searchParams.set("responder", "ChangePositionResponder");
        url.searchParams.set("type", "fixed");
        url.searchParams.set("item_id", drag.rows[drag.index].id);
        url.searchParams.set("position", String(position));
        this.view.classList.add("saving");
        location.href = url.toString();
    }

    /**
     * The position for OrderedDataBean::reorderFixed() (the row taken out, then put in at the position) of the row
     * 'from' dropped before the row 'target' (positions.length - after the last); 0 - the place does not change
     * @param positions {number[]} the positions of the rows shown, in their order
     * @param from {number}
     * @param target {number}
     * @returns {number}
     */
    static NewPosition(positions, from, target) {
        if (target === from || target === from + 1) return 0;
        const source = positions[from];
        if (target >= positions.length) {
            const last = positions[positions.length - 1];
            return (last > source) ? last : last + 1;
        }
        const next = positions[target];
        return (next > source) ? next - 1 : next;
    }
}

document.addEventListener("DOMContentLoaded", () => {
    if (!ListOrder.Ordered()) return;
    document.querySelectorAll(".TableView[reorder], .GridMode[reorder]").forEach((view) => {
        view.listOrder = new ListOrder(view);
    });
});

/**
 * Drag and drop of an admin tree (BeanTree - NestedSetBean): a node with its branch goes before or after another
 * node (the upper / lower quarter of its row) or into it as its last child (the middle) - a line shows the place, the
 * node is outlined for 'into'. Drop: ChangePositionResponder 'place' (parent_id, before_id), the page reloads in
 * place. Escape cancels, as a release away from the tree or onto the node's own branch.
 *
 * The tree: ul.NodeChilds > li.NodeOuter > .Node[nodeid] (+ ul.NodeChilds of its children).
 */
class TreeOrder {

    constructor(view) {
        this.view = view;
        this.drag = null;
        view.classList.add("Reorder");
        view.addEventListener("pointerdown", (event) => this.start(event));
        view.addEventListener("click", (event) => {
            if (!this.dropped) return;
            this.dropped = false;
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
    }

    /**
     * The row of a node under '$element' - its links, buttons and the fold button stay what they are
     */
    handle(element) {
        if (!(element instanceof Element)) return null;
        if (element.closest("a[href], button, input, select, textarea, .Handle, .node_actions, [popover]")) return null;
        const node = element.closest(".Node[nodeid]");
        return (node && this.view.contains(node)) ? node : null;
    }

    static Item(node) {
        return node.closest("li.NodeOuter");
    }

    /**
     * The id of the parent of the node row '$node' (0 the top level)
     */
    static ParentID(node) {
        const parent = TreeOrder.Item(node)?.parentElement?.closest("li.NodeOuter")?.querySelector(":scope > .Node[nodeid]");
        return parent ? parent.getAttribute("nodeid") : "0";
    }

    /**
     * The id of the next sibling of the node row '$node' ("0" none)
     */
    static NextID(node) {
        let next = TreeOrder.Item(node)?.nextElementSibling;
        while (next && !next.matches("li.NodeOuter")) next = next.nextElementSibling;
        return next?.querySelector(":scope > .Node[nodeid]")?.getAttribute("nodeid") ?? "0";
    }

    start(event) {
        if (event.button !== 0 || this.drag) return;
        const node = this.handle(event.target);
        if (!node) return;
        event.preventDefault();
        node.setPointerCapture(event.pointerId);
        this.drag = {node: node, item: TreeOrder.Item(node), startX: event.clientX, startY: event.clientY, x: event.clientX, y: event.clientY, moving: false, place: null, pointer: event.pointerId};

        const move = (e) => this.move(e);
        const end = (e) => this.end(e, true);
        const cancel = (e) => this.end(e, false);
        const key = (e) => { if (e.key === "Escape") this.end(e, false); };
        this.drag.listeners = () => {
            node.removeEventListener("pointermove", move);
            node.removeEventListener("pointerup", end);
            node.removeEventListener("pointercancel", cancel);
            document.removeEventListener("keydown", key);
        };
        node.addEventListener("pointermove", move);
        node.addEventListener("pointerup", end);
        node.addEventListener("pointercancel", cancel);
        document.addEventListener("keydown", key);
    }

    move(event) {
        const drag = this.drag;
        if (!drag) return;
        drag.x = event.clientX;
        drag.y = event.clientY;
        if (!drag.moving) {
            if (Math.abs(drag.x - drag.startX) < 4 && Math.abs(drag.y - drag.startY) < 4) return;
            drag.moving = true;
            this.view.classList.add("dragging");
            drag.item.classList.add("dragged");
            drag.line = document.createElement("div");
            drag.line.className = "ListOrderLine";
            document.body.append(drag.line);
            this.scroll();
        }
        this.place();
    }

    /**
     * The place under the pointer: {parent, before} and the line / the outline that shows it - null none
     */
    place() {
        const drag = this.drag;
        drag.into?.classList.remove("dropInto");
        drag.into = null;
        drag.place = null;
        drag.line.hidden = true;

        const nodes = [...this.view.querySelectorAll(".Node[nodeid]")].filter((n) => n.checkVisibility?.() ?? true);
        const box = this.view.getBoundingClientRect();
        const margin = 48;
        const away = drag.x < box.left - margin || drag.x > box.right + margin || drag.y < box.top - margin || drag.y > box.bottom + margin;
        this.view.classList.toggle("cancel", away);
        if (away || nodes.length < 1) return;

        //under the last row - the end of the top level
        const last = nodes[nodes.length - 1].getBoundingClientRect();
        if (drag.y > last.bottom + 6) {
            const top = this.view.querySelector(":scope ul.NodeChilds > li.NodeOuter > .Node[nodeid] > a.Action") ?? nodes[0];
            const left = top.getBoundingClientRect().left;
            drag.place = {parent: "0", before: "0"};
            drag.line.style.left = left + "px";
            drag.line.style.width = Math.max(box.right - left, 40) + "px";
            drag.line.style.top = (last.bottom + 2) + "px";
            drag.line.hidden = false;
            return;
        }

        //the row at the pointer's height (else the nearest)
        let target = null, distance = Infinity;
        for (const n of nodes) {
            const r = n.getBoundingClientRect();
            const d = (drag.y < r.top) ? r.top - drag.y : (drag.y > r.bottom ? drag.y - r.bottom : 0);
            if (d < distance) { distance = d; target = n; }
            if (d === 0) break;
        }
        //not into its own branch
        if (!target || drag.item.contains(target)) {
            this.view.classList.add("cancel");
            return;
        }
        this.view.classList.remove("cancel");

        const r = target.getBoundingClientRect();
        const part = (drag.y - r.top) / Math.max(r.height, 1);
        const id = target.getAttribute("nodeid");
        let y;
        if (part < 0.25) {
            drag.place = {parent: TreeOrder.ParentID(target), before: id};
            y = r.top;
        }
        else if (part > 0.75 && !(TreeOrder.Item(target).querySelector(":scope > ul.NodeChilds > li.NodeOuter"))) {
            //after it (a node with children shown: its children come after it - 'into' then)
            drag.place = {parent: TreeOrder.ParentID(target), before: TreeOrder.NextID(target)};
            y = r.bottom;
        }
        else {
            drag.place = {parent: id, before: "0"};
            drag.into = target;
            target.classList.add("dropInto");
            return;
        }
        //the line at the level of the target
        const label = target.querySelector(":scope > a.Action") ?? target;
        const left = label.getBoundingClientRect().left;
        drag.line.style.left = left + "px";
        drag.line.style.width = Math.max(box.right - left, 40) + "px";
        drag.line.style.top = (y - 1) + "px";
        drag.line.hidden = false;
    }

    scroll() {
        const drag = this.drag;
        if (!drag || !drag.moving) return;
        const edge = 40;
        let step = 0;
        if (drag.y < edge) step = -Math.ceil((edge - drag.y) / 4);
        else if (drag.y > window.innerHeight - edge) step = Math.ceil((drag.y - (window.innerHeight - edge)) / 4);
        if (step !== 0) {
            window.scrollBy(0, step);
            this.place();
        }
        drag.frame = requestAnimationFrame(() => this.scroll());
    }

    end(event, drop) {
        const drag = this.drag;
        if (!drag) return;
        this.drag = null;
        drag.listeners();
        if (drag.frame) cancelAnimationFrame(drag.frame);
        if (drag.node.hasPointerCapture?.(drag.pointer)) drag.node.releasePointerCapture(drag.pointer);
        drag.line?.remove();
        drag.into?.classList.remove("dropInto");
        drag.item.classList.remove("dragged");
        this.view.classList.remove("dragging", "cancel");
        if (drag.moving) {
            this.dropped = true;
            setTimeout(() => this.dropped = false, 0);
        }
        if (!drop || !drag.moving || !drag.place) return;

        //at its place already: the same parent, before its next sibling (or itself)
        const id = drag.node.getAttribute("nodeid");
        if (drag.place.parent === TreeOrder.ParentID(drag.node) && (drag.place.before === TreeOrder.NextID(drag.node) || drag.place.before === id)) return;

        const url = new URL(location.href);
        url.searchParams.set("responder", "ChangePositionResponder");
        url.searchParams.set("type", "place");
        url.searchParams.set("item_id", id);
        url.searchParams.set("parent_id", drag.place.parent);
        url.searchParams.set("before_id", drag.place.before);
        this.view.classList.add("saving");
        location.href = url.toString();
    }
}

document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll(".TreeView[reorder='tree']").forEach((view) => {
        view.treeOrder = new TreeOrder(view);
    });
});
