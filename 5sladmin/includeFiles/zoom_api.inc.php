<?php
// =========================================================================
// Zoom Pro Server-to-Server OAuth 2.0 整合函式庫（自動對接 secrets.inc.php）
// =========================================================================
@require_once(__DIR__ . '/secrets.inc.php');

if (!defined('ZOOM_ACCOUNTID'))    define('ZOOM_ACCOUNTID', '');
if (!defined('ZOOM_CLIENTID'))     define('ZOOM_CLIENTID', '');
if (!defined('ZOOM_CLIENTSECRET')) define('ZOOM_CLIENTSECRET', '');
if (!defined('ZOOM_SECRETTOKEN'))  define('ZOOM_SECRETTOKEN', '');

// 只要三組核心憑證皆已填寫，自動關閉模擬模式進入真實 Zoom API 模式
if (!defined('ZOOM_DRY_RUN')) {
    $hasZoomCreds = (trim(ZOOM_ACCOUNTID) !== '' && trim(ZOOM_CLIENTID) !== '' && trim(ZOOM_CLIENTSECRET) !== '');
    define('ZOOM_DRY_RUN', !$hasZoomCreds);
}

/**
 * 取得 Zoom Server-to-Server OAuth Access Token（支持傳入臨時測試憑證）
 */
function _fn_zoom_get_token(string $accId = '', string $cliId = '', string $cliSec = ''): array {
    $aId = trim($accId !== '' ? $accId : ZOOM_ACCOUNTID);
    $cId = trim($cliId !== '' ? $cliId : ZOOM_CLIENTID);
    $cSc = trim($cliSec !== '' ? $cliSec : ZOOM_CLIENTSECRET);

    if ($aId === '' || $cId === '' || $cSc === '') {
        return ['ok' => false, 'msg' => 'Zoom Account ID、Client ID 或 Client Secret 尚未設定！'];
    }
    $tokenUrl = 'https://' . 'zoom.us' . '/oauth/token?grant_type=account_credentials&account_id=' . rawurlencode($aId);
    $authHdr  = 'Authorization: Basic ' . base64_encode($cId . ':' . $cSc);

    $ch = curl_init($tokenUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [$authHdr, 'Content-Type: application/x-www-form-urlencoded']
    ]);
    $resp     = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr !== '') {
        return ['ok' => false, 'msg' => 'cURL 連線失敗：' . $curlErr];
    }

    $data = json_decode((string)$resp, true) ?: [];
    if ($httpCode === 200 && !empty($data['access_token'])) {
        return ['ok' => true, 'token' => $data['access_token'], 'scope' => $data['scope'] ?? ''];
    }

    $reason = $data['reason'] ?? $data['error'] ?? "HTTP {$httpCode}";
    return ['ok' => false, 'msg' => "Zoom OAuth 驗證失敗：{$reason}"];
}

/**
 * 測試 Zoom API 連線並顯示已授權的 OAuth Scopes 權限
 */
function _fn_zoom_ping(string $accId = '', string $cliId = '', string $cliSec = ''): array {
    $tokRes = _fn_zoom_get_token($accId, $cliId, $cliSec);
    if (!$tokRes['ok']) {
        return $tokRes;
    }

    $scopes = trim((string)($tokRes['scope'] ?? ''));
    $hasMeetingWrite = (strpos($scopes, 'meeting:write') !== false);

    if ($hasMeetingWrite) {
        return [
            'ok'  => true,
            'msg' => "Zoom Pro API 連線驗證成功！已具備建立會議室與註冊學員權限（Scopes：{$scopes}）"
        ];
    }

    return [
        'ok'  => true,
        'msg' => "Zoom OAuth Token 取得成功，但尚未偵測到 meeting:write 權限，請至 Zoom App Scopes 勾選 Meeting 建立與註冊權限（目前 Scopes：{$scopes}）"
    ];
}

/**
 * 建立 Zoom 雲端會議室（支援預先註冊制 registration_type = 1）
 */
