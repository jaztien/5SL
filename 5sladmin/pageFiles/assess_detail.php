<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

// 定義本頁面代碼（對應左側樹狀導航列與頂部操作面板）
define('PAGE_MARK', 'PG_ASSESS');
define('PAGE_ITEM', 'ITEM_ACT');
define('PAGE_TOPAUTH', true);
define('FORMEDIT_TOPAUTH', true);
define('bkRedir', 1);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

$assessID = currID;
$res      = ($assessID > 0) ? DB->row("SELECT * FROM fsl_assessments WHERE assess_id = ?", array($assessID)) : array();
if (!is_array($res)) $res = array();

// 主檔展示圖設定 (/5sladmin/uploadFiles/asse/asseimg_{id}_.jpg)
if (!empty($assessID) && file_exists(ADMIN_PATH . "uploadFiles/asse/asseimg_" . $assessID . "_.jpg")) {
  $cropImgDisplay = 'show';
  $mainimgpath    = '../uploadFiles/asse/asseimg_' . $assessID . '_.jpg?' . time();
  $mainimgchk     = 'asseimg_' . $assessID . '_.jpg';
} else {
  $cropImgDisplay = 'hide';
  $mainimgpath    = '../imageFiles/nopic_user_200x200.jpg';
  $mainimgchk     = '';
}

// 主檔音檔設定 (/5sladmin/uploadFiles/asse/asseimg_{id}_.mp3)
$hasMainMp3  = (!empty($assessID) && file_exists(ADMIN_PATH . "uploadFiles/asse/asseimg_" . $assessID . "_.mp3"));
$mainMp3Path = $hasMainMp3 ? ('../uploadFiles/asse/asseimg_' . $assessID . '_.mp3?t=' . filemtime(ADMIN_PATH . "uploadFiles/asse/asseimg_" . $assessID . "_.mp3")) : '';

// 查詢情境階段 (fsl_assess_stages)、題目 (fsl_assess_questions)、選項 (fsl_assess_options) 與作答場次 (fsl_assess_sessions)
$stageRows   = array();
$qRows       = array();
$optByQid    = array();
$sessionRows = array();
$doneSessCnt = 0;

if ($assessID > 0) {
  $stageRows = DB->query("
    SELECT * FROM fsl_assess_stages
    WHERE assess_id = ?
    ORDER BY stage_sort ASC, stage_id ASC
  ", array($assessID));
  if (!is_array($stageRows)) $stageRows = array();

  $qRows = DB->query("
    SELECT q.*, s.stage_code, s.stage_title
    FROM fsl_assess_questions q
    LEFT JOIN fsl_assess_stages s ON q.stage_id = s.stage_id
    WHERE q.assess_id = ?
    ORDER BY s.stage_sort ASC, q.q_sort ASC, q.q_id ASC
  ", array($assessID));
  if (!is_array($qRows)) $qRows = array();

  $allOpts = DB->query("
    SELECT o.*
    FROM fsl_assess_options o
    INNER JOIN fsl_assess_questions q ON o.q_id = q.q_id
    WHERE q.assess_id = ?
    ORDER BY o.opt_sort ASC, o.opt_id ASC
  ", array($assessID));
  if (is_array($allOpts)) {
    foreach ($allOpts as $op) {
      $optByQid[(int)$op['q_id']][] = $op;
    }
  }

  $sessionRows = DB->query("
    SELECT ss.*, m.mb_name, m.mb_email
    FROM fsl_assess_sessions ss
    LEFT JOIN fsl_members m ON ss.mb_id = m.mb_id
    WHERE ss.assess_id = ?
    ORDER BY ss.sess_id DESC
    LIMIT 200
  ", array($assessID));
  if (!is_array($sessionRows)) $sessionRows = array();

  foreach ($sessionRows as $sr) {
    if ((int)$sr['sess_status'] === 2) $doneSessCnt++;
  }
}

$catLabels = array(
  'assessment' => '評測題庫 (assessment)',
  'survey'     => '問卷調查 (survey)',
  'market'     => '市場調查 (market)'
);
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
  <title>Fifth Season Life 人生第五季 | 評測與課程輔具管理</title>

  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../pluginFiles/datatables3/datatables.min.css">
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <link rel="stylesheet" href="../pluginFiles/cropper/cropper.css" />
  <link rel="stylesheet" href="../cssFiles/5sl.fileupload.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">

  <style>
    .assess-cover-area.image_area label[for^="cropUploadImage"] {
      border-radius: 12px !important;
      border: 1px solid #dee2e6;
    }

    .assess-cover-area.image_area label[for^="cropUploadImage"] img.imgEDicon {
      border-radius: 12px !important;
    }

    .stage-card-item {
      border-left-width: 5px !important;
      transition: box-shadow 0.2s ease;
    }

    .stage-card-item:hover {
      box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.08);
    }

    .code-json-box {
      font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
      font-size: 0.82rem;
    }

    /*。*/
    #modalQuestionEdit .modal-content {
      max-height: 90vh;
    }

    #modalQuestionEdit #formQuestionSave {
      display: flex;
      flex-direction: column;
      max-height: 90vh;
      overflow: hidden;
    }

    #modalQuestionEdit .modal-body {
      overflow-y: auto;
      flex: 1 1 auto;
    }

    #modalQuestionEdit .modal-header,
    #modalQuestionEdit .modal-footer {
      flex-shrink: 0;
    }

  </style>
</head>

