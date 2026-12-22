<?php
//************************************ ****************************************//
//********************************* 電子郵件函式 ********************************//
//************************************ ****************************************//
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
/*
function _fn_email_sending($subJect = '', $htmlBody = '', $setTo = [], $setCC = [], $setBCC = [], $markerARR = [], $replaceARR = [])
{
	$setFrom      = (string)get_config_value('mail_fromadd', 'value', 'light@5seasonlife.com');
	$setFromTitle = (string)get_config_value('mail_fromtitle', 'value', '人生第五季生命藝術工作室');

	// 讀取 SMTP 連線設定（若尚未設定 mail_smtp_host，自動退回本機 sendmail / mail()）
	$smtpHost   = trim((string)get_config_value('mail_smtp_host', 'value', ''));
	$smtpPort   = (int)get_config_value('mail_smtp_port', 'value', 587);
	$smtpUser   = trim((string)get_config_value('mail_smtp_user', 'value', ''));
	$smtpPass   = (string)get_config_value('mail_smtp_pass', 'value', '');
	$smtpSecure = trim((string)get_config_value('mail_smtp_secure', 'value', 'tls')); // 'tls' | 'ssl' | ''

	$htmlBody = stripslashes((string)$htmlBody);
	$subJect  = stripslashes((string)$subJect);

	// 判斷是否為「每位收件人各自帶有專屬替換陣列」或「全體共用同一份內文」
	$isPerRecipientReplace = (
		!empty($markerARR) && !empty($replaceARR)
		&& isset($replaceARR[0]) && is_array($replaceARR[0])
	);

	if (!$isPerRecipientReplace && !empty($markerARR) && !empty($replaceARR)) {
		$subJect  = str_replace($markerARR, $replaceARR, $subJect);
		$htmlBody = str_replace($markerARR, $replaceARR, $htmlBody);
	}

	// 1. HTML 正規化 ＋ 解析本機 <img> 轉換為 CID 內嵌清單（群發前僅解析一次，避免迴圈重複讀檔）
	$cidMap = []; // [ 'cid_key' => ['path' => 實體路徑, 'name' => 檔名] ]
	$htmlBody = _fn_email_normalize_and_extract_cid($htmlBody, $cidMap);

	// 2. 載入 PHPMailer
	$phpMailerPath = __DIR__ . '/../pluginFiles/phpmailer/src/PHPMailer.php';
	if (!is_file($phpMailerPath)) {
		error_log('[Mail Error] 找不到 PHPMailer 套件：' . $phpMailerPath);
		return false;
	}
	require_once __DIR__ . '/../pluginFiles/phpmailer/src/Exception.php';
	require_once $phpMailerPath;
	require_once __DIR__ . '/../pluginFiles/phpmailer/src/SMTP.php';

	// 清理有效收件人名單
	$validTo = [];
	foreach ((array)$setTo as $toItem) {
		$toEmail = is_array($toItem) ? trim((string)($toItem[0] ?? '')) : trim((string)$toItem);
		if ($toEmail !== '' && filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
			$validTo[] = [
				'email' => $toEmail,
				'name'  => is_array($toItem) ? trim((string)($toItem[1] ?? '')) : ''
			];
		}
	}
	if (empty($validTo)) {
		return false;
	}

	$mail = new PHPMailer(true);
	$allSent = true;

	try {
		// 基本編碼與寄件者設定
		$mail->CharSet  = PHPMailer::CHARSET_UTF8;
		$mail->Encoding = PHPMailer::ENCODING_BASE64;
		$mail->setFrom($setFrom, $setFromTitle);
		$mail->addReplyTo($setFrom, $setFromTitle);
		$mail->isHTML(true);

		// 若有設定 SMTP 主機則啟用 SMTP + 長連線複用（群發效能最大化）
		if ($smtpHost !== '') {
			$mail->isSMTP();
			$mail->Host          = $smtpHost;
			$mail->Port          = $smtpPort ?: 587;
			$mail->SMTPKeepAlive = (count($validTo) > 1); // 多筆群發時保持 TCP/TLS 連線不斷開
			$mail->Timeout       = 15;

			if ($smtpUser !== '') {
				$mail->SMTPAuth = true;
				$mail->Username = $smtpUser;
				$mail->Password = $smtpPass;
			}
			if ($smtpSecure === 'ssl' || $smtpPort === 465) {
				$mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
			} elseif ($smtpSecure === 'tls' || $smtpPort === 587) {
				$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
			}
		}

		// 掛載 CID 內嵌圖檔（只需掛載一次，所有迴圈發送直接複用）
		foreach ($cidMap as $cidKey => $imgInfo) {
			$mail->addEmbeddedImage($imgInfo['path'], $cidKey, $imgInfo['name']);
		}

		// 加入固定 CC / BCC
		foreach ((array)$setCC as $ccItem) {
			$ccMail = is_array($ccItem) ? trim((string)($ccItem[0] ?? '')) : trim((string)$ccItem);
			if ($ccMail !== '' && filter_var($ccMail, FILTER_VALIDATE_EMAIL)) {
				$ccName = is_array($ccItem) ? trim((string)($ccItem[1] ?? '')) : '';
				$mail->addCC($ccMail, $ccName);
			}
		}
		foreach ((array)$setBCC as $bccItem) {
			$bccMail = is_array($bccItem) ? trim((string)($bccItem[0] ?? '')) : trim((string)$bccItem);
			if ($bccMail !== '' && filter_var($bccMail, FILTER_VALIDATE_EMAIL)) {
				$bccName = is_array($bccItem) ? trim((string)($bccItem[1] ?? '')) : '';
				$mail->addBCC($bccMail, $bccName);
			}
		}

		// 若為全體共用內容（無個人化替換），預先建立好 Subject、Body 與純文字 AltBody，避免迴圈重複運算
		if (!$isPerRecipientReplace) {
			$mail->Subject = $subJect;
			$mail->Body    = $htmlBody;
			$mail->AltBody = _fn_email_html_to_alttext($htmlBody);
		}

		// 逐筆寄送（確保收件人彼此隱私不外洩，且複用同一個 SMTP 連線）
		foreach ($validTo as $idx => $rec) {
			try {
				$mail->clearAddresses();
				$mail->addAddress($rec['email'], $rec['name']);

				if ($isPerRecipientReplace) {
					$rowReplace = $replaceARR[$idx] ?? [];
					$curSubj    = str_replace($markerARR, $rowReplace, $subJect);
					$curBody    = str_replace($markerARR, $rowReplace, $htmlBody);
					$mail->Subject = $curSubj;
					$mail->Body    = $curBody;
					$mail->AltBody = _fn_email_html_to_alttext($curBody);
				}

				$mail->send();
			} catch (Exception $e) {
				$allSent = false;
				error_log("[Mail Send Fail] To: {$rec['email']} | Error: " . $mail->ErrorInfo);
			}
		}

		if ($mail->SMTPKeepAlive) {
			$mail->smtpClose();
		}
	} catch (Exception $e) {
		error_log('[Mail Init Error] ' . $mail->ErrorInfo);
		return false;
	}

	return $allSent;
}
*/
/**
 * 1. 單發寄送（自動即時發送 ＋ 夾帶一般附件 ＋ 內文 <img> 自動轉 CID）
 *  _fn_email_sending(
 * 	    '報名成功通知',
 * 	    '<p>親愛的學員您好，請查收行前手冊：</p><img src="../uploadFiles/banner.jpg">',
 * 	    [['student@example.com', '王小明']],
 * 	    [],
 *      [],
 *      [],
 *      [],
 * 	    [
 * 		    ['path' => ADMIN_PATH . 'uploadFiles/guide.pdf', 'name' => '第五季行前手冊.pdf']
 * 	    ]
 *  );
 * 2. 小量寄送（自動即時發送 ＋ 夾帶一般附件 ＋ 內文 <img> 自動轉 CID）
 *  $recipients = [
 * 	    ['member01@example.com', '林小美'],
 * 	    ['member02@example.com', '陳大明'],
 * 	    // ... 共 20 筆
 * 	];
 * 	
 * 	// 替換值順序必須與 $recipients 完全對應
 * 	$replaceList = [
 * 	    ['林小美', 'A-01'],
 * 	    ['陳大明', 'A-02'],
 * 	    // ... 共 20 筆
 * 	];

 * 	$ok = _fn_email_sending(
 * 	    '{{name}} 您好，您的專屬報到編號為 {{seat}}',
 * 	    '<p>親愛的 <strong>{{name}}</strong>：</p><p>您的現場報到序號為 <b>{{seat}}</b>。</p>',
 * 	    $recipients,
 * 	    [],
 * 	    [],
 * 	    ['{{name}}', '{{seat}}'],
 * 	    $replaceList
 * 	);
 * 
 * 3. 大批次個人化群發（超過 50 人自動進佇列，或強制 async => true 並指定預約時間）
 *  $batchKey = _fn_email_sending(
 * 	    '{{name}}，您的專屬邀請函',
 * 	    '<p>Hi {{name}}，這是您的專屬報到碼：<strong>{{code}}</strong></p>',
 * 	    $thousandsOfMembers, // [['a@test.com', '張三'], ['b@test.com', '李四'], ...]
 * 	    [],
 * 	    [],
 * 	    ['{{name}}', '{{code}}'],
 * 	    $perMemberVars,      // [['張三', 'VIP01'], ['李四', 'VIP02'], ...]
 * 	    [ADMIN_PATH . 'uploadFiles/map.jpg'],
 * 	    [
 * 	    	'async'        => true,
 * 	    	'scheduled_at' => '2026-12-23 09:00:00'
 * 	    ]
 *  );
 * 
 * 
 * ****** 執行細節提醒 ******
 * 
 * • 自動啟用效能最佳化：因為 count($recipients) 為 20（大於 1 且小於預設門檻 50），函式會自動開
 *   啟 SMTPKeepAlive = true，只建立 1 次 SMTP 連線就連續送完 20 封，並在結束時自動呼叫 smtpClose()。
 * 
 * • 強制即時不進佇列：如果你偶爾一次要發 60～80 封但仍想即時送出、不進資料庫佇列，只要在最後一個參數
 *   傳入 ['queue_threshold' => 100] 即可。
 * 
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

	$subJect  = stripslashes((string)$subJect);
	$htmlBody = stripslashes((string)$htmlBody);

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
 * 1. 整理收件人名單為統一格式 [['email' => ..., 'name' => ...], ...]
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
 * 2. 寫入非同步資料庫佇列 (fsl_email_queue)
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
	$batchKey   = 'eq_' . bin2hex(random_bytes(12));
	$isPerUser  = (!empty($markerARR) && !empty($replaceARR));
	$ccJson     = !empty($setCC) ? json_encode($setCC, JSON_UNESCAPED_UNICODE) : null;
	$bccJson    = !empty($setBCC) ? json_encode($setBCC, JSON_UNESCAPED_UNICODE) : null;
	$schedTime  = ($scheduledAt !== '') ? $scheduledAt : date('Y-m-d H:i:s');

	// 正規化附件路徑再存入佇列，確保背景 CLI 執行時找得到實體檔案
	$normAtt = [];
	foreach ($attachments as $att) {
		$p = is_array($att) ? (string)($att['path'] ?? '') : (string)$att;
		$n = is_array($att) ? (string)($att['name'] ?? '') : '';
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

		DB->insert('fsl_email_queue', [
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
 * 3. 即時發送核心（支援 CID 內嵌圖檔 ＋ 一般檔案附件 ＋ SMTPKeepAlive）
 */
