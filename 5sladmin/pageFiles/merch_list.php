<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

// 架構搜尋條件
$searchText   = isset($_REQUEST['searchText']) ? trim(rawurldecode($_REQUEST['searchText'])) : '';
$searchType   = isset($_REQUEST['searchType']) ? trim($_REQUEST['searchType']) : '';
$searchGift   = isset($_REQUEST['searchGift']) ? trim($_REQUEST['searchGift']) : '';
$searchStatus = isset($_REQUEST['searchStatus']) ? trim($_REQUEST['searchStatus']) : '';

$searchURI = "";
if ($searchText !== '') {
  $searchURI .= "&searchText=" . rawurlencode($searchText);
}
if ($searchType !== '') {
  $searchURI .= "&searchType=" . rawurlencode($searchType);
}
if ($searchGift !== '') {
  $searchURI .= "&searchGift=" . rawurlencode($searchGift);
}
if ($searchStatus !== '') {
  $searchURI .= "&searchStatus=" . rawurlencode($searchStatus);
}
if (!empty($searchURI)) {
  $searchURI = substr($searchURI, 1);
}

$maxResult = (!empty($searchURI)) ? 300 : 120;

// 定義本頁面代碼（對應左側樹狀導航列與頂部操作面板）
define('PAGE_MARK', 'PG_MERCH');
define('PAGE_ITEM', 'ITEM_MERCH');
define('PAGE_OPANEL', 1); // 1-新增
define('DRAWER_OPANEL', !empty($searchURI) ? 2 : 1);
define('EXPORT_OPANEL', 3); // 3-Excel+Print
define('bkRedir', 1);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

// 組合查詢條件
$whereSql = " WHERE m.merch_status != 9 ";
$params   = array();

if ($searchText !== '') {
  $whereSql .= " AND (m.merch_title LIKE ? OR m.merch_subtitle LIKE ? OR m.merch_sku LIKE ? OR m.merch_keycode LIKE ?) ";
  $likeStr = '%' . $searchText . '%';
  array_push($params, $likeStr, $likeStr, $likeStr, $likeStr);
}
if ($searchType !== '') {
  $whereSql .= " AND m.merch_type = ? ";
  $params[] = (int)$searchType;
}
if ($searchGift !== '') {
  $whereSql .= " AND m.merch_is_gift = ? ";
  $params[] = (int)$searchGift;
}
if ($searchStatus !== '') {
  $whereSql .= " AND m.merch_status = ? ";
  $params[] = (int)$searchStatus;
}

$totalNum  = (int)DB->single("SELECT COUNT(m.merch_id) FROM fsl_merchandise m" . $whereSql, $params);
$merchList = DB->query("SELECT m.* FROM fsl_merchandise m {$whereSql} ORDER BY m.merch_id DESC LIMIT {$maxResult}", $params);
if (!is_array($merchList)) $merchList = array();

