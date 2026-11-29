<?php

/**
 * 
 * 
 * 
 * 範例：一對一顧問諮詢審核確認通過時同步 LINE 推播
 * _fn_send_line_push(
 *   $targetMbId,
 *   "【預約成功通知】您的《{$schTitle}》一對一顧問諮詢已確認！\n時間：{$startAt}\nZoom 會議室 ID：{$meetId}\n密碼：{$meetPwd}\n進入連結：{$joinUrl}"
 * );
 */


require_once('../5sladmin/includeFiles/cli.init.inc.php');
require_once('../5sladmin/includeFiles/db.inc.php');
require_once('../5sladmin/includeFiles/common.lib.php');
require_once('../5sladmin/includeFiles/oauth_config.inc.php');

if (LINE_CHANNEL_ID === '' || LINE_CHANNEL_SECRET === '') {
    exit('尚未設定 LINE Login Channel ID 與 Channel Secret，請先至 oauth_config.inc.php 填入憑證！');
}

$redirectUri = _fn_get_oauth_redirect_uri(LINE_REDIRECT_URI, '5sl_oauth_line.php');
$code        = trim((string)($_GET['code'] ?? ''));
$state       = trim((string)($_GET['state'] ?? ''));
$error       = trim((string)($_GET['error'] ?? ''));

// 若使用者在 LINE 授權頁按取消
if ($error !== '') {
    header('Location: ../5sl_login.php?oauth_err=' . urlencode('您已取消 LINE 授權登入'));
    exit();
}

// =========================================================================
// 階段 1：尚未取得 code -> 產生隨機 state 防 CSRF 攻擊，導向 LINE 授權畫面
// =========================================================================
if ($code === '') {
    $randState = bin2hex(random_bytes(16));
    $_SESSION['LINE_OAUTH_STATE'] = $randState;

    $params = http_build_query([
        'response_type' => 'code',
        'client_id'     => LINE_CHANNEL_ID,
        'redirect_uri'  => $redirectUri,
        'state'         => $randState,
        'scope'         => 'profile openid email',
        'prompt'        => 'consent',
        'bot_prompt'    => 'aggressive'
    ]);

    $authUrl = 'https://' . 'access.line.me' . '/oauth2/v2.1/authorize?' . $params;
    header('Location: ' . $authUrl);
    exit();
}

// =========================================================================
// 階段 2：接收到 LINE 回傳的 code -> 驗證 state 並向 LINE 交換 Token
// =========================================================================
if ($state === '' || empty($_SESSION['LINE_OAUTH_STATE']) || !hash_equals($_SESSION['LINE_OAUTH_STATE'], $state)) {
    exit('安全驗證失敗（LINE OAuth State 不符），請返回登入頁重試！');
}
unset($_SESSION['LINE_OAUTH_STATE']);

// 1. 使用 Authorization Code 交換 Access Token 與 ID Token
$tokenUrl = 'https://' . 'api.line.me' . '/oauth2/v2.1/token';
$ch = curl_init($tokenUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_POSTFIELDS     => http_build_query([
        'grant_type'    => 'authorization_code',
        'code'          => $code,
        'redirect_uri'  => $redirectUri,
        'client_id'     => LINE_CHANNEL_ID,
        'client_secret' => LINE_CHANNEL_SECRET
    ])
]);
$tokenResp = curl_exec($ch);
curl_close($ch);

$tokenData = json_decode((string)$tokenResp, true) ?: [];
if (empty($tokenData['access_token'])) {
    exit('無法取得 LINE Access Token，請確認 Callback URL 與金鑰設定是否正確！');
}

// 2. 取得 LINE 使用者基本資料（userId 唯一識別碼、displayName）
$profileUrl = 'https://' . 'api.line.me' . '/v2/profile';
$ch2 = curl_init($profileUrl);
curl_setopt_array($ch2, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']]
]);
$profResp = curl_exec($ch2);
curl_close($ch2);

$lUser  = json_decode((string)$profResp, true) ?: [];
$lSub   = trim((string)($lUser['userId'] ?? ''));
$lName  = trim((string)($lUser['displayName'] ?? 'LINE 會員'));
$lMail  = '';

// 3. 若有回傳 id_token，向 LINE 驗證端點解析出會員 Email（若用戶有授權提供 Email）
if (!empty($tokenData['id_token'])) {
    $verifyUrl = 'https://' . 'api.line.me' . '/oauth2/v2.1/verify';
    $ch3 = curl_init($verifyUrl);
    curl_setopt_array($ch3, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_POSTFIELDS     => http_build_query([
            'id_token'  => $tokenData['id_token'],
            'client_id' => LINE_CHANNEL_ID
        ])
    ]);
    $verResp = curl_exec($ch3);
    curl_close($ch3);
    $verData = json_decode((string)$verResp, true) ?: [];
    if (!empty($verData['email'])) {
        $lMail = strtolower(trim((string)$verData['email']));
    }
}

if ($lSub === '') {
    exit('無法取得 LINE 帳戶識別碼（userId），登入失敗！');
}

// 4. 查詢該會員目前是否已加入 LINE 官方帳號好友 (friendFlag: true/false)
$isLineFriend = 0;
$friendUrl = 'https://' . 'api.line.me' . '/friendship/v1/status';
$ch4 = curl_init($friendUrl);
curl_setopt_array($ch4, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tokenData['access_token']]
]);
$fsResp = curl_exec($ch4);
curl_close($ch4);
$fsData = json_decode((string)$fsResp, true) ?: [];
if (!empty($fsData['friendFlag'])) {
    $isLineFriend = 1;
}


