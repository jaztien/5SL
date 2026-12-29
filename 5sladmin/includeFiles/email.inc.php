<?php
//************************************* ***************************************//
//********************************* 電子郵件函式庫 *****************************//
//************************************* ***************************************//

/**
 * 檔案路徑：5sladmin/includeFiles/email.inc.php
 * 系統模組：人生第五季（Fifth Season Life）全站電子郵件發送、佇列排程與動態變數引擎
 *
 * 【核心架構說明】
 * 1. 基礎寄信層：
 *    - _fn_email_sending()         : 統一發信總入口（自動依人數門檻或參數分流至即時發送或資料庫佇列）
 *    - _fn_email_dispatch_now()    : PHPMailer SMTP 即時派發核心（支援連線複用 KeepAlive、CID 內嵌圖、多附件）
 *    - _fn_email_enqueue()         : 寫入非同步發送佇列（fsl_email_queue）
 *    - _fn_email_queue_worker()    : 背景 Crontab 排程消化器（支援錯誤重試與狀態鎖定）
 *
 * 2. 高階行銷 / 通知派發層（供後台工具頁、課程通知、訂單通知等模組直接調用）：
 *    - _fn_email_send_campaign()   : 整合附件自動上傳、多來源收件人去重、動態變數解析與明細報告的一站式入口
 *    - _fn_email_collect_recipients(): 收集並去重「手動輸入 / 梯次學員 / 會員等級 / 指定會員」名單
 *    - _fn_email_resolve_dynamic_vars(): 讀取 5sladmin/jsonFiles/email_vars_schema.json 按需單次查詢資料庫變數
 *    - _fn_email_handle_uploads()  : 統一處理單檔 / 多檔附件上傳
 *
 * 【依賴檔案】
 * - 5sladmin/pluginFiles/phpmailer/src/{PHPMailer,Exception,SMTP}.php
 * - 5sladmin/includeFiles/secrets.inc.php（定義 SMTP_PASS 常數）
 * - 5sladmin/jsonFiles/email_vars_schema.json（動態變數資料庫欄位對應規格檔）
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
// 確保全站加解密金鑰常數在執行任何解密（如 _fn_safe_dec_name）前已就緒
if (is_file(__DIR__ . '/secrets.inc.php')) {
    require_once __DIR__ . '/secrets.inc.php';
}
/**
 * 內部輔助：取得全域資料庫操作物件（相容 DB 常數與 $GLOBALS['DB']）
 *
 * @return object|null
 */
function _fn_email_db()
{
    try {
        if (is_object(DB)) {
            return DB;
        }
    } catch (\Throwable $e) {
        // fallback
    }
    global $DB;
    if (isset($DB) && is_object($DB)) {
        return $DB;
    }
    return $GLOBALS['DB'] ?? null;
}
/**
 * 內部輔助：自動識別傳入內容是否為 fsl_articles.arti_keycode，若是則優先載入資料庫模板
 * 查詢條件：arti_mode = 3 AND arti_status = 1（大小寫不敏感比對）
 *
 * @param string $subJect  傳入的郵件主旨
 * @param string $htmlBody 傳入的郵件內文或 arti_keycode
 * @return array           ['matched' => bool, 'subject' => string, 'body' => string]
 */
function _fn_email_resolve_template_keycode(string $subJect, string $htmlBody): array
{
    $subJect  = stripslashes($subJect);
    $htmlBody = stripslashes($htmlBody);
    while (strpos($htmlBody, '\"') !== false || strpos($htmlBody, "\\'") !== false) {
        $htmlBody = stripslashes($htmlBody);
    }

    $trimmed = trim($htmlBody);
    // 判定為潛在 arti_keycode 的條件：非空、無換行、無 HTML 標籤、長度 <= 64
    if (
        $trimmed !== ''
        && strlen($trimmed) <= 64
        && strpos($trimmed, "\n") === false
        && strip_tags($trimmed) === $trimmed
    ) {
        $dbObj = _fn_email_db();
        if ($dbObj) {
            $sql  = "SELECT arti_title, arti_body FROM fsl_articles WHERE UPPER(arti_keycode) = ? AND arti_mode = 3 AND arti_status = 1 LIMIT 1";
            $rows = $dbObj->query($sql, [strtoupper($trimmed)]);
            if (!empty($rows[0])) {
                $tplTitle = stripslashes((string)($rows[0]['arti_title'] ?? ''));
                $tplBody  = stripslashes((string)($rows[0]['arti_body'] ?? ''));
                while (strpos($tplBody, '\"') !== false || strpos($tplBody, "\\'") !== false) {
                    $tplBody = stripslashes($tplBody);
                }

                return [
                    'matched' => true,
                    'subject' => $tplTitle !== '' ? $tplTitle : $subJect,
                    'body'    => $tplBody
                ];
            }
        }
    }

    return [
        'matched' => false,
        'subject' => $subJect,
        'body'    => $htmlBody
    ];
}

/**
 * 【基礎總入口】統一電子郵件發送函式（自動分流「即時發送」與「資料庫佇列」）
 *
 * 功能特色：
 * - 模板代碼優先：若第 2 參數 $htmlBody 傳入 fsl_articles.arti_keycode（如 'WELCOME_MEMBER'），
 *   將優先從資料庫載入啟用中模板的 arti_title（主旨）與 arti_body（內文）；亦支援直接傳入完整 HTML 字串。
 * - 自動解析收件人格式，並支援「共用變數替換」與「逐人二維陣列個人化替換」。
 * - 收件人數超過 $options['queue_threshold']（預設 50 人）或指定 'async' => true 時，自動寫入 fsl_email_queue。
 * - 即時發送模式下，內文中的站內 <img> 自動轉為 CID 內嵌圖片，並自動產生純文字備援 AltBody。
 *
 * @param string $subJect     郵件主旨（若 $htmlBody 傳入 arti_keycode 則自動帶入模板主旨，可留空）
 * @param string $htmlBody    郵件 HTML 內容 或 fsl_articles.arti_keycode 模板代碼（優先比對 keycode）
 * @param array  $setTo       收件人陣列，格式：[['a@example.com', '王小明'], ['b@example.com', '李小華']] 或 ['a@example.com']
 * @param array  $setCC       副本收件人陣列（格式同 $setTo）
 * @param array  $setBCC      密件副本收件人陣列（格式同 $setTo）
 * @param array  $markerARR   佔位符陣列，例如 ['{{name}}', '{{code}}']
 * @param array  $replaceARR  替換值陣列：
 *                            - 一維陣列 ['王小明', 'VIP01']：所有收件人套用相同替換值
 *                            - 二維陣列 [['王小明', 'VIP01'], ['李小華', 'VIP02']]：逐人對應 $setTo 替換
 * @param array  $attachments 附件陣列，支援 [['path' => '/絕對路徑/a.pdf', 'name' => '顯示檔名.pdf']] 或 ['/絕對路徑/a.pdf']
 * @param array  $options     選填控制參數：
 *                            - 'return_detail'   (bool)   是否回傳詳細統計與逐筆明細陣列（預設 false 回傳布林/batch_key）
 *                            - 'async'           (bool)   是否強制寫入非同步佇列（預設 false）
 *                            - 'queue_threshold' (int)    自動轉入佇列的人數門檻（預設 50）
 *                            - 'scheduled_at'    (string) 佇列預計發送時間 'Y-m-d H:i:s'（預設當下時間）
 * @return bool|string|array  即時模式預設回傳 bool；佇列模式預設回傳 batch_key 字串；若 return_detail=true 則回傳明細陣列
 *
 * @example
 * // 範例 1：直接傳入 arti_keycode 模板代碼發送（自動帶入 arti_title 與 arti_body）
 * _fn_email_sending(
 *     '',                                     // 主旨留空，自動使用模板的 arti_title
 *     'WELCOME_MEMBER',                       // 對應 fsl_articles.arti_keycode
 *     [['student@example.com', '王小明']],
 *     [], [],
 *     ['{{member_name}}', '{{pts}}'],
 *     [['王小明', '500']]
 * );
 *
 * // 範例 2：直接傳入自訂主旨與 HTML 內文（含附件與內嵌圖片）
 * _fn_email_sending(
 *     '報名成功通知',
 *     '<p>親愛的學員您好，請查收行前手冊：</p><img src="../uploadFiles/banner.jpg">',
 *     [['student@example.com', '王小明']],
 *     [], [], [], [],
 *     [['path' => ADMIN_PATH . 'uploadFiles/guide.pdf', 'name' => '第五季行前手冊.pdf']]
 * );
 *
 * // 範例 3：大批次個人化排程群發
 * $batchKey = _fn_email_sending(
 *     '',
 *     'COURSE_REMIND',
 *     $thousandsOfMembers,
 *     [], [],
 *     ['{{member_name}}', '{{course_title}}'],
 *     $perMemberVars,
 *     [],
 *     ['async' => true, 'scheduled_at' => '2026-12-25 09:00:00']
 * );
 */