/**
 * 即時發送核心（支援統一布林回傳與詳細明細陣列回傳雙模式）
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

	$setFrom      = (string)get_config_value('mail_fromadd', 'value', 'light@5seasonlife.com');
	$setFromTitle = (string)get_config_value('mail_fromtitle', 'value', '人生第五季生命藝術工作室');
	$smtpHost     = trim((string)get_config_value('mail_smtp_host', 'value', ''));
	$smtpPort     = (int)get_config_value('mail_smtp_port', 'value', 587);
	$smtpUser     = trim((string)get_config_value('mail_smtp_user', 'value', ''));
	$smtpPass     = (string)get_config_value('mail_smtp_pass', 'value', '');
	$smtpSecure   = trim((string)get_config_value('mail_smtp_secure', 'value', 'tls'));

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
			$mail->Port          = $smtpPort ?: 587;
			$mail->SMTPKeepAlive = (count($validTo) > 1);
			$mail->Timeout       = 15;
			if ($smtpUser !== '') {
				$mail->SMTPAuth = true;
				$mail->Username = $smtpUser;
				$mail->Password = $smtpPass;
			}
			if ($smtpSecure === 'ssl' || $smtpPort === 465) {
				$mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
			} elseif ($smtpSecure === 'tls' || $smtpPort === 587) {
				$mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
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
				$errDetail = $mail->ErrorInfo ?: $e->getMessage();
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
		// 若在連線階段就中斷，將尚未發送的名單全數歸入失敗清單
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
 * 4. 背景排程佇列消化器（供 Crontab 每分鐘呼叫，支援同批內容與附件快取）
 */
