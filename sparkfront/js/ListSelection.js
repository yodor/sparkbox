/**
 * The selection of an admin list (BeanList::enableSelection()): the checkboxes of the rows, the checkbox of the
 * page, the bar in the page header - the count, 'select all N' of the filtered list, the actions, clear.
 * The selection is kept while paging (sessionStorage) - one per list and filter: a new filter is a new selection.
 * An action is a POST to the list's own address (BulkActionResponder) with the ids, or 'all' for the whole
 * filtered list; the server takes only the ids of the list.
 */
class ListSelection {

    /**
     * @param view {HTMLElement} the TableView with the settings (script.ListSelectionSettings)
     */
    constructor(view) {
        this.view = view;
        this.settings = JSON.parse(view.querySelector("script.ListSelectionSettings").textContent);
        this.total = parseInt(view.getAttribute("resultsTotal") || "0");
        this.key = "ListSelection:" + ListSelection.ListKey();
        this.load();

        this.boxes = [...view.querySelectorAll(".viewport > .Cell input.select")];
        this.pageBox = view.querySelector("input.select_page");

        this.boxes.forEach((box) => {
            box.checked = this.all || this.ids.has(box.value);
            box.addEventListener("change", () => this.onBox(box));
        });
        this.pageBox?.addEventListener("change", () => this.onPage());

        this.bar = this.createBar();
        this.update();
    }

    /**
     * The list and its filter: the address without the paging, the order and the requests
     */
    static ListKey() {
        const params = new URLSearchParams(location.search);
        ["page", "orderby", "orderdir", "responder", "bulk"].forEach((name) => params.delete(name));
        params.sort();
        return location.pathname.replace(/\/+$/, "") + "?" + params.toString();
    }

    load() {
        let state = {};
        try {
            state = JSON.parse(sessionStorage.getItem(this.key) || "{}");
        }
        catch (e) {
            state = {};
        }
        this.ids = new Set(Array.isArray(state.ids) ? state.ids.map(String) : []);
        this.all = state.all === true;
    }

    save() {
        try {
            if (this.ids.size < 1 && !this.all) {
                sessionStorage.removeItem(this.key);
            }
            else {
                sessionStorage.setItem(this.key, JSON.stringify({ids: [...this.ids], all: this.all}));
            }
        }
        catch (e) {
            //no storage (private mode) - the selection of this page only
        }
    }

    count() {
        return this.all ? this.total : this.ids.size;
    }

    onBox(box) {
        if (this.all) {
            //all of the list, one taken out: the others of this page stay selected
            this.all = false;
            this.ids = new Set(this.boxes.map((item) => item.value));
        }
        if (box.checked) this.ids.add(box.value); else this.ids.delete(box.value);
        this.update();
    }

    onPage() {
        const checked = this.pageBox.checked;
        if (!checked) this.all = false;
        this.boxes.forEach((box) => {
            box.checked = checked;
            if (checked) this.ids.add(box.value); else this.ids.delete(box.value);
        });
        this.update();
    }

    selectAll() {
        this.all = true;
        this.boxes.forEach((box) => box.checked = true);
        this.update();
    }

    clear() {
        this.all = false;
        this.ids.clear();
        this.boxes.forEach((box) => box.checked = false);
        this.update();
    }

    text(name, value) {
        return (this.settings.texts[name] || "").replace("%s", value);
    }

    createBar() {
        const bar = document.createElement("div");
        bar.className = "SelectionBar";
        bar.setAttribute("role", "region");
        bar.setAttribute("aria-live", "polite");

        this.countLabel = document.createElement("span");
        this.countLabel.className = "count";
        bar.append(this.countLabel);

        this.allButton = document.createElement("button");
        this.allButton.type = "button";
        this.allButton.className = "all";
        this.allButton.addEventListener("click", () => this.selectAll());
        bar.append(this.allButton);

        const actions = document.createElement("span");
        actions.className = "actions";
        this.settings.actions.forEach((action) => {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "action";
            button.setAttribute("action", action.name);
            button.textContent = action.label;
            button.addEventListener("click", () => this.run(action));
            actions.append(button);
        });
        bar.append(actions);

        const clear = document.createElement("button");
        clear.type = "button";
        clear.className = "clear";
        clear.textContent = this.settings.texts.clear;
        clear.addEventListener("click", () => this.clear());
        bar.append(clear);

        //in the sticky header of the page (above the list), else before the list
        const header = document.querySelector(".basePane .mainPane > .header");
        if (header) header.append(bar); else this.view.before(bar);
        return bar;
    }

