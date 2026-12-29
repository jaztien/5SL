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
function _fn_slp_base_url(): string
{
    $isSandbox = function_exists('get_config_value')
        ? ((string)get_config_value('slp_test', 'value', '1') === '1')
        : true;
    $host = $isSandbox ? ('api-sandbox.' . 'shoplinepayments.com') : ('api.' . 'shoplinepayments.com');
    return 'https://' . $host;
}

/**
 * 建立 SHOPLINE Payments 託管結帳工作階段 (Create Payment Session)
 */
function _fn_slp_create_session(array $order): array
{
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
function _fn_slp_verify_webhook(string $rawBody, string $timestamp, string $signature): bool
{
    if (SLP_DRY_RUN) return true;
    if ($timestamp === '' || $signature === '' || SLP_SIGN_KEY === '') return false;
    $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, SLP_SIGN_KEY);
    return hash_equals($expected, $signature);
}

/**
 * 訂單付款成功統一入帳處理（具備冪等防重複入帳保護 + 自動派發 Zoom 連結與 LINE 通知）
 */
/**
 * 訂單付款成功統一入帳處理（依 inv_enable 開關決定是否開立電子發票 + 寫入財會傳票 + 站內信/Email）
 * 注意：此階段不註冊 Zoom 也不發 LINE 推播，留待後台管理者將訂單設為「完成」時統一執行
 */
function _fn_slp_mark_order_paid(string $ordNo, string $tradeNo = '', string $payMethod = 'Credit'): array
{
    $ord = DB->row("SELECT * FROM fsl_orders WHERE ord_no = ?", [$ordNo]);
    if (!$ord) {
        return ['ok' => false, 'msg' => "找不到訂單 {$ordNo}"];
    }
    if ((int)$ord['ord_status'] >= 2) {
        return ['ok' => true, 'msg' => '訂單先前已完成入帳'];
    }

    $ordId   = (int)$ord['ord_id'];
    $mbId    = (int)$ord['mb_id'];
    $paidAmt = (float)$ord['ord_total'];
    $nowStr  = date('Y-m-d H:i:s');

    // 檢查全站「是否啟用電子發票」總開關 (inv_enable)
    $isEInvoiceEnabled = function_exists('get_config_value')
        ? ((string)get_config_value('inv_enable', 'value', '1') === '1')
        : true;

    DB->beginTransaction();
    try {
        DB->query("UPDATE fsl_orders SET ord_status = 2, ord_paid_at = ? WHERE ord_id = ? AND ord_status = 1", [$nowStr, $ordId]);

        if ($isEInvoiceEnabled) {
            $invNo  = 'EF-' . mt_rand(10000000, 99999999);
            $randCd = str_pad((string)mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
            DB->query(
                "UPDATE fsl_invoices
                 SET inv_pay_gateway = 'SHOPLINE Payments', inv_pay_method = ?, inv_trade_no = ?,
                     inv_paid_at = ?, inv_issued_at = ?, inv_no = COALESCE(inv_no, ?),
                     inv_random_code = COALESCE(inv_random_code, ?), inv_status = 1
                 WHERE ord_id = ?",
                [$payMethod, ($tradeNo !== '' ? $tradeNo : null), $nowStr, $nowStr, $invNo, $randCd, $ordId]
            );
        } else {
            // 未啟用電子發票：略過發票開立作業，改採紙本發票或免開發票
            DB->query(
                "UPDATE fsl_invoices
                 SET inv_pay_gateway = 'SHOPLINE Payments', inv_pay_method = ?, inv_trade_no = ?,
                     inv_paid_at = ?, inv_status = 0
                 WHERE ord_id = ?",
                [$payMethod, ($tradeNo !== '' ? $tradeNo : null), $nowStr, $ordId]
            );
        }

        // 啟用該訂單底下的課程報名付款狀態並累計梯次人數（尚未註冊 Zoom，待後台核定完成後註冊）
        $enrolls = DB->query("SELECT enr_id, sess_id FROM fsl_course_enrolls WHERE ord_id = ? AND enr_pay_status = 0", [$ordId]) ?: [];
        foreach ($enrolls as $enr) {
            DB->query("UPDATE fsl_course_enrolls SET enr_pay_status = 1 WHERE enr_id = ?", [(int)$enr['enr_id']]);
            if (!empty($enr['sess_id'])) {
                DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [(int)$enr['sess_id']]);
            }
        }

        // 寫入財會收款傳票紀錄 (fsl_ledger)
        try {
            $ledNo = 'LDG-' . date('Ymd') . '-' . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            DB->insert('fsl_ledger', [
                'led_no'       => $ledNo,
                'led_date'     => date('Y-m-d'),
                'led_type'     => 1, // 1=收入
                'led_category' => '線上訂單收款',
                'ord_id'       => $ordId,
                'led_amount'   => $paidAmt,
                'led_memo'     => "SHOPLINE Payments 線上收款入帳（單號：{$ordNo}" . ($tradeNo !== '' ? "，交易序號：{$tradeNo}" : '') . "）",
                'led_status'   => 1
            ]);
        } catch (Throwable $e) {
            // 若財會傳票資料表欄位略有差異則記錄日誌不中斷主交易
            error_log('[_fn_slp_mark_order_paid] 財會傳票寫入略過：' . $e->getMessage());
        }

        DB->commit();
    } catch (Throwable $e) {
        DB->rollBack();
        return ['ok' => false, 'msg' => '入帳寫入失敗：' . $e->getMessage()];
    }

    // 發送站內信與同步電子郵件（不發 LINE 推播）
    $invNote = $isEInvoiceEnabled ? '電子發票已同步開立，' : '（本筆採紙本發票或免開立電子發票）';
    $title   = "【付款成功通知】訂單 {$ordNo} 已完成線上支付";
    $content = "親愛的 {{member_name}} 您好，您的訂單（{$ordNo}，實付金額 NT$ " . number_format($paidAmt) . "）已成功完成線上支付！{$invNote}\n"
        . "顧問團隊將於核定完成後為您開通課程專屬教室連結並另行通知，您亦可隨時至「會員中心 ＞ 我的訂購」檢視最新進度。";

    if ($mbId > 0) {
        if (!function_exists('_fn_send_member_noti')) {
            require_once __DIR__ . '/common.lib.php';
        }
        if (function_exists('_fn_send_member_noti')) {
            _fn_send_member_noti(
                $mbId,
                $title,
                $content,
                [
                    'category' => 2, // 1-system, 2-order, 3-support, 4-promo
                    'cta_text' => '前往會員中心查看訂單',
                    'cta_url'  => 'https://www.5seasonlife.com/member/orders'
                ]
            );
        }
    }

    return ['ok' => true, 'msg' => "訂單 {$ordNo} 已成功完成付款入帳！"];
}


