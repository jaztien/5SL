<?php
// 5sladmin/funcFiles/tool_act_func.php
// 務必放在 require_once 初始化檔「之前」：相容 GET 傳入的 token 給全站 POST Token 驗證機制
if (!empty($_GET['token']) && empty($_POST['token'])) {
    $_POST['token'] = $_GET['token'];
}

header('Content-Type: application/json; charset=utf-8');
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/email.inc.php');
require_once dirname(__DIR__) . '/includeFiles/recipient_picker.inc.php';
if (fsl_handle_recipient_picker_ajax()) {
    exit;
}

//-------------------------------------------------------------------------------//
// 同時相容 GET 與 POST 參數（避免查詢類請求因網址重導向被轉為 GET 而遺失參數）
// 同時接收 GET（查詢梯次學員、搜尋會員）與 POST（送出郵件）
$req    = array_merge($_GET, $_POST);
$action = trim((string)($req['ajax_action'] ?? ''));

if ($action === '') {
    echo json_encode(['done' => 0, 'msg' => '缺少 ajax_action 操作指令'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_POST['token']) || $_POST['token'] == '' || empty($_SESSION['token'])) {
    echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '遺失TOKEN驗證值，表單傳送失敗！請聯絡相關管理人員！！'), JSON_UNESCAPED_UNICODE);
    exit();
} else {
    if ($_POST['token'] != $_SESSION['token']) {
        //if(PAGEURL_BACK != PAGEURL_NOW){//避免前後頁都是同一頁時，造成的無限迴圈
        echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => 'TOKEN驗證值比對不符，表單傳送失敗！請聯絡相關管理人員！！'), JSON_UNESCAPED_UNICODE);
        exit();
        //}
    }
}
//$action = $_POST['ajax_action'];
        // 輔助函式：將新組件 (mail_rcpt_) 選取結果轉為 _fn_email_send_campaign 標準參數
/**
 * 輔助函式：將新組件 (mail_rcpt_) 選取結果轉為 _fn_email_send_campaign 標準參數
 */
function _tool_build_campaign_recipient_params(array $post): array
{
    $picked = fsl_resolve_picked_recipients($post, 'mail_rcpt_');
    $mode   = (int)($picked['mode'] ?? 0);

    // 1. 取得額外手動輸入的外部信箱
    $manualLines = [];
    $rawManual   = trim((string)($post['manual_emails'] ?? ''));
    if ($rawManual !== '') {
        $manualLines[] = $rawManual;
    }

    // 2. 若模式 1 選取了後台管理人員，將管理員「姓名 <信箱>」併入收件清單
    if ($mode === 1 && !empty($picked['admins'])) {
        foreach ($picked['admins'] as $adm) {
            if (!empty($adm['email']) && filter_var($adm['email'], FILTER_VALIDATE_EMAIL)) {
                $manualLines[] = "{$adm['name']} <{$adm['email']}>";
            }
        }
    }

    // 3. 模式 2~6 解析出來的會員 ID 陣列，交由 filter_members 進行完整動態變數查詢
    $memberIds = $picked['mb_ids'] ?? [];
    $sessId    = ($mode === 5) ? (int)($post['mail_rcpt_sess_id'] ?? 0) : 0;

    return [
        'manual_emails'  => implode("\n", $manualLines),
        'filter_members' => $memberIds,
        'sess_id'        => $sessId
    ];
}

