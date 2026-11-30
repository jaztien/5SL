<?php
// =========================================================================
// SHOPLINE Payments (SLP) 線上金流 API 整合函式庫（自動對接 secrets.inc.php）
// =========================================================================
@require_once(__DIR__ . '/secrets.inc.php');

if (!defined('SLP_MERCHANT_ID')) define('SLP_MERCHANT_ID', '');
if (!defined('SLP_API_KEY'))     define('SLP_API_KEY', '');
if (!defined('SLP_CLIENT_KEY'))  define('SLP_CLIENT_KEY', '');
if (!defined('SLP_SIGN_KEY'))    define('SLP_SIGN_KEY', '');

if (!defined('SLP_DRY_RUN')) {
    $hasSlpCreds = (trim(SLP_MERCHANT_ID) !== '' && trim(SLP_API_KEY) !== '' && trim(SLP_SIGN_KEY) !== '');
    define('SLP_DRY_RUN', !$hasSlpCreds);
}

/** 取得 SLP API 基礎網址（依後台 slp_test 開關切換沙盒或正式環境） */
function _fn_slp_base_url(): string {
    $isSandbox = function_exists('get_config_value')
        ? ((string)get_config_value('slp_test', 'value', '1') === '1')
        : true;
    $host = $isSandbox ? ('api-sandbox.' . 'shoplinepayments.com') : ('api.' . 'shoplinepayments.com');
    return 'https://' . $host;
}

/**
 * 建立 SHOPLINE Payments 託管結帳工作階段 (Create Payment Session)
 */
function _fn_slp_create_session(array $order): array {
    $ordNo     = trim((string)($order['ord_no'] ?? ''));
    $amountTwd = (int)round((float)($order['ord_total'] ?? 0));
    $returnUrl = trim((string)($order['return_url'] ?? ''));
    $notifyUrl = trim((string)($order['notify_url'] ?? ''));

    if ($ordNo === '' || $amountTwd <= 0) {
        return ['ok' => false, 'msg' => '無效的訂單編號或付款金額'];
    }

    // 尚未填入正式金鑰時，自動回傳本地模擬付款頁網址供測試全流程
    if (SLP_DRY_RUN) {
        return [
            'ok'          => true,
            'dry_run'     => true,
            'session_id'  => 'MOCK_SES_' . bin2hex(random_bytes(6)),
            'session_url' => $returnUrl . (strpos($returnUrl, '?') !== false ? '&' : '?') . 'mock_pay=1&ord_no=' . rawurlencode($ordNo)
        ];
    }

    $payload = json_encode([
        'referenceOrderId' => $ordNo,
        'amount'           => [
            'currency' => 'TWD',
            'value'    => $amountTwd * 100
        ],
        'returnUrl'        => $returnUrl,
        'webhookUrl'       => $notifyUrl,
        'language'         => 'zh-TW',
        'order'            => [
            'products' => [
                [
                    'name'     => "人生第五季線上訂單 {$ordNo}",
                    'quantity' => 1,
                    'amount'   => ['currency' => 'TWD', 'value' => $amountTwd * 100]
                ]
            ]
        ]
    ], JSON_UNESCAPED_UNICODE);

    $apiUrl = _fn_slp_base_url() . '/api/v1/trade/sessions/create';
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'apiKey: ' . SLP_API_KEY,
            'merchantId: ' . SLP_MERCHANT_ID,
            'requestId: ' . bin2hex(random_bytes(12))
        ],
        CURLOPT_POSTFIELDS     => $payload
    ]);
    $resp     = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = json_decode((string)$resp, true) ?: [];
    if (($httpCode === 200 || $httpCode === 201) && !empty($res['sessionUrl'])) {
        return [
            'ok'          => true,
            'dry_run'     => false,
            'session_id'  => (string)($res['sessionId'] ?? ''),
            'session_url' => (string)$res['sessionUrl']
        ];
    }

    $errMsg = $res['message'] ?? $res['msg'] ?? "HTTP {$httpCode}";
    return ['ok' => false, 'msg' => "建立 SHOPLINE Payments 結帳工作階段失敗：{$errMsg}"];
}

/** 驗證 SHOPLINE Payments Webhook HMAC-SHA256 簽章 */
function _fn_slp_verify_webhook(string $rawBody, string $timestamp, string $signature): bool {
    if (SLP_DRY_RUN) return true;
    if ($timestamp === '' || $signature === '' || SLP_SIGN_KEY === '') return false;
    $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, SLP_SIGN_KEY);
    return hash_equals($expected, $signature);
}

/**
 * 訂單付款成功統一入帳處理（具備冪等防重複入帳保護 + 自動派發 Zoom 連結與 LINE 通知）
 */
function _fn_slp_mark_order_paid(string $ordNo, string $tradeNo = '', string $payMethod = 'Credit'): array {
    $ord = DB->row("SELECT * FROM fsl_orders WHERE ord_no = ?", [$ordNo]);
    if (!$ord) {
        return ['ok' => false, 'msg' => "找不到訂單 {$ordNo}"];
    }
    // 若已付款完成則直接回傳成功，防止 Webhook 重複推播造成重複加名額
    if ((int)$ord['ord_status'] >= 2) {
        return ['ok' => true, 'msg' => '訂單先前已完成入帳'];
    }

    $ordId  = (int)$ord['ord_id'];
    $mbId   = (int)$ord['mb_id'];
    $nowStr = date('Y-m-d H:i:s');

    DB->beginTransaction();
    try {
        DB->query("UPDATE fsl_orders SET ord_status = 2, ord_paid_at = ? WHERE ord_id = ? AND ord_status = 1", [$nowStr, $ordId]);
        DB->query(
            "UPDATE fsl_invoices SET inv_pay_gateway = 'SHOPLINE Payments', inv_pay_method = ?, inv_trade_no = ?, inv_paid_at = ?, inv_status = 1 WHERE ord_id = ?",
            [$payMethod, ($tradeNo !== '' ? $tradeNo : null), $nowStr, $ordId]
        );

        // 啟用該訂單底下的課程報名紀錄並累計梯次人數
        $enrolls = DB->query("SELECT enr_id, sess_id FROM fsl_course_enrolls WHERE ord_id = ? AND enr_pay_status = 0", [$ordId]) ?: [];
        foreach ($enrolls as $enr) {
            DB->query("UPDATE fsl_course_enrolls SET enr_pay_status = 1 WHERE enr_id = ?", [(int)$enr['enr_id']]);
            if (!empty($enr['sess_id'])) {
                DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [(int)$enr['sess_id']]);
            }
        }
        DB->commit();
    } catch (Throwable $e) {
        DB->rollBack();
        return ['ok' => false, 'msg' => '入帳寫入失敗：' . $e->getMessage()];
    }

    // 交易提交後，非同步為已報名課程註冊專屬 Zoom 會議室連結並發送 LINE 推播
    foreach ($enrolls as $enr) {
        if (function_exists('_fn_enroll_register_zoom')) {
            _fn_enroll_register_zoom((int)$enr['enr_id'], true);
        }
    }
    if (function_exists('_fn_send_line_push')) {
        _fn_send_line_push($mbId, "【付款成功通知】您的訂單（{$ordNo}）已透過 SHOPLINE Payments 完成付款！\n可隨時登入「會員中心 ＞ 我的訂購／課程與服務」查看明細。");
    }

    return ['ok' => true, 'msg' => "訂單 {$ordNo} 已成功完成付款入帳！"];
}
