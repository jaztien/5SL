<?php
require_once(ADMIN_PATH . 'includeFiles/cli.init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/oauth_config.inc.php');

// 1. 讀取 LINE Webhook 原始 JSON 請求並驗證 HMAC-SHA256 簽章
$rawBody   = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '';

if (empty($rawBody)) {
    http_response_code(200);
    echo 'OK';
    exit();
}

if (defined('LINE_MSG_CHANNEL_SECRET') && LINE_MSG_CHANNEL_SECRET !== '') {
    $expectedSig = base64_encode(hash_hmac('sha256', $rawBody, LINE_MSG_CHANNEL_SECRET, true));
    if (!hash_equals($expectedSig, $signature)) {
        http_response_code(401);
        exit('Invalid Signature');
    }
}

$data   = json_decode($rawBody, true) ?: [];
$events = $data['events'] ?? [];




/**
 * 透過 LINE Reply API 免費回覆訊息（不計入每月 Push 推播額度）
 */
function _fn_line_reply_text(string $replyToken, string $text): void {
    if ($replyToken === '' || !defined('LINE_MSG_ACCESS_TOKEN') || LINE_MSG_ACCESS_TOKEN === '') {
        return;
    }
    $replyUrl = 'https://' . 'api.line.me' . '/v2/bot/message/reply';
    $payload  = json_encode([
        'replyToken' => $replyToken,
        'messages'   => [
            ['type' => 'text', 'text' => mb_substr($text, 0, 4800, 'UTF-8')]
        ]
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($replyUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . LINE_MSG_ACCESS_TOKEN
        ],
        CURLOPT_POSTFIELDS     => $payload
    ]);
    curl_exec($ch);
    curl_close($ch);
}








