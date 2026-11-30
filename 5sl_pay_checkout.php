<?php
require_once('5sladmin/includeFiles/cli.init.inc.php');
require_once('5sladmin/includeFiles/db.inc.php');
require_once('5sladmin/includeFiles/common.lib.php');
require_once('5sladmin/includeFiles/slp_api.inc.php');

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
$notifyUrl = $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/5sl_pay_notify.php?mode=webhook';

$ses = _fn_slp_create_session([
    'ord_no'     => $ordNo,
    'ord_total'  => $ord['ord_total'],
    'return_url' => $returnUrl,
    'notify_url' => $notifyUrl
]);

if (!$ses['ok']) {
    exit('金流連線建立失敗：' . htmlspecialchars($ses['msg']));
}

header('Location: ' . $ses['session_url']);
exit();
