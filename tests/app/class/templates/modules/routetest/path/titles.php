<?php
//test: the title of a page - set in code, the content's own name (a default), see core/page_titles.test.php
include_once("class/templates/modules/routetest/content/RouteTitleContent.php");
$config = RouteTitleContent::Configure();
$config->requireAuth = false;
