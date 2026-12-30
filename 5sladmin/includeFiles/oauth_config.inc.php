<?php
@require_once(__DIR__ . '/secrets.inc.php');

$oauthFallbackConsts = [
    'GOOGLE_CLIENT_ID',
    'GOOGLE_CLIENT_SECRET',
    'LINE_CHANNEL_ID',
    'LINE_CHANNEL_SECRET',
    'LINE_MSG_ACCESS_TOKEN',
    'LINE_MSG_CHANNEL_SECRET'
];
foreach ($oauthFallbackConsts as $cName) {
    if (!defined($cName)) define($cName, '');
}

if (!defined('GOOGLE_REDIRECT_URI')) define('GOOGLE_REDIRECT_URI', '');
if (!defined('LINE_REDIRECT_URI'))   define('LINE_REDIRECT_URI', '');
if (!defined('LINE_OA_BASIC_ID')) {
    $oaId = function_exists('get_config_value') ? (string)get_config_value('line_oa_basic_id', 'value', '') : '';
    define('LINE_OA_BASIC_ID', $oaId);
}

if (!function_exists('_fn_get_oauth_redirect_uri')) {
    function _fn_get_oauth_redirect_uri(string $fixedUri, string $callbackFile): string
    {
        if (trim($fixedUri) !== '') return trim($fixedUri);
        $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $baseDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        //return $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/' . ltrim($callbackFile, '/');
        return $scheme . $_SERVER['HTTP_HOST'] . '/5SL/' . ltrim($callbackFile, '/');
    }
}
?>

<?php
/**
 * Fifth Season Life 人生第五季 - 第三方登入 (Google / LINE OAuth 2.0) 憑證設定檔
 */
/*
// 1. Google OAuth 2.0 憑證設定
define('GOOGLE_CLIENT_ID',     '637445384150-vi52nso7i5ri9hpejv3vj7vlpidgks65.apps.googleusercontent.com'); // 填入 Google Cloud Console 取得的 Client ID
define('GOOGLE_CLIENT_SECRET', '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'); // 填入 Google Cloud Console 取得的 Client Secret
define('GOOGLE_REDIRECT_URI',  'http://127.0.0.1/5SL/authFiles/5sl_oauth_google.php'); // 留空則自動偵測當前網域 + /5sl_oauth_google.php，建議正式上線填寫完整網址

// 2. LINE Login v2.1 憑證設定（預留給下一步使用）
define('LINE_CHANNEL_ID',      '2012847075'); // 填入 LINE Developers 取得的 Channel ID
define('LINE_CHANNEL_SECRET',  'feb9facf0bc12f59802e0628c2b6b8cb'); // 填入 LINE Developers 取得的 Channel Secret
define('LINE_REDIRECT_URI',    'http://127.0.0.1/5SL/authFiles/5sl_oauth_line.php'); // 留空則自動偵測當前網域 + /5sl_oauth_line.php

// 3. LINE Messaging API 推播憑證設定（必須與 LINE Login 同一個 Provider）
define('LINE_MSG_ACCESS_TOKEN', 'URQZO27+X50Z9WaFclH8tieepDFfKnQhU7WbRCv/YCKoBeIS3LMKxixfe2aRudbTXQKPnQPkdaG+rRd4wXtG46iQKkKNkUB0BPU0++M8hOotbgpEC+qdG1KnqohqsGinl4SvbgF2iytYo8YuETdVYwdB04t89/1O/w1cDnyilFU=');
define('LINE_MSG_CHANNEL_SECRET', '92d49438d7a5092150e442ce33bfe489'); // 用於驗證 LINE Webhook 簽章

define('LINE_OA_BASIC_ID', '@129jtpwk'); // 例如 '@5slstudio'（務必保留開頭的 @）
*/
?>