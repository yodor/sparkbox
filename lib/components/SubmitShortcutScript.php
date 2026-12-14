<?php
include_once("components/InlineScript.php");

/**
 * Ctrl+S (Cmd+S on a Mac) submits the form '$formName' of the page (its SubmitForm button) instead of saving the page
 * - every admin editor (BeanEditor, ConfigEditor). The key is matched by its place (code "KeyS") too: with a Cyrillic
 * layout the typed letter (key) is "с", not "s". AltGr (Ctrl+Alt on Windows) types letters, so Alt is left alone.
 */
class SubmitShortcutScript extends InlineScript implements IPageComponent
{
    protected string $formName;

    public function __construct(string $formName)
    {
        parent::__construct();
        $this->formName = $formName;
    }

    protected function finalize() : void
    {
        $name = json_encode($this->formName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $code = <<<JS
document.addEventListener("keydown", function(e) {
    const modifier = /Mac/.test(window.navigator.platform) ? e.metaKey : e.ctrlKey;
    if (!modifier || e.altKey || (e.code !== "KeyS" && e.key.toLowerCase() !== "s")) return;
    const form = document.forms[$name];
    if (!form || !form.SubmitForm) return;
    e.preventDefault();
    form.SubmitForm.click();
}, false);
JS;
        $this->setCode($code);
        parent::finalize();
    }
}
