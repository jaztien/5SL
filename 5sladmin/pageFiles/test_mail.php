<?php

declare(strict_types=1);

require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_EMAIL');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('PAGE_OPANEL', 6);
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/email.inc.php');
// =========================================================================
// 2. 頁面渲染前資料撈取（模板、課程與梯次分層結構）
// =========================================================================
$tplList = DB->query("
    SELECT arti_id, arti_keycode, arti_title, arti_body
    FROM fsl_articles
    WHERE arti_mode = 3 AND arti_status = 1
    ORDER BY arti_id DESC
") ?: [];

$courseList = DB->query("
    SELECT course_id, course_title
    FROM fsl_courses
    WHERE course_status >= 0
    ORDER BY course_id DESC
") ?: [];

$rawSessions = DB->query("
    SELECT s.sess_id, s.course_id, s.sess_batch, s.sess_altname, s.sess_startdate,
           (SELECT COUNT(DISTINCT e.mb_id)
            FROM fsl_course_enrolls e
            INNER JOIN fsl_members m ON e.mb_id = m.mb_id
            WHERE e.sess_id = s.sess_id
              AND e.enr_status IN (1, 2, 3)
              AND m.mb_status <= 6
              AND m.mb_email IS NOT NULL
              AND m.mb_email <> '') AS active_cnt
    FROM fsl_course_sessions s
    WHERE s.sess_status >= 0
    ORDER BY s.sess_startdate DESC, s.sess_id DESC
") ?: [];


// 依 course_id 分組梯次，供前端選課程後動態切換梯次選單
$sessionsByCourse = [];
foreach ($rawSessions as $s) {
    $cid = (int)$s['course_id'];
    $alt = $s['sess_altname'] ? (' - ' . $s['sess_altname']) : '';
    $dt  = $s['sess_startdate'] ? (' [' . $s['sess_startdate'] . ']') : '';
    $sessionsByCourse[$cid][] = [
        'sess_id' => (int)$s['sess_id'],
        'label'   => "第 {$s['sess_batch']} 梯{$alt}{$dt}（有效報名 {$s['active_cnt']} 人）"
    ];
}

$varSchema = function_exists('_fn_email_get_var_schema') ? _fn_email_get_var_schema() : [];
$autoVarLabels = [];
foreach ($varSchema as $gKey => $gCfg) {
    $isSys = (($gCfg['_meta']['type'] ?? '') === 'system');
    foreach (($gCfg['fields'] ?? []) as $subKey => $fCfg) {
        $fullKey = $isSys ? $subKey : ($gKey . $subKey);
        $autoVarLabels[$fullKey] = $fCfg['label'] ?? $fullKey;
    }
}
?>
<!doctype html>
<html lang="zh-Hant">

<head>
    <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
    <title>人生第五季 Fifth Season Life | 郵件測試工具</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary">
    <div class="app-wrapper">
        <main class="app-main">
            <!-- 頁頭導覽條 -->
            <div class="app-content-header">
                <div class="container-fluid">
                    <div class="row mb-2 align-items-center">
                        <div class="col-sm-6">
                            <h4 class="m-0">郵件發送與佇列測試工具</h4>
                            <h6 class="m-0 fw-light text-muted fs-7 mt-1 mb-n2"><i class="bi bi-arrow-return-right"></i> 單純使用 PHPMailer 進行郵件發送。 </h6>
                        </div>
                        <div class="col-sm-6 small">
                            <ol class="breadcrumb float-sm-end mb-0">
                                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                                <li class="breadcrumb-item">基礎數據&管理工具</li>
                                <li class="breadcrumb-item active">郵件發送&測試工具</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 主要內容區域 -->

            <div class="app-content">
                <div class="container-fluid">
                    <form id="formTestEmail" enctype="multipart/form-data">
                        <input type="hidden" id="ajax_action" name="ajax_action" value="send_test_email">
                        <input type="hidden" id="token" name="token" value="<?= htmlspecialchars($_SESSION['SESS_TOKEN'] ?? '') ?>">
                        <input type="hidden" name="scheduled_at" id="hidden_scheduled_at" value="">

                        <div class="row g-3">
                            <!-- 左側：四種收件人篩選與聯動勾選 -->
                            <div class="col-lg-5">
                                <div class="card card-outline card-primary shadow-sm h-100">
                                    <div class="card-header">
                                        <h5 class="card-title mb-0"><i class="bi bi-people-fill me-1"></i>收件人來源（自動去重合併）</h5>
                                    </div>
                                    <div class="card-body">
                                        <!-- 1. 手動輸入 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">1. 手動輸入 Email（逗號或換行分隔）</label>
                                            <textarea class="form-control" name="manual_emails" id="manual_emails" rows="2"
                                                placeholder="範例：user1@example.com, 王小明 <ming@example.com>"></textarea>
                                        </div>

                                        <hr class="my-3">

                                        <!-- 2. 課程 -> 梯次 -> 報名學員勾選清單 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">2. 依課程梯次篩選報名學員</label>
                                            <div class="row g-2 mb-2">
                                                <div class="col-md-12">
                                                    <select class="form-select" id="select_course">
                                                        <option value="">-- Step 1：先選擇課程 --</option>
                                                        <?php foreach ($courseList as $c): ?>
                                                            <option value="<?= (int)$c['course_id'] ?>">
                                                                <?= htmlspecialchars($c['course_title']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-12">
                                                    <select class="form-select" name="select_session" id="select_session" disabled>
                                                        <option value="">-- Step 2：選擇梯次 --</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- 梯次學員勾選列表容器 -->
                                            <div id="enrolleeListWrapper" class="border rounded bg-light p-2 d-none">
                                                <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                                                    <span class="small fw-bold text-primary" id="enrolleeCountText">已勾選 0 / 0 位學員</span>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-secondary" id="btnCheckAllEnrollees">全選</button>
                                                        <button type="button" class="btn btn-outline-secondary" id="btnUncheckAllEnrollees">全不選</button>
                                                    </div>
                                                </div>
                                                <div id="enrolleeCheckboxList" style="max-height: 190px; overflow-y: auto;"></div>
                                            </div>
                                        </div>

                                        <hr class="my-3">

                                        <!-- 3. 會員等級群組複選 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">3. 依會員等級群組篩選（可複選）</label>
                                            <div class="d-flex flex-wrap gap-2">
                                                <?php
                                                $lvlItems = [
                                                    0 => ['label' => '0 - 全部會員', 'badge' => 'secondary'],
                                                    1 => ['label' => '1 - 一般會員', 'badge' => 'light text-dark border'],
                                                    2 => ['label' => '2 - 進階會員', 'badge' => 'info'],
                                                    3 => ['label' => '3 - 黃金VIP',  'badge' => 'warning text-dark'],
                                                    4 => ['label' => '4 - 黑鑽VIP',  'badge' => 'dark']
                                                ];
                                                foreach ($lvlItems as $val => $info):
                                                ?>
                                                    <div class="form-check form-check-inline m-0">
                                                        <input class="form-check-input chk-level" type="checkbox" name="filter_levels[]" id="lvl_<?= $val ?>" value="<?= $val ?>">
                                                        <label class="form-check-label badge bg-<?= $info['badge'] ?> py-2 px-2" for="lvl_<?= $val ?>" style="cursor:pointer;">
                                                            <?= $info['label'] ?>
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>

                                        <hr class="my-3">

                                        <!-- 4. 指定個別會員複選（Select2 AJAX 搜尋 + #ID 顯示名稱標籤疊加） -->
                                        <div class="mb-2">
                                            <label class="form-label fw-bold">4. 指定個別會員（輸入 ID / 名稱搜尋並疊加）</label>
                                            <select class="form-select" name="filter_members[]" id="filter_members" multiple="multiple"></select>
                                            <div class="form-text">輸入會員編號（如 <code>105</code>）或姓名關鍵字，點選後將以 <code>#ID 顯示名稱</code> 疊加至選取陣列。</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 右側：模板選用、動態替換變數區、郵件內容、附件與排程模式 -->
                            <div class="col-lg-7">
                                <div class="card card-outline card-success shadow-sm h-100">
                                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-1">
                                        <h5 class="card-title mb-0"><i class="bi bi-file-earmark-richtext me-1"></i>郵件內容與動態變數</h5>
                                        <span class="badge bg-light text-dark border">
                                            收件人自動變數：<code>{{member_name}}</code> <code>{{member_id}}</code> <code>{{email}}</code> <code>{{member_level}}</code> <code>{{date}}</code>
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <!-- 模板選擇 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">快速載入郵件模板（fsl_articles 啟用中模板）</label>
                                            <select class="form-select" id="select_template">
                                                <option value="">-- 不套用模板（手動撰寫主旨與內文） --</option>
                                                <?php foreach ($tplList as $tpl): ?>
                                                    <option value="<?= (int)$tpl['arti_id'] ?>"
                                                        data-title="<?= htmlspecialchars($tpl['arti_title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                        data-body="<?= htmlspecialchars($tpl['arti_body'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                        [<?= htmlspecialchars($tpl['arti_keycode'] ?: ('ID:' . $tpl['arti_id'])) ?>] <?= htmlspecialchars($tpl['arti_title']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <!-- 動態偵測到的「模板專屬變數」自動生成填寫區 -->
                                        <div id="customVarsBox" class="alert alert-warning py-2 px-3 mb-3 d-none">
                                            <div class="fw-bold small mb-2">
                                                <i class="bi bi-braces-asterisk me-1"></i>偵測到本模板含有以下專屬動態變數，請填入測試帶入值：
                                            </div>
                                            <div class="row g-2" id="customVarsInputs"></div>
                                        </div>

                                        <!-- 郵件主旨 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">郵件主旨 <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control" name="mail_subject" id="mail_subject"
                                                placeholder="例如：親愛的 {{member_name}}，您的課程開課通知" required>
                                        </div>

                                        <!-- 郵件內文 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">郵件內容（支援 HTML 與動態變數） <span class="text-danger">*</span></label>
                                            <textarea class="form-control" name="mail_body" id="mail_body" rows="7"
                                                placeholder="<p>親愛的 {{member_name}} 您好：</p><p>這是您的系統測試郵件...</p>" required></textarea>
                                        </div>

                                        <!-- 附件上傳 -->
                                        <div class="mb-3">
                                            <label class="form-label fw-bold"><i class="bi bi-paperclip me-1"></i>附加檔案（可多選）</label>
                                            <input type="file" class="form-control" name="mail_attachments[]" id="mail_attachments" multiple>
                                            <div id="attachmentPreview" class="mt-2 d-flex flex-wrap gap-2"></div>
                                        </div>

                                        <!-- 發送模式切換與執行按鈕 -->
                                        <div class="p-3 bg-light rounded border d-flex flex-wrap justify-content-between align-items-center gap-3">
                                            <div>
                                                <span class="fw-bold mb-1 me-4">執行模式切換</span>
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" role="switch" name="wrap_brand" id="wrap_brand" value="1" checked>
                                                    <span class="form-check-label" for="wrap_brand">套用信件外框 <i class="bi bi-question-circle-fill fs-6 text-secondary" data-bs-toggle="tooltip" title="若載入的模板本身已是完整獨立 HTML 版型，系統會自動偵測並避免重複套用兩層外框。"></i></span>
                                                </div>
                                                <hr>
                                                <div class="btn-group" role="group">
                                                    <input type="radio" class="btn-check" name="send_mode" id="mode_instant" value="instant" checked>
                                                    <label class="btn btn-outline-primary" for="mode_instant">
                                                        <i class="bi bi-lightning-charge-fill me-1"></i>即時發送
                                                    </label>

                                                    <input type="radio" class="btn-check" name="send_mode" id="mode_queue" value="queue">
                                                    <label class="btn btn-outline-info" for="mode_queue">
                                                        <i class="bi bi-clock-history me-1"></i>寫入排程佇列
                                                    </label>
                                                </div>
                                                <hr>
                                                <div id="scheduledTimeBadge" class="mt-2 d-none">
                                                    <span class="badge bg-info text-dark">
                                                        <i class="bi bi-alarm me-1"></i>預計發送：<span id="scheduledTimeText">尚未設定</span>
                                                    </span>
                                                    <button type="button" class="btn btn-link btn-sm p-0 ms-1" id="btnEditScheduleTime">修改時間</button>
                                                </div>
                                            </div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <button type="button" class="btn btn-outline-primary btn-lg px-3" id="btnPreviewEmail">
                                                    <i class="bi bi-eye-fill me-1"></i>預覽實際套框效果
                                                </button>
                                                <button type="submit" class="btn btn-success btn-lg px-4" id="btnSubmitSend">
                                                    <i class="bi bi-send-fill me-1"></i>開始執行測試發送
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- 逐筆成功與失敗明細表區塊 -->
                    <div class="card card-outline card-dark shadow-sm mt-4 d-none" id="resultCard">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                            <h5 class="card-title mb-0"><i class="bi bi-list-check me-1"></i>發送結果逐筆明細表</h5>
                            <div class="d-flex gap-2" id="resultSummaryBadges"></div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-striped align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 60px;">#</th>
                                            <th style="width: 110px;">狀態</th>
                                            <th>收件人姓名</th>
                                            <th>Email 信箱</th>
                                            <th>來源群組（去重合併紀錄）</th>
                                            <th>回傳訊息 / 錯誤原因</th>
                                        </tr>
                                    </thead>
                                    <tbody id="resultTableBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 排程發送時間設定 Modal -->
            <div class="modal fade" id="scheduleTimeModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-info text-dark">
                            <h5 class="modal-title fw-bold"><i class="bi bi-calendar-event me-2"></i>設定排程佇列預計發送時間</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label fw-bold">選擇預計發送日期與時間</label>
                                <input type="datetime-local" class="form-control form-control-lg" id="modal_scheduled_input">
                            </div>
                            <div class="mb-2">
                                <span class="small text-muted d-block mb-1">快速帶入時間：</span>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-quick-time" data-mins="5">5 分鐘後</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-quick-time" data-mins="30">30 分鐘後</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-quick-time" data-mins="60">1 小時後</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm btn-quick-time" data-tomorrow="09:00">明日早上 09:00</button>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                            <button type="button" class="btn btn-info fw-bold" id="btnConfirmScheduleTime">確認排程時間</button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 郵件實際套框效果預覽 Modal -->
            <div class="modal fade" id="emailPreviewModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header" style="background-color:#5d079e; color:#ffffff;">
                            <h5 class="modal-title fw-bold">
                                <i class="bi bi-envelope-open-heart me-2"></i>信件實際套框與變數預覽
                            </h5>
                            <div class="ms-auto me-3 btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-light active btn-preview-viewport" data-width="100%">
                                    <i class="bi bi-laptop me-1"></i>電腦版寬度
                                </button>
                                <button type="button" class="btn btn-outline-light btn-preview-viewport" data-width="390px">
                                    <i class="bi bi-phone me-1"></i>手機版寬度
                                </button>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="bg-light px-4 py-2 border-bottom small">
                            <div class="mb-1"><strong>模擬預覽對象：</strong><span id="previewRecipientLabel" class="text-primary">-</span></div>
                            <div><strong>渲染後主旨：</strong><span id="previewSubjectLabel" class="fw-bold text-dark">-</span></div>
                        </div>
                        <div class="modal-body p-0 bg-secondary-subtle d-flex justify-content-center">
                            <iframe id="emailPreviewFrame" style="width:100%; min-height:540px; border:0; background:#fff2fd; transition:width 0.25s ease;"></iframe>
                        </div>
                        <div class="modal-footer">
                            <span class="text-muted small me-auto">提示：此畫面為信件套框與動態變數替換後的實際排版模擬。</span>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">關閉預覽</button>
                        </div>
                    </div>
                </div>
            </div>

        </main>
    </div>
    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script>
        if (window.jQuery) {
            if (!jQuery.isArray) jQuery.isArray = Array.isArray;
            if (!jQuery.isFunction) jQuery.isFunction = function(fn) {
                return typeof fn === 'function';
            };
            if (!jQuery.trim) jQuery.trim = function(s) {
                return s == null ? '' : String(s).trim();
            };
            if (!jQuery.type) jQuery.type = function(obj) {
                return obj == null ? String(obj) : Object.prototype.toString.call(obj).slice(8, -1).toLowerCase();
            };
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.full.min.js"></script>
    <script src="../scriptFiles/adminlte.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script src="../scriptFiles/iframe-state-keeper.js"></script>
    <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>

    <script>
        const TOOL_AJAX_URL = '../funcFiles/tool_act_func.php';
        const SESSIONS_BY_COURSE = <?= json_encode($sessionsByCourse, JSON_UNESCAPED_UNICODE) ?>;
        const SYSTEM_VARS = ['member_name', 'member_id', 'email', 'member_level', 'date'];
        //*************************** *********************************//
        //*************** JAVASCRIPTS FUNCTIONs 全域調用 ***************//
        //*************************** *********************************//
        function doReDirect() {
            window.history.back();
        }

        function doButReset() {
            location.reload(true);
        }
        //**************************** ********************************//
        //***************** jQuery FUNCTIONs 區域調用 ******************//
        //**************************** ********************************//

        $(document).ready(function() {
            // =====================================================================
            // 1. 課程 -> 梯次 -> 報名學員勾選清單三層聯動
            // =====================================================================
            $('#select_course').on('change', function() {
                const cid = $(this).val();
                const $sess = $('#select_session').empty();
                $('#enrolleeListWrapper').addClass('d-none');
                $('#enrolleeCheckboxList').empty();

                if (!cid || !SESSIONS_BY_COURSE[cid] || SESSIONS_BY_COURSE[cid].length === 0) {
                    $sess.append('<option value="">-- 無可用梯次 --</option>').prop('disabled', true);
                    return;
                }

                $sess.append('<option value="">-- Step 2：請選擇梯次 --</option>').prop('disabled', false);
                SESSIONS_BY_COURSE[cid].forEach(s => {
                    $sess.append(`<option value="${s.sess_id}">${escapeHtml(s.label)}</option>`);
                });
            });

            $('#select_session').on('change', function() {
                const sessId = $(this).val();
                const $wrapper = $('#enrolleeListWrapper');
                const $listBox = $('#enrolleeCheckboxList').empty();

                if (!sessId) {
                    $wrapper.addClass('d-none');
                    return;
                }

                $wrapper.removeClass('d-none');
                $listBox.html('<div class="text-center text-muted py-3"><span class="spinner-border spinner-border-sm me-1"></span>載入梯次報名學員中...</div>');

                $.ajax({
                    url: TOOL_AJAX_URL,
                    type: 'GET', // 查詢類改用 GET，避免重導向遺失參數
                    data: {
                        ajax_action: 'get_session_enrollees',
                        sess_id: sessId,
                        token: typeof getTokenVal === 'function' ? getTokenVal() : ''
                    },
                    dataType: 'json',
                    success: function(res) {
                        $listBox.empty();
                        if (!res || res.done !== 1) {
                            const errTxt = (res && (res.msgStr || res.msg)) ? (res.msgStr || res.msg) : '載入學員失敗';
                            $listBox.html(`<div class="text-danger small py-2 text-center">${escapeHtml(errTxt)}</div>`);
                            return;
                        }
                        if (!res.list || res.list.length === 0) {
                            $listBox.html('<div class="text-muted small py-2 text-center">此梯次目前尚無有效報名學員</div>');
                            updateEnrolleeCount();
                            return;
                        }

                        res.list.forEach(stu => {
                            const disabledAttr = stu.can_send ? 'checked' : 'disabled';
                            const rowMutedCls = stu.can_send ? '' : 'text-muted opacity-75';
                            $listBox.append(`
                        <div class="form-check py-1 border-bottom ${rowMutedCls}">
                            <input class="form-check-input chk-enrollee" type="checkbox" name="enrollee_mb_ids[]"
                                   value="${stu.mb_id}" id="enr_mb_${stu.mb_id}" ${disabledAttr}>
                            <label class="form-check-label small d-flex justify-content-between align-items-center w-100" for="enr_mb_${stu.mb_id}" style="cursor:pointer;">
                                <span><strong>#${stu.mb_id} ${escapeHtml(stu.name)}</strong> <span class="text-muted">&lt;${escapeHtml(stu.email)}&gt;</span></span>
                                <span class="badge bg-secondary-subtle text-dark border">${escapeHtml(stu.level_name)}</span>
                            </label>
                        </div>
                    `);
                        });
                        updateEnrolleeCount();
                    },
                    error: function(xhr) {
                        const raw = (xhr.responseText || '').replace(/<[^>]+>/g, ' ').trim().substring(0, 200);
                        $listBox.html(`<div class="text-danger small py-2">載入錯誤 (HTTP ${xhr.status})：${escapeHtml(raw)}</div>`);
                    }
                });
            });


            $(document).on('change', '.chk-enrollee', updateEnrolleeCount);
            $('#btnCheckAllEnrollees').on('click', function() {
                $('.chk-enrollee').prop('checked', true);
                updateEnrolleeCount();
            });
            $('#btnUncheckAllEnrollees').on('click', function() {
                $('.chk-enrollee').prop('checked', false);
                updateEnrolleeCount();
            });

            function updateEnrolleeCount() {
                const total = $('.chk-enrollee').length;
                const checked = $('.chk-enrollee:checked').length;
                $('#enrolleeCountText').text(`已勾選 ${checked} / ${total} 位學員`);
            }

            // =====================================================================
            // 2. Select2 會員 AJAX 搜尋與 #ID 顯示名稱疊加標籤
            // =====================================================================
            if ($.fn.select2) {
                $('#filter_members').select2({
                    theme: 'bootstrap-5',
                    width: '100%',
                    placeholder: '請輸入會員 ID 或顯示名稱搜尋...',
                    allowClear: true,
                    minimumInputLength: 1, // 至少輸入 1 個字元才觸發 AJAX 搜尋
                    language: {
                        inputTooShort: function() {
                            return '請輸入至少 1 個字元（會員 ID、姓名或 Email）進行搜尋...';
                        },
                        searching: function() {
                            return '搜尋會員中...';
                        },
                        noResults: function() {
                            return '查無符合條件的會員';
                        }
                    },
                    ajax: {
                        url: TOOL_AJAX_URL,
                        type: 'POST',
                        dataType: 'json',
                        delay: 250,
                        data: function(params) {
                            return {
                                token: getTokenVal(),
                                ajax_action: 'search_members',
                                q: params.term || ''
                            };
                        },
                        processResults: function(data) {
                            return {
                                results: data.results || []
                            };
                        },
                        cache: true
                    },
                    templateResult: function(item) {
                        if (item.loading) return item.text;
                        return $('<span>').text(item.full || item.text);
                    },
                    templateSelection: function(item) {
                        return item.text;
                    }
                });

            }

            // =====================================================================
            // 3. 模板載入 + 自動偵測模板專屬動態變數並生成輸入框
            // =====================================================================
            $('#select_template').on('change', function() {
                const $opt = $(this).find(':selected');
                if (!$opt.val()) {
                    scanTemplateVariables();
                    return;
                }
                const tplTitle = $opt.attr('data-title') || '';
                const tplBody = $opt.attr('data-body') || '';

                $('#mail_subject').val(tplTitle);
                $('#mail_body').val(tplBody);

                if (typeof tinymce !== 'undefined' && tinymce.get('mail_body')) {
                    tinymce.get('mail_body').setContent(tplBody);
                }
                scanTemplateVariables();
            });

            $('#mail_subject, #mail_body').on('input change', scanTemplateVariables);

            // 系統可自動從資料庫萃取真實資料的變數對照表
            const AUTO_VAR_LABELS = <?= json_encode($autoVarLabels, JSON_UNESCAPED_UNICODE) ?>;

            // 無論「先選模板」或「先選課程/梯次」，皆同步刷新變數狀態
            $('#select_template').on('change', function() {
                const $opt = $(this).find(':selected');
                if ($opt.val()) {
                    const tplTitle = $opt.attr('data-title') || '';
                    const tplBody = $opt.attr('data-body') || '';
                    $('#mail_subject').val(tplTitle);
                    $('#mail_body').val(tplBody);
                    if (typeof tinymce !== 'undefined' && tinymce.get('mail_body')) {
                        tinymce.get('mail_body').setContent(tplBody);
                    }
                }
                scanTemplateVariables();
            });

            $('#mail_subject, #mail_body, #select_course, #select_session').on('input change', scanTemplateVariables);

            function scanTemplateVariables() {
                const combined = ($('#mail_subject').val() || '') + ' ' + ($('#mail_body').val() || '');
                const regex = /\{\{([a-zA-Z0-9_]+)\}\}/g;
                const autoFound = new Set();
                const manualFound = new Set();
                let match;

                while ((match = regex.exec(combined)) !== null) {
                    const v = match[1];
                    if (AUTO_VAR_LABELS[v]) {
                        autoFound.add(v);
                    } else {
                        manualFound.add(v);
                    }
                }

                const $box = $('#customVarsBox');
                const $inputs = $('#customVarsInputs');

                if (autoFound.size === 0 && manualFound.size === 0) {
                    $box.addClass('d-none');
                    $inputs.empty();
                    return;
                }

                // 保留已手動輸入的值
                const prevVals = {};
                $inputs.find('input').each(function() {
                    prevVals[$(this).data('var')] = $(this).val();
                });

                $inputs.empty();
                const hasSession = !!$('#select_session').val();

                // 1. 顯示「系統自動帶入真實資料」的綠色確認標籤
                if (autoFound.size > 0) {
                    let badgesHtml = '<div class="col-12 mb-1"><span class="small fw-bold text-success"><i class="bi bi-check-circle-fill me-1"></i>以下變數將自動帶入真實資料：</span><div class="d-flex flex-wrap gap-1 mt-1">';
                    autoFound.forEach(v => {
                        const isCourseVar = ['course_title', 'sess_batch', 'sess_altname', 'sess_startdate'].includes(v);
                        if (isCourseVar && !hasSession) {
                            badgesHtml += `<span class="badge bg-danger-subtle text-danger border">⚠️ {{${escapeHtml(v)}}}（尚未選擇課程梯次，將帶入空值）</span>`;
                        } else {
                            badgesHtml += `<span class="badge bg-success-subtle text-success border">✔ {{${escapeHtml(v)}}} → ${escapeHtml(AUTO_VAR_LABELS[v])}</span>`;
                        }
                    });
                    badgesHtml += '</div></div>';
                    $inputs.append(badgesHtml);
                }

                // 2. 僅針對「無法自動推導的變數」生成手動統一填寫框
                if (manualFound.size > 0) {
                    $inputs.append('<div class="col-12 mt-1"><span class="small fw-bold text-dark"><i class="bi bi-pencil-square me-1"></i>以下變數需統一指定內容：</span></div>');
                    manualFound.forEach(v => {
                        const oldVal = prevVals[v] || '';
                        $inputs.append(`
                    <div class="col-md-6">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text font-monospace bg-white">{{${escapeHtml(v)}}}</span>
                            <input type="text" class="form-control" name="custom_vars[${escapeHtml(v)}]"
                                   data-var="${escapeHtml(v)}" value="${escapeHtml(oldVal)}"
                                   placeholder="請輸入 ${escapeHtml(v)} 的帶入內容" required>
                        </div>
                    </div>
                `);
                    });
                }

                $box.removeClass('d-none');
            }

            // =====================================================================
            // 4. 寫入排程佇列時間彈窗（Modal）控制（未確認即取消時自動退回「即時發送」）
            // =====================================================================
            const scheduleModalEl = document.getElementById('scheduleTimeModal');
            const scheduleModal = scheduleModalEl ? new bootstrap.Modal(scheduleModalEl) : null;

            function formatDatetimeLocal(dateObj) {
                const pad = n => String(n).padStart(2, '0');
                return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
            }

            // 切換至「寫入排程佇列」時開啟時間設定視窗
            $('#mode_queue').on('change', function() {
                if ($(this).is(':checked')) {
                    if (!$('#hidden_scheduled_at').val()) {
                        const d = new Date(Date.now() + 10 * 60000); // 預設 10 分鐘後
                        $('#modal_scheduled_input').val(formatDatetimeLocal(d));
                    }
                    if (scheduleModal) scheduleModal.show();
                }
            });

            // 切換回「即時發送」時清空排程時間並隱藏標籤
            $('#mode_instant').on('change', function() {
                if ($(this).is(':checked')) {
                    $('#hidden_scheduled_at').val('');
                    $('#scheduledTimeBadge').addClass('d-none');
                }
            });

            // 監聽 Modal 關閉事件：若尚未確認設定時間（hidden_scheduled_at 為空），自動退回「即時發送」
            if (scheduleModalEl) {
                scheduleModalEl.addEventListener('hidden.bs.modal', function() {
                    if ($('#mode_queue').is(':checked') && !$('#hidden_scheduled_at').val()) {
                        $('#mode_instant').prop('checked', true).trigger('change');
                    }
                });
            }

            $('#btnEditScheduleTime').on('click', function() {
                if (scheduleModal) scheduleModal.show();
            });

            $('.btn-quick-time').on('click', function() {
                const mins = $(this).data('mins');
                const tomorrow = $(this).data('tomorrow');
                let d = new Date();
                if (mins) {
                    d = new Date(Date.now() + parseInt(mins, 10) * 60000);
                } else if (tomorrow) {
                    d.setDate(d.getDate() + 1);
                    const [hh, mm] = String(tomorrow).split(':');
                    d.setHours(parseInt(hh, 10), parseInt(mm, 10), 0, 0);
                }
                $('#modal_scheduled_input').val(formatDatetimeLocal(d));
            });

            $('#btnConfirmScheduleTime').on('click', function() {
                const val = $('#modal_scheduled_input').val();
                if (!val) {
                    alert('請選擇預計發送的日期與時間！');
                    return;
                }
                const formatted = val.replace('T', ' ') + ':00';
                $('#hidden_scheduled_at').val(formatted);
                $('#scheduledTimeText').text(formatted);
                $('#scheduledTimeBadge').removeClass('d-none');
                if (scheduleModal) scheduleModal.hide();
            });


            // =====================================================================
            // 5. 等級群組互斥、附件預覽與 AJAX 表單送出
            // =====================================================================
            $('#lvl_0').on('change', function() {
                const isAll = $(this).is(':checked');
                $('.chk-level').not('#lvl_0').prop('disabled', isAll);
                if (isAll) $('.chk-level').not('#lvl_0').prop('checked', false);
            });

            $('#mail_attachments').on('change', function() {
                const $preview = $('#attachmentPreview').empty();
                Array.from(this.files || []).forEach(f => {
                    const sizeKB = (f.size / 1024).toFixed(1);
                    $preview.append(`<span class="badge bg-secondary-subtle text-dark border px-2 py-1"><i class="bi bi-file-earmark me-1"></i>${escapeHtml(f.name)} (${sizeKB} KB)</span>`);
                });
            });

            $('#formTestEmail').on('submit', function(e) {
                e.preventDefault();

                // 若選了佇列模式卻還沒確認時間，直接彈出時間設定視窗
                if ($('#mode_queue').is(':checked') && !$('#hidden_scheduled_at').val()) {
                    const d = new Date(Date.now() + 10 * 60000);
                    $('#modal_scheduled_input').val(formatDatetimeLocal(d));
                    if (scheduleModal) scheduleModal.show();
                    return;
                }

                if (typeof tinymce !== 'undefined' && tinymce.get('mail_body')) {
                    tinymce.triggerSave();
                }

                const formData = new FormData(this);
                // 帶入全站動態 CSRF Token 驗證值
                if (typeof getTokenVal === 'function') {
                    formData.set('token', getTokenVal());
                }
                const $btn = $('#btnSubmitSend');
                const origHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>處理中...');
                $.ajax({
                    url: TOOL_AJAX_URL,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    mask: {
                        title: '發送測試或指定條件郵件中，請稍候！...',
                        desc: '系統正在進行操作運行，請勿關閉視窗。'
                    },
                    success: function(res) {
                        $btn.prop('disabled', false).html(origHtml);
                        if (!res || res.done !== 1) {
                            const errMsg = (res && (res.msgStr || res.msg || res.error)) ?
                                (res.msgStr || res.msg || res.error) :
                                ('執行失敗：' + JSON.stringify(res));
                            alert(errMsg);
                            return;
                        }
                        const modeLabel = res.mode === 'queue' ? '佇列寫入模式' : '即時發送模式';
                        $('#resultSummaryBadges').html(`
                    <span class="badge bg-primary">${modeLabel}</span>
                    <span class="badge bg-dark">去重後總計：${res.total} 筆</span>
                    <span class="badge bg-success">成功：${res.successCount} 筆</span>
                    <span class="badge bg-danger">失敗：${res.failCount} 筆</span>
                `);

                        const $tbody = $('#resultTableBody').empty();
                        (res.details || []).forEach((row, idx) => {
                            const statusBadge = row.status === 1 ?
                                '<span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>成功</span>' :
                                '<span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>失敗</span>';

                            $tbody.append(`
                        <tr class="${row.status === 1 ? '' : 'table-danger'}">
                            <td>${idx + 1}</td>
                            <td>${statusBadge}</td>
                            <td class="fw-bold">${escapeHtml(row.name)}</td>
                            <td><code>${escapeHtml(row.email)}</code></td>
                            <td><small class="text-muted">${escapeHtml(row.source)}</small></td>
                            <td>${escapeHtml(row.msg)}</td>
                        </tr>
                    `);
                        });

                        $('#resultCard').removeClass('d-none');
                        $('html, body').animate({
                            scrollTop: $('#resultCard').offset().top - 20
                        }, 300);
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false).html(origHtml);
                        alert('伺服器連線錯誤（HTTP ' + xhr.status + '）：\n' + (xhr.responseText || '').substring(0, 500));
                    }
                });
            });

            function escapeHtml(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // =====================================================================
            // 6. 即時預覽實際套框效果（Modal + iframe 隔離渲染）
            // =====================================================================
            const emailPreviewModalEl = document.getElementById('emailPreviewModal');
            const emailPreviewModal = emailPreviewModalEl ? new bootstrap.Modal(emailPreviewModalEl) : null;

            $('#btnPreviewEmail').on('click', function() {
                if (typeof tinymce !== 'undefined' && tinymce.get('mail_body')) {
                    tinymce.triggerSave();
                }

                const formData = new FormData(document.getElementById('formTestEmail'));
                formData.set('ajax_action', 'preview_email');
                if (typeof getTokenVal === 'function') {
                    formData.set('token', getTokenVal());
                }

                const $btn = $(this);
                const origHtml = $btn.html();
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>產生預覽中...');

                $.ajax({
                    url: TOOL_AJAX_URL,
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function(res) {
                        $btn.prop('disabled', false).html(origHtml);
                        if (!res || res.done !== 1) {
                            alert(res && (res.msgStr || res.msg) ? (res.msgStr || res.msg) : '預覽產生失敗');
                            return;
                        }

                        $('#previewRecipientLabel').text(res.preview_to || '預覽範例收件人');
                        $('#previewSubjectLabel').text(res.subject || '');

                        // 寫入 iframe 獨立渲染，確保紫韻外框樣式 100% 還原且不污染後台頁面
                        const frame = document.getElementById('emailPreviewFrame');
                        if (frame) {
                            const doc = frame.contentDocument || frame.contentWindow.document;
                            doc.open();
                            doc.write('<!DOCTYPE html><html lang="zh-Hant-TW"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head><body style="margin:0; padding:0; background-color:#fff2fd;">' + (res.html || '') + '</body></html>');
                            doc.close();
                        }

                        if (emailPreviewModal) {
                            emailPreviewModal.show();
                        }
                    },
                    error: function(xhr) {
                        $btn.prop('disabled', false).html(origHtml);
                        alert('預覽連線錯誤（HTTP ' + xhr.status + '）');
                    }
                });
            });

            // 切換電腦版 / 手機版預覽寬度
            $('.btn-preview-viewport').on('click', function() {
                $('.btn-preview-viewport').removeClass('active btn-light').addClass('btn-outline-light');
                $(this).removeClass('btn-outline-light').addClass('active btn-light');
                const targetW = $(this).data('width') || '100%';
                $('#emailPreviewFrame').css('width', targetW);
            });

        });
    </script>
</body>

</html>