<?php

declare(strict_types=1);

require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_EMAIL');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

function sanitizeHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', $value));
}

/**
 * 解析單發或群發收件者清單（支援 , ， ; ； 與換行分隔，自動去重）
 *
 * @return array{valid: string[], invalid: string[]}
 */
function parseRecipients(string $raw, string $sendType): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return ['valid' => [], 'invalid' => []];
    }

    $parts = $sendType === 'single'
        ? [$raw]
        : (preg_split('/[,，;；\r\n]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: []);

    $valid = [];
    $invalid = [];
    $seen = [];

    foreach ($parts as $part) {
        $email = sanitizeHeaderValue($part);
        if ($email === '') {
            continue;
        }
        $key = strtolower($email);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $valid[] = $email;
        } else {
            $invalid[] = $email;
        }
    }

    return ['valid' => $valid, 'invalid' => $invalid];
}

function buildMailHeaders(string $from, string $replyTo, array $bccList = []): string
{
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    if ($from !== '') {
        $headers[] = 'From: ' . $from;
    }
    if ($replyTo !== '') {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    if ($bccList !== []) {
        $headers[] = 'Bcc: ' . implode(', ', $bccList);
    }
    return implode("\r\n", $headers);
}

function buildFromHeader(string $fromName, string $fromEmail): string
{
    $name = sanitizeHeaderValue($fromName);
    $email = sanitizeHeaderValue($fromEmail);
    if ($email === '') {
        return '';
    }
    if ($name === '') {
        return $email;
    }
    return '=?UTF-8?B?' . base64_encode($name) . "?= <{$email}>";
}

// 在 POST 處理區段替換原本讀取 $from 的地方：
$fromName = sanitizeHeaderValue((string) ($_POST['from_name'] ?? ''));
$from = sanitizeHeaderValue((string) ($_POST['from_email'] ?? ''));
$replyTo = sanitizeHeaderValue((string) ($_POST['reply_to'] ?? ''));

if ($fromName !== '' && $from === '') {
    echo json_encode(['ok' => false, 'message' => '填寫寄件人名稱時，請一併輸入寄件人信箱。'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'message' => '寄件人信箱格式不正確。'], JSON_UNESCAPED_UNICODE);
    exit;
}

$fromHeader = buildFromHeader($fromName, $from);



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_email') {
    header('Content-Type: application/json; charset=UTF-8');

    $sendType = ($_POST['send_type'] ?? 'single') === 'bulk' ? 'bulk' : 'single';
    $bulkMethod = ($_POST['bulk_method'] ?? 'loop') === 'bcc' ? 'bcc' : 'loop';
    $toRaw = (string) ($_POST['to_email'] ?? '');
    $from = sanitizeHeaderValue((string) ($_POST['from_email'] ?? ''));
    $replyTo = sanitizeHeaderValue((string) ($_POST['reply_to'] ?? ''));
    $subject = sanitizeHeaderValue((string) ($_POST['subject'] ?? ''));
    $message = (string) ($_POST['message'] ?? '');

    if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'message' => 'From Email 格式不正確。'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'message' => 'Reply-To Email 格式不正確。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $parsed = parseRecipients($toRaw, $sendType);
    if ($parsed['invalid'] !== []) {
        $badList = implode(', ', $parsed['invalid']);
        $hint = $sendType === 'single' ? '（目前為單發模式，多個信箱請切換為群發）' : '';
        echo json_encode([
            'ok' => false,
            'message' => "以下信箱格式不正確：{$badList}{$hint}",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($parsed['valid'] === []) {
        echo json_encode(['ok' => false, 'message' => '請至少輸入一個有效的收件者 Email。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject !== '' ? $subject : '(無主旨)') . '?=';
    $htmlBody = "<!doctype html><html lang=\"zh-Hant\"><head><meta charset=\"utf-8\"></head><body>{$message}</body></html>";
    $details = [];
    $successCount = 0;

    if ($sendType === 'bulk' && $bulkMethod === 'bcc') {
        $bccTo = $from !== '' ? $from : $parsed['valid'][0];
        $headers = buildMailHeaders($from, $replyTo, $parsed['valid']);
        $sent = @mail($bccTo, $encodedSubject, $htmlBody, $headers);

        if ($sent) {
            $successCount = count($parsed['valid']);
            foreach ($parsed['valid'] as $addr) {
                $details[] = ['email' => $addr, 'ok' => true, 'msg' => '已加入 BCC 並交由 mail() 送出'];
            }
        } else {
            $err = error_get_last()['message'] ?? '請檢查 php.ini 設定';
            foreach ($parsed['valid'] as $addr) {
                $details[] = ['email' => $addr, 'ok' => false, 'msg' => $err];
            }
        }
    } else {
        $headers = buildMailHeaders($from, $replyTo);
        foreach ($parsed['valid'] as $addr) {
            $sent = @mail($addr, $encodedSubject, $htmlBody, $headers);
            if ($sent) {
                $successCount++;
                $details[] = ['email' => $addr, 'ok' => true, 'msg' => '發送成功'];
            } else {
                $err = error_get_last()['message'] ?? 'mail() 回傳 false';
                $details[] = ['email' => $addr, 'ok' => false, 'msg' => $err];
            }
        }
    }

    $total = count($parsed['valid']);
    $failCount = $total - $successCount;
    echo json_encode([
        'ok' => $failCount === 0,
        'message' => "處理完成：共 {$total} 筆，成功 {$successCount} 筆，失敗 {$failCount} 筆。",
        'details' => $details,
    ], JSON_UNESCAPED_UNICODE);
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
    <title>人生第五季 Fifth Season Life | 郵件測試工具</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary">
    <div class="container py-4">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h1 class="h5 mb-0 fw-bold">PHP mail() 測試頁（單發 / 群發）</h1>
                <span class="badge text-bg-light border">支援 HTML 內文</span>
            </div>
            <div class="card-body">
                <form id="emailTestForm" novalidate>
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label d-block">發送模式</label>
                            <div class="btn-group" role="group" aria-label="發送模式">
                                <input type="radio" class="btn-check" name="send_type" id="typeSingle" value="single" checked>
                                <label class="btn btn-outline-primary" for="typeSingle">單發</label>
                                <input type="radio" class="btn-check" name="send_type" id="typeBulk" value="bulk">
                                <label class="btn btn-outline-primary" for="typeBulk">群發（多筆分隔）</label>
                            </div>
                        </div>

                        <div class="col-12 col-md-6 d-none" id="bulkMethodWrap">
                            <label for="bulk_method" class="form-label">群發方式</label>
                            <select class="form-select" id="bulk_method" name="bulk_method">
                                <option value="loop" selected>逐封獨立寄送（收件者互不可見，可逐筆回報）</option>
                                <option value="bcc">單封 BCC 密件副本（一次呼叫 mail()）</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="to_email" class="form-label mb-0">To Email（收件者）</label>
                                <span class="badge text-bg-secondary" id="recipientCount">0 筆</span>
                            </div>
                            <textarea class="form-control font-monospace" id="to_email" name="to_email" rows="2" placeholder="單發請輸入 1 個信箱，例如：user@example.com"></textarea>
                            <div class="form-text" id="toHelpText">單發模式僅接受單一 Email；切換「群發」後可用 <code>,</code>、<code>，</code>、<code>;</code>、<code>；</code> 或換行隔開，系統會自動去除重複信箱。</div>
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="from_name" class="form-label">寄件人名稱（顯示用，選填）</label>
                            <input type="text" class="form-control" id="from_name" name="from_name" value="Fifth Season Life 人生第五季">
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="from_email" class="form-label">寄件人信箱（From Email）</label>
                            <input type="email" class="form-control" id="from_email" name="from_email" value="light@5seasonlife.com">
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="reply_to" class="form-label">回覆信箱（Reply-To）</label>
                            <input type="email" class="form-control" id="reply_to" name="reply_to" value="light@5seasonlife.com">
                        </div>

                        <div class="col-12">
                            <label for="subject" class="form-label">Subject（主旨）</label>
                            <input type="text" class="form-control" id="subject" name="subject" value="PHP mail() 測試信件">
                        </div>

                        <div class="col-12">
                            <label for="message" class="form-label">Message（支援 HTML 碼）</label>
                            <textarea class="form-control font-monospace" id="message" name="message" rows="6"><p>您好，這是一封 <strong>HTML 格式測試信</strong>。</p>
<p>若您收到此信，代表伺服器 <code>mail()</code> 運作正常。</p></textarea>
                        </div>
                    </div>

                    <hr class="my-4">

                    <button type="submit" class="btn btn-primary" id="sendBtn">送出測試信</button>
                </form>

                <div id="resultArea" class="mt-4 d-none"></div>
            </div>
        </div>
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
            function escapeHtml(str) {
                return $('<div>').text(String(str)).html();
            }

            function updateModeUI() {
                const isBulk = $('input[name="send_type"]:checked').val() === 'bulk';
                $('#bulkMethodWrap').toggleClass('d-none', !isBulk);
                $('#to_email')
                    .attr('rows', isBulk ? 3 : 1)
                    .attr(
                        'placeholder',
                        isBulk ?
                        'a@example.com, b@example.com; c@example.com' :
                        'user@example.com'
                    );
                updateCount();
            }

            function updateCount() {
                const isBulk = $('input[name="send_type"]:checked').val() === 'bulk';
                const raw = String($('#to_email').val() ?? '').trim();
                if (!raw) {
                    $('#recipientCount').text('0 筆');
                    return;
                }
                const items = isBulk ?
                    raw.split(/[,，;；\r\n]+/).map(s => s.trim()).filter(Boolean) : [raw];
                const unique = [...new Set(items.map(s => s.toLowerCase()))];
                $('#recipientCount').text(`${unique.length} 筆`);
            }

            $('input[name="send_type"]').on('change', updateModeUI);
            $('#to_email').on('input', updateCount);
            updateModeUI();

            $('#emailTestForm').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#sendBtn');
                const $result = $('#resultArea');

                $btn.prop('disabled', true).text('發送中...');
                $result
                    .removeClass('d-none')
                    .html('<div class="alert alert-secondary mb-0">正在呼叫 mail() 發送中...</div>');

                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'send_email',
                        send_type: $('input[name="send_type"]:checked').val(),
                        bulk_method: $('#bulk_method').val(),
                        to_email: $('#to_email').val(),
                        from_name: $('#from_name').val(),
                        from_email: $('#from_email').val(),
                        reply_to: $('#reply_to').val(),
                        subject: $('#subject').val(),
                        message: $('#message').val()
                    }
                }).done(function(res) {
                    const alertCls = res.ok ? 'alert-success' : 'alert-warning';
                    let html = `<div class="alert ${alertCls} mb-3">${escapeHtml(res.message || '完成')}</div>`;

                    if (Array.isArray(res.details) && res.details.length > 0) {
                        const rows = res.details.map(item => {
                            const badge = item.ok ?
                                '<span class="badge text-bg-success">成功</span>' :
                                '<span class="badge text-bg-danger">失敗</span>';
                            return `
                <tr>
                  <td class="text-nowrap font-monospace small">${escapeHtml(item.email)}</td>
                  <td class="text-nowrap">${badge}</td>
                  <td class="w-100 small">${escapeHtml(item.msg)}</td>
                </tr>
              `;
                        }).join('');

                        html += `
              <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                  <thead class="table-light">
                    <tr>
                      <th class="text-nowrap">收件者</th>
                      <th class="text-nowrap">狀態</th>
                      <th class="w-100">回傳訊息</th>
                    </tr>
                  </thead>
                  <tbody>${rows}</tbody>
                </table>
              </div>
            `;
                    }

                    $result.html(html);
                }).fail(function(xhr) {
                    $result.html(`<div class="alert alert-danger mb-0">請求失敗（HTTP ${xhr.status}）：${escapeHtml(xhr.responseText || '伺服器無回應')}</div>`);
                }).always(function() {
                    $btn.prop('disabled', false).text('送出測試信');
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