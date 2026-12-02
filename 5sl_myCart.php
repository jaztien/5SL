<?php
// 宣告當前頁面身分為 myCart（購物車與結帳）
$current_page = 'myCart';

// 引入共用頁首（Session 檢查與 DB 已於此載入）
include_once '5sl_include_header.php';

$mb_id = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);

// 1. 查詢會員基本資料與可用 PTS 點數餘額（自動帶入預設收件人資訊）
$member_info = ($mb_id > 0) ? DB->row("SELECT mb_name, mb_title, mb_cellphone, mb_add, mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]) : [];
$member_pts  = (int)($member_info['mb_points'] ?? 0);
$def_name    = !empty($member_info['mb_name']) ? _fn_secure_crypto($member_info['mb_name'], 'de') : ($member_info['mb_title'] ?? '');
$def_phone   = !empty($member_info['mb_cellphone']) ? _fn_secure_crypto($member_info['mb_cellphone'], 'de') : '';
$def_addr    = !empty($member_info['mb_add']) ? _fn_secure_crypto($member_info['mb_add'], 'de') : '';

// 2. 查詢購物車內所有項目（關聯 fsl_courses、fsl_course_sessions 與 fsl_merchandise）
$sql_cart = "
    SELECT ci.cart_id, ci.cart_item_type, ci.course_id, ci.sess_id, ci.merch_id, ci.cart_qty,
           c.course_title, c.course_cost, c.course_type,
           s.sess_batch, s.sess_startdate, s.sess_starttime,
           m.merch_title, m.merch_type, m.merch_price_twd, m.merch_price_usd, m.merch_sale_usd
    FROM fsl_cart_items ci
    LEFT JOIN fsl_courses c ON ci.cart_item_type = 1 AND ci.course_id = c.course_id
    LEFT JOIN fsl_course_sessions s ON ci.cart_item_type = 1 AND ci.sess_id = s.sess_id
    LEFT JOIN fsl_merchandise m ON ci.cart_item_type = 2 AND ci.merch_id = m.merch_id
    WHERE ci.mb_id = ?
    ORDER BY ci.cart_id ASC
";
$cart_rows = ($mb_id > 0) ? DB->query($sql_cart, [$mb_id]) : [];
if (!is_array($cart_rows)) $cart_rows = [];

// 預載所有未開課有效梯次（供購物車內直接更改梯次）
$sessions_by_course = [];
$wk_chars = ['日', '一', '二', '三', '四', '五', '六'];
$all_open_sess = DB->query("
    SELECT s.sess_id, s.course_id, s.sess_batch, s.sess_altname, s.sess_startdate, s.sess_starttime, s.sess_duration, s.sess_enrollee, c.course_max
    FROM fsl_course_sessions s
    INNER JOIN fsl_courses c ON s.course_id = c.course_id
    WHERE s.sess_status = 1 AND c.course_status = 1 AND s.sess_startdate >= CURDATE() AND s.sess_enrollee < c.course_max
    ORDER BY s.sess_startdate ASC, s.sess_starttime ASC
") ?: [];
foreach ($all_open_sess as $os) {
    $ts1 = strtotime($os['sess_startdate'] . ' ' . $os['sess_starttime']);
    $ts2 = $ts1 + ((int)$os['sess_duration'] * 60);
    $lbl = '第 ' . (int)$os['sess_batch'] . ' 梯 • ' . date('Y/m/d', $ts1) . ' (' . $wk_chars[(int)date('w', $ts1)] . ') ' . date('H:i', $ts1) . '-' . date('H:i', $ts2);
    if (!empty($os['sess_altname'])) $lbl .= '｜' . $os['sess_altname'];
    $sessions_by_course[(int)$os['course_id']][] = [
        'sess_id' => (int)$os['sess_id'],
        'label'   => $lbl
    ];
}


// 整理購物車項目顯示數據
$cart_items   = [];
$subtotal_twd = 0;
$has_physical = false;

foreach ($cart_rows as $cr) {
    $qty = max(1, (int)$cr['cart_qty']);
    if ((int)$cr['cart_item_type'] === 1) {
        $is_consult = ((int)$cr['course_type'] === 2);
        $sub_info   = !empty($cr['sess_startdate'])
            ? '梯次/時段：' . $cr['sess_startdate'] . ' ' . substr($cr['sess_starttime'], 0, 5)
            : '最近開放梯次';
        $unit_price = (int)round((float)$cr['course_cost']);
        $item_sub   = $unit_price * $qty;
        $subtotal_twd += $item_sub;

        $cart_items[] = [
            'cart_id'    => (int)$cr['cart_id'],
            'course_id'  => (int)$cr['course_id'],
            'sess_id'    => (int)$cr['sess_id'],
            'tag'        => $is_consult ? '一對一顧問預約' : '線上/實體課程',
            'tag_cls'    => $is_consult ? 'bg-info text-dark' : 'bg-warning text-dark',
            'title'      => $cr['course_title'],
            'sub_info'   => $sub_info,
            'unit_price' => $unit_price,
            'qty'        => 1,
            'can_qty'    => false,
            'subtotal'   => $item_sub
        ];
    } else {
        $m_type = (int)$cr['merch_type'];
        if ($m_type === 1) $has_physical = true;

        $twd_p = (int)round((float)$cr['merch_price_twd']);
        if ($twd_p <= 0) {
            $usd_p = ($cr['merch_sale_usd'] !== null) ? (float)$cr['merch_sale_usd'] : (float)$cr['merch_price_usd'];
            $twd_p = (int)round($usd_p * 32);
        }
        $item_sub = $twd_p * $qty;
        $subtotal_twd += $item_sub;

        $cart_items[] = [
            'cart_id'    => (int)$cr['cart_id'],
            'tag'        => ($m_type === 1) ? '實體精裝商品' : (($m_type === 2) ? '數位下載物件' : '實體沙龍票券'),
            'tag_cls'    => ($m_type === 1) ? 'bg-primary' : 'bg-success',
            'title'      => $cr['merch_title'],
            'sub_info'   => ($m_type === 1) ? '宅配寄送商品' : '結帳開通後可立即下載',
            'unit_price' => $twd_p,
            'qty'        => $qty,
            'can_qty'    => ($m_type !== 2),
            'subtotal'   => $item_sub
        ];
    }
}

// 3. 查詢會員名下可用的折價券 (fsl_gift_records + fsl_gifts)
$my_coupons = ($mb_id > 0) ? DB->query("
    SELECT r.grec_id, g.gift_title, g.gift_discount_usd
    FROM fsl_gift_records r
    INNER JOIN fsl_gifts g ON r.gift_id = g.gift_id
    WHERE r.mb_id = ? AND r.grec_status = 1 AND g.gift_discount_usd > 0
      AND (r.grec_expired_at IS NULL OR r.grec_expired_at > NOW())
    ORDER BY g.gift_discount_usd DESC
", [$mb_id]) : [];
if (!is_array($my_coupons)) $my_coupons = [];

// 4. 讀取會員預設發票偏好
$mb_inv = ($mb_id > 0)
    ? DB->row("SELECT mb_inv_type, mb_carrier_type, mb_carrier_code, mb_tax_id, mb_company_title FROM fsl_members WHERE mb_id = ?", [$mb_id])
    : array();
$def_inv_type      = (int)($mb_inv['mb_inv_type'] ?? 1);
$def_carrier_type  = (int)($mb_inv['mb_carrier_type'] ?? 0);
$def_carrier_code  = $mb_inv['mb_carrier_code'] ?? '';
$def_tax_id        = $mb_inv['mb_tax_id'] ?? '';
$def_company_title = $mb_inv['mb_company_title'] ?? '';
// 5. 讀取全站是否啟用電子發票總開關 (inv_enable: 1=啟用電子發票 / 0=改採紙本或免開發票)
$is_einvoice_enabled = function_exists('get_config_value')
    ? ((string)get_config_value('inv_enable', 'value', '1') === '1')
    : true;

?>

<div class="container my-5 py-4">
    <div class="row g-4 mt-2">

        <!-- 左側：會員中心共用子導航列 -->
        <div class="col-md-4 col-lg-3">
            <?php include_once '5sl_include_subnavi.php'; ?>
        </div>

        <!-- 右側：極簡一頁式購物車與結帳核心視窗 -->
        <div class="col-md-8 col-lg-9">
            <div class="card border-0 shadow-sm p-4 p-md-5 bg-white bg-opacity-75 rounded-3 h-100" style="min-height: 620px;">
                <div class="card-body p-0">

                    <!-- 頁面主標題 -->
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center border-bottom pb-3 mb-4">
                        <div>
                            <h3 class="fw-bold text-dark mb-1">
                                <i class="bi bi-cart-check-fill me-2 text-warning"></i>購物車與極速結帳 (Checkout)
                            </h3>
                            <p class="text-muted small mb-0">確認預約時段與商品明細，套用優惠券與紅利點數即可一鍵完成訂購。</p>
                        </div>
                        <div class="mt-3 mt-md-0">
                            <span class="badge bg-dark text-warning px-3 py-2">
                                <i class="bi bi-coin me-1"></i>可用點數：<?php echo number_format($member_pts); ?> PTS
                            </span>
                        </div>
                    </div>

                    <!-- 操作結果提示區 -->
                    <div id="cartAlertBox" class="alert d-none align-items-center mb-4" role="alert">
                        <i id="cartAlertIcon" class="bi me-2 fs-5"></i>
                        <div id="cartAlertMsg" class="small fw-bold"></div>
                    </div>

                    <?php if (empty($cart_items)): ?>
                        <!-- 空購物車引導畫面 -->
                        <div class="text-center py-5 bg-white rounded-4 border-2 border-dark-subtle border shadow-sm">
                            <i class="bi bi-cart-x display-3 text-muted mb-3 d-block"></i>
                            <h5 class="fw-bold text-dark mb-2">您的購物車目前還是空的</h5>
                            <p class="text-muted small mb-4">探索《步步向光》陪跑課程、一對一深度陪談或生命整理美學商品，開啟您的第五季旅程！</p>
                            <div class="d-flex justify-content-center gap-2">
                                <a href="./#pricing" class="btn btn-dark text-warning fw-bold px-4">前往探索課程與服務</a>
                                <a href="member/orders" class="btn btn-outline-secondary px-4">檢視歷史訂單</a>
                            </div>
                        </div>
                    <?php else: ?>

                        <!-- ============================================================
                             區塊 1：已選購商品與課程列表（獨立黑金標題列 ＋ 半透明炭黑底 ＋ 銀白單元卡）
                             ============================================================ -->
                        <div class="card border-2 border-dark-subtle shadow-sm rounded-4 bg-transparent mb-4 overflow-hidden">
                            <div class="card-header bg-dark text-white py-2 px-4 d-flex justify-content-between align-items-center">
                                <span class="fw-bold small text-warning"><i class="bi bi-bag-heart-fill me-2"></i>已選購與預約項目</span>
                                <span class="text-white-50 small">共 <?php echo count($cart_items); ?> 項</span>
                            </div>
                            <div class="card-body p-3 p-md-4" style="background-color: rgba(22, 24, 27, 0.55);">
                                <div class="d-flex flex-column gap-2" id="cartItemsWrapper">
                                    <?php foreach ($cart_items as $ci): ?>
                                        <div class="border-2 border rounded-3 p-3 bg-light shadow-sm cart-row-item"
                                            data-cart-id="<?php echo $ci['cart_id']; ?>"
                                            data-unit-price="<?php echo $ci['unit_price']; ?>">
                                            <div class="row align-items-center g-2">
                                                <div class="col-md-6">
                                                    <span class="badge <?php echo $ci['tag_cls']; ?> mb-1"><?php echo $ci['tag']; ?></span>
                                                    <h6 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($ci['title']); ?></h6>
                                                    <?php if (!empty($ci['course_id']) && !empty($sessions_by_course[$ci['course_id']])): ?>
                                                        <div class="mt-1" style="max-width: 320px;">
                                                            <select class="form-select form-select-sm select-cart-session" data-cart-id="<?php echo $ci['cart_id']; ?>">
                                                                <?php foreach ($sessions_by_course[$ci['course_id']] as $opt): ?>
                                                                    <option value="<?php echo $opt['sess_id']; ?>" <?php echo ((int)$ci['sess_id'] === (int)$opt['sess_id']) ? 'selected' : ''; ?>>
                                                                        <?php echo htmlspecialchars($opt['label']); ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    <?php else: ?>
                                                        <small class="text-muted"><?php echo htmlspecialchars($ci['sub_info']); ?></small>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="col-6 col-md-3">
                                                    <?php if ($ci['can_qty']): ?>
                                                        <div class="input-group input-group-sm" style="max-width: 115px;">
                                                            <button class="btn btn-outline-secondary btn-qty-minus" type="button">-</button>
                                                            <input type="text" class="form-control text-center fw-bold input-cart-qty bg-white" value="<?php echo $ci['qty']; ?>" readonly>
                                                            <button class="btn btn-outline-secondary btn-qty-plus" type="button">+</button>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="badge bg-white text-dark border">數量：1</span>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="col-6 col-md-3 text-end">
                                                    <div class="fw-bold text-dark fs-6 mb-1">NT$ <span class="row-subtotal"><?php echo number_format($ci['subtotal']); ?></span></div>
                                                    <button type="button" class="btn btn-link text-danger btn-sm p-0 text-decoration-none btn-remove-cart">
                                                        <i class="bi bi-trash3 me-1"></i>移除
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- ============================================================
                             區塊 2：結算資訊與金額試算區（獨立白底深框卡片 ＋ 6:6 左右平衡分欄）
                             ============================================================ -->
                        <div class="card border-2 border-dark-subtle shadow-sm rounded-4 bg-white overflow-hidden">
                            <div class="card-header bg-dark text-warning py-2 px-4 fw-bold small">
                                <i class="bi bi-credit-card-2-front-fill me-2"></i>結帳資料與金額結算
                            </div>
                            <div class="card-body p-3 p-md-4">
                                <form id="formExpressCheckout">
                                    <div class="row g-4 align-items-stretch">

                                        <!-- 左欄 (col-lg-6)：收件資訊、付款方式與電子發票 -->
                                        <div class="col-lg-6 d-flex flex-column gap-3">
                                            <?php if ($has_physical): ?>
                                                <div class="p-3 bg-light border rounded-3">
                                                    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-truck me-2 text-primary"></i>實體商品收件資訊</h6>
                                                    <div class="row g-2">
                                                        <div class="col-6">
                                                            <label class="form-label small fw-bold">收件人姓名 <span class="text-danger">*</span></label>
                                                            <input type="text" class="form-control form-control-sm" name="receiver_name" value="<?php echo htmlspecialchars($def_name); ?>" required>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label small fw-bold">聯絡電話 <span class="text-danger">*</span></label>
                                                            <input type="tel" class="form-control form-control-sm" name="receiver_phone" value="<?php echo htmlspecialchars($def_phone); ?>" required>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label small fw-bold">配送地址 <span class="text-danger">*</span></label>
                                                            <input type="text" class="form-control form-control-sm" name="receiver_address" value="<?php echo htmlspecialchars($def_addr); ?>" placeholder="請輸入完整宅配地址" required>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <div class="p-3 bg-light border rounded-3 flex-grow-1 d-flex flex-column justify-content-between">
                                                <div>
                                                    <h6 class="fw-bold text-dark mb-3"><i class="bi bi-receipt me-2 text-success"></i>付款方式與發票設定</h6>
                                                    <div class="row g-2 mb-2">
                                                        <div class="col-6">
                                                            <label class="form-label small fw-bold text-muted">支付管道</label>
                                                            <select class="form-select form-select-sm" name="pay_gateway">
                                                                <option value="ShoplinePayments" selected>SHOPLINE Payments</option>
                                                            </select>
                                                        </div>
                                                        <div class="col-6">
                                                            <label class="form-label small fw-bold text-muted">付款方式</label>
                                                            <select class="form-select form-select-sm" name="pay_method">
                                                                <option value="Credit">信用卡一次付清</option>
                                                                <option value="Installment">信用卡分期付款</option>
                                                                <option value="LinePay">LINE Pay</option>
                                                                <option value="ApplePay">Apple Pay</option>
                                                                <option value="ATM">ATM 虛擬帳號</option>
                                                            </select>
                                                        </div>
                                                    </div>

                                                    <?php if ($is_einvoice_enabled): ?>
                                                        <div class="row g-2 mb-2">
                                                            <div class="col-5">
                                                                <label class="form-label small fw-bold text-muted">發票類型</label>
                                                                <select class="form-select form-select-sm" id="selectInvType" name="inv_type">
                                                                    <option value="1" <?php echo ($def_inv_type === 1) ? 'selected' : ''; ?>>二聯式個人</option>
                                                                    <option value="2" <?php echo ($def_inv_type === 2) ? 'selected' : ''; ?>>三聯式統編</option>
                                                                </select>
                                                            </div>
                                                            <div class="col-7 <?php echo ($def_inv_type === 2) ? 'd-none' : ''; ?>" id="carrierBox">
                                                                <label class="form-label small fw-bold text-muted">載具方式</label>
                                                                <select class="form-select form-select-sm" id="selectCarrierType" name="carrier_type">
                                                                    <option value="0" <?php echo ($def_carrier_type === 0) ? 'selected' : ''; ?>>會員載具</option>
                                                                    <option value="1" <?php echo ($def_carrier_type === 1) ? 'selected' : ''; ?>>手機條碼</option>
                                                                    <option value="2" <?php echo ($def_carrier_type === 2) ? 'selected' : ''; ?>>自然人憑證</option>
                                                                </select>
                                                            </div>
                                                        </div>

                                                        <div class="mb-2 <?php echo ($def_inv_type === 2 || $def_carrier_type === 0) ? 'd-none' : ''; ?>" id="carrierCodeBox">
                                                            <input type="text" class="form-control form-control-sm text-uppercase" id="inputCarrierCode" name="inv_carrier_code"
                                                                value="<?php echo htmlspecialchars($def_carrier_code); ?>"
                                                                placeholder="<?php echo ($def_carrier_type === 2) ? '自然人憑證（2碼英文+14碼數字）' : '手機條碼載具（例：/AB12345）'; ?>">
                                                        </div>

                                                        <div class="row g-2 mb-2 <?php echo ($def_inv_type === 1) ? 'd-none' : ''; ?>" id="companyTaxBox">
                                                            <div class="col-5">
                                                                <input type="text" class="form-control form-control-sm" name="inv_tax_id" maxlength="8"
                                                                    value="<?php echo htmlspecialchars($def_tax_id); ?>" placeholder="8碼統一編號">
                                                            </div>
                                                            <div class="col-7">
                                                                <input type="text" class="form-control form-control-sm" name="inv_company_title"
                                                                    value="<?php echo htmlspecialchars($def_company_title); ?>" placeholder="公司發票抬頭">
                                                            </div>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" id="chkSaveDefaultInv" name="save_default_inv" value="1" checked>
                                                            <label class="form-check-label small text-muted" for="chkSaveDefaultInv">
                                                                記憶為常用電子發票設定
                                                            </label>
                                                        </div>
                                                    <?php else: ?>
                                                        <input type="hidden" name="inv_type" value="0">
                                                        <input type="hidden" name="carrier_type" value="0">
                                                        <div class="p-2 mb-2 bg-white rounded border small text-muted">
                                                            採紙本發票隨貨寄出或免開發票（如需統編請於下方選填）：
                                                        </div>
                                                        <div class="row g-2 mb-2">
                                                            <div class="col-5">
                                                                <input type="text" class="form-control form-control-sm" name="inv_tax_id" maxlength="8"
                                                                    value="<?php echo htmlspecialchars($def_tax_id); ?>" placeholder="統一編號（選填）">
                                                            </div>
                                                            <div class="col-7">
                                                                <input type="text" class="form-control form-control-sm" name="inv_company_title"
                                                                    value="<?php echo htmlspecialchars($def_company_title); ?>" placeholder="公司抬頭（選填）">
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="mt-2">
                                                    <input type="text" class="form-control form-control-sm" name="ord_note" placeholder="訂單備註或預約補充說明（選填）">
                                                </div>
                                            </div>
                                        </div>

                                        <!-- 右欄 (col-lg-6)：優惠券與 PTS 折抵 ＋ 結帳金額明細 -->
                                        <div class="col-lg-6 d-flex flex-column gap-3">
                                            <div class="p-3 bg-light border rounded-3">
                                                <h6 class="fw-bold text-dark mb-2"><i class="bi bi-ticket-perforated-fill me-2 text-warning"></i>優惠券與 PTS 折抵</h6>
                                                <div class="row g-2">
                                                    <div class="col-7">
                                                        <label for="selectCheckoutCoupon" class="form-label small fw-bold text-muted mb-1">可用折價券</label>
                                                        <select class="form-select form-select-sm" id="selectCheckoutCoupon" name="grec_id">
                                                            <option value="0" data-discount="0">-- 不使用折價券 --</option>
                                                            <?php foreach ($my_coupons as $cp):
                                                                $disc_twd = (int)round((float)$cp['gift_discount_usd'] * 32);
                                                            ?>
                                                                <option value="<?php echo (int)$cp['grec_id']; ?>" data-discount="<?php echo $disc_twd; ?>">
                                                                    <?php echo htmlspecialchars($cp['gift_title']); ?>（-NT$ <?php echo number_format($disc_twd); ?>）
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-5">
                                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                                            <label for="inputUsePts" class="form-label small fw-bold text-muted mb-0">PTS 折抵</label>
                                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" id="btnUseAllPts">全折</button>
                                                        </div>
                                                        <input type="number" class="form-control form-control-sm" id="inputUsePts" name="use_pts" min="0" max="<?php echo $member_pts; ?>" value="0" placeholder="0">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="p-4 rounded-3 bg-dark text-white shadow-sm flex-grow-1 d-flex flex-column justify-content-between" style="border: 1.5px solid #ffc107;">
                                                <div>
                                                    <h6 class="fw-bold text-warning border-bottom border-secondary pb-2 mb-3">
                                                        <i class="bi bi-calculator me-1"></i>結帳金額明細
                                                    </h6>
                                                    <div class="d-flex justify-content-between small mb-2">
                                                        <span class="text-white-50">課程與商品小計</span>
                                                        <span class="fw-bold">NT$ <span id="summarySubtotal"><?php echo number_format($subtotal_twd); ?></span></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between small mb-2">
                                                        <span class="text-white-50">優惠券折抵</span>
                                                        <span class="text-success fw-bold">- NT$ <span id="summaryCoupon">0</span></span>
                                                    </div>
                                                    <div class="d-flex justify-content-between small mb-3 pb-3 border-bottom border-secondary">
                                                        <span class="text-white-50">PTS 紅利點數折抵</span>
                                                        <span class="text-warning fw-bold">- NT$ <span id="summaryPts">0</span></span>
                                                    </div>
                                                </div>

                                                <div>
                                                    <div class="d-flex justify-content-between align-items-baseline mb-3">
                                                        <span class="fw-bold">應付實付總額</span>
                                                        <span class="fs-3 fw-bold text-warning">NT$ <span id="summaryFinal"><?php echo number_format($subtotal_twd); ?></span></span>
                                                    </div>
                                                    <div class="form-check text-start mb-3">
                                                        <input class="form-check-input" type="checkbox" id="chkAgreeCheckoutTerms" required>
                                                        <label class="form-check-label small text-white-50" for="chkAgreeCheckoutTerms">
                                                            我已閱讀並同意 <a href="terms" target="_blank" class="text-warning text-decoration-underline">服務條款</a> 與 <a href="refund" target="_blank" class="text-warning text-decoration-underline">退費政策</a>
                                                        </label>
                                                    </div>
                                                    <button type="submit" class="btn btn-warning text-dark fw-bold w-100 py-2 shadow-sm">
                                                        <i class="bi bi-lock-fill me-1"></i>確認送出並建立訂單
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </form>
                            </div>
                        </div>

                    <?php endif; ?>

                </div>
            </div>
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
</style>

<?php include_once '5sl_include_footer.php'; ?>

<script>
    $(function() {
        const maxMemberPts = <?php echo $member_pts; ?>;

        // 1. 即時重算結帳金額
        function recalculateCart() {
            let subtotal = 0;
            $('.cart-row-item').each(function() {
                const unitPrice = parseInt($(this).attr('data-unit-price'), 10) || 0;
                const qty = parseInt($(this).find('.input-cart-qty').val(), 10) || 1;
                const rowSub = unitPrice * qty;
                $(this).find('.row-subtotal').text(rowSub.toLocaleString());
                subtotal += rowSub;
            });

            const couponDisc = parseInt($('#selectCheckoutCoupon option:selected').attr('data-discount'), 10) || 0;
            const maxDeduct = Math.max(0, subtotal - couponDisc);
            let usePts = parseInt($('#inputUsePts').val(), 10) || 0;

            if (usePts < 0) usePts = 0;
            if (usePts > maxMemberPts) usePts = maxMemberPts;
            if (usePts > maxDeduct) usePts = maxDeduct;
            $('#inputUsePts').val(usePts);

            const finalTotal = Math.max(0, subtotal - couponDisc - usePts);

            $('#summarySubtotal').text(subtotal.toLocaleString());
            $('#summaryCoupon').text(couponDisc.toLocaleString());
            $('#summaryPts').text(usePts.toLocaleString());
            $('#summaryFinal').text(finalTotal.toLocaleString());
        }

        // 2. 數量加減與移除購物車項目 (同步呼叫 act_cart_update)
        $(document).on('click', '.btn-qty-plus, .btn-qty-minus', function() {
            const $row = $(this).closest('.cart-row-item');
            const cartId = $row.attr('data-cart-id');
            const $input = $row.find('.input-cart-qty');
            let qty = parseInt($input.val(), 10) || 1;

            qty = $(this).hasClass('btn-qty-plus') ? (qty + 1) : Math.max(1, qty - 1);
            $input.val(qty);
            recalculateCart();

            $.post('./funcFiles/5sl_act_member.php', {
                action: 'act_cart_update',
                op: 'qty',
                cart_id: cartId,
                qty: qty
            }, 'json');
        });

        $(document).on('click', '.btn-remove-cart', function() {
            const $row = $(this).closest('.cart-row-item');
            const cartId = $row.attr('data-cart-id');

            fslConfirm('移除購物車項目', '確定要從購物車中移除此項目嗎？', function() {
                $.post('./funcFiles/5sl_act_member.php', {
                    action: 'act_cart_update',
                    op: 'remove',
                    cart_id: cartId
                }, function(res) {
                    if (res.success === 1) {
                        window.location.reload();
                    }
                }, 'json');
            }, '確定移除', '保留');
        });


        // 3. 優惠券、點數全額折抵與三聯式發票欄位切換
        $('#selectCheckoutCoupon, #inputUsePts').on('change input', recalculateCart);

        $('#btnUseAllPts').on('click', function() {
            $('#inputUsePts').val(maxMemberPts);
            recalculateCart();
        });

        // 發票類型與載具方式切換
        $(document).on('change', '#selectInvType', function() {
            if ($(this).val() === '2') {
                $('#carrierBox, #carrierCodeBox').addClass('d-none');
                $('#companyTaxBox').removeClass('d-none');
            } else {
                $('#companyTaxBox').addClass('d-none');
                $('#carrierBox').removeClass('d-none');
                $('#selectCarrierType').trigger('change');
            }
        });

        $(document).on('change', '#selectCarrierType', function() {
            const cType = $(this).val();
            if (cType === '0') {
                $('#carrierCodeBox').addClass('d-none');
            } else {
                $('#carrierCodeBox').removeClass('d-none');
                $('#inputCarrierCode')
                    .attr('placeholder', cType === '1' ? '請輸入手機條碼載具（例：/AB12345）' : '請輸入自然人憑證（2碼英文+14碼數字）')
                    .trigger('focus');
            }
        });

        // 4. 一鍵送出結帳表單 (使用黑金確認彈窗 fslConfirm + 完整表單序列化)
        $('#formExpressCheckout').on('submit', function(e) {
            e.preventDefault();
            if (!$('#chkAgreeCheckoutTerms').is(':checked')) {
                fslAlert('請先確認條款', '請先勾選同意《服務條款》與《退費退款政策》後再送出訂單！', 'warning');
                return;
            }

            const $form = $(this);
            const finalTxt = $('#summaryFinal').text();

            fslConfirm('確認建立訂單', `本次實付總金額為 <strong>NT$ ${finalTxt}</strong>，確定要送出並建立訂單嗎？`, function() {
                if (window.fslLoader) window.fslLoader.show();

                let postData = $form.serialize() + '&action=act_checkout';
                if (!$('#chkSaveDefaultInv').is(':checked')) {
                    postData += '&save_default_inv=0';
                }

                $.post('./funcFiles/5sl_act_member.php', postData, function(res) {
                    if (window.fslLoader) window.fslLoader.hide();
                    if (res.success === 1) {
                        const needPay = (parseFloat(res.final_total || 0) > 0);
                        if (needPay) {
                            fslAlert(
                                '訂單建立成功',
                                `${res.message}<br>即將為您導向 <strong>SHOPLINE Payments</strong> 安全線上付款頁面！`,
                                'success',
                                '立即前往線上付款'
                            );
                            $(document).one('click', '#fslConfirmYes', function() {
                                window.location.href = '5sl_pay_checkout.php?ord_no=' + encodeURIComponent(res.ord_no);
                            });
                        } else {
                            fslAlert(
                                '預約／訂購已送出（等待核定中）',
                                `${res.message}<br>您的免費／全額折抵訂單已進入「準備中（等待管理者核定）」，即將為您跳轉至「我的訂購」！`,
                                'success',
                                '前往我的訂購'
                            );
                            $(document).one('click', '#fslConfirmYes', function() {
                                window.location.href = 'member/orders';
                            });
                        }

                    } else {
                        const $box = $('#cartAlertBox');
                        $box.removeClass('d-none alert-success').addClass('d-flex alert-danger');
                        $('#cartAlertIcon').addClass('bi-exclamation-triangle-fill');
                        $('#cartAlertMsg').text(res.message || '結帳處理失敗，請確認欄位後再試。');
                        $('html, body').animate({
                            scrollTop: $box.offset().top - 120
                        }, 300);
                    }
                }, 'json').fail(function() {
                    if (window.fslLoader) window.fslLoader.hide();
                    fslAlert('連線異常', '網路連線異常，請稍後再試。', 'danger');
                });
            }, '確認結帳', '再檢查一下');
        });

        // 購物車內即時更換課程梯次
        $(document).on('change', '.select-cart-session', function() {
            const cartId = $(this).attr('data-cart-id');
            const sessId = $(this).val();
            $.post('./funcFiles/5sl_act_member.php', {
                action: 'act_cart_update',
                op: 'session',
                cart_id: cartId,
                sess_id: sessId
            }, function(res) {
                if (res.success === 1 && typeof fslAlert === 'function') {
                    // 靜默更新成功
                }
            }, 'json');
        });




    });
</script>