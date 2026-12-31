<?php
/**
 * 5sladmin/includeFiles/recipient_picker.inc.php
 * 全站共用「六大互斥收件／發送對象選擇器」組件
 */

if (!function_exists('_rcpt_db')) {
    function _rcpt_db()
    {
        try {
            if (is_object(DB)) return DB;
        } catch (\Throwable $e) {
        }
        return $GLOBALS['DB'] ?? null;
    }
}

/**
 * 依據單一 fsl_eligibility_rules 規則篩選出符合條件的會員清單
 */
function _rcpt_query_members_by_rule($db, int $eruleId): array
{
    if (!$db || $eruleId <= 0) return [];
    $rule = $db->row("SELECT * FROM fsl_eligibility_rules WHERE erule_id = ? AND erule_target_type = 9 AND erule_status = 1", [$eruleId]);
    if (!$rule) return [];

    $rType = trim((string)$rule['erule_type']);
    $rOp   = strtoupper(trim((string)$rule['erule_operator']));
    $rVal  = trim((string)$rule['erule_val']);

    $sql    = "SELECT m.mb_id, m.mb_name, m.mb_email, m.mb_level, m.mb_gender, m.mb_city FROM fsl_members m WHERE m.mb_status <= 6";
    $params = [];

    if ($rType === 'mb_level') {
        $list = array_values(array_filter(array_map('intval', explode(',', $rVal))));
        if (!empty($list)) {
            $ph     = implode(',', array_fill(0, count($list), '?'));
            $sql   .= ($rOp === 'NOT IN') ? " AND m.mb_level NOT IN ({$ph})" : " AND m.mb_level IN ({$ph})";
            $params = $list;
        }
    } elseif ($rType === 'gender') {
        $sql   .= " AND m.mb_gender = ?";
        $params = [$rVal];
    } elseif ($rType === 'city') {
        $list = array_values(array_filter(array_map('trim', explode(',', $rVal))));
        if (!empty($list)) {
            $ph     = implode(',', array_fill(0, count($list), '?'));
            $sql   .= " AND m.mb_city IN ({$ph})";
            $params = $list;
        }
    } elseif ($rType === 'total_spent') {
        $minSpent = (float)$rVal;
        $sql     .= " AND (SELECT COALESCE(SUM(o.ord_total), 0) FROM fsl_orders o WHERE o.mb_id = m.mb_id AND o.ord_status IN (2,3,4)) >= ?";
        $params   = [$minSpent];
    }

    return $db->query($sql . " ORDER BY m.mb_id ASC", $params) ?: [];
}

/**
 * 1. 前端 HTML 渲染器（支援動態前綴 ID 與屏蔽指定模式）
 *
 * @param array $cfg 設定參數：
 *   - 'prefix'        (string) 元件 ID 與欄位前綴，預設 'rcpt_'（同頁多組時請設不同前綴）
 *   - 'allowed_modes' (array)  開放的模式編號，預設 [1, 2, 3, 4, 5, 6]
 *   - 'default_mode'  (int)    預設選取的模式，預設為 allowed_modes 第一項
 *   - 'ajax_url'      (string) 處理選單聯動的 AJAX 端點，預設 '../funcFiles/tool_act_func.php'
 */