// 強制要求必須取得電子郵件（排除情境 A 已登入會員單純綁定帳號的情況）
$loggedInMbId = (int)($_SESSION['mbID'] ?? 0);
if ($loggedInMbId <= 0 && $lMail === '') {
    header('Location: ../5sl_login.php?oauth_err=' . urlencode('登入失敗：請於 LINE 授權畫面勾選允許提供「電子郵件地址」，以作為會員帳號識別與課程通知使用！'));
    exit();
}

// =========================================================================
// 階段 3：資料庫比對（情境 A: 已登入綁定 / 情境 B: 既有會員登入 / 情境 C: 自動建立新會員）
// =========================================================================
$loggedInMbId = (int)($_SESSION['mbID'] ?? 0);

// 情境 A：會員已登入狀態下進行 LINE 帳號綁定
if ($loggedInMbId > 0) {
    $occupied = (int)DB->single("SELECT mb_id FROM fsl_members WHERE mb_linesub = ? AND mb_id != ?", [$lSub, $loggedInMbId]);
    if ($occupied > 0) {
        header('Location: ../5sl_myAccount.php?oauth_msg=' . urlencode('此 LINE 帳號已綁定其他會員帳戶！'));
        exit();
    }
    DB->update('fsl_members', ['mb_linesub' => $lSub, 'mb_line_friend' => $isLineFriend, 'mb_updated' => '[EXPR]NOW()'], ['mb_id' => $loggedInMbId]);
    header('Location: ../5sl_myAccount.php?oauth_ok=1');
    exit();
}

// 情境 B：查詢是否已有綁定此 mb_linesub 的會員
$member = DB->row("SELECT * FROM fsl_members WHERE mb_linesub = ? AND mb_status <= 6", [$lSub]);

// 若尚未綁定 linesub，但有取得 LINE Email 且系統內已有相同 Email 帳號 -> 自動合併綁定
if (!$member && $lMail !== '') {
    $mailHash = _fn_hash_hmac($lMail);
    $member   = DB->row("SELECT * FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= 6", [$mailHash]);
    if ($member) {
        DB->update('fsl_members', [
            'mb_linesub'        => $lSub,
            'mb_line_friend'           => $isLineFriend,
            'mb_email_verified' => 1,
            'mb_updated'        => '[EXPR]NOW()'
        ], ['mb_id' => (int)$member['mb_id']]);
        $member['mb_line_friend'] = $isLineFriend;
    }
}

// 情境 C：全新 LINE 訪客 -> 自動建立會員資料並直接啟用
if (!$member) {
    $encMail  = ($lMail !== '') ? _fn_secure_crypto($lMail, 'en') : null;
    $mailHash = ($lMail !== '') ? _fn_hash_hmac($lMail) : null;
    $encName  = _fn_secure_crypto($lName, 'en');
    $randPwd  = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

    $newMbId = (int)DB->insert('fsl_members', [
        'mb_email'          => $encMail,
        'mb_email_hash'     => $mailHash,
        'mb_password'       => $randPwd,
        'mb_name'           => $encName,
        'mb_title'          => $lName,
        'mb_gender'         => 'N',
        'mb_line_friend'    => $isLineFriend,
        'mb_linesub'        => $lSub,
        'mb_level'          => 1,
        'mb_points'         => 0,
        'mb_status'         => 2, // 資料待完善（補齊手機與地址後自動升級為 1 並領取 100 PTS）
        'mb_email_verified' => 1
    ]);
    $member = DB->row("SELECT * FROM fsl_members WHERE mb_id = ?", [$newMbId]);
}

if (!$member) {
    exit('會員資料建立或讀取失敗，請聯繫客服人員！');
}

// 寫入正式登入 Session
$mbJS = _fn_getCachedJsonData("5sladmin/jsonFiles/member.json");
$decEmail = !empty($member['mb_email']) ? _fn_secure_crypto($member['mb_email'], 'de') : $lMail;

$_SESSION['mbID']          = (int)$member['mb_id'];
$_SESSION['mbLevel']       = (int)$member['mb_level'];
$_SESSION['mbGrade']       = $mbJS['levels'][(int)$member['mb_level']]['title'] ?? '';
$_SESSION['mbTitle']       = $member['mb_title'];
$_SESSION['mbGender']      = $member['mb_gender'];
$_SESSION['mbEmail']       = $decEmail;
$_SESSION['buyerCode']     = ($decEmail !== '') ? substr($decEmail, -4) : substr($lSub, -4);
$_SESSION['mbPoints']      = (int)($member['mb_points'] ?? 0);
$_SESSION['mbStatus']      = (int)$member['mb_status'];
$_SESSION['mbAvatar']      = './5sladmin/uploadFiles/mb/mbphoto_' . $member['mb_id'] . '_.jpg?t=' . time();
$_SESSION['mbAvatarThumb'] = './5sladmin/uploadFiles/mb/mbphoto_' . $member['mb_id'] . '_thumb.jpg?t=' . time();

if (function_exists('_fn_write_op_log')) {
    _fn_write_op_log(1, 101, ['LINE OAuth 登入'], 1, (int)$member['mb_id']);
}

// 若為新會員或基本資料尚未完善 (mb_status === 2)，直接導向帳號身份頁引導填寫
if ((int)$member['mb_status'] === 2) {
    header('Location: ../5sl_myAccount.php?complete_profile=1');
} else {
    header('Location: ../5sl_myConsole.php');
}
exit();