function _fn_email_sending(
    $subJect = '',
    $htmlBody = '',
    $setTo = [],
    $setCC = [],
    $setBCC = [],
    $markerARR = [],
    $replaceARR = [],
    $attachments = [],
    $options = []
) {
    $returnDetail = !empty($options['return_detail']);
    $validTo      = _fn_email_parse_recipients($setTo);

    if (empty($validTo)) {
        return $returnDetail ? [
            'ok'         => false,
            'mode'       => 'none',
            'total'      => 0,
            'sent_count' => 0,
            'fail_count' => 0,
            'sent'       => [],
            'failed'     => [],
            'msg'        => '無有效的收件人 Email 地址',
        ] : false;
    }

    // 優先比對 $htmlBody 是否為 fsl_articles.arti_keycode，並還原跳脫引號
    $resolvedTpl = _fn_email_resolve_template_keycode((string)$subJect, (string)$htmlBody);
    $subJect     = $resolvedTpl['subject'];
    $htmlBody    = $resolvedTpl['body'];

    $isPerUser = (!empty($markerARR) && !empty($replaceARR) && isset($replaceARR[0]) && is_array($replaceARR[0]));
    if (!$isPerUser && !empty($markerARR) && !empty($replaceARR)) {
        $subJect  = str_replace($markerARR, $replaceARR, $subJect);
        $htmlBody = str_replace($markerARR, $replaceARR, $htmlBody);
    }

    $threshold = (int)($options['queue_threshold'] ?? 50);
    $useQueue  = !empty($options['async']) || (count($validTo) > $threshold);

    // 通道 A：非同步資料庫佇列
    if ($useQueue) {
        $batchKey = _fn_email_enqueue(
            $subJect,
            $htmlBody,
            $validTo,
            $setCC,
            $setBCC,
            $isPerUser ? $markerARR : [],
            $isPerUser ? $replaceARR : [],
            $attachments,
            (string)($options['scheduled_at'] ?? date('Y-m-d H:i:s'))
        );

        if (!$returnDetail) {
            return $batchKey;
        }

        return [
            'ok'         => ($batchKey !== false),
            'mode'       => 'queue',
            'batch_key'  => $batchKey ?: '',
            'total'      => count($validTo),
            'sent_count' => 0,
            'fail_count' => 0,
            'sent'       => [],
            'failed'     => [],
            'msg'        => '已寫入非同步發送佇列，共 ' . count($validTo) . ' 筆待排程派發',
        ];
    }

    // 通道 B：即時發送（支援統一布林或詳細明細雙模式）
    return _fn_email_dispatch_now(
        $subJect,
        $htmlBody,
        $validTo,
        $setCC,
        $setBCC,
        $isPerUser ? $markerARR : [],
        $isPerUser ? $replaceARR : [],
        $attachments,
        $returnDetail
    );
}


/**
 * 整理收件人名單為統一結構，並過濾不合法之 Email 格式
 *
 * @param mixed $list 支援 [['a@test.com', '王小明'], 'b@test.com'] 或單一字串 'a@test.com'
 * @return array      [['email' => 'a@test.com', 'name' => '王小明'], ...]
 *
 * @example
 * $cleanList = _fn_email_parse_recipients([['user@example.com', '陳大明'], 'invalid-email']);
 */
function _fn_email_parse_recipients($list): array
{
    $result = [];
    foreach ((array)$list as $item) {
        $email = is_array($item) ? trim((string)($item[0] ?? '')) : trim((string)$item);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $result[] = [
                'email' => $email,
                'name'  => is_array($item) ? trim((string)($item[1] ?? '')) : '',
            ];
        }
    }
    return $result;
}

/**
 * 寫入非同步資料庫佇列資料表 (fsl_email_queue)
 *
 * @param string $subJect     郵件主旨
 * @param string $htmlBody    郵件 HTML 內容
 * @param array  $validTo     已驗證之收件人清單 [['email' => ..., 'name' => ...], ...]
 * @param mixed  $setCC       副本名單
 * @param mixed  $setBCC      密件副本名單
 * @param array  $markerARR   個人化佔位符陣列
 * @param array  $replaceARR  個人化二維替換值陣列
 * @param array  $attachments 附件清單（自動轉為 realpath 確保 CLI 排程找得到實體檔案）
 * @param string $scheduledAt 預計發送時間（'Y-m-d H:i:s'）
 * @return string|false       成功回傳批次識別碼 batch_key（如 'eq_a1b2c3...'），失敗回傳 false
 *
 * @example
 * $batchKey = _fn_email_enqueue('開課提醒', '<p>明日準時上課</p>', [['a@test.com', '王小明']], [], [], [], [], [], '2026-12-25 08:30:00');
 */
function _fn_email_enqueue(
    string $subJect,
    string $htmlBody,
    array $validTo,
    $setCC = [],
    $setBCC = [],
    array $markerARR = [],
    array $replaceARR = [],
    array $attachments = [],
    string $scheduledAt = ''
) {
    $dbObj = _fn_email_db();
    if (!$dbObj || empty($validTo)) {
        return false;
    }

    $batchKey  = 'eq_' . bin2hex(random_bytes(12));
    $isPerUser = (!empty($markerARR) && !empty($replaceARR));
    $ccJson    = !empty($setCC) ? json_encode($setCC, JSON_UNESCAPED_UNICODE) : null;
    $bccJson   = !empty($setBCC) ? json_encode($setBCC, JSON_UNESCAPED_UNICODE) : null;
    $schedTime = ($scheduledAt !== '') ? $scheduledAt : date('Y-m-d H:i:s');

    // 正規化附件路徑再存入佇列，確保背景 CLI 執行時找得到實體檔案
    $normAtt = [];
    foreach ($attachments as $att) {
        $p    = is_array($att) ? (string)($att['path'] ?? '') : (string)$att;
        $n    = is_array($att) ? (string)($att['name'] ?? '') : '';
        $real = ($p !== '') ? realpath($p) : false;
        if ($real && is_file($real)) {
            $normAtt[] = ['path' => $real, 'name' => ($n !== '' ? $n : basename($real))];
        }
    }
    $attJson = !empty($normAtt) ? json_encode($normAtt, JSON_UNESCAPED_UNICODE) : null;

    // 非個人化內容先做一次 HTML 正規化，減輕排程重覆解析負擔
    $baseHtml = $isPerUser ? $htmlBody : _fn_email_normalize_html_only($htmlBody);

    foreach ($validTo as $idx => $rec) {
        $curSubj = $subJect;
        $curBody = $baseHtml;
        if ($isPerUser) {
            $rowRep  = $replaceARR[$idx] ?? [];
            $curSubj = str_replace($markerARR, $rowRep, $subJect);
            $curBody = _fn_email_normalize_html_only(str_replace($markerARR, $rowRep, $htmlBody));
        }

        $dbObj->insert('fsl_email_queue', [
            'eq_batch_key'        => $batchKey,
            'eq_to_email'         => $rec['email'],
            'eq_to_name'          => $rec['name'],
            'eq_cc_json'          => $ccJson,
            'eq_bcc_json'         => $bccJson,
            'eq_subject'          => $curSubj,
            'eq_body'             => $curBody,
            'eq_attachments_json' => $attJson,
            'eq_status'           => 0,
            'eq_scheduled_at'     => $schedTime,
        ]);
    }

    return $batchKey;
}

/**
 * PHPMailer SMTP 即時發送核心
 *
 * @param string $subJect      郵件主旨
 * @param string $htmlBody     郵件 HTML 內文
 * @param array  $validTo      已驗證之收件人清單 [['email' => ..., 'name' => ...], ...]
 * @param mixed  $setCC        副本名單
 * @param mixed  $setBCC       密件副本名單
 * @param array  $markerARR    個人化佔位符陣列
 * @param array  $replaceARR   個人化二維替換值陣列
 * @param array  $attachments  附件路徑陣列
 * @param bool   $returnDetail 是否回傳詳細陣列報告（預設 false 回傳全數成功布林值）
 * @return bool|array
 *
 * @example
 * $detail = _fn_email_dispatch_now('測試主旨', '<p>內容</p>', [['email' => 'a@test.com', 'name' => '王小明']], [], [], [], [], [], true);
 */
