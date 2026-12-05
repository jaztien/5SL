<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

// 定義本頁面代碼
define('PAGE_MARK', 'PG_ARTI');
define('PAGE_ITEM', 'ITEM_ARTI');
define('PAGE_TOPAUTH', true);
define('FORMEDIT_TOPAUTH', true);
define('bkRedir', 1);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

$artiID = currID;
$res    = ($artiID > 0) ? DB->row("SELECT * FROM fsl_articles WHERE arti_id = ? AND arti_status != 9", array($artiID)) : array();
if (!is_array($res)) $res = array();

// 撈取上架課程與商品清單（供文章關聯推薦）
$courseOptions = DB->query("SELECT course_id, course_title FROM fsl_courses WHERE parent_id = 0 AND course_status != 9 ORDER BY course_id DESC");
$merchOptions  = DB->query("SELECT merch_id, merch_sku, merch_title FROM fsl_merchandise WHERE merch_status != 9 ORDER BY merch_id DESC");
if (!is_array($courseOptions)) $courseOptions = array();
if (!is_array($merchOptions))  $merchOptions  = array();

// 封面圖設定 (800x500)
if (!empty($artiID) && file_exists(ADMIN_PATH . "uploadFiles/art/aimg_" . $artiID . "_.jpg")) {
  $cropImgDisplay = 'show';
  $mainimgpath    = '../uploadFiles/art/aimg_' . $artiID . '_.jpg?' . time();
  $mainimgchk     = 'aimg_' . $artiID . '_.jpg';
} else {
  $cropImgDisplay = 'hide';
  $mainimgpath    = '../imageFiles/nopic_user_200x200.jpg';
  $mainimgchk     = '';
}

$modeLabels = array(
  1 => '1 - 知識專欄文章',
  2 => '2 - 系統通知與推播模板',
  3 => '3 - Email / EDM 郵件模板',
  4 => '4 - 法律條款 / 靜態頁面'
);
$statusLabels = array(0 => '下架停用', 1 => '上架啟用', 2 => '草稿待審');
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
  <title>Fifth Season Life 人生第五季 | 知識專欄與動態模板編輯</title>

  <!-- 1. Include CSS -->
  <link href="https://cdn.jsdelivr.net/npm/suneditor@3.4.3/dist/suneditor.min.css" rel="stylesheet">
  
  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../pluginFiles/flatpickr/flatpickr.min.css">
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <link rel="stylesheet" href="../pluginFiles/cropper/cropper.css" />
  <link rel="stylesheet" href="../pluginFiles/suneditor/css/suneditor.min.css">
  <link rel="stylesheet" href="../cssFiles/5sl.fileupload.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
<!-- 3. Create Textarea -->
<textarea id="my-editor"></textarea>

<!-- 2. Include JS -->
<script src="https://cdn.jsdelivr.net/npm/suneditor@3.4.3/dist/suneditor.min.js"></script>
<!-- 4. Create Editor -->
<script>
  const editor = SUNEDITOR.create("#my-editor", {
    plugins: SUNEDITOR.plugins,
    value: "<p>Hello SunEditor</p>",
    buttonList: [
      ["undo", "redo"],
      "|",
      ["bold", "italic", "underline"],
      "|",
      ["list", "link", "image"]
    ]
  });
</script>