<?php

declare(strict_types=1);

require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_ZOOM');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

// 建議改由設定檔或環境變數帶入；頁面欄位留空時會自動使用這組預設值
const DEFAULT_ZOOM_ACCOUNT_ID = ZOOM_ACCOUNTID;
const DEFAULT_ZOOM_CLIENT_ID = ZOOM_CLIENTID;
const DEFAULT_ZOOM_CLIENT_SECRET = ZOOM_CLIENTSECRET;
//const DEFAULT_ZOOM_SECRET_TOKEN = ZOOM_SECRETTOKEN;
const DEFAULT_ZOOM_HOST_USER = 'me'; // 若 me 被拒絕，請改填主持人信箱或 User ID

/**
 * 透過 Server-to-Server OAuth 取得 Access Token
 */
function getZoomAccessToken(string $accountId, string $clientId, string $clientSecret): array
{
    if ($accountId === '' || $clientId === '' || $clientSecret === '') {
        return ['ok' => false, 'message' => '請先設定 Account ID、Client ID 與 Client Secret。'];
    }

    $ch = curl_init('https://zoom.us/oauth/token');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'account_credentials',
            'account_id' => $accountId,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode("{$clientId}:{$clientSecret}"),
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);

    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'message' => "OAuth 連線失敗：{$err}"];
    }

    $data = json_decode($raw, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($data['access_token'])) {
        return ['ok' => true, 'token' => $data['access_token'], 'data' => $data];
    }

    $msg = $data['reason'] ?? $data['message'] ?? $raw;
    return ['ok' => false, 'http_code' => $httpCode, 'message' => "取得 Token 失敗（HTTP {$httpCode}）：{$msg}", 'data' => $data ?? $raw];
}

/**
 * 呼叫 Zoom REST API v2
 */
function callZoomApi(string $method, string $path, string $token, ?array $body = null): array
{
    $url = 'https://api.zoom.us/v2' . $path;
    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
    ];

    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => 0, 'message' => "API 連線失敗：{$err}", 'data' => null];
    }

    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'http_code' => $httpCode, 'message' => "成功（HTTP {$httpCode}）", 'data' => $decoded];
    }

    $msg = is_array($decoded) ? ($decoded['message'] ?? $raw) : $raw;
    return ['ok' => false, 'http_code' => $httpCode, 'message' => "失敗（HTTP {$httpCode}）：{$msg}", 'data' => $decoded ?? $raw];
}