function _fn_email_dispatch_now(
    string $subJect,
    string $htmlBody,
    array $validTo,
    $setCC = [],
    $setBCC = [],
    array $markerARR = [],
    array $replaceARR = [],
    array $attachments = [],
    bool $returnDetail = false
) {
    $phpMailerPath = __DIR__ . '/../pluginFiles/phpmailer/src/PHPMailer.php';
    if (!is_file($phpMailerPath)) {
        $errMsg = '找不到 PHPMailer 套件：' . $phpMailerPath;
        error_log('[Mail Error] ' . $errMsg);
        return $returnDetail ? [
            'ok'         => false,
            'mode'       => 'now',
            'total'      => count($validTo),
            'sent_count' => 0,
            'fail_count' => count($validTo),
            'sent'       => [],
            'failed'     => array_map(fn($r) => ['email' => $r['email'], 'name' => $r['name'], 'error' => $errMsg], $validTo),
            'msg'        => $errMsg,
        ] : false;
    }

    require_once __DIR__ . '/../pluginFiles/phpmailer/src/Exception.php';
    require_once $phpMailerPath;
    require_once __DIR__ . '/../pluginFiles/phpmailer/src/SMTP.php';
    require_once __DIR__ . '/secrets.inc.php';

    $setFrom      = (string)get_config_value('mail_fromadd', 'value', 'light@5seasonlife.com');
    $setFromTitle = (string)get_config_value('mail_fromtitle', 'value', '人生第五季生命藝術工作室');
    $smtpHost     = trim((string)get_config_value('smtp_host', 'value', ''));
    $smtpTLSport  = (int)get_config_value('smtp_tlsport', 'value', 587);
    $smtpSSLport  = (int)get_config_value('smtp_sslport', 'value', 465);
    $smtpAccount  = trim((string)get_config_value('smtp_accuont', 'value', ''));
    $smtpPass     = defined('SMTP_PASS') ? SMTP_PASS : '';
    $smtpSmode    = strtolower(trim((string)get_config_value('smtp_smode', 'value', 'tls')));

    $isPerUser = (!empty($markerARR) && !empty($replaceARR));
    $cidMap    = [];
    $htmlBody  = _fn_email_normalize_and_extract_cid($htmlBody, $cidMap);

    $mail     = new PHPMailer(true);
    $sentList = [];
    $failList = [];

    try {
        $mail->CharSet  = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->setFrom($setFrom, $setFromTitle);
        $mail->addReplyTo($setFrom, $setFromTitle);
        $mail->isHTML(true);

        if ($smtpHost !== '') {
            $mail->isSMTP();
            $mail->Host          = $smtpHost;
            $mail->SMTPKeepAlive = (count($validTo) > 1);
            $mail->Timeout       = 15;

            if ($smtpAccount !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $smtpAccount;
                $mail->Password = $smtpPass;
            }

            if ($smtpSmode === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = $smtpSSLport ?: 465;
            } elseif ($smtpSmode === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $smtpTLSport ?: 587;
            } else {
                $mail->Port = $smtpTLSport ?: 587;
            }
        }

        foreach ($cidMap as $cidKey => $imgInfo) {
            $mail->addEmbeddedImage($imgInfo['path'], $cidKey, $imgInfo['name']);
        }

        foreach ($attachments as $att) {
            $p = is_array($att) ? (string)($att['path'] ?? '') : (string)$att;
            $n = is_array($att) ? (string)($att['name'] ?? '') : '';
            if ($p !== '' && is_file($p) && is_readable($p)) {
                $mail->addAttachment($p, $n !== '' ? $n : basename($p));
            }
        }

        foreach (_fn_email_parse_recipients($setCC) as $cc) {
            $mail->addCC($cc['email'], $cc['name']);
        }
        foreach (_fn_email_parse_recipients($setBCC) as $bcc) {
            $mail->addBCC($bcc['email'], $bcc['name']);
        }

        if (!$isPerUser) {
            $mail->Subject = $subJect;
            $mail->Body    = $htmlBody;
            $mail->AltBody = _fn_email_html_to_alttext($htmlBody);
        }

        foreach ($validTo as $idx => $rec) {
            try {
                $mail->clearAddresses();
                $mail->addAddress($rec['email'], $rec['name']);

                if ($isPerUser) {
                    $rowRep        = $replaceARR[$idx] ?? [];
                    $curBody       = str_replace($markerARR, $rowRep, $htmlBody);
                    $mail->Subject = str_replace($markerARR, $rowRep, $subJect);
                    $mail->Body    = $curBody;
                    $mail->AltBody = _fn_email_html_to_alttext($curBody);
                }

                $mail->send();
                $sentList[] = [
                    'email' => $rec['email'],
                    'name'  => $rec['name'],
                ];
            } catch (Exception $e) {
                $errDetail  = $mail->ErrorInfo ?: $e->getMessage();
                $failList[] = [
                    'email' => $rec['email'],
                    'name'  => $rec['name'],
                    'error' => $errDetail,
                ];
                error_log("[Mail Send Fail] To: {$rec['email']} | {$errDetail}");
            }
        }

        if ($mail->SMTPKeepAlive) {
            $mail->smtpClose();
        }
    } catch (Exception $e) {
        $initErr = $mail->ErrorInfo ?: $e->getMessage();
        error_log('[Mail Init Error] ' . $initErr);
        $sentEmails = array_column($sentList, 'email');
        foreach ($validTo as $rec) {
            if (!in_array($rec['email'], $sentEmails, true)) {
                $failList[] = [
                    'email' => $rec['email'],
                    'name'  => $rec['name'],
                    'error' => $initErr,
                ];
            }
        }
    }

    $allSent = (empty($failList) && !empty($sentList));

    if (!$returnDetail) {
        return $allSent;
    }

    return [
        'ok'         => $allSent,
        'mode'       => 'now',
        'total'      => count($validTo),
        'sent_count' => count($sentList),
        'fail_count' => count($failList),
        'sent'       => $sentList,
        'failed'     => $failList,
        'msg'        => sprintf('共 %d 筆，成功 %d 筆，失敗 %d 筆', count($validTo), count($sentList), count($failList)),
    ];
}

/**
 * 背景排程佇列消化器（供 Crontab 每分鐘排程腳本呼叫）
 *
 * 狀態碼定義 (eq_status)：0=待發送, 1=發送中鎖定, 2=發送成功, 9=達重試上限永久失敗
 *
 * @param int $batchSize 單次執行最大處理封數（預設 100）
 * @param int $maxRetry  單封失敗最大重試次數（預設 3 次，每次間隔 5 分鐘）
 * @return array         ['processed' => int, 'sent' => int, 'failed' => int]
 *
 * @example
 * // 在 cron_email_dispatch.php 中呼叫：
 * $stats = _fn_email_queue_worker(100, 3);
 */
function _fn_email_queue_worker(int $batchSize = 100, int $maxRetry = 3): array
{
    $dbObj = _fn_email_db();
    if (!$dbObj) {
        return ['processed' => 0, 'sent' => 0, 'failed' => 0];
    }

    $now  = date('Y-m-d H:i:s');
    $rows = $dbObj->query(
        "SELECT * FROM fsl_email_queue WHERE eq_status = 0 AND eq_scheduled_at <= ? ORDER BY eq_id ASC LIMIT {$batchSize}",
        [$now]
    );
    if (!is_array($rows) || empty($rows)) {
        return ['processed' => 0, 'sent' => 0, 'failed' => 0];
    }

    // 先行鎖定狀態為 1（發送中），防止多支排程重複抓取
    $ids = array_map(fn($r) => (int)$r['eq_id'], $rows);
    $dbObj->query("UPDATE fsl_email_queue SET eq_status = 1 WHERE eq_id IN (" . implode(',', $ids) . ")");

    $sentCnt = 0;
    $failCnt = 0;

    foreach ($rows as $row) {
        $eqId = (int)$row['eq_id'];
        $cc   = !empty($row['eq_cc_json']) ? json_decode($row['eq_cc_json'], true) : [];
        $bcc  = !empty($row['eq_bcc_json']) ? json_decode($row['eq_bcc_json'], true) : [];
        $atts = !empty($row['eq_attachments_json']) ? json_decode($row['eq_attachments_json'], true) : [];

        $ok = _fn_email_dispatch_now(
            (string)$row['eq_subject'],
            (string)$row['eq_body'],
            [['email' => $row['eq_to_email'], 'name' => $row['eq_to_name']]],
            is_array($cc) ? $cc : [],
            is_array($bcc) ? $bcc : [],
            [],
            [],
            is_array($atts) ? $atts : []
        );

        if ($ok) {
            $sentCnt++;
            $dbObj->query(
                "UPDATE fsl_email_queue SET eq_status = 2, eq_sent_at = ?, eq_error_msg = NULL WHERE eq_id = ?",
                [date('Y-m-d H:i:s'), $eqId]
            );
        } else {
            $failCnt++;
            $nextRetry = (int)$row['eq_retry_cnt'] + 1;
            if ($nextRetry >= $maxRetry) {
                $dbObj->query(
                    "UPDATE fsl_email_queue SET eq_status = 9, eq_retry_cnt = ?, eq_error_msg = ? WHERE eq_id = ?",
                    [$nextRetry, '發送失敗已達重試上限', $eqId]
                );
            } else {
                $retryAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
                $dbObj->query(
                    "UPDATE fsl_email_queue SET eq_status = 0, eq_retry_cnt = ?, eq_scheduled_at = ?, eq_error_msg = ? WHERE eq_id = ?",
                    [$nextRetry, $retryAt, '發送失敗，預計 5 分鐘後重試', $eqId]
                );
            }
        }
    }

    return ['processed' => count($rows), 'sent' => $sentCnt, 'failed' => $failCnt];
}