/**
 * 處理線上支付失敗或取消通知（發送站內信 + 同步電子郵件，訂單維持待付款狀態）
 */
function _fn_slp_notify_payment_abort(string $ordNo, string $mode = 'cancel', string $failReason = ''): void
{
    $ord = DB->row("SELECT ord_id, mb_id, ord_no, ord_status FROM fsl_orders WHERE ord_no = ?", [$ordNo]);
    if (!$ord || (int)$ord['ord_status'] !== 1) return;

    $ordId   = (int)$ord['ord_id'];
    $mbId    = (int)$ord['mb_id'];
    $itemCnt = (int)DB->single("SELECT COALESCE(SUM(ordi_qty), 1) FROM fsl_order_items WHERE ord_id = ?", [$ordId]);

    if ($mode === 'fail') {
        $reasonTxt = ($failReason !== '') ? $failReason : '金流授權未通過或連線逾時';
        $title     = "【線上支付失敗通知】訂單 {$ordNo}";
        $content   = "親愛的 {{member_name}} 您好，您的訂單（{$ordNo}）線上支付失敗，原因為：{$reasonTxt}。\n"
            . "您的訂單目前仍保留為「待付款」狀態，請至「會員中心 ＞ 我的訂購」重新點擊線上付款即可完成訂購。";
        $ctaText   = '立即前往重新付款';
    } else {
        $title     = "【訂單等待付款通知】訂單 {$ordNo}";
        $content   = "親愛的 {{member_name}} 您好，您有 {$itemCnt} 筆課程或商品已完成預約或訂購（訂單編號：{$ordNo}），目前正在等待付款中，請至「會員中心 ＞ 我的訂購」完成線上付款！";
        $ctaText   = '立即前往完成付款';
    }

    if ($mbId > 0) {
        if (!function_exists('_fn_send_member_noti')) {
            require_once __DIR__ . '/common.lib.php';
        }
        if (function_exists('_fn_send_member_noti')) {
            _fn_send_member_noti(
                $mbId,
                $title,
                $content,
                [
                    'category' => 2, // 1-system, 2-order, 3-support, 4-promo
                    'cta_text' => $ctaText,
                    'cta_url'  => 'https://www.5seasonlife.com/member/orders'
                ]
            );
        }
    }
}
