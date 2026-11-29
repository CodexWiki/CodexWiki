<?php
global $cfg;

$site  = siteBase();

$xml  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
$xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
// 大型站按 500 条分批取标题与时间，避免一次性把全部词条读进内存。
$rows = [];
$offset = 0;
do {
    $chunk = $GLOBALS['driver']->listPagesChunk($offset, 500);
    $n = count($chunk);
    foreach ($chunk as $r) {
        $xml .= "  <url>\n";
        $xml .= '    <loc>' . htmlspecialchars($site . '/?r=view&page=' . rawurlencode($r['title']), ENT_XML1) . "</loc>\n";
        $xml .= '    <lastmod>' . date('Y-m-d', $r['time']) . "</lastmod>\n";
        $xml .= "    <changefreq>weekly</changefreq>\n";
        $xml .= "    <priority>0.8</priority>\n";
        $xml .= "  </url>\n";
    }
    $offset += $n;
} while ($n > 0);
$xml .= '  <url><loc>' . htmlspecialchars($site . '/', ENT_XML1) . "</loc><changefreq>daily</changefreq><priority>1.0</priority></url>\n";
$xml .= "</urlset>\n";

cwHook('OnSitemapBuild', [&$rows, &$xml]);

while (ob_get_level() > 0) { ob_end_clean(); }
header('Content-Type: application/xml; charset=utf-8');
echo $xml;
exit;
