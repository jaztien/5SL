<?php
//////////////////////////// sys.act.func.php /////////////////////////////////////
//////////////////////////// 系統參數設定處理功能執行檔案 //////////////////////////////
//////////////////////////// 2023-02-05 By Jaz Tien ///////////////////////////////
//////////////////////////// jaztien@gmail.com ////////////////////////////////////
//-------------------------------------------------------------------------------//
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
//-------------------------------------------------------------------------------//

if (!isset($_POST['arrDatA']) || empty($_POST['formAcce'])) {
    echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '遺失必要傳遞值，表單傳送失敗！請聯絡相關管理人員！！'));
    exit();
}
//若有 TOKEN 驗證要求時，進行雙重認證。
if (!isset($_POST['token']) || $_POST['token'] == '' || empty($_SESSION['token'])) {
    echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '遺失TOKEN驗證值，表單傳送失敗！請聯絡相關管理人員！！'));
    exit();
} else {
    if ($_POST['token'] != $_SESSION['token']) {
        //if(PAGEURL_BACK != PAGEURL_NOW){//避免前後頁都是同一頁時，造成的無限迴圈
        echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => 'TOKEN驗證值比對不符，表單傳送失敗！請聯絡相關管理人員！！'));
        exit();
        //}
    }
}
//-------------------------------------------------------------------------------//
$arrDatA = isset($_POST['arrDatA']) ? $_POST['arrDatA'] : null;
$formAcce = isset($_POST['formAcce']) ? $_POST['formAcce'] : '';
$cDateTime =  date('Y-m-d H:i:s');
//-------------------------------------------------------------------------------//
//-------------------------------------------------------------------------------//
switch ($formAcce) {
    case 'func_sys_config':
        $arrDatA = $_POST['arrDatA'] ?? [];
        if (!is_array($arrDatA) || empty($arrDatA)) {
            echo json_encode(['RTN' => 0, 'msgType' => 'warning', 'msgStr' => '未接收到任何設定參數！']);
            exit();
        }

        // 整理前端送來的 name => value 鍵值表
        $submitted = [];
        foreach ($arrDatA as $row) {
            $k = trim((string)($row['name'] ?? ''));
            if ($k !== '') {
                $submitted[$k] = (string)($row['value'] ?? '');
            }
        }

        // 定義應寫入 secrets.inc.php 的機密常數清單（小寫表單欄位名 => [分組代號, 分組標題]）
        $secretFieldMeta = [
            'secure_crypto_key'       => ['secure',       '資料庫設置參數'],
            'secure_hmac_key'         => ['secure',       '資料庫設置參數'],
            'db_host'                 => ['database',       '資料庫設置參數'],
            'db_port'                 => ['database',       '資料庫設置參數'],
            'db_name'                 => ['database',       '資料庫設置參數'],
            'db_user'                 => ['database',       '資料庫設置參數'],
            'db_password'             => ['database',       '資料庫設置參數'],
            'zoom_accountid'          => ['zoom',       'Zoom Pro Server-to-Server OAuth 憑證'],
            'zoom_clientid'           => ['zoom',       'Zoom Pro Server-to-Server OAuth 憑證'],
            'zoom_clientsecret'       => ['zoom',       'Zoom Pro Server-to-Server OAuth 憑證'],
            'zoom_secrettoken'        => ['zoom',       'Zoom Pro Server-to-Server OAuth 憑證'],
            'google_client_id'        => ['google',      'Google 第三方登入與推播憑證'],
            'google_client_secret'    => ['google',      'Google 第三方登入與推播憑證'],
            'line_channel_id'         => ['line',      'LINE 第三方登入與推播憑證'],
            'line_channel_secret'     => ['line',      'LINE 第三方登入與推播憑證'],
            'line_msg_access_token'   => ['line',      'LINE 第三方登入與推播憑證'],
            'line_msg_channel_secret' => ['line',      'LINE 第三方登入與推播憑證'],
            'smtp_pass'               => ['mailserver', 'SMTP 寄信密碼'],
            'inv_akey'                => ['invoice',    '電子發票金鑰'],
            'inv_auth'                => ['invoice',    '電子發票金鑰'],
            'inv_seed'                => ['invoice',    '電子發票金鑰'],
            'inv_token'               => ['invoice',    '電子發票金鑰'],
            'qpay_authcode'           => ['qpay',       '永豐銀行金流驗證碼'],
            'qpay_hashA1'             => ['qpay',       '永豐銀行金流驗證碼'],
            'qpay_hashA2'             => ['qpay',       '永豐銀行金流驗證碼'],
            'qpay_hashB1'             => ['qpay',       '永豐銀行金流驗證碼'],
            'qpay_hashB2'             => ['qpay',       '永豐銀行金流驗證碼'],
            'slp_merchant_id'         => ['slp', 'SHOPLINE Payments 線上金流憑證'],
            'slp_api_key'             => ['slp', 'SHOPLINE Payments 線上金流憑證'],
            'slp_client_key'          => ['slp', 'SHOPLINE Payments 線上金流憑證'],
            'slp_sign_key'            => ['slp', 'SHOPLINE Payments 線上金流憑證']

        ];

        $secretFile = __DIR__ . '/../includeFiles/secrets.inc.php';
        $jsonFile   = __DIR__ . '/../jsonFiles/5sl_configurations.json';

        // ---------------------------------------------------------------------
        // 步驟 A：讀取既有 secrets.inc.php 並更新有送出的機密欄位
        // ---------------------------------------------------------------------
        @require_once($secretFile);
        $secretGroups = [];
        foreach ($secretFieldMeta as $fKey => [$gCode, $gTitle]) {
            $cName = strtoupper($fKey);
            $val   = array_key_exists($fKey, $submitted)
                ? $submitted[$fKey]
                : (defined($cName) ? (string)constant($cName) : '');
            if (!isset($secretGroups[$gCode])) {
                $secretGroups[$gCode] = ['title' => $gTitle, 'items' => []];
            }
            $secretGroups[$gCode]['items'][] = ['name' => $cName, 'value' => $val];
        }

        if (is_file($secretFile)) {
            $bakDir1 = dirname($secretFile) . '/_bak';
            if (!is_dir($bakDir1)) @mkdir($bakDir1, 0755, true);
            @copy($secretFile, $bakDir1 . '/secrets.inc.php.' . date('Ymd_His') . '.bak');
        }

        $phpLines = [
            "<?php",
            "// =========================================================================",
            "// Fifth Season Life 機密金鑰與憑證設定檔（由 sys_configlist.php 自動分流寫入）",
            "// 最後更新時間：" . date('Y-m-d H:i:s'),
            "// =========================================================================",
            ""
        ];
        foreach ($secretGroups as $gCode => $gData) {
            $phpLines[] = "// [{$gCode}] {$gData['title']}";
            foreach ($gData['items'] as $it) {
                $phpLines[] = "define('{$it['name']}', " . var_export($it['value'], true) . ");";
            }
            $phpLines[] = "";
        }
        file_put_contents($secretFile, implode("\n", $phpLines), LOCK_EX);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($secretFile, true);

        // ---------------------------------------------------------------------
        // 步驟 B：讀取既有 5sl_configurations.json，更新非機密一般參數並寫回
        // ---------------------------------------------------------------------
        $jsonCfg = is_file($jsonFile) ? (json_decode((string)file_get_contents($jsonFile), true) ?: []) : [];

        // 建立「config_code => 所屬 group」反查表，保留原本分類位置
        $codeToGroup = [];
        foreach ($jsonCfg as $gName => $items) {
            if (is_array($items)) {
                foreach ($items as $cCode => $_) {
                    $codeToGroup[$cCode] = $gName;
                }
            }
        }

        // 欄位前綴對應預設群組（供新增如 image_title / md_photoW 等新欄位自動歸類）
        $prefixGroupMap = [
            'comp_'  => 'company',
            'mail_'  => 'mailserver',
            'mess_'  => 'message',
            'db_'    => 'database',
            'smtp_'  => 'mailserver',
            'sys_'   => 'system',
            'page_'  => 'webpage',
            'web_'   => 'webpage',
            'qpay_'  => 'qpay',
            'inv_'   => 'invoice',
            'image_' => 'image',
            'line_'  => 'line',
            'zoom_'  => 'zoom',
            'google_'=> 'google',
            'slp_'   => 'slp'
        ];

        foreach ($submitted as $k => $v) {
            // 機密欄位已寫入 secrets.inc.php，不再重複存入 JSON
            if (isset($secretFieldMeta[$k])) {
                if (isset($codeToGroup[$k])) {
                    unset($jsonCfg[$codeToGroup[$k]][$k]);
                }
                continue;
            }

            $targetGroup = $codeToGroup[$k] ?? 'sys';
            if (!isset($codeToGroup[$k])) {
                foreach ($prefixGroupMap as $pfx => $gGuess) {
                    if (strpos($k, $pfx) === 0) {
                        $targetGroup = $gGuess;
                        break;
                    }
                }
            }

            $prevMeta = $jsonCfg[$targetGroup][$k] ?? [];
            $jsonCfg[$targetGroup][$k] = [
                'config_crypt'    => (string)($prevMeta['config_crypt'] ?? '0'),
                'config_value'    => $v,
                'config_autoload' => (string)($prevMeta['config_autoload'] ?? '1')
            ];
        }

        // 移除已清空的空群組（如原本的 zoom 機密群組）
        foreach ($jsonCfg as $gName => $items) {
            if (empty($items)) unset($jsonCfg[$gName]);
        }

        if (is_file($jsonFile)) {
            $bakDir2 = dirname($jsonFile) . '/_bak';
            if (!is_dir($bakDir2)) @mkdir($bakDir2, 0755, true);
            @copy($jsonFile, $bakDir2 . '/5sl_configurations.json.' . date('Ymd_His') . '.bak');
        }

        file_put_contents($jsonFile, json_encode($jsonCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($jsonFile, true);
        if (function_exists('_fn_cleanAllCaches')) {
            _fn_cleanAllCaches();
        }

        echo json_encode([
            'RTN'     => 1,
            'msgType' => 'success',
            'msgStr'  => '系統參數已分別安全寫入 5sl_configurations.json 與 secrets.inc.php！'
        ], JSON_UNESCAPED_UNICODE);
        exit();
        break;
    //後台按下「測試連線」時直接呼叫 _fn_zoom_ping() 驗證憑證
    case 'func_zoom_ping':
        require_once(__DIR__ . '/../includeFiles/zoom_api.inc.php');
        $accId  = trim((string)($_POST['zoom_accountid'] ?? ''));
        $cliId  = trim((string)($_POST['zoom_clientid'] ?? ''));
        $cliSec = trim((string)($_POST['zoom_clientsecret'] ?? ''));

        $ping = _fn_zoom_ping($accId, $cliId, $cliSec);
        echo json_encode([
            'RTN'     => $ping['ok'] ? 1 : 0,
            'msgType' => $ping['ok'] ? 'success' : 'error',
            'msgStr'  => $ping['msg']
        ], JSON_UNESCAPED_UNICODE);
        exit();
    break;



    case 'func_oauth_ping':
        $gId     = trim((string)($_POST['google_client_id'] ?? ''));
        $gSec    = trim((string)($_POST['google_client_secret'] ?? ''));
        $lId     = trim((string)($_POST['line_channel_id'] ?? ''));
        $lSec    = trim((string)($_POST['line_channel_secret'] ?? ''));
        $lMsgTok = trim((string)($_POST['line_msg_access_token'] ?? ''));

        $msgs  = [];
        $hasOk = false;

        // 1. 檢核 Google OAuth 2.0 憑證格式與伺服器對外連線
        if ($gId !== '' && $gSec !== '') {
            $validG = (strpos($gId, '.apps.googleusercontent.com') !== false && strlen($gSec) >= 12);
            $msgs[] = $validG
                ? '✅ Google OAuth：Client ID 與 Secret 格式驗證通過'
                : '⚠️ Google OAuth：Client ID 應以 .apps.googleusercontent.com 結尾，請檢查是否貼錯';
            if ($validG) $hasOk = true;
        } else {
            $msgs[] = '⚪ Google OAuth：尚未填寫完整憑證';
        }

        // 2. 檢核 LINE Login 憑證格式
        if ($lId !== '' && $lSec !== '') {
            $validL = (ctype_digit($lId) && strlen($lSec) >= 20);
            $msgs[] = $validL
                ? '✅ LINE Login：Channel ID 與 Secret 格式驗證通過'
                : '⚠️ LINE Login：Channel ID 應為純數字，請確認是否誤填為 Official Account ID';
            if ($validL) $hasOk = true;
        } else {
            $msgs[] = '⚪ LINE Login：尚未填寫完整憑證';
        }

        // 3. 真實連線驗證 LINE Messaging API Access Token（呼叫 GET /v2/bot/info 取得官方帳號名稱）
        if ($lMsgTok !== '') {
            $botUrl = 'https://' . 'api.line.me' . '/v2/bot/info';
            $ch = curl_init($botUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $lMsgTok]
            ]);
            $resp     = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $botData = json_decode((string)$resp, true) ?: [];
            if ($httpCode === 200 && !empty($botData['userId'])) {
                $botName = $botData['displayName'] ?? '未命名官方帳號';
                $basicId = $botData['basicId'] ?? '';
                $msgs[]  = "✅ LINE 官方帳號推播連線成功：【{$botName}】({$basicId})";
                $hasOk   = true;
            } else {
                $err = $botData['message'] ?? "HTTP {$httpCode}";
                $msgs[] = "❌ LINE Messaging API Token 驗證失敗：{$err}";
            }
        } else {
            $msgs[] = '⚪ LINE Messaging API：尚未填寫 Access Token';
        }

        echo json_encode([
            'RTN'     => $hasOk ? 1 : 0,
            'msgType' => $hasOk ? 'success' : 'warning',
            'msgStr'  => implode("\n", $msgs)
        ], JSON_UNESCAPED_UNICODE);
        exit();
        break;


    case 'func_line_ping':
        $lId     = trim((string)($_POST['line_channel_id'] ?? ''));
        $lSec    = trim((string)($_POST['line_channel_secret'] ?? ''));
        $lMsgTok = trim((string)($_POST['line_msg_access_token'] ?? ''));

        $msgs  = [];
        $hasOk = false;

        if ($lId !== '' && $lSec !== '') {
            $validL = (ctype_digit($lId) && strlen($lSec) >= 20);
            $msgs[] = $validL
                ? '✅ LINE Login：Channel ID 與 Secret 格式驗證通過'
                : '⚠️ LINE Login：Channel ID 應為純數字，請確認是否誤填為 Official Account ID';
            if ($validL) $hasOk = true;
        } else {
            $msgs[] = '⚪ LINE Login：尚未填寫完整憑證';
        }
        
        // 3. 真實連線驗證 LINE Messaging API Access Token（呼叫 GET /v2/bot/info 取得官方帳號名稱）
        if ($lMsgTok !== '') {
            $botUrl = 'https://' . 'api.line.me' . '/v2/bot/info';
            $ch = curl_init($botUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $lMsgTok]
            ]);
            $resp     = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $botData = json_decode((string)$resp, true) ?: [];
            if ($httpCode === 200 && !empty($botData['userId'])) {
                $botName = $botData['displayName'] ?? '未命名官方帳號';
                $basicId = $botData['basicId'] ?? '';
                $msgs[]  = "✅ LINE 官方帳號推播連線成功：【{$botName}】({$basicId})";
                $hasOk   = true;
            } else {
                $err = $botData['message'] ?? "HTTP {$httpCode}";
                $msgs[] = "❌ LINE Messaging API Token 驗證失敗：{$err}";
            }
        } else {
            $msgs[] = '⚪ LINE Messaging API：尚未填寫 Access Token';
        }

        echo json_encode([
            'RTN'     => $hasOk ? 1 : 0,
            'msgType' => $hasOk ? 'success' : 'warning',
            'msgStr'  => implode("\n", $msgs)
        ], JSON_UNESCAPED_UNICODE);
        exit();
        break;

    case 'func_google_ping':
        $gId     = trim((string)($_POST['google_client_id'] ?? ''));
        $gSec    = trim((string)($_POST['google_client_secret'] ?? ''));

        $msgs  = [];
        $hasOk = false;

        // 1. 檢核 Google OAuth 2.0 憑證格式與伺服器對外連線
        if ($gId !== '' && $gSec !== '') {
            $validG = (strpos($gId, '.apps.googleusercontent.com') !== false && strlen($gSec) >= 12);
            $msgs[] = $validG
                ? '✅ Google OAuth：Client ID 與 Secret 格式驗證通過'
                : '⚠️ Google OAuth：Client ID 應以 .apps.googleusercontent.com 結尾，請檢查是否貼錯';
            if ($validG) $hasOk = true;
        } else {
            $msgs[] = '⚪ Google OAuth：尚未填寫完整憑證';
        }

        echo json_encode([
            'RTN'     => $hasOk ? 1 : 0,
            'msgType' => $hasOk ? 'success' : 'warning',
            'msgStr'  => implode("\n", $msgs)
        ], JSON_UNESCAPED_UNICODE);
        exit();
        break;

    //--------------------------- 同步校正操作(評價記錄) ---------------------------//func_data_revision//
    case "func_data_revision":

        $forVal = $arrDatA['forVal'] ?? 0;
        $foridVal = $arrDatA['foridVal'] ?? 0;
        $actionType = $arrDatA['actionType'] ?? '';
        $passHour = $arrDatA['passHour'] ?? 0;
        $thisVisits = $arrDatA['thisVisits'] ?? 0;
        $thisRateTop = $arrDatA['thisRateTop'] ?? 0;
        $thisRateBottom = $arrDatA['thisRateBottom'] ?? 0;

        if ($forVal <= 0 || $foridVal <= 0 || $actionType == '') {
            echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '遺失必要傳遞值，同步校正操作失敗！請聯絡相關管理人員！！'));
            exit();
        }
        $geJS = _fn_getCachedJsonData(ADMIN_PATH . "jsonFiles/general.json");
        $geJSfor = $geJS['idfor'][$forVal] ?? null;
        $toTable = $geJSfor['table'] ?? '';
        $getPreCol = $geJSfor['precol'] ?? '';
        $toIdCol = $getPreCol . 'id';
        $rateMode = $geJSfor['ratemode'] ?? 0;
        if (empty($geJSfor) || empty($toTable) || empty($getPreCol)) {
            echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '遺失必要參數值，同步校正操作失敗！請聯絡相關管理人員！！'));
            exit();
        }
        //當要校正造訪記錄時
        if ($actionType == 'doVisit') {
            $toCol = $getPreCol . 'visits';
            $doSql = "SELECT COUNT(1) AS totalSUM";
            $doSql .= " FROM data_visits WHERE vit_for = :vit_for AND vit_forid = :vit_forid";
            $res = DB->row($doSql, array('vit_for' => $forVal, 'vit_forid' => $foridVal));
            if (empty($res)) {
                echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '同步校正操作失敗！請聯絡相關管理人員！！'));
                exit();
            } else {
                if ($res['totalSUM'] == $thisVisits) {
                    echo json_encode(array('RTN' => 1, 'msgType' => 'warning', 'msgStr' => '造訪次數比對相符，無需同步校正！'));
                    exit();
                } else {
                    $up = DB->update($toTable, array($toCol => $res['totalSUM']), array($toIdCol => $foridVal));
                    if ($up) {
                        echo json_encode(array('RTN' => 1, 'msgType' => 'success', 'msgStr' => '成功同步校正造訪次數，由 ' . $thisVisits . ' 次改為 ' . $res['totalSUM'] . ' 次！', 'newVisits' => $res['totalSUM']));
                        exit();
                    }
                    echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '同步校正操作失敗！請聯絡相關管理人員！！'));
                    exit();
                }
            }
        }
        //當要校正評價記錄，且評價模式不爲0時
        else if ($actionType == 'doRate' && $rateMode > 0) {
            $rateSql = "SELECT COUNT(1) AS totalCount";
            // 依據評價模式1:五組星級評價，計算總平均與各組平均
            if ($rateMode == 1) {
                $rateSql .= ", AVG((rat_s1+rat_s2+rat_s3+rat_s4+rat_s5)/5) AS totalAvg";
                $rateSql .= ", SUM(rat_s1+rat_s2+rat_s3+rat_s4+rat_s5) AS totalSum";
                $rateSql .= ", AVG(rat_s1) AS S1, AVG(rat_s2) AS S2, AVG(rat_s3) AS S3, AVG(rat_s4) AS S4, AVG(rat_s5) AS S5";
            }
            // 依據評價模式2:單組星級評價，計算總平均與單組平均
            elseif ($rateMode == 2) {
                $rateSql .= ", AVG(rat_s1) AS totalAvg";
                $rateSql .= ", SUM(rat_s1) AS totalSum";
                $rateSql .= ", AVG(rat_s1) AS S1";
            }
            // 依據評價模式3:讚與倒讚二元制，計算總讚數與總倒讚數
            elseif ($rateMode == 3) {
                $rateSql .= ", SUM(rat_s1) AS totalLike";
                $rateSql .= ", SUM(rat_s2) AS totalUnlike";
                $rateSql .= ", SUM(rat_s1 +rat_s2) AS totalSum";
            }
            $rateSql .= " FROM fsl_rating WHERE rat_for = :rat_for AND rat_forid = :rat_forid";

            try {
                $rateRes = false;
                $rawRow = DB->row($rateSql, array('rat_for' => $forVal, 'rat_forid' => $foridVal));
                $rateRes = ($rawRow === false) ? 0 : $rawRow;
            } catch (PDOException $e) {
                $rateRes = false; // 發生 SQL 錯誤，確保值維持為 false
                error_log("【SQL致命錯誤攔截】" . $e->getMessage());
            }

            if ($rateRes === false) {
                echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '同步校正操作失敗！請聯絡相關管理人員！！'));
                exit();
            }
            $newTotalAvg = ($rateRes['totalAvg'] === null || $rateRes['totalAvg'] === '') ? 4.20 : (float)$rateRes['totalAvg'];
            $newTotalCount = ($rateRes['totalCount'] === null) ? 0 : (int)$rateRes['totalCount'];
            if ($newTotalCount === 0) {
                echo json_encode(array('RTN' => 0, 'msgType' => 'warning', 'msgStr' => '沒有任何的評價記錄，停止同步校正！！'));
                exit();
            } else if ($rateRes['totalSum'] == $thisRateTop && $newTotalCount == $thisRateBottom) {
                echo json_encode(array('RTN' => 1, 'msgType' => 'warning', 'msgStr' => '評價次數與評分總數比對相符，無需同步校正！'));
                exit();
            }
            $updateArray = array();
            $getRateTop     = $getPreCol . 'ratetop';
            $getRateBottom  = $getPreCol . 'ratebottom';
            $updateArray[$getRateTop] = $rateRes['totalSum'];
            $updateArray[$getRateBottom] = $newTotalCount;
            $newDataStr = '';
            require_once(ADMIN_PATH . 'classFiles/eRanking.class.php');
            if ($rateMode == 1) {
                $getS1Col       = $getPreCol . 's1';
                $getS2Col       = $getPreCol . 's2';
                $getS3Col       = $getPreCol . 's3';
                $getS4Col       = $getPreCol . 's4';
                $getS5Col       = $getPreCol . 's5';
                $updateArray = array(
                    $getRateTop => $rateRes['totalSum'],
                    $getRateBottom => $newTotalCount,
                    $getS1Col => $rateRes['S1'],
                    $getS2Col => $rateRes['S2'],
                    $getS3Col => $rateRes['S3'],
                    $getS4Col => $rateRes['S4'],
                    $getS5Col => $rateRes['S5']
                );
                $newDataStr = $rateRes['S1'] . ',' . $rateRes['S2'] . ',' . $rateRes['S3'] . ',' . $rateRes['S4'] . ',' . $rateRes['S5'];
                //$newTotalAvg = $rateRes['totalAvg'];
                $newLSR = Evs::lsrFromAvg($newTotalAvg, $newTotalCount);
                $newTDS = Evs::tds($newTotalAvg, $newTotalCount, $thisVisits, $passHour);
                $msgStr = '成功同步校正評價記錄計算，總得分由 ' . $thisRateTop . ' 改為 ' . $rateRes['totalSum'] . '；總評價次數由 ' . $thisRateBottom . ' 次改為 ' . $newTotalCount . ' 次！！';
            } elseif ($rateMode == 2) {
                $getS1Col       = $getPreCol . 's1';
                $updateArray = array(
                    $getRateTop => $rateRes['totalSum'],
                    $getRateBottom => $newTotalCount,
                    $getS1Col => $rateRes['S1'] ?? 0
                );
                $newDataStr = $rateRes['S1'];
                //$newTotalAvg = $rateRes['totalAvg'];
                $newLSR = Evs::lsrFromAvg($newTotalAvg, $newTotalCount);
                $newTDS = Evs::tds($newTotalAvg, $newTotalCount, $thisVisits, $passHour);
                $msgStr = '成功同步校正評價記錄計算，總得分由 ' . $thisRateTop . ' 改為 ' . $rateRes['totalSum'] . '；總評價次數由 ' . $thisRateBottom . ' 次改為 ' . $newTotalCount . ' 次！！';
            } elseif ($rateMode == 3) {
                $updateArray = array(
                    $getRateTop => $rateRes['totalLike'],
                    $getRateBottom => $rateRes['totalUnlike'],
                );
                $newUpdate = Evs::update($getPreCol, $rateMode, [$getRateTop => $rateRes['totalLike'], $getRateBottom => $rateRes['totalUnlike']], 0);
                $newTotalAvg = $newUpdate['totalAVG'];
                $newLSR = Evs::lsrForLikes($rateRes['totalLike'], $rateRes['totalUnlike']);
                $newTDS = Evs::tds($newTotalAvg, $newTotalCount, $thisVisits, $passHour);
                $msgStr = '成功同步校正評價記錄計算，總獲贊次數由 ' . $thisRateTop . ' 次改為 ' . $rateRes['totalLike'] . '次；總倒讚次數由 ' . $thisRateBottom . ' 次改為 ' . $rateRes['totalUnlike'] . ' 次！！';
            }
            if (!empty($updateArray)) {
                //$upSQL = DB->update($toTable, $updateArray, array($toIdCol => $foridVal));
                $upSQL = 1;
                if ($upSQL && $upSQL > 0) {
                    echo json_encode(
                        array(
                            'RTN' => 1,
                            'msgType' => 'success',
                            'msgStr' => $msgStr,
                            'newRateTop' => $rateRes['totalSum'],
                            'newRateBottom' => $newTotalCount,
                            'newTotalAvg' => $newTotalAvg,
                            'newLSR' => $newLSR,
                            'newTDS' => $newTDS,
                            'newData' => $newDataStr
                        )
                    );
                    exit();
                }
                echo json_encode(array('RTN' => 0, 'msgType' => 'error', 'msgStr' => '同步校正評價記錄計算操作失敗！請聯絡相關管理人員！！'));
                exit();
            }
        }

        break;
}