/**
 * 輔助函式：僅正規化 HTML 標籤結構（寫入佇列前使用，保留圖片路徑給實際發送時轉 CID）
 *
 * @param string $html 原始 HTML 內文
 * @return string      正規化且還原佔位符大括號後的 HTML
 */
function _fn_email_normalize_html_only(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    while (strpos($html, '\"') !== false || strpos($html, "\\'") !== false) {
        $html = stripslashes($html);
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->loadHTML(
        '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $html . '</body></html>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();

    $body = $dom->getElementsByTagName('body')->item(0);
    $out  = '';
    if ($body) {
        foreach ($body->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
    }
    $out = $out !== '' ? $out : $html;
    return str_replace(['%7B%7B', '%7D%7D'], ['{{', '}}'], $out);
}

/**
 * 輔助函式：正規化 HTML 標籤結構，並自動將站內/本機 <img> 轉換為 cid: 內嵌圖片
 *
 * @param string $html    原始 HTML 內文
 * @param array  &$cidMap 輸出參數，收集需夾帶的內嵌圖檔清單 ['cidKey' => ['path' => ..., 'name' => ...]]
 * @return string         包裝完整 HTML5 文件骨架後的信件內容
 */
function _fn_email_normalize_and_extract_cid(string $html, array &$cidMap): string
{
    if (trim($html) === '') {
        return '';
    }

    $docRoot   = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2)), '/');
    $siteHost  = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $pathToCid = [];

    while (strpos($html, '\"') !== false || strpos($html, "\\'") !== false) {
        $html = stripslashes($html);
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
        . $html
        . '</body></html>';
    $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $imgs = $dom->getElementsByTagName('img');
    foreach ($imgs as $img) {
        $src = trim($img->getAttribute('src'));
        if ($src === '' || stripos($src, 'cid:') === 0 || stripos($src, 'data:') === 0) {
            continue;
        }

        $localPath = null;
        $parsed    = parse_url($src);
        $urlPath   = rawurldecode($parsed['path'] ?? '');

        if (empty($parsed['scheme']) && empty($parsed['host'])) {
            $cleanRel   = preg_replace('#^(\.\./)+#', '', ltrim($urlPath, '/'));
            $candidates = [
                $docRoot . '/' . $cleanRel,
                dirname(__DIR__) . '/' . $cleanRel,
                dirname(__DIR__, 2) . '/' . $cleanRel,
            ];
            foreach ($candidates as $cand) {
                $real = realpath($cand);
                if ($real && is_file($real)) {
                    $localPath = $real;
                    break;
                }
            }
        } elseif ($siteHost !== '' && isset($parsed['host']) && strtolower($parsed['host']) === $siteHost) {
            $real = realpath($docRoot . '/' . ltrim($urlPath, '/'));
            if ($real && is_file($real)) {
                $localPath = $real;
            }
        }

        if ($localPath !== null) {
            if (!isset($pathToCid[$localPath])) {
                $cidKey                = 'img_' . substr(md5($localPath), 0, 12);
                $pathToCid[$localPath] = $cidKey;
                $cidMap[$cidKey]       = [
                    'path' => $localPath,
                    'name' => basename($localPath),
                ];
            }
            $img->setAttribute('src', 'cid:' . $pathToCid[$localPath]);
        }

        if (!$img->hasAttribute('alt')) {
            $img->setAttribute('alt', '');
        }
        $style = trim($img->getAttribute('style'));
        if (stripos($style, 'max-width') === false) {
            $img->setAttribute('style', rtrim($style, '; ') . ($style !== '' ? '; ' : '') . 'max-width:100%; height:auto; border:0;');
        }
    }

    $bodyNode       = $dom->getElementsByTagName('body')->item(0);
    $normalizedBody = '';
    if ($bodyNode) {
        foreach ($bodyNode->childNodes as $child) {
            $normalizedBody .= $dom->saveHTML($child);
        }
    } else {
        $normalizedBody = $html;
    }

    $normalizedBody = str_replace(['%7B%7B', '%7D%7D'], ['{{', '}}'], $normalizedBody);

    return '<!DOCTYPE html><html lang="zh-Hant-TW"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"></head>'
        . '<body style="margin:0; padding:0;">' . $normalizedBody . '</body></html>';
}

/**
 * 輔助函式：將 HTML 信件轉換為乾淨的純文字備援內容（AltBody）
 *
 * @param string $html HTML 內文
 * @return string      純文字版本內文
 */
function _fn_email_html_to_alttext(string $html): string
{
    $text = preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', "\n", $html);
    $text = strip_tags((string)$text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", $text));
}
/**
 * 輔助函式：將純文字或簡單 HTML 段落包裝進「人生第五季」全站統一品牌信件外框
 * 具備智慧防重複機制：若內容已包含完整 HTML 結構（如來自 fsl_articles 的完整設計模板），則原樣保留不重複包裝。
 *
 * @param string $content 原始純文字或簡單 HTML 段落（如 <p>...</p>）
 * @param string $title   信件主標題（選填，顯示於內文頂部強調區塊）
 * @param array  $options 選填參數：
 *                        - 'cta_text' (string) 行動呼籲按鈕文字（例如 '前往會員中心'）
 *                        - 'cta_url'  (string) 行動呼籲按鈕連結（例如 'https://5seasonlife.com'）
 *                        - 'force'    (bool)   是否強制套用外框（預設 false）
 * @return string         包含品牌頁首 Logo、質感卡片內文與聯絡頁尾的完整信件 HTML
 *
 * @example
 * $html = _fn_email_wrap_brand_layout(
 *     '<p>親愛的王小明您好，您的任務獎勵已發放！</p>',
 *     '【任務達成通知】完成新手引導',
 *     ['cta_text' => '立即前往會員中心', 'cta_url' => 'https://5seasonlife.com']
 * );
 */
/**
 * 輔助函式：將純文字或簡單 HTML 段落包裝進「人生第五季」全站統一品牌信件外框（紫韻主題色系）
 * 具備智慧防重複機制：若內容已包含完整 HTML 結構（如來自 fsl_articles 的完整設計模板），則原樣保留不重複包裝。
 *
 * @param string $content 原始純文字或簡單 HTML 段落（如 <p>...</p>）
 * @param string $title   信件主標題（選填，顯示於內文頂部強調區塊）
 * @param array  $options 選填參數：
 *                        - 'cta_text' (string) 行動呼籲按鈕文字（例如 '前往會員中心'）
 *                        - 'cta_url'  (string) 行動呼籲按鈕連結（例如 'https://5seasonlife.com'）
 *                        - 'force'    (bool)   是否強制套用外框（預設 false）
 * @return string         包含品牌頁首 Logo、質感卡片內文與聯絡頁尾的完整信件 HTML
 */
function _fn_email_wrap_brand_layout(string $content, string $title = '', array $options = []): string
{
    $trimmed = trim($content);
    if ($trimmed === '') {
        return '';
    }

    // 1. 智慧防重複包裝：若內容已是完整 HTML 文件，或已包含自訂外層容器，直接回傳不重複包覆
    $forceWrap = !empty($options['force']);
    if (!$forceWrap && (
        stripos($trimmed, '<!DOCTYPE') !== false
        || stripos($trimmed, '<html') !== false
        || stripos($trimmed, '<table') !== false
        || stripos($trimmed, 'max-width:') !== false
    )) {
        return $trimmed;
    }

    // 2. 若傳入為純文字（無任何 HTML 標籤），自動跳脫特殊字元並將換行轉為 <p> / <br>
    if (strip_tags($trimmed) === $trimmed) {
        $escaped  = htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
        //$bodyHtml = '<p style="margin:0 0 16px 0;">' . nl2br($escaped) . '</p>';
        $bodyHtml = '<p style="margin:0 0 16px 0;">' . nl2br($escaped) . '</p>';
    } else {
        $bodyHtml = $trimmed;
    }

    // 3. 讀取系統設定或套用「人生第五季」品牌預設資訊
    $brandGroup = function_exists('get_config_value') ? get_config_value('', 'group_values') : array();
    $brandName  = $brandGroup['comp_fullname'] ?? '人生第五季生命藝術工作室';
    $siteUrl    = $brandGroup['comp_url'] ?? 'https://www.5seasonlife.com'; // 'https://5seasonlife.com';
    //$logoUrl    = '../../imageFiles/logoSRGB.png';
    $logoUrl    = '../../imageFiles/5slLOGO_B_100x100.png';
    $contactTel = $brandGroup['comp_tel'] ?? ''; // '0932-323-507';
    $address    = $brandGroup['comp_address'] ?? ''; // '新北市淡水區新市一路一段266-9號2F';
    $year       = date('Y');

    // 4. 選填：標題區塊（深色 #5d079e + 中深色 #d6bcfa 底線）與行動呼籲按鈕 (CTA)
    $titleBlock = '';
    if (trim($title) !== '') {
        $safeTitle  = htmlspecialchars(trim($title), ENT_QUOTES, 'UTF-8');
        //$titleBlock = '<h2 style="margin:0 0 18px 0; padding-top:12px; padding-bottom:12px; border-bottom:2px solid #d6bcfa; font-size:19px; font-weight:bold; color:#5d079e; line-height:1.4;">'. $safeTitle. '</h2>';
        $titleBlock = '<h2 style="margin:0 0 18px 0; padding-top:12px; padding-bottom:12px; border-bottom:1px solid #dee2e6; font-size:19px; font-weight:bold; color:#212529; line-height:1.2;">'. $safeTitle. '</h2>';
    }

    $ctaBlock = '';
    $ctaText  = trim((string)($options['cta_text'] ?? ''));
    $ctaUrl   = trim((string)($options['cta_url'] ?? ''));
    if ($ctaText !== '' && $ctaUrl !== '') {
        if (!preg_match('#^https?://#i', $ctaUrl)) {
            $ctaUrl = 'https://' . ltrim($ctaUrl, '/');
        }
        $safeCtaText = htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8');
        $safeCtaUrl  = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
        //$ctaBlock    = '<div style="margin:48px 0 10px 0; text-align:center;">'. '<a href="' . $safeCtaUrl . '" target="_blank" style="display:inline-block; background-color:#5d079e; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; font-weight:bold; letter-spacing:0.8px; border:1px solid #48057c; box-shadow:0 3px 8px rgba(93,7,158,0.22);">'. $safeCtaText. '</a></div>';
        $ctaBlock    = '<div style="margin:48px 0 10px 0; text-align:center;"><a href="' . $safeCtaUrl . '" target="_blank" style="display:inline-block; background-color:#212529; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; font-weight:bold; letter-spacing:0.8px; border:1px solid #6c757d; box-shadow:0 3px 8px #212529;">'. $safeCtaText. '</a></div>';
    }

    // 5. 組合響應式 Table 品牌信件外框（主色系：#fff2fd 淺底 / #d6bcfa 中深 / #5d079e 深紫）

    return <<<HTML
        <div style="background-color:#dee2e6; padding:30px 12px; font-family:'PingFang TC','Microsoft JhengHei',sans-serif; color:#212529;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; margin:0 auto; background-color:#ffffff;">
                <tr>
                    <td style="padding:8px 32px 8px 32px; font-size:15px; line-height:1.65; background-color:#ffffff;">
                        {$titleBlock}
                        {$bodyHtml}
                        {$ctaBlock}
                        <div style="margin-top:12px; font-size:11px; text-align:center; color:#6c757d;">此信件為系統自動發送，請勿直接回覆。</div>
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#ffffff; font-size:12px; font-weight:200; color:#212529; padding:24px 28px 28px 28px; font-family: 'Montserrat', 'Noto Sans TC', sans-serif;">
                        <div style="text-align:right; border-bottom:1px solid #dee2e6; padding:12px 0 12px 0;">
                            <a href="{$siteUrl}" target="_blank" style="text-decoration:none; cursor:pointer;">
                                <img src="{$logoUrl}" alt="{$brandName}" title="{$brandName}" style="max-height:36px; width:auto; border:0; vertical-align:text-bottom; margin-right:8px;">
                            </a>
                            <span style="font-weight:bold;font-size:1.2em;">F</span>ifth
                            <span style="font-weight:bold;font-size:1.2em;">S</span>eason
                            <span style="font-weight:bold;font-size:1.2em;">L</span>ife
                            人生第五季管理團隊
                        </div>
                    </td>
                </tr>
            </table>
        </div>
    HTML;

/*    
    return <<<HTML
        <div style="background-color:#fffafe; padding:30px 12px; font-family:'PingFang TC','Microsoft JhengHei',sans-serif; color:#333333;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; margin:0 auto; background-color:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #d6bcfa; box-shadow:0 4px 16px rgba(93,7,158,0.08);">
                <!-- 品牌頁首 Logo -->
                <tr>
                    <td style="background-color:#fff2fd; padding:24px 28px 20px 28px; text-align:center; border-bottom:3px solid #d6bcfa;">
                        <a href="{$siteUrl}" target="_blank" style="text-decoration:none; display:inline-block;">
                            <img src="{$logoUrl}" alt="{$brandName}" style="max-height:56px; width:auto; border:0; vertical-align:middle;">
                        </a>
                        <div style="margin-top:8px; font-size:12px; font-weight:200; font-family: 'Montserrat', 'Noto Sans TC', sans-serif; color:#5d079e; letter-spacing:2px;"><span style="font-weight:bold;font-size:1.2em;">F</span>ifth <span style="font-weight:bold;font-size:1.2em;">S</span>eason <span style="font-weight:bold;font-size:1.2em;">L</span>ife</div>
                    </td>
                </tr>
                <!-- 信件主內容區 -->
                <tr>
                    <td style="padding:8px 32px 8px 32px; font-size:15px; line-height:1.85; color:#333333; background-color:#ffffff;">
                        {$titleBlock}
                        {$bodyHtml}
                        {$ctaBlock}
                        <div style="margin-top:28px; font-size:11px; text-align:center; color:#866d99;">此信件為系統自動發送，請勿直接回覆。</div>
                    </td>
                </tr>
                <!-- 品牌頁尾聯絡資訊 -->
                <tr>
                    <td style="background-color:#fff2fd; padding:22px 28px; text-align:center; font-size:12px; line-height:1.75; color:#5e4970; border-top:2px solid #d6bcfa;">
                        <div style="font-weight:bold; font-size:13px; color:#5d079e; margin-bottom:4px;">{$brandName}</div>
                        <!-- <div>服務據點：{$address} ｜ 聯絡電話：{$contactTel}</div>  -->
                        <div><a href="{$siteUrl}" target="_blank" style="color:#5d079e; font-weight:bold; text-decoration:underline;">{$siteUrl}</a></div>
                        <div style="margin-top:8px; font-size:11px; color:#866d99;">Copyright &copy; {$year} Fifth Season Life All Rights Reserved.</div>
                    </td>
                </tr>
            </table>
        </div>
    HTML;
*/


}


// =========================================================================
// 全站共用進階郵件行銷 / 通知派發函式庫
// =========================================================================

/**
 * 讀取郵件動態變數 JSON 規格設定檔（位於 5sladmin/jsonFiles/email_vars_schema.json）
 * 優先透過全站雙層快取函式 _fn_getCachedJsonData() 讀取，檔案變更時自動熱更新。
 *
 * @return array 變數規格結構陣列
 *
 * @example
 * $schema = _fn_email_get_var_schema();
 */
function _fn_email_get_var_schema(): array
{
    $jsonPath = __DIR__ . '/../jsonFiles/email_vars_schema.json';
    if (function_exists('_fn_getCachedJsonData')) {
        $data = _fn_getCachedJsonData($jsonPath);
        return is_array($data) ? $data : [];
    }

    if (!is_file($jsonPath)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($jsonPath), true);
    return is_array($data) ? $data : [];
}

/**
 * 多來源收件人收集、個資解密與去重合併
 * 支援同時傳入：手動輸入字串/陣列、課程梯次學員、會員等級群組、指定個別會員 ID。
 *
 * @param array $criteria 篩選條件陣列：
 *                        - 'manual_emails'   (string|array) 手動輸入信箱（逗號/換行分隔，支援 "姓名 <email>"）
 *                        - 'enrollee_mb_ids' (int[])        梯次勾選的學員 mb_id 陣列
 *                        - 'sess_id'         (int)          梯次 ID（用於來源標籤標示）
 *                        - 'filter_levels'   (int[])        等級群組陣列（0全部 / 1一般 / 2進階 / 3黃金 / 4黑鑽）
 *                        - 'filter_members'  (int[])        指定個別會員 mb_id 陣列
 * @return array          ['valid' => [lowercase_email => rcptInfo], 'invalid' => [errorRow, ...]]
 *
 * @example
 * $res = _fn_email_collect_recipients([
 *     'manual_emails'  => "test@example.com\n王小明 <ming@example.com>",
 *     'filter_levels'  => [3, 4],
 *     'filter_members' => [102, 105]
 * ]);
 */
function _fn_email_collect_recipients(array $criteria): array
{
    $dbObj = _fn_email_db();
    if (!$dbObj) {
        return ['valid' => [], 'invalid' => []];
    }

    $recipientMap = [];
    $invalidList  = [];
    $levelLabels  = [0 => '全部會員', 1 => '一般會員', 2 => '進階會員', 3 => '黃金VIP', 4 => '黑鑽VIP'];

    $addRecipient = function ($email, $name, $source, $mbId = 0, $levelName = '貴賓') use (&$recipientMap, &$invalidList) {
        $email = trim((string)$email);
        if ($email === '') {
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $invalidList[] = [
                'email'  => $email,
                'name'   => $name ?: '未知名稱',
                'source' => $source,
                'status' => 0,
                'msg'    => 'Email 格式不合法'
            ];
            return;
        }

        $key = strtolower($email);
        if (!isset($recipientMap[$key])) {
            $recipientMap[$key] = [
                'email'      => $email,
                'name'       => trim((string)$name) !== '' ? trim((string)$name) : '貴賓',
                'source'     => $source,
                'mb_id'      => (int)$mbId,
                'level_name' => $levelName
            ];
        } else {
            if ($recipientMap[$key]['name'] === '貴賓' && trim((string)$name) !== '') {
                $recipientMap[$key]['name'] = trim((string)$name);
            }
            if ($recipientMap[$key]['mb_id'] === 0 && (int)$mbId > 0) {
                $recipientMap[$key]['mb_id']      = (int)$mbId;
                $recipientMap[$key]['level_name'] = $levelName;
            }
            if (strpos($recipientMap[$key]['source'], $source) === false) {
                $recipientMap[$key]['source'] .= ' / ' . $source;
            }
        }
    };

    // (A) 手動輸入收件人
    $manualRaw = $criteria['manual_emails'] ?? '';
    $items     = is_array($manualRaw)
        ? $manualRaw
        : (trim((string)$manualRaw) !== '' ? preg_split('/[\r\n,;]+/', (string)$manualRaw) : []);

    foreach ($items as $item) {
        $item = trim((string)$item);
        if ($item === '') continue;
        if (preg_match('/^(.*?)<([^>]+)>$/', $item, $m)) {
            $addRecipient($m[2], trim($m[1], " \"'"), '手動輸入', 0, '貴賓');
        } else {
            $addRecipient($item, '貴賓', '手動輸入', 0, '貴賓');
        }
    }

    // (B) 課程梯次勾選學員
    $enrolleeIds = array_values(array_filter(array_map('intval', (array)($criteria['enrollee_mb_ids'] ?? []))));
    $sessId      = (int)($criteria['sess_id'] ?? 0);
    if (!empty($enrolleeIds)) {
        $ph     = implode(',', array_fill(0, count($enrolleeIds), '?'));
        $mbRows = $dbObj->query("SELECT mb_id, mb_name, mb_email, mb_level FROM fsl_members WHERE mb_id IN ($ph) AND mb_status <= 6", $enrolleeIds) ?: [];
        $tag    = $sessId > 0 ? "梯次學員(梯次ID #{$sessId})" : '梯次勾選學員';
        foreach ($mbRows as $row) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_name']) : $row['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_email']) : $row['mb_email'];
            $lvlTxt = $levelLabels[(int)$row['mb_level']] ?? '一般會員';
            $addRecipient($dEmail, $dName, $tag, (int)$row['mb_id'], $lvlTxt);
        }
    }

    // (C) 會員等級群組篩選
    $levelGroups = array_map('intval', (array)($criteria['filter_levels'] ?? []));
    if (!empty($levelGroups)) {
        if (in_array(0, $levelGroups, true)) {
            $lvlRows = $dbObj->query("SELECT mb_id, mb_name, mb_email, mb_level FROM fsl_members WHERE mb_status <= 6") ?: [];
        } else {
            $validLvls = array_values(array_intersect($levelGroups, [1, 2, 3, 4]));
            if (!empty($validLvls)) {
                $ph      = implode(',', array_fill(0, count($validLvls), '?'));
                $lvlRows = $dbObj->query("SELECT mb_id, mb_name, mb_email, mb_level FROM fsl_members WHERE mb_level IN ($ph) AND mb_status <= 6", $validLvls) ?: [];
            } else {
                $lvlRows = [];
            }
        }
        foreach ($lvlRows as $row) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_name']) : $row['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_email']) : $row['mb_email'];
            $lvlTxt = $levelLabels[(int)$row['mb_level']] ?? '一般會員';
            $addRecipient($dEmail, $dName, '等級群組(' . $lvlTxt . ')', (int)$row['mb_id'], $lvlTxt);
        }
    }

    // (D) 指定個別會員複選
    $memberIds = array_values(array_filter(array_map('intval', (array)($criteria['filter_members'] ?? []))));
    if (!empty($memberIds)) {
        $ph     = implode(',', array_fill(0, count($memberIds), '?'));
        $mbRows = $dbObj->query("SELECT mb_id, mb_name, mb_email, mb_level FROM fsl_members WHERE mb_id IN ($ph) AND mb_status <= 6", $memberIds) ?: [];
        foreach ($mbRows as $row) {
            $dName  = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_name']) : $row['mb_name'];
            $dEmail = function_exists('_fn_safe_dec_name') ? _fn_safe_dec_name($row['mb_email']) : $row['mb_email'];
            $lvlTxt = $levelLabels[(int)$row['mb_level']] ?? '一般會員';
            if (trim((string)$dEmail) === '') {
                $invalidList[] = [
                    'email'  => '(空值)',
                    'name'   => $dName ?: "會員#{$row['mb_id']}",
                    'source' => '指定會員(#' . $row['mb_id'] . ')',
                    'status' => 0,
                    'msg'    => "會員 #{$row['mb_id']} 尚未填寫 Email 或解密失敗"
                ];
                continue;
            }
            $addRecipient($dEmail, $dName, '指定會員(#' . $row['mb_id'] . ')', (int)$row['mb_id'], $lvlTxt);
        }
    }

    return [
        'valid'   => $recipientMap,
        'invalid' => $invalidList
    ];
}

