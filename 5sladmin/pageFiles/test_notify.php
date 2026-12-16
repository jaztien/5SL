<?php
declare(strict_types=1);

// 建議改由設定檔或環境變數讀取官方帳號的 Channel Access Token
const DEFAULT_LINE_CHANNEL_ACCESS_TOKEN = 'YOUR_LINE_CHANNEL_ACCESS_TOKEN';

/**
 * 過濾郵件標頭欄位，避免 CRLF Header Injection
 */
function sanitizeHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], '', $value));
}

/**
 * 將 HTML 訊息轉為適合 LINE Push 的純文字
 */
function htmlToLinePlainText(string $html): string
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
 * 透過 PHP mail() 發送 HTML 信件
 */
function sendTestEmail(string $to, string $from, string $replyTo, string $subject, string $htmlMessage): array
{
    $to = sanitizeHeaderValue($to);
    $from = sanitizeHeaderValue($from);
    $replyTo = sanitizeHeaderValue($replyTo);
    $subject = sanitizeHeaderValue($subject);

    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'To Email 格式不正確或未填寫。'];
    }
    if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'From Email 格式不正確（請填純信箱，例如 noreply@example.com）。'];
    }
    if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Reply-To Email 格式不正確。'];
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject !== '' ? $subject : '(無主旨)') . '?=';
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

    $body = "<!doctype html><html lang=\"zh-Hant\"><head><meta charset=\"utf-8\"></head><body>{$htmlMessage}</body></html>";
    $sent = @mail($to, $encodedSubject, $body, implode("\r\n", $headers));

    if ($sent) {
        return ['ok' => true, 'message' => "Email 發送成功（已交由伺服器 mail() 寄往 {$to}）。"];
    }
    $lastError = error_get_last()['message'] ?? '請檢查 php.ini 的 sendmail / SMTP 設定';
    return ['ok' => false, 'message' => "Email 發送失敗：{$lastError}"];
}

/**
 * 透過 LINE Messaging API 發送 Push 訊息給官方帳號好友
 */
