<?php
// 宣告當前頁面身分為 myOrders（我的訂購）
$current_page = 'myOrders';

// 引入共用頁首
include_once '5sl_include_header.php';

$mb_id = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);

// 1. 查詢會員所有訂單主檔 + 關聯線上支付與電子發票紀錄 (fsl_orders + fsl_invoices)
$sql_orders = "
    SELECT o.*,
           i.inv_id, i.inv_pay_gateway, i.inv_pay_method, i.inv_trade_no, i.inv_card_last4,
           i.inv_paid_amount, i.inv_paid_at, i.inv_no, i.inv_random_code, i.inv_type,
           i.inv_tax_id, i.inv_company_title, i.inv_carrier_type, i.inv_carrier_code, i.inv_status
    FROM fsl_orders o
    LEFT JOIN fsl_invoices i ON o.ord_id = i.ord_id
    WHERE o.mb_id = ?
    ORDER BY o.ord_created DESC
";
$order_list = ($mb_id > 0) ? DB->query($sql_orders, [$mb_id]) : [];
if (!is_array($order_list)) $order_list = [];

// 2. 預先批次撈取這些訂單底下的所有課程/商品明細 (fsl_order_items)，避免 N+1 查詢
$items_by_order = [];
if (!empty($order_list)) {
    $ord_ids = array_column($order_list, 'ord_id');
    $placeholders = implode(',', array_fill(0, count($ord_ids), '?'));
    $all_items = DB->query("SELECT * FROM fsl_order_items WHERE ord_id IN ($placeholders) ORDER BY ordi_id ASC", $ord_ids);
    if (is_array($all_items)) {
        foreach ($all_items as $it) {
            $items_by_order[(int)$it['ord_id']][] = $it;
        }
    }
}

// 3. 查詢會員所有退費與售後申請紀錄 (fsl_refunds + 關聯訂單編號與發票號碼)
$sql_refunds = "
    SELECT r.*, o.ord_no, i.inv_no
    FROM fsl_refunds r
    INNER JOIN fsl_orders o ON r.ord_id = o.ord_id
    LEFT JOIN fsl_invoices i ON r.inv_id = i.inv_id
    WHERE r.mb_id = ?
    ORDER BY r.ref_created DESC
";
$refund_list = ($mb_id > 0) ? DB->query($sql_refunds, [$mb_id]) : [];
if (!is_array($refund_list)) $refund_list = [];

// 計算進行中退費案件數量
$active_rma_count = 0;
foreach ($refund_list as $rf) {
    if (in_array((int)$rf['ref_status'], [1, 2], true)) $active_rma_count++;
}

// 訂單狀態對照表（對齊 fsl_orders.ord_status）
$ord_status_map = [
    1 => ['code' => 'pending',    'label' => '待付款',       'badge' => 'bg-danger',            'icon' => 'bi-credit-card'],
    2 => ['code' => 'processing', 'label' => '已付款處理中', 'badge' => 'bg-warning text-dark', 'icon' => 'bi-gear-wide-connected'],
    3 => ['code' => 'shipped',    'label' => '實體已出貨',   'badge' => 'bg-primary',           'icon' => 'bi-truck'],
    4 => ['code' => 'completed',  'label' => '已完成',       'badge' => 'bg-success',           'icon' => 'bi-check-circle-fill'],
    5 => ['code' => 'refunding',  'label' => '退費申請中',   'badge' => 'bg-info text-dark',    'icon' => 'bi-arrow-return-left'],
    6 => ['code' => 'refunded',   'label' => '已退費',       'badge' => 'bg-secondary',         'icon' => 'bi-arrow-counterclockwise'],
    9 => ['code' => 'cancelled',  'label' => '已取消',       'badge' => 'bg-secondary',         'icon' => 'bi-x-circle'],
];

?>