/**
 * 掃描模板佔位符並「按需、單次批次」解析動態變數
 * 僅針對主旨與內文中實際出現的 {{變數}} 查詢對應資料表與欄位，避免無謂資源浪費。
 *
 * @param string $subject         郵件主旨
 * @param string $body            郵件內文
 * @param array  $recipientMap    由 _fn_email_collect_recipients() 產生的有效收件人映射表
 * @param array  $campaignContext 活動上下文 ID（例如 ['sess_id' => 12]）
 * @param array  $customVars      前端手動填寫的專屬自訂變數 ['url' => '...', 'pts' => '500']
 * @return array                  ['setTo', 'markerARR', 'replaceARR', 'customMarkers', 'customReplaces', 'metaByMail']
 *
 * @example
 * $built = _fn_email_resolve_dynamic_vars($subject, $body, $collected['valid'], ['sess_id' => 8], ['url' => 'https://5seasonlife.com']);
 */
function _fn_email_resolve_dynamic_vars(string $subject, string $body, array $recipientMap, array $campaignContext = [], array $customVars = []): array
{
    $setTo          = [];
    $metaByMail     = [];
    $recordsContext = [];

    foreach ($recipientMap as $rcpt) {
        $setTo[] = [$rcpt['email'], $rcpt['name']];
        $metaByMail[strtolower($rcpt['email'])] = $rcpt;
        $recordsContext[] = array_merge($campaignContext, [
            'mb_id'          => (int)($rcpt['mb_id'] ?? 0),
            'fallback_name'  => $rcpt['name'] ?? '',
            'fallback_email' => $rcpt['email'] ?? ''
        ]);
    }

    $resolved = _fn_resolve_schema_batch([$subject, $body], $recordsContext, $campaignContext, $customVars);

    return [
        'setTo'          => $setTo,
        'markerARR'      => $resolved['markers'],
        'replaceARR'     => $resolved['rows'],
        'customMarkers'  => $resolved['custom_markers'],
        'customReplaces' => $resolved['custom_replaces'],
        'metaByMail'     => $metaByMail
    ];
}

