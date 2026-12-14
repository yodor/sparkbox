<?php
//test: a path showing a dynamic page that is not there (a home on an empty database) - the 404 page, not a redirect
include_once("templates/modules/pages/content/DynamicPageContent.php");
$config = DynamicPageContent::Configure();
$config->data = array("dpID" => 999999);
$config->requireAuth = false;
