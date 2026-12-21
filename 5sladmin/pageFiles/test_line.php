<?php

declare(strict_types=1);

require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_LINE');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

// 建議改由設定檔或環境變數讀取；測試頁欄位留空時會自動使用預設常數
const DEFAULT_LINE_CHANNEL_ACCESS_TOKEN = 'YOUR_LINE_CHANNEL_ACCESS_TOKEN';
const DEFAULT_LINE_CHANNEL_SECRET = 'YOUR_LINE_CHANNEL_SECRET';
const REPLY_RULES_FILE = __DIR__ . '/../jsonFiles/line_reply_rules.json';

/**
 * 讀取關鍵字回覆規則（檔案不存在時自動建立預設 zoom 範例）
 */
function loadReplyRules(): array
{
    if (!is_file(REPLY_RULES_FILE)) {
        $defaults = [
            [
                'id' => 'rule_zoom_default',
                'keyword' => 'zoom',
                'match_type' => 'contains', // exact | contains
                'reply_text' => "您好！若要查詢本梯次 Zoom 專屬上課連結，請提供您的報名信箱或至會員中心查看。",
                'enabled' => true,
                'updated_at' => date('Y-m-d H:i:s'),
            ],
        ];
        saveReplyRules($defaults);
        return $defaults;
    }

    $raw = file_get_contents(REPLY_RULES_FILE);
    $decoded = $raw !== false ? json_decode($raw, true) : null;
    return is_array($decoded) ? array_values($decoded) : [];
}

/**
 * 寫入關鍵字回覆規則至 JSON 檔
 */
function saveReplyRules(array $rules): bool
{
    $json = json_encode(array_values($rules), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    return file_put_contents(REPLY_RULES_FILE, $json . "\n", LOCK_EX) !== false;
}

/**
 * 將 HTML 轉為適合 LINE 文字訊息的純文字
 */
function htmlToLineText(string $html): string
{
    $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $html) ?? $html;
    $text = preg_replace('/<\/\s*(p|div|h[1-6]|tr|blockquote)\s*>/i', "\n\n", $text) ?? $text;
    $text = preg_replace('/<\s*li[^>]*>/i', "• ", $text) ?? $text;
    $text = preg_replace('/<\/\s*li\s*>/i', "\n", $text) ?? $text;
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace("/\r\n|\r/", "\n", $text) ?? $text;
    $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    return trim($text);
}

/**
 * 依使用者輸入文字比對已啟用的關鍵字規則
 */
function matchReplyRule(string $incomingText, array $rules): ?array
{
    $input = trim($incomingText);
    if ($input === '') {
        return null;
    }
    $inputLower = mb_strtolower($input, 'UTF-8');

    foreach ($rules as $rule) {
        if (empty($rule['enabled'])) {
            continue;
        }
        $keyword = trim((string) ($rule['keyword'] ?? ''));
        if ($keyword === '') {
            continue;
        }
        $kwLower = mb_strtolower($keyword, 'UTF-8');
        $type = ($rule['match_type'] ?? 'contains') === 'exact' ? 'exact' : 'contains';

        if ($type === 'exact' && $inputLower === $kwLower) {
            return $rule;
        }
        if ($type === 'contains' && mb_strpos($inputLower, $kwLower, 0, 'UTF-8') !== false) {
            return $rule;
        }
    }
    return null;
}

/**
 * 呼叫 LINE Messaging API（Push / Reply）
 */
function callLineMessagingApi(string $endpoint, string $token, array $payload): array
{
    $token = trim($token);
    if ($token === '' || $token === 'YOUR_LINE_CHANNEL_ACCESS_TOKEN') {
        return ['ok' => false, 'http_code' => 0, 'message' => '請先設定有效的 LINE Channel Access Token。'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'http_code' => 0, 'message' => 'PHP 尚未啟用 cURL 擴充套件。'];
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
    ]);

    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'http_code' => 0, 'message' => "LINE API 連線失敗：{$err}"];
    }

    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'http_code' => $httpCode, 'message' => "發送成功（HTTP {$httpCode}）", 'data' => $decoded ?? $raw];
    }

    $msg = is_array($decoded) ? ($decoded['message'] ?? $raw) : $raw;
    return ['ok' => false, 'http_code' => $httpCode, 'message' => "發送失敗（HTTP {$httpCode}）：{$msg}", 'data' => $decoded ?? $raw];
}