/**
 * 處理郵件多附件上傳（自動相容單檔與多檔欄位結構）
 *
 * @param string $fieldName 前端 <input type="file"> 的 name（預設 'mail_attachments'）
 * @param string $subDir    儲存於 uploadFiles/ 下的子目錄（預設 'tmp_mail'）
 * @return array            ['ok' => bool, 'files' => [['path' => ..., 'name' => ...], ...], 'msg' => string]
 *
 * @example
 * $up = _fn_email_handle_uploads('mail_attachments', 'tmp_mail');
 * if ($up['ok']) { $files = $up['files']; }
 */
function _fn_email_handle_uploads(string $fieldName = 'mail_attachments', string $subDir = 'tmp_mail'): array
{
    if (empty($_FILES[$fieldName]) || empty($_FILES[$fieldName]['name'])) {
        return ['ok' => true, 'files' => [], 'msg' => ''];
    }

    $uploadDir = __DIR__ . '/../../uploadFiles/' . trim($subDir, '/') . '/';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true)) {
        return ['ok' => false, 'files' => [], 'msg' => '無法建立附件暫存目錄'];
    }

    $names    = is_array($_FILES[$fieldName]['name']) ? $_FILES[$fieldName]['name'] : [$_FILES[$fieldName]['name']];
    $tmpNames = is_array($_FILES[$fieldName]['tmp_name']) ? $_FILES[$fieldName]['tmp_name'] : [$_FILES[$fieldName]['tmp_name']];
    $errors   = is_array($_FILES[$fieldName]['error']) ? $_FILES[$fieldName]['error'] : [$_FILES[$fieldName]['error']];

    $attachments = [];
    foreach ($names as $i => $rawName) {
        $errCode = $errors[$i] ?? UPLOAD_ERR_NO_FILE;
        if ($errCode === UPLOAD_ERR_NO_FILE || trim((string)$rawName) === '') {
            continue;
        }
        if ($errCode !== UPLOAD_ERR_OK) {
            _fn_email_cleanup_attachments($attachments);
            return [
                'ok'    => false,
                'files' => [],
                'msg'   => '附件「' . htmlspecialchars((string)$rawName) . '」上傳失敗（錯誤碼：' . $errCode . '）'
            ];
        }

        $origName = basename((string)$rawName);
        $ext      = pathinfo($origName, PATHINFO_EXTENSION);
        $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        $safeName = date('Ymd_His_') . bin2hex(random_bytes(4)) . ($safeBase !== '' ? "_{$safeBase}" : '') . ($ext !== '' ? ".{$ext}" : '');
        $destPath = $uploadDir . $safeName;

        if (!move_uploaded_file($tmpNames[$i], $destPath)) {
            _fn_email_cleanup_attachments($attachments);
            return [
                'ok'    => false,
                'files' => [],
                'msg'   => '附件「' . htmlspecialchars($origName) . '」儲存失敗，請檢查目錄寫入權限'
            ];
        }

        $attachments[] = [
            'path' => realpath($destPath) ?: $destPath,
            'name' => $origName
        ];
    }

    return ['ok' => true, 'files' => $attachments, 'msg' => ''];
}

