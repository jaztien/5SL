<?php
// 宣告為內頁身分，隱藏首頁全螢幕大焦點圖
$current_page = 'detail';
include_once '5sl_include_header.php';

// =========================================================================
// 1. 通用資料表白名單與欄位映射設定（未來擴充新資料表只需在此補上一組設定即可）
// =========================================================================
$detailSchemaMap = [
    'fsl_courses' => [
        'label'       => '課程與陪跑方案',
        'pk'          => 'course_id',
        'status_col'  => 'course_status',
        'status_val'  => 1,
        'title'       => 'course_title',
        'subtitle'    => 'course_subtitle',
        'subscript'   => 'course_subscript',
        'ribbon'      => 'course_ribbon',
        'body'        => 'course_body',
        'allowed_body'=> ['course_body', 'course_brief'],
        'img_dir'     => 'cs',
        'img_prefix'  => 'cimg_',
        'back_url'    => './#pricing',
        'back_text'   => '返回課程方案總覽'
    ],
    'fsl_articles' => [
        'label'       => '生命美學專文',
        'pk'          => 'arti_id',
        'status_col'  => 'arti_status',
        'status_val'  => 1,
        'title'       => 'arti_title',
        'subtitle'    => 'arti_subtitle',
        'subscript'   => 'arti_subscript',
        'ribbon'      => 'arti_ribbon',
        'body'        => 'arti_body',
        'allowed_body'=> ['arti_body', 'arti_brief'],
        'img_dir'     => 'arti',
        'img_prefix'  => 'artiimg_',
        'back_url'    => './',
        'back_text'   => '返回首頁'
    ],
    'fsl_gifts' => [
        'label'       => '專屬禮遇與活動',
        'pk'          => 'gift_id',
        'status_col'  => 'gift_status',
        'status_val'  => 1,
        'title'       => 'gift_title',
        'subtitle'    => 'gift_subtitle',
        'subscript'   => 'gift_subscript',
        'ribbon'      => 'gift_ribbon',
        'body'        => 'gift_body',
        'allowed_body'=> ['gift_body', 'gift_desc'],
        'img_dir'     => 'gf',
        'img_prefix'  => 'gimg_',
        'back_url'    => 'member/gifts',
        'back_text'   => '前往我的禮品櫃'
    ],
    'fsl_merchandise' => [
        'label'       => '精選美學物件',
        'pk'          => 'merch_id',
        'status_col'  => 'merch_status',
        'status_val'  => 1,
        'title'       => 'merch_title',
        'subtitle'    => 'merch_subtitle',
        'subscript'   => 'merch_subscript',
        'ribbon'      => 'merch_ribbon',
        'body'        => 'merch_body',
        'allowed_body'=> ['merch_body', 'merch_desc', 'merch_brief'],
        'img_dir'     => 'md',
        'img_prefix'  => 'mdimg_',
        'back_url'    => './',
        'back_text'   => '返回首頁'
    ]
];

// 支援簡寫別名（例如 t=courses 自動對應 fsl_courses）
$tableAliases = [
    'courses'     => 'fsl_courses',
    'articles'    => 'fsl_articles',
    'gifts'       => 'fsl_gifts',
    'merchandise' => 'fsl_merchandise'
];

// =========================================================================
// 2. 接收並嚴格驗證傳入參數（資料表名稱、主鍵 ID、指定 HTML Body 欄位名稱）
// =========================================================================
$rawTable  = strtolower(trim((string)($_GET['t'] ?? $_GET['table'] ?? '')));
$tableName = $tableAliases[$rawTable] ?? $rawTable;
$recordId  = (int)($_GET['id'] ?? 0);
$reqBody   = strtolower(trim((string)($_GET['body'] ?? $_GET['col'] ?? '')));

$schema    = $detailSchemaMap[$tableName] ?? null;
$rowData   = null;
$errorMsg  = '';

if (!$schema || $recordId <= 0) {
    $errorMsg = '缺少有效的資料表參數或項目編號，無法載入內容。';
} elseif (defined('DB')) {
    // 驗證指定讀取的 HTML Body 欄位是否在該資料表白名單內，未傳則使用預設 *_body 欄位
    $bodyCol = ($reqBody !== '' && in_array($reqBody, $schema['allowed_body'], true))
        ? $reqBody
        : $schema['body'];

    $pkCol     = $schema['pk'];
    $statusCol = $schema['status_col'];
    $statusVal = $schema['status_val'];

    // 動態讀取資料列（透過白名單驗證表名與主鍵，安全無注入風險）
    $sql = "SELECT * FROM `{$tableName}` WHERE `{$pkCol}` = ? AND `{$statusCol}` = ? LIMIT 1";
    $rowData = DB->row($sql, [$recordId, $statusVal]);

    if (!$rowData) {
        $errorMsg = '找不到您要檢視的內容，該項目可能已下架或尚未公開。';
    }
}

