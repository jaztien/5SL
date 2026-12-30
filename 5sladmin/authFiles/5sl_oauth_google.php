<?php
require_once dirname(__DIR__) . '/includeFiles/cli.init.inc.php';
require_once ADMIN_PATH . 'includeFiles/db.inc.php';
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/oauth_config.inc.php');

if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
    exit('尚未設定 Google OAuth Client ID 與 Client Secret，請先至 oauth_config.inc.php 填入憑證！');
}

//$redirectUri = _fn_get_oauth_redirect_uri(GOOGLE_REDIRECT_URI, '5sl_oauth_google.php');
$redirectUri = _fn_get_oauth_redirect_uri(GOOGLE_REDIRECT_URI, 'oauth/google');
$code        = trim((string)($_GET['code'] ?? ''));
$state       = trim((string)($_GET['state'] ?? ''));
$error       = trim((string)($_GET['error'] ?? ''));


// 若使用者在 Google 授權頁按取消
if ($error !== '') {
    header('Location: ../member/login?oauth_err=' . urlencode('您已取消 Google 授權登入'));
    exit();
}

// =========================================================================
// 階段 1：尚未取得 code -> 產生隨機 state 防 CSRF 攻擊，導向 Google 授權畫面
// =========================================================================
if ($code === '') {
    $randState = bin2hex(random_bytes(16));
    $_SESSION['GOOGLE_OAUTH_STATE'] = $randState;

    $params = http_build_query([
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => $redirectUri,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $randState,
        'prompt'        => 'select_account'
    ]);
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    exit();
}

// =========================================================================
// 階段 2：接收到 Google 回傳的 code -> 驗證 state 並向 Google 交換 Token
// =========================================================================
if ($state === '' || empty($_SESSION['GOOGLE_OAUTH_STATE']) || !hash_equals($_SESSION['GOOGLE_OAUTH_STATE'], $state)) {
    exit('安全驗證失敗（OAuth State 不符），請返回登入頁重試！');
}
unset($_SESSION['GOOGLE_OAUTH_STATE']);

// 1. 使用 Authorization Code 交換 Access Token https://oauth2.googleapis.com/token
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => $redirectUri,
        'grant_type'    => 'authorization_code'
    ])
]);
$tokenResp = curl_exec($ch);
unset($ch);

$tokenData = json_decode((string)$tokenResp, true) ?: [];
if (empty($tokenData['access_token'])) {
    exit('無法取得 Google Access Token，請確認 Redirect URI 與金鑰設定是否正確！');
}

// 2. 取得 Google 使用者基本資料（sub 唯一識別碼、email、name）
$ch2 = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($ch2, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']]
]);
$userResp = curl_exec($ch2);
unset($ch2);

$gUser = json_decode((string)$userResp, true) ?: [];
$gSub  = trim((string)($gUser['sub'] ?? '')); //Google Subscribe Code
$gMail = strtolower(trim((string)($gUser['email'] ?? ''))); //Email
$gName = trim((string)($gUser['name'] ?? 'Google 會員')); //暱稱

if ($gSub === '') {
    exit('無法取得 Google 帳戶識別碼（sub），登入失敗！');
}

// =========================================================================
// 階段 3：資料庫比對（情境 A: 已登入綁定 / 情境 B: 既有會員登入 / 情境 C: 自動建立新會員）
// =========================================================================
$loggedInMbId = (int)($_SESSION['mbID'] ?? 0);

// 情境 A：會員已登入狀態下進行 Google 帳號綁定
if ($loggedInMbId > 0) {
    $occupied = (int)DB->single("SELECT mb_id FROM fsl_members WHERE mb_googlesub = ? AND mb_id != ?", [$gSub, $loggedInMbId]);
    if ($occupied > 0) {
        header('Location: ../member/account?oauth_msg=' . urlencode('此 Google 帳號已綁定其他會員帳戶！'));
        exit();
    }
    DB->update('fsl_members', ['mb_googlesub' => $gSub, 'mb_updated' => '[EXPR]NOW()'], ['mb_id' => $loggedInMbId]);
    header('Location: ../member/account?oauth_ok=1');
    exit();
}