// 1. 正式 LINE Webhook 接收入口（網址加上 ?webhook=1）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['webhook'])) {
    $rawBody = file_get_contents('php://input') ?: '';
    $signature = (string) ($_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '');
    $secret = DEFAULT_LINE_CHANNEL_SECRET;

    if ($secret !== '' && $secret !== 'YOUR_LINE_CHANNEL_SECRET') {
        $expected = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
        if (!hash_equals($expected, $signature)) {
            http_response_code(400);
            echo 'Invalid signature';
            exit;
        }
    }

    $webhook = json_decode($rawBody, true);
    $events = is_array($webhook['events'] ?? null) ? $webhook['events'] : [];
    $rules = loadReplyRules();

    foreach ($events as $event) {
        if (($event['type'] ?? '') !== 'message' || (($event['message']['type'] ?? '') !== 'text')) {
            continue;
        }
        $replyToken = (string) ($event['replyToken'] ?? '');
        $userText = (string) ($event['message']['text'] ?? '');
        $matched = matchReplyRule($userText, $rules);
        if ($replyToken !== '' && $matched !== null) {
            callLineMessagingApi('https://line.me', DEFAULT_LINE_CHANNEL_ACCESS_TOKEN, [
                'replyToken' => $replyToken,
                'messages' => [
                    [
                        'type' => 'text',
                        'text' => mb_substr((string) $matched['reply_text'], 0, 5000, 'UTF-8'),
                    ],
                ],
            ]);
        }
    }

    http_response_code(200);
    echo 'OK';
    exit;
}

