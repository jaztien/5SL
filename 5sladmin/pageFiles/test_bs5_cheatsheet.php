<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_TEST_BS5');
define('PAGE_ITEM', 'ITEM_TOOLS');
define('bkRedir', 1);
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

?>

<!doctype html>
<html lang="zh-Hant">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />
  <title>Bootstrap 5 常用 Class 分類與應用速查表</title>
  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
  <style>
    .btn-xs {
      --bs-btn-padding-y: 0.15rem;
      --bs-btn-padding-x: 0.4rem;
      --bs-btn-font-size: 0.75rem;
      --bs-btn-border-radius: var(--bs-border-radius-sm);
    }

    .copy-chip {
      cursor: pointer;
    }

    .preview-box {
      background-color: var(--bs-tertiary-bg);
    }
  </style>
</head>

<body class="bg-body-tertiary">
  <div class="container-fluid py-4 px-lg-4">
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-body">
        <div class="row g-3 align-items-center">
          <div class="col-12 col-lg-5">
            <h1 class="h4 mb-1 fw-bold">Bootstrap 5 Class 速查與應用指南</h1>
            <p class="text-body-secondary small mb-0">點擊任一 class 標籤即可複製到剪貼簿，可直接嵌入後台頁面作為查詢頁。</p>
          </div>
          <div class="col-12 col-sm-7 col-lg-4">
            <input type="search" id="searchInput" class="form-control" placeholder="搜尋 class、用途或關鍵字（例如：truncate、btn、w-100）">
          </div>
          <div class="col-12 col-sm-5 col-lg-3 text-sm-end">
            <span class="badge text-bg-secondary" id="resultCount">載入中...</span>
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3" id="categoryTabs"></div>
      </div>
    </div>

    <div class="card shadow-sm border-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-nowrap">分類</th>
              <th class="text-nowrap">Class 名稱（點擊複製）</th>
              <th class="w-100">用途說明與實務搭配建議</th>
              <th class="text-nowrap">即時預覽</th>
            </tr>
          </thead>
          <tbody id="cheatTableBody"></tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="copyToast" class="toast align-items-center text-bg-dark border-0" role="alert" aria-live="polite" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body" id="copyToastText">已複製</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="關閉"></button>
      </div>
    </div>
  </div>

  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>

  <script>
    //***************************** *******************************//
    //***************** JAVASCRIPTS 全域調用參數設置 *****************//
    //***************************** *******************************//
    const bs5Items = [{
        category: "按鈕 Button",
        classes: ["btn", "btn-primary", "btn-secondary", "btn-success", "btn-danger", "btn-warning", "btn-info", "btn-light", "btn-dark"],
        desc: "實心主題色按鈕，需搭配基礎類別 .btn 使用。",
        preview: '<button type="button" class="btn btn-sm btn-primary">主要</button> <button type="button" class="btn btn-sm btn-danger">刪除</button>'
      },
      {
        category: "按鈕 Button",
        classes: ["btn-outline-primary", "btn-outline-secondary", "btn-outline-success", "btn-outline-danger", "btn-link"],
        desc: "外框與純連結按鈕，適合表格操作欄或次要動作。",
        preview: '<button type="button" class="btn btn-sm btn-outline-secondary">取消</button> <button type="button" class="btn btn-sm btn-link">檢視</button>'
      },
      {
        category: "按鈕 Button",
        classes: ["btn-sm", "btn-lg", "active", "disabled", "btn-close", "btn-close-white"],
        desc: "內建僅提供 sm 與 lg 兩種尺寸修飾；更小尺寸可自訂 CSS 變數（如本頁 .btn-xs）。",
        preview: '<button type="button" class="btn btn-primary btn-xs">btn-xs</button> <button type="button" class="btn btn-primary btn-sm">sm</button> <button type="button" class="btn-close align-middle" aria-label="關閉"></button>'
      },
      {
        category: "按鈕 Button",
        classes: ["d-grid", "gap-2", "btn-group"],
        desc: "BS5 已移除 btn-block，滿版按鈕改用外層 d-grid 或按鈕加 w-100；相鄰按鈕群組用 btn-group。",
        preview: '<div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-primary">編</button><button type="button" class="btn btn-outline-danger">刪</button></div>'
      },
      {
        category: "表格 Table",
        classes: ["table", "table-bordered", "table-striped", "table-hover", "table-sm", "align-middle"],
        desc: "基礎表格樣式與垂直置中；後台資料列建議加上 align-middle 讓文字與按鈕對齊。",
        preview: '<span class="badge text-bg-light border">table align-middle</span>'
      },
            {
        category: "卡片 Card",
        classes: ["card", "card-header", "card-body", "card-footer"],
        desc: "卡片基礎結構：外層容器、頁首、主內容區與頁尾，搭配 d-flex justify-content-between 可讓標題與右側按鈕分置兩端。",
        preview: '<div class="card small" style="width: 150px;"><div class="card-header py-1">頁首</div><div class="card-body py-1">內容</div><div class="card-footer py-1 text-body-secondary">頁尾</div></div>'
      },
      {
        category: "卡片 Card",
        classes: ["card-title", "card-subtitle", "card-text", "card-link"],
        desc: "卡片內文字階層：標題、副標題（常配 text-body-secondary）、內文與相鄰間距連結。",
        preview: '<div class="card p-2 small" style="width: 150px;"><div class="card-title fw-bold mb-0">標題</div><div class="card-subtitle text-body-secondary mb-1">副標</div><a href="#" class="card-link" onclick="return false;">連結</a></div>'
      },
      {
        category: "卡片 Card",
        classes: ["card-img-top", "card-img-bottom", "card-img-overlay", "card-img"],
        desc: "圖片貼齊卡片頂端／底部圓角；card-img-overlay 可把文字疊在圖片上方。",
        preview: '<span class="badge text-bg-light border">card-img-top / overlay</span>'
      },
      {
        category: "卡片 Card",
        classes: ["card-header-tabs", "card-header-pills"],
        desc: "放在 card-header 內的 .nav 元件上，讓頁籤或膠囊按鈕貼齊頁首底線。",
        preview: '<span class="badge text-bg-light border">nav-tabs card-header-tabs</span>'
      },
      {
        category: "卡片 Card",
        classes: ["card-group", "h-100", "border-0", "shadow-sm"],
        desc: "card-group 讓相鄰卡片等高並合併邊框；改用 Grid（row + col）排版時，在每張 .card 加 h-100 即可等高。",
        preview: '<span class="badge text-bg-light border">card h-100 shadow-sm</span>'
      },
      {
        category: "表格 Table",
        classes: ["table-responsive", "w-100", "text-nowrap"],
        desc: "目標欄 th 設 w-100、其餘欄設 text-nowrap，可讓目標欄自動吃滿剩餘空間。",
        preview: '<span class="badge text-bg-light border">th.w-100 + th.text-nowrap</span>'
      },
      {
        category: "文字與截斷 Text",
        classes: ["text-truncate", "text-wrap", "text-break", "text-start", "text-center", "text-end"],
        desc: "單行省略號需搭配寬度限制；在 auto 寬度表格中於 td 加 style=\"max-width: 0;\" 可穩定截斷。",
        preview: '<div class="text-truncate small border rounded px-2 py-1 preview-box" style="max-width: 140px;">這是一段非常長且會省略的示範文字</div>'
      },
      {
        category: "文字與截斷 Text",
        classes: ["fw-bold", "fw-semibold", "fw-medium", "fw-normal", "fw-light", "lh-1", "lh-sm", "lh-base", "lh-lg"],
        desc: "字重與行高工具類別；若需小於 1 的行高可透過自訂 CSS 或 Sass Utility API 擴充。",
        preview: '<span class="fw-bold lh-1">粗體</span> / <span class="fw-light lh-sm">細體</span>'
      },
      {
        category: "版面與間距 Layout",
        classes: ["d-flex", "d-inline-flex", "flex-wrap", "justify-content-between", "align-items-center", "gap-2"],
        desc: "Flex 單軸對齊與間距控制，適合工具列、表頭篩選區與按鈕群組。",
        preview: '<div class="d-flex gap-1"><span class="badge text-bg-primary">A</span><span class="badge text-bg-secondary">B</span></div>'
      },
      {
        category: "版面與間距 Layout",
        classes: ["m-0", "mt-3", "mb-2", "px-3", "py-2", "ms-auto", "me-2"],
        desc: "外距（m）與內距（p）級距為 0 到 5 及 auto；s/e 對應起始與結束方向。",
        preview: '<span class="d-inline-block px-2 py-1 border rounded preview-box small">px-2 py-1</span>'
      },
            {
        category: "背景 Background",
        classes: ["bg-primary", "bg-secondary", "bg-success", "bg-danger", "bg-warning", "bg-info", "bg-light", "bg-dark"],
        desc: "主題色背景工具類別；僅改背景色，需自行搭配 text-white 或 text-dark 確保對比。",
        preview: '<span class="px-2 py-1 rounded bg-primary text-white small">bg-primary</span> <span class="px-2 py-1 rounded bg-warning text-dark small">bg-warning</span>'
      },
      {
        category: "背景 Background",
        classes: ["text-bg-primary", "text-bg-secondary", "text-bg-success", "text-bg-danger", "text-bg-warning", "text-bg-info", "text-bg-light", "text-bg-dark"],
        desc: "BS5.2+ 整合類別，一次設定實心背景色與高對比文字色，適合 card-header、badge 與 toast。",
        preview: '<span class="px-2 py-1 rounded text-bg-success small">text-bg-success</span> <span class="px-2 py-1 rounded text-bg-dark small">text-bg-dark</span>'
      },
      {
        category: "背景 Background",
        classes: ["bg-primary-subtle", "bg-secondary-subtle", "bg-success-subtle", "bg-danger-subtle", "bg-warning-subtle", "bg-info-subtle", "bg-light-subtle", "bg-dark-subtle"],
        desc: "BS5.3+ 柔和淺底色，常搭配同色系文字（如 text-success-emphasis）與邊框（如 border-success-subtle）做狀態提示塊。",
        preview: '<span class="px-2 py-1 rounded bg-primary-subtle text-primary-emphasis small">subtle</span>'
      },
      {
        category: "背景 Background",
        classes: ["bg-body", "bg-body-secondary", "bg-body-tertiary", "bg-white", "bg-black", "bg-transparent"],
        desc: "頁面層級中性底色（bg-body-* 會隨深淺色模式自動切換）；bg-white 與 bg-transparent 為固定色。",
        preview: '<span class="px-2 py-1 rounded border bg-body-tertiary small">bg-body-tertiary</span>'
      },
      {
        category: "背景 Background",
        classes: ["bg-opacity-10", "bg-opacity-25", "bg-opacity-50", "bg-opacity-75", "bg-opacity-100", "bg-gradient"],
        desc: "調整 bg-* 背景透明度（透過 CSS 變數 --bs-bg-opacity）；bg-gradient 會疊加由上而下的半透明白漸層。",
        preview: '<span class="px-2 py-1 rounded bg-primary bg-opacity-25 text-dark small">25%</span> <span class="px-2 py-1 rounded bg-primary bg-gradient text-white small">gradient</span>'
      },
      {
        category: "定位 Position",
        classes: ["position-relative", "position-absolute", "position-fixed", "position-sticky", "top-0", "end-0", "bottom-0", "translate-middle"],
        desc: "外層加 position-relative，角標或浮動按鈕加 position-absolute 搭配偏移類別。",
        preview: '<span class="position-relative d-inline-block border rounded px-2 py-1 small">通知<span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">3</span></span>'
      },
      {
        category: "表單與狀態 Form",
        classes: ["form-control", "form-control-sm", "form-select", "form-check", "form-check-input", "form-switch"],
        desc: "輸入框、下拉選單、核取方塊與開關；若放大全站核取框可用 :not(.form-switch) 排除開關。",
        preview: '<div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" checked aria-label="開關示範"></div>'
      },
            {
        category: "版面佈局 Grid",
        classes: ["container", "container-sm", "container-md", "container-lg", "container-xl", "container-xxl", "container-fluid"],
        desc: "最外層版面容器：container 依斷點置中限制最大寬度；container-{bp} 在該斷點前維持 100% 滿寬；container-fluid 全尺寸 100% 滿寬。",
        preview: '<div class="border rounded px-2 py-1 small bg-body-tertiary">container-fluid</div>'
      },
      {
        category: "版面佈局 Grid",
        classes: ["row", "col", "col-auto", "col-12", "col-6", "col-sm-6", "col-md-4", "col-lg-3", "col-xl-2"],
        desc: "12 欄 Flexbox 格線系統：col 等分剩餘寬度、col-auto 貼合內容寬度、col-{bp}-{1~12} 指定各斷點欄寬。",
        preview: '<div class="row g-1 text-center small" style="width: 150px;"><div class="col-4"><div class="bg-primary-subtle rounded py-1">4</div></div><div class="col-8"><div class="bg-secondary-subtle rounded py-1">8</div></div></div>'
      },
      {
        category: "版面佈局 Grid",
        classes: ["row-cols-1", "row-cols-2", "row-cols-sm-2", "row-cols-md-3", "row-cols-lg-4", "row-cols-auto"],
        desc: "加在 .row 上直接規定每一列顯示幾欄（常用於商品卡或儀表板統計卡），子層只需放單純的 .col。",
        preview: '<span class="badge text-bg-light border">row row-cols-md-3</span>'
      },
      {
        category: "版面佈局 Grid",
        classes: ["g-0", "g-1", "g-2", "g-3", "g-4", "g-5", "gx-3", "gy-2"],
        desc: "加在 .row 上控制欄位間距（Gutter）：g-* 同時設水平與垂直間距，gx-* 僅控左右、gy-* 僅控上下（級距 0 到 5）。",
        preview: '<span class="badge text-bg-light border">row g-3 gx-3 gy-2</span>'
      },
      {
        category: "版面佈局 Grid",
        classes: ["offset-md-2", "offset-lg-3", "order-1", "order-2", "order-first", "order-last", "order-md-1"],
        desc: "offset-* 讓欄位向右推移指定欄數；order-* 在不改 HTML 順序下調整視覺排列（例如手機與桌機調換左右欄）。",
        preview: '<span class="badge text-bg-light border">offset-md-2 order-first</span>'
      },
      {
        category: "後台框架非原生",
        classes: ["app-wrapper", "app-header", "app-sidebar", "app-main", "app-content-header", "app-content", "app-footer"],
        desc: "非 BS5 內建 class，常見於 AdminLTE v4 等後台框架外殼；若單獨引入 BS5 CDN 時這些類別不會自帶樣式。",
        preview: '<span class="badge text-bg-warning">框架自訂結構</span>'
      }
    ];

    const categories = ["全部", ...new Set(bs5Items.map(item => item.category))];
    let activeCategory = "全部";

    const categoryTabs = document.getElementById("categoryTabs");
    const cheatTableBody = document.getElementById("cheatTableBody");
    const searchInput = document.getElementById("searchInput");
    const resultCount = document.getElementById("resultCount");
    const copyToastEl = document.getElementById("copyToast");
    const copyToastText = document.getElementById("copyToastText");
    const copyToast = new bootstrap.Toast(copyToastEl, {
      delay: 1400
    });

    //*************************** *********************************//
    //*************** JAVASCRIPTS FUNCTIONs 全域調用 ***************//
    //*************************** *********************************//
    function doReDirect() {
      window.history.back();
    }

    function doButReset() {
      location.reload(true);
    }

    function escapeHtml(text) {
      return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    function renderTabs() {
      categoryTabs.innerHTML = categories.map(cat => {
        const cls = cat === activeCategory ? "btn-primary" : "btn-outline-secondary";
        return `<button type="button" class="btn btn-sm ${cls}" data-category="${escapeHtml(cat)}">${escapeHtml(cat)}</button>`;
      }).join("");
    }

    function renderRows() {
      const keyword = searchInput.value.trim().toLowerCase();
      const filtered = bs5Items.filter(item => {
        const matchCat = activeCategory === "全部" || item.category === activeCategory;
        if (!matchCat) return false;
        if (!keyword) return true;
        return (
          item.category.toLowerCase().includes(keyword) ||
          item.desc.toLowerCase().includes(keyword) ||
          item.classes.some(c => c.toLowerCase().includes(keyword))
        );
      });

      resultCount.textContent = `共 ${filtered.length} 筆`;

      if (filtered.length === 0) {
        cheatTableBody.innerHTML = `<tr><td colspan="4" class="text-center text-body-secondary py-4">找不到符合「${escapeHtml(keyword)}」的項目</td></tr>`;
        return;
      }

      cheatTableBody.innerHTML = filtered.map(item => {
        const chips = item.classes.map(cls =>
          `<button type="button" class="btn btn-xs btn-outline-dark font-monospace copy-chip" data-copy="${escapeHtml(cls)}">${escapeHtml(cls)}</button>`
        ).join(" ");
        return `
          <tr>
            <td class="text-nowrap fw-semibold small">${escapeHtml(item.category)}</td>
            <td class="text-nowrap"><div class="d-flex flex-wrap gap-1" style="max-width: 340px;">${chips}</div></td>
            <td class="small">${escapeHtml(item.desc)}</td>
            <td class="text-nowrap">${item.preview}</td>
          </tr>
        `;
      }).join("");
    }

    categoryTabs.addEventListener("click", (e) => {
      const btn = e.target.closest("button[data-category]");
      if (!btn) return;
      activeCategory = btn.dataset.category;
      renderTabs();
      renderRows();
    });

    searchInput.addEventListener("input", renderRows);

    cheatTableBody.addEventListener("click", async (e) => {
      const btn = e.target.closest("button[data-copy]");
      if (!btn) return;

      const text = btn.dataset.copy;
      try {
        await navigator.clipboard.writeText(text);
        copyToastText.textContent = `已複製：${text}`;
      } catch {
        copyToastText.textContent = `請手動複製：${text}`;
      }
      copyToast.show();
    });

    renderTabs();
    renderRows();

    //**************************** ********************************//
    //***************** jQuery FUNCTIONs 區域調用 ******************//
    //**************************** ********************************//
    $(document).ready(function() {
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