    update() {
        this.save();
        const count = this.count();
        this.bar.hidden = count < 1;
        this.countLabel.textContent = this.all ? this.text("allSelected", this.total) : this.text("selected", count);

        const checked = this.boxes.filter((box) => box.checked).length;
        if (this.pageBox) {
            this.pageBox.checked = this.boxes.length > 0 && checked === this.boxes.length;
            this.pageBox.indeterminate = checked > 0 && checked < this.boxes.length;
        }
        //the whole page is selected and the list has more: offer all of it
        this.allButton.hidden = this.all || !(this.pageBox?.checked) || this.total <= this.ids.size;
        this.allButton.textContent = this.text("all", this.total);
    }

    /**
     * Runs '$action' for the selection ('wholeList' - for the whole list): first its choice (a dialog with its list),
     * then its question, then the POST
     */
    run(action, wholeList = false) {
        const count = wholeList ? this.total : this.count();
        if (count < 1) return;
        //the whole list from a menu (an export) goes without the question, as before
        const confirm = wholeList ? (a, c, done) => done() : (a, c, done) => this.confirm(a, c, done);
        if (Array.isArray(action.choices) && action.choices.length > 0) {
            this.choose(action, (choice) => confirm(action, count, () => this.submit(action, wholeList, choice)));
            return;
        }
        confirm(action, count, () => this.submit(action, wholeList));
    }

    confirm(action, count, done) {
        if (!action.confirm) {
            done();
            return;
        }
        const text = action.confirm.replace("%s", count);
        if (typeof ConfirmMessageDialog !== "function") {
            if (window.confirm(text)) done();
            return;
        }
        const dialog = new ConfirmMessageDialog();
        dialog.setTitle(this.settings.texts.confirm);
        dialog.setText(text);
        dialog.buttonAction = (answer) => {
            dialog.remove();
            if (answer === "confirm") done();
        };
        dialog.show();
    }

    /**
     * A native dialog with the action's list: OK gives the chosen value to 'done', Cancel / Esc nothing
     */
    choose(action, done) {
        const dialog = document.createElement("dialog");
        dialog.className = "ListSelectionChoice";
        const form = document.createElement("form");
        form.method = "dialog";
        const label = document.createElement("label");
        label.textContent = action.prompt || action.label;
        const select = document.createElement("select");
        action.choices.forEach(([value, text]) => select.append(new Option(text, value)));
        label.append(select);
        const buttons = document.createElement("div");
        buttons.className = "buttons";
        const ok = document.createElement("button");
        ok.value = "ok";
        ok.className = "ColorButton";
        ok.textContent = this.settings.texts.ok || "OK";
        const cancel = document.createElement("button");
        cancel.value = "cancel";
        cancel.className = "ColorButton";
        cancel.textContent = this.settings.texts.cancel || "Cancel";
        buttons.append(ok, cancel);
        form.append(label, buttons);
        dialog.append(form);
        dialog.addEventListener("close", () => {
            const value = select.value;
            const answer = dialog.returnValue;
            dialog.remove();
            if (answer === "ok") done(value);
        });
        document.body.append(dialog);
        dialog.showModal();
        select.focus();
    }

    /**
     * An action from elsewhere on the page (a menu item with 'data-bulk'): for the selection - none selected: for
     * the whole list (its filter)
     * @param name {string}
     */
    runFor(name) {
        const action = this.settings.actions.find((item) => item.name === name);
        if (!action) return;
        this.run(action, this.count() < 1);
    }

    submit(action, wholeList = false, choice = null) {
        const url = new URL(location.href);
        url.searchParams.set("responder", this.settings.responder);
        url.searchParams.set("bulk", action.name);

        const form = document.createElement("form");
        form.method = "post";
        form.action = url.toString();
        form.hidden = true;
        const field = (name, value) => {
            const input = document.createElement("input");
            input.type = "hidden";
            input.name = name;
            input.value = value;
            form.append(input);
        };
        if (wholeList || this.all) field("all", "1"); else field("ids", [...this.ids].join(","));
        if (choice !== null) field("choice", choice);
        document.body.append(form);

        //done with the selection - a download keeps it (the page stays)
        if (!action.keep) this.clear();
        form.submit();
        if (action.keep) form.remove();
    }
}

//the items of a menu of the page that run an action of the list (the Export / Import menu)
document.addEventListener("click", (event) => {
    const item = event.target instanceof Element ? event.target.closest("[data-bulk]") : null;
    if (!item) return;
    event.preventDefault();
    item.closest("[popover]")?.hidePopover();
    document.querySelector(".TableView")?.listSelection?.runFor(item.getAttribute("data-bulk"));
});

document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll(".TableView").forEach((view) => {
        if (view.querySelector("script.ListSelectionSettings")) view.listSelection = new ListSelection(view);
    });
});
