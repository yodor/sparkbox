<?php
include_once("utils/ImageSizes.php");
include_once("components/renderers/items/DataIteratorItem.php");
include_once("components/renderers/IPhotoRenderer.php");
include_once("components/ItemView.php");
include_once("components/Action.php");
include_once("components/ClosureComponent.php");
include_once("components/ImagePopup.php");

/**
 * One photo of a GalleryView (admin galleries):
 *
 * heading
 *   position ('#n' when the row has a position)
 *   item_actions - as the rows of the lists: Edit, the rest in the '⋯' menu (Action::RenderActionsMenu - the moves,
 *   Delete)
 * image_slot (ImagePopup - dragged to move it in the order, as the grip of the heading: ListOrder.js)
 * details - the caption, the link (when the table has one: the banners)
 */

class GalleryViewItem extends DataIteratorItem implements IActionCollection, IPhotoRenderer
{

    protected ActionCollection $actions;

    /**
     * @var GalleryView
     */
    protected GalleryView $view;

    /**
     * @var Action
     */
    protected Action $action;

    /**
     * @var ImagePopup
     */
    protected ImagePopup $image_popup;


    /**
     * @var URLParameter|null
     */
    protected ?URLParameter $urlparam = null;

    protected string $caption = "";
    protected string $link = "";

    protected Container $positionBox;
    protected Component $positionText;

    public function __construct(GalleryView $view)
    {
        parent::__construct();
        $this->setComponentClass("GalleryViewItem");

        $this->view = $view;
        $this->action = new Action();

        $this->image_popup = new ImagePopup();
        $this->image_popup->setClassName("image_slot");
        $this->actions = new ActionCollection();
        $this->image_popup->setAttribute("relation", "GalleryViewItem");

        $heading = new Container(false);
        $heading->setComponentClass("heading");

        $this->positionBox = new Container(false);
        $this->positionBox->setComponentClass("position");
        $this->positionText = new Component(false);
        $this->positionText->setTagName("span");
        $this->positionText->setComponentClass("");
        $this->positionBox->items()->append($this->positionText);
        //the grip of the ordered galleries (ListOrder.js)
        $this->positionBox->setTooltip(tr("Drag to move"));
        $heading->items()->append($this->positionBox);

        $itemActions = new ClosureComponent($this->renderItemActions(...), true, false);
        $itemActions->setComponentClass("item_actions");
        $heading->items()->append($itemActions);

        $this->items()->append($heading);
        $this->items()->append($this->image_popup);

        $details = new ClosureComponent($this->renderDetails(...), true, false);
        $details->setComponentClass("details");
        $this->items()->append($details);
    }

    public function requiredStyle(): array
    {
        $arr = parent::requiredStyle();
        $arr[] = Spark::Get(Config::SPARK_LOCAL) . "/css/Action.css";
        return $arr;
    }

    public function setData(array $data): void
    {
        parent::setData($data);


        $photoID = (int)$data[$this->view->getBean()->key()];

        $this->setAttribute("itemID", $photoID);

        if ($this->urlparam) {
            $this->setAttribute("ref_key", $this->urlparam->name());
            $this->setAttribute("ref_id", $this->urlparam->value());
        }

        $this->image_popup->setDataID($photoID);
        $this->image_popup->image()->getStorageItem()->className = get_class($this->view->getBean());

        $tooltip = "";

        if (isset($data["caption"]) && strlen($data["caption"]) > 0) {
            $this->image_popup->setAttribute("caption", $data["caption"]);
            $tooltip .= tr("Caption") . ": " . $data["caption"] . "\n";
        } else {
            $this->image_popup->removeAttribute("caption");
        }

        if (isset($data["date_upload"])) {
            $tooltip .= tr("Upload Date") . ": " . Spark::DateFormat($data["date_upload"], TRUE);
        }

        $this->image_popup->setAttribute("tooltip", $tooltip);

        if (isset($data["position"])) {
            $this->position = $data["position"];
        }

        $this->caption = trim((string)($data["caption"] ?? ""));
        $this->link = trim((string)($data["link"] ?? ""));

        $this->actions->setData($data);

    }

    public function setPhotoSize(int|IImageSize $width, int|IImageSize $height = 0) : void
    {
        $this->image_popup->image()->setPhotoSize($width, $height);
    }

    public function getPhotoWidth(): int
    {
        return $this->image_popup->image()->getPhotoWidth();
    }

    public function getPhotoHeight(): int
    {
        return $this->image_popup->image()->getPhotoHeight();
    }

    public function setActions(ActionCollection $actions): void
    {
        $this->actions = $actions;
    }

    public function getActions(): ?ActionCollection
    {
        return $this->actions;
    }

    protected function renderImpl(): void
    {
        //'#n' only when the row has a position
        $this->positionBox->setRenderEnabled((bool)$this->position);
        $this->positionText->setText("#" . $this->position);

        parent::renderImpl();
    }

    /**
     * The caption and the link of the photo (as text - none: a dash, the place kept for the grid)
     */
    protected function renderDetails() : void
    {
        $caption = ($this->caption !== "") ? htmlspecialchars($this->caption, ENT_QUOTES) : "<span class='none'>" . htmlspecialchars(tr("No caption"), ENT_QUOTES) . "</span>";
        echo "<div class='caption'>$caption</div>";
        if ($this->link !== "") {
            $link = htmlspecialchars($this->link, ENT_QUOTES);
            echo "<a class='link' href='$link' target='_blank' rel='noopener' title='$link'>$link</a>";
        }
    }

    /**
     * The actions of the item - Edit, the menu
     * @return void
     */
    protected function renderItemActions() : void
    {
        Action::RenderActionsMenu($this->actions->toArray());
    }
}