//--------------------------------------------------------------------//
//--------------------------------------------------------------------//
//--------------------------------------------------------------------//
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=UTF-8');

    $accountId = trim((string) ($_POST['account_id'] ?? '')) ?: DEFAULT_ZOOM_ACCOUNT_ID;
    $clientId = trim((string) ($_POST['client_id'] ?? '')) ?: DEFAULT_ZOOM_CLIENT_ID;
    $clientSecret = trim((string) ($_POST['client_secret'] ?? '')) ?: DEFAULT_ZOOM_CLIENT_SECRET;
    $hostUser = trim((string) ($_POST['host_user'] ?? '')) ?: DEFAULT_ZOOM_HOST_USER;

    if (
        $accountId === 'YOUR_ZOOM_ACCOUNT_ID' ||
        $clientId === 'YOUR_ZOOM_CLIENT_ID' ||
        $clientSecret === 'YOUR_ZOOM_CLIENT_SECRET'
    ) {
        echo json_encode(['ok' => false, 'message' => '請先填入有效的 Account ID/Client ID/Client Secret（或修改 PHP 頂部常數）。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $tokenRes = getZoomAccessToken($accountId, $clientId, $clientSecret);
    if (!$tokenRes['ok']) {
        echo json_encode($tokenRes, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $action = (string) $_POST['action'];
    if ($action === 'test_token') {
        echo json_encode([
            'ok' => true,
            'message' => 'OAuth Access Token 取得成功。',
            'data' => [
                'token_type' => $tokenRes['data']['token_type'] ?? 'bearer',
                'expires_in' => $tokenRes['data']['expires_in'] ?? 3600,
                'scope' => $tokenRes['data']['scope'] ?? '',
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $token = $tokenRes['token'];
    $meetingId = preg_replace('/\s+/', '', (string) ($_POST['meeting_id'] ?? '')) ?? '';

    switch ($action) {
        case 'list_meetings':
            $res = callZoomApi('GET', '/users/' . rawurlencode($hostUser) . '/meetings?type=scheduled&page_size=30', $token);
            break;

        case 'create_meeting':
        case 'update_meeting':
            $topic = trim((string) ($_POST['topic'] ?? '線上課程測試會議'));
            $startRaw = trim((string) ($_POST['start_time'] ?? ''));
            $startTime = $startRaw !== '' ? date('Y-m-d\TH:i:s', strtotime($startRaw)) : date('Y-m-d\TH:i:s', strtotime('+1 day'));
            $duration = max(15, (int) ($_POST['duration'] ?? 60));
            $timezone = trim((string) ($_POST['timezone'] ?? 'Asia/Taipei')) ?: 'Asia/Taipei';
            $requireReg = ($_POST['require_registration'] ?? '1') === '1';
            $waitingRoom = ($_POST['waiting_room'] ?? '1') === '1';
            $autoRecording = (string) ($_POST['auto_recording'] ?? 'none');
            if (!in_array($autoRecording, ['none', 'local', 'cloud'], true)) {
                $autoRecording = 'none';
            }

            $settings = [
                'waiting_room' => $waitingRoom,
                'join_before_host' => false,
                'mute_upon_entry' => true,
                'auto_recording' => $autoRecording,
                'allow_multiple_devices' => false,
            ];
            if ($requireReg) {
                $settings['approval_type'] = 0; // 0: 自動核准註冊並立即核發專屬 join_url
                $settings['registration_type'] = 1;
                $settings['registrants_email_notification'] = false;
            } else {
                $settings['approval_type'] = 2; // 2: 不需註冊
            }

            $payload = [
                'topic' => $topic,
                'type' => 2, // 排定會議
                'start_time' => $startTime,
                'duration' => $duration,
                'timezone' => $timezone,
                'settings' => $settings,
            ];

            if ($action === 'create_meeting') {
                $res = callZoomApi('POST', '/users/' . rawurlencode($hostUser) . '/meetings', $token, $payload);
            } else {
                if ($meetingId === '') {
                    echo json_encode(['ok' => false, 'message' => '編輯會議室請先輸入 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $res = callZoomApi('PATCH', '/meetings/' . rawurlencode($meetingId), $token, $payload);
                if ($res['ok'] && $res['data'] === null) {
                    $res['message'] = "會議室 {$meetingId} 已更新（HTTP 204）。";
                }
            }
            break;

        case 'delete_meeting':
            if ($meetingId === '') {
                echo json_encode(['ok' => false, 'message' => '刪除會議室請先輸入 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = callZoomApi('DELETE', '/meetings/' . rawurlencode($meetingId), $token);
            if ($res['ok']) {
                $res['message'] = "會議室 {$meetingId} 已刪除。";
            }
            break;

        case 'add_registrant':
            if ($meetingId === '') {
                echo json_encode(['ok' => false, 'message' => '請先輸入 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $email = trim((string) ($_POST['reg_email'] ?? ''));
            $firstName = trim((string) ($_POST['reg_first_name'] ?? '學員'));
            $lastName = trim((string) ($_POST['reg_last_name'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'message' => '學員 Email 格式不正確。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $regPayload = [
                'email' => $email,
                'first_name' => $firstName !== '' ? $firstName : '學員',
                'last_name' => $lastName,
                'auto_approve' => true,
            ];
            $res = callZoomApi('POST', '/meetings/' . rawurlencode($meetingId) . '/registrants', $token, $regPayload);
            if ($res['ok']) {
                $res['message'] = '註冊成功，已取得專屬上課連結。';
            }
            break;

        case 'list_registrants':
            if ($meetingId === '') {
                echo json_encode(['ok' => false, 'message' => '請先輸入 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = callZoomApi('GET', '/meetings/' . rawurlencode($meetingId) . '/registrants?status=approved&page_size=50', $token);
            break;

        case 'cancel_registrant':
            $regId = trim((string) ($_POST['registrant_id'] ?? ''));
            $regEmail = trim((string) ($_POST['reg_email'] ?? ''));
            if ($meetingId === '' || ($regId === '' && $regEmail === '')) {
                echo json_encode(['ok' => false, 'message' => '取消註冊請填寫 Meeting ID，以及 Registrant ID 或學員 Email。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $item = [];
            if ($regId !== '') {
                $item['id'] = $regId;
            }
            if ($regEmail !== '') {
                $item['email'] = $regEmail;
            }
            $res = callZoomApi('PUT', '/meetings/' . rawurlencode($meetingId) . '/registrants/status', $token, [
                'action' => 'cancel',
                'registrants' => [$item],
            ]);
            if ($res['ok']) {
                $res['message'] = '已送出取消註冊請求（HTTP 204）。';
            }
            break;

        case 'get_participants':
            if ($meetingId === '') {
                echo json_encode(['ok' => false, 'message' => '請先輸入已結束會議的 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = callZoomApi('GET', '/report/meetings/' . rawurlencode($meetingId) . '/participants?page_size=50', $token);
            break;

        case 'get_recordings':
            if ($meetingId === '') {
                echo json_encode(['ok' => false, 'message' => '請先輸入 Meeting ID。'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = callZoomApi('GET', '/meetings/' . rawurlencode($meetingId) . '/recordings', $token);
            break;

        default:
            $res = ['ok' => false, 'message' => '不支援的操作指令。', 'data' => null];
    }

    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!doctype html>
<html lang="zh-Hant">

<head>
    <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
    <title>人生第五季 Fifth Season Life | Zoom 線上課程功能測試頁</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../pluginFiles/flatpickr/flatpickr.min.css">
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary theme-gray">

    <div class="app-wrapper">
        <main class="app-main">
            <!-- 頁頭導覽條 -->
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="row mb-2 align-items-center">
                        <div class="col-sm-6">
                            <h4 class="m-0">Zoom API 課堂管理<span style="font-size:0.65em;">（Server-to-Server OAuth）</span></h4>
                            <h6 class="m-0 fw-light text-muted fs-7 mt-1 mb-n2"><i class="bi bi-arrow-return-right"></i> 使用 ZOOM API 進行課程的課堂管理，包含開立課堂、課間以及課後即時管理。 </h6>
                        </div>
                        <div class="col-sm-6 small">
                            <ol class="breadcrumb float-sm-end mb-0">
                                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                                <li class="breadcrumb-item">基礎數據&管理工具</li>
                                <li class="breadcrumb-item active">Zoom API 課堂管理</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 主要內容區域 -->
            <div class="app-content">
                <div class="container-fluid">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header card-outline text-bg-light py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h6 class="m-0">Zoom API 授權參數<span style="font-size:0.85em;">（留空時使用本站預設參數）</span></h6>
                            <button type="button" class="btn btn-sm btn-outline-primary js-zoom-action ms-auto" data-action="test_token">測試 OAuth Token</button>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12 col-md-3">
                                    <label for="account_id" class="form-label">Account ID</label>
                                    <input type="text" class="form-control font-monospace" id="account_id" placeholder="留空使用 PHP 預設值">
                                </div>
                                <div class="col-12 col-md-3">
                                    <label for="client_id" class="form-label">Client ID</label>
                                    <input type="text" class="form-control font-monospace" id="client_id" placeholder="留空使用 PHP 預設值">
                                </div>
                                <div class="col-12 col-md-3">
                                    <label for="client_secret" class="form-label">Client Secret</label>
                                    <input type="password" class="form-control font-monospace" id="client_secret" placeholder="留空使用 PHP 預設值">
                                </div>
                                <div class="col-12 col-md-3">
                                    <label for="host_user" class="form-label">主持人 User ID/Email</label>
                                    <input type="text" class="form-control font-monospace" id="host_user" value="me">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3 py-2">
                        <div class="col-12 col-lg-5">
                            <div class="card shadow-sm h-100">
                                <div class="card-header card-outline text-bg-light fw-bold">1. 會議室建立/編輯/刪除</div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-7">
                                            <label for="meeting_id" class="form-label">Meeting ID（編輯/刪除/註冊共用）</label>
                                            <input type="text" class="form-control font-monospace text-bg-fsl-lightblue" id="meeting_id" placeholder="建立後會自動填入">
                                        </div>
                                        <div class="col-12 col-sm-5">
                                            <label for="duration" class="form-label">時長（分鐘）</label>
                                            <input type="number" class="form-control" id="duration" value="60" min="15" step="15">
                                        </div>
                                        <div class="col-12">
                                            <label for="topic" class="form-label">課程主題（Topic）</label>
                                            <input type="text" class="form-control" id="topic" value="線上課程測試會議">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label for="start_time" class="form-label small mb-1">開始時間（Asia/Taipei）</label>
                                            <input
                                                type="text"
                                                class="form-control font-monospace"
                                                id="start_time"
                                                value="<?= htmlspecialchars(date('Y-m-d H:i:s', strtotime('+1 day')), ENT_QUOTES, 'UTF-8') ?>"
                                                placeholder="yyyy-mm-dd HH:mm:ss">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label for="auto_recording" class="form-label">自動錄影設定</label>
                                            <select class="form-select" id="auto_recording">
                                                <option value="none" selected>不自動錄影</option>
                                                <option value="cloud">雲端錄影（cloud）</option>
                                                <option value="local">本機錄影（local）</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-check form-switch mb-1">
                                                <input class="form-check-input" type="checkbox" id="require_registration" checked>
                                                <label class="form-check-label small" for="require_registration">強制註冊（核發專屬連結、禁多裝置）</label>
                                            </div>
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" id="waiting_room" checked>
                                                <label class="form-check-label small" for="waiting_room">啟用等候室</label>
                                            </div>
                                        </div>
                                    </div>
                                    <hr class="my-3">
                                </div>
                                <div class="card-footer">
                                    <div class="d-flex flex-wrap gap-2 mb-2">
                                        <button type="button" class="btn btn-sm btn-primary js-zoom-action" data-action="create_meeting">建立會議室</button>
                                        <button type="button" class="btn btn-sm btn-warning js-zoom-action" data-action="update_meeting">編輯更新</button>
                                        <button type="button" class="btn btn-sm btn-danger js-zoom-action" data-action="delete_meeting">刪除會議室</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary js-zoom-action" data-action="list_meetings">列出已排定會議</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-7">
                            <div class="card shadow-sm h-100">
                                <div class="card-header card-outline text-bg-light fw-bold">2. 學員註冊專屬連結/出席與錄影</div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-6">
                                            <label for="reg_first_name" class="form-label">學員名字（First Name）</label>
                                            <input type="text" class="form-control" id="reg_first_name" value="測試學員">
                                        </div>
                                        <div class="col-12 col-sm-6">
                                            <label for="reg_last_name" class="form-label">學員姓氏（Last Name，選填）</label>
                                            <input type="text" class="form-control" id="reg_last_name">
                                        </div>
                                        <div class="col-12">
                                            <label for="reg_email" class="form-label">學員 Email</label>
                                            <input type="email" class="form-control" id="reg_email" placeholder="student@example.com">
                                        </div>
                                        <div class="col-12">
                                            <label for="registrant_id" class="form-label">Registrant ID（取消註冊用）</label>
                                            <input type="text" class="form-control font-monospace" id="registrant_id" placeholder="註冊成功後會自動填入">
                                        </div>
                                    </div>
                                    <hr class="my-3">
                                </div>
                                <div class="card-footer">
                                    <div class="d-flex flex-wrap gap-2 mb-2">
                                        <button type="button" class="btn btn-sm btn-success js-zoom-action" data-action="add_registrant">註冊並取得專屬連結</button>
                                        <button type="button" class="btn btn-sm btn-outline-primary js-zoom-action" data-action="list_registrants">查詢已核准名單</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger js-zoom-action" data-action="cancel_registrant">取消該學員註冊</button>
                                        <button type="button" class="btn btn-sm btn-outline-dark js-zoom-action" data-action="get_participants">查詢出席報表</button>
                                        <button type="button" class="btn btn-sm btn-outline-dark js-zoom-action" data-action="get_recordings">查詢雲端錄影</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm d-none" id="resultCard">
                        <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">執行結果</span>
                            <span class="badge text-bg-secondary" id="resultStatus">-</span>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-secondary mb-3" id="resultMessage"></div>
                            <div class="mb-3 d-none" id="joinUrlBox">
                                <label for="joinUrlInput" class="form-label small fw-bold">學員專屬上課連結（join_url）：</label>
                                <div class="input-group">
                                    <input type="text" class="form-control font-monospace" id="joinUrlInput" readonly>
                                    <button type="button" class="btn btn-outline-primary" id="copyJoinUrlBtn">複製連結</button>
                                </div>
                            </div>
                            <pre class="bg-body-tertiary border rounded p-3 small mb-0 overflow-auto" style="max-height: 360px;" id="resultJson"></pre>
                        </div>
                    </div>


                </div>
            </div>
        </main>
    </div>

    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script src="../pluginFiles/flatpickr/flatpickr.min.js"></script>
    <script src="../pluginFiles/flatpickr/location/zh_tw.js"></script>
    <script src="../scriptFiles/adminlte.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script src="../scriptFiles/iframe-state-keeper.js"></script>
    <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
    <script>
        flatpickr('#start_time', {
            locale: 'zh_tw',
            enableTime: true,
            enableSeconds: true,
            time_24hr: true,
            dateFormat: 'Y-m-d H:i:S',
            allowInput: true
        });
        //*************************** *********************************//
        //*************** JAVASCRIPTS FUNCTIONs 全域調用 ***************//
        //*************************** *********************************//
        function doReDirect() {
            window.history.back();
        }

        function doButReset() {
            location.reload(true);
        }
        //**************************** ********************************//
        //***************** jQuery FUNCTIONs 區域調用 ******************//
        //**************************** ********************************//
        $(document).ready(function() {

            const valTrim = (selector) => String($(selector).val() ?? '').trim();

            $('#copyJoinUrlBtn').on('click', async function() {
                const url = valTrim('#joinUrlInput');
                if (!url) return;
                try {
                    await navigator.clipboard.writeText(url);
                    $(this).text('已複製');
                    setTimeout(() => $(this).text('複製連結'), 1200);
                } catch {
                    $('#joinUrlInput').trigger('select');
                }
            });

            $('.js-zoom-action').on('click', function() {
                const action = $(this).data('action');
                if (action === 'delete_meeting') {
                    const mid = valTrim('#meeting_id');
                    if (!mid || !window.confirm(`確定要刪除會議室 ${mid}？`)) {
                        return;
                    }
                }

                const $btns = $('.js-zoom-action');
                $btns.prop('disabled', true);
                $('#resultCard').removeClass('d-none');
                $('#resultStatus').attr('class', 'badge text-bg-secondary').text('呼叫中');
                $('#resultMessage').attr('class', 'alert alert-secondary mb-3').text('正在呼叫 Zoom API...');
                $('#joinUrlBox').addClass('d-none');
                $('#resultJson').text('');

                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        action: action,
                        account_id: valTrim('#account_id'),
                        client_id: valTrim('#client_id'),
                        client_secret: valTrim('#client_secret'),
                        host_user: valTrim('#host_user') || 'me',
                        meeting_id: valTrim('#meeting_id'),
                        topic: valTrim('#topic'),
                        start_time: valTrim('#start_time'),
                        duration: valTrim('#duration'),
                        timezone: 'Asia/Taipei',
                        auto_recording: $('#auto_recording').val(),
                        require_registration: $('#require_registration').is(':checked') ? '1' : '0',
                        waiting_room: $('#waiting_room').is(':checked') ? '1' : '0',
                        reg_first_name: valTrim('#reg_first_name'),
                        reg_last_name: valTrim('#reg_last_name'),
                        reg_email: valTrim('#reg_email'),
                        registrant_id: valTrim('#registrant_id')
                    }
                }).done(function(res) {
                    const ok = Boolean(res.ok);
                    $('#resultStatus')
                        .attr('class', ok ? 'badge text-bg-success' : 'badge text-bg-danger')
                        .text(ok ? '成功' : '失敗');
                    $('#resultMessage')
                        .attr('class', ok ? 'alert alert-success mb-3' : 'alert alert-danger mb-3')
                        .text(res.message || (ok ? '執行成功' : '執行失敗'));

                    if (res.data && res.data.id && action === 'create_meeting') {
                        $('#meeting_id').val(String(res.data.id));
                    }
                    if (res.data && res.data.registrant_id && action === 'add_registrant') {
                        $('#registrant_id').val(String(res.data.registrant_id));
                    }
                    if (res.data && res.data.join_url && action === 'add_registrant') {
                        $('#joinUrlInput').val(String(res.data.join_url));
                        $('#joinUrlBox').removeClass('d-none');
                    }

                    $('#resultJson').text(JSON.stringify(res.data ?? res, null, 2));
                }).fail(function(xhr) {
                    $('#resultStatus').attr('class', 'badge text-bg-danger').text(`HTTP ${xhr.status}`);
                    $('#resultMessage').attr('class', 'alert alert-danger mb-3').text('伺服器請求失敗');
                    $('#resultJson').text(xhr.responseText || '');
                }).always(function() {
                    $btns.prop('disabled', false);
                });
            });

            //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
            $('body').on('keypress click', function() {
                let timerElm = window.parent.$('#timer_on_exhausted');
                if (timerElm.length) timerElm.backward_timer('reset');
            });

            //--------- 寫回當前頁面的檔案名稱至外框 Footer ---------//
            if (window.parent.$('#currBaseFile').length) {
                var path = window.location.pathname;
                var fileName = path.split("/").pop().replace(/\.php$/i, '');
                window.parent.$('#currBaseFile').html(fileName + '.php');
            }
            //-------- 加載完成後更改外框主頁中樹狀目錄開合狀態 --------//
            if (window.parent && typeof window.parent.treeviewCheck === 'function') {
                window.parent.treeviewCheck('<?php echo PAGE_ITEM; ?>', '<?php echo PAGE_MARK; ?>', '');
            }


        });
    </script>
</body>

</html>