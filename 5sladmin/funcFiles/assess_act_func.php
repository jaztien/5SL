<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

header('Content-Type: application/json; charset=utf-8');

// 1. 驗證管理者登入 Session 與 CSRF Token
if (empty($_SESSION['SESS_AD_ID'])) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '登入已逾時，請重新登入後台系統！']);
  exit();
}

$token    = $_POST['token'] ?? '';
$formAcce = trim((string)($_POST['formAcce'] ?? ''));
$formData = (array)($_POST['arrDatA'] ?? array());
$assessID = (int)($_POST['assessID'] ?? 0);
$imgUp    = trim((string)($_POST['imgUp'] ?? ''));

if (function_exists('_fn_chkToken') && !_fn_chkToken($token)) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '安全驗證失敗（Token 無效），請重新整理頁面後再試！']);
  exit();
}

$uploadDir = ADMIN_PATH . 'uploadFiles/asse/';
if (!is_dir($uploadDir)) {
  @mkdir($uploadDir, 0755, true);
}

/**
 * 輔助函式：檢查 JSON 字串合法性，空字串回傳 null，不合法回傳 false
 */
function _asse_normalize_json($raw) {
  if ($raw === null) return null;
  if (is_array($raw) || is_object($raw)) {
    return json_encode($raw, JSON_UNESCAPED_UNICODE);
  }

  $str = trim((string)$raw);
  if ($str === '' || strtolower($str) === 'null') {
    return null;
  }

  // 1. 先嘗試直接解碼
  $decoded = json_decode($str, true);
  if (json_last_error() === JSON_ERROR_NONE) {
    return json_encode($decoded, JSON_UNESCAPED_UNICODE);
  }

  // 2. 還原 HTML 實體（如 &quot;）與反斜線跳脫（如 \"）後再試一次
  $unescaped = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $decoded   = json_decode($unescaped, true);
  if (json_last_error() === JSON_ERROR_NONE) {
    return json_encode($decoded, JSON_UNESCAPED_UNICODE);
  }

  $stripped = stripslashes($unescaped);
  $decoded  = json_decode($stripped, true);
  if (json_last_error() === JSON_ERROR_NONE) {
    return json_encode($decoded, JSON_UNESCAPED_UNICODE);
  }

  return false;
}

/**
 * 輔助函式：刪除指定前綴的實體圖音檔
 * @param string $dir
 * @param string $prefix 如 asseimg_1 或 assestg_5
 * @param string $type   all / img / mp3
 */
function _asse_unlink_media($dir, $prefix, $type = 'all') {
  if ($type === 'all' || $type === 'img') {
    @unlink($dir . $prefix . '_.jpg');
    @unlink($dir . $prefix . '_thumb.jpg');
    @unlink($dir . $prefix . '_tiny.jpg');
  }
  if ($type === 'all' || $type === 'mp3') {
    @unlink($dir . $prefix . '_.mp3');
  }
}

/**
 * 輔助函式：處理一般檔案上傳圖片並產出 {prefix}_.jpg, {prefix}_thumb.jpg, {prefix}_tiny.jpg
 */
function _asse_save_uploaded_image($tmpFile, $destPrefix) {
  $info = @getimagesize($tmpFile);
  if (!$info) return false;
  $mime = $info['mime'] ?? '';
  $srcW = (int)$info[0];
  $srcH = (int)$info[1];
  if ($srcW <= 0 || $srcH <= 0) return false;

  switch ($mime) {
    case 'image/jpeg':
      $srcImg = @imagecreatefromjpeg($tmpFile);
      break;
    case 'image/png':
      $srcImg = @imagecreatefrompng($tmpFile);
      break;
    case 'image/webp':
      $srcImg = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpFile) : false;
      break;
    default:
      return false;
  }
  if (!$srcImg) return false;

  // 儲存原圖 (轉為標準 JPG)
  $origCanvas = imagecreatetruecolor($srcW, $srcH);
  $white = imagecolorallocate($origCanvas, 255, 255, 255);
  imagefill($origCanvas, 0, 0, $white);
  imagecopyresampled($origCanvas, $srcImg, 0, 0, 0, 0, $srcW, $srcH, $srcW, $srcH);
  imagejpeg($origCanvas, $destPrefix . '_.jpg', 90);
  imagedestroy($origCanvas);

  // 產生 _thumb.jpg (最大邊 400px) 與 _tiny.jpg (最大邊 120px)
  $sizes = array(
    '_thumb.jpg' => 400,
    '_tiny.jpg'  => 120
  );
  foreach ($sizes as $suffix => $maxDim) {
    $ratio = min($maxDim / $srcW, $maxDim / $srcH, 1.0);
    $newW  = max(1, (int)round($srcW * $ratio));
    $newH  = max(1, (int)round($srcH * $ratio));
    $dst   = imagecreatetruecolor($newW, $newH);
    $bg    = imagecolorallocate($dst, 255, 255, 255);
    imagefill($dst, 0, 0, $bg);
    imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $newW, $newH, $srcW, $srcH);
    imagejpeg($dst, $destPrefix . $suffix, 88);
    imagedestroy($dst);
  }

  imagedestroy($srcImg);
  return true;
}

/**
 * 輔助函式：檢核並儲存上傳的 MP3 音檔
 */
