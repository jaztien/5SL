<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/course_lessons.inc.php');
require_once(ADMIN_PATH . 'includeFiles/zoom_session.inc.php');
header('Content-Type: application/json; charset=utf-8');

// 1. 驗證管理者登入 Session 與 CSRF Token
if (empty($_SESSION['SESS_AD_ID'])) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '登入已逾時，請重新登入後台系統！']);
  exit();
}

$token    = $_POST['token'] ?? '';
$formAcce = trim((string)($_POST['formAcce'] ?? ''));
$formData = (array)($_POST['arrDatA'] ?? array());
$csID     = (int)($_POST['csID'] ?? 0);
$imgUp    = trim((string)($_POST['imgUp'] ?? ''));

if (function_exists('_fn_chkToken') && !_fn_chkToken($token)) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '安全驗證失敗（Token 無效），請重新整理頁面後再試！']);
  exit();
}

switch ($formAcce) {

  // =========================================================================
  // 1. 新增 / 更新課程與價格方案 (func_cs_addnew / func_cs_infoUpdate)
  // =========================================================================
  case 'func_cs_addnew':
  case 'func_cs_infoUpdate':

  $acc = ($formAcce === 'func_cs_addnew') ? 'add' : 'up';

    if (empty(trim((string)($formData['course_title'] ?? '')))) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請填寫課程或價格卡片主標題！']);
      exit();
    }

    $upTime = date('Y-m-d H:i:s');
    //$formData['parent_id']           = (int)($formData['parent_id'] ?? 0);
    //$formData['course_show_pricing'] = (int)($formData['course_show_pricing'] ?? 1);
    //$formData['course_is_hot']       = (int)($formData['course_is_hot'] ?? 0);
    //$formData['course_sort']         = (int)($formData['course_sort'] ?? 100);
    //$formData['course_type']         = (int)($formData['course_type'] ?? 1);
    //$formData['course_cost']         = (float)($formData['course_cost'] ?? 0);
    //$formData['course_lesson']       = max(1, (int)($formData['course_lesson'] ?? 1));
    //$formData['course_duration']     = max(15, (int)($formData['course_duration'] ?? 60));
    //$formData['course_max']          = max(1, (int)($formData['course_max'] ?? 20));
    //$formData['course_status']       = (int)($formData['course_status'] ?? 1);
    //$formData['course_startdate']    = !empty($formData['course_startdate']) ? $formData['course_startdate'] : date('Y-m-d');
    //$formData['course_starttime']    = !empty($formData['course_starttime']) ? $formData['course_starttime'] : '14:00:00';

    if ($acc === 'add') {
      $formData['course_published'] = $upTime;
      //$formData['course_ribbon']    = '';
      $res   = DB->insert('fsl_courses', $formData);
      $newID = (int)DB->lastInsertId();
      $targetID = $newID;

      $parentId  = (int)($formData['parent_id'] ?? 0);
      $startDate = trim((string)($formData['course_startdate'] ?? ''));
      if ($parentId === 0 && $newID > 0 && $startDate !== '' && function_exists('_fn_generate_course_lessons')) {
        $insFirstSess = array(
          'course_id'      => $newID,
          'sess_batch'     => 1,
          'sess_startdate' => $startDate,
          'sess_starttime' => !empty($formData['course_starttime']) ? $formData['course_starttime'] : '14:00:00',
          //'sess_location'  => !empty($formData['course_location']) ? $formData['course_location'] : '線上視訊會議室',
          'sess_enrollee'  => 0,
          'sess_status'    => 1
        );
        DB->insert('fsl_course_sessions', $insFirstSess);
        $firstSessId = (int)DB->lastInsertId();

        $insFirstSess['sess_lesson']   = max(1, (int)($formData['course_lesson'] ?? 1));
        $insFirstSess['sess_duration'] = max(15, (int)($formData['course_duration'] ?? 60));
        $insFirstSess['sess_onweek']   = $formData['course_onweek'] ?? '';
        _fn_generate_course_lessons($newID, $firstSessId, $formData['course_title'], $insFirstSess);
      }
      
    } else {
      if ($csID <= 0) {
        echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的課程 ID！']);
        exit();
      }
      if ($formData['parent_id'] === $csID) {
        echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '方案不可關聯自己作為主課程！']);
        exit();
      }
      $formData['course_updated'] = $upTime;
      $res      = DB->update('fsl_courses', $formData, ['course_id' => $csID]);
      $targetID = $csID;

      // 若為主課程且有開啟同步重算，同步更新旗下進行中梯次的日曆排程
      // 在「課程」的編輯操作下，暫時不開放同步功能，所有「課程」編輯過後會聯動「梯次的變動」，代表為不小的變動
      // ，有可能影響較為廣泛，可以選擇另開課程，或是手動編輯相關「梯次」內容。
      /*
      if ((int)($formData['parent_id'] ?? 0) === 0 && function_exists('_fn_sync_session_schedules')) {
        $activeSessList = DB->query(
          "SELECT * FROM fsl_course_sessions WHERE course_id = ? AND sess_status IN (1, 2)",
          array($csID)
        );
        if (is_array($activeSessList)) {
          foreach ($activeSessList as $asRow) {
            $asRow['sess_lesson']   = max(1, (int)($asRow['sess_lesson'] ?? $formData['course_lesson'] ?? 1));
            $asRow['sess_duration'] = max(15, (int)($asRow['sess_duration'] ?? $formData['course_duration'] ?? 60));
            _fn_sync_session_schedules($targetID, (int)$asRow['sess_id'], $formData['course_title'], $asRow);
          }
        }
      }
        */

    }

    // 處理課程封面裁切圖上傳
    $imgMsg = '';
    if ($targetID > 0 && $imgUp !== '') {
      $imgOk = _fn_image_upload($imgUp, ADMIN_PATH . 'uploadFiles/cs/cimg_' . $targetID, 800, 600);
      if ($imgOk) {
        $imgMsg = '並同步更新封面圖！';
      }
    }

    $rtnArr = array(
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => '課程與價格方案資料已成功' . ($acc === 'add' ? '建立' : '更新') . '！' . $imgMsg,
      'upTime'  => $upTime
    );
    if ($acc === 'add') {
      $rtnArr['newID'] = $newID;
    }
    echo json_encode($rtnArr);
    exit();
  break;

  // =========================================================================
  // 2. 軟刪除課程方案 (func_cs_delete)
  // =========================================================================
  case 'func_cs_delete':
    if ($csID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的課程 ID！']);
      exit();
    }
    DB->update('fsl_courses', ['course_status' => 9], ['course_id' => $csID]);
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '課程方案已成功刪除封存！']);
    exit();
  break;

  // =========================================================================
  // 3. 開課梯次管理：新增 / 切換狀態 / 刪除 (fsl_course_sessions)
  // =========================================================================
  case 'func_sess_add':
    $masterID  = (int)($_POST['masterID'] ?? 0);
    $batch     = max(1, min(127, (int)($_POST['sess_batch'] ?? 1)));
    $startDate = trim((string)($_POST['sess_startdate'] ?? ''));
    $startTime = trim((string)($_POST['sess_starttime'] ?? '14:00:00'));
    $location  = trim((string)($_POST['sess_location'] ?? ''));
    $batchMode = (int)($_POST['sess_batchmode'] ?? 1); // 0 實體 / 1 線上 / 2 混合

    if ($masterID <= 0 || $startDate === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫開課日期與梯次編號！']);
      exit();
    }

    $mCourse = DB->row("SELECT course_title, course_lesson, course_duration FROM fsl_courses WHERE course_id = ?", array($masterID));
    if (!$mCourse) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定課程！']);
      exit();
    }
    if (DB->single("SELECT sess_id FROM fsl_course_sessions WHERE course_id = ? AND sess_batch = ?", array($masterID, $batch))) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => "第 {$batch} 梯次編號已使用過！"]);
      exit();
    }

    // 堂數、時長、上課日必須在寫入前放進陣列，否則不會存進資料表
    $insSess = array(
      'course_id'      => $masterID,
      'sess_batch'     => $batch,
      'sess_startdate' => $startDate,
      'sess_starttime' => $startTime,
      'sess_location'  => ($location !== '' ? $location : '線上視訊會議室'),
      'sess_batchmode' => $batchMode,
      'sess_lesson'    => max(1, min(127, (int)($_POST['sess_lesson'] ?? $mCourse['course_lesson'] ?? 1))),
      'sess_duration'  => max(15, min(127, (int)($_POST['sess_duration'] ?? $mCourse['course_duration'] ?? 60))),
      'sess_onweek'    => trim((string)($_POST['sess_onweek'] ?? '')),
      'sess_enrollee'  => 0,
      'sess_status'    => 1
    );

    if ($batchMode > 0 && ($err = fn_zoom_check_schedule($startDate, $insSess['sess_lesson'], $insSess['sess_onweek'])) !== '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => $err]);
      exit();
    }

    DB->insert('fsl_course_sessions', $insSess);
    $newSessId = (int)DB->lastInsertId();

    $lessCnt = 0;
    if ($newSessId > 0 && function_exists('_fn_generate_course_lessons')) {
      $lessCnt = _fn_generate_course_lessons($masterID, $newSessId, $mCourse['course_title'], $insSess);
    }

    $tip = ($lessCnt > 0) ? "並自動展開 {$lessCnt} 堂課次與課前提醒！" : '';
    $msgType = 'success';
    try {
      fn_zoom_sync_session($newSessId);
    } catch (Throwable $e) {
      error_log("[Zoom] 梯次 {$newSessId} 建立會議失敗：" . $e->getMessage());
      $msgType = 'warning';
      $tip .= ' 但 Zoom 會議建立失敗，請稍後編輯此梯次並儲存以重試。';
    }

    echo json_encode(['RTN' => 1, 'msgType' => $msgType, 'msgStr' => "第 {$batch} 梯次已成功新增！{$tip}"]);
    exit();
  break;

  case 'func_sess_update':
    $sessID    = (int)($_POST['sessID'] ?? 0);
    $batch     = max(1, min(127, (int)($_POST['sess_batch'] ?? 1)));
    $startDate = trim((string)($_POST['sess_startdate'] ?? ''));
    $startTime = trim((string)($_POST['sess_starttime'] ?? '14:00:00'));
    $location  = trim((string)($_POST['sess_location'] ?? ''));

    if ($sessID <= 0 || $startDate === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫梯次 ID 與開課日期！']);
      exit();
    }

    $oldSess = DB->row("SELECT * FROM fsl_course_sessions WHERE sess_id = ?", array($sessID));
    if (!$oldSess) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定梯次資料！']);
      exit();
    }

    $masterID = (int)$oldSess['course_id'];
    $updSess  = array(
      'sess_batch'     => $batch,
      'sess_startdate' => $startDate,
      'sess_starttime' => $startTime,
      'sess_location'  => ($location !== '' ? $location : '線上視訊會議室')
    );
    if (isset($_POST['sess_altname']))   $updSess['sess_altname']   = trim((string)$_POST['sess_altname']);
    if (isset($_POST['sess_onweek']))    $updSess['sess_onweek']    = trim((string)$_POST['sess_onweek']);
    if (isset($_POST['sess_lesson']))    $updSess['sess_lesson']    = max(1, min(127, (int)$_POST['sess_lesson']));
    if (isset($_POST['sess_duration']))  $updSess['sess_duration']  = max(15, min(127, (int)$_POST['sess_duration']));
    if (isset($_POST['sess_batchmode'])) $updSess['sess_batchmode'] = (int)$_POST['sess_batchmode'];

    $mergedSess = array_merge($oldSess, $updSess);
    $hasMeeting = !empty($oldSess['sess_meetingid']);
    $scheduleChanged =
         $oldSess['sess_startdate'] !== $startDate
      || strtotime((string)$oldSess['sess_starttime']) !== strtotime($startTime)
      || (string)$oldSess['sess_onweek'] !== (string)$mergedSess['sess_onweek']
      || (int)$oldSess['sess_lesson']   !== (int)$mergedSess['sess_lesson']
      || (int)$oldSess['sess_duration'] !== (int)$mergedSess['sess_duration'];

    $err = '';
    if ((int)$mergedSess['sess_batchmode'] > 0) {
      $err = fn_zoom_check_schedule($startDate, (int)$mergedSess['sess_lesson'], (string)$mergedSess['sess_onweek']);
    }
    if ($hasMeeting && ((int)$oldSess['sess_lesson'] > 1) !== ((int)$mergedSess['sess_lesson'] > 1)) {
      $err = '已建立 Zoom 會議，無法在單堂與多堂之間切換，請另開新梯次！';
    }
    if ($hasMeeting && $scheduleChanged
        && DB->single("SELECT less_id FROM fsl_course_lessons WHERE sess_id = ? AND less_zoom_uuid IS NOT NULL LIMIT 1", array($sessID))) {
      $err = '此梯次已開始上課，不可整梯改期，請改用單堂改期！';
    }
    if ($err !== '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => $err]);
      exit();
    }

    DB->update('fsl_course_sessions', $updSess, ['sess_id' => $sessID]);

    // 更新課次與提醒（保留 less_id 與 Zoom 欄位；只有排程變更才重設時間）
    $schCnt = 0;
    $mCourse = DB->row("SELECT course_title FROM fsl_courses WHERE course_id = ?", array($masterID));
    if ($mCourse) {
      $schCnt = _fn_sync_course_lessons($masterID, $sessID, $mCourse['course_title'], $mergedSess, $scheduleChanged);
    }

    $msgType = 'success';
    $tip = '';
    try {
      // 排程沒變就不動 Zoom，避免蓋掉單堂調整
      if (!$hasMeeting || $scheduleChanged) {
        fn_zoom_sync_session($sessID);
      }
    } catch (Throwable $e) {
      error_log("[Zoom] 梯次 {$sessID} 同步失敗：" . $e->getMessage());
      $msgType = 'warning';
      $tip = ' 但 Zoom 同步失敗，請查看錯誤紀錄。';
    }

    echo json_encode(['RTN' => 1, 'msgType' => $msgType, 'msgStr' => "第 {$batch} 梯次已更新，並同步重整 {$schCnt} 堂課次！{$tip}"]);
    exit();
  break;

  case 'func_sess_delete':
    $sessID = (int)($_POST['sessID'] ?? 0);
    if ($sessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的梯次 ID！']);
      exit();
    }
    // 直接數報名紀錄，比 sess_enrollee 快取值可靠
    $enrolled = (int)DB->single("SELECT COUNT(*) FROM fsl_course_enrolls WHERE sess_id = ? AND enr_status <> 0", array($sessID));
    if ($enrolled > 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => "此梯次已有 {$enrolled} 位學員報名，無法直接刪除，請改用「切換狀態」關閉報名！"]);
      exit();
    }
    try {
      fn_zoom_delete_session($sessID);
    } catch (Throwable $e) {
      error_log("[Zoom] 梯次 {$sessID} 刪除會議失敗：" . $e->getMessage());
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => 'Zoom 會議刪除失敗，梯次尚未刪除，請稍後再試！']);
      exit();
    }
    DB->update('fsl_course_sessions', ['sess_status' => 9], ['sess_id' => $sessID]);
    $delLessons = DB->query("SELECT less_id FROM fsl_course_lessons WHERE sess_id = ? AND less_status = 1", array($sessID));
    if (is_array($delLessons) && !empty($delLessons)) {
      $inList = implode(',', array_map('intval', array_column($delLessons, 'less_id')));
      DB->query("DELETE FROM fsl_schedules WHERE sch_source = 2 AND cses_id IN ({$inList}) AND sch_exec_status = 0");
      DB->query("UPDATE fsl_course_lessons SET less_status = 9 WHERE less_id IN ({$inList})");
    }

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '開課梯次已刪除！']);
    exit();
  break;


  /* 
  case 'func_sess_add':
    $masterID  = (int)($_POST['masterID'] ?? 0);
    $batch     = max(1, (int)($_POST['sess_batch'] ?? 1));
    $startDate = trim((string)($_POST['sess_startdate'] ?? ''));
    $startTime = trim((string)($_POST['sess_starttime'] ?? '14:00:00'));
    $location  = trim((string)($_POST['sess_location'] ?? ''));

    if ($masterID <= 0 || $startDate === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫開課日期與梯次編號！']);
      exit();
    }

    $insSess = array(
      'course_id'      => $masterID,
      'sess_batch'     => $batch,
      'sess_startdate' => $startDate,
      'sess_starttime' => $startTime,
      'sess_location'  => ($location !== '' ? $location : '線上視訊會議室'),
      'sess_enrollee'  => 0,
      'sess_status'    => 1
    );
    //DB->insert('fsl_course_sessions', $insSess);
    //$newSessId = (int)DB->lastInsertId();
    $newSessId = 1;

    $lessCnt = 0;
    if ($newSessId > 0 && function_exists('_fn_generate_course_lessons')) {
      $mCourse = DB->row("SELECT course_title, course_lesson, course_duration FROM fsl_courses WHERE course_id = ?", array($masterID));
      if ($mCourse) {
        $insSess['sess_lesson']   = max(1, (int)($_POST['sess_lesson'] ?? $mCourse['course_lesson'] ?? 1));
        $insSess['sess_duration'] = max(15, (int)($_POST['sess_duration'] ?? $mCourse['course_duration'] ?? 60));
        $insSess['sess_onweek']   = trim((string)($_POST['sess_onweek'] ?? ''));
        //$lessCnt = _fn_generate_course_lessons($masterID, $newSessId, $mCourse['course_title'], $insSess);
        $lessCnt = 10;
      }
    }

    $tip = ($lessCnt > 0) ? "並自動展開 {$lessCnt} 堂課次與課前提醒！" : '';
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => "第 {$batch} 梯次已成功新增！{$tip}"]);

    exit();
  break;

  case 'func_sess_update':
    $sessID    = (int)($_POST['sessID'] ?? 0);
    $batch     = max(1, (int)($_POST['sess_batch'] ?? 1));
    $startDate = trim((string)($_POST['sess_startdate'] ?? ''));
    $startTime = trim((string)($_POST['sess_starttime'] ?? '14:00:00'));
    $location  = trim((string)($_POST['sess_location'] ?? ''));

    if ($sessID <= 0 || $startDate === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫梯次 ID 與開課日期！']);
      exit();
    }

    $oldSess = DB->row("SELECT * FROM fsl_course_sessions WHERE sess_id = ?", array($sessID));
    if (!$oldSess) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定梯次資料！']);
      exit();
    }

    $masterID = (int)$oldSess['course_id'];
    $updSess  = array(
      'sess_batch'     => $batch,
      'sess_startdate' => $startDate,
      'sess_starttime' => $startTime,
      'sess_location'  => ($location !== '' ? $location : '線上視訊會議室')
    );
    if (isset($_POST['sess_altname']))  $updSess['sess_altname']  = trim((string)$_POST['sess_altname']);
    if (isset($_POST['sess_onweek']))   $updSess['sess_onweek']   = trim((string)$_POST['sess_onweek']);
    if (isset($_POST['sess_lesson']))   $updSess['sess_lesson']   = max(1, (int)$_POST['sess_lesson']);
    if (isset($_POST['sess_duration'])) $updSess['sess_duration'] = max(15, (int)$_POST['sess_duration']);

    DB->update('fsl_course_sessions', $updSess, ['sess_id' => $sessID]);

    $schCnt = 0;
    if (function_exists('_fn_sync_session_schedules')) {
      $mCourse = DB->row("SELECT course_title, course_lesson, course_duration FROM fsl_courses WHERE course_id = ?", array($masterID));
      if ($mCourse) {
        $mergedSess = array_merge($oldSess, $updSess);
        $mergedSess['sess_lesson']   = max(1, (int)($mergedSess['sess_lesson'] ?? $mCourse['course_lesson'] ?? 1));
        $mergedSess['sess_duration'] = max(15, (int)($mergedSess['sess_duration'] ?? $mCourse['course_duration'] ?? 60));
        $schCnt = _fn_sync_session_schedules($masterID, $sessID, $mCourse['course_title'], $mergedSess);
      }
    }

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => "第 {$batch} 梯次已更新，並同步重整 {$schCnt} 堂日曆排程！"]);
    exit();
  break;
*/
  case 'func_sess_status':
    $sessID = (int)($_POST['sessID'] ?? 0);
    $status = (int)($_POST['status'] ?? 1);
    if ($sessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的梯次 ID！']);
      exit();
    }
    DB->update('fsl_course_sessions', ['sess_status' => $status], ['sess_id' => $sessID]);
    $sRow = DB->row(
      "SELECT s.*, c.course_title, c.course_lesson, c.course_duration FROM fsl_course_sessions s INNER JOIN fsl_courses c ON s.course_id = c.course_id WHERE s.sess_id = ?",
      array($sessID)
    );
    if ($sRow && function_exists('_fn_sync_course_lessons')) {
      $sRow['sess_status']   = $status;
      $sRow['sess_lesson']   = max(1, (int)($sRow['sess_lesson'] ?? $sRow['course_lesson'] ?? 1));
      $sRow['sess_duration'] = max(15, (int)($sRow['sess_duration'] ?? $sRow['course_duration'] ?? 60));
      _fn_sync_course_lessons((int)$sRow['course_id'], $sessID, $sRow['course_title'], $sRow);
    }

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '梯次開放狀態與日曆排程已同步更新！']);
    exit();
  break;

