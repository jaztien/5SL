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
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '安全驗證失敗（Token 無效），請重新整理頁面！']);
    exit();
}

$jsonDir = realpath(__DIR__ . '/../jsonFiles');
if ($jsonDir === false || !is_dir($jsonDir)) {
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到 jsonFiles 設定檔目錄！']);
    exit();
}

/** 嚴格驗證檔名並回傳真實路徑，防止路徑穿越攻擊 */
function _fn_resolve_safe_json_path(string $baseDir, string $fileName): ?string {
    $cleanName = basename(trim($fileName));
    if ($cleanName === '' || !preg_match('/^[a-zA-Z0-9_.-]+\.json$/i', $cleanName)) {
        return null;
    }
    $fullPath = $baseDir . DIRECTORY_SEPARATOR . $cleanName;
    if (!is_file($fullPath)) {
        return null;
    }
    $realFile = realpath($fullPath);
    if ($realFile === false || dirname($realFile) !== $baseDir) {
        return null;
    }
    return $realFile;
}

switch ($formAcce) {

    // 1. 讀取指定 JSON 檔案內容
    case 'func_json_load':
        $fileName = (string)($_POST['file_name'] ?? '');
        $realFile = _fn_resolve_safe_json_path($jsonDir, $fileName);
        if ($realFile === null) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到指定的 JSON 檔案或檔名不合法！']);
            exit();
        }

        $rawText = file_get_contents($realFile);
        $decoded = json_decode((string)$rawText, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode([
                'RTN'     => 0,
                'msgType' => 'warning',
                'msgStr'  => '該檔案原始 JSON 格式有誤（' . json_last_error_msg() . '），請於原始碼模式修正！',
                'raw'     => $rawText
            ]);
            exit();
        }

        echo json_encode([
            'RTN'       => 1,
            'msgType'   => 'success',
            'msgStr'    => '成功載入 ' . basename($realFile),
            'file_name' => basename($realFile),
            'updated'   => date('Y-m-d H:i:s', filemtime($realFile)),
            'size_kb'   => round(filesize($realFile) / 1024, 2),
            'data'      => $decoded
        ], JSON_UNESCAPED_UNICODE);
        exit();
    break;

    // 2. 驗證並寫回原 JSON 檔案（自動備份舊檔）
    case 'func_json_save':
        $fileName = (string)($_POST['file_name'] ?? '');
        $jsonStr  = (string)($_POST['json_content'] ?? '');
        $realFile = _fn_resolve_safe_json_path($jsonDir, $fileName);

        if ($realFile === null) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '目標 JSON 檔案不存在或無寫入權限！']);
            exit();
        }

        $decoded = json_decode($jsonStr, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => 'JSON 語法驗證失敗，未寫入檔案：' . json_last_error_msg()]);
            exit();
        }

        // 寫回前自動建立備份（保留最新 10 份）
        $bakDir = $jsonDir . DIRECTORY_SEPARATOR . '_bak';
        if (!is_dir($bakDir)) {
            @mkdir($bakDir, 0755, true);
        }
        if (is_dir($bakDir)) {
            $bakFile = $bakDir . DIRECTORY_SEPARATOR . basename($realFile) . '.' . date('Ymd_His') . '.bak';
            @copy($realFile, $bakFile);
            $oldBaks = glob($bakDir . DIRECTORY_SEPARATOR . basename($realFile) . '.*.bak') ?: [];
            if (count($oldBaks) > 10) {
                sort($oldBaks);
                foreach (array_slice($oldBaks, 0, count($oldBaks) - 10) as $rm) {
                    @unlink($rm);
                }
            }
        }

        $formatted = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($formatted === false || file_put_contents($realFile, $formatted . "\n", LOCK_EX) === false) {
            echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '寫入檔案失敗，請檢查伺服器檔案寫入權限！']);
            exit();
        }

        // 若系統有快取清除函式則順手清除
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($realFile, true);
        }

        echo json_encode([
            'RTN'     => 1,
            'msgType' => 'success',
            'msgStr'  => '已成功儲存並寫回 ' . basename($realFile) . '（已自動備份原檔）！',
            'updated' => date('Y-m-d H:i:s', filemtime($realFile)),
            'size_kb' => round(filesize($realFile) / 1024, 2)
        ], JSON_UNESCAPED_UNICODE);
        exit();
    break;

    default:
        echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的操作指令！']);
        exit();
    break;
}