<body class="bg-body-tertiary theme-red">
  <div class="text-muted text-end fs-7 position-absolute top-0 end-0 pe-4 pt-1 ms-2"><i class="bi bi-file-earmark-code"></i> <?php echo basename(__FILE__); ?></div>
  <div class="app-wrapper">
    <main class="app-main">
      <!-- 頁頭導覽條 -->
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
              <h4 class="m-0">
                <?php echo !empty($assessID) ? "編輯" : "新增"; ?>評測與課程輔具
                <span class="fs-7">【ID: <?php echo $assessID; ?>】</span>
              </h4>
              <h6 class="m-0 fw-light text-muted fs-7 mt-1 lh-xs mb-n2"><i class="bi bi-arrow-return-right"></i> 設定評測主視覺圖文音檔、情境階段 (Stage)、題庫選項與跳題分流邏輯</h6>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end small mb-0">
                <li class="breadcrumb-item"><a href="ad_home.php">首頁</a></li>
                <li class="breadcrumb-item">互動活動管理</li>
                <li class="breadcrumb-item prevLink" style="cursor:pointer;" title="返回列表">評測與課程輔具管理</li>
                <li class="breadcrumb-item active"><?php echo !empty($assessID) ? "評測專案詳情" : "新增評測"; ?></li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <!-- 主要內容區域 -->
      <div class="app-content">
        <div class="container-fluid">
          <div class="row">
            <!-- 左側主視覺展示圖、主音檔與結構統計卡 -->
            <div class="col-md-3 mb-3">
              <div class="card card-danger card-outline shadow-lg">
                <div class="card-body box-profile">
                  <div class="text-center">
                    <div class="image_area assess-cover-area">
                      <i class="nav-icon bi bi-trash3 fs-4 cropImgTrash <?php echo $cropImgDisplay; ?>" id="btnDelMainImg" title="刪除主圖"></i>
                      <form method="post">
                        <label for="cropUploadImage">
                          <img id="avatarImage" name="avatarImage" class="img-fluid imgEDicon" src="<?php echo $mainimgpath; ?>" width="200" alt="評測主視覺圖" title="評測主視覺圖" />
                          <div class="overlay" style="border-radius: 0 0 12px 12px;">
                            <div class="overtext"><?php echo !empty($assessID) ? "更改" : "新增"; ?>主視覺圖</div>
                          </div>
                          <input type="file" name="image" class="image d-none" id="cropUploadImage" crop-width="400" crop-height="400">
                        </label>
                      </form>
                      <?php include('include_avatarmodal.php'); ?>
                    </div>
                  </div>
                  <h4 class="profile-username text-center mt-3 fs-5" id="sideAssessTitle"><?php echo !empty($res['assess_title']) ? htmlspecialchars($res['assess_title']) : ($assessID > 0 ? '未命名評測' : '新建立評測專案'); ?></h4>
                  <p class="text-danger text-center small fw-bold mb-3" id="sideAssessCat"><?php echo $catLabels[$res['assess_category'] ?? 'assessment'] ?? '評測題庫'; ?></p>

                  <!-- 主檔引導音檔區塊 (asseimg_{id}_.mp3) -->
                  <?php if ($assessID > 0): ?>
                    <div class="p-2 mb-3 bg-light border rounded-2">
                      <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="small fw-bold text-dark"><i class="bi bi-music-note-beamed text-danger me-1"></i>主檔引導音檔</span>
                        <?php if ($hasMainMp3): ?>
                          <button type="button" class="btn btn-outline-danger btn-xs py-0 px-1" id="btnDelMainMp3" title="刪除主音檔">
                            <i class="bi bi-trash3"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                      <?php if ($hasMainMp3): ?>
                        <audio controls class="w-100 mb-2" style="height: 32px;">
                          <source src="<?php echo $mainMp3Path; ?>" type="audio/mpeg">
                        </audio>
                      <?php else: ?>
                        <div class="text-muted small mb-2" style="font-size: 0.74rem;">尚未上傳 <code>asseimg_<?php echo $assessID; ?>_.mp3</code></div>
                      <?php endif; ?>
                      <div class="input-group input-group-sm">
                        <input type="file" class="form-control form-control-sm" id="mainMp3File" accept=".mp3,audio/mpeg">
                        <button type="button" class="btn btn-danger" id="btnUploadMainMp3" title="上傳 MP3"><i class="bi bi-upload"></i></button>
                      </div>
                    </div>
                  <?php endif; ?>

                  <ul class="list-group list-group-flush small">
                    <li class="list-group-item px-0 d-flex justify-content-between">
                      <b>啟用狀態</b>
                      <span id="sideAssessStatus" class="<?php echo ((int)($res['assess_status'] ?? 1) === 1) ? 'text-success fw-bold' : 'text-secondary'; ?>">
                        <?php echo ((int)($res['assess_status'] ?? 1) === 1) ? '啟用發布中' : '停用關閉'; ?>
                      </span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                      <b>評測代碼</b>
                      <code id="sideAssessCode"><?php echo !empty($res['assess_code']) ? htmlspecialchars($res['assess_code']) : '-'; ?></code>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                      <b>情境 / 題目數</b>
                      <span class="fw-bold text-primary"><?php echo count($stageRows); ?> 情境 / <?php echo count($qRows); ?> 題</span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                      <b>完成 / 總作答數</b>
                      <span class="fw-bold text-success"><?php echo number_format($doneSessCnt); ?> / <?php echo number_format(count($sessionRows)); ?></span>
                    </li>
                    <li class="list-group-item px-0 d-flex justify-content-between">
                      <b>最後更新</b>
                      <span class="text-muted" id="sideAssessUpdated"><?php echo $res['assess_updated'] ?? '-'; ?></span>
                    </li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- 右側多分頁管理區 -->
            <div class="col-md-9">
              <div class="card shadow-lg modern-card-tabs">
                <div class="card-header p-2">
                  <ul class="nav nav-tabs card-header-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                      <a class="nav-link active" href="#tabMenu1" data-index="1" data-bs-toggle="tab" data-topbut="1" role="tab">
                        <i class="bi bi-sliders me-1"></i>評測基本設定與流程規則
                      </a>
                    </li>
                    <?php if ($assessID > 0): ?>
                      <li class="nav-item" role="presentation">
                        <a class="nav-link" href="#tabMenu2" data-index="2" data-bs-toggle="tab" data-topbut="0" role="tab">
                          <i class="bi bi-layers me-1"></i>情境階段與圖音檔 (<?php echo count($stageRows); ?>)
                        </a>
                      </li>
                      <li class="nav-item" role="presentation">
                        <a class="nav-link" href="#tabMenu3" data-index="3" data-bs-toggle="tab" data-topbut="0" role="tab">
                          <i class="bi bi-list-check me-1"></i>題庫與選項邏輯 (<?php echo count($qRows); ?>)
                        </a>
                      </li>
                      <li class="nav-item" role="presentation">
                        <a class="nav-link" href="#tabMenu4" data-index="4" data-bs-toggle="tab" data-topbut="0" role="tab">
                          <i class="bi bi-people me-1"></i>受測者作答場次 (<?php echo count($sessionRows); ?>)
                        </a>
                      </li>
                    <?php endif; ?>
                  </ul>
                </div>

                <div class="card-body bg-opacity-50">
                  <div class="tab-content">
                    <!-- Tab 1: 評測主檔基本設定 -->
                    <div class="tab-pane fade show active" id="tabMenu1" role="tabpanel">
                      <form id="form_tabMenu1" action="../funcFiles/assess_act_func.php" method="post" data-func="func_assess_infoUpdate" novalidate>
                        <input type="hidden" name="mainimgchk" id="mainimgchk" class="notSubmit" value="<?php echo $mainimgchk; ?>">
                        <div class="row g-3">
                          <div class="col-md-4">
                            <label class="form-label small fw-bold">評測唯一代碼 (assess_code) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control text-uppercase" id="assess_code" name="assess_code" required
                              value="<?php echo htmlspecialchars($res['assess_code'] ?? ''); ?>" placeholder="如：DIAGNOSING_RUT">
                          </div>
                          <div class="col-md-5">
                            <label class="form-label small fw-bold">輔具 / 評測名稱 <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="assess_title" name="assess_title" required
                              value="<?php echo htmlspecialchars($res['assess_title'] ?? ''); ?>" placeholder="如：心靈探照燈：卡住診斷室">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label small fw-bold">啟用狀態</label>
                            <select class="form-select" id="assess_status" name="assess_status">
                              <option value="1" <?php echo ((int)($res['assess_status'] ?? 1) === 1) ? 'selected' : ''; ?>>1 - 啟用發布中</option>
                              <option value="0" <?php echo ((int)($res['assess_status'] ?? 1) === 0) ? 'selected' : ''; ?>>0 - 停用關閉</option>
                            </select>
                          </div>

                          <div class="col-md-3">
                            <label class="form-label small fw-bold">評測類別 (assess_category)</label>
                            <select class="form-select" id="assess_category" name="assess_category">
                              <option value="assessment" <?php echo (($res['assess_category'] ?? 'assessment') === 'assessment') ? 'selected' : ''; ?>>assessment - 評測題庫</option>
                              <option value="survey" <?php echo (($res['assess_category'] ?? '') === 'survey') ? 'selected' : ''; ?>>survey - 問卷調查</option>
                              <option value="market" <?php echo (($res['assess_category'] ?? '') === 'market') ? 'selected' : ''; ?>>market - 市場調查</option>
                            </select>
                          </div>
                          <div class="col-md-3">
                            <label class="form-label small fw-bold">用途分類 (assess_purpose)</label>
                            <input type="text" class="form-control" name="assess_purpose"
                              value="<?php echo htmlspecialchars($res['assess_purpose'] ?? ''); ?>" placeholder="如：心理輔具、職能評測">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label small fw-bold">起始題號 <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="entry_q_code" required
                              value="<?php echo htmlspecialchars($res['entry_q_code'] ?? 'L1-Q01'); ?>" placeholder="預設 L1-Q01">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label small fw-bold">完成節點 <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="complete_node" required
                              value="<?php echo htmlspecialchars($res['complete_node'] ?? 'L5-END'); ?>" placeholder="預設 L5-END">
                          </div>

                          <div class="col-md-6">
                            <label class="form-label small fw-bold">主標語 (assess_subtitle)</label>
                            <input type="text" class="form-control" name="assess_subtitle"
                              value="<?php echo htmlspecialchars($res['assess_subtitle'] ?? ''); ?>" placeholder="如：心，才是真正的探照燈。">
                          </div>
                          <div class="col-md-6">
                            <label class="form-label small fw-bold">金句引導 (assess_quote)</label>
                            <input type="text" class="form-control" name="assess_quote"
                              value="<?php echo htmlspecialchars($res['assess_quote'] ?? ''); ?>" placeholder="如：光，一直都在妳心裡。">
                          </div>

                          <div class="col-12">
                            <label class="form-label small fw-bold">前導說明文案 (assess_intro)</label>
                            <textarea class="form-control" name="assess_intro" rows="3" placeholder="進入評測前顯示給受測者的引導前言..."><?php echo htmlspecialchars($res['assess_intro'] ?? ''); ?></textarea>
                          </div>

                          <div class="col-12">
                            <div class="hr-more">進階跳題分流與系統控制 JSON（選填，須為合法 JSON 格式）</div>
                            <hr class="my-1">
                          </div>

                          <div class="col-md-4">
                            <label class="form-label small fw-bold">跨階分流規則 (transition_rules)</label>
                            <textarea class="form-control code-json-box" name="transition_rules" rows="4" placeholder='{"L2-Q06":"L3-ENTRY"}'><?php echo htmlspecialchars($res['transition_rules'] ?? ''); ?></textarea>
                          </div>
                          <div class="col-md-4">
                            <label class="form-label small fw-bold">上游條件跳題 (conditional_routes)</label>
                            <textarea class="form-control code-json-box" name="conditional_routes" rows="4" placeholder='{}'><?php echo htmlspecialchars($res['conditional_routes'] ?? ''); ?></textarea>
                          </div>
                          <div class="col-md-4">
                            <label class="form-label small fw-bold">特殊控制項 (system_controls)</label>
                            <textarea class="form-control code-json-box" name="system_controls" rows="4" placeholder='{"opponentPerspectiveSkip":true}'><?php echo htmlspecialchars($res['system_controls'] ?? ''); ?></textarea>
                          </div>
                        </div>
                      </form>
                    </div>

                    <?php if ($assessID > 0): ?>
                      <!-- Tab 2: 情境階段與圖音檔管理 (fsl_assess_stages) -->
                      <div class="tab-pane fade" id="tabMenu2" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 p-2 bg-light border rounded-2">
                          <div class="small text-muted">
                            <i class="bi bi-info-circle-fill text-primary me-1"></i>
                            每個情境階段可獨立設定主題色、開場白與專屬圖檔（<code>assestg_{stage_id}_.jpg</code>）及語音引導（<code>assestg_{stage_id}_.mp3</code>）。
                          </div>
                          <button type="button" class="btn btn-danger btn-sm fw-bold" id="btnOpenNewStage">
                            <i class="bi bi-plus-circle me-1"></i>新增情境階段
                          </button>
                        </div>

                        <?php if (empty($stageRows)): ?>
                          <div class="alert alert-light border text-center text-muted py-4">
                            尚未建立任何情境階段，請點擊右上角「新增情境階段」開始建立（例如 L1 照見、L2 看見...）。
                          </div>
                        <?php else: ?>
                          <div class="row g-3">
                            <?php foreach ($stageRows as $st):
                              $sid       = (int)$st['stage_id'];
                              $stColor   = !empty($st['stage_color']) ? $st['stage_color'] : '#dc3545';
                              $stThumb   = "../uploadFiles/asse/assestg_" . $sid . "_thumb.jpg";
                              $stOrig    = "../uploadFiles/asse/assestg_" . $sid . "_.jpg";
                              $stHasImg  = file_exists($stThumb) ? ($stThumb . "?t=" . filemtime($stThumb)) : (file_exists($stOrig) ? ($stOrig . "?t=" . filemtime($stOrig)) : "../imageFiles/nopic_user_200x200.jpg");
                              $stImgReal = (file_exists($stThumb) || file_exists($stOrig));
                              $stMp3Path = "../uploadFiles/asse/assestg_" . $sid . "_.mp3";
                              $stHasMp3  = file_exists($stMp3Path);
                              $stJson    = htmlspecialchars(json_encode($st, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            ?>
                              <div class="col-12">
                                <div class="card stage-card-item shadow-sm" style="border-left-color: <?php echo htmlspecialchars($stColor); ?> !important;">
                                  <div class="card-body p-3">
                                    <div class="row g-3 align-items-center">
                                      <div class="col-md-2 text-center">
                                        <img src="<?php echo $stHasImg; ?>" class="rounded border mb-1" width="90" height="90" style="object-fit: cover;" alt="Stage">
                                        <div class="small text-muted" style="font-size: 0.7rem;">ID: <?php echo $sid; ?> | 排序: <?php echo (int)$st['stage_sort']; ?></div>
                                      </div>
                                      <div class="col-md-6">
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                          <span class="badge text-dark border" style="background-color: <?php echo htmlspecialchars($stColor); ?>;">
                                            <?php echo htmlspecialchars($st['stage_code']); ?>
                                          </span>
                                          <h6 class="m-0 fw-bold"><?php echo htmlspecialchars($st['stage_title']); ?></h6>
                                          <?php if (!empty($st['stage_cta'])): ?>
                                            <span class="badge bg-light text-secondary border">按鈕：<?php echo htmlspecialchars($st['stage_cta']); ?></span>
                                          <?php endif; ?>
                                          <?php echo ((int)$st['stage_status'] === 1) ? '<span class="badge text-bg-success">啟用</span>' : '<span class="badge text-bg-secondary">停用</span>'; ?>
                                        </div>
                                        <?php if (!empty($st['stage_quote'])): ?>
                                          <div class="text-danger small fst-italic mb-1">「<?php echo htmlspecialchars($st['stage_quote']); ?>」</div>
                                        <?php endif; ?>
                                        <?php if (!empty($st['stage_opening'])): ?>
                                          <div class="small text-dark mb-1"><strong>開場白：</strong><?php echo nl2br(htmlspecialchars(mb_strimwidth($st['stage_opening'], 0, 120, '...'))); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($st['stage_desc'])): ?>
                                          <div class="small text-muted"><?php echo nl2br(htmlspecialchars(mb_strimwidth($st['stage_desc'], 0, 120, '...'))); ?></div>
                                        <?php endif; ?>
                                      </div>
                                      <div class="col-md-4">
                                        <div class="p-2 bg-light border rounded-2 mb-2">
                                          <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="small fw-bold"><i class="bi bi-volume-up text-primary me-1"></i>階段音檔</span>
                                            <?php if ($stHasMp3): ?>
                                              <button type="button" class="btn btn-outline-danger btn-xs py-0 px-1 btn-del-stage-media" data-sid="<?php echo $sid; ?>" data-mtype="mp3" title="刪除階段音檔">
                                                <i class="bi bi-trash3"></i> 刪音檔
                                              </button>
                                            <?php endif; ?>
                                          </div>
                                          <?php if ($stHasMp3): ?>
                                            <audio controls class="w-100" style="height: 30px;">
                                              <source src="<?php echo $stMp3Path . '?t=' . filemtime($stMp3Path); ?>" type="audio/mpeg">
                                            </audio>
                                          <?php else: ?>
                                            <div class="text-muted" style="font-size: 0.72rem;">尚未上傳 assestg_<?php echo $sid; ?>_.mp3</div>
                                          <?php endif; ?>
                                        </div>

                                        <div class="d-flex flex-wrap gap-1 justify-content-end">
                                          <?php if ($stImgReal): ?>
                                            <button type="button" class="btn btn-outline-secondary btn-xs btn-del-stage-media" data-sid="<?php echo $sid; ?>" data-mtype="img">
                                              <i class="bi bi-image"></i> 刪圖片
                                            </button>
                                          <?php endif; ?>
                                          <button type="button" class="btn btn-outline-primary btn-xs btn-edit-stage" data-stage='<?php echo $stJson; ?>'>
                                            <i class="bi bi-pencil-square"></i> 編輯 / 上傳媒體
                                          </button>
                                          <button type="button" class="btn btn-outline-danger btn-xs btn-del-stage" data-sid="<?php echo $sid; ?>" data-title="<?php echo htmlspecialchars($st['stage_title']); ?>">
                                            <i class="bi bi-trash3"></i> 刪除情境
                                          </button>
                                        </div>
                                      </div>
                                    </div>
                                  </div>
                                </div>
                              </div>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>
                      </div>
                      <!-- Tab 3: 題庫與選項邏輯管理 (fsl_assess_questions & fsl_assess_options) -->
                      <div class="tab-pane fade" id="tabMenu3" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 p-2 bg-light border rounded-2">
                          <div class="small text-muted">
                            <i class="bi bi-diagram-3-fill text-danger me-1"></i>
                            設定各情境下的單選/複選題目、選項順位代號（A, B, C...）與條件跳題邏輯。
                          </div>
                          <button type="button" class="btn btn-danger btn-sm fw-bold" id="btnOpenNewQuestion" <?php echo empty($stageRows) ? 'disabled title="請先建立情境階段"' : ''; ?>>
                            <i class="bi bi-plus-circle me-1"></i>新增題目與選項
                          </button>
                        </div>

                        <div class="table-responsive">
                          <table id="dataTable_assessq" class="table table-striped table-sm table-bordered table-hover align-middle w-100 small" data-search="1">
                            <thead class="table-light text-nowrap">
                              <tr>
                                <th style="width: 75px;">所屬情境</th>
                                <th style="width: 85px;">題號代碼</th>
                                <th>題目內容與選項預覽</th>
                                <th class="text-center" style="width: 75px;">題型</th>
                                <th style="width: 95px;">預設下一題</th>
                                <th class="text-center" style="width: 55px;">排序</th>
                                <th class="text-center" style="width: 65px;">狀態</th>
                                <th class="text-center" style="width: 95px;">操作</th>
                              </tr>
                            </thead>
                            <tbody>
                              <?php foreach ($qRows as $qr):
                                $qid     = (int)$qr['q_id'];
                                $qOpts   = $optByQid[$qid] ?? array();
                                $qBundle = $qr;
                                $qBundle['options'] = $qOpts;
                                $qJson   = htmlspecialchars(json_encode($qBundle, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                              ?>
                                <tr>
                                  <td>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($qr['stage_code'] ?? '-'); ?></span>
                                    <div class="text-muted" style="font-size: 0.7rem;"><?php echo htmlspecialchars($qr['stage_title'] ?? ''); ?></div>
                                  </td>
                                  <td>
                                    <code class="fw-bold text-danger"><?php echo htmlspecialchars($qr['q_code']); ?></code>
                                    <?php if (!empty($qr['options_from'])): ?>
                                      <div class="text-primary" style="font-size: 0.68rem;">帶入: <?php echo htmlspecialchars($qr['options_from']); ?></div>
                                    <?php endif; ?>
                                  </td>
                                  <td>
                                    <div class="fw-semibold text-dark mb-1"><?php echo htmlspecialchars(mb_strimwidth($qr['q_text'], 0, 90, '...')); ?></div>
                                    <?php if (!empty($qOpts)): ?>
                                      <div class="d-flex flex-wrap gap-1">
                                        <?php foreach ($qOpts as $op): ?>
                                          <span class="badge bg-light text-dark border fw-normal" style="font-size: 0.7rem;">
                                            <strong class="text-primary"><?php echo htmlspecialchars($op['opt_letter']); ?>.</strong>
                                            <?php echo htmlspecialchars(mb_strimwidth($op['opt_text'], 0, 18, '..')); ?>
                                            <?php if (!empty($op['next_q_code'])): ?>
                                              <span class="text-danger">→<?php echo htmlspecialchars($op['next_q_code']); ?></span>
                                            <?php endif; ?>
                                          </span>
                                        <?php endforeach; ?>
                                      </div>
                                    <?php else: ?>
                                      <span class="text-muted" style="font-size: 0.72rem;">（無固定選項 / 動態帶入）</span>
                                    <?php endif; ?>
                                  </td>
                                  <td class="text-center">
                                    <?php echo ($qr['q_type'] === 'multi') ? '<span class="badge bg-warning-subtle text-warning-emphasis border">複選</span>' : '<span class="badge bg-info-subtle text-info-emphasis border">單選</span>'; ?>
                                  </td>
                                  <td><code><?php echo htmlspecialchars($qr['next_q_code'] ?? '-'); ?></code></td>
                                  <td class="text-center"><?php echo (int)$qr['q_sort']; ?></td>
                                  <td class="text-center">
                                    <?php echo ((int)$qr['q_status'] === 1) ? '<span class="badge text-bg-success">啟用</span>' : '<span class="badge text-bg-secondary">停用</span>'; ?>
                                  </td>
                                  <td class="text-center text-nowrap">
                                    <button type="button" class="btn btn-outline-primary btn-xs py-0 px-2 btn-edit-q" data-q='<?php echo $qJson; ?>' title="編輯題目與選項">
                                      <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-xs py-0 px-2 btn-del-q" data-qid="<?php echo $qid; ?>" data-qcode="<?php echo htmlspecialchars($qr['q_code']); ?>" title="刪除題目">
                                      <i class="bi bi-trash3"></i>
                                    </button>
                                  </td>
                                </tr>
                              <?php endforeach; ?>
                            </tbody>
                          </table>
                        </div>
                      </div>

                      <!-- Tab 4: 受測者作答場次紀錄 (fsl_assess_sessions) -->
                      <div class="tab-pane fade" id="tabMenu4" role="tabpanel">
                        <div class="table-responsive">
                          <table id="dataTable_assesssess" class="table table-striped table-sm table-bordered table-hover align-middle w-100 small" data-search="1">
                            <thead class="table-light text-nowrap">
                              <tr>
                                <th>場次 ID</th>
                                <th>受測會員 / 訪客</th>
                                <th class="text-center">畫面階段</th>
                                <th>目前停留題號</th>
                                <th class="text-center">狀態</th>
                                <th>開始 / 完成時間</th>
                              </tr>
                            </thead>
                            <tbody>
                              <?php foreach ($sessionRows as $sr):
                                $mbLabel = !empty($sr['mb_id'])
                                  ? ('#' . $sr['mb_id'] . ' ' . htmlspecialchars(_fn_safe_dec_name($sr['mb_name'] ?? '')))
                                  : '<span class="text-muted">未登入訪客</span>';
                                $pathArr = json_decode($sr['path_json'] ?? '[]', true);
                                $stepCnt = is_array($pathArr) ? count($pathArr) : 0;
                              ?>
                                <tr>
                                  <td class="fw-bold">#<?php echo (int)$sr['sess_id']; ?>
                                    <div class="text-muted" style="font-size: 0.68rem;"><?php echo htmlspecialchars(substr($sr['sess_uuid'], 0, 8)); ?>...</div>
                                  </td>
                                  <td><?php echo $mbLabel; ?></td>
                                  <td class="text-center"><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($sr['current_mode']); ?></span></td>
                                  <td>
                                    <code class="text-primary"><?php echo htmlspecialchars($sr['current_q_code']); ?></code>
                                    <span class="text-muted ms-1" style="font-size: 0.72rem;">(已走訪 <?php echo $stepCnt; ?> 步)</span>
                                  </td>
                                  <td class="text-center">
                                    <?php echo ((int)$sr['sess_status'] === 2) ? '<span class="badge text-bg-success">2 - 已完成</span>' : '<span class="badge text-bg-warning">1 - 進行中</span>'; ?>
                                  </td>
                                  <td style="font-size: 0.74rem;">
                                    <div>開始：<?php echo substr($sr['started_at'], 0, 16); ?></div>
                                    <div class="text-muted">完成：<?php echo !empty($sr['completed_at']) ? substr($sr['completed_at'], 0, 16) : '-'; ?></div>
                                  </td>
                                </tr>
                              <?php endforeach; ?>
                            </tbody>
                          </table>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>
  </div>
  <!-- Modal 1: 新增 / 編輯情境階段與圖音檔上傳 (fsl_assess_stages) -->
  <?php if ($assessID > 0): ?>
    <div class="modal fade" id="modalStageEdit" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header bg-light">
            <h5 class="modal-title fw-bold" id="modalStageTitle"><i class="bi bi-layers-fill text-danger me-2"></i>編輯情境階段</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <form id="formStageSave" enctype="multipart/form-data">
            <input type="hidden" name="formAcce" value="func_assess_stage_save">
            <input type="hidden" name="assessID" value="<?php echo $assessID; ?>">
            <input type="hidden" name="stage_id" id="stg_stage_id" value="0">
            <div class="modal-body">
              <div class="row g-3">
                <div class="col-md-3">
                  <label class="form-label small fw-bold">情境代碼 (stage_code) <span class="text-danger">*</span></label>
                  <input type="text" class="form-control form-control-sm text-uppercase" name="stage_code" id="stg_stage_code" required placeholder="如：L1">
                </div>
                <div class="col-md-5">
                  <label class="form-label small fw-bold">情境名稱 (stage_title) <span class="text-danger">*</span></label>
                  <input type="text" class="form-control form-control-sm" name="stage_title" id="stg_stage_title" required placeholder="如：照見">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">主題色碼</label>
                  <input type="color" class="form-control form-control-sm form-control-color w-100" name="stage_color" id="stg_stage_color" value="#F2D990">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">排序</label>
                  <input type="number" class="form-control form-control-sm" name="stage_sort" id="stg_stage_sort" value="10" step="10">
                </div>

                <div class="col-md-5">
                  <label class="form-label small fw-bold">進入按鈕文字 (stage_cta)</label>
                  <input type="text" class="form-control form-control-sm" name="stage_cta" id="stg_stage_cta" placeholder="如：開始照見">
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-bold">情境小語 (stage_quote)</label>
                  <input type="text" class="form-control form-control-sm" name="stage_quote" id="stg_stage_quote" placeholder="一句溫馨小語">
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-bold">啟用狀態</label>
                  <select class="form-select form-select-sm" name="stage_status" id="stg_stage_status">
                    <option value="1">1 - 啟用</option>
                    <option value="0">0 - 停用</option>
                  </select>
                </div>

                <div class="col-12">
                  <label class="form-label small fw-bold">進入情境開場白 (stage_opening)</label>
                  <textarea class="form-control form-control-sm" name="stage_opening" id="stg_stage_opening" rows="2"></textarea>
                </div>
                <div class="col-12">
                  <label class="form-label small fw-bold">進入情境引導說明 (stage_desc)</label>
                  <textarea class="form-control form-control-sm" name="stage_desc" id="stg_stage_desc" rows="2"></textarea>
                </div>

                <div class="col-12">
                  <hr class="my-1">
                  <div class="small fw-bold text-primary"><i class="bi bi-cloud-arrow-up me-1"></i>情境專屬媒體上傳（存為 <code>assestg_{stage_id}_.jpg</code> / <code>_thumb.jpg</code> / <code>_tiny.jpg</code> 與 <code>assestg_{stage_id}_.mp3</code>）</div>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-bold">上傳情境圖片 (JPG / PNG / WebP)</label>
                  <input type="file" class="form-control form-control-sm" name="stage_img_file" id="stg_img_file" accept="image/jpeg,image/png,image/webp">
                  <div class="form-text" style="font-size: 0.72rem;">上傳後自動產生原圖與 _thumb、_tiny 縮圖</div>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-bold">上傳情境引導音檔 (MP3)</label>
                  <input type="file" class="form-control form-control-sm" name="stage_mp3_file" id="stg_mp3_file" accept=".mp3,audio/mpeg">
                  <div class="form-text" style="font-size: 0.72rem;">僅限 MP3 格式音檔</div>
                </div>
              </div>
            </div>
            <div class="modal-footer bg-light">
              <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">取消</button>
              <button type="submit" class="btn btn-danger btn-sm fw-bold"><i class="bi bi-save me-1"></i>儲存情境設定與媒體</button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- Modal 2: 新增 / 編輯題目與選項 (fsl_assess_questions & fsl_assess_options) -->
    <div class="modal fade" id="modalQuestionEdit" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
          <form id="formQuestionSave" class="d-flex flex-column overflow-hidden" style="max-height: 90vh;">
            <div class="modal-header bg-light flex-shrink-0">
              <h5 class="modal-title fw-bold" id="modalQuestionTitle"><i class="bi bi-ui-checks text-danger me-2"></i>編輯題目與選項</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <input type="hidden" name="formAcce" value="func_assess_question_save">
            <input type="hidden" name="assessID" value="<?php echo $assessID; ?>">
            <input type="hidden" name="q_id" id="q_q_id" value="0">
            <div class="modal-body overflow-y-auto">
              <div class="row g-2 mb-3">
                <div class="col-md-3">
                  <label class="form-label small fw-bold">所屬情境階段 <span class="text-danger">*</span></label>
                  <select class="form-select form-select-sm" name="stage_id" id="q_stage_id" required>
                    <?php foreach ($stageRows as $st): ?>
                      <option value="<?php echo (int)$st['stage_id']; ?>"><?php echo htmlspecialchars($st['stage_code'] . ' - ' . $st['stage_title']); ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">題號代碼 <span class="text-danger">*</span></label>
                  <input type="text" class="form-control form-control-sm text-uppercase" name="q_code" id="q_q_code" required placeholder="如：L1-Q01">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">題型</label>
                  <select class="form-select form-select-sm" name="q_type" id="q_q_type">
                    <option value="single">single (單選)</option>
                    <option value="multi">multi (複選)</option>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">預設下一題</label>
                  <input type="text" class="form-control form-control-sm" name="next_q_code" id="q_next_q_code" placeholder="如：L1-Q02">
                </div>
                <div class="col-md-1">
                  <label class="form-label small fw-bold">排序</label>
                  <input type="number" class="form-control form-control-sm" name="q_sort" id="q_q_sort" value="10" step="10">
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-bold">狀態</label>
                  <select class="form-select form-select-sm" name="q_status" id="q_q_status">
                    <option value="1">1 - 啟用</option>
                    <option value="0">0 - 停用</option>
                  </select>
                </div>

                <div class="col-12">
                  <label class="form-label small fw-bold">題目顯示文字 (q_text) <span class="text-danger">*</span></label>
                  <textarea class="form-control form-control-sm" name="q_text" id="q_q_text" rows="2" required></textarea>
                </div>

                <div class="col-md-3">
                  <label class="form-label small fw-bold">選項來源題號 (options_from)</label>
                  <input type="text" class="form-control form-control-sm" name="options_from" id="q_options_from" placeholder="選填，如 L1-Q02">
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-bold">無選項跳轉 (if_none_next)</label>
                  <input type="text" class="form-control form-control-sm" name="if_none_next" id="q_if_none_next" placeholder="選填">
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-bold">儲存變數 (save_as / single)</label>
                  <div class="input-group input-group-sm">
                    <input type="text" class="form-control" name="save_as" id="q_save_as" placeholder="save_as">
                    <input type="text" class="form-control" name="save_single_as" id="q_save_single_as" placeholder="save_single_as">
                  </div>
                </div>
                <div class="col-md-3">
                  <label class="form-label small fw-bold">行動卡分類 / 允許跳過</label>
                  <div class="input-group input-group-sm">
                    <input type="text" class="form-control" name="action_category" id="q_action_category" placeholder="如：照顧心情">
                    <select class="form-select" name="allow_skip" id="q_allow_skip" style="max-width: 110px;">
                      <option value="0">不可跳過</option>
                      <option value="1">可跳過</option>
                    </select>
                  </div>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold">題前動態模板 (intro_template)</label>
                  <textarea class="form-control form-control-sm" name="intro_template" id="q_intro_template" rows="2" placeholder="支援 {{last_selected_text}}"></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-bold">溫和提醒 / 作答狀態聲明</label>
                  <div class="row g-1">
                    <div class="col-6">
                      <textarea class="form-control form-control-sm" name="reminder_text" id="q_reminder_text" rows="2" placeholder="reminder_text"></textarea>
                    </div>
                    <div class="col-6">
                      <textarea class="form-control form-control-sm" name="answer_status_text" id="q_answer_status_text" rows="2" placeholder="answer_status_text"></textarea>
                    </div>
                  </div>
                </div>

                <div class="col-md-4">
                  <label class="form-label small fw-bold">條件式下一題 JSON (next_rules)</label>
                  <textarea class="form-control form-control-sm code-json-box" name="next_rules" id="q_next_rules" rows="2" placeholder='{"uncertain":"L1-Q03"}'></textarea>
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-bold">互斥/排除選項 JSON</label>
                  <div class="input-group input-group-sm">
                    <textarea class="form-control code-json-box" name="exclusive_options" id="q_exclusive_options" rows="2" placeholder='exclusive: ["A08"]'></textarea>
                    <textarea class="form-control code-json-box" name="exclude_options" id="q_exclude_options" rows="2" placeholder='exclude: ["A09"]'></textarea>
                  </div>
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-bold">命題設計備註 (note)</label>
                  <textarea class="form-control form-control-sm" name="note" id="q_note" rows="2" placeholder="內部命題備註..."></textarea>
                </div>
              </div>

              <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                <span class="small fw-bold text-primary"><i class="bi bi-list-ol me-1"></i>答案選項清單 (fsl_assess_options)</span>
                <button type="button" class="btn btn-outline-primary btn-xs fw-bold" id="btnAddOptRow">
                  <i class="bi bi-plus-lg me-1"></i>新增一列選項
                </button>
              </div>
              <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 small">
                  <thead class="table-light text-nowrap">
                    <tr>
                      <th style="width: 90px;">選項代碼</th>
                      <th style="width: 60px;">代號</th>
                      <th>選項顯示文字 (opt_text)</th>
                      <th style="width: 100px;">優先跳題</th>
                      <th style="width: 140px;">條件式 JSON</th>
                      <th style="width: 65px;">排序</th>
                      <th style="width: 80px;">狀態</th>
                      <th style="width: 45px;" class="text-center">刪</th>
                    </tr>
                  </thead>
                  <tbody id="optRowsTbody"></tbody>
                </table>
              </div>
            </div>
            <div class="modal-footer bg-light">
              <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">取消</button>
              <button type="submit" class="btn btn-danger btn-sm fw-bold"><i class="bi bi-save me-1"></i>儲存題目與全部選項</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <script src="../pluginFiles/datatables3/datatables.min.js"></script>
  <script src="../pluginFiles/cropper/cropper.js"></script>
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/fileupload.js<?php echo '?t=' . time(); ?>"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>

  <script type="text/javascript">
    function validateBS5Form($form) {
      if (!$form || $form.length === 0) return true;
      const formEl = $form[0];
      const isValid = formEl.checkValidity();
      formEl.classList.add('was-validated');
      return isValid;
    }

    function doReDirect() {
      window.history.back();
    }

    function doButSave() {
      var frm = $('#form_' + $('.tab-pane.active').prop("id"));
      if (!frm.length) return false;
      if (!validateBS5Form(frm)) {
        window.parent.toastr['warning']('請檢查標示紅框的必填或格式錯誤欄位！');
        return false;
      }
      ajaxPOST(frm);
    }

    function doButDelete() {
      if (0 == parseInt('<?php echo $assessID; ?>')) return false;
      if (!confirm('確定要刪除此評測專案嗎？（連同所有情境、題目、選項及上傳圖音檔皆會一併移除）')) return false;
      $.post('../funcFiles/assess_act_func.php', {
        'formAcce': 'func_assess_delete',
        'token': getTokenVal(),
        'assessID': '<?php echo $assessID; ?>'
      }, function(data) {
        if (data['RTN'] == 1) {
          window.parent.toastr['success'](data['msgStr']);
          window.location.replace("assess_list.php");
        } else {
          window.parent.toastr['error'](data['msgStr'] || '刪除失敗');
        }
      }, 'json');
    }

    function doButReset() {
      location.reload(true);
    }

    function ajaxPOST(frm) {
      var $frm = frm || $('#form_tabMenu1');
      var accE = (0 == parseInt('<?php echo $assessID; ?>')) ? 'func_assess_addnew' : $frm.data('func');
      var datA = getFormObjects($frm);
      var imgBase64 = (typeof cropImage64 !== 'undefined' && cropImage64 !== '') ?
        cropImage64 :
        ($('#main_crop_area').data('cropImage64') || '');

      $.ajax({
        type: 'post',
        url: '../funcFiles/assess_act_func.php',
        data: {
          'arrDatA': datA,
          'formAcce': accE,
          'imgUp': imgBase64,
          'token': getTokenVal(),
          'assessID': '<?php echo $assessID; ?>'
        },
        dataType: 'json',
        success: function(data) {
          if (accE == 'func_assess_addnew' && data['RTN'] == 1) {
            window.parent.toastr['success'](data['msgStr']);
            window.location.replace("assess_detail.php?currID=" + data['newID']);
            return false;
          }
          if (window.parent && window.parent.toastr) {
            window.parent.toastr[data['msgType']](data['msgStr']);
          }
          if (data['RTN'] == 1) {
            $frm.removeClass('was-validated');
            $('#sideAssessTitle').text($('#assess_title').val() || '未命名評測');
            $('#sideAssessCat').text($('#assess_category option:selected').text());
            $('#sideAssessCode').text($('#assess_code').val() ? $('#assess_code').val().toUpperCase() : '-');
            const stVal = $('#assess_status').val();
            $('#sideAssessStatus')
              .text(stVal === '1' ? '啟用發布中' : '停用關閉')
              .toggleClass('text-success fw-bold', stVal === '1')
              .toggleClass('text-secondary', stVal !== '1');
            if (data['upTime']) $('#sideAssessUpdated').text(data['upTime']);
            if (imgBase64 !== '') $('#btnDelMainImg').removeClass('hide').addClass('show');
            cropImage64 = '';
            if (typeof doSerialize === 'function') doSerialize();
          }
        }
      });
    }

    // 動態產生選項列 HTML
    function buildOptionRowHtml(opt) {
      const o = opt || {};
      const optId     = o.opt_id || 0;
      const optCode   = (o.opt_code || '').replace(/"/g, '&quot;');
      const optLetter = (o.opt_letter || '').replace(/"/g, '&quot;');
      const optText   = (o.opt_text || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
      const nextCode  = (o.next_q_code || '').replace(/"/g, '&quot;');
      const condRules = (o.cond_rules || '').replace(/"/g, '&quot;');
      const optSort   = (o.opt_sort !== undefined) ? o.opt_sort : 10;
      const optStatus = (o.opt_status !== undefined) ? parseInt(o.opt_status, 10) : 1;

      return `
        <tr>
          <td>
            <input type="hidden" name="opt_id[]" value="${optId}">
            <input type="text" class="form-control form-control-sm text-uppercase" name="opt_code[]" value="${optCode}" placeholder="A01" required>
          </td>
          <td>
            <input type="text" class="form-control form-control-sm text-uppercase text-center" name="opt_letter[]" value="${optLetter}" maxlength="2" placeholder="A" required>
          </td>
          <td>
            <textarea class="form-control form-control-sm" name="opt_text[]" rows="1" required>${optText}</textarea>
          </td>
          <td>
            <input type="text" class="form-control form-control-sm" name="opt_next_q_code[]" value="${nextCode}" placeholder="選填">
          </td>
          <td>
            <input type="text" class="form-control form-control-sm code-json-box" name="opt_cond_rules[]" value="${condRules}" placeholder="JSON">
          </td>
          <td>
            <input type="number" class="form-control form-control-sm text-center" name="opt_sort[]" value="${optSort}" step="10">
          </td>
          <td>
            <select class="form-select form-select-sm" name="opt_status[]">
              <option value="1" ${optStatus === 1 ? 'selected' : ''}>啟用</option>
              <option value="0" ${optStatus === 0 ? 'selected' : ''}>停用</option>
            </select>
          </td>
          <td class="text-center">
            <button type="button" class="btn btn-outline-danger btn-xs py-0 px-1 btn-remove-opt-row" title="移除此選項">
              <i class="bi bi-x-lg"></i>
            </button>
          </td>
        </tr>
      `;
    }

    $(document).ready(function() {
      if ($('#dataTable_assessq').length) datatableCreate('dataTable_assessq');
      if ($('#dataTable_assesssess').length) datatableCreate('dataTable_assesssess');

      // 刪除主視覺圖 (asseimg_{id}_*.jpg)
      $('#btnDelMainImg').on('click', function() {
        if (!confirm('確定要刪除評測主視覺圖片嗎？')) return;
        $.post('../funcFiles/assess_act_func.php', {
          'formAcce': 'func_assess_del_media',
          'token': getTokenVal(),
          'targetType': 'main_img',
          'targetID': '<?php echo $assessID; ?>'
        }, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) {
            $('#avatarImage').attr('src', '../imageFiles/nopic_user_200x200.jpg');
            $('#btnDelMainImg').removeClass('show').addClass('hide');
          }
        }, 'json');
      });

      // 上傳主檔引導音檔 (asseimg_{id}_.mp3)
      $('#btnUploadMainMp3').on('click', function() {
        const fileInput = $('#mainMp3File')[0];
        if (!fileInput || !fileInput.files.length) {
          window.parent.toastr['warning']('請先選擇要上傳的 MP3 音檔！');
          return;
        }
        const fd = new FormData();
        fd.append('formAcce', 'func_assess_upload_main_mp3');
        fd.append('token', getTokenVal());
        fd.append('assessID', '<?php echo $assessID; ?>');
        fd.append('main_mp3_file', fileInput.files[0]);

        $.ajax({
          url: '../funcFiles/assess_act_func.php',
          type: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          dataType: 'json',
          success: function(data) {
            window.parent.toastr[data['msgType']](data['msgStr']);
            if (data['RTN'] == 1) location.reload(true);
          }
        });
      });

      // 刪除主檔引導音檔
      $('#btnDelMainMp3').on('click', function() {
        if (!confirm('確定要刪除主檔引導音檔嗎？')) return;
        $.post('../funcFiles/assess_act_func.php', {
          'formAcce': 'func_assess_del_media',
          'token': getTokenVal(),
          'targetType': 'main_mp3',
          'targetID': '<?php echo $assessID; ?>'
        }, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) location.reload(true);
        }, 'json');
      });

      // 開啟新增情境階段 Modal
      $('#btnOpenNewStage').on('click', function() {
        $('#modalStageTitle').html('<i class="bi bi-layers-fill text-danger me-2"></i>新增情境階段');
        $('#formStageSave')[0].reset();
        $('#stg_stage_id').val(0);
        $('#stg_stage_color').val('#F2D990');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalStageEdit')).show();
      });

      // 開啟編輯情境階段 Modal
      $(document).on('click', '.btn-edit-stage', function() {
        const st = $(this).data('stage');
        $('#modalStageTitle').html('<i class="bi bi-layers-fill text-danger me-2"></i>編輯情境階段：' + (st.stage_title || ''));
        $('#formStageSave')[0].reset();
        $('#stg_stage_id').val(st.stage_id || 0);
        $('#stg_stage_code').val(st.stage_code || '');
        $('#stg_stage_title').val(st.stage_title || '');
        $('#stg_stage_color').val(st.stage_color || '#F2D990');
        $('#stg_stage_sort').val(st.stage_sort || 10);
        $('#stg_stage_cta').val(st.stage_cta || '');
        $('#stg_stage_quote').val(st.stage_quote || '');
        $('#stg_stage_status').val(st.stage_status !== undefined ? st.stage_status : 1);
        $('#stg_stage_opening').val(st.stage_opening || '');
        $('#stg_stage_desc').val(st.stage_desc || '');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalStageEdit')).show();
      });

      // 送出儲存情境階段（含圖音檔上傳）
      $('#formStageSave').on('submit', function(e) {
        e.preventDefault();
        const fd = new FormData(this);
        fd.append('token', getTokenVal());
        $.ajax({
          url: '../funcFiles/assess_act_func.php',
          type: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          dataType: 'json',
          success: function(data) {
            window.parent.toastr[data['msgType']](data['msgStr']);
            if (data['RTN'] == 1) location.reload(true);
          }
        });
      });

      // 刪除情境階段媒體（圖片或 MP3）
      $(document).on('click', '.btn-del-stage-media', function() {
        const sid = $(this).data('sid');
        const mtype = $(this).data('mtype');
        const label = (mtype === 'mp3') ? '音檔' : '圖片';
        if (!confirm('確定要刪除此情境的' + label + '嗎？')) return;
        $.post('../funcFiles/assess_act_func.php', {
          'formAcce': 'func_assess_del_media',
          'token': getTokenVal(),
          'targetType': (mtype === 'mp3') ? 'stage_mp3' : 'stage_img',
          'targetID': sid
        }, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) location.reload(true);
        }, 'json');
      });

      // 刪除整個情境階段
      $(document).on('click', '.btn-del-stage', function() {
        const sid = $(this).data('sid');
        const title = $(this).data('title');
        if (!confirm('確定要刪除情境「' + title + '」嗎？（該情境下所有題目與圖音檔也會一併刪除！）')) return;
        $.post('../funcFiles/assess_act_func.php', {
          'formAcce': 'func_assess_stage_delete',
          'token': getTokenVal(),
          'stageID': sid
        }, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) location.reload(true);
        }, 'json');
      });

      // 開啟新增題目 Modal
      $('#btnOpenNewQuestion').on('click', function() {
        $('#modalQuestionTitle').html('<i class="bi bi-ui-checks text-danger me-2"></i>新增題目與選項');
        $('#formQuestionSave')[0].reset();
        $('#q_q_id').val(0);
        $('#optRowsTbody').empty();
        ['A', 'B', 'C'].forEach((lt, idx) => {
          $('#optRowsTbody').append(buildOptionRowHtml({
            opt_code: 'A0' + (idx + 1),
            opt_letter: lt,
            opt_sort: (idx + 1) * 10,
            opt_status: 1
          }));
        });
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuestionEdit')).show();
      });

      // 開啟編輯題目 Modal
      $(document).on('click', '.btn-edit-q', function() {
        const q = $(this).data('q');
        $('#modalQuestionTitle').html('<i class="bi bi-ui-checks text-danger me-2"></i>編輯題目：' + (q.q_code || ''));
        $('#formQuestionSave')[0].reset();
        $('#q_q_id').val(q.q_id || 0);
        $('#q_stage_id').val(q.stage_id || '');
        $('#q_q_code').val(q.q_code || '');
        $('#q_q_type').val(q.q_type || 'single');
        $('#q_next_q_code').val(q.next_q_code || '');
        $('#q_q_sort').val(q.q_sort || 10);
        $('#q_q_status').val(q.q_status !== undefined ? q.q_status : 1);
        $('#q_q_text').val(q.q_text || '');
        $('#q_options_from').val(q.options_from || '');
        $('#q_if_none_next').val(q.if_none_next || '');
        $('#q_save_as').val(q.save_as || '');
        $('#q_save_single_as').val(q.save_single_as || '');
        $('#q_action_category').val(q.action_category || '');
        $('#q_allow_skip').val(q.allow_skip || 0);
        $('#q_intro_template').val(q.intro_template || '');
        $('#q_reminder_text').val(q.reminder_text || '');
        $('#q_answer_status_text').val(q.answer_status_text || '');
        $('#q_next_rules').val(q.next_rules || '');
        $('#q_exclusive_options').val(q.exclusive_options || '');
        $('#q_exclude_options').val(q.exclude_options || '');
        $('#q_note').val(q.note || '');

        $('#optRowsTbody').empty();
        if (Array.isArray(q.options) && q.options.length > 0) {
          q.options.forEach(op => $('#optRowsTbody').append(buildOptionRowHtml(op)));
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuestionEdit')).show();
      });

      // 動態新增 / 移除選項列
      $('#btnAddOptRow').on('click', function() {
        const cnt = $('#optRowsTbody tr').length;
        const nextLetter = String.fromCharCode(65 + (cnt % 26));
        const nextNum = String(cnt + 1).padStart(2, '0');
        $('#optRowsTbody').append(buildOptionRowHtml({
          opt_code: 'A' + nextNum,
          opt_letter: nextLetter,
          opt_sort: (cnt + 1) * 10,
          opt_status: 1
        }));
      });

      $(document).on('click', '.btn-remove-opt-row', function() {
        $(this).closest('tr').remove();
      });

      // 送出儲存題目與全部選項
      $('#formQuestionSave').on('submit', function(e) {
        e.preventDefault();
        const postData = $(this).serialize() + '&token=' + encodeURIComponent(getTokenVal());
        $.post('../funcFiles/assess_act_func.php', postData, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) location.reload(true);
        }, 'json');
      });

      // 刪除題目
      $(document).on('click', '.btn-del-q', function() {
        const qid = $(this).data('qid');
        const qcode = $(this).data('qcode');
        if (!confirm('確定要刪除題目「' + qcode + '」及底下所有選項嗎？')) return;
        $.post('../funcFiles/assess_act_func.php', {
          'formAcce': 'func_assess_question_delete',
          'token': getTokenVal(),
          'qID': qid
        }, function(data) {
          window.parent.toastr[data['msgType']](data['msgStr']);
          if (data['RTN'] == 1) location.reload(true);
        }, 'json');
      });

      //-------- 頁面內右上方小導航列中「返回列表」的連結 --------//
      $('li.prevLink').on('click', function() {
        window.location.replace(getCurrentURI('', 'assess_list.php'));
      });
      //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
      $('body').on('keypress click', function() {
        let timerElm = window.parent.$('#timer_on_exhausted');
        if (timerElm.length) timerElm.backward_timer('reset');
      });
      //-------- 加載完成後更改外框主頁中樹狀目錄開合狀態 --------//
      if (window.parent && typeof window.parent.treeviewCheck === 'function') {
        window.parent.treeviewCheck('<?php echo PAGE_ITEM; ?>', '<?php echo PAGE_MARK; ?>', '');
      }
    });
  </script>
</body>

</html>