/*
  case 'func_sess_delete':
    $sessID = (int)($_POST['sessID'] ?? 0);
    if ($sessID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的梯次 ID！']);
      exit();
    }
    $enrolled = (int)DB->single("SELECT sess_enrollee FROM fsl_course_sessions WHERE sess_id = ?", array($sessID));
    if ($enrolled > 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => "此梯次已有 {$enrolled} 位學員報名，無法直接刪除，請改用「切換狀態」關閉報名！"]);
      exit();
    }
    DB->update('fsl_course_sessions', ['sess_status' => 9], ['sess_id' => $sessID]);
    $delLessons = DB->query("SELECT less_id FROM fsl_course_lessons WHERE sess_id = ? AND less_status = 1", array($sessID));
    if (is_array($delLessons) && !empty($delLessons)) {
      $inList = implode(',', array_map('intval', array_column($delLessons, 'less_id')));
      DB->query("DELETE FROM fsl_schedules WHERE sch_source = 2 AND cses_id IN ({$inList}) AND sch_exec_status = 0");
      DB->query("UPDATE fsl_course_lessons SET less_status = 9 WHERE less_id IN ({$inList})");
    }

    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '開課梯次已刪除！']);
    exit();
  break;
*/
  // =========================================================================
  // 4. 更新參與學員修課進度狀態 (fsl_course_enrolls)
  // =========================================================================
  case 'func_enroll_status':
    $enrID     = (int)($_POST['enrID'] ?? 0);
    $enrStatus = (int)($_POST['enrStatus'] ?? 1);
    if ($enrID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的報名紀錄 ID！']);
      exit();
    }
    DB->update('fsl_course_enrolls', ['enr_status' => $enrStatus], ['enr_id' => $enrID]);
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '學員修課進度狀態已更新！']);
    exit();
  break;

  // =========================================================================
  // 5. 特惠資格條件規則管理：新增 / 刪除 (fsl_eligibility_rules)
  // =========================================================================
  case 'func_rule_add':
    $ruleType = trim((string)($_POST['erule_type'] ?? ''));
    $ruleOp   = trim((string)($_POST['erule_operator'] ?? '='));
    $ruleVal  = trim((string)($_POST['erule_val'] ?? ''));
    $ruleMsg  = trim((string)($_POST['erule_fail_msg'] ?? ''));

    if ($csID <= 0 || $ruleType === '' || $ruleVal === '' || $ruleMsg === '') {
      echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '請完整填寫條件類型、比對值與提示警語！']);
      exit();
    }

    $insRule = array(
      'erule_target_type' => 1,
      'erule_target_id'   => $csID,
      'erule_type'        => $ruleType,
      'erule_operator'    => $ruleOp,
      'erule_val'         => $ruleVal,
      'erule_fail_msg'    => $ruleMsg,
      'erule_sort'        => 100,
      'erule_status'      => 1
    );
    DB->insert('fsl_eligibility_rules', $insRule);
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '購買資格條件規則已新增！']);
    exit();
  break;

  case 'func_rule_delete':
    $eruleID = (int)($_POST['eruleID'] ?? 0);
    if ($eruleID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的規則 ID！']);
      exit();
    }
    DB->query("DELETE FROM fsl_eligibility_rules WHERE erule_id = ?", array($eruleID));
    echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => '資格條件規則已移除！']);
    exit();
  break;

  default:
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的操作指令！']);
    exit();
  break;
}
