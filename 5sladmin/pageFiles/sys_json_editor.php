<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
define('PAGE_MARK', 'PG_SYS_JSON');
define('PAGE_ITEM', 'ITEM_SYS');
define('PAGE_OPANEL', 0);
define('DRAWER_OPANEL', 0);
define('bkRedir', 0);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

$csrfToken = function_exists('_fn_genToken') ? _fn_genToken() : ($_SESSION['token'] ?? '');

// 掃描 jsonFiles 目錄下所有 .json 檔案
$jsonFiles = [];
$scanDir   = realpath(__DIR__ . '/../jsonFiles');
if ($scanDir && is_dir($scanDir)) {
    foreach (glob($scanDir . '/*.json') ?: [] as $fp) {
        if (is_file($fp)) {
            $jsonFiles[] = basename($fp);
        }
    }
    sort($jsonFiles);
}
$defaultFile = in_array('member.json', $jsonFiles, true) ? 'member.json' : ($jsonFiles[0] ?? '');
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
    <title>Fifth Season Life 人生第五季 | JSON 設定檔視覺化編輯器</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
    <style>
        .json-tree-node {
            border-left: 2px solid #dee2e6;
            padding-left: 14px;
            margin-left: 6px;
            margin-bottom: 6px;
        }

        .json-tree-node:hover {
            border-left-color: #0d6efd;
        }

        .json-row-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 6px 10px;
            margin-bottom: 6px;
            transition: background-color 0.15s;
        }

        .json-row-card:hover {
            background: #f8f9fa;
        }

        .json-key-input {
            font-family: monospace;
            font-weight: 600;
            color: #0d6efd;
            max-width: 200px;
        }

        .json-val-input {
            font-family: 'Noto Sans TC', monospace;
        }

        .json-collapse-btn {
            width: 24px;
            height: 24px;
            padding: 0;
            line-height: 1;
        }

        #rawJsonTextarea {
            font-family: 'JetBrains Mono', 'Fira Code', monospace;
            font-size: 0.88rem;
            line-height: 1.55;
            background: #1e2125;
            color: #f8f9fa;
            min-height: 540px;
        }
    </style>
</head>

