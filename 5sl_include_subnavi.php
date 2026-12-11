<?php

// 取得當前會員 Session 資訊（提供預設值防呆）
$member_name  = $_SESSION['mbTitle'] ?? '新會員';
$member_email = $_SESSION['mbEmail'] ?? '';
$member_pts   = $_SESSION['mbPoints'] ?? 0;
$member_level  = $_SESSION['mbLevel'] ?? 1;
$member_grade  = $_SESSION['mbGrade'] ?? 1;
$mb_id = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);

// 定義會員中心六大核心導航項目
$subnavi_items = [
    [
        'key'       => 'myConsole',
        'url'       => 'member/console',
        'icon'      => 'bi-grid-1x2-fill',
        'label'     => '訊息中心',
        'sub'       => '通知與客服主控台',
        'badge_id'  => 'fslBadge_myConsole',
        'badge_val' => (int)($global_unread_msg ?? 0),
        'badge_cls' => 'bg-danger'
    ],
    [
        'key'      => 'myAccount',
        'url'      => 'member/account',
        'icon'     => 'bi-person-badge-fill',
        'label'    => '帳號身份',
        'sub'      => '個人資料與密碼安全',
        'badge_id' => 'fslBadge_myAccount'
    ],
    [
        'key'      => 'myProducts',
        'url'      => 'member/products',
        'icon'     => 'bi-journal-bookmark-fill',
        'label'    => '課程與服務',
        'sub'      => '限定內容與訂閱管理',
        'badge_id' => 'fslBadge_myProducts'
    ],
    [
        'key'      => 'myDevices',
        'url'      => 'member/devices',
        'icon'     => 'bi-compass-fill',
        'label'    => '課程輔具',
        'sub'      => '互動探索與生命探照燈',
        'badge_id' => 'fslBadge_myDevices'
    ],
    [
        'key'      => 'myGifts',
        'url'      => 'member/gifts',
        'icon'     => 'bi-gift-fill',
        'label'    => '禮物與點券',
        'sub'      => 'VIP 等級與紅利錢包',
        'badge_id' => 'fslBadge_myGifts',
        'badge_val' => (int)($pending_gifts ?? 0),
        'badge_cls' => 'bg-warning text-dark'
    ],
    [
        'key'      => 'myOrders',
        'url'      => 'member/orders',
        'icon'     => 'bi-receipt-cutoff',
        'label'    => '我的訂購',
        'sub'      => '歷史訂單與售後申請',
        'badge_id' => 'fslBadge_myOrders'
    ],
    [
        'key'      => 'myQuests',
        'url'      => 'member/quests',
        'icon'     => 'bi-trophy-fill',
        'label'    => '我的任務',
        'sub'      => '等級挑戰與通關大禮',
        'badge_id' => 'fslBadge_myQuests',
        'badge_val' => (int)($pending_quests ?? 0),
        'badge_cls' => 'bg-warning text-dark'
    ]
];
?>

<!-- ==========================================================================
     💻 電腦版：整片靠左黑金高奢側邊欄 (舒展平衡比例，高度再增高一格)
     ========================================================================== -->
