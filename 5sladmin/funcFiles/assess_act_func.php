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
  $str = trim((string)$raw);
  if ($str === '') return null;
  $decoded = json_decode($str, true);
  if (json_last_error() !== JSON_ERROR_NONE) {
    return false;
  }
  return json_encode($decoded, JSON_UNESCAPED_UNICODE);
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

  default:
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的操作指令！']);
    exit();
  break;
}
