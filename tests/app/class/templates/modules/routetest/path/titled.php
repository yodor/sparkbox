<?php
//test: a title the path file sets - used as it is
include_once("class/templates/modules/routetest/content/RouteTitleContent.php");
$config = RouteTitleContent::Configure();
$config->title = "Path Title";
$config->requireAuth = false;