function _fn_email_queue_worker(int $batchSize = 100, int $maxRetry = 3): array
{
	$now  = date('Y-m-d H:i:s');
	$rows = DB->query(
		"SELECT * FROM fsl_email_queue WHERE eq_status = 0 AND eq_scheduled_at <= ? ORDER BY eq_id ASC LIMIT {$batchSize}",
		[$now]
	);
	if (!is_array($rows) || empty($rows)) {
		return ['processed' => 0, 'sent' => 0, 'failed' => 0];
	}

	// 先行鎖定狀態為 1（發送中），防止多支排程重複抓取
	$ids = array_map(fn($r) => (int)$r['eq_id'], $rows);
	DB->query("UPDATE fsl_email_queue SET eq_status = 1 WHERE eq_id IN (" . implode(',', $ids) . ")");

	$sentCnt = 0;
	$failCnt = 0;

	foreach ($rows as $row) {
		$eqId  = (int)$row['eq_id'];
		$cc    = !empty($row['eq_cc_json']) ? json_decode($row['eq_cc_json'], true) : [];
		$bcc   = !empty($row['eq_bcc_json']) ? json_decode($row['eq_bcc_json'], true) : [];
		$atts  = !empty($row['eq_attachments_json']) ? json_decode($row['eq_attachments_json'], true) : [];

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
			DB->query(
				"UPDATE fsl_email_queue SET eq_status = 2, eq_sent_at = ?, eq_error_msg = NULL WHERE eq_id = ?",
				[date('Y-m-d H:i:s'), $eqId]
			);
		} else {
			$failCnt++;
			$nextRetry = (int)$row['eq_retry_cnt'] + 1;
			if ($nextRetry >= $maxRetry) {
				DB->query(
					"UPDATE fsl_email_queue SET eq_status = 9, eq_retry_cnt = ?, eq_error_msg = ? WHERE eq_id = ?",
					[$nextRetry, '發送失敗已達重試上限', $eqId]
				);
			} else {
				$retryAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
				DB->query(
					"UPDATE fsl_email_queue SET eq_status = 0, eq_retry_cnt = ?, eq_scheduled_at = ?, eq_error_msg = ? WHERE eq_id = ?",
					[$nextRetry, $retryAt, '發送失敗，預計 5 分鐘後重試', $eqId]
				);
			}
		}
	}

	return ['processed' => count($rows), 'sent' => $sentCnt, 'failed' => $failCnt];
}

