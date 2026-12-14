<?php
include_once("dialogs/json/JSONDialog.php");
include_once("responders/json/TranslateBeanResponder.php");
include_once("components/InlineScript.php");

class BeanTranslatorInit extends InlineScript implements IPageComponent
{
    protected function finalize() : void
    {
        $this->enableOnPageLoad();

        $alertText = Spark::ScriptValue(tr("Please submit the form to enable translation"));

        $code = <<<JS
const beanDialog = new BeanTranslationDialog();
beanDialog.initialize();

document.querySelectorAll("[action='TranslateBeanField']").forEach((element) => {
    
    element.addEventListener("click", (event)=>{
        let editID = document.querySelector(".BeanFormEditor").getAttribute("editID");
        if (editID<1) {
            showAlert($alertText);
            return;
        }
        beanDialog.show(element.getAttribute("field"), false);
    });
    
});
JS;
        $this->setCode($code);
        parent::finalize();

    }
}
//IFinalRenderer delegate rendering to page control does not need to call render
class BeanTranslationDialog extends JSONDialog implements IPageComponent
{

    protected DataInput $input;

    public function __construct()
    {
        parent::__construct();

        $this->setTitle(tr("Translate"));
        $this->setType(MessageDialog::TYPE_PLAIN);

        $this->content->items()->clear();

        include_once("input/DataInputFactory.php");

        $phraseInput = DataInputFactory::Create(InputType::TEXTAREA, "original_text", "Original Text", 0);
        $phraseInput->getRenderer()->input()->setAttribute("rows", 5);
        $phraseInput->getRenderer()->input()->setAttribute("readonly");

        $phrase = new InputComponent($phraseInput);
        $this->content->items()->append($phrase);

        $translationInput = DataInputFactory::Create(InputType::TEXTAREA, "translation", "Translation", 0);
        $translationInput->getRenderer()->input()->setAttribute("rows", 5);
        $translation = new InputComponent($translationInput);
        $this->content->items()->append($translation);


        $ls = DataInputFactory::Create(InputType::SELECT,"langID", "Language", 1);

        include_once("beans/LanguagesBean.php");
        $lb = new LanguagesBean();
        $qry = $lb->query("langID", "language");
        $qry->stmt->where()->expression("langID > 1");

        $ls->getRenderer()->setIterator($qry);
        $ls->getRenderer()->getItemRenderer()->setValueKey("langID");
        $ls->getRenderer()->getItemRenderer()->setLabelKey("language");

        $this->input = $ls;

        include_once("components/InputComponent.php");
        $cmp = new InputComponent($this->input);
        $this->buttonsBar->items()->prepend($cmp);

        $this->setResponder(new TranslateBeanResponder());

        new BeanTranslatorInit();
    }

    public function requiredStyle() : array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/css/BeanTranslationDialog.css";
        return $arr;
    }

    public function requiredScript() : array
    {
        $arr = parent::requiredScript();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/js/dialogs/json/BeanTranslationDialog.js";
        return $arr;
    }

    protected function initButtons() : void
    {

        $btn_translate = new Button();
        $btn_translate->setContents(tr("Translate"));
        $btn_translate->setAttribute("action", "Translate");
        $this->buttonsBar->items()->append($btn_translate);

        $btn_clear = new Button();
        $btn_clear->setContents(tr("Clear"));
        $btn_clear->setAttribute("action", "Clear");
        $this->buttonsBar->items()->append($btn_clear);

        $btn_close = new Button();
        $btn_close->setContents(tr("Close"));
        $btn_close->setAttribute("action", "Close");
        $this->buttonsBar->items()->append($btn_close);

    }


}