/**
 * 清除暫存的郵件附件實體檔案
 *
 * @param array $attachments 附件陣列（格式同 _fn_email_handle_uploads 回傳的 files）
 * @return void
 *
 * @example
 * _fn_email_cleanup_attachments($attachments);
 */
function _fn_email_cleanup_attachments(array $attachments): void
{
    foreach ($attachments as $att) {
        $p = is_array($att) ? ($att['path'] ?? '') : (string)$att;
        if ($p !== '' && is_file($p)) {
            @unlink($p);
        }
    }
}

/**
 * 【高階一站式派發入口】整合附件上傳、多來源收件人去重、動態變數替換、即時/佇列雙模式與逐筆明細報告
 * 供後台郵件工具頁、課程開課通知、活動行銷等模組直接調用。
 *
 * @param array $params 任務參數陣列：
 *                      - 'subject'         (string) 郵件主旨（必填）
 *                      - 'body'            (string) 郵件 HTML 內文（必填）
 *                      - 'send_mode'       (string) 'instant'（即時發送）或 'queue'（寫入排程佇列），預設 'instant'
 *                      - 'scheduled_at'    (string) 排程時間 'Y-m-d H:i:s'（send_mode='queue' 時生效）
 *                      - 'file_field'      (string) 自動接管 $_FILES 上傳欄位名（預設 'mail_attachments'）
 *                      - 'attachments'     (array)  若不透過 $_FILES，可直接傳入已存在的附件路徑陣列
 *                      - 'manual_emails'   (string|array) 手動輸入收件人
 *                      - 'enrollee_mb_ids' (int[])  梯次勾選學員 mb_id 陣列
 *                      - 'sess_id'         (int)    課程梯次 ID（用於自動帶入 {{session_*}} 變數）
 *                      - 'filter_levels'   (int[])  會員等級群組陣列
 *                      - 'filter_members'  (int[])  指定個別會員 mb_id 陣列
 *                      - 'custom_vars'     (array)  自訂額外變數鍵值對 ['url' => '...', 'coupon' => '...']
 * @return array        ['done' => 1|0, 'mode' => string, 'total' => int, 'successCount' => int, 'failCount' => int, 'details' => array, 'msg' => string]
 *
 * @example
 * // 在 AJAX 控制器中直接調用：
 * // 只要傳入模板代碼與會員 ID，系統自動載入模板並從 email_vars_schema.json 查詢對應會員欄位
 * $res = _fn_email_send_campaign([
 *     'keycode'        => 'WELCOME_MEMBER', // 或寫 'body' => 'WELCOME_MEMBER'，subject 可省略
 *     'filter_members' => [105, 108],
 *     'custom_vars'    => ['url' => 'https://5seasonlife.com']
 * ]);
 */
