<?php
// 宣告當前頁面身分，讓 Header 與 Subnavi 自動亮起對應 Active 狀態
$current_page = 'myAccount';
// 引入共用頁首，SESSION 檢查以及操作在 5sl_include_header.php 之內
include_once '5sl_include_header.php';
$mb_id = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);
$locJS = _fn_getCachedJsonData(ADMIN_PATH . 'jsonFiles/locations.json');
$res = DB->row('SELECT * FROM fsl_members WHERE mb_id=?',array($_SESSION['mbID'] ?? 0));
// 檢查新會員或資料尚未完善者 (mb_status === 2) 目前缺漏哪些指定欄位
$missing_fields = [];
$dec_name  = !empty($res['mb_name']) ? _fn_secure_crypto($res['mb_name'], 'de') : '';
$dec_phone = !empty($res['mb_cellphone']) ? _fn_secure_crypto($res['mb_cellphone'], 'de') : '';
$dec_add   = !empty($res['mb_add']) ? _fn_secure_crypto($res['mb_add'], 'de') : '';

if (trim($dec_name) === '') $missing_fields[] = '真實姓名';
if (empty($res['mb_gender']) || $res['mb_gender'] === 'N') $missing_fields[] = '性別';
if (trim((string)($res['mb_title'] ?? '')) === '') $missing_fields[] = '顯示暱稱';
if (trim($dec_phone) === '') $missing_fields[] = '行動電話';
if (empty($res['mb_birth'])) $missing_fields[] = '出生年月日';
if (empty($res['mb_city']) || empty($res['mb_district'])) $missing_fields[] = '居住城市與行政區';
//if (trim($dec_add) === '') $missing_fields[] = '聯絡通訊地址';
if (!file_exists(ADMIN_PATH . 'uploadFiles/mb/mbphoto_' . $mb_id . '_.jpg')) $missing_fields[] = '個人專屬頭像';

$need_profile_guide = ((int)($res['mb_status'] ?? 1) === 2) || !empty($missing_fields);

?>