function fsl_render_recipient_picker(array $cfg = []): string
{
    $db           = _rcpt_db();
    $prefix       = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($cfg['prefix'] ?? 'rcpt_'));
    $allowedModes = array_values(array_intersect([1, 2, 3, 4, 5, 6], array_map('intval', $cfg['allowed_modes'] ?? [1, 2, 3, 4, 5, 6])));
    if (empty($allowedModes)) $allowedModes = [2];

    $defaultMode = in_array((int)($cfg['default_mode'] ?? 0), $allowedModes, true)
        ? (int)$cfg['default_mode']
        : $allowedModes[0];
    $ajaxUrl     = htmlspecialchars((string)($cfg['ajax_url'] ?? '../funcFiles/tool_act_func.php'), ENT_QUOTES, 'UTF-8');

    $modeLabels = [
        1 => '1. 後台管理人員',
        2 => '2. 指定會員（單複選皆可）',
        3 => '3. 以會員等級篩選（複選）',
        4 => '4. 以課程學員篩選（不限梯次）',
        5 => '5. 以課程＋梯次學員篩選',
        6 => '6. 其他（依照資格規則篩選）'
    ];

    // 預載基礎下拉資料（僅在該模式有開放時查詢）
    $admins  = ($db && in_array(1, $allowedModes, true))
        ? ($db->query("SELECT ad_id, ad_name, ad_email FROM fsl_administrator WHERE ad_status = 1 ORDER BY ad_id ASC") ?: [])
        : [];
    $courses = ($db && (in_array(4, $allowedModes, true) || in_array(5, $allowedModes, true)))
        ? ($db->query("SELECT course_id, course_title FROM fsl_courses WHERE course_status != 9 ORDER BY course_id DESC") ?: [])
        : [];
    $rules   = ($db && in_array(6, $allowedModes, true))
        ? ($db->query("SELECT erule_id, erule_title, erule_type, erule_operator, erule_val FROM fsl_eligibility_rules WHERE erule_target_type = 9 AND erule_status = 1 ORDER BY erule_sort ASC, erule_id ASC") ?: [])
        : [];

    $containerId = $prefix . 'picker_box';
    ob_start();
    ?>
    <div class="fsl-rcpt-picker border rounded-3 p-3 bg-light-subtle" id="<?= $containerId ?>"
         data-prefix="<?= $prefix ?>" data-ajax-url="<?= $ajaxUrl ?>">

        <!-- 頂部：互斥模式選擇列（只顯示 allowed_modes 開放的選項） -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-3 border-bottom">
            <div class="fw-bold text-dark">
                <i class="bi bi-people-fill text-primary me-1"></i>選擇收件對象來源（單一條件模式）
            </div>
            <span class="badge text-bg-primary px-3 py-2" id="<?= $prefix ?>preview_badge">尚未選取對象</span>
        </div>

        <div class="row g-2 mb-3">
            <?php foreach ($allowedModes as $m):
                $radioId = "{$prefix}mode_radio_{$m}";
                $checked = ($m === $defaultMode) ? 'checked' : '';
            ?>
            <div class="col-md-4 col-sm-6">
                <label class="d-flex align-items-center gap-2 p-2 border rounded-2 bg-white cursor-pointer h-100 rcpt-mode-card <?= $checked ? 'border-primary bg-primary-subtle' : '' ?>" for="<?= $radioId ?>">
                    <input class="form-check-input mt-0 rcpt-mode-radio" type="radio"
                           name="<?= $prefix ?>mode" id="<?= $radioId ?>" value="<?= $m ?>" <?= $checked ?>>
                    <span class="small fw-semibold"><?= htmlspecialchars($modeLabels[$m], ENT_QUOTES, 'UTF-8') ?></span>
                </label>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- 六大互斥條件面板（同一時間僅啟用一個面板，其餘自動停用不送出） -->
        <div class="rcpt-panels-wrap">

            <?php if (in_array(1, $allowedModes, true)): ?>
            <!-- 模式 1：後台管理人員 -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="1">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label fw-bold mb-0">勾選後台管理人員（可複選）</label>
                    <button type="button" class="btn btn-outline-secondary btn-sm rcpt-btn-checkall" data-target=".<?= $prefix ?>adm-chk">全選 / 取消</button>
                </div>
                <div class="row g-2" style="max-height:200px; overflow-y:auto;">
                    <?php foreach ($admins as $adm): ?>
                    <div class="col-md-4 col-sm-6">
                        <div class="form-check">
                            <input class="form-check-input <?= $prefix ?>adm-chk rcpt-watch" type="checkbox"
                                   name="<?= $prefix ?>admin_ids[]" id="<?= $prefix ?>adm_<?= (int)$adm['ad_id'] ?>"
                                   value="<?= (int)$adm['ad_id'] ?>">
                            <label class="form-check-label small" for="<?= $prefix ?>adm_<?= (int)$adm['ad_id'] ?>">
                                <?= htmlspecialchars($adm['ad_name'], ENT_QUOTES, 'UTF-8') ?>
                                <span class="text-muted">(<?= htmlspecialchars($adm['ad_email'] ?: '無信箱', ENT_QUOTES, 'UTF-8') ?>)</span>
                            </label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(2, $allowedModes, true)): ?>
            <!-- 模式 2：指定會員（鍵入搜尋複選） -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="2">
                <label class="form-label fw-bold" for="<?= $prefix ?>mb_search_input">搜尋並加入指定會員（輸入姓名、暱稱、Email 或會員編號）</label>
                <div class="position-relative mb-2">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="text" class="form-control rcpt-mb-search" id="<?= $prefix ?>mb_search_input"
                               placeholder="請輸入關鍵字搜尋會員..." autocomplete="off">
                    </div>
                    <div class="list-group position-absolute w-100 shadow-sm mt-1 d-none rcpt-search-dropdown"
                         id="<?= $prefix ?>mb_search_results" style="z-index:1050; max-height:220px; overflow-y:auto;"></div>
                </div>
                <div class="small text-muted mb-1">已選取的會員名單（點擊 × 可移除）：</div>
                <div class="d-flex flex-wrap gap-2 p-2 border rounded-2 bg-light min-h-40 rcpt-selected-tags" id="<?= $prefix ?>mb_tags_box">
                    <span class="text-muted small rcpt-empty-tip">尚未加入任何會員</span>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(3, $allowedModes, true)): ?>
            <!-- 模式 3：以會員等級篩選（複選，含全體有效會員） -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="3">
                <label class="form-label fw-bold mb-2">勾選目標會員等級（可複選）</label>
                <div class="d-flex flex-wrap gap-3">
                    <div class="form-check">
                        <input class="form-check-input rcpt-lvl-all rcpt-watch" type="checkbox"
                               name="<?= $prefix ?>levels[]" id="<?= $prefix ?>lvl_0" value="0">
                        <label class="form-check-label fw-bold text-primary" for="<?= $prefix ?>lvl_0">全體有效會員</label>
                    </div>
                    <?php
                    $levels = [1 => '一般會員', 2 => '進階會員', 3 => '黃金VIP', 4 => '黑鑽VIP'];
                    foreach ($levels as $lvCode => $lvName):
                    ?>
                    <div class="form-check">
                        <input class="form-check-input rcpt-lvl-item rcpt-watch" type="checkbox"
                               name="<?= $prefix ?>levels[]" id="<?= $prefix ?>lvl_<?= $lvCode ?>" value="<?= $lvCode ?>">
                        <label class="form-check-label" for="<?= $prefix ?>lvl_<?= $lvCode ?>"><?= $lvName ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(4, $allowedModes, true)): ?>
            <!-- 模式 4：以課程學員篩選（不限梯次） -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="4">
                <label class="form-label fw-bold" for="<?= $prefix ?>course_all_sel">選擇課程（將自動納入該課程所有梯次已報名有效學員）</label>
                <select class="form-select rcpt-watch" name="<?= $prefix ?>course_id_all" id="<?= $prefix ?>course_all_sel">
                    <option value="">-- 請選擇課程 --</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['course_id'] ?>"><?= htmlspecialchars($c['course_title'], ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <?php if (in_array(5, $allowedModes, true)): ?>
            <!-- 模式 5：課程 -> 梯次 -> 該梯次有效學員動態三層聯動 -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="5">
                <div class="row g-2 mb-3">
                    <div class="col-md-12">
                        <label class="form-label fw-bold" for="<?= $prefix ?>course_cascade_sel">1. 選擇課程</label>
                        <select class="form-select rcpt-cascade-course" name="<?= $prefix ?>course_id_sess" id="<?= $prefix ?>course_cascade_sel">
                            <option value="">-- 請先選擇課程 --</option>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= (int)$c['course_id'] ?>"><?= htmlspecialchars($c['course_title'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-bold" for="<?= $prefix ?>sess_cascade_sel">2. 選擇開課梯次</label>
                        <select class="form-select rcpt-cascade-sess" name="<?= $prefix ?>sess_id" id="<?= $prefix ?>sess_cascade_sel" disabled>
                            <option value="">-- 請先選擇課程 --</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small">3. 勾選本梯次有效學員（預設全選，可自行取消個別學員）</span>
                    <button type="button" class="btn btn-outline-secondary btn-sm rcpt-btn-checkall" data-target=".<?= $prefix ?>sess-stu-chk">全選 / 取消</button>
                </div>
                <div class="border rounded-2 p-2 bg-light row g-2 mx-0 rcpt-sess-students-box" id="<?= $prefix ?>sess_students_box" style="max-height:210px; overflow-y:auto;">
                    <div class="col-12 text-muted small">請先選擇課程與梯次以載入學員名單...</div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (in_array(6, $allowedModes, true)): ?>
            <!-- 模式 6：依照 fsl_eligibility_rules 資格規則篩選 -->
            <div class="rcpt-panel border rounded-2 p-3 bg-white" data-mode="6">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <label class="form-label fw-bold mb-0" for="<?= $prefix ?>erule_sel">選擇資格篩選條件（來源：fsl_eligibility_rules，類型：9-emailto）</label>
                    <button type="button" class="btn btn-outline-primary btn-sm rcpt-btn-manage-erules" data-ajax-url="<?= $ajaxUrl ?>">
                        <i class="bi bi-sliders me-1"></i>管理篩選規則（新增 / 編輯 / 刪除）
                    </button>
                </div>
                <select class="form-select rcpt-watch rcpt-erule-select" name="<?= $prefix ?>erule_id" id="<?= $prefix ?>erule_sel">
                    <option value="">-- 請選擇預設篩選規則 --</option>
                    <?php foreach ($rules as $rl):
                        $label = trim((string)($rl['erule_title'] ?? ''));
                        if ($label === '') {
                            $label = "規則 #{$rl['erule_id']}（{$rl['erule_type']} {$rl['erule_operator']} {$rl['erule_val']}）";
                        }
                    ?>
                        <option value="<?= (int)$rl['erule_id'] ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

        </div>
    </div>

    <?php
    // 全頁僅渲染一次「收件對象資格規則管理 Modal」
    static $eruleModalRendered = false;
    if (in_array(6, $allowedModes, true) && !$eruleModalRendered):
        $eruleModalRendered = true;
    ?>
    <div class="modal fade" id="fslEruleManagerModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background-color:#5d079e; color:#ffffff;">
                    <h5 class="modal-title fw-bold"><i class="bi bi-funnel-fill me-2"></i>收件對象資格篩選規則管理（9-emailto）</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- 新增 / 編輯表單區（改用 div 避免與外層頁面 form 產生巢狀衝突） -->
                    <div id="fslEruleForm" class="p-3 border rounded-3 bg-light mb-3">
                        <input type="hidden" name="erule_id" id="fsl_erule_id" value="0">
                        <div class="fw-bold text-primary mb-2" id="fslEruleFormTitle">新增篩選規則</div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold mb-1">規則顯示名稱 <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="erule_title" id="fsl_erule_title" placeholder="例如：累積消費滿萬元 VIP 會員">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">條件欄位類型 <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" name="erule_type" id="fsl_erule_type">
                                    <option value="mb_level">會員等級 (mb_level)</option>
                                    <option value="total_spent">累積消費金額 (total_spent)</option>
                                    <option value="gender">會員性別 (gender)</option>
                                    <option value="city">居住縣市 (city)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-1">比對運算子</label>
                                <select class="form-select form-select-sm" name="erule_operator" id="fsl_erule_operator">
                                    <option value="IN">包含於 (IN)</option>
                                    <option value="NOT IN">排除 (NOT IN)</option>
                                    <option value="=">等於 (=)</option>
                                    <option value=">=">大於等於 (&gt;=)</option>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-bold mb-1">條件比對值 <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="erule_val" id="fsl_erule_val" placeholder="等級填 3,4｜金額填 10000｜性別填 F 或 M｜縣市填 台北市,新北市">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold mb-1">排序權重</label>
                                <input type="number" class="form-control form-control-sm" name="erule_sort" id="fsl_erule_sort" value="10">
                            </div>
                            <div class="col-md-2 d-flex align-items-end gap-1">
                                <button type="button" class="btn btn-primary btn-sm w-100 fw-bold" id="fslBtnSaveErule">儲存</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="fslBtnResetErule" title="重置為新增模式">重置</button>
                            </div>
                        </div>
                    </div>

                    <!-- 現有規則列表 -->
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:60px;">排序</th>
                                    <th>規則名稱</th>
                                    <th>條件定義</th>
                                    <th style="width:120px;" class="text-end">操作</th>
                                </tr>
                            </thead>
                            <tbody id="fslEruleTableBody">
                                <tr><td colspan="4" class="text-center text-muted py-3">載入中...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">關閉視窗</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();

}