<div class="container my-5 py-4">
    <div class="row g-4 mt-2">

        <!-- 左側：會員中心共用子導航列 -->
        <div class="col-md-4 col-lg-3">
            <?php include_once '5sl_include_subnavi.php'; ?>
        </div>

        <!-- 右側：我的訂購核心工作視窗（保留外層半透明底卡與頂部標題說明） -->
        <div class="col-md-8 col-lg-9">
            <div class="card border-0 shadow-sm p-4 p-md-5 bg-white bg-opacity-75 rounded-3 h-100" style="min-height: 600px;">
                <div class="card-body p-0">

                    <!-- 頁面主標題與說明（完整保留） -->
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center border-bottom pb-3 mb-4">
                        <div>
                            <h3 class="fw-bold text-dark mb-1">
                                <i class="bi bi-receipt-cutoff me-2 text-warning"></i>我的訂購 (Order History)
                            </h3>
                            <p class="text-muted small mb-0">查詢您的課程報名、顧問預約與實體/數位商品訂購明細，並線上辦理售後申請。</p>
                        </div>
                        <div class="mt-3 mt-md-0">
                            <span class="badge bg-dark text-white px-3 py-2">
                                <i class="bi bi-bag-check me-1 text-warning"></i>累計訂單：<?php echo count($order_list); ?> 筆
                            </span>
                        </div>
                    </div>

                    <!-- 操作結果即時提示區 -->
                    <div id="ordersAlertBox" class="alert d-none align-items-center mb-4" role="alert">
                        <i id="ordersAlertIcon" class="bi me-2 fs-5"></i>
                        <div id="ordersAlertMsg" class="small fw-bold"></div>
                    </div>
                    <?php if (!empty($_GET['pay_msg'])): ?>
                        <div class="alert <?php echo ($_GET['pay_msg'] === 'fail') ? 'alert-danger' : 'alert-warning'; ?> d-flex align-items-center mb-4">
                            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                            <div class="small fw-bold">
                                <?php if ($_GET['pay_msg'] === 'fail'): ?>
                                    訂單（<?php echo htmlspecialchars($_GET['ord_no'] ?? ''); ?>）線上支付未成功，可隨時點擊下方「立即前往線上付款」重新結帳。
                                <?php else: ?>
                                    已取消本次線上付款，訂單（<?php echo htmlspecialchars($_GET['ord_no'] ?? ''); ?>）保留為「待付款」狀態。
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- ============================================================
                         內層區塊 1：主分頁切換獨立控制卡
                         ============================================================ -->
                    <div class="p-3 rounded-4 bg-white border-2 border-dark-subtle shadow-sm mb-4">
                        <ul class="nav nav-pills gap-2" id="ordersTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active fw-bold px-4" id="history-tab" data-bs-toggle="pill" data-bs-target="#history-pane" type="button" role="tab">
                                    <i class="bi bi-list-ul me-1"></i>歷史訂購查詢
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link fw-bold px-4" id="rma-tab" data-bs-toggle="pill" data-bs-target="#rma-pane" type="button" role="tab">
                                    <i class="bi bi-arrow-return-left me-1"></i>退換貨與售後 (<span id="rmaCountBadge"><?php echo count($refund_list); ?></span>)
                                </button>
                            </li>
                        </ul>
                    </div>

                    <!-- 分頁內容主體 -->
                    <div class="tab-content" id="ordersTabContent">

                        <!-- ============================================================
                             內層區塊 2：歷史訂購查詢
                             ============================================================ -->
                        <div class="tab-pane fade show active" id="history-pane" role="tabpanel" tabindex="0">

                            <!-- 狀態快速篩選與關鍵字搜尋獨立卡 -->
                            <div class="p-3 bg-white border-2 border-dark-subtle rounded-4 shadow-sm mb-4">
                                <div class="row g-2 align-items-center">
                                    <div class="col-lg-8">
                                        <div class="d-flex flex-wrap gap-1" id="orderStatusFilter">
                                            <button type="button" class="btn btn-sm btn-dark active" data-status="all">全部</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="pending">待付款</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="processing">處理中</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="shipped">已出貨</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="completed">已完成</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="refunding">退費中</button>
                                        </div>
                                    </div>
                                    <div class="col-lg-4">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" id="inputOrderSearch" placeholder="搜尋單號或品項...">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 歷史訂單列表（每筆獨立強邊界白底卡片） -->
                            <div class="d-flex flex-column gap-3" id="orderCardsContainer">
                                <?php if (empty($order_list)): ?>
                                    <div class="text-center py-5 bg-white rounded-4 border-2 border-dark-subtle">
                                        <i class="bi bi-bag-x fs-1 text-muted mb-2 d-block"></i>
                                        <div class="fw-bold text-muted small">尚無訂購紀錄</div>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($order_list as $ord):
                                        $oid       = (int)$ord['ord_id'];
                                        $st_num    = (int)$ord['ord_status'];
                                        $st_info   = $ord_status_map[$st_num] ?? $ord_status_map[1];
                                        $items     = $items_by_order[$oid] ?? [];
                                        $currency  = htmlspecialchars($ord['ord_currency'] ?: 'TWD');
                                        $total_fmt = $currency . '$ ' . number_format((float)$ord['ord_total'], ($currency === 'USD' ? 2 : 0));

                                        $titles_arr = array_column($items, 'ordi_title');
                                        $main_title = !empty($titles_arr) ? (string)$titles_arr[0] : '人生第五季訂購方案';
                                        if (count($titles_arr) > 1) {
                                            $main_title .= ' 等共 ' . count($titles_arr) . ' 項';
                                        }

                                        $search_str = $ord['ord_no'] . ' ' . implode(' ', $titles_arr);

                                        $pay_text = !empty($ord['inv_pay_gateway']) ? $ord['inv_pay_gateway'] : '線上金流';
                                        if (!empty($ord['inv_card_last4'])) {
                                            $pay_text .= ' (*' . htmlspecialchars($ord['inv_card_last4']) . ')';
                                        }
                                        if (!empty($ord['inv_no'])) {
                                            $inv_text = htmlspecialchars($ord['inv_no']);
                                            if ((int)$ord['inv_type'] === 2 && !empty($ord['inv_tax_id'])) {
                                                $inv_text .= ' (統編 ' . htmlspecialchars($ord['inv_tax_id']) . ')';
                                            }
                                        } else {
                                            $inv_text = ($st_num === 1) ? '待付款開立' : '處理中';
                                        }

                                        $items_summary = [];
                                        foreach ($items as $it) {
                                            $tag = ((int)$it['ordi_type'] === 1) ? '[課程]' : '[商品]';
                                            $items_summary[] = "{$tag} {$it['ordi_title']} × {$it['ordi_qty']}";
                                        }
                                        $note_detail = !empty($ord['ord_note']) ? $ord['ord_note'] : '正常處理中';
                                        if (!empty($ord['ord_shipping_no'])) {
                                            $note_detail .= ' ｜ 物流單號：' . $ord['ord_shipping_no'];
                                        }
                                    ?>
                                        <div class="border-2 <?php echo ($st_num === 1) ? 'border-danger' : 'border-dark-subtle'; ?> border rounded-4 p-3 p-md-4 bg-white shadow-sm order-card-item"
                                            data-status="<?php echo $st_info['code']; ?>"
                                            data-search="<?php echo htmlspecialchars($search_str, ENT_QUOTES, 'UTF-8'); ?>">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-2 mb-3 gap-2">
                                                <div class="small">
                                                    <strong class="text-dark font-monospace"><?php echo htmlspecialchars($ord['ord_no']); ?></strong>
                                                    <span class="text-muted ms-2"><?php echo date('Y-m-d H:i', strtotime($ord['ord_created'])); ?></span>
                                                </div>
                                                <span class="badge <?php echo $st_info['badge']; ?> px-3 py-1">
                                                    <i class="bi <?php echo $st_info['icon']; ?> me-1"></i><?php echo $st_info['label']; ?>
                                                </span>
                                            </div>

                                            <div class="row align-items-center g-3">
                                                <div class="col-md-7">
                                                    <div class="d-flex flex-wrap gap-1 mb-1">
                                                        <?php foreach ($items as $it): ?>
                                                            <?php if ((int)$it['ordi_type'] === 1): ?>
                                                                <span class="badge bg-warning-subtle text-dark border border-warning">課程</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-primary-subtle text-primary">商品</span>
                                                            <?php endif; ?>
                                                        <?php endforeach; ?>
                                                        <?php if ((int)$ord['ord_pts_used'] > 0): ?>
                                                            <span class="badge bg-success-subtle text-success">折 <?php echo number_format((int)$ord['ord_pts_used']); ?> PTS</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <h6 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($main_title); ?></h6>
                                                    <div class="text-muted small">
                                                        <?php echo $pay_text; ?> ｜ 發票：<strong><?php echo $inv_text; ?></strong>
                                                        <?php if (!empty($ord['ord_shipping_no'])): ?>
                                                            ｜ 物流：<code><?php echo htmlspecialchars($ord['ord_shipping_no']); ?></code>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <div class="col-md-5 text-md-end">
                                                    <div class="fs-5 fw-bold text-dark mb-2"><?php echo $total_fmt; ?></div>
                                                    <div class="d-flex flex-wrap gap-2 justify-content-md-end">
                                                        <?php if ($st_num === 1): ?>
                                                            <a href="5sl_pay_checkout.php?ord_no=<?php echo rawurlencode($ord['ord_no']); ?>"
                                                                class="btn btn-danger btn-sm fw-bold">
                                                                <i class="bi bi-credit-card me-1"></i>立即付款
                                                            </a>
                                                        <?php endif; ?>
                                                        <button type="button"
                                                            class="btn btn-outline-dark btn-sm btn-view-order"
                                                            data-id="<?php echo htmlspecialchars($ord['ord_no']); ?>"
                                                            data-title="<?php echo htmlspecialchars(implode(' ＋ ', $items_summary), ENT_QUOTES, 'UTF-8'); ?>"
                                                            data-amount="<?php echo $total_fmt; ?>"
                                                            data-status="<?php echo $st_info['label']; ?>"
                                                            data-invoice="<?php echo htmlspecialchars($inv_text, ENT_QUOTES, 'UTF-8'); ?>"
                                                            data-note="<?php echo htmlspecialchars($note_detail, ENT_QUOTES, 'UTF-8'); ?>">
                                                            明細
                                                        </button>
                                                        <?php if (in_array($st_num, [2, 3, 4], true)): ?>
                                                            <button type="button"
                                                                class="btn btn-outline-danger btn-sm btn-open-rma"
                                                                data-id="<?php echo htmlspecialchars($ord['ord_no']); ?>"
                                                                data-title="<?php echo htmlspecialchars($main_title, ENT_QUOTES, 'UTF-8'); ?>">
                                                                退換貨
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <div id="noOrderFoundAlert" class="text-center py-4 bg-white rounded-4 border-2 border-dark-subtle d-none">
                                <div class="fw-bold text-muted small">無符合條件的訂單紀錄</div>
                            </div>

                        </div> <!-- 結束區塊 2：history-pane -->

                        <!-- ============================================================
                             內層區塊 3：退換商品與售後申請
                             ============================================================ -->
                        <div class="tab-pane fade" id="rma-pane" role="tabpanel" tabindex="0">

                            <div class="d-flex flex-wrap justify-content-between align-items-center p-3 bg-white border-2 border-warning rounded-4 shadow-sm mb-4 gap-2">
                                <div class="fw-bold text-dark small">
                                    <i class="bi bi-shield-check text-warning me-1"></i>7 日鑑賞期退換貨 / 課程退費申請
                                </div>
                                <button type="button" class="btn btn-dark text-warning fw-bold btn-sm px-3 btn-open-rma" data-id="" data-title="">
                                    <i class="bi bi-plus-circle me-1"></i>填寫申請單
                                </button>
                            </div>

                            <div class="d-flex flex-column gap-3" id="rmaCasesContainer">
                                <?php if (empty($refund_list)): ?>
                                    <div class="text-center py-4 bg-white rounded-4 border-2 border-dark-subtle text-muted small" id="emptyRmaHint">
                                        尚無退換貨或退款紀錄
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($refund_list as $rf):
                                        $r_status = (int)$rf['ref_status'];
                                        $type_names = [1 => '全額退費', 2 => '部分退費', 3 => '瑕疵換貨'];
                                        $r_type_label = $type_names[(int)$rf['ref_type']] ?? '售後申請';

                                        if ($r_status === 1) {
                                            $r_badge = '<span class="badge bg-warning text-dark px-3 py-1">審核中</span>';
                                        } elseif ($r_status === 2) {
                                            $r_badge = '<span class="badge bg-primary px-3 py-1">核准作業中</span>';
                                        } elseif ($r_status === 3) {
                                            $r_badge = '<span class="badge bg-success px-3 py-1">已退款結案</span>';
                                        } else {
                                            $r_badge = '<span class="badge bg-secondary px-3 py-1">已駁回</span>';
                                        }
                                    ?>
                                        <div class="border-2 <?php echo in_array($r_status, [1, 2], true) ? 'border-warning' : 'border-dark-subtle'; ?> border rounded-4 p-3 p-md-4 bg-white shadow-sm">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-2 mb-2 gap-2">
                                                <div class="small">
                                                    <strong class="text-dark font-monospace"><?php echo htmlspecialchars($rf['ref_no']); ?></strong>
                                                    <span class="text-muted ms-2">原單：<?php echo htmlspecialchars($rf['ord_no']); ?></span>
                                                </div>
                                                <?php echo $r_badge; ?>
                                            </div>
                                            <h6 class="fw-bold text-dark mb-1">
                                                <?php echo htmlspecialchars($r_type_label); ?> — <?php echo htmlspecialchars($rf['ref_reason']); ?>
                                                <?php if ((float)$rf['ref_amount'] > 0): ?>
                                                    <span class="text-danger ms-2">NT$ <?php echo number_format((float)$rf['ref_amount']); ?></span>
                                                <?php endif; ?>
                                            </h6>
                                            <?php if (!empty($rf['ref_detail'])): ?>
                                                <p class="text-muted small mb-2"><?php echo nl2br(htmlspecialchars($rf['ref_detail'])); ?></p>
                                            <?php endif; ?>

                                            <div class="p-2 px-3 bg-light rounded-3 border small text-muted">
                                                <?php echo !empty($rf['ref_admin_note']) ? htmlspecialchars($rf['ref_admin_note']) : '已受理申請（' . date('Y-m-d H:i', strtotime($rf['ref_created'])) . '），專員審核中。'; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                        </div> <!-- 結束區塊 3：rma-pane -->

                    </div> <!-- 結束 tab-content -->

                </div>
            </div>
        </div>


    </div>
