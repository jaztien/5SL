<?php
require_once(__DIR__ . '/5sladmin/includeFiles/cli.init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/slp_api.inc.php');

$mbId  = (int)($_SESSION['mbID'] ?? 0);
$ordNo = trim((string)($_GET['ord_no'] ?? ''));

if ($mbId <= 0 || $ordNo === '') {
    header('Location: member/orders');
    exit();
}

$ord = DB->row("SELECT * FROM fsl_orders WHERE ord_no = ? AND mb_id = ?", [$ordNo, $mbId]);
if (!$ord) {
    exit('找不到該筆訂單資料！');
}
if ((int)$ord['ord_status'] >= 2) {
    header('Location: member/orders?paid=1');
    exit();
}

$scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$baseDir   = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$returnUrl = $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/5sl_pay_notify.php?mode=return&ord_no=' . rawurlencode($ordNo);
$cancelUrl = $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/5sl_pay_notify.php?mode=cancel&ord_no=' . rawurlencode($ordNo);
$notifyUrl = $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/5sl_pay_notify.php?mode=webhook';

// 若尚未填入正式金鑰 (SLP_DRY_RUN)，顯示三合一模擬收銀台供完整測試成功、失敗與取消分支
if (SLP_DRY_RUN) {
    $current_page = 'myOrders';
    include_once '5sl_include_header.php';
    ?>
    <div class="container py-5 my-5" style="max-width: 560px;">
        <div class="card border-0 shadow-lg rounded-4 p-4 p-md-5 bg-dark text-white border border-warning border-opacity-50 text-center">
            <span class="badge bg-warning text-dark fw-bold mx-auto mb-3 px-3 py-1">SHOPLINE Payments 模擬收銀台</span>
            <h4 class="fw-bold text-white mb-2">訂單線上支付測試</h4>
            <p class="text-white-50 small mb-4">
                訂單編號：<strong class="text-white font-monospace"><?php echo htmlspecialchars($ordNo); ?></strong><br>
                應付總額：<strong class="text-warning fs-4">NT$ <?php echo number_format((float)$ord['ord_total']); ?></strong>
            </p>
            <div class="d-grid gap-2">
                <a href="5sl_pay_notify.php?mode=return&mock_pay=1&ord_no=<?php echo rawurlencode($ordNo); ?>" class="btn btn-success fw-bold py-2">
                    <i class="bi bi-check-circle-fill me-1"></i>1. 模擬「成功支付」並開立發票
                </a>
                <a href="5sl_pay_notify.php?mode=fail&reason=<?php echo rawurlencode('信用卡發卡銀行授權拒絕 (模擬測試)'); ?>&ord_no=<?php echo rawurlencode($ordNo); ?>" class="btn btn-outline-danger fw-bold py-2">
                    <i class="bi bi-x-octagon-fill me-1"></i>2. 模擬「支付失敗」並發送失敗通知
                </a>
                <a href="<?php echo htmlspecialchars($cancelUrl); ?>" class="btn btn-outline-secondary text-white-50 py-2">
                    <i class="bi bi-arrow-left-circle me-1"></i>3. 取消支付（返回我的訂購並保留待付款）
                </a>
            </div>
        </div>
    </div>
    <?php
    include_once '5sl_include_footer.php';
    exit();
}

// 正式／沙盒 API 模式：建立 SHOPLINE Payments 結帳 Session 並跳轉
$ses = _fn_slp_create_session([
    'ord_no'     => $ordNo,
    'ord_total'  => $ord['ord_total'],
    'return_url' => $returnUrl,
    'cancel_url' => $cancelUrl,
    'notify_url' => $notifyUrl
]);

if (!$ses['ok']) {
    _fn_slp_notify_payment_abort($ordNo, 'fail', $ses['msg'] ?? '無法建立金流結帳工作階段');
    header('Location: member/orders?pay_msg=fail');
    exit();
}

header('Location: ' . $ses['session_url']);
exit();