<body class="bg-body-tertiary theme-gray p-2">
    <div class="container-fluid py-2">
        <!-- 頂部工具列 -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-2 px-3">
                <div class="row g-2 align-items-center">
                    <div class="col-md-4 d-flex align-items-center gap-2">
                        <label class="fw-bold text-nowrap mb-0 small"><i class="bi bi-filetype-json text-primary me-1"></i>選擇設定檔：</label>
                        <select id="selJsonFile" class="form-select form-select-sm fw-bold">
                            <?php foreach ($jsonFiles as $jf): ?>
                                <option value="<?php echo htmlspecialchars($jf); ?>" <?php echo ($jf === $defaultFile) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($jf); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" id="btnReloadJson" title="重新從硬碟讀取">
                            <i class="bi bi-arrow-clockwise"></i> 載入
                        </button>
                    </div>

                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="text" id="inpTreeSearch" class="form-control" placeholder="搜尋 Key 或文字內容（即時篩選）...">
                            <button type="button" class="btn btn-outline-secondary" id="btnClearSearch">清除</button>
                        </div>
                    </div>

                    <div class="col-md-4 d-flex flex-wrap justify-content-md-end gap-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-primary active" id="btnModeVisual">
                                <i class="bi bi-diagram-3 me-1"></i>視覺化樹狀
                            </button>
                            <button type="button" class="btn btn-outline-primary" id="btnModeRaw">
                                <i class="bi bi-code-slash me-1"></i>JSON 原始碼
                            </button>
                        </div>
                        <button type="button" class="btn btn-success btn-sm fw-bold px-3" id="btnSaveJsonFile">
                            <i class="bi bi-floppy-fill me-1"></i>寫回原檔案
                        </button>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center mt-2 pt-2 border-top small text-muted">
                    <div id="fileMetaInfo">載入中...</div>
                    <div class="d-flex gap-2" id="visualQuickControls">
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnExpandAll">全部展開</button>
                        <span>|</span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnCollapseAll">全部收合</button>
                        <span>|</span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-success fw-bold" id="btnAddRootItem">
                            <i class="bi bi-plus-circle me-1"></i>新增頂層項目
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 視覺化樹狀編輯工作區 -->
        <div id="visualEditorWrap" class="card border-0 shadow-sm">
            <div class="card-body p-3" id="jsonTreeContainer" style="max-height: calc(100vh - 175px); overflow-y: auto;"></div>
        </div>

        <!-- 原始碼編輯工作區 -->
        <div id="rawEditorWrap" class="card border-0 shadow-sm d-none">
            <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                <span class="small fw-bold text-muted">直接編輯 JSON 原始碼（切換回視覺化模式會自動同步解析）</span>
                <button type="button" class="btn btn-outline-secondary btn-xs" id="btnFormatRawJson">
                    <i class="bi bi-magic me-1"></i>格式化縮排與檢查語法
                </button>
            </div>
            <div class="card-body p-0">
                <textarea id="rawJsonTextarea" class="form-control border-0 rounded-0 rounded-bottom"></textarea>
            </div>
        </div>
    </div>

    <!-- 新增節點 Modal -->
    <div class="modal fade" id="addNodeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold"><i class="bi bi-plus-square text-success me-1"></i>新增 JSON 項目</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3" id="newKeyInputWrap">
                        <label class="form-label small fw-bold">鍵名 (Key) <span class="text-muted fw-normal">(留空代表 `""`，將自動排在最前位)</span></label>
                        <input type="text" class="form-control form-control-sm font-monospace" id="newNodeKey" placeholder="留空即為 &quot;&quot;，或輸入如：1、title">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">資料型態</label>
                        <select class="form-select form-select-sm" id="newNodeType">
                            <option value="string">文字 / 數字 (String)</option>
                            <option value="object">子物件群組 { ... }</option>
                            <option value="array">陣列清單 [ ... ]</option>
                        </select>
                    </div>
                    <div class="mb-3" id="newValInputWrap">
                        <label class="form-label small fw-bold">項目內容值 (Value)</label>
                        <input type="text" class="form-control form-control-sm" id="newNodeVal" placeholder="請輸入顯示文字或數值，如：--請選擇--">
                    </div>
                    <div class="mb-1 p-2 rounded-2 border border-warning-subtle bg-warning-subtle bg-opacity-25" id="newCommentInputWrap">
                        <label class="form-label small fw-bold text-dark mb-1">
                            <span class="badge text-bg-warning text-dark font-monospace me-1">_comment</span>說明（選填，鍵名固定為 <code>_comment</code> 不可變更）
                        </label>
                        <input type="text" class="form-control form-control-sm" id="newNodeComment" placeholder="請輸入用途說明（若新增子物件將自動寫入該物件內）">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-success btn-sm fw-bold" id="btnConfirmAddNode">確認新增</button>
                </div>
            </div>
        </div>
    </div>


    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script>
        const CSRF_TOKEN = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>';
        let currentData = {};
        let currentMode = 'visual'; // visual | raw
        let pendingTargetPath = [];
        let pendingTargetIsArray = false;

        function notify(type, msg) {
            if (window.parent && window.parent.toastr) {
                window.parent.toastr[type](msg);
            } else {
                alert(msg);
            }
        }

        // 依路徑陣列讀取或設定物件值
        function getByPath(obj, path) {
            return path.reduce((acc, key) => (acc !== undefined && acc !== null ? acc[key] : undefined), obj);
        }

        function setByPath(obj, path, val) {
            if (path.length === 0) {
                currentData = val;
                return;
            }
            const parent = getByPath(obj, path.slice(0, -1));
            parent[path[path.length - 1]] = val;
        }

        function deleteByPath(obj, path) {
            const parent = getByPath(obj, path.slice(0, -1));
            const lastKey = path[path.length - 1];
            if (Array.isArray(parent)) {
                parent.splice(Number(lastKey), 1);
            } else if (parent && typeof parent === 'object') {
                delete parent[lastKey];
            }
        }

        function renameKeyAtPath(obj, path, newKey) {
            const parent = getByPath(obj, path.slice(0, -1));
            const oldKey = path[path.length - 1];
            if (oldKey === newKey) return true;
            if (Object.prototype.hasOwnProperty.call(parent, newKey)) {
                notify('warning', `同層級已存在鍵名「${newKey}」，無法重複！`);
                return false;
            }
            const rebuilt = {};
            Object.keys(parent).forEach(k => {
                rebuilt[k === oldKey ? newKey : k] = parent[k];
            });
            setByPath(obj, path.slice(0, -1), rebuilt);
            return true;
        }
        // 確保物件內若存在空鍵名 ""，永遠排在最第一位（其餘維持原順序）
        function normalizeObjectOrder(obj) {
            if (obj === null || typeof obj !== 'object' || Array.isArray(obj)) return obj;
            const keys = Object.keys(obj);
            if (keys.indexOf('') > 0) {
                const ordered = {
                    '': obj['']
                };
                keys.forEach(k => {
                    if (k !== '') ordered[k] = obj[k];
                });
                return ordered;
            }
            return obj;
        }

        // 遞迴渲染樹狀節點（支援 _comment 說明列高亮顯示）
        function renderTreeNode(data, path = [], depth = 0) {
            const isArr = Array.isArray(data);
            const keys = Object.keys(data);
            const $wrap = $('<div class="json-tree-node"></div>');
            if (depth === 0) $wrap.css({
                borderLeft: 'none',
                paddingLeft: 0,
                marginLeft: 0
            });

            if (keys.length === 0) {
                $wrap.append('<div class="text-muted small fst-italic py-1">（目前無任何子項目，請點擊右側「+ 新增」加入）</div>');
                return $wrap;
            }

            keys.forEach((k, idx) => {
                const val = data[k];
                const childPath = path.concat([isArr ? idx : k]);
                const isObjVal = (val !== null && typeof val === 'object');
                const valIsArr = Array.isArray(val);
                const isComment = (!isArr && k === '_comment');
                const collapsed = (depth >= 1 && isObjVal);

                // 組合搜尋文字（包含子層 _comment 說明，方便搜尋中文說明）
                const childComment = (isObjVal && !valIsArr && typeof val._comment === 'string') ? val._comment : '';
                const $card = $('<div class="json-row-card"></div>').attr(
                    'data-search-text',
                    `${k} ${!isObjVal ? val : childComment}`.toLowerCase()
                );
                if (isComment) {
                    $card.css({
                        backgroundColor: '#fffdf5',
                        borderColor: '#ffe69c'
                    });
                }

                const $top = $('<div class="d-flex flex-wrap align-items-center gap-2"></div>');

                // 1. 展開/收合按鈕
                if (isObjVal) {
                    const $toggle = $(`<button type="button" class="btn btn-outline-secondary btn-xs json-collapse-btn" title="展開/收合"><i class="bi ${collapsed ? 'bi-plus' : 'bi-dash'}"></i></button>`);
                    $toggle.on('click', function() {
                        const $childBox = $card.children('.json-children-box');
                        const isHidden = $childBox.hasClass('d-none');
                        $childBox.toggleClass('d-none', !isHidden);
                        $(this).find('i').attr('class', isHidden ? 'bi bi-dash' : 'bi bi-plus');
                    });
                    $top.append($toggle);
                } else {
                    $top.append('<span class="d-inline-block text-center text-muted" style="width:24px;"><i class="bi bi-dot"></i></span>');
                }

                // 2. Key 標籤（陣列顯示索引 #0，_comment 顯示專屬說明徽章，一般物件顯示可編輯 Key 輸入框）
                if (isArr) {
                    $top.append(`<span class="badge text-bg-secondary font-monospace">#${idx}</span>`);
                } else if (isComment) {
                    $top.append('<span class="badge text-bg-warning text-dark font-monospace"><i class="bi bi-chat-left-quote me-1"></i>_comment 說明</span>');
                } else {
                    const $keyInp = $('<input type="text" class="form-control form-control-sm json-key-input" placeholder="(空鍵名 &quot;&quot;)">')
                        .val(k)
                        .attr('title', '修改 Key 名稱後離開輸入框即自動更新');
                    $keyInp.on('change', function() {
                        const nextKey = $(this).val();
                        if (!renameKeyAtPath(currentData, childPath, nextKey)) {
                            $(this).val(k);
                        } else {
                            renderFullTree();
                        }
                    });
                    $top.append($keyInp);
                }

                // 3. Value 輸入框 或 物件摘要徽章（若子物件內有 _comment 則一併顯示在標題旁）
                if (isObjVal) {
                    const cnt = Object.keys(val).length;
                    $top.append(`<span class="badge ${valIsArr ? 'text-bg-info text-dark' : 'text-bg-light border text-dark'} font-monospace">${valIsArr ? `Array [${cnt}]` : `Object {${cnt}}`}</span>`);
                    if (childComment !== '') {
                        const $cmtBadge = $('<span class="badge bg-warning-subtle text-dark border border-warning-subtle fw-normal text-wrap text-start"></span>')
                            .html(`<i class="bi bi-info-circle-fill text-warning me-1"></i>${$('<div>').text(childComment).html()}`);
                        $top.append($cmtBadge);
                    }
                } else {
                    const $valInp = $('<input type="text" class="form-control form-control-sm json-val-input flex-grow-1">')
                        .val(val === null ? '' : String(val));
                    if (isComment) {
                        $valInp.attr('placeholder', '請輸入此區塊的用途說明註解...');
                    }
                    $valInp.on('input', function() {
                        setByPath(currentData, childPath, $(this).val());
                        $card.attr('data-search-text', `${k} ${$(this).val()}`.toLowerCase());
                    });
                    $top.append($valInp);
                }

                // 4. 操作按鈕（若是物件/陣列可新增子項；所有項目皆可刪除）
                const $ops = $('<div class="ms-auto d-flex gap-1"></div>');
                if (isObjVal) {
                    const $btnAddChild = $('<button type="button" class="btn btn-outline-success btn-xs" title="在此節點下新增子項目"><i class="bi bi-plus-lg"></i> 新增</button>');
                    $btnAddChild.on('click', function() {
                        openAddNodeModal(childPath, valIsArr);
                    });
                    $ops.append($btnAddChild);
                }
                const $btnDel = $('<button type="button" class="btn btn-outline-danger btn-xs" title="刪除此項目"><i class="bi bi-trash"></i></button>');
                $btnDel.on('click', function() {
                    const label = isArr ? `陣列第 #${idx} 筆` : `「${k === '' ? '(空鍵名)' : k}」`;
                    if (!confirm(`確定要刪除 ${label} 嗎？`)) return;
                    deleteByPath(currentData, childPath);
                    renderFullTree();
                });
                $ops.append($btnDel);

                $top.append($ops);
                $card.append($top);

                if (isObjVal) {
                    const $childBox = $(`<div class="json-children-box mt-2 ${collapsed ? 'd-none' : ''}"></div>`);
                    $childBox.append(renderTreeNode(val, childPath, depth + 1));
                    $card.append($childBox);
                }

                $wrap.append($card);
            });

            return $wrap;
        }

        function renderFullTree() {
            const $container = $('#jsonTreeContainer').empty();
            $container.append(renderTreeNode(currentData, [], 0));
            applyTreeSearch();
        }

        function applyTreeSearch() {
            const kw = ($('#inpTreeSearch').val() || '').trim().toLowerCase();
            if (!kw) {
                $('.json-row-card').removeClass('d-none');
                return;
            }
            $('.json-row-card').addClass('d-none');
            $('.json-row-card').each(function() {
                const txt = $(this).attr('data-search-text') || '';
                if (txt.indexOf(kw) !== -1) {
                    $(this).removeClass('d-none');
                    $(this).parents('.json-children-box').removeClass('d-none');
                    $(this).parents('.json-row-card').removeClass('d-none').each(function() {
                        $(this).children('div').first().find('.json-collapse-btn i').attr('class', 'bi bi-dash');
                    });
                }
            });
        }

        function openAddNodeModal(targetPath, isArray) {
            pendingTargetPath = targetPath;
            pendingTargetIsArray = isArray;
            $('#newKeyInputWrap, #newCommentInputWrap').toggleClass('d-none', isArray);
            $('#newNodeKey').val('');
            $('#newNodeType').val('string').trigger('change');
            $('#newNodeVal').val('');
            $('#newNodeComment').val('');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addNodeModal')).show();
        }

        function loadSelectedJson() {
            const fileName = $('#selJsonFile').val();
            if (!fileName) return;
            $.post('../funcFiles/sys_json_act.php', {
                formAcce: 'func_json_load',
                token: CSRF_TOKEN,
                file_name: fileName
            }, function(res) {
                if (res.RTN == 1) {
                    currentData = res.data || {};
                    $('#fileMetaInfo').html(`檔案：<strong>${res.file_name}</strong> ｜ 大小：${res.size_kb} KB ｜ 最後修改：${res.updated}`);
                    $('#rawJsonTextarea').val(JSON.stringify(currentData, null, 4));
                    renderFullTree();
                } else {
                    notify(res.msgType || 'error', res.msgStr);
                    if (res.raw) {
                        $('#btnModeRaw').trigger('click');
                        $('#rawJsonTextarea').val(res.raw);
                    }
                }
            }, 'json');
        }

        $(function() {
            loadSelectedJson();

            $('#selJsonFile, #btnReloadJson').on('change click', function(e) {
                if (e.type === 'click' && this.id === 'selJsonFile') return;
                loadSelectedJson();
            });

            // 切換視覺化 / 原始碼模式
            $('#btnModeVisual').on('click', function() {
                if (currentMode === 'visual') return;
                try {
                    currentData = JSON.parse($('#rawJsonTextarea').val());
                } catch (err) {
                    notify('error', 'JSON 原始碼語法有誤，無法切換回視覺化模式：' + err.message);
                    return;
                }
                currentMode = 'visual';
                $(this).addClass('btn-primary active').removeClass('btn-outline-primary');
                $('#btnModeRaw').removeClass('btn-primary active').addClass('btn-outline-primary');
                $('#rawEditorWrap').addClass('d-none');
                $('#visualEditorWrap, #visualQuickControls').removeClass('d-none');
                renderFullTree();
            });

            $('#btnModeRaw').on('click', function() {
                if (currentMode === 'raw') return;
                currentMode = 'raw';
                $(this).addClass('btn-primary active').removeClass('btn-outline-primary');
                $('#btnModeVisual').removeClass('btn-primary active').addClass('btn-outline-primary');
                $('#rawJsonTextarea').val(JSON.stringify(currentData, null, 4));
                $('#visualEditorWrap, #visualQuickControls').addClass('d-none');
                $('#rawEditorWrap').removeClass('d-none');
            });

            $('#btnFormatRawJson').on('click', function() {
                try {
                    const parsed = JSON.parse($('#rawJsonTextarea').val());
                    $('#rawJsonTextarea').val(JSON.stringify(parsed, null, 4));
                    notify('success', 'JSON 語法正確，已完成縮排美化！');
                } catch (err) {
                    notify('error', 'JSON 語法錯誤：' + err.message);
                }
            });

            // 全部展開 / 收合 / 搜尋
            $('#btnExpandAll').on('click', function() {
                $('.json-children-box').removeClass('d-none');
                $('.json-collapse-btn i').attr('class', 'bi bi-dash');
            });
            $('#btnCollapseAll').on('click', function() {
                $('.json-children-box').addClass('d-none');
                $('.json-collapse-btn i').attr('class', 'bi bi-plus');
            });
            $('#inpTreeSearch').on('input', applyTreeSearch);
            $('#btnClearSearch').on('click', function() {
                $('#inpTreeSearch').val('');
                applyTreeSearch();
            });

            // 新增頂層或子節點
            $('#btnAddRootItem').on('click', function() {
                openAddNodeModal([], Array.isArray(currentData));
            });

            $('#newNodeType').on('change', function() {
                $('#newValInputWrap').toggleClass('d-none', $(this).val() !== 'string');
            });

            $('#btnConfirmAddNode').on('click', function() {
                const newKey = $('#newNodeKey').val();
                const newType = $('#newNodeType').val();
                const newVal = $('#newNodeVal').val();
                const newComment = ($('#newNodeComment').val() || '').trim();
                let target = getByPath(currentData, pendingTargetPath);

                let initVal = (newType === 'object') ? {} : ((newType === 'array') ? [] : newVal);
                // 若新增的是子物件且有填寫說明，自動將固定鍵名 "_comment" 寫入該子物件內
                if (newType === 'object' && newComment !== '') {
                    initVal['_comment'] = newComment;
                }

                if (pendingTargetIsArray) {
                    target.push(initVal);
                } else {
                    if (Object.prototype.hasOwnProperty.call(target, newKey)) {
                        notify('warning', `此層級已存在鍵名「${newKey === '' ? '(空鍵名 "")' : newKey}」！`);
                        return;
                    }
                    target[newKey] = initVal;
                    // 若新增的是文字/陣列且有填寫說明，同時在同層寫入固定鍵名 "_comment"
                    if (newType !== 'object' && newComment !== '') {
                        target['_comment'] = newComment;
                    }
                    // 若鍵名為空 ""，自動重新排列讓 "" 位於最第一位
                    setByPath(currentData, pendingTargetPath, normalizeObjectOrder(target));
                }

                bootstrap.Modal.getOrCreateInstance(document.getElementById('addNodeModal')).hide();
                renderFullTree();
            });


            // 寫回原 JSON 檔案
            $('#btnSaveJsonFile').on('click', function() {
                const fileName = $('#selJsonFile').val();
                let payloadStr = '';

                if (currentMode === 'raw') {
                    try {
                        currentData = JSON.parse($('#rawJsonTextarea').val());
                        payloadStr = JSON.stringify(currentData);
                    } catch (err) {
                        notify('error', 'JSON 語法錯誤，無法存檔：' + err.message);
                        return;
                    }
                } else {
                    payloadStr = JSON.stringify(currentData);
                }

                if (!confirm(`確定要將修改後的內容寫回「${fileName}」嗎？（系統會自動備份原檔）`)) return;

                $.post('../funcFiles/sys_json_act.php', {
                    formAcce: 'func_json_save',
                    token: CSRF_TOKEN,
                    file_name: fileName,
                    json_content: payloadStr
                }, function(res) {
                    notify(res.msgType || 'info', res.msgStr);
                    if (res.RTN == 1) {
                        $('#fileMetaInfo').html(`檔案：<strong>${fileName}</strong> ｜ 大小：${res.size_kb} KB ｜ 最後修改：${res.updated}`);
                    }
                }, 'json');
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