// =========================================================================
// 3. 整理固定版位顯示欄位（標題、副標題、副標註記、飄帶、主圖像、HTML 內文）
// =========================================================================
$dispTitle     = '';
$dispSubtitle  = '';
$dispSubscript = '';
$dispRibbon    = '';
$dispBodyHtml  = '';
$mainImageUrl  = '';

if ($rowData && $schema) {
    $dispTitle     = trim((string)($rowData[$schema['title']] ?? ''));
    $dispSubtitle  = trim((string)($rowData[$schema['subtitle']] ?? ''));
    $dispSubscript = trim((string)($rowData[$schema['subscript']] ?? ''));
    $dispRibbon    = trim((string)($rowData[$schema['ribbon']] ?? ''));

    // 讀取指定 HTML Body 欄位（若主欄位為空則自動嘗試該表其他備用描述欄位）
    $dispBodyHtml = (string)($rowData[$bodyCol] ?? '');
    if (trim(strip_tags($dispBodyHtml)) === '' && strpos($dispBodyHtml, '<img') === false) {
        foreach ($schema['allowed_body'] as $fallbackCol) {
            if (!empty($rowData[$fallbackCol])) {
                $dispBodyHtml = (string)$rowData[$fallbackCol];
                break;
            }
        }
    }

    // 自動搜尋對應主圖像（優先原圖 _.jpg -> 縮圖 _thumb.jpg -> 編號1主圖 _1_.jpg）
    $imgBaseDir = ADMIN_URL . 'uploadFiles/' . $schema['img_dir'] . '/' . $schema['img_prefix'] . $recordId;
    $candidates = [
        $imgBaseDir . '_.jpg',
        $imgBaseDir . '_thumb.jpg',
        $imgBaseDir . '_1_.jpg',
        $imgBaseDir . '_1_thumb.jpg'
    ];
    foreach ($candidates as $cand) {
        if (is_file($cand)) {
            $mainImageUrl = $cand . '?v=' . filemtime($cand);
            break;
        }
    }
}
?>