function _fn_email_send_campaign(array $params): array
{
    $rawSubject = trim((string)($params['subject'] ?? ''));
    // 支援獨立傳入 'keycode' 參數，或直接在 'body' 傳入 arti_keycode
    $rawBody    = !empty($params['keycode'])
        ? trim((string)$params['keycode'])
        : (string)($params['body'] ?? '');

    // 先執行模板代碼解析，確保後續 JSON 動態變數掃描器能讀到完整的模板主旨與內文
    $resolvedTpl = _fn_email_resolve_template_keycode($rawSubject, $rawBody);
    $subject     = trim($resolvedTpl['subject']);
    $body        = $resolvedTpl['body'];

    if ($subject === '' || trim(strip_tags($body)) === '') {
        return [
            'done' => 0,
            'msg'  => $resolvedTpl['matched']
                ? '指定的郵件模板內容或主旨為空，請檢查文章管理設定！'
                : '郵件主旨與郵件內容皆不可為空（若傳入模板代碼，請確認該代碼已啟用）！'
        ];
    }

    $sendMode    = ($params['send_mode'] ?? 'instant') === 'queue' ? 'queue' : 'instant';
    $scheduledAt = trim((string)($params['scheduled_at'] ?? date('Y-m-d H:i:s')));

    if ($sendMode === 'queue') {
        $ts = strtotime($scheduledAt);
        if ($scheduledAt === '' || $ts === false) {
            return ['done' => 0, 'msg' => '請設定有效的預計排程發送時間！'];
        }
        $scheduledAt = date('Y-m-d H:i:s', $ts);
    }

    // 1. 自動處理附件：支援外部直接傳入 attachments 陣列，或自動接管 $_FILES 上傳
    $attachments  = (array)($params['attachments'] ?? []);
    $autoUploaded = false;
    $uploadField  = (string)($params['file_field'] ?? 'mail_attachments');

    if (empty($attachments) && $uploadField !== '' && !empty($_FILES[$uploadField])) {
        $upRes = _fn_email_handle_uploads($uploadField);
        if (!$upRes['ok']) {
            return ['done' => 0, 'msg' => $upRes['msg']];
        }
        $attachments  = $upRes['files'];
        $autoUploaded = true;
    }

    // 2. 收集收件人並初始化統計變數
    $sessId       = (int)($params['sess_id'] ?? 0);
    $customVars   = (array)($params['custom_vars'] ?? []);
    $collected    = _fn_email_collect_recipients($params);
    $recipientMap = $collected['valid'] ?? [];
    $details      = $collected['invalid'] ?? [];
    $successCount = 0;
    $failCount    = count($details);

    if (empty($recipientMap) && empty($details)) {
        if ($autoUploaded && !empty($attachments)) {
            _fn_email_cleanup_attachments($attachments);
        }
        return ['done' => 0, 'msg' => '請至少輸入或勾選一位有效收件人！'];
    }

    // 3. 按需掃描模板動態變數並執行即時發送或寫入排程佇列
    if (!empty($recipientMap)) {
        // 若啟用品牌外框包裝（預設 true，且內文不含 <h1>~<h3> 標題時自動帶入主旨作為卡片標題）
        $useBrandWrap = !array_key_exists('wrap_brand', $params) || !empty($params['wrap_brand']);
        if ($useBrandWrap && function_exists('_fn_email_wrap_brand_layout')) {
            $hasHeading = (bool)preg_match('/^\s*<h[1-3]\b/i', ltrim($body));
            $wrapTitle  = $hasHeading ? '' : $subject;
            $body       = _fn_email_wrap_brand_layout($body, $wrapTitle);
        }
        $built = _fn_email_resolve_dynamic_vars(
            $subject,
            $body,
            $recipientMap,
            ['sess_id' => $sessId],
            $customVars
        );
        // 先替換共用自訂變數（確保 <a href="{{url}}"> 在進入 DOMDocument 前已是完整網址）
        if (!empty($built['customMarkers'])) {
            $subject = str_replace($built['customMarkers'], $built['customReplaces'], $subject);
            $body    = str_replace($built['customMarkers'], $built['customReplaces'], $body);
        }

        $options = [
            'return_detail'   => true,
            'async'           => ($sendMode === 'queue'),
            'queue_threshold' => ($sendMode === 'queue') ? 0 : 999999,
            'scheduled_at'    => $scheduledAt
        ];

        ob_start();
        $res = _fn_email_sending(
            $subject,
            $body,
            $built['setTo'],
            [],
            [],
            $built['markerARR'],
            $built['replaceARR'],
            $attachments,
            $options
        );
        $extraDebug = trim(strip_tags((string)ob_get_clean()));
        $metaByMail = $built['metaByMail'];

        if (!is_array($res)) {
            foreach ($recipientMap as $rcpt) {
                $res ? $successCount++ : $failCount++;
                $details[] = [
                    'email'  => $rcpt['email'],
                    'name'   => $rcpt['name'],
                    'source' => $rcpt['source'],
                    'status' => $res ? 1 : 0,
                    'msg'    => $res ? '發送成功' : ('回傳 false' . ($extraDebug ? "：{$extraDebug}" : ''))
                ];
            }
        } elseif (($res['mode'] ?? '') === 'queue') {
            $batchKey  = $res['batch_key'] ?? '';
            $isQueueOk = !empty($res['ok']);

            // 同步寫入 1 筆主排程事件至 fsl_schedules，讓後台日程表可檢視與管理此波群發任務
            if ($isQueueOk && $batchKey !== '') {
                $dbObj = _fn_email_db();
                if ($dbObj) {
                    $schData = [
                        'sch_source'         => 1,
                        'course_id'          => null,
                        'cses_id'            => $sessId > 0 ? $sessId : null,
                        'sch_category'       => 'marketing',
                        'sch_title'          => '[郵件排程] ' . mb_substr($subject, 0, 100, 'UTF-8') . '（共 ' . count($recipientMap) . ' 人）',
                        'sch_color'          => '#0dcaf0',
                        'sch_start_at'       => $scheduledAt,
                        'sch_end_at'         => $scheduledAt,
                        'sch_all_day'        => 0,
                        'sch_trigger_enable' => 1,
                        'sch_trigger_at'     => $scheduledAt,
                        'sch_target_type'    => 3,
                        'sch_target_ids'     => 'batch:' . $batchKey,
                        'sch_channels'       => 'email',
                        'sch_msg_title'      => $subject,
                        'sch_msg_body'       => $body,
                        'sch_exec_status'    => 0
                    ];
                    // 若資料表已新增 eq_batch_key 欄位則一併寫入關聯
                    $hasCol = $dbObj->query("SHOW COLUMNS FROM fsl_schedules LIKE 'eq_batch_key'");
                    if (!empty($hasCol)) {
                        $schData['eq_batch_key'] = $batchKey;
                    }
                    $dbObj->insert('fsl_schedules', $schData);
                }
            }

            foreach ($recipientMap as $rcpt) {
                $isQueueOk ? $successCount++ : $failCount++;
                $details[] = [
                    'email'  => $rcpt['email'],
                    'name'   => $rcpt['name'],
                    'source' => $rcpt['source'],
                    'status' => $isQueueOk ? 1 : 0,
                    'msg'    => $isQueueOk
                        ? "已排程（預計 {$scheduledAt} 發送，批次碼: {$batchKey}）"
                        : (($res['msg'] ?? '寫入佇列失敗') . ($extraDebug ? " | {$extraDebug}" : ''))
                ];
            }
        } else {
            $processedKeys = [];
            foreach (($res['sent'] ?? []) as $item) {
                $mail = is_array($item) ? ($item['email'] ?? '') : (string)$item;
                $k    = strtolower(trim($mail));
                $meta = $metaByMail[$k] ?? ['email' => $mail, 'name' => '收件人', 'source' => '-'];
                $processedKeys[$k] = true;
                $successCount++;
                $details[] = [
                    'email'  => $meta['email'],
                    'name'   => $meta['name'],
                    'source' => $meta['source'],
                    'status' => 1,
                    'msg'    => '即時寄送成功'
                ];
            }
            foreach (($res['failed'] ?? []) as $item) {
                $mail   = is_array($item) ? ($item['email'] ?? '') : (string)$item;
                $errTxt = is_array($item) ? ($item['error'] ?? $item['msg'] ?? '發送失敗') : '發送失敗';
                $k      = strtolower(trim($mail));
                $meta   = $metaByMail[$k] ?? ['email' => $mail, 'name' => '收件人', 'source' => '-'];
                $processedKeys[$k] = true;
                $failCount++;
                $details[] = [
                    'email'  => $meta['email'],
                    'name'   => $meta['name'],
                    'source' => $meta['source'],
                    'status' => 0,
                    'msg'    => $errTxt
                ];
            }
            foreach ($metaByMail as $k => $meta) {
                if (isset($processedKeys[$k])) continue;
                $ok = !empty($res['ok']);
                $ok ? $successCount++ : $failCount++;
                $details[] = [
                    'email'  => $meta['email'],
                    'name'   => $meta['name'],
                    'source' => $meta['source'],
                    'status' => $ok ? 1 : 0,
                    'msg'    => ($res['msg'] ?? ($ok ? '即時寄送成功' : '發送失敗')) . ($extraDebug ? " | {$extraDebug}" : '')
                ];
            }
        }
    }

    // 4. 若為自動上傳的暫存附件且採「即時發送」，寄畢後自動清除實體檔案
    if ($autoUploaded && $sendMode === 'instant' && !empty($attachments)) {
        _fn_email_cleanup_attachments($attachments);
    }

    return [
        'done'         => 1,
        'mode'         => $sendMode,
        'total'        => count($details),
        'successCount' => $successCount,
        'failCount'    => $failCount,
        'details'      => $details
    ];
}

//**************************************** ************************************//
//************* 動態變數規格檔結構說明 (5sladmin/jsonFiles/email_vars_schema.json) *************//
//**************************************** ************************************//
/**
 * 【JSON 規格檔結構說明】
 * 檔案位置：5sladmin/jsonFiles/email_vars_schema.json
 * 用途：定義模板佔位符 {{變數名稱}} 與資料庫欄位、解密規則及代碼轉換之映射關係，
 *       引擎會自動掃描信件內容「僅針對有用到的資料表與欄位」執行單次批次查詢。
 *
 * 1. 頂層鍵名（群組前綴，例如 "system"、"member"、"session"）：
 *    - 若 _meta.type 為 "system"：模板變數直接寫 {{欄位鍵名}}（如 {{date}}、{{year}}）。
 *    - 若 _meta.type 為 "db"    ：模板變數為「群組前綴 + 欄位鍵名」（如 member + _name = {{member_name}}）。
 *
 * 2. _meta 區塊定義：
 *    - type        : "system"（系統日期時間）或 "db"（資料表查詢）
 *    - table       : 主資料表名稱（如 "fsl_members"）
 *    - alias       : 資料表別名（選填，有 joins 時建議填寫，如 "s"）
 *    - pk          : 主鍵欄位名稱（如 "mb_id"）
 *    - context_key : 從收件人或活動上下文取值的鍵名（如 "mb_id" 或 "sess_id"）
 *    - joins       : 關聯查詢陣列（選填，如 ["LEFT JOIN fsl_courses c ON s.course_id = c.course_id"]）
 *
 * 3. fields 區塊定義（每個子鍵代表一個可用變數）：
 *    - label   : 後台介面顯示的中文名稱（前端會自動讀取顯示提示標籤）
 *    - col     : 資料表欄位名稱（有別名時可寫 "c.course_title"）
 *    - decode  : (bool) 是否需經過 _fn_safe_dec_name() 解密（個資欄位設為 true）
 *    - prefix  : (string) 數值前綴字元（選填，如 "#" 讓 105 顯示為 "#105"）
 *    - default : (string) 當收件人無對應資料或欄位為空時的預設替代文字（如 "貴賓"）
 *    - text    : (object) 代碼轉文字對照表（選填，如 {"1": "一般會員", "3": "黃金VIP"}）
 *    - format  : (string) 僅用於 type="system"，PHP date() 格式字串（如 "Y-m-d"）
 *
 * 【JSON 範例結構】
 * {
 *     "system": {
 *         "_meta": { "type": "system" },
 *         "fields": {
 *             "date": { "label": "發送當日日期", "format": "Y-m-d" }
 *         }
 *     },
 *     "member": {
 *         "_meta": { "type": "db", "table": "fsl_members", "pk": "mb_id", "context_key": "mb_id" },
 *         "fields": {
 *             "_name":   { "label": "收件人姓名", "col": "mb_name", "decode": true, "default": "貴賓" },
 *             "_level":  { "label": "會員等級",   "col": "mb_level", "default": "一般會員", "text": { "1": "一般會員", "3": "黃金VIP" } },
 *             "_points": { "label": "紅利點數",   "col": "mb_points", "default": "0" }
 *         }
 *     }
 * }
 */
