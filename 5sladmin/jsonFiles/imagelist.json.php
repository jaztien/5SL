<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

header('Content-Type: application/json; charset=utf-8');

$imglist = DB->query(
    "SELECT med_id, med_title, med_category, med_url FROM fsl_media WHERE med_type = ? AND med_in_gallery = ? AND med_status = ?",
    [1, 2, 1]
);
if (!is_array($imglist)) {
    $imglist = [];
}

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$host    = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
$baseDir = $scheme . $host . ADMIN_URL . 'uploadFiles/';

$result = [];
foreach ($imglist as $row) {
    $fullUrl = $baseDir . ltrim((string)$row['med_url'], '/');
    $title   = (string)($row['med_title'] ?? '');
    $result[] = [
        'src'       => $fullUrl,
        'thumbnail' => $fullUrl,
        'name'      => $title,
        'alt'       => $title,
        'tag'       => (string)($row['med_category'] ?? '')
    ];
}
echo json_encode(['result' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