function sendTestLinePush(string $lineUserId, string $token, string $subject, string $rawMessage, bool $stripHtml): array
{
    $lineUserId = trim($lineUserId);
    $token = trim($token);

    if ($lineUserId === '') {
        return ['ok' => false, 'message' => '請輸入接收者的 LINE User ID（通常為 U 開頭 33 碼）。'];
    }
    if ($token === '' || $token === 'YOUR_LINE_CHANNEL_ACCESS_TOKEN') {
        return ['ok' => false, 'message' => '請先設定有效的 LINE Channel Access Token。'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'message' => 'PHP 尚未啟用 cURL 擴充套件。'];
    }

    $content = $stripHtml ? htmlToLinePlainText($rawMessage) : trim($rawMessage);
    if (trim($subject) !== '') {
        $content = "【" . trim($subject) . "】\n" . $content;
    }
    if ($content === '') {
        return ['ok' => false, 'message' => 'LINE Push 訊息內容不可為空。'];
    }

    // LINE 單則 text 訊息上限為 5000 字元
    if (mb_strlen($content, 'UTF-8') > 5000) {
        $content = mb_substr($content, 0, 5000, 'UTF-8');
    }

    $payload = json_encode([
        'to' => $lineUserId,
        'messages' => [
            [
                'type' => 'text',
                'text' => $content,
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://line.me');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ],
    ]);

    $responseBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false) {
        return ['ok' => false, 'message' => "LINE Push 連線失敗：{$curlErr}"];
    }

    $decoded = json_decode($responseBody, true);
    if ($httpCode >= 200 && $httpCode < 300) {
        return [
            'ok' => true,
            'message' => "LINE Push 發送成功（對象：{$lineUserId}）。",
            'sent_text' => $content,
            'api_response' => $decoded ?? $responseBody,
        ];
    }

    $errMsg = $decoded['message'] ?? $responseBody;
    return [
        'ok' => false,
        'message' => "LINE Push 發送失敗（HTTP {$httpCode}）：{$errMsg}",
        'api_response' => $decoded ?? $responseBody,
    ];
}

// 處理 AJAX 測試請求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mode'])) {
    header('Content-Type: application/json; charset=UTF-8');

    $mode = (string) $_POST['mode']; // email | line | both
    $toEmail = (string) ($_POST['to_email'] ?? '');
    $fromEmail = (string) ($_POST['from_email'] ?? '');
    $replyTo = (string) ($_POST['reply_to'] ?? '');
    $subject = (string) ($_POST['subject'] ?? '');
    $message = (string) ($_POST['message'] ?? '');
    $lineId = (string) ($_POST['line_id'] ?? '');
    $stripHtml = ($_POST['strip_html'] ?? '1') === '1';
    $inputToken = trim((string) ($_POST['line_token'] ?? ''));
    $token = $inputToken !== '' ? $inputToken : DEFAULT_LINE_CHANNEL_ACCESS_TOKEN;

    $results = [];
    if ($mode === 'email' || $mode === 'both') {
        $results['email'] = sendTestEmail($toEmail, $fromEmail, $replyTo, $subject, $message);
    }
    if ($mode === 'line' || $mode === 'both') {
        $results['line'] = sendTestLinePush($lineId, $token, $subject, $message, $stripHtml);
    }

    if ($results === []) {
        echo json_encode(['ok' => false, 'message' => '未知的發送模式。'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $allOk = !in_array(false, array_column($results, 'ok'), true);
    echo json_encode(['ok' => $allOk, 'results' => $results], JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!doctype html>
<html lang="zh-Hant">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Email &amp; LINE Push 發送測試工具</title>
  <!-- <link href="https://jsdelivr.net" rel="stylesheet"> -->
</head>
<body class="bg-body-tertiary">
  <div class="container py-4">
    <div class="card shadow-sm border-0">
      <div class="card-header bg-white py-3">
        <h1 class="h5 mb-0 fw-bold">Email（PHP mail）與 LINE Push（官方帳號好友）測試頁</h1>
      </div>
      <div class="card-body">
        <form id="notifyTestForm" novalidate>
          <div class="row g-3">
            <div class="col-12 col-md-4">
              <label for="to_email" class="form-label">To Email（收件者）</label>
              <input type="email" class="form-control" id="to_email" name="to_email" placeholder="receiver@example.com">
            </div>
            <div class="col-12 col-md-4">
              <label for="from_email" class="form-label">From Email（寄件者）</label>
              <input type="email" class="form-control" id="from_email" name="from_email" placeholder="noreply@yourdomain.com">
            </div>
            <div class="col-12 col-md-4">
              <label for="reply_to" class="form-label">Reply-To（回覆信箱）</label>
              <input type="email" class="form-control" id="reply_to" name="reply_to" placeholder="service@yourdomain.com">
            </div>

            <div class="col-12 col-md-6">
              <label for="line_id" class="form-label">LINE User ID（官方帳號好友 ID）</label>
              <input type="text" class="form-control font-monospace" id="line_id" name="line_id" placeholder="Uxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx">
            </div>
            <div class="col-12 col-md-6">
              <label for="line_token" class="form-label">Channel Access Token（選填，留空則用後端預設值）</label>
              <input type="password" class="form-control font-monospace" id="line_token" name="line_token" placeholder="留空即使用 PHP 內的 DEFAULT_LINE_CHANNEL_ACCESS_TOKEN">
            </div>

            <div class="col-12">
              <label for="subject" class="form-label">Subject（主旨 / LINE 標題前綴）</label>
              <input type="text" class="form-control" id="subject" name="subject" value="系統通知測試">
            </div>

            <div class="col-12">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                <label for="message" class="form-label mb-0">Message（支援輸入 HTML 碼）</label>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input" type="checkbox" id="strip_html" name="strip_html" value="1" checked>
                  <label class="form-check-label small" for="strip_html">LINE Push 自動去除 HTML Tags（保留換行）</label>
                </div>
              </div>
              <textarea class="form-control font-monospace" id="message" name="message" rows="6"><p>您好，這是一封 <strong>HTML 測試訊息</strong>。</p>
<ul>
  <li>支援 Email HTML 格式呈現</li>
  <li>LINE Push 可自動去除標籤並保留換行</li>
</ul></textarea>
            </div>

            <div class="col-12">
              <div class="small text-body-secondary mb-1">LINE Push 純文字預覽：</div>
              <pre id="linePreview" class="bg-body-tertiary border rounded p-2 small mb-0 text-wrap"></pre>
            </div>
          </div>

          <hr class="my-4">

          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary js-send-btn" data-mode="email">僅測試 Email</button>
            <button type="button" class="btn btn-success js-send-btn" data-mode="line">僅測試 LINE Push</button>
            <button type="button" class="btn btn-dark js-send-btn" data-mode="both">同時測試 Email + LINE Push</button>
          </div>
        </form>

        <div id="resultArea" class="mt-4 d-none"></div>
      </div>
    </div>
  </div>
<!-- 
  <script src="https://jquery.com"></script>
  <script src="https://jsdelivr.net"></script>
-->
  <script>
    $(function () {
      function buildLinePreview() {
        const subject = $.trim($('#subject').val());
        const raw = $('#message').val();
        let body = raw;
        if ($('#strip_html').is(':checked')) {
          const formatted = raw
            .replace(/<\s*br\s*\/?>/gi, '\n')
            .replace(/<\/\s*(p|div|h[1-6]|tr|blockquote)\s*>/gi, '\n\n')
            .replace(/<\s*li[^>]*>/gi, '• ')
            .replace(/<\/\s*li\s*>/gi, '\n');
          body = $('<div>').html(formatted).text().replace(/\n{3,}/g, '\n\n').trim();
        }
        const full = subject ? `【${subject}】\n${body}` : body;
        $('#linePreview').text(full || '(無內容)');
      }

      function escapeHtml(str) {
        return $('<div>').text(String(str)).html();
      }

      $('#subject, #message, #strip_html').on('input change', buildLinePreview);
      buildLinePreview();

      $('.js-send-btn').on('click', function () {
        const mode = $(this).data('mode');
        const $btns = $('.js-send-btn');
        const $resultArea = $('#resultArea');

        $btns.prop('disabled', true);
        $resultArea
          .removeClass('d-none')
          .html('<div class="alert alert-secondary mb-0">發送中，請稍候...</div>');

        $.ajax({
          url: window.location.href,
          method: 'POST',
          dataType: 'json',
          data: {
            mode: mode,
            to_email: $('#to_email').val(),
            from_email: $('#from_email').val(),
            reply_to: $('#reply_to').val(),
            line_id: $('#line_id').val(),
            line_token: $('#line_token').val(),
            subject: $('#subject').val(),
            message: $('#message').val(),
            strip_html: $('#strip_html').is(':checked') ? '1' : '0'
          }
        }).done(function (res) {
          if (!res.results) {
            $resultArea.html(`<div class="alert alert-danger mb-0">${escapeHtml(res.message || '發送失敗')}</div>`);
            return;
          }
          const blocks = [];
          if (res.results.email) {
            const cls = res.results.email.ok ? 'alert-success' : 'alert-danger';
            blocks.push(`<div class="alert ${cls} mb-2"><strong>Email：</strong>${escapeHtml(res.results.email.message)}</div>`);
          }
          if (res.results.line) {
            const cls = res.results.line.ok ? 'alert-success' : 'alert-danger';
            blocks.push(`<div class="alert ${cls} mb-0"><strong>LINE Push：</strong>${escapeHtml(res.results.line.message)}</div>`);
          }
          $resultArea.html(blocks.join(''));
        }).fail(function (xhr) {
          $resultArea.html(`<div class="alert alert-danger mb-0">請求失敗（HTTP ${xhr.status}）：${escapeHtml(xhr.responseText || '伺服器無回應')}</div>`);
        }).always(function () {
          $btns.prop('disabled', false);
        });
      });
    });
  </script>
</body>
</html>