</div>

<!-- ==========================================================================
     彈窗 2：線上退換貨與退款申請表單
     ========================================================================== -->
<div class="modal fade" id="rmaRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-arrow-return-left me-2 text-warning"></i>線上退換貨與退款申請</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formSubmitRma">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold">選擇或輸入訂單編號 <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="inputRmaOrderId" placeholder="例如：ORD-20261102-688" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">申請類型 <span class="text-danger">*</span></label>
                        <select class="form-select" id="selectRmaType" required>
                            <option value="1">全額退費申請 (實體商品 7 日鑑賞期/課程未啟用)</option>
                            <option value="3">實體商品瑕疵或運送壓損換貨</option>
                            <option value="2">部分比例退費 (依陪跑課程進行比例計算)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">詳細原因說明 <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="inputRmaReason" rows="3" placeholder="請簡述您的退換貨原因，若為商品瑕疵可於客服回信時補附照片..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">取消</button>
                    <button type="submit" class="btn btn-danger fw-bold btn-sm px-4">確認送出申請單</button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    body {
        background-image: url("imageFiles/mainBG-3.jpg");
        background-attachment: fixed;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }

    #ordersTab .nav-link {
        color: #495057;
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        transition: all 0.2s ease;
    }

    #ordersTab .nav-link:hover {
        background-color: #e9ecef;
        color: #212529;
    }

    #ordersTab .nav-link.active {
        background-color: #212529 !important;
        color: #ffc107 !important;
        border-color: #212529 !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