switch ($action) {
    // =========================================================================
    // AJAX A：依梯次 ID 撈取報名學員列表（含無效信箱/停權狀態辨識）
    // =========================================================================
    case 'get_session_enrollees':
        $sessId = (int)($req['sess_id'] ?? $_POST['sess_id'] ?? 0);
        if ($sessId <= 0) {
            echo json_encode([
                'done'  => 1,
                'list'  => [],
                'debug' => '未收到有效的 sess_id（收到：' . json_encode($req, JSON_UNESCAPED_UNICODE) . '）'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }


        $rows = DB->query("
        SELECT e.enr_id, e.enr_status, m.mb_id, m.mb_name, m.mb_email, m.mb_level, m.mb_status
        FROM fsl_course_enrolls e
        LEFT JOIN fsl_members m ON e.mb_id = m.mb_id
        WHERE e.sess_id = ? AND e.enr_status IN (1, 2, 3)
        ORDER BY e.enr_id ASC
    ", [$sessId]) ?: [];

        $levelMap = [1 => '一般', 2 => '進階', 3 => '黃金VIP', 4 => '黑鑽VIP'];
        $list = [];
        foreach ($rows as $r) {
            $dName   = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_name']) : $r['mb_name'];
            $dEmail  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_email']) : $r['mb_email'];
            $canSend = (trim((string)$dEmail) !== '' && filter_var(trim((string)$dEmail), FILTER_VALIDATE_EMAIL) && (int)$r['mb_status'] <= 6);

            $list[] = [
                'mb_id'      => (int)$r['mb_id'],
                'name'       => $dName ?: '未命名學員',
                'email'      => $canSend ? trim((string)$dEmail) : '無有效信箱或帳號已停用',
                'level_name' => $levelMap[(int)$r['mb_level']] ?? '一般',
                'can_send'   => $canSend
            ];
        }

        if (ob_get_length()) {
            ob_clean();
        }
        echo json_encode([
            'done'  => 1,
            'list'  => $list,
            'debug' => "sess_id={$sessId}, SQL撈出筆數=" . count($rows)
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
        break;

    // =========================================================================
    // AJAX B：Select2 會員即時搜尋（支援 ID、顯示名稱、Email）
    // =========================================================================
    case 'search_members':
        $kw = trim((string)($_POST['q'] ?? ''));
        $kwClean = ltrim($kw, '#');

        if ($kwClean === '') {
            echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rows = DB->query("
        SELECT mb_id, mb_name, mb_title, mb_email, mb_level
        FROM fsl_members
        WHERE mb_status <= 6
        ORDER BY mb_id DESC
    ") ?: [];

        $levelMap = [1 => '一般', 2 => '進階', 3 => '黃金VIP', 4 => '黑鑽VIP'];
        $results = [];
        foreach ($rows as $r) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_name']) : $r['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($r['mb_email']) : $r['mb_email'];
            if (trim((string)$dEmail) === '') {
                continue;
            }

            $idStr = (string)$r['mb_id'];
            $titleStr = (string)$r['mb_titlemb_title'];
            $match = ($idStr === $kwClean)
                || (strpos($idStr, $kwClean) !== false)
                || (strpos($titleStr, $kwClean) !== false)
                || (mb_stripos((string)$dName, $kwClean, 0, 'UTF-8') !== false)
                || (stripos((string)$dEmail, $kwClean) !== false);

            if ($match) {
                $lvlTag = $levelMap[(int)$r['mb_level']] ?? '一般';
                $results[] = [
                    'id'   => (int)$r['mb_id'],
                    'text' => "#{$r['mb_id']} {$dName}",
                    'full' => "#{$r['mb_id']} [{$lvlTag}] {$dName} <{$dEmail}>"
                ];
                if (count($results) >= 30) {
                    break;
                }
            }
        }

        if (ob_get_length()) {
            ob_clean();
        }
        echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
        exit;
        break;


    // =========================================================================
    // AJAX D：即時預覽信件套框與動態變數替換效果（對接新收件人組件）
    // =========================================================================
    case 'preview_email':
        $rawSubject = trim((string)($_POST['mail_subject'] ?? ''));
        $rawBody    = (string)($_POST['mail_body'] ?? '');
        $wrapBrand  = !empty($_POST['wrap_brand']);
        $customVars = isset($_POST['custom_vars']) && is_array($_POST['custom_vars']) ? $_POST['custom_vars'] : [];
        $rcptParams = _tool_build_campaign_recipient_params($_POST);
        $sessId     = (int)$rcptParams['sess_id'];

        if (function_exists('_fn_email_resolve_template_keycode')) {
            $resolved = _fn_email_resolve_template_keycode($rawSubject, $rawBody);
            $subject  = trim($resolved['subject']) !== '' ? trim($resolved['subject']) : '（尚未填寫郵件主旨）';
            $body     = $resolved['body'];
        } else {
            $subject = $rawSubject !== '' ? $rawSubject : '（尚未填寫郵件主旨）';
            $body    = stripslashes($rawBody);
        }

        if (trim(strip_tags($body)) === '') {
            $body = '<p style="color:#888;">（尚未填寫郵件內容）</p>';
        }

        if ($wrapBrand && function_exists('_fn_email_wrap_brand_layout')) {
            $hasHeading = (bool)preg_match('/^\s*<h[1-3]\b/i', ltrim($body));
            $wrapTitle  = $hasHeading ? '' : $subject;
            $body       = _fn_email_wrap_brand_layout($body, $wrapTitle);
        }

        $sampleMap = [];
        if (function_exists('_fn_email_collect_recipients')) {
            $collected = _fn_email_collect_recipients($rcptParams);
            if (!empty($collected['valid'])) {
                $firstRcpt = reset($collected['valid']);
                $sampleMap[strtolower($firstRcpt['email'])] = $firstRcpt;
            }
        }

        if (empty($sampleMap)) {
            $sampleMap['preview@5seasonlife.com'] = [
                'email'      => 'preview@5seasonlife.com',
                'name'       => '王小明（預覽範例）',
                'source'     => '預覽模式',
                'mb_id'      => 0,
                'level_name' => '黃金VIP'
            ];
        }

        $previewToLabel = '';
        if (function_exists('_fn_email_resolve_dynamic_vars')) {
            $built = _fn_email_resolve_dynamic_vars($subject, $body, $sampleMap, ['sess_id' => $sessId], $customVars);

            if (!empty($built['customMarkers'])) {
                $subject = str_replace($built['customMarkers'], $built['customReplaces'], $subject);
                $body    = str_replace($built['customMarkers'], $built['customReplaces'], $body);
            }
            if (!empty($built['markerARR']) && !empty($built['replaceARR'][0])) {
                $subject = str_replace($built['markerARR'], $built['replaceARR'][0], $subject);
                $body    = str_replace($built['markerARR'], $built['replaceARR'][0], $body);
            }

            $firstTo        = $built['setTo'][0] ?? ['preview@5seasonlife.com', '預覽收件人'];
            $previewToLabel = "{$firstTo[1]} <{$firstTo[0]}>";
        }

        if (ob_get_length()) {
            ob_clean();
        }
        echo json_encode([
            'done'       => 1,
            'subject'    => $subject,
            'html'       => $body,
            'preview_to' => $previewToLabel
        ], JSON_UNESCAPED_UNICODE);
        exit;
        break;

    // =========================================================================
    // AJAX E：執行測試發送（對接新收件人組件）
    // =========================================================================
    case 'send_test_email':
        $rcptParams = _tool_build_campaign_recipient_params($_POST);

        $result = _fn_email_send_campaign([
            'subject'        => $_POST['mail_subject'] ?? '',
            'body'           => $_POST['mail_body'] ?? '',
            'wrap_brand'     => !empty($_POST['wrap_brand']),
            'send_mode'      => $_POST['send_mode'] ?? 'instant',
            'scheduled_at'   => $_POST['scheduled_at'] ?? '',
            'file_field'     => 'mail_attachments',
            'manual_emails'  => $rcptParams['manual_emails'],
            'filter_members' => $rcptParams['filter_members'],
            'sess_id'        => $rcptParams['sess_id'],
            'custom_vars'    => $_POST['custom_vars'] ?? []
        ]);

        if (ob_get_length()) {
            ob_clean();
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
        break;
}