/**
 * 2. 後端統一收件對象解析器（將前端送來的表單資料解析為標準會員/管理員清單）
 *
 * @param array  $postData 傳入 $_POST
 * @param string $prefix   與 fsl_render_recipient_picker() 相同的 prefix
 * @return array           ['mode' => int, 'mb_ids' => int[], 'admins' => array[], 'members' => array[], 'emails' => array[]]
 */
function fsl_resolve_picked_recipients(array $postData, string $prefix = 'rcpt_'): array
{
    $db   = _rcpt_db();
    $mode = (int)($postData[$prefix . 'mode'] ?? 0);

    $admins  = [];
    $members = [];
    $mbIds   = [];
    $emails  = [];

    if (!$db || $mode < 1 || $mode > 6) {
        return ['mode' => $mode, 'mb_ids' => [], 'admins' => [], 'members' => [], 'emails' => []];
    }

    // 輔助閉包：統一解密會員並加入清單
    $pushMembers = function (array $rows) use (&$members, &$mbIds, &$emails) {
        foreach ($rows as $r) {
            $mid = (int)$r['mb_id'];
            if ($mid <= 0 || isset($members[$mid])) continue;
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_name']) : (string)$r['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_email']) : (string)$r['mb_email'];
            $members[$mid] = [
                'mb_id' => $mid,
                'name'  => trim($dName) !== '' ? trim($dName) : '貴賓',
                'email' => trim($dEmail)
            ];
            $mbIds[] = $mid;
            if (filter_var(trim($dEmail), FILTER_VALIDATE_EMAIL)) {
                $emails[] = [trim($dEmail), $members[$mid]['name']];
            }
        }
    };

    if ($mode === 1) {
        $adIds = array_values(array_unique(array_filter(array_map('intval', (array)($postData[$prefix . 'admin_ids'] ?? [])))));
        if (!empty($adIds)) {
            $ph   = implode(',', array_fill(0, count($adIds), '?'));
            $rows = $db->query("SELECT ad_id, ad_name, ad_email FROM fsl_administrator WHERE ad_id IN ({$ph}) AND ad_status = 1", $adIds) ?: [];
            foreach ($rows as $a) {
                $admins[] = [
                    'ad_id' => (int)$a['ad_id'],
                    'name'  => (string)$a['ad_name'],
                    'email' => trim((string)$a['ad_email'])
                ];
                if (filter_var(trim((string)$a['ad_email']), FILTER_VALIDATE_EMAIL)) {
                    $emails[] = [trim((string)$a['ad_email']), (string)$a['ad_name']];
                }
            }
        }
    } elseif ($mode === 2) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($postData[$prefix . 'member_ids'] ?? [])))));
        if (!empty($ids)) {
            $ph   = implode(',', array_fill(0, count($ids), '?'));
            $rows = $db->query("SELECT mb_id, mb_name, mb_email FROM fsl_members WHERE mb_id IN ({$ph}) AND mb_status <= 6", $ids) ?: [];
            $pushMembers($rows);
        }
    } elseif ($mode === 3) {
        $lvls = array_map('intval', (array)($postData[$prefix . 'levels'] ?? []));
        if (in_array(0, $lvls, true)) {
            $rows = $db->query("SELECT mb_id, mb_name, mb_email FROM fsl_members WHERE mb_status <= 6") ?: [];
            $pushMembers($rows);
        } else {
            $validLvls = array_values(array_intersect($lvls, [1, 2, 3, 4]));
            if (!empty($validLvls)) {
                $ph   = implode(',', array_fill(0, count($validLvls), '?'));
                $rows = $db->query("SELECT mb_id, mb_name, mb_email FROM fsl_members WHERE mb_level IN ({$ph}) AND mb_status <= 6", $validLvls) ?: [];
                $pushMembers($rows);
            }
        }
    } elseif ($mode === 4) {
        $cid = (int)($postData[$prefix . 'course_id_all'] ?? 0);
        if ($cid > 0) {
            $rows = $db->query("
                SELECT DISTINCT m.mb_id, m.mb_name, m.mb_email
                FROM fsl_course_enrolls e
                INNER JOIN fsl_members m ON e.mb_id = m.mb_id
                WHERE e.course_id = ? AND e.enr_pay_status IN (1, 2) AND e.enr_status != 0 AND m.mb_status <= 6
            ", [$cid]) ?: [];
            $pushMembers($rows);
        }
    } elseif ($mode === 5) {
        $stuIds = array_values(array_unique(array_filter(array_map('intval', (array)($postData[$prefix . 'sess_member_ids'] ?? [])))));
        if (!empty($stuIds)) {
            $ph   = implode(',', array_fill(0, count($stuIds), '?'));
            $rows = $db->query("SELECT mb_id, mb_name, mb_email FROM fsl_members WHERE mb_id IN ({$ph}) AND mb_status <= 6", $stuIds) ?: [];
            $pushMembers($rows);
        }
    } elseif ($mode === 6) {
        $eruleId = (int)($postData[$prefix . 'erule_id'] ?? 0);
        if ($eruleId > 0) {
            $rows = _rcpt_query_members_by_rule($db, $eruleId);
            $pushMembers($rows);
        }
    }

    return [
        'mode'    => $mode,
        'mb_ids'  => $mbIds,
        'admins'  => $admins,
        'members' => array_values($members),
        'emails'  => $emails
    ];
}

