<?php
// 宣告當前頁面身分為 myDevices（課程輔具）
$current_page = 'myDevices';

// 引入共用頁首
include_once '5sl_include_header.php';

$mb_id  = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);
$mb_lvl = (int)($_SESSION['mbLevel'] ?? 1);

// 1. 查詢會員已報名的課程清單 & 全站啟用中的課程
$enrolledCourseIds = [];
$courseList        = [];

if (defined('DB')) {
    if ($mb_id > 0) {
        $enrolls = DB->query("
            SELECT DISTINCT course_id
            FROM fsl_course_enrolls
            WHERE mb_id = ? AND enr_pay_status IN (1, 2) AND enr_status != 0
        ", [$mb_id]) ?: [];
        foreach ($enrolls as $en) {
            $enrolledCourseIds[(int)$en['course_id']] = true;
        }
    }

    $rawCourses = DB->query("
        SELECT course_id, course_title, course_subtitle
        FROM fsl_courses
        WHERE course_status != 0
        ORDER BY course_id ASC
    ") ?: [];

    foreach ($rawCourses as $rc) {
        $cid = (int)$rc['course_id'];
        $rc['is_enrolled'] = isset($enrolledCourseIds[$cid]);
        $courseList[] = $rc;
    }
}

// 決定預設選中的課程（優先選取學員已報名的第一門課，否則選第一門啟用課程）
$defaultCourseId = 0;
foreach ($courseList as $cl) {
    if ($cl['is_enrolled']) {
        $defaultCourseId = (int)$cl['course_id'];
        break;
    }
}
if ($defaultCourseId === 0 && !empty($courseList)) {
    $defaultCourseId = (int)$courseList[0]['course_id'];
}

// 2. 查詢當前會員在 fsl_assess_sessions 的作答場次與最高使用次數 (max_attempts) 統計
$memberSessStats = [];
if ($mb_id > 0 && defined('DB')) {
    $sessRows = DB->query("
        SELECT 
            assess_id,
            SUM(CASE WHEN sess_status != 0 THEN 1 ELSE 0 END) AS used_attempts,
            MAX(CASE WHEN sess_status != 0 THEN max_attempts ELSE 0 END) AS max_attempts,
            SUM(CASE WHEN sess_status = 2 THEN 1 ELSE 0 END) AS completed_cnt,
            SUM(CASE WHEN sess_status = 0 THEN 1 ELSE 0 END) AS revoked_cnt,
            MAX(CASE WHEN sess_status = 1 THEN sess_uuid ELSE '' END) AS active_uuid
        FROM fsl_assess_sessions
        WHERE mb_id = ?
        GROUP BY assess_id
    ", [$mb_id]) ?: [];

    foreach ($sessRows as $sr) {
        $memberSessStats[(int)$sr['assess_id']] = $sr;
    }
}

// 3. 撈取資料庫中所有啟用的評測與課程輔具 (fsl_assessments)
$dbAssessments = [];
if (defined('DB')) {
    $dbAssessments = DB->query("
        SELECT *
        FROM fsl_assessments
        WHERE assess_status = 1
        ORDER BY assess_id ASC
    ") ?: [];
}

// 4. 針對每個課程整理其專屬輔具（不足 12 項自動補齊預留槽位，確保每門課都有 12 格完整陣列）
$placeholderStyles = [
    ['icon' => 'bi-brightness-high-fill', 'accent' => '#F2D990', 'url' => 'device/diagnosing-a-rut'],
    ['icon' => 'bi-compass-fill',         'accent' => '#90CAF9', 'url' => '#'],
    ['icon' => 'bi-heart-pulse-fill',     'accent' => '#F48FB1', 'url' => '#'],
    ['icon' => 'bi-people-fill',          'accent' => '#CE93D8', 'url' => '#'],
    ['icon' => 'bi-gem',                  'accent' => '#80CBC4', 'url' => '#'],
    ['icon' => 'bi-battery-charging',     'accent' => '#A5D6A7', 'url' => '#'],
    ['icon' => 'bi-yin-yang',             'accent' => '#FFCC80', 'url' => '#'],
    ['icon' => 'bi-hourglass-split',      'accent' => '#B0BEC5', 'url' => '#'],
    ['icon' => 'bi-stars',                'accent' => '#FFF59D', 'url' => '#'],
    ['icon' => 'bi-sun-fill',             'accent' => '#FFE082', 'url' => '#'],
    ['icon' => 'bi-feather',              'accent' => '#B39DDB', 'url' => '#'],
    ['icon' => 'bi-journal-richtext',     'accent' => '#EF9A9A', 'url' => '#']
];

// 預設第一個輔具（「生命卡點探照燈」）若尚未在資料庫綁定 course_id，則自動歸入預設課程作為示範
$groupedDevicesByCourse = [];
foreach ($courseList as $cl) {
    $groupedDevicesByCourse[(int)$cl['course_id']] = [];
}

foreach ($dbAssessments as $da) {
    $cid = (int)($da['course_id'] ?? 0);
    if ($cid === 0 && $defaultCourseId > 0) {
        $cid = $defaultCourseId;
    }
    if ($cid > 0) {
        $groupedDevicesByCourse[$cid][] = $da;
    }
}

$allCourseDevicesPayload = [];
$globalUnlockedCount     = 0;
$globalCompletedCount    = 0;

foreach ($groupedDevicesByCourse as $cid => $dbItems) {
    $slots = [];
    for ($i = 0; $i < 12; $i++) {
        $style    = $placeholderStyles[$i];
        $dbAssess = $dbItems[$i] ?? null;
        $assessId = $dbAssess ? (int)$dbAssess['assess_id'] : 0;
        $stat     = ($assessId > 0 && isset($memberSessStats[$assessId])) ? $memberSessStats[$assessId] : null;

        if ($dbAssess) {
            $code     = strtoupper(trim((string)$dbAssess['assess_code']));
            $title    = $dbAssess['assess_title'];
            $subtitle = !empty($dbAssess['assess_subtitle']) ? $dbAssess['assess_subtitle'] : ('輔具代碼：' . $code);
            $desc     = !empty($dbAssess['assess_intro'])
                ? mb_strimwidth(strip_tags($dbAssess['assess_intro']), 0, 86, '...')
                : '透過引導式情境探索與深度自我對話，照見內在狀態並開啟下一步向光行動。';
            $tag      = !empty($dbAssess['assess_purpose']) ? $dbAssess['assess_purpose'] : '專屬課程輔具';
            $url = ($code === 'DIAGNOSING_RUT' || $i === 0) ? 'device/diagnosing-a-rut' : '#';

            // 封面圖：優先讀取 /5sladmin/uploadFiles/asse/asseimg_{id}_thumb.jpg
            $coverUrl  = '';
            $diskThumb = ADMIN_PATH . 'uploadFiles/asse/asseimg_' . $assessId . '_thumb.jpg';
            $diskOrig  = ADMIN_PATH . 'uploadFiles/asse/asseimg_' . $assessId . '_.jpg';
            if (file_exists($diskThumb)) {
                $coverUrl = ADMIN_URL . 'uploadFiles/asse/asseimg_' . $assessId . '_thumb.jpg?v=' . filemtime($diskThumb);
            } elseif (file_exists($diskOrig)) {
                $coverUrl = ADMIN_URL . 'uploadFiles/asse/asseimg_' . $assessId . '_.jpg?v=' . filemtime($diskOrig);
            }
        } else {
            // 預留槽位（尚未建立於資料庫的未來輔具）
            $code     = 'RESERVED_' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT);
            $title    = ($i === 0 && empty($dbAssessments)) ? '生命卡點探照燈' : ('課程專屬輔具 #' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT));
            $subtitle = ($i === 0 && empty($dbAssessments)) ? '心，才是真正的探照燈。' : '預留輔具模組槽位';
            $desc     = ($i === 0 && empty($dbAssessments))
                ? '透過五階段情境深度對話，照見內在情緒困局、梳理盲點並點亮下一步向光行動。'
                : '本課程配套之進階自我覺察與生命藝術練習輔具，將於課程對應單元開放。';
            $tag      = '即將開放';
            $url      = ($i === 0) ? 'device/diagnosing-a-rut' : '#';
            $coverUrl = '';
        }

        $usedAttempts = $stat ? (int)$stat['used_attempts'] : 0;
        $maxAttempts  = $stat ? (int)$stat['max_attempts'] : 0;
        $completedCnt = $stat ? (int)$stat['completed_cnt'] : 0;
        $revokedCnt   = $stat ? (int)$stat['revoked_cnt'] : 0;
        $activeUuid   = $stat ? trim((string)$stat['active_uuid']) : '';

        // 必須存在有效場次 (used_attempts > 0) 才算已解鎖；若只有 sess_status=0 的紀錄則視為「已撤銷鎖定」
        $isUnlocked  = ($mb_id > 0 && $assessId > 0 && $usedAttempts > 0);
        $isRevoked   = (!$isUnlocked && $revokedCnt > 0);
        $isExhausted = ($isUnlocked && $maxAttempts > 0 && $usedAttempts >= $maxAttempts && $activeUuid === '');

        if ($isUnlocked) $globalUnlockedCount++;
        $globalCompletedCount += $completedCnt;

        $launchUrl = $url;
        if ($isUnlocked && $launchUrl !== '#') {
            if (strpos($launchUrl, 'http') !== 0 && defined('BASE_URL')) {
                $launchUrl = rtrim(BASE_URL, '/') . '/' . ltrim($launchUrl, '/');
            }
            $sep = (strpos($launchUrl, '?') !== false) ? '&' : '?';
            $launchUrl .= $sep . 'assess_code=' . rawurlencode($code);
            if ($activeUuid !== '') {
                $launchUrl .= '&sess_uuid=' . rawurlencode($activeUuid);
            }
        }


        $slots[] = [
            'slot'          => $i + 1,
            'assess_id'     => $assessId,
            'assess_code'   => $code,
            'title'         => $title,
            'subtitle'      => $subtitle,
            'desc'          => $desc,
            'tag'           => $tag,
            'icon'          => $style['icon'],
            'accent'        => $style['accent'],
            'cover_url'     => $coverUrl,
            'launch_url'    => $launchUrl,
            'is_unlocked'   => $isUnlocked,
            'is_exhausted'  => $isExhausted,
            'is_revoked'    => $isRevoked,
            'used_attempts' => $usedAttempts,
            'max_attempts'  => $maxAttempts,
            'completed_cnt' => $completedCnt,
            'has_resume'    => ($activeUuid !== ''),
            'unlock_hint'   => '請於報名本課程後，等待課程講師於課堂中或完課後為您一鍵開通使用權限。'
        ];
    }
    $allCourseDevicesPayload[$cid] = $slots;
}
?>

<style>
    body {
        background-image: url("imageFiles/mainBG-3.jpg");
        background-attachment: fixed;
        /* 核心語句：固定背景圖不隨頁面滾動 */
        background-size: cover;
        /* 等比例縮放填滿整個視窗 */
        background-position: center;
        /* 背景圖置中對齊 */
        background-repeat: no-repeat;
        /* 防止圖片重複平鋪 */
    }
    /* 課程選擇膠囊按鈕樣式 */
    .fsl-course-pill {
        border: 2px solid #dee2e6;
        background-color: #ffffff;
        color: #212529;
        border-radius: 0.85rem;
        padding: 0.65rem 1.1rem;
        transition: all 0.25s ease;
        text-align: left;
    }

    .fsl-course-pill:hover {
        border-color: #ffc107;
        transform: translateY(-2px);
    }

    .fsl-course-pill.active {
        background: linear-gradient(135deg, #1b1e23 0%, #2c313a 100%);
        border-color: #ffc107;
        color: #ffffff;
        box-shadow: 0 0.45rem 1rem rgba(0, 0, 0, 0.16);
    }

    /* 輔具卡片與順滑交錯登場動畫 (Staggered Reveal) */
    .device-reveal-item {
        opacity: 0;
        transform: translateY(22px) scale(0.98);
        transition: opacity 0.48s cubic-bezier(0.22, 1, 0.36, 1),
                    transform 0.48s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .device-reveal-item.is-visible {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    .fsl-device-card {
        border-radius: 1.15rem;
        border: 2px solid #dee2e6;
        background: #ffffff;
        transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        overflow: hidden;
        position: relative;
    }

    .fsl-device-card.unlocked:hover {
        transform: translateY(-5px);
        border-color: #ffc107;
        box-shadow: 0 0.85rem 1.75rem rgba(0, 0, 0, 0.14) !important;
    }

    .fsl-device-cover {
        height: 170px;
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #1b1e23 0%, #2c313a 100%);
    }

    .fsl-device-cover img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.4s ease, filter 0.3s ease;
    }

    .fsl-device-card.unlocked:hover .fsl-device-cover img {
        transform: scale(1.05);
    }

    .fsl-device-card.locked {
        border-color: #e9ecef;
        background-color: #f8f9fa;
    }

    .fsl-device-card.locked .fsl-device-cover img {
        filter: grayscale(100%) brightness(0.45);
    }

    .fsl-device-lock-overlay {
        position: absolute;
        inset: 0;
        background: rgba(18, 20, 24, 0.72);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        z-index: 3;
        padding: 1rem;
        text-align: center;
    }

    .fsl-lock-icon-circle {
        width: 56px;
        height: 56px;
        border-radius: 50%;
        background: rgba(255, 193, 7, 0.15);
        border: 2px solid rgba(255, 193, 7, 0.65);
        color: #ffc107;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        box-shadow: 0 0 20px rgba(255, 193, 7, 0.25);
        margin-bottom: 0.45rem;
    }

    .fsl-device-card.locked .fsl-device-body-muted {
        opacity: 0.62;
    }
</style>

<div class="container my-5 py-4">
    <div class="row g-4 mt-2">

        <!-- 左側：會員中心共用子導航列 -->
        <div class="col-md-4 col-lg-3">
            <?php include_once '5sl_include_subnavi.php'; ?>
        </div>

        <!-- 右側：課程輔具核心工作視窗 -->
        <div class="col-md-8 col-lg-9">
            <div class="card border-0 shadow-sm p-4 p-md-5 bg-white bg-opacity-75 rounded-3 h-100" style="min-height: 600px;">
                <div class="card-body p-0">

                    <!-- 頁面主標題與說明 -->
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center border-bottom pb-3 mb-4">
                        <div>
                            <h3 class="fw-bold text-dark mb-1">
                                <i class="bi bi-compass-fill me-2 text-warning"></i>課程輔具 (Course Devices)
                            </h3>
                            <p class="text-muted small mb-0">請先選擇您的專屬課程，查看該課程對應的 12 組生命藝術與自我覺察輔具。</p>
                        </div>
                        <div class="mt-3 mt-md-0">
                            <span class="badge bg-dark text-warning border border-warning fw-bold px-3 py-2 shadow-sm">
                                <i class="bi bi-unlock-fill me-1"></i>全站已解鎖 <?php echo $globalUnlockedCount; ?> 項輔具
                            </span>
                        </div>
                    </div>

                    <!-- STEP 1：課程選擇器區塊 -->
                    <div class="p-3 p-md-4 rounded-4 bg-white border-2 border-dark-subtle border shadow-sm mb-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                            <div class="fw-bold text-dark small">
                                <span class="badge bg-warning text-dark me-2">STEP 1</span>選擇要開啟輔具的課程
                            </div>
                            <span class="text-muted" style="font-size: 0.75rem;">
                                <i class="bi bi-magic me-1 text-warning"></i>切換課程後將自動載入該課程專屬輔具陣列
                            </span>
                        </div>

                        <?php if (empty($courseList)): ?>
                            <div class="alert alert-light border text-center text-muted small mb-0">
                                目前尚無上架課程資料。
                            </div>
                        <?php else: ?>
                            <div class="row g-2" id="courseSelectorGroup">
                                <?php foreach ($courseList as $cl):
                                    $cid      = (int)$cl['course_id'];
                                    $isActive = ($cid === $defaultCourseId);
                                    $isEnr    = !empty($cl['is_enrolled']);
                                ?>
                                    <div class="col-sm-6 col-xl-4">
                                        <button type="button"
                                                class="fsl-course-pill w-100 <?php echo $isActive ? 'active' : ''; ?>"
                                                data-course-id="<?php echo $cid; ?>"
                                                data-course-title="<?php echo htmlspecialchars($cl['course_title'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="font-monospace" style="font-size: 0.7rem; opacity: 0.75;">COURSE #<?php echo $cid; ?></span>
                                                <?php if ($isEnr): ?>
                                                    <span class="badge bg-success" style="font-size: 0.65rem;">已報名學員</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary bg-opacity-25 text-reset" style="font-size: 0.65rem;">尚未報名</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="fw-bold small text-truncate"><?php echo htmlspecialchars($cl['course_title']); ?></div>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- STEP 2：專屬課程輔具庫（12 組模組卡片區） -->
                    <div class="card border-2 border-dark-subtle shadow-sm rounded-4 bg-transparent overflow-hidden">
                        <div class="card-header bg-dark text-white py-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="fw-bold small text-warning">
                                <i class="bi bi-grid-3x3-gap-fill me-2"></i><span id="activeCourseHeading">專屬課程輔具庫（12 組模組）</span>
                            </span>
                            <div class="btn-group btn-group-sm" role="group" id="deviceStateFilter">
                                <button type="button" class="btn btn-warning text-dark fw-bold active py-0 px-2" data-filter="all">全部 (12)</button>
                                <button type="button" class="btn btn-outline-light fw-bold py-0 px-2" data-filter="unlocked">已解鎖</button>
                                <button type="button" class="btn btn-outline-light fw-bold py-0 px-2" data-filter="locked">未解鎖</button>
                            </div>
                        </div>

                        <div class="card-body p-3 p-md-4" style="background-color: rgba(22, 24, 27, 0.55);">
                            <div class="row g-4" id="devicesGridContainer"></div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div>
</div>

<!-- 彈窗：未解鎖課程輔具提示視窗 -->
<div class="modal fade" id="deviceLockedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-warning">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold text-warning">
                    <i class="bi bi-lock-fill me-2"></i>課程輔具尚未解鎖
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis mb-3" style="width: 64px; height: 64px; font-size: 1.8rem;">
                    <i class="bi bi-shield-lock-fill"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2" id="lockedModalTitle">輔具名稱</h5>
                <p class="text-muted small mb-3" id="lockedModalHint">解鎖條件說明</p>
                <div class="p-3 rounded-3 bg-light border small text-start text-muted">
                    <i class="bi bi-info-circle-fill text-primary me-1"></i>
                    課程輔具採「<strong>隨課解鎖制</strong>」，課程講師會在課堂進行中或正常完課後為學員一鍵開通使用次數。
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">我知道了</button>
                <a href="member/products" class="btn btn-dark text-warning fw-bold btn-sm px-3">前往課程與服務</a>
            </div>
        </div>
    </div>
</div>

<script>

document.addEventListener('DOMContentLoaded', function () {
    const courseDevicesMap = <?php echo json_encode($allCourseDevicesPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    let currentCourseId    = <?php echo (int)$defaultCourseId; ?>;
    let currentFilter      = 'all';

    const gridContainer    = document.getElementById('devicesGridContainer');
    const headingEl        = document.getElementById('activeCourseHeading');
    const lockedModalEl    = document.getElementById('deviceLockedModal');
    const lockedModal      = lockedModalEl ? new bootstrap.Modal(lockedModalEl) : null;

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // 渲染指定課程的 12 張輔具卡片並觸發「順滑交錯登場」動畫
    function renderCourseDevices(courseId, courseTitle) {
        if (courseTitle && headingEl) {
            headingEl.textContent = courseTitle + ' — 專屬輔具庫';
        }

        const items = courseDevicesMap[courseId] || courseDevicesMap[String(courseId)] || [];
        const filtered = items.filter(d => {
            if (currentFilter === 'unlocked') return d.is_unlocked;
            if (currentFilter === 'locked')   return !d.is_unlocked;
            return true;
        });

        if (filtered.length === 0) {
            gridContainer.innerHTML = `<div class="col-12">
                <div class="p-5 text-center bg-light rounded-4 border text-muted small">
                    此篩選條件下尚無對應的課程輔具項目。
                </div>
            </div>`;
            return;
        }

        let html = '';
        filtered.forEach((dev, idx) => {
            const slotStr    = String(dev.slot).padStart(2, '0');
            const isUnlocked = !!dev.is_unlocked;
            const isRevoked  = !!dev.is_revoked;
            const isExhaust  = (isUnlocked && !!dev.is_exhausted);
            const usedCnt    = parseInt(dev.used_attempts || 0, 10);
            const maxCnt     = parseInt(dev.max_attempts || 0, 10);

            let quotaBadge = isRevoked ? '權限已撤銷鎖定' : '尚未開通權限';
            if (isUnlocked) {
                quotaBadge = (maxCnt === 0) ? `已用 ${usedCnt} 次 / 無限次` : `已用 ${usedCnt} / 最高 ${maxCnt} 次`;
            }

            let statusBadge = isRevoked
                ? `<span class="badge bg-danger position-absolute top-0 end-0 m-2 shadow-sm" style="z-index:4;"><i class="bi bi-lock-fill me-1"></i>已撤銷鎖定</span>`
                : `<span class="badge bg-secondary position-absolute top-0 end-0 m-2 shadow-sm" style="z-index:4;"><i class="bi bi-lock-fill me-1"></i>未啟用</span>`;
            if (isUnlocked && !isExhaust) {
                statusBadge = `<span class="badge bg-success position-absolute top-0 end-0 m-2 shadow-sm" style="z-index:4;"><i class="bi bi-unlock-fill me-1"></i>已啟用</span>`;
            } else if (isExhaust) {
                statusBadge = `<span class="badge bg-danger position-absolute top-0 end-0 m-2 shadow-sm" style="z-index:4;"><i class="bi bi-exclamation-circle-fill me-1"></i>次數已滿</span>`;
            }

            const coverHtml = dev.cover_url
                ? `<img src="${escapeHtml(dev.cover_url)}" alt="${escapeHtml(dev.title)}">`
                : `<div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center" style="background: radial-gradient(circle at 30% 30%, rgba(255,193,7,0.22), rgba(18,20,24,0.95));">
                    <i class="bi ${escapeHtml(dev.icon)}" style="font-size: 3.3rem; color: ${escapeHtml(dev.accent)}; opacity: 0.88;"></i>
                </div>`;

            const lockOverlayHtml = !isUnlocked
                ? `<div class="fsl-device-lock-overlay">
                    <div class="fsl-lock-icon-circle"><i class="bi bi-lock-fill"></i></div>
                    <span class="badge bg-warning text-dark fw-bold mb-1">${escapeHtml(isRevoked ? '權限已撤銷' : dev.tag)}</span>
                    <div class="text-white-50" style="font-size: 0.74rem;">${isRevoked ? '已撤銷鎖定 • 暫停使用' : '未解鎖 • 尚未啟用'}</div>
                </div>`
                : '';

            let progressHtml = '';
            if (isUnlocked && maxCnt > 0) {
                const pct = Math.min(100, Math.round((usedCnt / maxCnt) * 100));
                progressHtml = `<div class="progress mb-3" style="height: 6px;">
                    <div class="progress-bar ${isExhaust ? 'bg-danger' : 'bg-warning'}" style="width: ${pct}%;"></div>
                </div>`;
            }

            let actionBtnHtml = '';
            if (isUnlocked && !isExhaust && dev.launch_url !== '#') {
                actionBtnHtml = `<a href="${escapeHtml(dev.launch_url)}" class="btn btn-dark text-warning fw-bold w-100 py-2 shadow-sm">
                    <i class="bi ${dev.has_resume ? 'bi-play-circle-fill' : 'bi-box-arrow-up-right'} me-1"></i>
                    ${dev.has_resume ? '繼續未完成探索' : '啟動課程輔具'}
                </a>`;
            } else if (isExhaust) {
                actionBtnHtml = `<button type="button" class="btn btn-outline-danger fw-bold w-100 py-2" disabled>
                    <i class="bi bi-slash-circle me-1"></i>已達最高使用次數 (${maxCnt} 次)
                </button>`;
            } else {
                const btnLabel = isRevoked ? '已撤銷授權（查看說明）' : '未啟用（查看解鎖說明）';
                actionBtnHtml = `<button type="button" class="btn btn-outline-secondary fw-bold w-100 py-2 btn-locked-hint"
                    data-title="${escapeHtml(dev.title)}" data-hint="${escapeHtml(dev.unlock_hint)}">
                    <i class="bi bi-lock-fill me-1"></i>${btnLabel}
                </button>`;
            }

            const completedBadge = (dev.completed_cnt > 0)
                ? `<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle" style="font-size:0.68rem;">已完成 ${dev.completed_cnt} 次</span>`
                : '';

            html += `
            <div class="col-md-6 col-xl-4 device-reveal-item" style="transition-delay: ${idx * 55}ms;">
                <div class="fsl-device-card ${isUnlocked ? 'unlocked' : 'locked'} shadow-sm h-100 d-flex flex-column">
                    <div class="fsl-device-cover">
                        ${coverHtml}
                        <span class="badge bg-dark bg-opacity-75 text-warning border border-warning border-opacity-50 position-absolute top-0 start-0 m-2 font-monospace" style="z-index:4;">#${slotStr}</span>
                        ${statusBadge}
                        ${lockOverlayHtml}
                    </div>
                    <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between ${!isUnlocked ? 'fsl-device-body-muted' : ''}">
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-muted fw-semibold" style="font-size: 0.74rem;">${escapeHtml(dev.subtitle)}</span>
                                ${completedBadge}
                            </div>
                            <h5 class="fw-bold text-dark mb-2">${escapeHtml(dev.title)}</h5>
                            <p class="text-muted small mb-3" style="line-height: 1.55; min-height: 3.1em;">${escapeHtml(dev.desc)}</p>
                        </div>
                        <div class="pt-3 border-top">
                            <div class="d-flex justify-content-between align-items-center small mb-2">
                                <span class="text-muted"><i class="bi bi-arrow-repeat me-1"></i>使用額度</span>
                                <span class="fw-bold ${isUnlocked ? (isExhaust ? 'text-danger' : 'text-primary') : 'text-secondary'}">${quotaBadge}</span>
                            </div>
                            ${progressHtml}
                            ${actionBtnHtml}
                        </div>
                    </div>
                </div>
            </div>`;
        });

        gridContainer.innerHTML = html;

        // 雙重 requestAnimationFrame 確保瀏覽器先繪製初始透明位移狀態，再順滑浮現登場
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                gridContainer.querySelectorAll('.device-reveal-item').forEach(el => {
                    el.classList.add('is-visible');
                });
            });
        });
    }

    // 綁定課程選擇器點擊事件
    document.querySelectorAll('#courseSelectorGroup .fsl-course-pill').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#courseSelectorGroup .fsl-course-pill').forEach(b => b.classList.remove('active'));
            this.classList.add('active');

            currentCourseId = parseInt(this.getAttribute('data-course-id'), 10);
            const cTitle    = this.getAttribute('data-course-title');
            renderCourseDevices(currentCourseId, cTitle);
        });
    });

    // 綁定狀態篩選按鈕（全部 / 已解鎖 / 未解鎖）
    document.querySelectorAll('#deviceStateFilter button[data-filter]').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#deviceStateFilter button[data-filter]').forEach(b => {
                b.classList.remove('btn-warning', 'text-dark', 'active');
                b.classList.add('btn-outline-light');
            });
            this.classList.remove('btn-outline-light');
            this.classList.add('btn-warning', 'text-dark', 'active');

            currentFilter = this.getAttribute('data-filter');
            renderCourseDevices(currentCourseId);
        });
    });

    // 事件委派：點擊未解鎖輔具按鈕顯示提示視窗
    gridContainer.addEventListener('click', function (e) {
        const lockBtn = e.target.closest('.btn-locked-hint');
        if (lockBtn && lockedModal) {
            document.getElementById('lockedModalTitle').textContent = lockBtn.getAttribute('data-title') + '（未啟用）';
            document.getElementById('lockedModalHint').textContent  = lockBtn.getAttribute('data-hint');
            lockedModal.show();
        }
    });

    // 初次載入自動渲染預設課程的輔具並順滑登場
    const initBtn = document.querySelector('#courseSelectorGroup .fsl-course-pill.active');
    if (initBtn) {
        renderCourseDevices(currentCourseId, initBtn.getAttribute('data-course-title'));
    }
});
</script>

<?php include_once '5sl_include_footer.php'; ?>
