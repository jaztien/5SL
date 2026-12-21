<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_SYS_OPLOG');
define('PAGE_ITEM', 'ITEM_SYS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

$dict = _fn_get_op_log_dict();

// 篩選參數
$dateFrom  = trim((string)($_GET['dateFrom'] ?? date('Y-m-d', strtotime('-7 days'))));
$dateTo    = trim((string)($_GET['dateTo'] ?? date('Y-m-d')));
$roleFilter = trim((string)($_GET['role'] ?? ''));
$typeFilter = trim((string)($_GET['type'] ?? ''));
$opIdFilter = trim((string)($_GET['opId'] ?? ''));
$kwFilter   = trim((string)($_GET['kw'] ?? ''));

$conds = ['1=1'];
$binds = [];
if ($dateFrom !== '') {
  $conds[] = 'l.log_at >= ?';
  $binds[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
  $conds[] = 'l.log_at <= ?';
  $binds[] = $dateTo . ' 23:59:59';
}
if ($roleFilter !== '') {
  $conds[] = 'l.op_role = ?';
  $binds[] = (int)$roleFilter;
}
if ($typeFilter !== '') {
  $conds[] = 'l.log_type = ?';
  $binds[] = (int)$typeFilter;
}
if ($opIdFilter !== '') {
  $conds[] = 'l.op_id = ?';
  $binds[] = (int)$opIdFilter;
}
if ($kwFilter !== '') {
  $conds[] = '(l.log_params LIKE ? OR l.log_ip LIKE ?)';
  $like = "%{$kwFilter}%";
  array_push($binds, $like, $like);
}

$whereSql = ' WHERE ' . implode(' AND ', $conds);

$page       = max(1, (int)($_GET['page'] ?? 1));
$pageSize   = 30;
$offset     = ($page - 1) * $pageSize;
$totalRows  = (int)DB->single("SELECT COUNT(*) FROM fsl_op_logs l {$whereSql}", $binds);
$totalPages = max(1, (int)ceil($totalRows / $pageSize));

$rows = DB->query("
  SELECT l.*,
         m.mb_name,
         a.ad_name
  FROM fsl_op_logs l
  LEFT JOIN fsl_members m ON (l.op_role = 1 AND l.op_id = m.mb_id)
  LEFT JOIN fsl_administrator a ON (l.op_role = 2 AND l.op_id = a.ad_id)
  {$whereSql}
  ORDER BY l.log_id DESC
  LIMIT {$offset}, {$pageSize}
", $binds) ?: [];

$queryWithoutPage = $_GET;
unset($queryWithoutPage['page']);
$qsBase = http_build_query($queryWithoutPage);
$geJS = _fn_getCachedJsonData(ADMIN_PATH . 'jsonFiles/5sl_general.json');
?>
<!doctype html>
<html lang="zh-Hant-TW">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
  <title>Fifth Season Life 人生第五季 | 全站操作紀錄與高爭議稽核中心</title>
  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <!-- DataTables 3
  <link rel="stylesheet" href="../pluginFiles/datatables3/datatables.min.css"> -->
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary theme-dark">
  <div class="app-wrapper">
    <main class="app-main">
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
              <h4 class="m-0">
                全站操作紀錄與爭議查證稽核中心
                <i class="bi bi-question-circle-fill fs-6 text-secondary" data-bs-toggle="tooltip" title=""></i>
              </h4>
              <h6 class="m-0 fw-light text-muted fs-7 mt-1 mb-n2"><i class="bi bi-arrow-return-right"></i> 採用純數字代碼與雙層快取 JSON 樣板字典即時還原（目前篩選共 <strong><?php echo number_format($totalRows); ?></strong> 筆紀錄）</h6>
            </div>
            <div class="col-sm-6 small">
              <ol class="breadcrumb float-sm-end mb-0">
                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                <li class="breadcrumb-item">系統設定管理</li>
                <li class="breadcrumb-item active">全系統操作紀錄</li>
              </ol>
            </div>
          </div>
        </div>
        <!-- /.container-fluid -->
      </div>
      <!-- /頁頭導覽條 -->

      <div class="app-content flex-grow-0 pb-0">
        <div class="container-fluid">
          <div class="row">
            <div class="col-12">
              <!-- 多維度篩選列 -->
              <div class="card border-0 shadow-sm mb-3">
                <div class="card-body py-2 px-3">
                  <form method="get" class="row g-2 align-items-end">
                    <div class="col-6 col-md-2">
                      <label class="form-label small mb-1 text-muted">發生起日</label>
                      <input type="date" name="dateFrom" class="form-control form-control-sm" value="<?php echo htmlspecialchars($dateFrom); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                      <label class="form-label small mb-1 text-muted">發生迄日</label>
                      <input type="date" name="dateTo" class="form-control form-control-sm" value="<?php echo htmlspecialchars($dateTo); ?>">
                    </div>
                    <div class="col-6 col-md-2">
                      <label class="form-label small mb-1 text-muted">操作者身分</label>
                      <select name="role" class="form-select form-select-sm">
                        <option value="">全部身分</option>
                        <?php echo init_select_options($geJS['oprule'], $roleFilter ?? '', false); ?>
                      </select>
                    </div>
                    <div class="col-6 col-md-2">
                      <label class="form-label small mb-1 text-muted">業務模組分類</label>
                      <select name="type" class="form-select form-select-sm">
                        <option value="">全部分類</option>
                        <?php foreach ($dict as $tCode => $tInfo): ?>
                          <option value="<?php echo htmlspecialchars((string)$tCode); ?>" <?php echo $typeFilter === (string)$tCode ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($tCode . ' - ' . ($tInfo['name'] ?? '')); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-4 col-md-1">
                      <label class="form-label small mb-1 text-muted">操作者ID</label>
                      <input type="number" name="opId" class="form-control form-control-sm" value="<?php echo htmlspecialchars($opIdFilter); ?>" placeholder="ID">
                    </div>
                    <div class="col-8 col-md-3">
                      <label class="form-label small mb-1 text-muted">參數關鍵字/來源 IP</label>
                      <div class="input-group input-group-sm">
                        <input type="text" name="kw" class="form-control" value="<?php echo htmlspecialchars($kwFilter); ?>" placeholder="訂單號、課號、IP...">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
                        <a href="sys_op_log_list.php" class="btn btn-outline-secondary" title="重設"><i class="bi bi-arrow-counterclockwise"></i></a>
                      </div>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <!-- /頁頭導覽條 -->

      <div class="app-content">
        <div class="container-fluid">
          <div class="row">
            <div class="col-12">
              <!-- 稽核紀錄明細表 -->
              <div class="card card-outline shadow-sm">
                <div class="card-body">
                  <div class="table-responsive">
                    <table id="dataTable_loglist" class="table headradius table-striped table-hover table-bordered align-middle w-100 small" but-excel but-print="人生第五季管理人員資料紀錄" data-search>
                      <thead class="table-light">
                        <tr>
                          <th style="width: 155px;">發生時間/流水號</th>
                          <th style="width: 130px;">操作者身分</th>
                          <th style="width: 140px;">分類/動作代碼</th>
                          <th>還原完整操作敘述（爭議查證內容）</th>
                          <th style="width: 130px;">來源 IP</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php if (empty($rows)): ?>
                          <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                              <i class="bi bi-journal-x fs-2 d-block mb-2"></i>目前篩選條件下尚無操作紀錄
                            </td>
                          </tr>
                          <?php else: foreach ($rows as $r):
                            $role = (int)$r['op_role'];
                            $opId = (int)$r['op_id'];
                            if ($role === 1) {
                              $decMbName = _fn_safe_dec_name($r['mb_name']);
                              $opLabel   = ($decMbName !== '' ? $decMbName : '會員') . " (#{$opId})";
                              $roleBadge = '<span class="badge text-bg-primary">前台會員</span>';
                            } elseif ($role === 2) {
                              $opLabel   = ($r['ad_name'] ?: '管理員') . " (#{$opId})";
                              $roleBadge = '<span class="badge text-bg-dark">後台管理員</span>';
                            } else {
                              $opLabel   = '系統排程/訪客';
                              $roleBadge = '<span class="badge text-bg-secondary">系統排程</span>';
                            }

                            $rendered = _fn_format_op_log_row((int)$r['log_type'], (int)$r['log_code'], $opLabel, $r['log_params']);
                            $lvl = $rendered['level'];
                            $rowHighlight = ($lvl === 3) ? 'table-warning' : '';
                          ?>
                            <tr class="<?php echo $rowHighlight; ?>">
                              <td>
                                <div class="fw-semibold font-monospace small"><?php echo htmlspecialchars($r['log_at']); ?></div>
                                <small class="text-muted font-monospace">#<?php echo (int)$r['log_id']; ?></small>
                              </td>
                              <td>
                                <?php echo $roleBadge; ?>
                                <div class="small fw-semibold mt-1"><?php echo htmlspecialchars($opLabel); ?></div>
                              </td>
                              <td>
                                <span class="badge text-bg-light border text-dark"><?php echo htmlspecialchars($rendered['type_name']); ?></span>
                                <div class="small text-muted font-monospace mt-1">[<?php echo (int)$r['log_code']; ?>] <?php echo htmlspecialchars($rendered['module_name']); ?></div>
                              </td>
                              <td>
                                <?php if ($lvl === 3): ?>
                                  <span class="badge text-bg-danger me-1">重要查證</span>
                                <?php elseif ($lvl === 2): ?>
                                  <span class="badge text-bg-info text-dark me-1">關鍵異動</span>
                                <?php endif; ?>
                                <span><?php echo htmlspecialchars($rendered['text']); ?></span>
                              </td>
                              <td class="font-monospace small text-muted">
                                <?php echo htmlspecialchars($r['log_ip'] ?: '—'); ?>
                              </td>
                            </tr>
                        <?php endforeach;
                        endif; ?>
                      </tbody>
                    </table>
                  </div>
                </div>

                <?php if ($totalPages > 1): ?>
                  <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <small class="text-muted">共 <?php echo number_format($totalRows); ?> 筆紀錄，第 <?php echo $page; ?>/<?php echo $totalPages; ?> 頁</small>
                    <ul class="pagination pagination-sm mb-0">
                      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                          <a class="page-link" href="?<?php echo $qsBase . '&page=' . $p; ?>"><?php echo $p; ?></a>
                        </li>
                      <?php endfor; ?>
                    </ul>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </main>
    <!-- /頁內全頁內容 -->
  </div>
  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <!-- DataTables 3 & Plugins
  <script src="../pluginFiles/datatables3/datatables.min.js"></script> -->
  <!-- 5SeasonLife App -->
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
  <script>
    //*************************** *********************************//
    //***************** JAVASCRIPTS 全域調用參數設置 *****************//
    //*************************** *********************************//





    //*************************** *********************************//
    //*************** JAVASCRIPTS FUNCTIONs 全域調用 ***************//
    //*************** 可接收include檔案要求後自定義動作 ***************//
    //*************************** *********************************//
    function doReDirect() {
      window.history.back();
    }

    function doButReset() {
      window.location.replace('sys_op_log_list.php');
    }
    //*************************** *********************************//
    //***************** jQuery FUNCTIONs 區域調用 ******************//
    //*************************** *********************************//
    $(document).ready(function() {
      //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
      $('body').on('keypress click', function() {
        let timerElm = window.parent.$('#timer_on_exhausted');
        if (timerElm.length) {
          timerElm.backward_timer('reset');
        }
      });

      // 生成datatable表格
      //var loglistTB = datatableCreate('dataTable_loglist');

      //--------- 寫回當前頁面的檔案名稱至外框 Footer ---------//
      if (window.parent.$('#currBaseFile').length) {
        var path = window.location.pathname;
        var fileName = path.split("/").pop().replace(/\.php$/i, '');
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