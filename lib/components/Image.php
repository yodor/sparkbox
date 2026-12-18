<?php
include_once("utils/ImageSizes.php");
include_once("components/Component.php");
include_once("components/renderers/IPhotoRenderer.php");

class Image extends Component implements IPhotoRenderer
{

    protected int $width = -1;
    protected int $height = -1;

    protected bool $use_size_attributes = false;

    protected ?StorageItem $storageItem = null;

    /**
     * The srcset of the photo: the same photo in the larger enabled sizes (ImageSizes::Candidates) - the browser
     * takes the one the box needs at the pixel density of the screen (a phone, a Retina or 4K screen: the larger)
     */
    protected bool $srcset = true;

    /**
     * The 'sizes' of the srcset - the width of the box on the page. '' - the asked width in rem (the frames are in
     * rem since 325: 275px = 17.1875rem) - the asked file at the pixel density 1, as before the srcset
     */
    protected string $sizes = "";

    function __clone()
    {
        if ($this->storageItem instanceof StorageItem) {
            $this->storageItem = clone $this->storageItem;
        }
    }

    public function __construct()
    {
        parent::__construct(false);
        $this->setComponentClass("Image");

        $this->setClosingTagRequired(false);
        $this->setTagName("img");
        $this->setAttribute("itemprop", "image");

    }

    /**
     * Apply the width and height values as attributes width and height during rendering
     * @param bool $mode
     * @return void
     */
    public function setUseSizeAttributes(bool $mode) : void
    {
        $this->use_size_attributes = $mode;
    }

    public function isUseSizeAttributes() : bool
    {
        return $this->use_size_attributes;
    }

    protected function syncAttrs(): void
    {
        parent::syncAttrs();
        if ($this->use_size_attributes) {
            if ($this->width > 0) {
                $this->setAttribute("width", $this->width);
            } else {
                $this->removeAttribute("width");
            }
            if ($this->height > 0) {
                $this->setAttribute("height", $this->height);
            } else {
                $this->removeAttribute("height");
            }
        }
        if ($this->storageItem instanceof StorageItem) {
            $src = $this->storageItem->hrefImage($this->width, $this->height);
            $this->setAttribute("src", $src);
            $this->syncSrcset();
        }
    }

    /**
     * srcset / sizes of the stored photo: a width or a square box (the storage answers two numbers only as a
     * square, else the width) - the widths (w) and the sizes; a height alone (a portrait gallery, the cart) - the
     * densities (1x, 2x: the larger heights), no sizes
     */
    protected function syncSrcset() : void
    {
        $this->removeAttribute("srcset");
        $this->removeAttribute("sizes");
        if (!$this->srcset) return;
        if ($this->width < 1) {
            if ($this->height < 1) return;
            $candidates = ImageSizes::Candidates($this->height);
            if (count($candidates) < 1) return;
            $list = array();
            foreach ($candidates as $size) {
                $item = clone $this->storageItem;
                $density = rtrim(rtrim(sprintf("%.2f", $size / $candidates[0]), "0"), ".");
                $list[] = $item->hrefImage(0, $size)->toString() . " " . $density . "x";
            }
            $this->setAttribute("srcset", implode(", ", $list));
            return;
        }
        $square = ($this->height > 0 && ImageSizes::Allowed($this->height) === ImageSizes::Allowed($this->width));
        $candidates = ImageSizes::Candidates($this->width);
        if (count($candidates) < 1) return;

        $list = array();
        foreach ($candidates as $size) {
            $item = clone $this->storageItem;
            $list[] = $item->hrefImage($size, $square ? $size : 0)->toString() . " " . $size . "w";
        }
        $this->setAttribute("srcset", implode(", ", $list));

        //the asked width in rem: at the pixel density 1 the asked file, at 2 and 3 (phones, Retina, 4K) the larger,
        //and the larger on a wide screen too (the rem grows past 1920px - the theme's text size)
        $sizes = $this->sizes;
        if ($sizes === "") $sizes = rtrim(rtrim(sprintf("%.4f", $this->width / 16), "0"), ".") . "rem";
        $this->setAttribute("sizes", $sizes);
    }

    /**
     * The srcset on / off (on by default) - off for a photo shown smaller than it is asked (a swatch), or where only
     * the src is read (a mail)
     */
    public function setSrcset(bool $mode) : void
    {
        $this->srcset = $mode;
    }

    /**
     * The width of the box of the photo on the page for the browser's choice ('sizes'): '17rem', '100vw',
     * '(max-width: 640px) 50vw, 17rem', 'auto, 40rem' (auto - a lazy image only). '' - the asked width in rem
     */
    public function setSizes(string $sizes) : void
    {
        $this->sizes = trim($sizes);
    }

    /**
     * Point this image to the storage using the StorageItem data
     * @param StorageItem $item
     * @return void
     */
    public function setStorageItem(StorageItem $item) : void
    {
        $this->storageItem = $item;
    }

    public function getStorageItem(): ?StorageItem
    {
        return $this->storageItem;
    }

    /**
     * Set title and alt attributes
     * @param string $text
     * @return void
     */
    public function setTitle(string $text) : void
    {
        parent::setTitle($text);
        $this->setAttribute("alt", $text);
    }

    public function setPhotoSize(int|IImageSize $width, int|IImageSize $height = 0) : void
    {
        $this->width = ImageSizes::Pixels($width);
        $this->height = ImageSizes::Pixels($height);
    }

    public function getPhotoWidth() : int
    {
        return $this->width;
    }

    public function getPhotoHeight() : int
    {
        return $this->height;
    }


}