<aside class="fsl-member-sidebar-panel d-none d-lg-flex flex-column text-white shadow-lg">
    <!-- 會員個人資料與 3D 發光 PTS 點數卡片 -->
    <div class="p-4 border-bottom border-secondary border-opacity-25">
        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="position-relative">
                <img src="<?php echo _fn_getMemberAvatar($mb_id, true); ?>" 
                     class="rounded-circle border border-2 border-warning shadow" 
                     style="width: 56px; height: 56px; object-fit: cover;" alt="會員大頭貼">
                <span class="position-absolute bottom-0 end-0 bg-success border border-2 border-dark rounded-circle" style="width: 13px; height: 13px;" title="線上狀態"></span>
            </div>
            <div class="overflow-hidden">
                <div class="fw-bold text-white text-truncate"><?php echo $member_name; ?></div>
                <span class="badge<?php echo MEMBER_GRADE['color'] ?? ''; ?> fw-bold mt-1" style="font-size: 0.68rem;">
                    <i class="bi bi-crown-fill me-1"></i><?php echo MEMBER_GRADE['title'] ?? '&nbsp;'; ?>
                </span>
            </div>
        </div>

        <!-- 金黃色霓虹發光 PTS 點數面板 -->
        <div class="fsl-pts-glow-card p-3 rounded-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-white-50" style="font-size: 0.7rem; letter-spacing: 1px;">AVAILABLE POINTS</span>
                <i class="bi bi-coin text-warning"></i>
            </div>
            <div class="d-flex align-items-baseline justify-content-between">
                <div class="fs-4 fw-bold text-warning" style="font-family: 'Montserrat', sans-serif;">
                    <?php echo number_format($member_pts ?? 0); ?> <span class="fs-6 fw-normal text-white-50">PTS</span>
                </div>
                <a href="member/gifts" class="text-warning text-decoration-none fw-bold" style="font-size: 0.75rem;">
                    兌換 <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- 功能導航清單 + 最後一列安全登出 -->
    <div class="py-3">
        <nav class="nav flex-column fsl-left-nav-list">
            <?php foreach ($subnavi_items as $item): 
                $is_active = ($current_page === $item['key']);
            ?>
            <a href="<?php echo $item['url']; ?>" class="fsl-left-nav-link d-flex align-items-center justify-content-between px-4 text-decoration-none <?php echo $is_active ? 'active' : ''; ?>" style="padding-top: 0.92rem; padding-bottom: 0.92rem;">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi <?php echo $item['icon']; ?> fs-5 nav-icon"></i>
                    <div style="line-height: 1.35;">
                        <div class="fw-bold small nav-title"><?php echo $item['label']; ?></div>
                        <div class="text-white-50" style="font-size: 0.72rem;"><?php echo $item['sub']; ?></div>
                    </div>
                </div>
                <?php $bVal = (int)($item['badge_val'] ?? 0); $bCls = $item['badge_cls'] ?? 'bg-danger'; ?>
                <span class="badge rounded-pill <?php echo $bCls; ?>" id="<?php echo $item['badge_id']; ?>" style="<?php echo $bVal > 0 ? '' : 'display: none;'; ?>">
                    <?php echo $bVal; ?>
                </span>
            </a>
            <?php endforeach; ?>

            <!-- 分隔線與最後一列：安全登出 -->
            <hr class="border-secondary border-opacity-25 my-2 mx-4">
            <a href="javascript:void(0);" class="fsl-left-nav-link d-flex align-items-center justify-content-between px-4 text-decoration-none btn-ajax-logout" style="padding-top: 0.92rem; padding-bottom: 0.92rem;">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-power fs-5 text-warning"></i>
                    <div style="line-height: 1.35;">
                        <div class="fw-bold small text-white">安全登出</div>
                        <div class="text-white-50" style="font-size: 0.72rem;">結束本次安全連線</div>
                    </div>
                </div>
            </a>
        </nav>
    </div>
</aside>

<!-- ==========================================================================
     📱 手機與平板版：頂部橫向快捷膠囊導航列 (max-width: 991.98px)
     ========================================================================== -->
<div class="d-lg-none mb-3">
    <div class="p-3 rounded-3 bg-dark text-white mb-3 d-flex align-items-center justify-content-between shadow-sm">
        <div class="d-flex align-items-center gap-2">
            <img src="<?php echo _fn_getMemberAvatar($mb_id, true); ?>" class="rounded-circle border border-warning" style="width: 42px; height: 42px; object-fit: cover;" alt="頭像">
            <div>
                <div class="fw-bold small"><?php echo $member_name; ?></div>
                <span class="badge<?php echo MEMBER_GRADE['color'] ?? ''; ?>" style="font-size: 0.65rem;"><?php echo MEMBER_GRADE['title'] ?? '&nbsp;'; ?></span>
            </div>
        </div>
        <div class="text-end">
            <div class="text-white-50" style="font-size: 0.68rem;">紅利點數</div>
            <div class="fw-bold text-warning small"><?php echo number_format($member_pts ?? 0); ?> PTS</div>
        </div>
    </div>

    <!-- 可橫向滑動的子分頁膠囊列（預留 pt-3 px-2 空間，避免 translate-middle 徽章被上緣裁切） -->
    <div class="d-flex gap-2 overflow-auto pt-3 pb-2 px-2" style="scrollbar-width: none;">
        <?php foreach ($subnavi_items as $item): 
            $is_active   = ($current_page === $item['key']);
            $badge_val   = (int)($item['badge_val'] ?? 0);
            $badge_cls   = $item['badge_cls'] ?? 'bg-danger';
            $badge_style = ($badge_val > 0) ? 'font-size: 0.62rem;' : 'display: none; font-size: 0.62rem;';

            if (($item['badge_id'] ?? '') === 'subnaviCartBadge' && !empty($global_cart_count) && $global_cart_count > 0) {
                $badge_val   = (int)$global_cart_count;
                $badge_style = 'font-size: 0.62rem;';
            }
        ?>
        <a href="<?php echo $item['url']; ?>" class="btn btn-sm text-nowrap fw-bold position-relative <?php echo $is_active ? 'btn-dark text-warning border-warning' : 'btn-outline-secondary bg-white'; ?>">
            <i class="bi <?php echo $item['icon']; ?> me-1"></i><?php echo $item['label']; ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill <?php echo $badge_cls; ?>"
                  id="<?php echo $item['badge_id']; ?>_mobile"
                  style="<?php echo $badge_style; ?>">
                <?php echo $badge_val; ?>
            </span>
        </a>
        <?php endforeach; ?>
        <a href="javascript:void(0);" class="btn btn-sm btn-outline-danger bg-white text-nowrap fw-bold btn-ajax-logout">
            <i class="bi bi-power me-1"></i>安全登出
        </a>
    </div>
</div>
