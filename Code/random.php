<?php
$pages = [];
foreach (cwPageTitles() as $t) { $pages[] = $t; }
if (empty($pages)) {
    header('Location: ' . linkTo('allpages'));
    exit;
}
$pick = $pages[array_rand($pages)];
header('Location: ' . linkTo('view', ['page' => $pick]));
exit;
