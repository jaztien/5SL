<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

// 架構搜尋條件
$searchText     = isset($_REQUEST['searchText']) ? trim(rawurldecode($_REQUEST['searchText'])) : '';
$searchCategory = isset($_REQUEST['searchCategory']) ? trim($_REQUEST['searchCategory']) : '';
$searchCourse   = isset($_REQUEST['searchCourse']) ? trim($_REQUEST['searchCourse']) : '';
$searchStatus   = isset($_REQUEST['searchStatus']) ? trim($_REQUEST['searchStatus']) : '';

$searchURI = "";
if ($searchText !== '') {
  $searchURI .= "&searchText=" . rawurlencode($searchText);
}
if ($searchCategory !== '') {
  $searchURI .= "&searchCategory=" . rawurlencode($searchCategory);
}
if ($searchCourse !== '') {
  $searchURI .= "&searchCourse=" . rawurlencode($searchCourse);
}
if ($searchStatus !== '') {
  $searchURI .= "&searchStatus=" . rawurlencode($searchStatus);
}
if (!empty($searchURI)) {
  $searchURI = substr($searchURI, 1);
}

$maxResult = (!empty($searchURI)) ? 300 : 120;

// 定義本頁面代碼（對應左側樹狀導航列與頂部操作面板）
define('PAGE_MARK', 'PG_ASSESS');
define('PAGE_ITEM', 'ITEM_COURSE');
define('PAGE_OPANEL', 1); // 1-新增
define('DRAWER_OPANEL', !empty($searchURI) ? 2 : 1);
define('EXPORT_OPANEL', 3); // 3-Excel+Print
define('bkRedir', 1);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

// 撈取課程清單供進階篩選使用
$courseOpts = DB->query("SELECT course_id, course_title FROM fsl_courses WHERE course_status != 0 ORDER BY course_id DESC");
if (!is_array($courseOpts)) $courseOpts = array();

// 組合查詢條件
$whereSql = " WHERE 1=1 ";
$params   = array();

if ($searchText !== '') {
  $whereSql .= " AND (a.assess_title LIKE ? OR a.assess_subtitle LIKE ? OR a.assess_code LIKE ? OR a.assess_purpose LIKE ? OR c.course_title LIKE ?) ";
  $likeStr = '%' . $searchText . '%';
  array_push($params, $likeStr, $likeStr, $likeStr, $likeStr, $likeStr);
}
if ($searchCategory !== '') {
  $whereSql .= " AND a.assess_category = ? ";
  $params[] = $searchCategory;
}
if ($searchCourse !== '') {
  if ($searchCourse === '0') {
    $whereSql .= " AND (a.course_id IS NULL OR a.course_id = 0) ";
  } else {
    $whereSql .= " AND a.course_id = ? ";
    $params[] = (int)$searchCourse;
  }
}
if ($searchStatus !== '') {
  $whereSql .= " AND a.assess_status = ? ";
  $params[] = (int)$searchStatus;
}

