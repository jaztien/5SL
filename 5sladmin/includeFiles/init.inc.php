<?php
//header("Expires: Mon, 26 Jul 1990 05:00:00 GMT");
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL); //E_ALL&~E_NOTICE
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!defined('CURRENT_PAGE')) {
    define('CURRENT_PAGE', '');
}
if(CURRENT_PAGE !== 'loginaccess' && (!isset($_SESSION['SESS_AD_ID']) || empty($_SESSION['SESS_AD_ID']))){
	echo "<script>top.window.location = '../5sladmin/login?e=9'</script>";
	die;
	exit();
}

// ==========================================================================
// 🌐 全站自適應路徑與網址定義（位於 5sladmin/includeFiles，往上 2 層即專案根目錄）
// ==========================================================================
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/') . '/');
}
if (!defined('ADMIN_PATH')) {
    define('ADMIN_PATH', ROOT_PATH . '5sladmin/');
}

if (!defined('BASE_URL')) {
    $docRoot  = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $projRoot = rtrim(str_replace('\\', '/', realpath(ROOT_PATH)), '/');
    $relUri   = ($docRoot !== '' && strpos($projRoot, $docRoot) === 0)
        ? substr($projRoot, strlen($docRoot))
        : '';
    define('BASE_URL', '/' . ltrim(rtrim($relUri, '/') . '/', '/'));
}
if (!defined('ADMIN_URL')) {
    define('ADMIN_URL', BASE_URL . '5sladmin/');
}
// 過渡期向下相容（全站移除 DOC_PATH_LAYER 後可刪除此段）
if (!defined('DOC_PATH_LAYER')) {
    define('DOC_PATH_LAYER', ROOT_PATH);
}


// 強制網頁不進入瀏覽器快取
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");

// 定義現登錄的管理者 ID
if (!defined('CF_AD_ID')) {
    define('CF_AD_ID', $_SESSION['SESS_AD_ID'] ?? 0);
}
if (!defined('CF_AD_NICK')) {
    define('CF_AD_NICK', $_SESSION['SESS_AD_NICK'] ?? '');
}
if (!defined('CF_AD_LEVEL')) {
    define('CF_AD_LEVEL', $_SESSION['SESS_AD_AUTH'] ?? 0);
}

if (!function_exists('_FUN_ADDSLASHES')) {
    function _FUN_ADDSLASHES($value) {
        if (!empty($value)) {
            return is_array($value) ? array_map('_FUN_ADDSLASHES', $value) : addslashes($value);
        } else {
            return $value;
        }
    }
}
// ------------------------------------------------------------------- //

if (!ini_get('magic_quotes_gpc')) {
    if (!empty($_GET))     { $_GET     = _FUN_ADDSLASHES($_GET); }
    if (!empty($_POST))    { $_POST    = _FUN_ADDSLASHES($_POST); }
    $_COOKIE  = _FUN_ADDSLASHES($_COOKIE);
    $_REQUEST = _FUN_ADDSLASHES($_REQUEST);
}
?>
