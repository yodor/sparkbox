<?php
include_once("input/renderers/TextArea.php");
include_once("utils/InputSanitizer.php");

class MCETextArea extends TextArea
{

    protected static ?MCEImageBrowserDialog $image_browser = null;

    public function __construct(DataInput $input)
    {
        //force single instance of the dialog to all MCETextAreas to prevent double session upload
        if (is_null(MCETextArea::$image_browser)) {
            include_once("dialogs/json/MCEImageBrowserDialog.php");
            MCETextArea::$image_browser = new MCEImageBrowserDialog();
        }

        parent::__construct($input);

    }

    protected function finalize(): void
    {
        parent::finalize();

        //escaped inside <textarea> - the browser gives the editor the HTML back as it was
        $this->input->setText((string)$this->dataInput->getValue());
    }

    public function requiredStyle(): array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/css/MCETextArea.css";
        return $arr;
    }

    public function requiredScript(): array
    {
        $arr = parent::requiredScript();
        //the major version pinned: its fixes arrive, a new major version (paste, keys, schema) only by a change here
        $arr[] = "https://cdn.jsdelivr.net/npm/tinymce@8/tinymce.min.js";


        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/js/MCETextArea.js";
        return $arr;
    }

    public function getImageBrowser(): MCEImageBrowserDialog
    {
        return self::$image_browser;
    }

    public function finishRender(): void
    {
        parent::finishRender();
        ?>
        <script type='text/javascript'>
            onPageLoad(function () {
                let mce = new MCETextArea();
                mce.setName("<?php echo $this->dataInput->getName();?>");
                mce.setValidElements(<?php echo json_encode(InputSanitizer::EditorElements(), JSON_HEX_TAG | JSON_HEX_AMP);?>);
                mce.initialize();
            });
        </script>
        <?php
    }

}