$totalNum = (int)DB->single("
  SELECT COUNT(a.assess_id)
  FROM fsl_assessments a
  LEFT JOIN fsl_courses c ON a.course_id = c.course_id
  {$whereSql}
", $params);

$assessList = DB->query("
  SELECT a.*,
         c.course_title,
         (SELECT COUNT(*) FROM fsl_assess_stages s WHERE s.assess_id = a.assess_id) AS stage_cnt,
         (SELECT COUNT(*) FROM fsl_assess_questions q WHERE q.assess_id = a.assess_id) AS q_cnt,
         (SELECT COUNT(*) FROM fsl_assess_sessions ss WHERE ss.assess_id = a.assess_id AND ss.sess_status = 2) AS done_cnt,
         (SELECT COUNT(*) FROM fsl_assess_sessions ss WHERE ss.assess_id = a.assess_id) AS total_sess_cnt
  FROM fsl_assessments a
  LEFT JOIN fsl_courses c ON a.course_id = c.course_id
  {$whereSql}
  ORDER BY a.assess_id DESC
  LIMIT {$maxResult}
", $params);
if (!is_array($assessList)) $assessList = array();

$catMap = array(
  'assessment' => '<span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><i class="bi bi-compass me-1"></i>評測題庫</span>',
  'survey'     => '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><i class="bi bi-clipboard-check me-1"></i>問卷調查</span>',
  'market'     => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"><i class="bi bi-graph-up-arrow me-1"></i>市場調查</span>'
);
$statusMap = array(
  0 => '<span class="badge text-bg-secondary">停用關閉</span>',
  1 => '<span class="badge text-bg-success">啟用發布中</span>'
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
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary theme-gray">
  
  <div class="app-wrapper">
    <main class="app-main">
      <!-- 頁頭導覽條 -->
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
              <h4 class="m-0">
                評測與課程輔具管理
                <i class="bi bi-question-circle-fill fs-6 text-secondary" data-bs-toggle="tooltip" title="管理心理輔具、互動評測題庫、情境階段(Stage)圖文音檔與動態跳題邏輯"></i>
              </h4>
            </div>
            <div class="col-sm-6 small">
              <ol class="breadcrumb float-sm-end mb-0">
                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                <li class="breadcrumb-item">課程管理系統</li>
                <li class="breadcrumb-item active">課程輔具評測管理</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <!-- 主要內容區域 -->
      <div class="app-content">
        <div class="container-fluid">
          <div class="row">
            <div class="col-12">
              <div class="card card-outline shadow-sm">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                  <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold"><i class="bi bi-journal-check me-1 text-danger"></i>評測與輔具專案清單</span>
                    <span class="badge text-bg-light border">共 <span id="resultCount"><?php echo $totalNum > $maxResult ? $totalNum . " 筆符合，表列 " . $maxResult : $totalNum; ?></span> 筆</span>
                  </div>
                  <div class="input-group input-group-sm w-auto flex-grow-1 flex-md-grow-0 ms-md-auto">
                    <span class="input-group-text bg-white"><i class="bi bi-funnel"></i></span>
                    <input type="text" id="dataSearch" class="form-control" placeholder="表格內即時快篩...">
                  </div>
                </div>

                <div class="card-body">
                  <div class="table-responsive">
                    <table id="dataTable_assesslist" class="table table-striped table-hover table-bordered align-middle w-100 small" data-search="1">
                      <thead class="table-light text-nowrap">
                        <tr>
                          <th class="text-center" style="width: 55px;">ID</th>
                          <th class="text-center" style="width: 72px;">主圖/音檔</th>
                          <th>評測代碼/輔具名稱</th>
                          <th>關聯所屬課程</th>
                          <th class="text-center">類別/用途</th>
                          <th class="text-center">情境與題庫規模</th>
                          <th>起訖節點設定</th>
                          <th class="text-center">完成場次/總場次</th>
                          <th class="text-center">狀態</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($assessList as $row):
                          $aid        = (int)$row['assess_id'];
                          $cid        = (int)($row['course_id'] ?? 0);
                          $imgFile    = "../uploadFiles/asse/asseimg_" . $aid . "_thumb.jpg";
                          $imgSrc     = file_exists($imgFile) ? ($imgFile . "?t=" . filemtime($imgFile)) : "../imageFiles/nopic_user_200x200.jpg";
                          $mp3File    = "../uploadFiles/asse/asseimg_" . $aid . "_.mp3";
                          $hasMp3     = file_exists($mp3File);
                          $catKey     = $row['assess_category'] ?? 'assessment';
                          $sta        = (int)($row['assess_status'] ?? 1);
                          $courseName = trim((string)($row['course_title'] ?? ''));
                        ?>
                          <tr style="cursor: pointer;" onclick="window.location.href='assess_detail.php?currID=<?php echo $aid; ?>';">
                            <td class="text-center fw-bold"><?php echo $aid; ?></td>
                            <td class="text-center">
                              <img src="<?php echo $imgSrc; ?>" class="rounded border" width="44" height="44" style="object-fit: cover;" alt="Assess">
                              <?php if ($hasMp3): ?>
                                <div class="mt-1"><span class="badge bg-info text-dark" style="font-size: 0.65rem;"><i class="bi bi-volume-up-fill"></i> MP3</span></div>
                              <?php endif; ?>
                            </td>
                            <td>
                              <div class="fw-bold text-dark">
                                <?php if (!empty($row['assess_code'])): ?>
                                  <code class="me-1 text-danger">[<?php echo htmlspecialchars($row['assess_code']); ?>]</code>
                                <?php endif; ?>
                                <?php echo htmlspecialchars($row['assess_title'] ?? ''); ?>
                              </div>
                              <?php if (!empty($row['assess_subtitle'])): ?>
                                <div class="text-muted" style="font-size: 0.78rem;"><?php echo htmlspecialchars($row['assess_subtitle']); ?></div>
                              <?php endif; ?>
                            </td>
                            <td>
                              <?php if ($cid > 0 && $courseName !== ''): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle fw-semibold">
                                  <i class="bi bi-journal-bookmark-fill me-1"></i>#<?php echo $cid; ?> <?php echo htmlspecialchars($courseName); ?>
                                </span>
                              <?php elseif ($cid > 0): ?>
                                <span class="badge bg-light text-secondary border">課程 ID: #<?php echo $cid; ?></span>
                              <?php else: ?>
                                <span class="text-muted" style="font-size: 0.76rem;">全站通用/未綁定課程</span>
                              <?php endif; ?>
                            </td>
                            <td class="text-center">
                              <?php echo $catMap[$catKey] ?? $catMap['assessment']; ?>
                              <?php if (!empty($row['assess_purpose'])): ?>
                                <div class="text-muted mt-1" style="font-size: 0.74rem;"><?php echo htmlspecialchars($row['assess_purpose']); ?></div>
                              <?php endif; ?>
                            </td>
                            <td class="text-center" style="font-size: 0.78rem;">
                              <span class="badge bg-secondary-subtle text-secondary-emphasis border me-1"><?php echo (int)$row['stage_cnt']; ?> 個情境</span>
                              <span class="badge bg-dark-subtle text-dark-emphasis border"><?php echo (int)$row['q_cnt']; ?> 題</span>
                            </td>
                            <td style="font-size: 0.78rem;">
                              <div>起始：<code class="text-primary"><?php echo htmlspecialchars($row['entry_q_code'] ?? 'L1-Q01'); ?></code></div>
                              <div>完成：<code class="text-success"><?php echo htmlspecialchars($row['complete_node'] ?? 'L5-END'); ?></code></div>
                            </td>
                            <td class="text-center">
                              <span class="fw-bold text-success"><?php echo number_format((int)$row['done_cnt']); ?></span>
                             /<span class="text-muted"><?php echo number_format((int)$row['total_sess_cnt']); ?></span>
                            </td>
                            <td class="text-center"><?php echo $statusMap[$sta] ?? '<span class="badge text-bg-secondary">未知</span>'; ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>

    <!-- 右側進階搜尋 Offcanvas -->
    <div class="offcanvas offcanvas-end text-bg-dark" tabindex="-1" id="offcanvasSearch" aria-labelledby="offcanvasSearchLabel">
      <div class="offcanvas-header border-bottom border-secondary">
        <h5 class="offcanvas-title" id="offcanvasSearchLabel"><i class="bi bi-funnel-fill me-2 text-warning"></i>評測與輔具進階篩選</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
      </div>
      <div class="offcanvas-body">
        <form id="form_search" method="get" action="assess_list.php">
          <div class="mb-3">
            <label class="form-label small text-white-50">關鍵字（代碼/名稱/主標語/關聯課程）</label>
            <input type="text" class="form-control form-control-sm" name="searchText" value="<?php echo htmlspecialchars($searchText); ?>" placeholder="輸入搜尋關鍵字...">
          </div>
          <div class="mb-3">
            <label class="form-label small text-white-50">關聯所屬課程</label>
            <select class="form-select form-select-sm" name="searchCourse">
              <option value="">-- 全部課程 --</option>
              <option value="0" <?php echo ($searchCourse === '0') ? 'selected' : ''; ?>>未綁定特定課程</option>
              <?php foreach ($courseOpts as $co): ?>
                <option value="<?php echo (int)$co['course_id']; ?>" <?php echo ($searchCourse === (string)$co['course_id']) ? 'selected' : ''; ?>>
                  #<?php echo (int)$co['course_id']; ?> - <?php echo htmlspecialchars($co['course_title']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small text-white-50">評測類別</label>
            <select class="form-select form-select-sm" name="searchCategory">
              <option value="">-- 全部類別 --</option>
              <option value="assessment" <?php echo ($searchCategory === 'assessment') ? 'selected' : ''; ?>>assessment - 評測題庫</option>
              <option value="survey" <?php echo ($searchCategory === 'survey') ? 'selected' : ''; ?>>survey - 問卷調查</option>
              <option value="market" <?php echo ($searchCategory === 'market') ? 'selected' : ''; ?>>market - 市場調查</option>
            </select>
          </div>
          <div class="mb-4">
            <label class="form-label small text-white-50">啟用狀態</label>
            <select class="form-select form-select-sm" name="searchStatus">
              <option value="">-- 全部狀態 --</option>
              <option value="1" <?php echo ($searchStatus === '1') ? 'selected' : ''; ?>>1 - 啟用發布中</option>
              <option value="0" <?php echo ($searchStatus === '0') ? 'selected' : ''; ?>>0 - 停用關閉</option>
            </select>
          </div>
          <div class="d-grid gap-2">
            <button type="submit" class="btn btn-warning btn-sm fw-bold"><i class="bi bi-search me-1"></i>執行條件搜尋</button>
            <button type="button" id="searchReset" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-counterclockwise me-1"></i>清除所有條件</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <script src="../pluginFiles/datatables3/datatables.min.js"></script>
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>

  <script type="text/javascript">
    function doReDirect() {
      window.history.back();
    }

    function doButAdd() {
      window.location.href = 'assess_detail.php?currID=0';
    }

    function doButReset() {
      window.location.replace('assess_list.php');
    }

    function doButSerach() {
      const offcanvasEl = document.getElementById('offcanvasSearch');
      if (offcanvasEl) bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl).toggle();
    }

    function doButExcel() {
      $('.buttons-excel').click();
    }

    function doButPrint() {
      $('.buttons-print').click();
    }
    //*************************** *********************************//
    //***************** jQuery FUNCTIONs 區域調用 ******************//
    //*************************** *********************************//
    $(document).ready(function() {

      //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
      $('body').on('keypress click', function() {
        let timerElm = window.parent.$('#timer_on_exhausted');
        if (timerElm.length) timerElm.backward_timer('reset');
      });

      var assesslistTB = datatableCreate('dataTable_assesslist');

      $('#dataSearch').on('keyup search input paste cut', function() {
        if ($(this).is(':focus') || this.value !== '') {
          assesslistTB.search(this.value).draw();
        }
      });

      $('#searchReset').click(function() {
        if ($('#dataSearch').val() !== '') {
          $('#dataSearch').val('');
          assesslistTB.search('').draw();
        } else {
          window.location.replace('assess_list.php');
        }
      });

            //--------- 寫回當前頁面的檔案名稱至外框 Footer ---------//
            if (window.parent.$('#currBaseFile').length) {
                var path = window.location.pathname;
                var fileName = path.split("/").pop();
                window.parent.$('#currBaseFile').html(fileName + '.php');
            }
            //-------- 加載完成後更改外框主頁中樹狀目錄開合狀態 --------//
      if (window.parent && typeof window.parent.treeviewCheck === 'function') {
        window.parent.treeviewCheck('<?php echo PAGE_ITEM; ?>', '<?php echo PAGE_MARK; ?>', '');
      }
    });
  </script>
</body>

</html>