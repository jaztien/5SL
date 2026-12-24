<?php
// 1. 強制將工作目錄切換為目前檔案所在的資料夾
chdir(__DIR__);

// 2. 開啟錯誤紀錄，直接輸出到同目錄下的 log 檔
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/cron_error.log');
error_reporting(E_ALL);
define('FSL_CRON_JOBS', true);
// ==========================================================================
// 🌐 全站自適應路徑與網址定義（位於 5sladmin/includeFiles，往上 2 層即專案根目錄）
// ==========================================================================
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/') . '/');
}
if (!defined('ADMIN_PATH')) {
    define('ADMIN_PATH', ROOT_PATH . '5sladmin/');
}

?>
