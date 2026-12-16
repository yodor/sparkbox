<?php
include_once("templates/content/BeanList.php");
include_once("components/GalleryView.php");

class BeanGallery extends BeanList
{
    public function __construct()
    {
        parent::__construct();
    }

    public function setBean(DBTableBean $bean): void
    {
        parent::setBean($bean);
        //do nothing if query is null. GalleyView sets these during the CTOR call
        $fields = array($this->bean->key() => "ID", "position" => "Position", "caption" => "Caption", "date_upload" => "Date Upload");
        //the banners have a link
        if ($this->bean->haveColumn("link")) $fields["link"] = "Link";
        $this->setListFields($fields);
    }

    public function initialize(): void
    {

        $h_delete = new DeleteItemResponder($this->bean);

        $h_repos = new ChangePositionResponder($this->bean);

        $this->cmp = new GalleryView($this->bean, $this->query);

    }

    public function galleryView(): GalleryView
    {
        if ($this->cmp instanceof GalleryView) return $this->cmp;
        throw new Exception("Incorrect component class - expected GalleryView");
    }

    protected function getContentTitle(): string
    {
        return "Gallery";
    }
}