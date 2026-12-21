<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_CRYPTO');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
$origTEXT = $_POST['currCol'] ?? '';
$crypto = $_POST['cy_yc'] ?? '';
$cryptoTXT = !empty($crypto) ? ($crypto == 'en' ? '加密' : '解密') : '加密';
$cryptoAES = !empty($origTEXT) ? _fn_secure_crypto($origTEXT, $crypto) : '';//AES-256
$cryptoHMAC = !empty($origTEXT) ? ($crypto=='en' ? _fn_hash_hmac($origTEXT) : $cryptoAES) : '';//HMAC
$cryptoHASH = !empty($origTEXT) ? ($crypto=='en' ? password_hash($origTEXT, PASSWORD_DEFAULT) : $cryptoAES) : '';//HASH

?>
<!DOCTYPE html>
<html lang="en">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
  <title>人生第五季 Fifth Season Life | 編解碼轉換工具</title>
  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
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
                系統檔案總管
              </h4>
              <h6 class="m-0 fw-light text-muted fs-7 mt-1 lh-xs mb-n2"><i class="bi bi-arrow-return-right"></i> File Manager</h6>
            </div>
            <div class="col-sm-6 small">
              <ol class="breadcrumb float-sm-end mb-0">
                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                <li class="breadcrumb-item">系統設定管理</li>
                <li class="breadcrumb-item active">系統檔案總管</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      <!-- 主要內容區域：AdminLTE 4 File Manager 雙欄佈局 -->
      <div class="app-content">
        <div class="container-fluid">
          <div class="card shadow-sm">
            <div class="card-header">
              <form id="transform" name="transform" action="#" method="post">
                <div class="row g-2 mb-3">
                  <div class="col-md-4">
                    <select class="form-select" id="cy_yc" name="cy_yc">
                      <option value="en" <?php if (isset($_POST['cy_yc']) && $_POST['cy_yc'] == 'en') echo " selected"; ?>>加密</option>
                      <option value="de" <?php if (isset($_POST['cy_yc']) && $_POST['cy_yc'] == 'de') echo " selected"; ?>>解密</option>
                    </select>
                  </div>
                </div>
                <div class="row g-2 mb-3">
                  <div class="col-md-8">
                    <input type="text" class="form-control" id="currCol" name="currCol" value="<?php echo $_POST['currCol'] ?? ""; ?>" placeholder="請輸入欄位名稱">
                    <input type="hidden" id="pass" name="pass" value="pass" style="width:1px;height:1px;">
                  </div>
                  <div class="col-md-4">
                    <button type="submit" class="btn btn-info btn-sm">執行</button>
                    <button type="button" class="btn btn-secondary btn-sm" onClick="window.location.replace('test_crypto.php');">重置</button>&nbsp;&nbsp;&nbsp;&nbsp;
                  </div>
                </div>
              </form>
            </div>
          </div>
          <div class="card-body">
            <div class="row g-2 mb-3 py-3">
              <table class="table table-striped table-hover table-bordered">
                <thead>
                  <tr>
                    <th class="text-nowrap">模式</th>
                    <th class="w-100"><?php echo $cryptoTXT; ?>後字串</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="text-nowrap"><?php echo $cryptoTXT; ?>字串</td>
                    <td id='copy-cryp' style='cursor:text;' title='點擊複製'><?php echo $cryptoAES ?? '&nbsp'; ?></td>
                  </tr>
                  <tr>
                    <td class="text-nowrap">Hmac<?php echo $cryptoTXT; ?>字串</td>
                    <td id='copy-hash' style='cursor:text;' title='點擊複製'><?php echo $cryptoHMAC ?? '&nbsp'; ?></td>
                  </tr>
                  <tr>
                    <td class="text-nowrap">Hash密碼<?php echo $cryptoTXT; ?></td>
                    <td id='copy-pass' style='cursor:text;' title='點擊複製'><?php echo $cryptoHASH ?? '&nbsp'; ?></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
  </div>
  </main>
  </div>
  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
  <script>
    function doReDirect() {
      window.history.back();
    }

    function doButReset() {
      location.reload(true);
    }

    $(document).ready(function() {

      $('#copy-cryp,#copy-hash,#copy-pass').on('click', function(e) {
        //e.preventDefault(); // 防守：避免在 Form 裡面誤觸送出
        //alert($(this).text());
        var target = $(this); // 取得當前按鈕的 jQuery 物件
        var targetTEXT = target.text().trim(); // 取得按鈕上的文字，並去除前後空白
        if (targetTEXT == '') {
          return false;
        }
        // 1. 透過 jQuery 尋找與當前按鈕在同一列（tr）的目標欄位（.copy-target）並取得文字
        //var textToCopy = $(this).closest('tr').find('.copy-target').text().trim();

        // 2. 呼叫瀏覽器內建的剪貼簿 API 進行複製
        navigator.clipboard.writeText(targetTEXT).then(function() {
          // 複製成功後的提示（這裡以 AdminLTE 常見的 alert 為例，您可以換成 Toastr 通知）

          // 1. 找到目標欄位（原生 DOM 節點）
          //var targetTd = $(this).closest('tr').find('.copy-target')[0]; 
          var targetTd = target[0];
          // 2. 建立選取範圍物件
          var range = document.createRange();
          var selection = window.getSelection();

          // 3. 執行反白選取
          range.selectNodeContents(targetTd); // 鎖定該欄位內的所有文字
          selection.removeAllRanges(); // 清除網頁上其他地方的反白
          selection.addRange(range); // 將該欄位文字一鍵反白

          //alert('已成功複製到剪貼簿：' + targetTEXT);
        }).catch(function(err) {
          // 萬一瀏覽器不支援或封鎖時的錯誤阻斷
          console.error('複製失敗: ', err);
          alert('複製失敗，您的瀏覽器可能不支援此功能。');
        });
      });

      //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
      $('body').on('keypress click', function() {

        let timerElm = window.parent.$('#timer_on_exhausted');
        if (timerElm.length) timerElm.backward_timer('reset');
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