<style>
    body {
        background-image: url("imageFiles/mainBG-3.jpg");
        background-attachment: fixed;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }
    .fsl-detail-paper {
        background: rgba(255, 255, 255, 0.94);
        backdrop-filter: blur(8px);
        border: 1px solid rgba(255, 193, 7, 0.35);
    }
    .fsl-detail-ribbon {
        background: linear-gradient(135deg, #212529 0%, #343a40 100%);
        color: #ffc107;
        border: 1px solid #ffc107;
        letter-spacing: 0.06em;
    }
    .fsl-detail-hero-img {
        width: 100%;
        max-height: 480px;
        object-fit: cover;
        border-radius: 0.75rem;
    }
    /* 富文本 HTML Body 閱讀區排版優化 */
    .fsl-html-body-reader {
        font-size: 1.05rem;
        line-height: 1.9;
        color: #2b3035;
        word-break: break-word;
    }
    .fsl-html-body-reader img {
        max-width: 100% !important;
        height: auto !important;
        border-radius: 0.5rem;
        margin: 1rem 0;
    }
    .fsl-html-body-reader iframe,
    .fsl-html-body-reader video {
        max-width: 100%;
        border-radius: 0.5rem;
    }
    .fsl-html-body-reader h2,
    .fsl-html-body-reader h3,
    .fsl-html-body-reader h4 {
        font-weight: 700;
        color: #16181b;
        margin-top: 1.6rem;
        margin-bottom: 0.75rem;
    }
    .fsl-html-body-reader blockquote {
        border-left: 4px solid #ffc107;
        background: #fffdf5;
        padding: 0.85rem 1.2rem;
        border-radius: 0 0.5rem 0.5rem 0;
        color: #495057;
    }
</style>

<div class="container my-5 py-4" style="max-width: 920px;">
    <?php if ($errorMsg !== ''): ?>
        <div class="card fsl-detail-paper shadow-lg rounded-4 p-5 text-center my-4">
            <i class="bi bi-file-earmark-x display-3 text-warning mb-3 d-block"></i>
            <h4 class="fw-bold text-dark mb-2">無法顯示此頁面內容</h4>
            <p class="text-muted mb-4"><?php echo htmlspecialchars($errorMsg); ?></p>
            <div>
                <a href="./" class="btn btn-dark text-warning fw-bold px-4 py-2">
                    <i class="bi bi-house-door-fill me-1"></i>返回首頁
                </a>
            </div>
        </div>
    <?php else: ?>
        <article class="card fsl-detail-paper shadow-lg rounded-4 p-4 p-md-5 my-3">

            <!-- 1. 頂部區域：分類標籤、飄帶 (ribbon) 與返回按鈕 -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-4 border-bottom">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-warning text-dark fw-bold px-3 py-2">
                        <?php echo htmlspecialchars($schema['label']); ?>
                    </span>
                    <?php if ($dispRibbon !== ''): ?>
                        <span class="badge fsl-detail-ribbon px-3 py-2">
                            <i class="bi bi-award-fill me-1"></i><?php echo htmlspecialchars($dispRibbon); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <a href="<?php echo htmlspecialchars($schema['back_url']); ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i><?php echo htmlspecialchars($schema['back_text']); ?>
                </a>
            </div>

            <!-- 2. 標題區：主標題 (title)、副標題 (subtitle) 與副標註記 (subscript) -->
            <header class="mb-4">
                <h1 class="fw-bold text-dark mb-2" style="font-size: clamp(1.6rem, 3vw, 2.25rem); line-height: 1.35;">
                    <?php echo htmlspecialchars($dispTitle); ?>
                </h1>

                <?php if ($dispSubtitle !== ''): ?>
                    <p class="lead text-secondary fw-normal mb-2">
                        <?php echo htmlspecialchars($dispSubtitle); ?>
                    </p>
                <?php endif; ?>

                <?php if ($dispSubscript !== ''): ?>
                    <div class="small text-muted d-flex align-items-center gap-2 mt-2">
                        <i class="bi bi-bookmark-star-fill text-warning"></i>
                        <span><?php echo htmlspecialchars($dispSubscript); ?></span>
                    </div>
                <?php endif; ?>
            </header>

            <!-- 3. 主圖像區：固定位置顯示所屬主圖像 -->
            <?php if ($mainImageUrl !== ''): ?>
                <figure class="mb-4 text-center">
                    <img src="<?php echo htmlspecialchars($mainImageUrl); ?>"
                         alt="<?php echo htmlspecialchars($dispTitle); ?>"
                         class="fsl-detail-hero-img shadow-sm border">
                </figure>
            <?php endif; ?>

            <!-- 4. 富文本 HTML Body 專屬閱讀區 -->
            <section class="fsl-html-body-reader py-2">
                <?php if (trim($dispBodyHtml) !== ''): ?>
                    <?php echo $dispBodyHtml; ?>
                <?php else: ?>
                    <div class="text-center text-muted py-5 bg-light rounded-3 border">
                        目前尚無詳細圖文介紹內容，敬請期待更新。
                    </div>
                <?php endif; ?>
            </section>

            <!-- 5. 底部操作列 -->
            <footer class="mt-5 pt-4 border-top d-flex flex-wrap justify-content-between align-items-center gap-3">
                <button type="button" onclick="window.history.back();" class="btn btn-outline-dark px-4">
                    <i class="bi bi-arrow-left me-1"></i>返回上一頁
                </button>

                <div class="d-flex flex-wrap gap-2">
                    <?php if ($tableName === 'fsl_courses'): ?>
                        <a href="./#pricing" class="btn btn-warning text-dark fw-bold px-4 shadow-sm">
                            <i class="bi bi-calendar-check-fill me-1"></i>前往選擇梯次與預約報名
                        </a>
                    <?php elseif ($tableName === 'fsl_merchandise'): ?>
                        <button type="button"
                                class="btn btn-warning text-dark fw-bold px-4 shadow-sm btn-fsl-add-cart"
                                data-type="2"
                                data-merch-id="<?php echo $recordId; ?>"
                                data-redirect="1">
                            <i class="bi bi-cart-plus-fill me-1"></i>立即加入購物車
                        </button>
                    <?php endif; ?>
                </div>
            </footer>

        </article>
    <?php endif; ?>
</div>

<?php include_once '5sl_include_footer.php'; ?>