function _fn_zoom_create_meeting(array $opts): array {
    $topic     = trim((string)($opts['topic'] ?? '人生第五季線上課程'));
    $startTime = trim((string)($opts['start_time'] ?? date('Y-m-d\TH:i:s', strtotime('+1 day'))));
    $duration  = max(15, (int)($opts['duration'] ?? 60));
    $password  = trim((string)($opts['password'] ?? substr(str_shuffle('23456789ABCDEFGHJKLMNPQRSTUVWXYZ'), 0, 6)));
    $regEnable = !empty($opts['enable_registration']);

    if (ZOOM_DRY_RUN) {
        $fakeId = (string)mt_rand(81000000000, 89999999999);
        return [
            'ok'         => true,
            'dry_run'    => true,
            'meeting_id' => $fakeId,
            'password'   => $password,
            'join_url'   => 'https://' . 'zoom.us' . '/j/' . $fakeId . '?pwd=' . $password,
            'start_url'  => 'https://' . 'zoom.us' . '/s/' . $fakeId . '?zak=mock_host_token'
        ];
    }

    $tokRes = _fn_zoom_get_token();
    if (!$tokRes['ok']) {
        return ['ok' => false, 'msg' => $tokRes['msg']];
    }

    $settings = [
        'host_video'        => true,
        'participant_video' => true,
        'join_before_host'  => false,
        'mute_upon_entry'   => true,
        'waiting_room'      => true,
        'auto_recording'    => 'cloud'
    ];
    if ($regEnable) {
        $settings['approval_type']     = 0; // 自動核准報名者並核發個人專屬 join_url
        $settings['registration_type'] = 1;
    }

    $payload = json_encode([
        'topic'      => $topic,
        'type'       => 2, // 預定會議 (Scheduled meeting)
        'start_time' => $startTime,
        'duration'   => $duration,
        'timezone'   => 'Asia/Taipei',
        'password'   => $password,
        'settings'   => $settings
    ], JSON_UNESCAPED_UNICODE);

    $createUrl = 'https://' . 'api.zoom.us' . '/v2/users/me/meetings';
    $ch = curl_init($createUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $tokRes['token'],
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS     => $payload
    ]);
    $resp     = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$resp, true) ?: [];
    if ($httpCode === 201 && !empty($res['id'])) {
        return [
            'ok'         => true,
            'dry_run'    => false,
            'meeting_id' => (string)$res['id'],
            'password'   => (string)($res['password'] ?? $password),
            'join_url'   => (string)($res['join_url'] ?? ''),
            'start_url'  => (string)($res['start_url'] ?? '')
        ];
    }

    return ['ok' => false, 'msg' => '建立 Zoom 會議失敗：' . ($res['message'] ?? "HTTP {$httpCode}")];
}

/**
 * 為學員註冊 Zoom 會議個人專屬入會連結 (registrant unique join_url)
 */
function _fn_zoom_add_registrant(string $meetingId, string $email, string $firstName, string $lastName = ''): array {
    $cleanId = preg_replace('/\D/', '', $meetingId);
    if ($cleanId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'msg' => '無效的 Zoom 會議室 ID 或學員電子信箱'];
    }

    if (ZOOM_DRY_RUN) {
        return [
            'ok'            => true,
            'dry_run'       => true,
            'registrant_id' => 'REG_' . bin2hex(random_bytes(4)),
            'join_url'      => 'https://' . 'zoom.us' . '/w/' . $cleanId . '?tk=mock_' . bin2hex(random_bytes(6))
        ];
    }

    $tokRes = _fn_zoom_get_token();
    if (!$tokRes['ok']) {
        return ['ok' => false, 'msg' => $tokRes['msg']];
    }

    $regUrl  = 'https://' . 'api.zoom.us' . '/v2/meetings/' . $cleanId . '/registrants';
    $payload = json_encode([
        'email'      => $email,
        'first_name' => $firstName !== '' ? $firstName : '學員',
        'last_name'  => $lastName
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($regUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $tokRes['token'],
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS     => $payload
    ]);
    $resp     = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$resp, true) ?: [];
    if ($httpCode === 201 && !empty($res['join_url'])) {
        return [
            'ok'            => true,
            'dry_run'       => false,
            'registrant_id' => (string)($res['registrant_id'] ?? ''),
            'join_url'      => (string)$res['join_url']
        ];
    }

    return ['ok' => false, 'msg' => '註冊 Zoom 參加者失敗：' . ($res['message'] ?? "HTTP {$httpCode}")];
}
