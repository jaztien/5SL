<?php
error_reporting(E_ALL); //E_ALL&~E_NOTICE
ini_set('display_errors', 1);

// ==========================================================================
// 🌐 全站自適應路徑與網址定義（自動相容開發機 /5SL/ 與正式機根目錄）
// ==========================================================================
if (!defined('ROOT_PATH')) {
    $parentDir   = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
    $projRootDir = (basename($parentDir) === '5sladmin') ? dirname($parentDir) : $parentDir;
    define('ROOT_PATH', $projRootDir . '/');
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

if (!isset($current_page)) {
    $current_page = 'index';
}

// ==========================================================================
// 🛡️ 5SL 全站會員中心 PHP Session 安全攔截防線 (fun_auth_guard.php)
// ==========================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// ==========================================================================
// 🛠️ 全站維修模式與資料庫狀態聯動 (5sl_configurations.json)
// ==========================================================================
/*
維修人員正常瀏覽與操作前台的方法
1. 方法一（最無感）：只要您已經登入管理後台（5sladmin/），直接開啟前台 index.php 就會自動識別管理員 Session 并解除維修封鎖，可正常登入會員帳號與測試預約。
2. 方法二（免進後台直接測試）：在網址列加上通行參數開啟首頁：
https://您的網域/index.php?maint_key=5sl_staff_2026
(登入一次後會寫入 Session，整個瀏覽器工作階段都可正常操作；想切回一般訪客視角確認公告彈窗時，點擊左下角「退出預覽」或開啟 index.php?maint_key=off 即可。日後也可在後台 5sl_configurations.json 新增 sys_maintkey 隨時更換通行密鑰。)
*/
$cfgFile = ADMIN_PATH . 'jsonFiles/5sl_configurations.json';
$rawCfg  = file_exists($cfgFile) ? (json_decode((string)@file_get_contents($cfgFile), true) ?: []) : [];
$flatCfg = !empty($rawCfg) ? array_merge(...array_values($rawCfg)) : [];

$getSysCfg = function (string $code, $default = '') use ($flatCfg) {
    return isset($flatCfg[$code]['config_value']) ? $flatCfg[$code]['config_value'] : $default;
};

// 1. 維修人員通行機制（符合任一條件即可正常瀏覽與操作全站）：
//    條件 A：已登入管理後台 ($_SESSION['SESS_AD_ID'] > 0)
//    條件 B：網址帶入維修通行密鑰 ?maint_key=5sl_staff_2026（輸入 ?maint_key=off 可退出預覽）
$bypassSecret = trim((string)$getSysCfg('sys_maintkey', '5sl_staff_2026'));
if (isset($_GET['maint_key'])) {
    if ($_GET['maint_key'] === 'off') {
        unset($_SESSION['fsl_maint_bypass']);
    } elseif ($bypassSecret !== '' && hash_equals($bypassSecret, (string)$_GET['maint_key'])) {
        $_SESSION['fsl_maint_bypass'] = true;
    }
}
$isStaffBypass = (!empty($_SESSION['SESS_AD_ID']) && (int)$_SESSION['SESS_AD_ID'] > 0)
    || !empty($_SESSION['fsl_maint_bypass']);

// 2. 判定維修模式 (sys_serverstatus >= 2 且非維修人員) 與資料庫離線狀態 (db_dbstatus == 2)
$srvStatus  = (int)$getSysCfg('sys_serverstatus', 1);
$dbStatus   = (int)$getSysCfg('db_dbstatus', 1);
$isMaintRaw = ($srvStatus >= 2);

if (!defined('FSL_MAINT_BYPASS'))    define('FSL_MAINT_BYPASS',    $isMaintRaw && $isStaffBypass);
if (!defined('FSL_MAINTENANCE_MODE')) define('FSL_MAINTENANCE_MODE', $isMaintRaw && !$isStaffBypass);
if (!defined('FSL_DB_OFFLINE'))       define('FSL_DB_OFFLINE',       FSL_MAINTENANCE_MODE && ($dbStatus === 2));
if (!defined('FSL_STOP_BRIEF'))       define('FSL_STOP_BRIEF',       (string)$getSysCfg('sys_stopbrief', '系統維護公告'));
if (!defined('FSL_STOP_DES'))         define('FSL_STOP_DES',         (string)$getSysCfg('sys_stopdes', '系統目前正在進行例行維護，暫停會員登入與線上預約服務，感謝您的耐心等候。'));
// ==========================================================================


// 定義受保護的會員中心頁面清單（建議將 myCart 也納入保護）
$protected_member_pages = [
    'myConsole',
    'myAccount',
    'myProducts',
    'myGifts',
    'myOrders',
    'myQuests',
    'myCart'
];

// 檢查當前頁面是否屬於受保護範圍
if (isset($current_page) && in_array($current_page, $protected_member_pages, true)) {
    
    // 驗證 Session 中是否存在有效的會員登入憑證
    if (!isset($_SESSION['mbID']) || empty($_SESSION['mbID'])) {
        
        // 紀錄原本想前往的網址，登入成功後可自動導回原頁面
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? (BASE_URL . 'member/console');
        $_SESSION['auth_flash_msg'] = '請先登入您的會員帳號，方可存取會員中心功能。';

        // 若為 AJAX 異步請求，回傳標準 401 JSON 狀態碼
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json; charset=utf-8', true, 401);
            echo json_encode([
                'success' => false,
                'code' => 401,
                'message' => '登入逾時或尚未登入，請重新登入。',
                'redirect' => BASE_URL . 'login'
            ]);
            exit;
        }

        // 一般網頁瀏覽請求：使用自適應 BASE_URL 阻斷並導向登入頁（避免寫死 ../../login 層級錯誤）
        header('Location: ' . BASE_URL . 'login');
        exit;
    }
}

// 強制網頁不進入瀏覽器快取
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");

function _FUN_ADDSLASHES($value){
    if (!empty($value)){
        return is_array($value) ? array_map('_FUN_ADDSLASHES', $value) : addslashes($value);
    } else {
        return $value;
    }
}

if (!ini_get('magic_quotes_gpc')){
    if (!empty($_GET))     { $_GET     = _FUN_ADDSLASHES($_GET); }
    if (!empty($_POST))    { $_POST    = _FUN_ADDSLASHES($_POST); }
    $_COOKIE  = _FUN_ADDSLASHES($_COOKIE);
    $_REQUEST = _FUN_ADDSLASHES($_REQUEST);
}
?>