<div class="container my-5 py-4">
    <div class="row g-4 mt-2">
        
        <!-- 左側：會員中心共用子導航列 -->
        <div class="col-md-4 col-lg-3">
            <?php include_once '5sl_include_subnavi.php'; ?>
        </div>

        <!-- 右側：帳號身份核心工作視窗（保留外層半透明底卡與頂部標題說明） -->
        <div class="col-md-8 col-lg-9">
            <div class="card border-0 shadow-sm p-4 p-md-5 bg-white bg-opacity-75 rounded-3 h-100">
                <div class="card-body p-0">

                    <!-- 頁面主標題與說明（完整保留） -->
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center border-bottom pb-3 mb-4">
                        <div>
                            <h3 class="fw-bold text-dark mb-1">
                                <i class="bi bi-person-badge me-2 text-warning"></i>帳號身份與安全設定 <span class="fs-5">(Account & Security)</span>
                            </h3>
                            <p class="text-muted small mb-0">管理您的個人基本資料、專屬頭像、社群快速登入與密碼安全。</p>
                        </div>
                        <div class="mt-3 mt-md-0">
                            <span class="badge bg-warning text-dark fw-bold px-3 py-2 shadow-sm">
                                <i class="bi bi-shield-check me-1"></i><?php echo ((int)($res['mb_status'] ?? 1) === 1) ? '已認證會員' : '資料待完善'; ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($need_profile_guide): ?>
                        <div id="profileIncompleteBanner" class="p-3 rounded-4 bg-white border-2 border-warning shadow-sm mb-4 d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-warning text-dark fw-bold"><i class="bi bi-gift-fill me-1"></i>補齊全欄位贈 100 PTS</span>
                            <?php foreach ($missing_fields as $mf): ?>
                                <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><?php echo htmlspecialchars($mf); ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    require_once(ADMIN_PATH . 'includeFiles/oauth_config.inc.php');
                    $hasGoogle    = !empty($res['mb_googlesub']);
                    $hasLine      = !empty($res['mb_linesub']);
                    $isLineFriend = ((int)($res['mb_line_friend'] ?? 0) === 1);
                    $lineAddUrl   = (defined('LINE_OA_BASIC_ID') && LINE_OA_BASIC_ID !== '' && LINE_OA_BASIC_ID !== '@您的官方帳號ID')
                        ? ('https://' . 'line.me' . '/R/ti/p/' . rawurlencode(LINE_OA_BASIC_ID))
                        : '5sl_oauth_line.php';
                    ?>

                    <?php if (!empty($_GET['oauth_ok'])): ?>
                        <div class="alert alert-success small fw-bold py-2 px-3 mb-4 rounded-3">
                            <i class="bi bi-check-circle-fill me-1"></i>社群帳號狀態已同步
                        </div>
                    <?php elseif (!empty($_GET['oauth_msg'])): ?>
                        <div class="alert alert-danger small fw-bold py-2 px-3 mb-4 rounded-3">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i><?php echo htmlspecialchars($_GET['oauth_msg']); ?>
                        </div>
                    <?php endif; ?>

                    <!-- 內層區塊 1：社群帳號與 LINE 通知連動（無外層框線，兩張小卡直接並排） -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-5">
                            <div class="p-3 bg-white rounded-4 border-2 border-dark-subtle border shadow-sm h-100 d-flex flex-column justify-content-between gap-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-bold text-dark small"><i class="bi bi-google text-danger me-1"></i>Google 登入</span>
                                    <span class="badge <?php echo $hasGoogle ? 'bg-success' : 'bg-secondary'; ?>"><?php echo $hasGoogle ? '已綁定' : '未綁定'; ?></span>
                                </div>
                                <?php if ($hasGoogle): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100 fw-bold btn-unbind-oauth" data-provider="google">解除綁定</button>
                                <?php else: ?>
                                    <a href="5sl_oauth_google.php" class="btn btn-dark text-warning btn-sm w-100 fw-bold">綁定 Google</a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-md-7">
                            <div class="p-3 bg-white rounded-4 border-2 <?php echo ($hasLine && !$isLineFriend) ? 'border-warning' : 'border-dark-subtle'; ?> border shadow-sm h-100 d-flex flex-column justify-content-between gap-3">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-1">
                                    <span class="fw-bold text-dark small"><i class="bi bi-chat-fill text-success me-1"></i>LINE 官方通知</span>
                                    <?php if (!$hasLine): ?>
                                        <span class="badge bg-secondary">未綁定</span>
                                    <?php elseif ($isLineFriend): ?>
                                        <span class="badge bg-success">已加好友・推播開啟</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">尚未加入官方好友</span>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex flex-wrap gap-2">
                                    <?php if (!$hasLine): ?>
                                        <a href="5sl_oauth_line.php" class="btn btn-success btn-sm flex-grow-1 fw-bold" style="background-color:#06C755; border-color:#06C755;">綁定 LINE 並加好友</a>
                                    <?php else: ?>
                                        <?php if (!$isLineFriend): ?>
                                            <a href="<?php echo htmlspecialchars($lineAddUrl); ?>" <?php echo (strpos($lineAddUrl, 'http') === 0) ? 'target="_blank"' : ''; ?> class="btn btn-success btn-sm fw-bold flex-grow-1" style="background-color:#06C755; border-color:#06C755;">加入官方好友</a>
                                            <a href="authFiles/5sl_oauth_line.php" class="btn btn-outline-success btn-sm fw-bold">同步</a>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-outline-danger btn-sm w-100 fw-bold btn-unbind-oauth" data-provider="line">解除綁定</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>


                    <!-- 內層區塊 2：個人資料與密碼安全工作區（獨立白底深框卡片） -->
                    <div class="card border-2 border-dark-subtle shadow-sm rounded-4 bg-white overflow-hidden">
                        <div class="card-header bg-light border-bottom py-3 px-4">
                            <div id="accountAlertBox" class="alert d-none align-items-center mb-3 py-2" role="alert">
                                <i id="accountAlertIcon" class="bi me-2"></i>
                                <div id="accountAlertMsg" class="small fw-bold"></div>
                            </div>

                            <ul class="nav nav-pills gap-2" id="accountTab" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active fw-bold px-3 px-md-4" id="profile-tab" data-bs-toggle="pill" data-bs-target="#profile-pane" type="button" role="tab">
                                        <i class="bi bi-person-lines-fill me-1"></i>個人資料
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link fw-bold px-3 px-md-4" id="security-tab" data-bs-toggle="pill" data-bs-target="#security-pane" type="button" role="tab">
                                        <i class="bi bi-key-fill me-1"></i>密碼安全
                                    </button>
                                </li>
                            </ul>
                        </div>

                        <div class="card-body p-3 p-md-4">
                            <div class="tab-content" id="accountTabContent">
                                <div class="tab-pane fade show active" id="profile-pane" role="tabpanel">
                                    <form id="formUpdateProfile">
                                        <div class="d-flex align-items-center gap-3 p-3 bg-light rounded-3 mb-4 border">
                                            <div class="position-relative flex-shrink-0">
                                                <img src="<?php echo _fn_getMemberAvatar($mb_id, true); ?>" id="profileAvatarPreview" class="rounded-circle border border-2 border-warning" style="width: 72px; height: 72px; object-fit: cover;" alt="頭像">
                                                <label for="avatarUploadInput" class="btn btn-xs btn-dark text-warning rounded-circle position-absolute bottom-0 end-0" style="width: 24px; height: 24px; padding: 1px; cursor: pointer;">
                                                    <i class="bi bi-camera-fill small"></i>
                                                </label>
                                                <input type="file" id="avatarUploadInput" name="avatar" class="d-none" accept="image/png, image/jpeg, image/webp">
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark small mb-1">個人專屬頭像</div>
                                                <div class="text-muted mb-2" style="font-size: 0.75rem;">JPG / PNG / WebP（2MB 內）</div>
                                                <button type="button" class="btn btn-outline-dark btn-sm py-0 px-3" onclick="$('#avatarUploadInput').click();">更換圖片</button>
                                            </div>
                                        </div>

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="mb_name" class="form-label small fw-bold text-dark">真實姓名 <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm" id="mb_name" name="mb_name" value="<?php echo isset($res['mb_name']) ? _fn_secure_crypto($res['mb_name'], 'de') : ''; ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small fw-bold text-dark d-block">性別 <span class="text-danger">*</span></label>
                                                <div class="btn-group btn-group-sm w-100" role="group">
                                                    <input type="radio" class="btn-check" name="mb_gender" id="mb_gender1" value="M" <?php echo (isset($res['mb_gender']) && $res['mb_gender'] == 'M') ? ' checked' : ''; ?>>
                                                    <label class="btn btn-outline-dark" for="mb_gender1">男性</label>

                                                    <input type="radio" class="btn-check" name="mb_gender" id="mb_gender2" value="N" <?php echo (!isset($res['mb_gender']) || $res['mb_gender'] == 'N') ? ' checked' : ''; ?>>
                                                    <label class="btn btn-outline-secondary" for="mb_gender2">保密</label>

                                                    <input type="radio" class="btn-check" name="mb_gender" id="mb_gender3" value="F" <?php echo (isset($res['mb_gender']) && $res['mb_gender'] == 'F') ? ' checked' : ''; ?>>
                                                    <label class="btn btn-outline-dark" for="mb_gender3">女性</label>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small fw-bold text-muted">登入信箱（不可變更）</label>
                                                <input type="email" class="form-control form-control-sm bg-light text-muted" value="<?php echo isset($res['mb_email']) ? _fn_secure_crypto($res['mb_email'], 'de') : ''; ?>" readonly disabled>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_title" class="form-label small fw-bold text-dark">顯示暱稱 <span class="text-danger">*</span></label>
                                                <input type="text" class="form-control form-control-sm" id="mb_title" name="mb_title" value="<?php echo htmlspecialchars($res['mb_title'] ?? ''); ?>" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_cellphone" class="form-label small fw-bold text-dark">行動電話</label>
                                                <input type="tel" class="form-control form-control-sm" id="mb_cellphone" name="mb_cellphone" value="<?php echo isset($res['mb_cellphone']) ? _fn_secure_crypto($res['mb_cellphone'], 'de') : ''; ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_birth" class="form-label small fw-bold text-dark">出生年月日</label>
                                                <input type="date" class="form-control form-control-sm" id="mb_birth" name="mb_birth" value="<?php echo $res['mb_birth'] ?? ''; ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_city" class="form-label small fw-bold text-dark">居住城市</label>
                                                <select class="form-select form-select-sm" id="mb_city" name="mb_city" data-select="city">
                                                    <option value="">-請選擇居住城市-</option>
                                                    <?php
                                                    foreach ($locJS as $key => $value) {
                                                        echo "<option value='" . $value['value'] . "'";
                                                        if (!empty($res['mb_city']) && $res['mb_city'] == $value['value']) echo " selected";
                                                        echo ">" . $value['text'] . "</option>";
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_district" class="form-label small fw-bold text-dark">行政區劃</label>
                                                <select class="form-select form-select-sm" id="mb_district" name="mb_district" dist-fromcity="mb_city">
                                                    <?php
                                                    if (!empty($res['mb_city'])) {
                                                        echo "<option value='0'>-請選擇行政區劃-</option>";
                                                        foreach ($locJS[$res['mb_city']]['district'] as $key => $value) {
                                                            echo "<option value='" . $key . "'";
                                                            if (!empty($res['mb_district']) && $res['mb_district'] == $key) echo " selected";
                                                            echo ">" . $value . "</option>";
                                                        }
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_add" class="form-label small fw-bold text-dark">通訊地址</label>
                                                <input type="text" class="form-control form-control-sm" id="mb_add" name="mb_add" value="<?php echo isset($res['mb_add']) ? _fn_secure_crypto($res['mb_add'], 'de') : ''; ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label for="mb_line" class="form-label small fw-bold text-dark">聯絡 LINE ID</label>
                                                <input type="text" class="form-control form-control-sm" id="mb_line" name="mb_line" value="<?php echo htmlspecialchars($res['mb_line'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <div class="mt-4 pt-3 border-top text-end">
                                            <button type="submit" class="btn btn-dark text-warning fw-bold btn-sm px-4 py-2">
                                                <i class="bi bi-check2-circle me-1"></i>儲存變更
                                            </button>
                                        </div>
                                    </form>
                                </div>

                                <div class="tab-pane fade" id="security-pane" role="tabpanel">
                                    <div class="row g-3">
                                        <div class="col-lg-7">
                                            <div class="p-3 p-md-4 border rounded-3 bg-light h-100">
                                                <h6 class="fw-bold text-dark mb-3"><i class="bi bi-shield-lock me-1 text-primary"></i>變更登入密碼</h6>
                                                <form id="formChangePassword">
                                                    <div class="mb-2">
                                                        <label for="currentPwd" class="form-label small fw-bold">目前密碼 <span class="text-danger">*</span></label>
                                                        <div class="input-group input-group-sm">
                                                            <input type="password" class="form-control" id="currentPwd" name="current_password" required>
                                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="#currentPwd"><i class="bi bi-eye"></i></button>
                                                        </div>
                                                    </div>
                                                    <div class="mb-2">
                                                        <label for="newPwd" class="form-label small fw-bold">新密碼（至少 8 碼） <span class="text-danger">*</span></label>
                                                        <div class="input-group input-group-sm">
                                                            <input type="password" class="form-control" id="newPwd" name="new_password" minlength="8" required>
                                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="#newPwd"><i class="bi bi-eye"></i></button>
                                                        </div>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label for="confirmNewPwd" class="form-label small fw-bold">確認新密碼 <span class="text-danger">*</span></label>
                                                        <div class="input-group input-group-sm">
                                                            <input type="password" class="form-control" id="confirmNewPwd" name="confirm_password" minlength="8" required>
                                                            <button class="btn btn-outline-secondary toggle-pwd-btn" type="button" data-target="#confirmNewPwd"><i class="bi bi-eye"></i></button>
                                                        </div>
                                                    </div>
                                                    <button type="submit" class="btn btn-dark text-warning fw-bold btn-sm w-100 py-2">確認更新密碼</button>
                                                </form>
                                            </div>
                                        </div>

                                        <div class="col-lg-5">
                                            <div class="p-3 p-md-4 border border-warning rounded-3 bg-light h-100 d-flex flex-column justify-content-between">
                                                <div>
                                                    <h6 class="fw-bold text-dark mb-2"><i class="bi bi-envelope-exclamation-fill text-warning me-1"></i>忘記密碼</h6>
                                                    <div class="p-2 px-3 bg-white rounded border small text-primary fw-bold text-truncate mb-3">
                                                        <?php echo isset($res['mb_email']) ? _fn_secure_crypto($res['mb_email'], 'de') : ''; ?>
                                                    </div>
                                                    <p class="text-muted small mb-3">
                                                        點擊下方按鈕，系統將寄送密碼重設驗證信至上方註冊信箱，請依信件連結完成設定。
                                                    </p>
                                                </div>
                                                <button type="button" id="btnSendResetPwdMail" class="btn btn-outline-dark fw-bold btn-sm w-100 py-2">
                                                    <i class="bi bi-send me-1"></i>寄送重設連結
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>





        
    </div>
</div>

<style>
    body {
        background-image: url("imageFiles/mainBG-3.jpg");
        background-attachment: fixed;   /* 核心語句：固定背景圖不隨頁面滾動 */
        background-size: cover;         /* 等比例縮放填滿整個視窗 */
        background-position: center;    /* 背景圖置中對齊 */
        background-repeat: no-repeat;   /* 防止圖片重複平鋪 */
    }
    #accountTab .nav-link {
        color: #495057;
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        transition: all 0.2s ease;
    }
    #accountTab .nav-link:hover {
        background-color: #e9ecef;
        color: #212529;
    }
    #accountTab .nav-link.active {
        background-color: #212529 !important;
        color: #ffc107 !important;
        border-color: #212529 !important;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }
</style>

<?php include_once '5sl_include_footer.php'; ?>

<script>
$(function() {
    ////////////////////////////////////////////////////////
    if (typeof flatpickr !== 'undefined') {
            flatpickr($('input[type="date"]'), {
                locale: 'zh_tw',
                dateFormat: 'Y-m-d',   // 嚴格統一為 yyyy-mm-dd
                allowInput: true,      // 允許直接用鍵盤輸入 2026-11-17
                disableMobile: true    // 手機與平板也強制維持 yyyy-mm-dd 格式，不被系統原生輪盤覆蓋
            });
    }

    ////////////////////////////////////////////////////////
    // 1. 通用訊息提示控制函式
    function showAccountAlert(type, message) {
        const $box = $('#accountAlertBox');
        const $icon = $('#accountAlertIcon');
        const $msg = $('#accountAlertMsg');

        $box.removeClass('d-none alert-success alert-danger alert-warning').addClass('d-flex');
        $icon.removeClass('bi-check-circle-fill bi-exclamation-triangle-fill');

        if (type === 'success') {
            $box.addClass('alert-success');
            $icon.addClass('bi-check-circle-fill');
        } else {
            $box.addClass('alert-danger');
            $icon.addClass('bi-exclamation-triangle-fill');
        }

        $msg.text(message);
        $('html, body').animate({ scrollTop: $box.offset().top - 120 }, 300);
    }

    // 切換分頁時自動隱藏舊提示訊息
    $('#accountTab button[data-bs-toggle="pill"]').on('shown.bs.tab', function() {
        $('#accountAlertBox').addClass('d-none').removeClass('d-flex');
    });

    // 2. 大頭貼即時預覽與檔案大小防呆檢核
    $('#avatarUploadInput').on('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        if (file.size > 2 * 1024 * 1024) {
            showAccountAlert('danger', '圖片檔案過大！請選擇小於 2MB 的 JPG 或 PNG 圖片。');
            $(this).val('');
            return;
        }

        const reader = new FileReader();
        reader.onload = function(event) {
            $('#profileAvatarPreview').attr('src', event.target.result);
        };
        reader.readAsDataURL(file);
    });

    // 3. 密碼欄位「顯示 / 隱藏」眼睛按鈕切換
    $('.toggle-pwd-btn').on('click', function() {
        const targetSelector = $(this).attr('data-target');
        const $input = $(targetSelector);
        const $icon = $(this).find('i');

        if ($input.attr('type') === 'password') {
            $input.attr('type', 'text');
            $icon.removeClass('bi-eye').addClass('bi-eye-slash');
        } else {
            $input.attr('type', 'password');
            $icon.removeClass('bi-eye-slash').addClass('bi-eye');
        }
    });

    // 4. AJAX 送出：個人資料維護 (支援大頭貼檔案上傳 + 欄位更新)
    $('#formUpdateProfile').on('submit', function(e) {
        e.preventDefault();
        if (window.fslLoader) window.fslLoader.show();

        const formData = new FormData(this);
        formData.append('action', 'act_update_profile');

        $.ajax({
            url: './funcFiles/5sl_act_member.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(res) {
                if (window.fslLoader) window.fslLoader.hide();
                if (res.success === 1) {
                    showAccountAlert('success', res.message || '個人資料已成功更新並同步儲存！');

                    // 若為首次完整填寫個人資料並升級為正式會員，淡出頂部提醒框並觸發 3D 慶祝獎勵卡片
                    if (res.profile_upgraded === 1) {
                        $('#profileIncompleteBanner').fadeOut(300);
                        if (window.fslEpicEngine) {
                            window.fslEpicEngine.trigger({
                                contentType: 'html',
                                contentSource: window.fslEpicEngine.createCouponTemplate({
                                    bgUrl: 'imageFiles/test/<?php echo rand(1,18); ?>.jpg',
                                    points: (res.reward_pts || 100).toString(),
                                    unit: 'PTS',
                                    title: 'PROFILE COMPLETED!',
                                    subTitle: '感謝完整填寫會員資料，帳戶已正式啟用！',
                                    label: '★ 專屬完善資料獎勵點數已匯入您的帳戶 ★'
                                }),
                                theme: 'celebration',
                                onConfirm: function(close) {
                                    close();
                                }
                            });
                        }
                    }
                } else {
                    showAccountAlert('danger', res.message || '資料更新失敗，請檢查欄位後再試。');
                }
            },
            error: function() {
                if (window.fslLoader) window.fslLoader.hide();
                showAccountAlert('danger', '網路連線異常，請稍後再試。');
            }
        });
    });

    // 5. AJAX 送出：主動變更密碼
    $('#formChangePassword').on('submit', function(e) {
        e.preventDefault();
        const currentPwd = $('#currentPwd').val();
        const newPwd = $('#newPwd').val();
        const confirmPwd = $('#confirmNewPwd').val();

        if (newPwd !== confirmPwd) {
            showAccountAlert('danger', '兩次輸入的新密碼不一致，請重新確認！');
            $('#confirmNewPwd').focus();
            return;
        }

        if (window.fslLoader) window.fslLoader.show();

        $.post('./funcFiles/5sl_act_member.php', {
            action: 'act_change_password',
            current_password: currentPwd,
            new_password: newPwd,
            confirm_password: confirmPwd
        }, function(res) {
            if (window.fslLoader) window.fslLoader.hide();
            if (res.success === 1) {
                $('#formChangePassword')[0].reset();
                showAccountAlert('success', res.message || '登入密碼已成功變更！下次登入請使用新密碼。');
            } else {
                showAccountAlert('danger', res.message || '密碼變更失敗，請確認目前密碼是否正確。');
            }
        }, 'json').fail(function() {
            if (window.fslLoader) window.fslLoader.hide();
            showAccountAlert('danger', '網路連線異常，請稍後再試。');
        });
    });

    // 6. AJAX 送出：忘記密碼找回 (寄發重設驗證信)
    $('#btnSendResetPwdMail').on('click', function() {
        const $btn = $(this);
        if (window.fslLoader) window.fslLoader.show();

        $.post('./funcFiles/5sl_act_member.php', {
            action: 'act_send_reset_pwd'
        }, function(res) {
            if (window.fslLoader) window.fslLoader.hide();
            if (res.success === 1) {
                showAccountAlert('success', res.message || '密碼重設驗證信已寄出！請前往您的註冊信箱收信。');
                let cooldown = 60;
                $btn.prop('disabled', true).html(`<i class="bi bi-hourglass-split me-1"></i>已寄出 (${cooldown}s)`);
                const timer = setInterval(function() {
                    cooldown--;
                    if (cooldown <= 0) {
                        clearInterval(timer);
                        $btn.prop('disabled', false).html('<i class="bi bi-send me-1"></i>重新寄送重設信件');
                    } else {
                        $btn.html(`<i class="bi bi-hourglass-split me-1"></i>已寄出 (${cooldown}s)`);
                    }
                }, 1000);
            } else {
                showAccountAlert('danger', res.message || '驗證信發送失敗，請稍後再試。');
            }
        }, 'json').fail(function() {
            if (window.fslLoader) window.fslLoader.hide();
            showAccountAlert('danger', '網路連線異常，請稍後再試。');
        });
    });

    // 解除 Google / LINE 社群帳號綁定
    $(document).on('click', '.btn-unbind-oauth', function() {
        const provider = $(this).attr('data-provider');
        const label = (provider === 'google') ? 'Google' : 'LINE';
        fslConfirm(`解除 ${label} 綁定`, `確定要解除目前綁定的 ${label} 帳戶嗎？解除後將無法使用該社群帳號一鍵登入。`, function() {
            if (window.fslLoader) window.fslLoader.show();
            $.post('./funcFiles/5sl_act_member.php', {
                action: 'act_unbind_oauth',
                provider: provider
            }, function(res) {
                if (window.fslLoader) window.fslLoader.hide();
                if (res.success === 1) {
                    window.location.href = '5sl_myAccount.php?oauth_ok=1';
                } else {
                    fslAlert('解除失敗', res.message || '無法解除綁定，請確認您已設定登入密碼。', 'danger');
                }
            }, 'json');
        }, '確認解除', '保留綁定');
    });




});
</script>