/**
 * 輔助：僅正規化 HTML 標籤（寫入佇列前使用，保留圖片路徑給實際發送時轉 CID）
 */
function _fn_email_normalize_html_only(string $html): string
{
	$dummy = [];
	// 僅做 DOM 正規化，不替換 src
	libxml_use_internal_errors(true);
	$dom = new DOMDocument('1.0', 'UTF-8');
	$dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
	libxml_clear_errors();
	$body = $dom->getElementsByTagName('body')->item(0);
	$out  = '';
	if ($body) {
		foreach ($body->childNodes as $child) {
			$out .= $dom->saveHTML($child);
		}
	}
	return $out !== '' ? $out : $html;
}

/**
 * 輔助函式：正規化 HTML 標籤結構，並自動將站內/本機 <img> 轉換為 cid: 引用
 */
function _fn_email_normalize_and_extract_cid(string $html, array &$cidMap): string
{
	if (trim($html) === '') {
		return '';
	}

	$docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2)), '/');
	$siteHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
	$pathToCid = []; // 相同圖檔路徑共用同一個 CID，避免重複夾帶附件

	libxml_use_internal_errors(true);
	$dom = new DOMDocument('1.0', 'UTF-8');
	// 包裝完整 HTML 骨架讓 DOMDocument 自動修復未閉合標籤、屬性引號與 UTF-8 編碼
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
		$parsed = parse_url($src);
		$urlPath = rawurldecode($parsed['path'] ?? '');

		// 情況 A：站內相對路徑（如 /uploadFiles/... 或 ../uploadFiles/... 或 uploadFiles/...）
		if (empty($parsed['scheme']) && empty($parsed['host'])) {
			$cleanRel = preg_replace('#^(\.\./)+#', '', ltrim($urlPath, '/'));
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
		}
		// 情況 B：指向本站網域的完整網址（如 https://5seasonlife.com...）
		elseif ($siteHost !== '' && isset($parsed['host']) && strtolower($parsed['host']) === $siteHost) {
			$real = realpath($docRoot . '/' . ltrim($urlPath, '/'));
			if ($real && is_file($real)) {
				$localPath = $real;
			}
		}

		// 若確認為本機存在的圖檔，轉為 CID 內嵌
		if ($localPath !== null) {
			if (!isset($pathToCid[$localPath])) {
				$cidKey = 'img_' . substr(md5($localPath), 0, 12);
				$pathToCid[$localPath] = $cidKey;
				$cidMap[$cidKey] = [
					'path' => $localPath,
					'name' => basename($localPath),
				];
			}
			$img->setAttribute('src', 'cid:' . $pathToCid[$localPath]);
		}

		// 順便正規化 <img> 樣式，避免信箱跑版
		if (!$img->hasAttribute('alt')) {
			$img->setAttribute('alt', '');
		}
		$style = trim($img->getAttribute('style'));
		if (stripos($style, 'max-width') === false) {
			$img->setAttribute('style', rtrim($style, '; ') . ($style !== '' ? '; ' : '') . 'max-width:100%; height:auto; border:0;');
		}
	}

	$bodyNode = $dom->getElementsByTagName('body')->item(0);
	$normalizedBody = '';
	if ($bodyNode) {
		foreach ($bodyNode->childNodes as $child) {
			$normalizedBody .= $dom->saveHTML($child);
		}
	} else {
		$normalizedBody = $html;
	}

	return '<!DOCTYPE html><html lang="zh-Hant-TW"><head><meta charset="UTF-8">'
	     . '<meta name="viewport" content="width=device-width, initial-scale=1.0"></head>'
	     . '<body style="margin:0; padding:0;">' . $normalizedBody . '</body></html>';
}

/**
 * 輔助函式：產生乾淨的純文字備援內容（AltBody），降低被判定為垃圾信的機率
 */
function _fn_email_html_to_alttext(string $html): string
{
	$text = preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', "\n", $html);
	$text = strip_tags((string)$text);
	$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	return trim(preg_replace("/\n{3,}/", "\n\n", $text));
}
?>