function _asse_save_uploaded_mp3($fileArr, $destMp3Path) {
  if (empty($fileArr) || !isset($fileArr['error']) || $fileArr['error'] !== UPLOAD_ERR_OK) {
    return false;
  }
  $ext = strtolower(pathinfo($fileArr['name'] ?? '', PATHINFO_EXTENSION));
  if ($ext !== 'mp3') {
    return false;
  }
  return @move_uploaded_file($fileArr['tmp_name'], $destMp3Path);
}
/*********************************** *************************************** */
/*********************************** *************************************** */
/*********************************** *************************************** */

switch ($formAcce) {

  // =========================================================================
  // 1. 新增 / 更新評測與課程輔具主檔 (func_assess_addnew / func_assess_infoUpdate)
  // =========================================================================
  case 'func_assess_addnew':
  case 'func_assess_infoUpdate':
    $acc          = ($formAcce === 'func_assess_addnew') ? 'add' : 'up';
    $code         = strtoupper(trim((string)($formData['assess_code'] ?? '')));
    $title        = trim((string)($formData['assess_title'] ?? ''));
    $category     = trim((string)($formData['assess_category'] ?? 'assessment'));
    $purpose      = trim((string)($formData['assess_purpose'] ?? '')) ?: null;
    $subtitle     = trim((string)($formData['assess_subtitle'] ?? '')) ?: null;
    $quote        = trim((string)($formData['assess_quote'] ?? '')) ?: null;
    $intro        = trim((string)($formData['assess_intro'] ?? '')) ?: null;
    $entryQCode   = trim((string)($formData['entry_q_code'] ?? 'L1-Q01'));
    $completeNode = trim((string)($formData['complete_node'] ?? 'L5-END'));
    $courseID     = (int)($formData['course_id'] ?? 0);
    $status       = (int)($formData['assess_status'] ?? 1);

    if ($code === '' || $title === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫評測唯一代碼與輔具名稱！']);
      exit();
    }

    // 檢查 assess_code 唯一性
    $dupId = (int)DB->single(
      "SELECT assess_id FROM fsl_assessments WHERE UPPER(assess_code) = ? AND assess_id != ?",
      array($code, $assessID)
    );
    if ($dupId > 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => "評測代碼「{$code}」已被其他專案（ID: #{$dupId}）使用，請更換代碼！"]);
      exit();
    }

    // 檢核三個 JSON 欄位格式
    $transJson = _asse_normalize_json($formData['transition_rules'] ?? '');
    if ($transJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「跨階分流規則 (transition_rules)」不是合法的 JSON 格式！']);
      exit();
    }
    $condJson = _asse_normalize_json($formData['conditional_routes'] ?? '');
    if ($condJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「上游條件跳題 (conditional_routes)」不是合法的 JSON 格式！']);
      exit();
    }
    $ctrlJson = _asse_normalize_json($formData['system_controls'] ?? '');
    if ($ctrlJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「特殊控制項 (system_controls)」不是合法的 JSON 格式！']);
      exit();
    }

    $upTime = date('Y-m-d H:i:s');
    $saveData = array(
      'assess_code'        => $code,
      'assess_category'    => $category,
      'assess_purpose'     => $purpose,
      'assess_title'       => $title,
      'assess_subtitle'    => $subtitle,
      'assess_quote'       => $quote,
      'assess_intro'       => $intro,
      'entry_q_code'       => ($entryQCode !== '') ? $entryQCode : 'L1-Q01',
      'complete_node'      => ($completeNode !== '') ? $completeNode : 'L5-END',
      'transition_rules'   => $transJson,
      'conditional_routes' => $condJson,
      'system_controls'    => $ctrlJson,
      'course_id' => ($courseID > 0) ? $courseID : null,
      'assess_status'      => $status
    );

    if ($acc === 'add') {
      $saveData['assess_created'] = $upTime;
      DB->insert('fsl_assessments', $saveData);
      $targetID = (int)DB->lastInsertId();
    } else {
      if ($assessID <= 0) {
        echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的評測 ID！']);
        exit();
      }
      $saveData['assess_updated'] = $upTime;
      DB->update('fsl_assessments', $saveData, ['assess_id' => $assessID]);
      $targetID = $assessID;
    }

    // 處理主檔裁切圖片上傳 (asseimg_{id}_.jpg / _thumb.jpg / _tiny.jpg)
    $imgMsg = '';
    if ($targetID > 0 && $imgUp !== '') {
      $imgOk = _fn_image_upload($imgUp, $uploadDir . 'asseimg_' . $targetID, 400, 400);
      if ($imgOk) {
        $imgMsg = '並同步更新主視覺圖片！';
      }
    }

    $rtnArr = array(
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => '評測與課程輔具資料已成功' . ($acc === 'add' ? '建立' : '更新') . '！' . $imgMsg,
      'upTime'  => $upTime
    );
    if ($acc === 'add') {
      $rtnArr['newID'] = $targetID;
    }
    echo json_encode($rtnArr);
    exit();
  break;

  // =========================================================================
  // 2. 上傳主檔引導音檔 (asseimg_{id}_.mp3)
  // =========================================================================
  case 'func_assess_upload_main_mp3':
    if ($assessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '請先儲存評測主檔後再上傳音檔！']);
      exit();
    }
    if (empty($_FILES['main_mp3_file'])) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '未接收到上傳的音檔！']);
      exit();
    }
    $destMp3 = $uploadDir . 'asseimg_' . $assessID . '_.mp3';
    if (_asse_save_uploaded_mp3($_FILES['main_mp3_file'], $destMp3)) {
      echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '主檔引導音檔（asseimg_' . $assessID . '_.mp3）上傳成功！']);
    } else {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '音檔上傳失敗，請確認檔案為 .mp3 格式且未超過大小限制！']);
    }
    exit();
  break;

  // =========================================================================
  // 3. 刪除單一媒體檔案（主圖 / 主音檔 / 階段圖 / 階段音檔）
  // =========================================================================
  case 'func_assess_del_media':
    $targetType = trim((string)($_POST['targetType'] ?? ''));
    $targetID   = (int)($_POST['targetID'] ?? 0);
    if ($targetID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的目標 ID！']);
      exit();
    }

    switch ($targetType) {
      case 'main_img':
        _asse_unlink_media($uploadDir, 'asseimg_' . $targetID, 'img');
        $label = '主視覺圖片';
        break;
      case 'main_mp3':
        _asse_unlink_media($uploadDir, 'asseimg_' . $targetID, 'mp3');
        $label = '主檔引導音檔';
        break;
      case 'stage_img':
        _asse_unlink_media($uploadDir, 'assestg_' . $targetID, 'img');
        $label = '情境階段圖片';
        break;
      case 'stage_mp3':
        _asse_unlink_media($uploadDir, 'assestg_' . $targetID, 'mp3');
        $label = '情境階段音檔';
        break;
      default:
        echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的媒體類型！']);
        exit();
    }

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => $label . '已成功移除！']);
    exit();
  break;

  // =========================================================================
  // 4. 刪除整筆評測專案（連同資料庫關聯資料與所有實體圖音檔）
  // =========================================================================
  case 'func_assess_delete':
    if ($assessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的評測 ID！']);
      exit();
    }
    // 先撈出所有關聯階段 ID，以便清除 assestg_{stage_id}_* 實體檔案
    $stages = DB->query("SELECT stage_id FROM fsl_assess_stages WHERE assess_id = ?", array($assessID));
    if (is_array($stages)) {
      foreach ($stages as $st) {
        _asse_unlink_media($uploadDir, 'assestg_' . (int)$st['stage_id'], 'all');
      }
    }
    _asse_unlink_media($uploadDir, 'asseimg_' . $assessID, 'all');

    // 刪除主表資料 (設有 ON DELETE CASCADE 會自動清除 stages / questions / options / sessions / answers)
    DB->query("DELETE FROM fsl_assessments WHERE assess_id = ?", array($assessID));

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '評測專案及所有關聯情境、題庫與圖音檔已成功刪除！']);
    exit();
  break;

  // =========================================================================
  // 5. 新增 / 編輯情境階段與圖音檔上傳 (func_assess_stage_save)
  //    媒體命名：assestg_{stage_id}_.jpg, _thumb.jpg, _tiny.jpg 與 assestg_{stage_id}_.mp3
  // =========================================================================
  case 'func_assess_stage_save':
    $stageID   = (int)($_POST['stage_id'] ?? 0);
    $stgCode   = strtoupper(trim((string)($_POST['stage_code'] ?? '')));
    $stgTitle  = trim((string)($_POST['stage_title'] ?? ''));
    $stgColor  = trim((string)($_POST['stage_color'] ?? '')) ?: null;
    $stgSort   = (int)($_POST['stage_sort'] ?? 10);
    $stgCta    = trim((string)($_POST['stage_cta'] ?? '')) ?: null;
    $stgQuote  = trim((string)($_POST['stage_quote'] ?? '')) ?: null;
    $stgStatus = (int)($_POST['stage_status'] ?? 1);
    $stgOpen   = trim((string)($_POST['stage_opening'] ?? '')) ?: null;
    $stgDesc   = trim((string)($_POST['stage_desc'] ?? '')) ?: null;

    if ($assessID <= 0 || $stgCode === '' || $stgTitle === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫情境代碼與情境名稱！']);
      exit();
    }

    // 檢查同評測下 stage_code 唯一性
    $dupStg = (int)DB->single(
      "SELECT stage_id FROM fsl_assess_stages WHERE assess_id = ? AND UPPER(stage_code) = ? AND stage_id != ?",
      array($assessID, $stgCode, $stageID)
    );
    if ($dupStg > 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => "本評測中已存在情境代碼「{$stgCode}」，請更換代碼！"]);
      exit();
    }

    $stgData = array(
      'assess_id'     => $assessID,
      'stage_code'    => $stgCode,
      'stage_title'   => $stgTitle,
      'stage_color'   => $stgColor,
      'stage_opening' => $stgOpen,
      'stage_desc'    => $stgDesc,
      'stage_quote'   => $stgQuote,
      'stage_cta'     => $stgCta,
      'stage_sort'    => $stgSort,
      'stage_status'  => $stgStatus
    );

    if ($stageID <= 0) {
      DB->insert('fsl_assess_stages', $stgData);
      $targetStgID = (int)DB->lastInsertId();
    } else {
      DB->update('fsl_assess_stages', $stgData, ['stage_id' => $stageID, 'assess_id' => $assessID]);
      $targetStgID = $stageID;
    }

    $mediaNotes = array();

    // 處理階段圖片上傳 -> assestg_{stage_id}_.jpg, _thumb.jpg, _tiny.jpg
    if ($targetStgID > 0 && !empty($_FILES['stage_img_file']) && $_FILES['stage_img_file']['error'] === UPLOAD_ERR_OK) {
      $imgSaved = _asse_save_uploaded_image($_FILES['stage_img_file']['tmp_name'], $uploadDir . 'assestg_' . $targetStgID);
      if ($imgSaved) {
        $mediaNotes[] = '情境圖片與縮圖已更新';
      } else {
        $mediaNotes[] = '情境圖片格式不支援（請使用 JPG/PNG/WebP）';
      }
    }

    // 處理階段音檔上傳 -> assestg_{stage_id}_.mp3
    if ($targetStgID > 0 && !empty($_FILES['stage_mp3_file']) && $_FILES['stage_mp3_file']['error'] === UPLOAD_ERR_OK) {
      $mp3Saved = _asse_save_uploaded_mp3($_FILES['stage_mp3_file'], $uploadDir . 'assestg_' . $targetStgID . '_.mp3');
      if ($mp3Saved) {
        $mediaNotes[] = '情境語音 MP3 已更新';
      } else {
        $mediaNotes[] = '情境音檔僅接受 .mp3 格式';
      }
    }

    $extraStr = !empty($mediaNotes) ? ('（' . implode('、', $mediaNotes) . '）') : '';
    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => '情境階段「' . $stgTitle . '」已成功儲存！' . $extraStr
    ]);
    exit();
  break;

  // =========================================================================
  // 6. 刪除單一情境階段（連同實體圖音檔與底下題目）
  // =========================================================================
  case 'func_assess_stage_delete':
    $stageID = (int)($_POST['stageID'] ?? 0);
    if ($stageID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的情境 ID！']);
      exit();
    }
    _asse_unlink_media($uploadDir, 'assestg_' . $stageID, 'all');
    DB->query("DELETE FROM fsl_assess_stages WHERE stage_id = ?", array($stageID));

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '情境階段及其關聯媒體與題目已刪除！']);
    exit();
  break;

  // =========================================================================
  // 7. 新增 / 編輯題目與整批選項 (func_assess_question_save)
  // =========================================================================
  case 'func_assess_question_save':
    $qID      = (int)($_POST['q_id'] ?? 0);
    $stageID  = (int)($_POST['stage_id'] ?? 0);
    $qCode    = strtoupper(trim((string)($_POST['q_code'] ?? '')));
    $qType    = trim((string)($_POST['q_type'] ?? 'single'));
    $nextCode = trim((string)($_POST['next_q_code'] ?? '')) ?: null;
    $qSort    = (int)($_POST['q_sort'] ?? 10);
    $qStatus  = (int)($_POST['q_status'] ?? 1);
    $qText    = trim((string)($_POST['q_text'] ?? ''));

    if ($assessID <= 0 || $stageID <= 0 || $qCode === '' || $qText === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫所屬情境、題號代碼與題目顯示文字！']);
      exit();
    }

    // 檢查同評測下 q_code 唯一性
    $dupQ = (int)DB->single(
      "SELECT q_id FROM fsl_assess_questions WHERE assess_id = ? AND UPPER(q_code) = ? AND q_id != ?",
      array($assessID, $qCode, $qID)
    );
    if ($dupQ > 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => "本評測中已存在題號「{$qCode}」，請更換題號！"]);
      exit();
    }

    // 檢核題目 JSON 欄位格式
    $nextRulesJson = _asse_normalize_json($_POST['next_rules'] ?? '');
    if ($nextRulesJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「條件式下一題 JSON (next_rules)」格式不合法！']);
      exit();
    }
    $exclJson = _asse_normalize_json($_POST['exclusive_options'] ?? '');
    if ($exclJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「互斥選項 JSON」格式不合法！']);
      exit();
    }
    $excdJson = _asse_normalize_json($_POST['exclude_options'] ?? '');
    if ($excdJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「排除選項 JSON」格式不合法！']);
      exit();
    }

    $ctxKeysJson = _asse_normalize_json($_POST['context_keys'] ?? '');
    if ($ctxKeysJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「前答變數脈絡 JSON (context_keys)」格式不合法（需為 JSON 陣列，如 ["primary_emotion"]）！']);
      exit();
    }
    $ctxFromJson = _asse_normalize_json($_POST['context_from'] ?? '');
    if ($ctxFromJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「引用上游題號 JSON (context_from)」格式不合法（需為 JSON 陣列，如 ["L1-Q01"]）！']);
      exit();
    }
    $tagsJson = _asse_normalize_json($_POST['tags'] ?? '');
    if ($tagsJson === false) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '「題目標籤 JSON (tags)」格式不合法（需為 JSON 陣列，如 ["emotion"]）！']);
      exit();
    }
    $qSaveData = array(
      'assess_id'          => $assessID,
      'stage_id'           => $stageID,
      'q_code'             => $qCode,
      'q_text'             => $qText,
      'q_type'             => in_array($qType, array('single', 'multi'), true) ? $qType : 'single',
      'options_from'       => trim((string)($_POST['options_from'] ?? '')) ?: null,
      'next_q_code'        => $nextCode,
      'action_category'    => trim((string)($_POST['action_category'] ?? '')) ?: null,
      'save_as'            => trim((string)($_POST['save_as'] ?? '')) ?: null,
      'save_single_as'     => trim((string)($_POST['save_single_as'] ?? '')) ?: null,
      'exclusive_options'  => $exclJson,
      'exclude_options'    => $excdJson,
      'next_rules'         => $nextRulesJson,
      'primary_selection'  => trim((string)($_POST['primary_selection'] ?? '')) ?: null,
      'tags'               => $tagsJson,
      'max_loop_attempts'  => max(0, (int)($_POST['max_loop_attempts'] ?? 0)),
      'context_keys'       => $ctxKeysJson,
      'context_from'       => $ctxFromJson,
      'intro_template'     => trim((string)($_POST['intro_template'] ?? '')) ?: null,
      'if_none_next'       => trim((string)($_POST['if_none_next'] ?? '')) ?: null,
      'allow_skip'         => ((int)($_POST['allow_skip'] ?? 0) === 1) ? 1 : 0,
      'reminder_text'      => trim((string)($_POST['reminder_text'] ?? '')) ?: null,
      'answer_status_text' => trim((string)($_POST['answer_status_text'] ?? '')) ?: null,
      'note'               => trim((string)($_POST['note'] ?? '')) ?: null,
      'q_sort'             => $qSort,
      'q_status'           => $qStatus
    );

    if ($qID <= 0) {
      DB->insert('fsl_assess_questions', $qSaveData);
      $targetQID = (int)DB->lastInsertId();
    } else {
      DB->update('fsl_assess_questions', $qSaveData, ['q_id' => $qID, 'assess_id' => $assessID]);
      $targetQID = $qID;
    }

    // 同步更新答案選項 (fsl_assess_options)
    $optIds     = (array)($_POST['opt_id'] ?? array());
    $optCodes   = (array)($_POST['opt_code'] ?? array());
    $optLetters = (array)($_POST['opt_letter'] ?? array());
    $optTexts   = (array)($_POST['opt_text'] ?? array());
    $optNexts   = (array)($_POST['opt_next_q_code'] ?? array());
    $optConds   = (array)($_POST['opt_cond_rules'] ?? array());
    $optSorts   = (array)($_POST['opt_sort'] ?? array());
    $optStats   = (array)($_POST['opt_status'] ?? array());

    $keepOptIds = array();
    $cntOpts = count($optCodes);

    for ($i = 0; $i < $cntOpts; $i++) {
      $oCode   = strtoupper(trim((string)($optCodes[$i] ?? '')));
      $oLetter = strtoupper(trim((string)($optLetters[$i] ?? '')));
      $oText   = trim((string)($optTexts[$i] ?? ''));
      if ($oCode === '' || $oText === '') continue;

      $oId   = (int)($optIds[$i] ?? 0);
      $oCond = _asse_normalize_json($optConds[$i] ?? '');
      if ($oCond === false) $oCond = null;

      $optData = array(
        'q_id'        => $targetQID,
        'opt_code'    => $oCode,
        'opt_letter'  => ($oLetter !== '') ? $oLetter : chr(65 + ($i % 26)),
        'opt_text'    => $oText,
        'next_q_code' => trim((string)($optNexts[$i] ?? '')) ?: null,
        'cond_rules'  => $oCond,
        'opt_sort'    => (int)($optSorts[$i] ?? (($i + 1) * 10)),
        'opt_status'  => (int)($optStats[$i] ?? 1)
      );

      if ($oId > 0) {
        DB->update('fsl_assess_options', $optData, ['opt_id' => $oId, 'q_id' => $targetQID]);
        $keepOptIds[] = $oId;
      } else {
        DB->insert('fsl_assess_options', $optData);
        $keepOptIds[] = (int)DB->lastInsertId();
      }
    }

    // 清除前端已移除的舊選項
    if (!empty($keepOptIds)) {
      $inPlaceholders = implode(',', array_fill(0, count($keepOptIds), '?'));
      $delParams = array_merge(array($targetQID), $keepOptIds);
      DB->query("DELETE FROM fsl_assess_options WHERE q_id = ? AND opt_id NOT IN ({$inPlaceholders})", $delParams);
    } else {
      DB->query("DELETE FROM fsl_assess_options WHERE q_id = ?", array($targetQID));
    }

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "題目「{$qCode}」與所有選項已成功儲存！"
    ]);
    exit();
  break;

  // =========================================================================
  // 8. 刪除單一題目（連同選項）
  // =========================================================================
  case 'func_assess_question_delete':
    $qID = (int)($_POST['qID'] ?? 0);
    if ($qID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的題目 ID！']);
      exit();
    }
    DB->query("DELETE FROM fsl_assess_questions WHERE q_id = ?", array($qID));
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '題目與關聯選項已成功刪除！']);
    exit();
  break;

  // =========================================================================
  // 9. 手動為會員開通輔具權限並設定 max_attempts (func_assess_grant_member)
  // =========================================================================
  case 'func_assess_grant_member':
    $mbID        = (int)($_POST['mbID'] ?? 0);
    $maxAttempts = (int)($_POST['maxAttempts'] ?? 1);
    $sendNotify  = ((int)($_POST['sendNotify'] ?? 0) === 1);

    if ($assessID <= 0 || $mbID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請選擇有效的評測輔具與目標會員！']);
      exit();
    }

    $assessRow = DB->row("SELECT assess_id, assess_title, entry_q_code FROM fsl_assessments WHERE assess_id = ?", array($assessID));
    if (!$assessRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定的評測與課程輔具！']);
      exit();
    }

    // 產生標準 UUIDv4
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    $sessUuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));

    // 先同步更新該會員在此輔具既有的場次上限，確保 MAX(max_attempts) 一致
    $up = DB->query(
      "UPDATE fsl_assess_sessions SET max_attempts = ? WHERE assess_id = ? AND mb_id = ?",
      array($maxAttempts, $assessID, $mbID)
    );

    // 建立一筆全新待啟動的授權工作階段
    $entryCode = !empty($assessRow['entry_q_code']) ? $assessRow['entry_q_code'] : 'L1-Q01';
    $ins = DB->insert('fsl_assess_sessions', array(
      'sess_uuid'         => $sessUuid,
      'assess_id'         => $assessID,
      'mb_id'             => $mbID,
      'current_mode'      => 'welcome', // stage-intro
      'current_stage_idx' => 0,
      'current_q_code'    => $entryCode,
      'path_json'         => json_encode(array(), JSON_UNESCAPED_UNICODE),
      'answers_json'      => json_encode(new stdClass(), JSON_UNESCAPED_UNICODE),
      'sess_status'       => 1,
      'max_attempts'      => $maxAttempts
    ));

    // 若勾選發送通知，寫入會員中心通知並依系統設定同步寄信
    $aTitle   = $assessRow['assess_title'];
    $quotaTxt = ($maxAttempts < 0) ? '無限次使用' : "最高 {$maxAttempts} 次使用";
    $extraTip = '';

    if ($sendNotify) {
      $notiRes = _fn_send_member_noti(
          $mbID,
          "【課程輔具開通通知】{{member_name}} 您已獲得「{$aTitle}」使用權限",
          "親愛的 {{member_name}} 會員您好，專屬課程輔具「{$aTitle}」（{$quotaTxt}）已為您開通！請前往會員中心「課程輔具」點擊啟動探索。",
          [
              'category' => 1, // 1-system, 2-order, 3-support, 4-promo
              'cta_text' => '立即前往開啟輔具',
              'cta_url'  => 'https://www.5seasonlife.com/devices/'
          ]
      );
      if (!empty($notiRes['ok'])) {
        $extraTip = !empty($notiRes['mail_sent']) ? '（已同步發送站內通知與 Email）' : '（已發送站內通知）';
      }
    }

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "已成功為會員 #{$mbID} 開通「{$aTitle}」（{$quotaTxt}）！{$extraTip}"
    ]);
    exit();
  break;

  // =========================================================================
  // 10. 修改單筆場次的最高使用次數上限 (func_assess_update_max_attempts)
  // =========================================================================
  case 'func_assess_update_max_attempts':
    $sessID      = (int)($_POST['sessID'] ?? 0);
    $maxAttempts = max(0, (int)($_POST['maxAttempts'] ?? 1));

    if ($sessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的作答場次 ID！']);
      exit();
    }

    $sessRow = DB->row("SELECT assess_id, mb_id FROM fsl_assess_sessions WHERE sess_id = ?", array($sessID));
    if (!$sessRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到該作答場次紀錄！']);
      exit();
    }

    // 同步更新該會員在此輔具的最高使用次數上限
    if (!empty($sessRow['mb_id'])) {
      DB->query(
        "UPDATE fsl_assess_sessions SET max_attempts = ? WHERE assess_id = ? AND mb_id = ?",
        array($maxAttempts, (int)$sessRow['assess_id'], (int)$sessRow['mb_id'])
      );
    } else {
      DB->update('fsl_assess_sessions', ['max_attempts' => $maxAttempts], ['sess_id' => $sessID]);
    }

    $label = ($maxAttempts === 0) ? '無限次使用' : "{$maxAttempts} 次";
    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "最高使用次數已更新為「{$label}」！"
    ]);
    exit();
  break;

  // =========================================================================
  // 11. 課程講師依梯次一鍵批次開通輔具 (func_assess_batch_grant_course)
  // =========================================================================
  case 'func_assess_batch_grant_course':
    $courseSessID = (int)($_POST['courseSessID'] ?? 0);
    $scope        = trim((string)($_POST['scope'] ?? 'all')); // all=全員, completed=僅正常完課學員
    $maxAttempts  = max(0, (int)($_POST['maxAttempts'] ?? 1));

    if ($assessID <= 0 || $courseSessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請選擇有效的輔具與課程梯次！']);
      exit();
    }

    $assessRow = DB->row("SELECT assess_id, assess_title, entry_q_code FROM fsl_assessments WHERE assess_id = ?", array($assessID));
    if (!$assessRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定的評測輔具！']);
      exit();
    }

    // 撈取該梯次符合條件的學員 (已付款 enr_pay_status IN (1,2) 且狀態有效)
    $sqlEnrolls = "
      SELECT DISTINCT e.mb_id
      FROM fsl_course_enrolls e
      INNER JOIN fsl_course_sessions s ON e.sess_id = s.sess_id
      WHERE e.sess_id = ?
        AND e.enr_pay_status IN (1, 2)
        AND e.enr_status != 0
    ";
    if ($scope === 'completed') {
      $sqlEnrolls .= " AND e.enr_done_lessons >= COALESCE(s.sess_lesson, 1) ";
    }

    $students = DB->query($sqlEnrolls, array($courseSessID));
    if (empty($students)) {
      $emptyMsg = ($scope === 'completed') ? '該梯次目前尚無符合「正常完課」條件的學員！' : '該梯次目前尚無有效報名學員！';
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => $emptyMsg]);
      exit();
    }

    $entryCode    = !empty($assessRow['entry_q_code']) ? $assessRow['entry_q_code'] : 'L1-Q01';
    $aTitle       = $assessRow['assess_title'];
    $quotaTxt     = ($maxAttempts === 0) ? '無限次使用' : "最高 {$maxAttempts} 次使用";
    $grantedMbIds = [];

    foreach ($students as $stu) {
      $mbID = (int)$stu['mb_id'];
      if ($mbID <= 0) continue;

      // 更新該會員既有場次的上限
      DB->query(
        "UPDATE fsl_assess_sessions SET max_attempts = ? WHERE assess_id = ? AND mb_id = ?",
        array($maxAttempts, $assessID, $mbID)
      );

      // 若該會員完全沒有該輔具場次，建立一筆初始待啟動授權場次
      $existCnt = (int)DB->single(
        "SELECT COUNT(*) FROM fsl_assess_sessions WHERE assess_id = ? AND mb_id = ? AND sess_status != 0",
        array($assessID, $mbID)
      );
      if ($existCnt === 0) {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        DB->insert('fsl_assess_sessions', array(
          'sess_uuid'         => $uuid,
          'assess_id'         => $assessID,
          'mb_id'             => $mbID,
          'current_mode'      => 'welcome', // stage-intro
          'current_stage_idx' => 0,
          'current_q_code'    => $entryCode,
          'path_json'         => json_encode(array(), JSON_UNESCAPED_UNICODE),
          'answers_json'      => json_encode(new stdClass(), JSON_UNESCAPED_UNICODE),
          'sess_status'       => 1,
          'max_attempts'      => $maxAttempts
        ));
      }

      $grantedMbIds[] = $mbID;
    }

    // 迴圈結束後一次性呼叫批次通知函式（單次查詢動態變數 + SMTP 連線複用/自動入佇列）
    $grantedCnt = count($grantedMbIds);
    $extraTip   = '';

    if ($grantedCnt > 0) {
      $batchRes = _fn_send_member_noti_batch(
        $grantedMbIds,
        "【課程輔具開通通知】{{member_name}} 您已獲得「{$aTitle}」使用權限",
        "親愛的 {{member_name}} 會員您好，課程講師已為您開通專屬課程輔具「{$aTitle}」（{$quotaTxt}）！請前往會員中心「課程輔具」點擊啟動探索。",
        [
          'category' => 1,
          'context'  => ['sess_id' => $courseSessID],
          'cta_text' => '立即前往開啟輔具',
          'cta_url'  => 'https://www.5seasonlife.com/devices/'
        ]
      );
      if (!empty($batchRes['mail_count'])) {
        $modeTxt  = (($batchRes['mail_mode'] ?? '') === 'queue') ? '已排入 Email 佇列' : '已同步寄出 Email';
        $extraTip = "（{$modeTxt} {$batchRes['mail_count']} 封）";
      }
    }

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "已成功為 {$grantedCnt} 位學員開通「{$aTitle}」（{$quotaTxt}）並發送通知！{$extraTip}"
    ]);
    exit();
  break;

  // =========================================================================
  // 12. 單堂課次一鍵開通專屬輔具給本梯次學員 (func_assess_lesson_grant)
  // =========================================================================
  case 'func_assess_lesson_grant':
    $courseSessID = (int)($_POST['courseSessID'] ?? 0);
    $lessTitle    = trim((string)($_POST['lessTitle'] ?? ''));
    $lessID       = (int)($_POST['lessID'] ?? 0);
    $scope        = trim((string)($_POST['scope'] ?? 'all')); // all=本梯次全員, attended=已簽到或完課學員
    $maxAttempts  = max(0, (int)($_POST['maxAttempts'] ?? 1));

    if ($assessID <= 0 || $courseSessID <= 0 || $lessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '缺少必要的輔具、梯次或單堂課次參數！']);
      exit();
    }

    $assessRow = DB->row("SELECT assess_id, assess_title, entry_q_code FROM fsl_assessments WHERE assess_id = ?", array($assessID));
    $lessonRow = DB->row("SELECT less_id, less_no, less_title FROM fsl_course_lessons WHERE less_id = ? AND sess_id = ?", array($lessID, $courseSessID));
    if (!$assessRow || !$lessonRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定的輔具或單堂課次資料！']);
      exit();
    }

    // 1. 同步將此輔具綁定更新至該單堂課次 (fsl_course_lessons)
    DB->update('fsl_course_lessons', array(
      'assess_id'           => $assessID,
      'assess_max_attempts' => $maxAttempts
    ), array('less_id' => $lessID, 'sess_id' => $courseSessID));

    // 2. 撈取本梯次符合開通條件的學員
    $sqlEnrolls = "
      SELECT DISTINCT mb_id
      FROM fsl_course_enrolls
      WHERE sess_id = ?
        AND enr_pay_status IN (1, 2)
        AND enr_status != 0
        AND mb_id > 0
    ";
    if ($scope === 'attended') {
      // 僅限本梯次已簽到(1)、已簽退(2)或已完課(enr_status=2)學員
      $sqlEnrolls .= " AND (enr_attend_status IN (1, 2) OR enr_status = 2) ";
    }

    $students = DB->query($sqlEnrolls, array($courseSessID));
    if (empty($students)) {
      $emptyMsg = ($scope === 'attended') ? '本梯次目前尚無已簽到或完課的學員！' : '本梯次目前尚無有效報名學員！';
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => $emptyMsg]);
      exit();
    }

    $entryCode    = !empty($assessRow['entry_q_code']) ? $assessRow['entry_q_code'] : 'L1-Q01';
    $aTitle       = $assessRow['assess_title'];
    $lessLabel    = '第 ' . (int)$lessonRow['less_no'] . ' 堂';
    $displayLess  = ($lessTitle !== '') ? $lessTitle : (!empty($lessonRow['less_title']) ? $lessonRow['less_title'] : $lessLabel);
    $quotaTxt     = ($maxAttempts === 0) ? '無限次使用' : "最高 {$maxAttempts} 次使用";
    $grantedMbIds = [];

    foreach ($students as $stu) {
      $mbID = (int)$stu['mb_id'];
      if ($mbID <= 0) continue;

      DB->query(
        "UPDATE fsl_assess_sessions SET max_attempts = ? WHERE assess_id = ? AND mb_id = ?",
        array($maxAttempts, $assessID, $mbID)
      );

      $existCnt = (int)DB->single(
        "SELECT COUNT(*) FROM fsl_assess_sessions WHERE assess_id = ? AND mb_id = ? AND sess_status != 0",
        array($assessID, $mbID)
      );
      if ($existCnt === 0) {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        DB->insert('fsl_assess_sessions', array(
          'sess_uuid'         => $uuid,
          'assess_id'         => $assessID,
          'mb_id'             => $mbID,
          'current_mode'      => 'welcome', // stage-intro
          'current_stage_idx' => 0,
          'current_q_code'    => $entryCode,
          'path_json'         => json_encode(array(), JSON_UNESCAPED_UNICODE),
          'answers_json'      => json_encode(new stdClass(), JSON_UNESCAPED_UNICODE),
          'sess_status'       => 1,
          'max_attempts'      => $maxAttempts
        ));
      }

      $grantedMbIds[] = $mbID;
    }

    // 迴圈結束後一次性呼叫批次通知函式（單次查詢動態變數 + SMTP 連線複用/自動入佇列）
    $grantedCnt = count($grantedMbIds);
    $extraTip   = '';

    if ($grantedCnt > 0) {
      $batchRes = _fn_send_member_noti_batch(
        $grantedMbIds,
        "【{$displayLess} 課程輔具解鎖】「{$aTitle}」已開放使用",
        "親愛的 {{member_name}} 學員您好，配合課程「{$displayLess}」進度，專屬課程輔具「{$aTitle}」（{$quotaTxt}）已為您開通！請前往會員中心「課程輔具」啟動探索。",
        [
          'category' => 1,
          'context'  => ['sess_id' => $courseSessID],
          'cta_text' => '立即前往開啟輔具',
          'cta_url'  => 'https://www.5seasonlife.com/devices/'
        ]
      );
      if (!empty($batchRes['mail_count'])) {
        $modeTxt  = (($batchRes['mail_mode'] ?? '') === 'queue') ? '已排入 Email 佇列' : '已同步寄出 Email';
        $extraTip = "（{$modeTxt} {$batchRes['mail_count']} 封）";
      }
    }

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "已綁定{$lessLabel}輔具並成功為 {$grantedCnt} 位學員開通「{$aTitle}」（{$quotaTxt}）！{$extraTip}"
    ]);
    exit();
  break;

  // =========================================================================
  // 13. 撤銷 / 鎖定特定學員的輔具使用權限 (func_assess_revoke_member)
  // =========================================================================
  case 'func_assess_revoke_member':
    $sessID = (int)($_POST['sessID'] ?? 0);
    $mbID   = (int)($_POST['mbID'] ?? 0);

    if ($sessID > 0) {
      $row = DB->row("SELECT assess_id, mb_id FROM fsl_assess_sessions WHERE sess_id = ?", array($sessID));
      if ($row) {
        $assessID = (int)$row['assess_id'];
        $mbID     = (int)$row['mb_id'];
      }
    }

    if ($assessID <= 0 || $mbID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到對應的學員或輔具授權資料！']);
      exit();
    }

    // 將該學員在此輔具的所有場次狀態標記為 0 (已撤銷鎖定)，保留歷史答題紀錄
    DB->query(
      "UPDATE fsl_assess_sessions SET sess_status = 0 WHERE assess_id = ? AND mb_id = ?",
      array($assessID, $mbID)
    );

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => "已撤銷會員 #{$mbID} 的此項課程輔具權限（前台已恢復鎖定）！"
    ]);
    exit();
  break;



  default:
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的操作指令！']);
    exit();
  break;
}
