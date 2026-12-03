<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

header('Content-Type: application/json; charset=utf-8');

$adId = (int)($_SESSION['SESS_AD_ID'] ?? 0);
if ($adId <= 0) {
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '登入已逾時，請重新登入後台！']);
    exit();
}

$token    = $_POST['token'] ?? '';
$formAcce = trim((string)($_POST['formAcce'] ?? ''));

if (function_exists('_fn_chkToken') && !_fn_chkToken($token)) {
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '安全驗證失敗（Token 無效），請重新整理！']);
    exit();
}

$secretFile = ADMIN_PATH . 'includeFiles/secrets.inc.php';

/** 安全解析 secrets.inc.php 內的分組與 define() 常數 */
function _fn_parse_secrets_file(string $filePath): array {
    if (!is_file($filePath)) {
        return [];
    }
    $lines        = file($filePath, FILE_IGNORE_NEW_LINES) ?: [];
    $groups       = [];
    $currentGroup = 'general';
    $currentTitle = '一般機密設定';

    foreach ($lines as $line) {
        $trim = trim($line);
        // 偵測分組註解：// [groupKey] 群組顯示名稱
        if (preg_match('/^\/\/\s*\[([a-zA-Z0-9_-]+)\]\s*(.*)$/', $trim, $gm)) {
            $currentGroup = strtolower($gm[1]);
            $currentTitle = trim($gm[2]) !== '' ? trim($gm[2]) : $currentGroup;
            if (!isset($groups[$currentGroup])) {
                $groups[$currentGroup] = ['title' => $currentTitle, 'items' => []];
            }
            continue;
        }
        // 解析 define('CONST_NAME', 'value');
        if (preg_match("/^define\(\s*'([A-Z][A-Z0-9_]{1,63})'\s*,\s*'((?:\\\\'|\\\\\\\\|[^'])*)'\s*\)\s*;/", $trim, $dm)) {
            if (!isset($groups[$currentGroup])) {
                $groups[$currentGroup] = ['title' => $currentTitle, 'items' => []];
            }
            $val = stripcslashes($dm[2]);
            $groups[$currentGroup]['items'][] = [
                'name'  => $dm[1],
                'value' => $val
            ];
        }
    }
    return $groups;
}

switch ($formAcce) {
    case 'func_secrets_load':
        $groups = _fn_parse_secrets_file($secretFile);
        echo json_encode([
            'RTN'     => 1,
            'updated' => is_file($secretFile) ? date('Y-m-d H:i:s', filemtime($secretFile)) : '尚未建立',
            'groups'  => $groups
        ], JSON_UNESCAPED_UNICODE);
        exit();
    break;

    case 'func_secrets_save':
        $groups = json_decode((string)($_POST['groups_json'] ?? ''), true);
        if (!is_array($groups)) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '傳送的設定資料格式異常！']);
            exit();
        }

        // 自動備份至 includeFiles/_bak（受 .htaccess 保護）
        if (is_file($secretFile)) {
            $bakDir = dirname($secretFile) . '/_bak';
            if (!is_dir($bakDir)) @mkdir($bakDir, 0755, true);
            @copy($secretFile, $bakDir . '/secrets.inc.php.' . date('Ymd_His') . '.bak');
        }

        $out   = [];
        $out[] = "<?php";
        $out[] = "// =========================================================================";
        $out[] = "// Fifth Season Life 機密金鑰與憑證設定檔（由後台管理員視覺化維護）";
        $out[] = "// 最後更新時間：" . date('Y-m-d H:i:s') . " (Admin #{$adId})";
        $out[] = "// =========================================================================";
        $out[] = "";

        $seenNames = [];
        foreach ($groups as $gKey => $gData) {
            $safeGKey   = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$gKey) ?: 'general';
            $safeGTitle = str_replace(["\r", "\n"], '', trim((string)($gData['title'] ?? $safeGKey)));
            $items      = $gData['items'] ?? [];
            if (!is_array($items)) continue;

            $out[] = "// [{$safeGKey}] {$safeGTitle}";
            foreach ($items as $it) {
                $cName = strtoupper(trim((string)($it['name'] ?? '')));
                $cVal  = (string)($it['value'] ?? '');

                if (!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/', $cName)) {
                    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => "常數名稱「{$cName}」格式不合法（僅限大寫英文、數字與底線）！"]);
                    exit();
                }
                if (isset($seenNames[$cName])) {
                    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => "常數名稱「{$cName}」重複，請修正後再儲存！"]);
                    exit();
                }
                $seenNames[$cName] = true;

                // 使用 var_export 安全轉義字串，徹底杜絕 PHP 語法注入
                $exportedVal = var_export($cVal, true);
                $out[] = "define('{$cName}', {$exportedVal});";
            }
            $out[] = "";
        }

        if (file_put_contents($secretFile, implode("\n", $out), LOCK_EX) === false) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '寫入 secrets.inc.php 失敗，請檢查檔案權限！']);
            exit();
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($secretFile, true);
        }

        echo json_encode([
            'RTN'     => 1,
            'msgType' => 'success',
            'msgStr'  => '機密金鑰已安全寫回 secrets.inc.php（並已自動備份原檔）！',
            'updated' => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit();
    break;
}