foreach ($events as $ev) {
    $evType     = $ev['type'] ?? '';
    $replyToken = $ev['replyToken'] ?? '';
    $lineUserId = trim((string)($ev['source']['userId'] ?? ''));

    // 事件 A：使用者加入官方帳號好友 (follow) -> 同步將 mb_line_friend 設為 1 並免費回覆歡迎詞
    if ($evType === 'follow' && $lineUserId !== '') {
        DB->query("UPDATE fsl_members SET mb_line_friend = 1, mb_updated = NOW() WHERE mb_linesub = ?", [$lineUserId]);
        _fn_line_reply_text(
            $replyToken,
            "歡迎加入【Fifth Season Life 人生第五季】官方帳號！\n\n您可以隨時在對話框輸入以下指令查詢專屬資訊：\n• 輸入「課堂通知」：查詢您的課程梯次與 Zoom 教室連結\n• 輸入「點數查詢」：查詢紅利 PTS 餘額與待領好禮"
        );
        continue;
    }

    // 事件 B：使用者封鎖官方帳號 (unfollow) -> 自動將 mb_line_friend 更新為 0
    if ($evType === 'unfollow' && $lineUserId !== '') {
        DB->query("UPDATE fsl_members SET mb_line_friend = 0, mb_updated = NOW() WHERE mb_linesub = ?", [$lineUserId]);
        continue;
    }

    // 事件 C：使用者傳送文字訊息 (message -> text)
    if ($evType === 'message' && ($ev['message']['type'] ?? '') === 'text') {
        $userText = trim((string)($ev['message']['text'] ?? ''));
        if ($userText === '' || $replyToken === '') continue;

        // 依 mb_linesub 尋找已綁定的會員資料
        $member = ($lineUserId !== '')
            ? DB->row("SELECT mb_id, mb_title, mb_points FROM fsl_members WHERE mb_linesub = ? AND mb_status <= 6", [$lineUserId])
            : null;

        // 1. 指令：【課堂通知】查詢個人課程梯次、一對一顧問諮詢與 Zoom 會議室連結
        if (mb_stripos($userText, '課堂通知') !== false || mb_stripos($userText, '上課') !== false || mb_stripos($userText, 'zoom') !== false) {
            if (!$member) {
                _fn_line_reply_text($replyToken, "您尚未將此 LINE 帳號與網站會員綁定喔！\n請先至官網登入頁使用「LINE 登入」或於「會員中心 ＞ 帳號身份」完成綁定，即可即時查詢課堂與 Zoom 連結。");
                continue;
            }

            $mbId  = (int)$member['mb_id'];
            $mName = $member['mb_title'] ?: '學員';
            $lines = ["親愛的 {$mName} 您好，為您查詢到以下近期課堂與線上教室資訊：\n"];

            // 1-1. 查詢已報名有效課程梯次
            $courses = DB->query("
                SELECT c.course_title, s.sess_batch, s.sess_startdate, s.sess_starttime, s.sess_duration,
                       s.sess_meetingid, s.sess_passcode,
                       COALESCE(NULLIF(e.enr_zoom_url, ''), s.sess_join_url) AS join_url
                FROM fsl_course_enrolls e
                INNER JOIN fsl_courses c ON e.course_id = c.course_id
                INNER JOIN fsl_course_sessions s ON e.sess_id = s.sess_id
                WHERE e.mb_id = ? AND c.course_type = 1 AND e.enr_pay_status IN (1, 2) AND e.enr_status IN (1, 2)
                ORDER BY s.sess_startdate ASC, s.sess_starttime ASC
                LIMIT 5
            ", [$mbId]) ?: [];

            foreach ($courses as $cs) {
                $dt = $cs['sess_startdate'] . ' ' . substr((string)$cs['sess_starttime'], 0, 5);
                $block = "📘【{$cs['course_title']}】第 {$cs['sess_batch']} 梯\n時間：{$dt}";
                if (!empty($cs['sess_meetingid'])) {
                    $block .= "\nZoom ID：{$cs['sess_meetingid']}" . (!empty($cs['sess_passcode']) ? "（密碼：{$cs['sess_passcode']}）" : '');
                }
                if (!empty($cs['join_url'])) {
                    $block .= "\n專屬教室連結：{$cs['join_url']}";
                }
                $lines[] = $block;
            }

            // 1-2. 查詢已核准的一對一顧問諮詢
            $consults = DB->query("
                SELECT s.sch_title, s.sch_start_at, b.bkg_topic, b.zoom_meeting_id, b.zoom_password, b.zoom_join_url
                FROM fsl_consult_bookings b
                INNER JOIN fsl_schedules s ON b.sch_id = s.sch_id
                WHERE b.mb_id = ? AND b.bkg_status = 1 AND s.sch_start_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)
                ORDER BY s.sch_start_at ASC
                LIMIT 3
            ", [$mbId]) ?: [];

            foreach ($consults as $ct) {
                $dt = date('Y-m-d H:i', strtotime($ct['sch_start_at']));
                $block = "🌟【一對一顧問諮詢】{$ct['sch_title']}\n時間：{$dt}\n主題：{$ct['bkg_topic']}";
                if (!empty($ct['zoom_meeting_id'])) {
                    $block .= "\nZoom ID：{$ct['zoom_meeting_id']}" . (!empty($ct['zoom_password']) ? "（密碼：{$ct['zoom_password']}）" : '');
                }
                if (!empty($ct['zoom_join_url'])) {
                    $block .= "\nZoom 會議室連結：{$ct['zoom_join_url']}";
                }
                $lines[] = $block;
            }

            if (count($lines) === 1) {
                _fn_line_reply_text($replyToken, "親愛的 {$mName} 您好，目前查無已排定的近期課堂或已確認的一對一諮詢時段。\n歡迎隨時登入官網「會員中心 ＞ 課程與服務」查看最新梯次！");
            } else {
                _fn_line_reply_text($replyToken, implode("\n\n", $lines));
            }
            continue;
        }

        // 2. 指令：【點數查詢】
        if (mb_stripos($userText, '點數') !== false || mb_stripos($userText, '點券') !== false) {
            if (!$member) {
                _fn_line_reply_text($replyToken, "請先使用「LINE 登入」綁定官網會員帳號，即可隨時查詢紅利點數與專屬禮遇！");
                continue;
            }
            $pts = number_format((int)$member['mb_points']);
            $unclaimed = (int)DB->single("SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND grec_status = 0", [(int)$member['mb_id']]);
            _fn_line_reply_text($replyToken, "親愛的 {$member['mb_title']} 您好：\n• 目前可用紅利：{$pts} PTS\n• 待領取禮品／點券：{$unclaimed} 份\n\n登入官網「會員中心 ＞ 禮物與點券」即可直接領取或折抵！");
            continue;
        }

        // 3. 比對後台自動應答知識庫 (fsl_robot)
        $botAns = '';
        $robRows = DB->query("SELECT * FROM fsl_robot WHERE rob_status = 1 ORDER BY rob_id ASC") ?: [];
        $lowerIn = mb_strtolower($userText, 'UTF-8');
        foreach ($robRows as $rb) {
            $kwRaw  = (string)($rb['rob_keywords'] ?? $rb['rob_keyword'] ?? '');
            $ansRaw = (string)($rb['rob_answer'] ?? $rb['rob_reply'] ?? $rb['rob_content'] ?? '');
            if ($kwRaw === '' || $ansRaw === '') continue;
            foreach (array_filter(array_map('trim', explode(',', $kwRaw))) as $kw) {
                if ($kw !== '' && mb_stripos($lowerIn, mb_strtolower($kw, 'UTF-8')) !== false) {
                    $botAns = $ansRaw;
                    break 2;
                }
            }
        }

        if ($botAns !== '') {
            _fn_line_reply_text($replyToken, $botAns);
            continue;
        }

        // 4. 未命中任何關鍵字：若為已綁定會員則寫入後台雙向訊息 fsl_messages 並免費回覆轉人工提示
        if ($member) {
            $mbId   = (int)$member['mb_id'];
            $nowStr = date('Y-m-d H:i:s');
            $shortT = mb_strimwidth($userText, 0, 40, '...', 'UTF-8');
            DB->query(
                "INSERT INTO fsl_messages (parent_id, msg_created, msg_category, sender_type, sender_id, target_mode, msg_title, msg_content, msg_reply_status, msg_last_reply_at, msg_status)
                 VALUES (0, ?, 1, 1, ?, 1, ?, ?, 0, ?, 1)",
                [$nowStr, $mbId, "LINE 官方帳號來訊：{$shortT}", $userText, $nowStr]
            );
        }
        _fn_line_reply_text($replyToken, "感謝您的訊息！我們已收到您的留言並轉交專屬顧問團隊，將於服務時間內儘快為您回覆。\n（您也可以輸入「課堂通知」或「點數查詢」即時取得課程與 Zoom 連結）");
    }
}

http_response_code(200);
echo 'OK';