// 2. 後台管理與測試 AJAX API
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $action = (string) $_POST['action'];
    $inputToken = trim((string) ($_POST['line_token'] ?? ''));
    $token = $inputToken !== '' ? $inputToken : DEFAULT_LINE_CHANNEL_ACCESS_TOKEN;

    if ($action === 'send_push') {
        $lineId = trim((string) ($_POST['line_id'] ?? ''));
        $rawMsg = (string) ($_POST['push_message'] ?? '');
        $stripHtml = ($_POST['strip_html'] ?? '1') === '1';
        $text = $stripHtml ? htmlToLineText($rawMsg) : trim($rawMsg);

        if ($lineId === '') {
            echo json_encode(['ok' => false, 'message' => '請輸入接收者的 LINE User ID（U 開頭）。'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($text === '') {
            echo json_encode(['ok' => false, 'message' => 'Push 訊息內容不可為空。'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $text = mb_substr($text, 0, 5000, 'UTF-8');
        $res = callLineMessagingApi('https://line.me', $token, [
            'to' => $lineId,
            'messages' => [['type' => 'text', 'text' => $text]],
        ]);
        $res['sent_text'] = $text;
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'list_rules') {
        echo json_encode(['ok' => true, 'rules' => loadReplyRules()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'save_rule') {
        $id = trim((string) ($_POST['rule_id'] ?? ''));
        $keyword = trim((string) ($_POST['keyword'] ?? ''));
        $matchType = ($_POST['match_type'] ?? 'contains') === 'exact' ? 'exact' : 'contains';
        $replyText = trim((string) ($_POST['reply_text'] ?? ''));
        $enabled = ($_POST['enabled'] ?? '1') === '1';

        if ($keyword === '' || $replyText === '') {
            echo json_encode(['ok' => false, 'message' => '關鍵字與回覆內容皆不可為空。'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rules = loadReplyRules();
        $now = date('Y-m-d H:i:s');
        $updated = false;

        if ($id !== '') {
            foreach ($rules as &$rule) {
                if (($rule['id'] ?? '') === $id) {
                    $rule['keyword'] = $keyword;
                    $rule['match_type'] = $matchType;
                    $rule['reply_text'] = $replyText;
                    $rule['enabled'] = $enabled;
                    $rule['updated_at'] = $now;
                    $updated = true;
                    break;
                }
            }
            unset($rule);
        }

        if (!$updated) {
            $rules[] = [
                'id' => 'rule_' . bin2hex(random_bytes(4)),
                'keyword' => $keyword,
                'match_type' => $matchType,
                'reply_text' => $replyText,
                'enabled' => $enabled,
                'updated_at' => $now,
            ];
        }

        if (!saveReplyRules($rules)) {
            echo json_encode(['ok' => false, 'message' => '寫入 line_reply_rules.json 失敗，請確認目錄寫入權限。'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'message' => $updated ? "已更新關鍵字規則「{$keyword}」。" : "已新增關鍵字規則「{$keyword}」。",
            'rules' => $rules,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_rule') {
        $id = trim((string) ($_POST['rule_id'] ?? ''));
        $rules = loadReplyRules();
        $filtered = array_values(array_filter($rules, static fn(array $r): bool => ($r['id'] ?? '') !== $id));
        if (count($filtered) === count($rules)) {
            echo json_encode(['ok' => false, 'message' => '找不到要刪除的規則。'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!saveReplyRules($filtered)) {
            echo json_encode(['ok' => false, 'message' => '更新 JSON 檔案失敗，請確認寫入權限。'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => true, 'message' => '已刪除該筆關鍵字規則。', 'rules' => $filtered], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'test_reply') {
        $incoming = trim((string) ($_POST['test_incoming'] ?? ''));
        $replyToken = trim((string) ($_POST['reply_token'] ?? ''));
        $rules = loadReplyRules();
        $matched = matchReplyRule($incoming, $rules);

        if ($matched === null) {
            echo json_encode([
                'ok' => false,
                'message' => "未命中任何啟用中的關鍵字規則（測試訊息：{$incoming}）。",
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($replyToken !== '') {
            $apiRes = callLineMessagingApi('https://line.me', $token, [
                'replyToken' => $replyToken,
                'messages' => [
                    ['type' => 'text', 'text' => mb_substr((string) $matched['reply_text'], 0, 5000, 'UTF-8')],
                ],
            ]);
            $apiRes['matched'] = $matched;
            echo json_encode($apiRes, JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'message' => "模擬命中關鍵字「{$matched['keyword']}」（未填 replyToken，僅回傳預覽回覆內容）。",
            'matched' => $matched,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => '未知的操作指令。'], JSON_UNESCAPED_UNICODE);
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
    <title>人生第五季 Fifth Season Life | LINE Push/Reply 管理</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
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
                            <h4 class="m-0">LINE Push/Reply 管理<span style="font-size:0.65em;">（LINE Push 測試與 Reply 關鍵字管理）</span></h4>
                            <h6 class="m-0 fw-light text-muted fs-7 mt-1 mb-n2"><i class="bi bi-arrow-return-right"></i> 使用 ZOOM API 進行課程的課堂管理，包含開立課堂、課間以及課後即時管理。 </h6>
                        </div>
                        <div class="col-sm-6 small">
                            <ol class="breadcrumb float-sm-end mb-0">
                                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                                <li class="breadcrumb-item">基礎數據&管理工具</li>
                                <li class="breadcrumb-item active">LINE Push/Reply 管理</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 主要內容區域 -->
            <div class="app-content">

                <div class="container-fluid py-4 px-lg-4">
                    <div class="card shadow-sm mb-4">
                        <div class="card-header card-outline text-bg-light py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h1 class="h5 mb-0 fw-bold">LINE Push 測試與 Reply 關鍵字管理</h1>
                            <span class="badge text-bg-light border font-monospace ms-auto">規則檔：line_reply_rules.json</span>
                        </div>
                        <div class="card-body">
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-lg-8">
                                    <label for="line_token" class="form-label small mb-1">Channel Access Token（選填，留空使用 PHP 頂部預設常數）</label>
                                    <input type="password" class="form-control form-control-sm font-monospace" id="line_token" placeholder="留空即使用 DEFAULT_LINE_CHANNEL_ACCESS_TOKEN">
                                </div>
                                <div class="col-12 col-lg-4">
                                    <div class="small text-body-secondary">Webhook 接收網址：<code>?webhook=1</code></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-12 col-lg-5">
                            <div class="card shadow-sm h-100">
                                <div class="card-header card-outline text-bg-light py-2 fw-bold">1. LINE Push 主動推播測試</div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label for="line_id" class="form-label small mb-1">接收者 LINE User ID（U 開頭）</label>
                                        <input type="text" class="form-control font-monospace" id="line_id" placeholder="Uxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
                                    </div>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label for="push_message" class="form-label small mb-0">推播訊息內容</label>
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" id="strip_html" checked>
                                                <label class="form-check-label small" for="strip_html">自動去除 HTML</label>
                                            </div>
                                        </div>
                                        <textarea class="form-control font-monospace" id="push_message" rows="5"><p>您好，這是 <strong>LINE Push 測試訊息</strong>。</p></textarea>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-success" id="sendPushBtn">送出 LINE Push</button>
                                    <div id="pushResult" class="mt-3 d-none"></div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-lg-7">
                            <div class="card shadow-sm h-100">
                                <div class="card-header card-outline text-bg-light py-2 fw-bold">2. 新增 / 編輯關鍵字回覆（如 zoom）</div>
                                <div class="card-body">
                                    <input type="hidden" id="rule_id" value="">
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-5">
                                            <label for="keyword" class="form-label small mb-1">關鍵字</label>
                                            <input type="text" class="form-control" id="keyword" placeholder="例如：zoom">
                                        </div>
                                        <div class="col-12 col-sm-4">
                                            <label for="match_type" class="form-label small mb-1">比對模式</label>
                                            <select class="form-select" id="match_type">
                                                <option value="contains">包含關鍵字</option>
                                                <option value="exact">完全相符</option>
                                            </select>
                                        </div>
                                        <div class="col-12 col-sm-3 d-flex align-items-end pb-1">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" id="rule_enabled" checked>
                                                <label class="form-check-label small" for="rule_enabled">啟用</label>
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <label for="reply_text" class="form-label small mb-1">回覆內容</label>
                                            <textarea class="form-control" id="reply_text" rows="4" placeholder="輸入命中關鍵字後要自動回覆的文字"></textarea>
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2 mt-3">
                                        <button type="button" class="btn btn-sm btn-primary" id="saveRuleBtn">儲存規則</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="resetRuleBtn">清空表單</button>
                                    </div>
                                    <div id="ruleResult" class="mt-3 d-none"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm mb-3">
                        <div class="card-header card-outline text-bg-light py-2 d-flex justify-content-between align-items-center">
                            <span class="fw-bold">3. 關鍵字回覆規則清單</span>
                            <span class="badge text-bg-secondary" id="ruleCount">0 筆</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-4">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-nowrap">關鍵字</th>
                                        <th class="text-nowrap">比對</th>
                                        <th class="text-nowrap">狀態</th>
                                        <th class="w-100">回覆內容</th>
                                        <th class="text-nowrap text-center">操作</th>
                                    </tr>
                                </thead>
                                <tbody id="rulesTableBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white py-2 fw-bold">4. LINE Reply 規則命中與實發測試</div>
                        <div class="card-body">
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-md-5">
                                    <label for="test_incoming" class="form-label small mb-1">模擬學員傳來的訊息</label>
                                    <input type="text" class="form-control" id="test_incoming" value="請問今天的 zoom 連結在哪？">
                                </div>
                                <div class="col-12 col-md-5">
                                    <label for="reply_token" class="form-label small mb-1">replyToken（選填；留空僅做本機規則比對預覽）</label>
                                    <input type="text" class="form-control font-monospace" id="reply_token" placeholder="選填">
                                </div>
                                <div class="col-12 col-md-2 d-grid">
                                    <button type="button" class="btn btn-sm btn-dark" id="testReplyBtn">測試 Reply</button>
                                </div>
                            </div>
                            <div id="replyTestResult" class="mt-3 d-none"></div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script src="../scriptFiles/adminlte.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script src="../scriptFiles/iframe-state-keeper.js"></script>
    <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
    <script>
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
            let currentRules = [];
            const valTrim = (sel) => String($(sel).val() ?? '').trim();
            const esc = (str) => $('<div>').text(String(str)).html();

            function showAlert($box, ok, text) {
                const cls = ok ? 'alert-success' : 'alert-danger';
                $box.removeClass('d-none').html(`<div class="alert ${cls} mb-0 small">${esc(text)}</div>`);
            }

            function resetRuleForm() {
                $('#rule_id').val('');
                $('#keyword').val('');
                $('#match_type').val('contains');
                $('#reply_text').val('');
                $('#rule_enabled').prop('checked', true);
            }

            function renderRules(rules) {
                currentRules = Array.isArray(rules) ? rules : [];
                $('#ruleCount').text(`${currentRules.length} 筆`);

                if (currentRules.length === 0) {
                    $('#rulesTableBody').html('<tr><td colspan="5" class="text-center text-body-secondary py-3 small">尚無關鍵字規則</td></tr>');
                    return;
                }

                const rows = currentRules.map((r) => {
                    const matchLabel = r.match_type === 'exact' ? '完全相符' : '包含';
                    const statusBadge = r.enabled ?
                        '<span class="badge text-bg-success">啟用</span>' :
                        '<span class="badge text-bg-secondary">停用</span>';
                    return `
            <tr>
              <td class="text-nowrap font-monospace fw-semibold small">${esc(r.keyword)}</td>
              <td class="text-nowrap small">${matchLabel}</td>
              <td class="text-nowrap">${statusBadge}</td>
              <td class="small text-truncate" style="max-width: 0;" title="${esc(r.reply_text)}">${esc(r.reply_text)}</td>
              <td class="text-nowrap text-center">
                <button type="button" class="btn btn-sm btn-outline-primary js-edit-rule" data-id="${esc(r.id)}">編輯</button>
                <button type="button" class="btn btn-sm btn-outline-danger js-delete-rule" data-id="${esc(r.id)}">刪除</button>
              </td>
            </tr>
          `;
                }).join('');
                $('#rulesTableBody').html(rows);
            }

            function loadRules() {
                $.post(window.location.href, {
                    action: 'list_rules'
                }, null, 'json').done((res) => {
                    if (res.ok) renderRules(res.rules);
                });
            }

            $('#sendPushBtn').on('click', function() {
                const $btn = $(this).prop('disabled', true);
                $.post(window.location.href, {
                    action: 'send_push',
                    line_token: valTrim('#line_token'),
                    line_id: valTrim('#line_id'),
                    push_message: String($('#push_message').val() ?? ''),
                    strip_html: $('#strip_html').is(':checked') ? '1' : '0'
                }, null, 'json').done((res) => {
                    showAlert($('#pushResult'), Boolean(res.ok), res.message || '完成');
                }).fail((xhr) => {
                    showAlert($('#pushResult'), false, `請求失敗（HTTP ${xhr.status}）`);
                }).always(() => $btn.prop('disabled', false));
            });

            $('#saveRuleBtn').on('click', function() {
                const $btn = $(this).prop('disabled', true);
                $.post(window.location.href, {
                    action: 'save_rule',
                    rule_id: valTrim('#rule_id'),
                    keyword: valTrim('#keyword'),
                    match_type: $('#match_type').val(),
                    reply_text: valTrim('#reply_text'),
                    enabled: $('#rule_enabled').is(':checked') ? '1' : '0'
                }, null, 'json').done((res) => {
                    showAlert($('#ruleResult'), Boolean(res.ok), res.message || '完成');
                    if (res.ok) {
                        renderRules(res.rules);
                        resetRuleForm();
                    }
                }).fail((xhr) => {
                    showAlert($('#ruleResult'), false, `儲存失敗（HTTP ${xhr.status}）`);
                }).always(() => $btn.prop('disabled', false));
            });

            $('#resetRuleBtn').on('click', resetRuleForm);

            $('#rulesTableBody').on('click', '.js-edit-rule', function() {
                const id = String($(this).data('id'));
                const target = currentRules.find((r) => r.id === id);
                if (!target) return;
                $('#rule_id').val(target.id);
                $('#keyword').val(target.keyword);
                $('#match_type').val(target.match_type === 'exact' ? 'exact' : 'contains');
                $('#reply_text').val(target.reply_text);
                $('#rule_enabled').prop('checked', Boolean(target.enabled));
            });

            $('#rulesTableBody').on('click', '.js-delete-rule', function() {
                const id = String($(this).data('id'));
                if (!window.confirm('確定要刪除這筆關鍵字規則？')) return;
                $.post(window.location.href, {
                    action: 'delete_rule',
                    rule_id: id
                }, null, 'json').done((res) => {
                    showAlert($('#ruleResult'), Boolean(res.ok), res.message || '完成');
                    if (res.ok) renderRules(res.rules);
                });
            });

            $('#testReplyBtn').on('click', function() {
                const $btn = $(this).prop('disabled', true);
                $.post(window.location.href, {
                    action: 'test_reply',
                    line_token: valTrim('#line_token'),
                    test_incoming: valTrim('#test_incoming'),
                    reply_token: valTrim('#reply_token')
                }, null, 'json').done((res) => {
                    const detail = res.matched ? `${res.message} 回覆內容：${res.matched.reply_text}` : res.message;
                    showAlert($('#replyTestResult'), Boolean(res.ok), detail || '完成');
                }).fail((xhr) => {
                    showAlert($('#replyTestResult'), false, `測試失敗（HTTP ${xhr.status}）`);
                }).always(() => $btn.prop('disabled', false));
            });

            loadRules();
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