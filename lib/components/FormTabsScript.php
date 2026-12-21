<?php
include_once("components/InlineScript.php");

/**
 * The groups of the form '$formName' as tabs (FormRenderer::setGroupTabs): the tab bar rendered hidden by the form
 * shows, one group at a time - the one with an input in error after a save, else the one of the address (#group),
 * else the last one of this page in the session, else the first. Arrow keys / Home / End move between the tabs.
 * Without the script the form stays one long page of groups. One Save sends every group.
 */
class FormTabsScript extends InlineScript implements IPageComponent
{
    protected string $formName;

    public function __construct(string $formName)
    {
        parent::__construct(true);
        $this->formName = $formName;
    }

    protected function finalize() : void
    {
        $name = Spark::ScriptValue($this->formName);
        $code = <<<JS
const form = document.forms[$name];
const bar = form ? form.querySelector(".FormTabs") : null;
if (!bar) return;
const tabs = Array.from(bar.querySelectorAll("[role=tab]"));
const panels = tabs.map(tab => document.getElementById(tab.getAttribute("aria-controls")));
const key = "FormTabs:" + $name + ":" + location.pathname;
const show = function(index, focus) {
    tabs.forEach(function(tab, i) {
        const on = (i === index);
        tab.setAttribute("aria-selected", on ? "true" : "false");
        tab.tabIndex = on ? 0 : -1;
        if (panels[i]) panels[i].hidden = !on;
    });
    if (focus) tabs[index].focus();
    //in view in a strip that scrolls sideways (a phone) - only the strip moves
    const tab = tabs[index];
    if (tab.offsetLeft < bar.scrollLeft || tab.offsetLeft + tab.offsetWidth > bar.scrollLeft + bar.clientWidth) {
        bar.scrollLeft = tab.offsetLeft - (bar.clientWidth - tab.offsetWidth) / 2;
    }
    try { sessionStorage.setItem(key, tabs[index].dataset.tab); } catch (e) {}
    try { history.replaceState(history.state, "", "#" + tabs[index].dataset.tab); } catch (e) {}
};
let start = panels.findIndex(panel => panel && panel.querySelector("[error]"));
if (start < 0) start = tabs.findIndex(tab => tab.dataset.tab === location.hash.substring(1));
if (start < 0) {
    let stored = null;
    try { stored = sessionStorage.getItem(key); } catch (e) {}
    start = tabs.findIndex(tab => tab.dataset.tab === stored);
}
if (start < 0) start = 0;
form.setAttribute("tabs", "on");
bar.hidden = false;
show(start, false);
tabs.forEach(function(tab, i) {
    tab.addEventListener("click", () => show(i, false));
    tab.addEventListener("keydown", function(e) {
        let next = -1;
        if (e.key === "ArrowRight" || e.key === "ArrowDown") next = (i + 1) % tabs.length;
        else if (e.key === "ArrowLeft" || e.key === "ArrowUp") next = (i - 1 + tabs.length) % tabs.length;
        else if (e.key === "Home") next = 0;
        else if (e.key === "End") next = tabs.length - 1;
        if (next < 0) return;
        e.preventDefault();
        show(next, true);
    });
});
JS;
        $this->setCode($code);
        parent::finalize();
    }
}
