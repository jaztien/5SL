<?php
// toolFiles/assess_guard.inc.php - 課程輔具進場權限與使用次數守衛
$frontInit = dirname(__DIR__) . '/includeFiles/cli.init.inc.php';
require_once file_exists($frontInit) ? $frontInit : (dirname(__DIR__) . '/5sladmin/includeFiles/cli.init.inc.php');
require_once ADMIN_PATH . 'includeFiles/db.inc.php';

$mb_id      = (int)($_SESSION['mbID'] ?? $_SESSION['user_id'] ?? 0);
$assessCode = strtoupper(trim((string)($_GET['assess_code'] ?? $DEFAULT_ASSESS_CODE ?? 'DIAGNOSING_RUT')));
$reqUuid    = trim((string)($_GET['sess_uuid'] ?? ''));

// 1. 檢查會員是否已登入
if ($mb_id <= 0) {
  $redir = urlencode($_SERVER['REQUEST_URI'] ?? 'member/devices');
  header("Location: " . BASE_URL . "login?redirect=" . $redir);
  exit();
}

// 2. 取得評測輔具主檔
$assessInfo = DB->row("SELECT * FROM fsl_assessments WHERE UPPER(assess_code) = ? AND assess_status = 1", array($assessCode));
if (!$assessInfo) {
  echo "<script>alert('找不到此課程輔具或輔具尚未開放！'); window.location.href='" . BASE_URL . "member/devices';</script>";
  exit();
}
$assessId = (int)$assessInfo['assess_id'];

// 3. 檢查該會員是否具備講師/後台開通授權與最高使用次數 (max_attempts)
$stat = DB->row("
  SELECT COUNT(*) AS used_attempts, MAX(max_attempts) AS max_attempts
  FROM fsl_assess_sessions
  WHERE assess_id = ? AND mb_id = ? AND sess_status != 0
", array($assessId, $mb_id));

$usedAttempts = (int)($stat['used_attempts'] ?? 0);
$maxAttempts  = (int)($stat['max_attempts'] ?? 0);

// 3. 檢查該會員是否具備授權記錄
if ($usedAttempts === 0) {
  echo "<script>alert('您尚未獲得此課程輔具的使用授權，請等待課程講師開通後再行進入！'); window.location.href='" . BASE_URL . "member/devices';</script>";
  exit();
}

// 4. 尋找目前是否有「進行中 (sess_status = 1)」的場次可續接
$activeSession = null;
if ($reqUuid !== '') {
  $activeSession = DB->row(
    "SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ? AND assess_id = ? AND mb_id = ? AND sess_status = 1",
    array($reqUuid, $assessId, $mb_id)
  );
}
if (!$activeSession) {
  $activeSession = DB->row(
    "SELECT * FROM fsl_assess_sessions WHERE assess_id = ? AND mb_id = ? AND sess_status = 1 ORDER BY sess_id DESC LIMIT 1",
    array($assessId, $mb_id)
  );
}

// 5. 若無進行中場次，檢查是否已達最高使用次數；未達上限則自動建立新場次
if (!$activeSession) {
  if ($maxAttempts > 0 && $usedAttempts >= $maxAttempts) {
    echo "<script>alert('您已達到此課程輔具的最高使用次數上限（{$maxAttempts} 次）！'); window.location.href='" . BASE_URL . "member/devices';</script>";
    exit();
  }

  $bytes = random_bytes(16);
  $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
  $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
  $newUuid  = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
  $entryQ   = !empty($assessInfo['entry_q_code']) ? $assessInfo['entry_q_code'] : 'L1-Q01';

  DB->insert('fsl_assess_sessions', array(
    'sess_uuid'         => $newUuid,
    'assess_id'         => $assessId,
    'mb_id'             => $mb_id,
    'current_mode'      => 'stage-intro',
    'current_stage_idx' => 0,
    'current_q_code'    => $entryQ,
    'path_json'         => json_encode(array(), JSON_UNESCAPED_UNICODE),
    'answers_json'      => json_encode(new stdClass(), JSON_UNESCAPED_UNICODE),
    'sess_status'       => 1,
    'max_attempts'      => $maxAttempts
  ));
  $newSessId     = (int)DB->lastInsertId();
  $activeSession = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_id = ?", array($newSessId));
}

// 驗證通過！頁面後續可直接使用 $assessInfo 與 $activeSession