$typeMap = array(
  1 => '<span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">實體商品</span>',
  2 => '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">數位物件</span>',
  3 => '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">沙龍票券</span>'
);
$giftMap = array(
  0 => '<span class="badge text-bg-light border text-dark">一般販售</span>',
  1 => '<span class="badge text-bg-danger">純贈品 (非賣品)</span>',
  2 => '<span class="badge text-bg-success">販售＋贈品雙用</span>'
);
$ribbonMap = array(0 => '', 1 => '熱銷', 2 => '限量', 3 => '新品', 4 => '完課禮');
$statusMap = array(
  0 => '<span class="badge text-bg-secondary">下架停用</span>',
  1 => '<span class="badge text-bg-success">上架啟用</span>',
  2 => '<span class="badge text-bg-warning">預購/待審</span>'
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
  <title>Fifth Season Life 人生第五季 | 商品贈品管理</title>

  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../pluginFiles/datatables3/datatables.min.css">
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
</head>

<body class="bg-body-tertiary theme-dark">

  <div class="app-wrapper">
    <main class="app-main">
      <!-- 頁頭導覽條 -->
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
              <h4 class="m-0">
                商品贈品管理
                <i class="bi bi-question-circle-fill fs-6 text-secondary" data-bs-toggle="tooltip" title="管理周邊實體商品、數位下載物件、專屬贈品、6張主圖庫、定價與庫存水位"></i>
              </h4>
            </div>
            <div class="col-sm-6 small">
              <ol class="breadcrumb float-sm-end mb-0">
                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                <li class="breadcrumb-item">商品銷售管理</li>
                <li class="breadcrumb-item active">商品資料紀錄</li>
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
                    <span class="fw-bold"><i class="bi bi-box-seam-fill me-1 text-warning"></i>商品與贈品總覽清單</span>
                    <span class="badge text-bg-light border">共 <span id="resultCount"><?php echo $totalNum > $maxResult ? $totalNum . " 筆符合，表列 " . $maxResult : $totalNum; ?></span> 件</span>
                  </div>
                  <div class="input-group input-group-sm w-auto flex-grow-1 flex-md-grow-0 ms-md-auto">
                    <span class="input-group-text bg-white"><i class="bi bi-funnel"></i></span>
                    <input type="text" id="dataSearch" class="form-control" placeholder="表格內即時快篩...">
                  </div>
                </div>

                <div class="card-body">
                  <div class="table-responsive">
                    <table id="dataTable_merchlist" class="table headradius table-striped table-hover table-bordered align-middle w-100 small" data-search="1">
                      <thead class="table-light text-nowrap">
                        <tr>
                          <th class="text-center py-3" style="width: 55px;">ID</th>
                          <th class="text-center" style="width: 68px;">主圖#1</th>
                          <th>貨號 (SKU)/商品名稱</th>
                          <th class="text-center">型態/贈品屬性</th>
                          <th class="text-end">定價 (TWD/USD)</th>
                          <th class="text-center">庫存/已售</th>
                          <th class="text-center">狀態</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($merchList as $row):
                          $mid     = (int)$row['merch_id'];
                          $img1    = "../uploadFiles/merch/mimg_" . $mid . "_1_.jpg";
                          $imgSrc  = file_exists($img1) ? ($img1 . "?t=" . filemtime($img1)) : "../imageFiles/nopic_user_200x200.jpg";
                          $mType   = (int)($row['merch_type'] ?? 1);
                          $isGift  = (int)($row['merch_is_gift'] ?? 0);
                          $rib     = (int)($row['merch_ribbon'] ?? 0);
                          $stock   = (int)($row['merch_stock'] ?? 0);
                          $sold    = (int)($row['merch_sold'] ?? 0);
                          $sta     = (int)($row['merch_status'] ?? 1);
                        ?>
                          <tr style="cursor: pointer;" onclick="window.location.href='merch_detail.php?currID=<?php echo $mid; ?>';">
                            <td class="text-center fw-bold"><?php echo $mid; ?></td>
                            <td class="text-center">
                              <img src="<?php echo $imgSrc; ?>" class="rounded border" width="48" height="48" style="object-fit: cover;" alt="Merch">
                            </td>
                            <td>
                              <div class="fw-bold text-dark">
                                <?php if (!empty($row['merch_sku'])): ?>
                                  <code class="me-1 text-primary">[<?php echo htmlspecialchars($row['merch_sku']); ?>]</code>
                                <?php endif; ?>
                                <?php if ($rib > 0 && isset($ribbonMap[$rib])): ?>
                                  <span class="badge text-bg-danger me-1"><?php echo $ribbonMap[$rib]; ?></span>
                                <?php endif; ?>
                                <?php echo htmlspecialchars($row['merch_title'] ?? ''); ?>
                              </div>
                              <?php if (!empty($row['merch_subtitle'])): ?>
                                <div class="text-muted" style="font-size: 0.78rem;"><?php echo htmlspecialchars($row['merch_subtitle']); ?></div>
                              <?php endif; ?>
                            </td>
                            <td class="text-center">
                              <div><?php echo $typeMap[$mType] ?? $typeMap; ?></div>
                              <div class="mt-1"><?php echo $giftMap[$isGift] ?? $giftMap; ?></div>
                            </td>
                            <td class="text-end">
                              <div class="fw-bold text-dark">NT$ <?php echo number_format((int)($row['merch_price_twd'] ?? 0)); ?></div>
                              <div class="text-muted" style="font-size: 0.75rem;">
                                USD $<?php echo number_format((float)($row['merch_price_usd'] ?? 0), 2); ?>
                                <?php if ($row['merch_sale_usd'] !== null): ?>
                                  <span class="text-danger fw-bold">(特價 $<?php echo number_format((float)$row['merch_sale_usd'], 2); ?>)</span>
                                <?php endif; ?>
                              </div>
                            </td>
                            <td class="text-center">
                              <?php if ($stock < 0): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border">無限量 (數位)</span>
                              <?php elseif ($stock <= 10): ?>
                                <span class="badge text-bg-danger">剩 <?php echo $stock; ?> 件</span>
                              <?php else: ?>
                                <span class="badge text-bg-light border text-dark">庫存 <?php echo number_format($stock); ?></span>
                              <?php endif; ?>
                              <div class="text-muted mt-1" style="font-size: 0.74rem;">累計售出：<?php echo number_format($sold); ?></div>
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
        <h5 class="offcanvas-title" id="offcanvasSearchLabel"><i class="bi bi-funnel-fill me-2 text-warning"></i>商品與贈品進階篩選</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
      </div>
      <div class="offcanvas-body">
        <form id="form_search" method="get" action="merch_list.php">
          <div class="mb-3">
            <label class="form-label small text-white-50">關鍵字（商品名稱/貨號 SKU/指定代碼）</label>
            <input type="text" class="form-control form-control-sm" name="searchText" value="<?php echo htmlspecialchars($searchText); ?>" placeholder="輸入搜尋關鍵字...">
          </div>
          <div class="mb-3">
            <label class="form-label small text-white-50">商品型態</label>
            <select class="form-select form-select-sm" name="searchType">
              <option value="">-- 全部型態 --</option>
              <option value="1" <?php echo ($searchType === '1') ? 'selected' : ''; ?>>1 - 實體商品 (書籍/工具盒)</option>
              <option value="2" <?php echo ($searchType === '2') ? 'selected' : ''; ?>>2 - 數位物件 (音訊/圖像/文件)</option>
              <option value="3" <?php echo ($searchType === '3') ? 'selected' : ''; ?>>3 - 實體沙龍票券</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small text-white-50">贈品屬性</label>
            <select class="form-select form-select-sm" name="searchGift">
              <option value="">-- 全部屬性 --</option>
              <option value="0" <?php echo ($searchGift === '0') ? 'selected' : ''; ?>>0 - 一般販售商品</option>
              <option value="1" <?php echo ($searchGift === '1') ? 'selected' : ''; ?>>1 - 純贈品 (不單獨販售)</option>
              <option value="2" <?php echo ($searchGift === '2') ? 'selected' : ''; ?>>2 - 可販售亦可作為贈品</option>
            </select>
          </div>
          <div class="mb-4">
            <label class="form-label small text-white-50">上下架狀態</label>
            <select class="form-select form-select-sm" name="searchStatus">
              <option value="">-- 全部狀態 --</option>
              <option value="1" <?php echo ($searchStatus === '1') ? 'selected' : ''; ?>>1 - 上架啟用</option>
              <option value="2" <?php echo ($searchStatus === '2') ? 'selected' : ''; ?>>2 - 預購或待審</option>
              <option value="0" <?php echo ($searchStatus === '0') ? 'selected' : ''; ?>>0 - 下架停用</option>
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
      window.location.href = 'merch_detail.php?currID=0';
    }

    function doButReset() {
      window.location.replace('merch_list.php');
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

      var merchlistTB = datatableCreate('dataTable_merchlist');

      $('#dataSearch').on('keyup search input paste cut', function() {
        if ($(this).is(':focus') || this.value !== '') {
          merchlistTB.search(this.value).draw();
        }
      });

      $('#searchReset').click(function() {
        if ($('#dataSearch').val() !== '') {
          $('#dataSearch').val('');
          merchlistTB.search('').draw();
        } else {
          window.location.replace('merch_list.php');
        }
      });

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