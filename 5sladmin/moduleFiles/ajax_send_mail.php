<?php
/**
 * ajax_send_mail.php — AJAX 發信入口（僅做驗證與參數過濾，實際發送交給 _fn_email_sending）
 *
 * 前端只能指定「模板代號、收件人、變數」；主旨、HTML、附件一律由伺服器端決定，
 * 避免被濫用為垃圾郵件轉發站。
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/mail_helper.inc.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function _fn_mail_json_exit(bool $ok, string $message, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(['success' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 允許前端呼叫的模板白名單
 *   subject : 主旨（可用 {{變數}}）
 *   to      : 固定收件人；null 表示由前端傳入 to
 *   login   : true 則必須已登入（這裡以 $_SESSION['user_id'] 判斷，請依你的系統調整）
 */
$allowedTemplates = [
    'welcome' => ['subject' => '歡迎加入 {{site_name}}，{{name}}', 'to' => null, 'login' => true],
    // 'contact' => ['subject' => '新的聯絡表單：{{name}}', 'to' => 'admin@example.com', 'login' => false],
];

// 1) 基本檢查
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    _fn_mail_json_exit(false, 'Method Not Allowed', 405);
}

$token   = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$session = (string)($_SESSION['csrf_token'] ?? '');
if ($session === '' || !hash_equals($session, $token)) {
    _fn_mail_json_exit(false, '驗證失敗，請重新整理頁面', 403);
}

$template = (string)($_POST['template'] ?? '');
if (!isset($allowedTemplates[$template])) {
    _fn_mail_json_exit(false, '不支援的郵件類型', 400);
}
$def = $allowedTemplates[$template];

if (!empty($def['login']) && empty($_SESSION['user_id'])) {
    _fn_mail_json_exit(false, '請先登入', 401);
}

// 2) 簡易頻率限制（同一 session 10 秒一封；正式環境建議改用 IP / 帳號 + 資料庫或 Redis 計數）
$now = time();
if ($now - (int)($_SESSION['mail_last_sent'] ?? 0) < 10) {
    _fn_mail_json_exit(false, '操作太頻繁，請稍後再試', 429);
}
$_SESSION['mail_last_sent'] = $now;

// 3) 整理變數（僅接受簡單字串；模板內 {{var}} 會自動 HTML 跳脫）
$vars = [];
foreach ((array)($_POST['vars'] ?? []) as $k => $v) {
    if (is_string($k) && preg_match('/^\w{1,50}$/', $k) && is_scalar($v)) {
        $vars[$k] = mb_substr((string)$v, 0, 1000);
    }
}
$vars['site_name'] = (string)_fn_mail_config('site_name', ''); // 放在最後，前端無法覆蓋

// 4) 發送
$res = _fn_email_sending([
    'to'       => $def['to'] ?? (string)($_POST['to'] ?? ''),
    'subject'  => $def['subject'],
    'template' => $template,
    'vars'     => $vars,
]);

if ($res['success']) {
    _fn_mail_json_exit(true, $res['message']);
}

$msg = $res['message'];
if (_fn_mail_config('debug')) {
    $msg .= '：' . $res['error'];
}
_fn_mail_json_exit(false, $msg, 500);