// 情境 B：查詢是否已有綁定此 mb_googlesub 的會員
$member = DB->row("SELECT * FROM fsl_members WHERE mb_googlesub = ? AND mb_status <= 6", [$gSub]);

// 若尚未綁定 googlesub，但系統內已有相同 Email 帳號 -> 自動幫他把 Google 帳號綁定到既有會員上
if (!$member && $gMail !== '') {
    $mailHash = _fn_hash_hmac($gMail);
    $member   = DB->row("SELECT * FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= 6", [$mailHash]);
    if ($member) {
        DB->update('fsl_members', [
            'mb_googlesub'      => $gSub,
            'mb_email_verified' => 1,
            'mb_updated'        => '[EXPR]NOW()'
        ], ['mb_id' => (int)$member['mb_id']]);
        //$member['mb_googlesub']      = $gSub;
        //$member['mb_email_verified'] = 1;
    }
}

// 情境 C：全新 Google 訪客 -> 自動建立會員資料並直接啟用信箱驗證
if (!$member) {
    $encMail  = ($gMail !== '') ? _fn_secure_crypto($gMail, 'en') : null;
    $mailHash = ($gMail !== '') ? _fn_hash_hmac($gMail) : null;
    $encName  = _fn_secure_crypto($gName, 'en');
    $nameHash  = _fn_hash_hmac($gName);
    $randPwd  = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    $newMbId = (int)DB->insert('fsl_members', [
        'mb_email'          => $encMail,
        'mb_email_hash'     => $mailHash,
        'mb_password'       => $randPwd,
        'mb_name'           => $encName,
        'mb_name_hash'      => $nameHash,
        'mb_title'          => $gName,
        'mb_gender'         => 'N',
        'mb_googlesub'      => $gSub,
        'mb_level'          => 1,
        'mb_points'         => 0,
        'mb_status'         => 2, // 資料待完善（補齊手機與地址後自動升級為 1 並領取 100 PTS）
        'mb_email_verified' => 1  // Google 帳號已驗證信箱
    ]);
    $member = DB->row("SELECT * FROM fsl_members WHERE mb_id = ?", [$newMbId]);
}

if (!$member) {
    exit('會員資料建立或讀取失敗，請聯繫客服人員！');
}

// 寫入正式登入 Session（與 5sl_act_member.php 完全一致）
$mbJS = _fn_getCachedJsonData(ADMIN_PATH . 'jsonFiles/member.json');
$decEmail = !empty($member['mb_email']) ? _fn_safe_dec_name($member['mb_email']) : $gMail;

$_SESSION['mbID']          = (int)$member['mb_id'];
$_SESSION['mbLevel']       = (int)$member['mb_level'];
$_SESSION['mbGrade']       = $mbJS['levels'][(int)$member['mb_level']]['title'] ?? '';
$_SESSION['mbTitle']       = $member['mb_title'];
$_SESSION['mbGender']      = $member['mb_gender'];
$_SESSION['mbEmail']       = $decEmail;
$_SESSION['buyerCode']     = substr($member['mb_email'], -4);
$_SESSION['mbPoints']      = (int)($member['mb_points'] ?? 0);
$_SESSION['mbStatus']      = (int)$member['mb_status'];
$_SESSION['mbAvatar']      = ADMIN_URL . 'uploadFiles/mb/mbphoto_' . $member['mb_id'] . '_.jpg?t=' . time();
$_SESSION['mbAvatarThumb'] = ADMIN_URL . 'uploadFiles/mb/mbphoto_' . $member['mb_id'] . '_thumb.jpg?t=' . time();

if (function_exists('_fn_write_op_log')) {
    _fn_write_op_log(1, 101, ['Google OAuth 登入'], 1, (int)$member['mb_id']);
}

// 若為新會員或基本資料尚未完善 (mb_status === 2)，直接導向帳號身份頁引導填寫
if ((int)$member['mb_status'] === 2) {
    header('Location: ../member/account?complete_profile=1');
} else {
    header('Location: ../member/console');
}
exit();