/**
 * 3. AJAX 聯動端點處理器（直接掛入 tool_act_func.php 等共用 AJAX 檔即可）
 */
function fsl_handle_recipient_picker_ajax(): bool
{
    $act = (string)($_POST['rcpt_ajax'] ?? '');
    if ($act === '') return false;

    $db = _rcpt_db();
    if (ob_get_length()) ob_clean();

    if ($act === 'search_members') {
        $kw   = trim((string)($_POST['keyword'] ?? ''));
        $rows = $db->query("SELECT mb_id, mb_name, mb_title, mb_email FROM fsl_members WHERE mb_status <= 6 ORDER BY mb_id DESC LIMIT 300") ?: [];
        $list = [];
        foreach ($rows as $r) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_name']) : (string)$r['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_email']) : (string)$r['mb_email'];
            $title  = (string)($r['mb_title'] ?? '');
            $haystack = strtolower("#{$r['mb_id']} {$dName} {$title} {$dEmail}");
            if ($kw === '' || strpos($haystack, strtolower($kw)) !== false) {
                $list[] = [
                    'mb_id' => (int)$r['mb_id'],
                    'label' => "#{$r['mb_id']} {$dName}" . ($title !== '' ? " ({$title})" : '') . ($dEmail !== '' ? " <{$dEmail}>" : '')
                ];
                if (count($list) >= 20) break;
            }
        }
        echo json_encode(['ok' => true, 'items' => $list], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($act === 'get_sessions') {
        $cid  = (int)($_POST['course_id'] ?? 0);
        $rows = ($cid > 0)
            ? ($db->query("SELECT sess_id, sess_batch, sess_startdate, sess_starttime FROM fsl_course_sessions WHERE course_id = ? AND sess_status != 9 ORDER BY sess_batch ASC", [$cid]) ?: [])
            : [];
        $items = [];
        foreach ($rows as $s) {
            $items[] = [
                'sess_id' => (int)$s['sess_id'],
                'label'   => "第 {$s['sess_batch']} 梯（{$s['sess_startdate']} " . substr((string)$s['sess_starttime'], 0, 5) . "）"
            ];
        }
        echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($act === 'get_session_students') {
        $sid  = (int)($_POST['sess_id'] ?? 0);
        $rows = ($sid > 0)
            ? ($db->query("
                SELECT DISTINCT m.mb_id, m.mb_name, m.mb_email
                FROM fsl_course_enrolls e
                INNER JOIN fsl_members m ON e.mb_id = m.mb_id
                WHERE e.sess_id = ? AND e.enr_pay_status IN (1, 2) AND e.enr_status != 0 AND m.mb_status <= 6
                ORDER BY m.mb_id ASC
            ", [$sid]) ?: [])
            : [];
        $items = [];
        foreach ($rows as $r) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_name']) : (string)$r['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_email']) : (string)$r['mb_email'];
            $items[] = [
                'mb_id' => (int)$r['mb_id'],
                'name'  => $dName ?: "會員#{$r['mb_id']}",
                'email' => $dEmail ?: '無信箱'
            ];
        }
        echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($act === 'preview_count') {
        $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($_POST['prefix'] ?? 'rcpt_'));
        $res    = fsl_resolve_picked_recipients($_POST, $prefix);
        $total  = count($res['admins']) + count($res['members']);
        echo json_encode([
            'ok'    => true,
            'total' => $total,
            'email' => count($res['emails'])
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // 讀取所有 9-emailto 篩選規則
    if ($act === 'list_erules') {
        $rows = $db->query("SELECT erule_id, erule_title, erule_type, erule_operator, erule_val, erule_sort FROM fsl_eligibility_rules WHERE erule_target_type = 9 AND erule_status = 1 ORDER BY erule_sort ASC, erule_id ASC") ?: [];
        echo json_encode(['ok' => true, 'items' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 新增或更新 9-emailto 篩選規則
    if ($act === 'save_erule') {
        $eruleId  = (int)($_POST['erule_id'] ?? 0);
        $title    = trim((string)($_POST['erule_title'] ?? ''));
        $type     = trim((string)($_POST['erule_type'] ?? 'mb_level'));
        $operator = trim((string)($_POST['erule_operator'] ?? 'IN'));
        $val      = trim((string)($_POST['erule_val'] ?? ''));
        $sort     = (int)($_POST['erule_sort'] ?? 10);

        $allowedTypes = ['mb_level', 'total_spent', 'gender', 'city'];
        $allowedOps   = ['IN', 'NOT IN', '=', '>='];

        if ($title === '' || $val === '' || !in_array($type, $allowedTypes, true) || !in_array($operator, $allowedOps, true)) {
            echo json_encode(['ok' => false, 'msg' => '請完整填寫規則名稱與合法的條件設定！'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($eruleId > 0) {
            $db->update('fsl_eligibility_rules', [
                'erule_title'    => $title,
                'erule_type'     => $type,
                'erule_operator' => $operator,
                'erule_val'      => $val,
                'erule_sort'     => $sort
            ], ['erule_id' => $eruleId, 'erule_target_type' => 9]);
            $msg = '篩選規則已更新！';
        } else {
            $db->insert('fsl_eligibility_rules', [
                'erule_title'       => $title,
                'erule_target_type' => 9,
                'erule_target_id'   => 0,
                'erule_type'        => $type,
                'erule_operator'    => $operator,
                'erule_val'         => $val,
                'erule_sort'        => $sort,
                'erule_status'      => 1
            ]);
            $msg = '篩選規則已新增！';
        }

        echo json_encode(['ok' => true, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 刪除（軟刪除 status = 9）9-emailto 篩選規則
    if ($act === 'delete_erule') {
        $eruleId = (int)($_POST['erule_id'] ?? 0);
        if ($eruleId > 0) {
            $db->update('fsl_eligibility_rules', ['erule_status' => 9], ['erule_id' => $eruleId, 'erule_target_type' => 9]);
        }
        echo json_encode(['ok' => true, 'msg' => '篩選規則已刪除！'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    return false;
}
