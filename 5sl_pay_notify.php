<?php
require_once(__DIR__ . '/5sladmin/includeFiles/cli.init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/slp_api.inc.php');

$mode  = trim((string)($_GET['mode'] ?? 'return'));
$ordNo = trim((string)($_GET['ord_no'] ?? ''));

// =========================================================================
// 分支 A：SHOPLINE Payments 伺服器背景 Webhook 通知 (POST JSON)
// =========================================================================
if ($mode === 'webhook') {
    $rawBody   = (string)file_get_contents('php://input');
    $timestamp = $_SERVER['HTTP_X_SLP_TIMESTAMP'] ?? '';
    $signature = $_SERVER['HTTP_X_SLP_SIGNATURE'] ?? '';

    if (!_fn_slp_verify_webhook($rawBody, $timestamp, $signature)) {
        http_response_code(401);
        exit('Invalid Signature');
    }

    $payload   = json_decode($rawBody, true) ?: [];
    $eventType = $payload['type'] ?? '';
    $dataObj   = $payload['data'] ?? [];
    $wOrdNo    = trim((string)($dataObj['referenceOrderId'] ?? ''));
    $tradeNo   = trim((string)($dataObj['paymentOrderId'] ?? $dataObj['id'] ?? ''));
    $payMethod = trim((string)($dataObj['paymentMethod'] ?? 'Credit'));

    if ($eventType === 'trade.succeeded' && $wOrdNo !== '') {
        _fn_slp_mark_order_paid($wOrdNo, $tradeNo, $payMethod);
    } elseif ($eventType === 'trade.failed' && $wOrdNo !== '') {
        $failReason = trim((string)($dataObj['failReason'] ?? $dataObj['errorMessage'] ?? '金流授權失敗'));
        _fn_slp_notify_payment_abort($wOrdNo, 'fail', $failReason);
    }

    http_response_code(200);
    echo json_encode(['received' => true]);
    exit();
}

// =========================================================================
// 分支 B：會員在支付頁選擇「取消支付」-> 發送待付款站內信 + Email 並跳轉我的訂購
// =========================================================================
if ($mode === 'cancel') {
    if ($ordNo !== '') {
        _fn_slp_notify_payment_abort($ordNo, 'cancel');
    }
    header('Location: member/orders?pay_msg=cancel&ord_no=' . rawurlencode($ordNo));
    exit();
}

// =========================================================================
// 分支 C：線上支付失敗導回 -> 發送支付失敗站內信 + Email 並跳轉我的訂購
// =========================================================================
if ($mode === 'fail') {
    $reason = trim((string)($_GET['reason'] ?? '金流授權未通過或連線中斷'));
    if ($ordNo !== '') {
        _fn_slp_notify_payment_abort($ordNo, 'fail', $reason);
    }
    header('Location: member/orders?pay_msg=fail&ord_no=' . rawurlencode($ordNo));
    exit();
}

// =========================================================================
// 分支 D：支付成功導回（支援 SLP_DRY_RUN 模擬入帳）
// =========================================================================
$mockPay = ((int)($_GET['mock_pay'] ?? 0) === 1);
if ($mockPay && SLP_DRY_RUN && $ordNo !== '') {
    _fn_slp_mark_order_paid($ordNo, 'MOCK_TXN_' . date('YmdHis'), 'Credit_Mock');
}

$ord    = ($ordNo !== '') ? DB->row("SELECT * FROM fsl_orders WHERE ord_no = ?", [$ordNo]) : null;
$isPaid = ($ord && (int)$ord['ord_status'] >= 2);

$current_page = 'myOrders'; // 宣告為內頁身分，隱藏首頁全螢幕大焦點圖
include_once '5sl_include_header.php';
?>
<style>
    body {
        background-image: url("imageFiles/mainBG-3.jpg");
        background-attachment: fixed;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }
</style>
<div class="container py-5 my-5" style="max-width: 560px;">
    <div class="card border-0 shadow-lg rounded-4 p-4 p-md-5 text-center bg-dark text-white border border-warning border-opacity-50">
        <?php if ($isPaid): ?>
            <div class="text-success display-3 mb-3"><i class="bi bi-check-circle-fill"></i></div>
            <h4 class="fw-bold text-warning mb-2">線上付款已成功完成！</h4>
            <p class="text-white-50 small mb-4">
                訂單編號：<strong class="text-white font-monospace"><?php echo htmlspecialchars($ordNo); ?></strong><br>
                實付金額：<strong class="text-warning">NT$ <?php echo number_format((float)$ord['ord_total']); ?></strong><br>
                付款成功通知信已寄送至您的信箱與會員訊息中心。
            </p>
        <?php else: ?>
            <div class="text-warning display-3 mb-3"><i class="bi bi-hourglass-split"></i></div>
            <h4 class="fw-bold text-white mb-2">付款結果確認中</h4>
            <p class="text-white-50 small mb-4">
                訂單編號：<strong class="text-white font-monospace"><?php echo htmlspecialchars($ordNo); ?></strong><br>
                若您剛完成刷卡或轉帳，系統將於收到金流通知後自動更新為已付款。
            </p>
        <?php endif; ?>
        <div class="d-flex justify-content-center gap-2">
            <a href="member/orders" class="btn btn-warning text-dark fw-bold px-4">查看我的訂購紀錄</a>
            <a href="member/products" class="btn btn-outline-light px-4">前往課程與服務</a>
        </div>
    </div>
</div>
<?php include_once '5sl_include_footer.php'; ?>