</style>

<?php include_once '5sl_include_footer.php'; ?>

<script>
    $(function() {
        let currentStatusFilter = 'all';

        // 1. 通用提示框控制
        function showOrdersAlert(type, msg) {
            const $box = $('#ordersAlertBox');
            const $icon = $('#ordersAlertIcon');
            $box.removeClass('d-none alert-success alert-danger alert-warning').addClass('d-flex');
            $icon.removeClass('bi-check-circle-fill bi-exclamation-triangle-fill');

            if (type === 'success') {
                $box.addClass('alert-success');
                $icon.addClass('bi-check-circle-fill');
            } else {
                $box.addClass('alert-danger');
                $icon.addClass('bi-exclamation-triangle-fill');
            }
            $('#ordersAlertMsg').text(msg);
            $('html, body').animate({
                scrollTop: $box.offset().top - 120
            }, 300);
        }

        // 2. 訂單多維度即時篩選 (狀態 + 關鍵字連動)
        function filterOrders() {
            const keyword = $('#inputOrderSearch').val().trim().toLowerCase();
            let visibleCount = 0;

            $('.order-card-item').each(function() {
                const itemStatus = $(this).attr('data-status');
                const itemSearchText = $(this).attr('data-search').toLowerCase();

                const matchStatus = (currentStatusFilter === 'all' || itemStatus === currentStatusFilter);
                const matchKeyword = (keyword === '' || itemSearchText.indexOf(keyword) !== -1);

                if (matchStatus && matchKeyword) {
                    $(this).show();
                    visibleCount++;
                } else {
                    $(this).hide();
                }
            });

            if (visibleCount === 0) {
                $('#noOrderFoundAlert').removeClass('d-none');
            } else {
                $('#noOrderFoundAlert').addClass('d-none');
            }
        }

        $('#orderStatusFilter button').on('click', function() {
            $('#orderStatusFilter button').removeClass('btn-dark active').addClass('btn-outline-secondary');
            $(this).removeClass('btn-outline-secondary').addClass('btn-dark active');
            currentStatusFilter = $(this).attr('data-status');
            filterOrders();
        });

        $('#inputOrderSearch').on('input', filterOrders);

        // 3. 開啟訂單詳情與電子發票彈窗
        $(document).on('click', '.btn-view-order', function() {
            $('#modalOrderId').text($(this).attr('data-id'));
            $('#modalOrderTitle').text($(this).attr('data-title'));
            $('#modalOrderStatus').text($(this).attr('data-status'));
            $('#modalOrderAmount').text($(this).attr('data-amount'));
            $('#modalOrderInvoice').text($(this).attr('data-invoice'));
            $('#modalOrderNote').text($(this).attr('data-note'));

            bootstrap.Modal.getOrCreateInstance(document.getElementById('orderDetailModal')).show();
        });

        // 4. 開啟退換貨 / 退款申請視窗 (自動帶入訂單編號)
        $(document).on('click', '.btn-open-rma', function() {
            const orderId = $(this).attr('data-id');
            $('#inputRmaOrderId').val(orderId);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('rmaRequestModal')).show();
        });

        // 5. 送出退換貨售後申請單 (真實寫入資料庫 act_submit_refund)
        $('#formSubmitRma').on('submit', function(e) {
            e.preventDefault();
            const orderId = $('#inputRmaOrderId').val().trim().toUpperCase();
            const rawType = $('#selectRmaType').val();
            const reason = $('#inputRmaReason').val().trim();

            if (!orderId || !reason) {
                showOrdersAlert('danger', '請完整填寫訂單編號與詳細原因說明！');
                return;
            }

            // 相容下拉選單 value 為數字 (1/2/3) 或文字說明，自動轉換為後端對應的 ref_type
            let refType = parseInt(rawType, 10);
            if (isNaN(refType)) {
                if (String(rawType).indexOf('換貨') !== -1) refType = 3;
                else if (String(rawType).indexOf('部分') !== -1) refType = 2;
                else refType = 1;
            }

            bootstrap.Modal.getInstance(document.getElementById('rmaRequestModal')).hide();
            if (window.fslLoader) window.fslLoader.show();

            $.post('./funcFiles/5sl_act_member.php', {
                action: 'act_submit_refund',
                ord_no: orderId,
                ref_type: refType,
                ref_detail: reason
            }, function(res) {
                if (window.fslLoader) window.fslLoader.hide();

                if (res.success === 1) {
                    const currentRmaCnt = parseInt($('#rmaCountBadge').text(), 10) || 0;
                    $('#rmaCountBadge').text(currentRmaCnt + 1);

                    // 若原本顯示「尚無售後紀錄」空狀態提示，先清空
                    if ($('#rmaCasesContainer').find('.order-card-item, .border').length === 0) {
                        $('#rmaCasesContainer').empty();
                    }

                    const safeReason = $('<div>').text(reason).html();
                    const newCaseHtml = `
                    <div class="border border-primary rounded-3 p-4 bg-white shadow-sm mb-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center border-bottom pb-2 mb-3 gap-2">
                            <div class="small">
                                <span class="text-muted">售後單號：</span>
                                <strong class="text-dark">${res.ref_no}</strong>
                                <span class="text-muted ms-3">原訂單：${res.ord_no}</span>
                            </div>
                            <span class="badge bg-primary px-3 py-1"><i class="bi bi-clock me-1"></i>已受理，等待客服審核</span>
                        </div>
                        <h6 class="fw-bold text-dark mb-2">申請項目：${res.ref_type_txt}</h6>
                        <p class="text-muted small mb-3">申請原因：${safeReason}</p>
                        <div class="bg-light p-2 rounded border small text-primary">
                            <i class="bi bi-info-circle-fill me-1"></i>系統已收到您的申請（原訂單狀態已更新為退費申請中），專屬客服將於 3 個工作日內完成審核。
                        </div>
                    </div>`;

                    $('#rmaCasesContainer').prepend(newCaseHtml);
                    $('#formSubmitRma')[0].reset();

                    // 同步更新畫面上該筆訂單卡片的標籤為「退費申請中」並隱藏該卡的申請退費鈕
                    $(`.btn-open-rma[data-id="${res.ord_no}"]`).closest('.order-card-item')
                        .attr('data-status', 'refund')
                        .find('.badge').first().removeClass('bg-success bg-primary bg-info text-dark').addClass('bg-warning text-dark').text('退費申請中');
                    $(`.btn-open-rma[data-id="${res.ord_no}"]`).remove();

                    const rmaTabTrigger = document.getElementById('rma-tab');
                    if (rmaTabTrigger) {
                        bootstrap.Tab.getOrCreateInstance(rmaTabTrigger).show();
                    }
                    showOrdersAlert('success', res.message);
                } else {
                    showOrdersAlert('danger', res.message || '送出申請失敗，請稍後再試。');
                }
            }, 'json').fail(function() {
                if (window.fslLoader) window.fslLoader.hide();
                showOrdersAlert('danger', '網路連線異常，請稍後再試。');
            });
        });
    });
</script>