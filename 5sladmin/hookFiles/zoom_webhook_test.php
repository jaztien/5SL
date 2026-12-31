<?php
/**
 * 5sladmin/hookFiles/zoom_webhook_test.php
 * zoom_webhook.php 端對端測試：建立假資料 → 送出簽章事件 → 驗證資料表 → 清除
 *
 * 瀏覽器（需先登入後台）：.../5sladmin/hookFiles/zoom_webhook_test.php        加 ?keep=1 保留假資料
 * 命令列：php zoom_webhook_test.php https://網域/5sladmin/hookFiles/zoom_webhook.php [--keep]
 */
$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    require_once __DIR__ . '/../includeFiles/init.inc.php'; // 限管理員
    session_write_close();
    header('Content-Type: text/plain; charset=utf-8');
}
require_once __DIR__ . '/../includeFiles/secrets.inc.php';
require_once __DIR__ . '/../includeFiles/db.inc.php';
date_default_timezone_set('Asia/Taipei');

if ($isCli) {
    $url  = $argv[1] ?? exit("請指定 zoom_webhook.php 的完整網址\n");
    $keep = in_array('--keep', $argv, true);
} else {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $url   = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']
           . dirname($_SERVER['SCRIPT_NAME']) . '/zoom_webhook.php';
    $keep  = isset($_GET['keep']);
}

$db    = DB;
$pass  = 0;
$fail  = 0;

function check(string $label, mixed $expected, mixed $actual): void
{
    global $pass, $fail;
    $ok = (string)$expected === (string)$actual;
    $ok ? $pass++ : $fail++;
    echo ($ok ? '  [通過] ' : '  [失敗] ') . $label
       . ($ok ? '' : "（預期 {$expected}，實際 {$actual}）") . "\n";
}

/** 依 Zoom 規格簽章後送出；回傳 [HTTP 狀態碼, 回應陣列] */
function send(string $event, array $payload, array $opt = []): array
{
    global $url;
    $body = json_encode(['event' => $event, 'event_ts' => time() * 1000, 'payload' => $payload]);
    $ts   = (string)(time() - ($opt['age'] ?? 0));
    $sig  = 'v0=' . hash_hmac('sha256', "v0:{$ts}:{$body}", $opt['secret'] ?? ZOOM_SECRETTOKEN);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CUSTOMREQUEST  => $opt['method'] ?? 'POST',
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            "x-zm-request-timestamp: {$ts}",
            "x-zm-signature: {$sig}",
        ],
    ]);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) {
        throw new RuntimeException('連線失敗：' . curl_error($ch));
    }
    return [$code, json_decode($res, true) ?: []];
}

echo "Webhook：{$url}\n\n== 1. 資料表結構 ==\n";
$required = [
    'fsl_course_sessions'    => ['sess_batchmode', 'sess_meetingid', 'sess_live_status', 'sess_rec_url', 'sess_rec_passcode'],
    'fsl_course_lessons'     => ['less_zoom_id', 'less_zoom_uuid', 'less_rec_url', 'less_rec_passcode'],
    'fsl_course_enrolls'     => ['enr_zoom_registrant_id', 'enr_zoom_email', 'enr_attend_status', 'enr_checkin_at',
                                 'enr_checkout_at', 'enr_attend_seconds', 'enr_done_lessons', 'enr_last_watched'],
    'fsl_course_attendances' => ['enr_id', 'less_id', 'att_status', 'att_checkin_at', 'att_checkout_at', 'att_seconds'],
    'fsl_zoom_attend_logs'   => ['enr_id', 'less_id', 'participant_uuid', 'log_join_at', 'log_leave_at'],
];
foreach ($required as $table => $columns) {
    try {
        $have = array_column($db->query("SHOW COLUMNS FROM `{$table}`"), 'Field');
        check($table, '', implode(',', array_diff($columns, $have)));
    } catch (Throwable $e) {
        check("{$table} 資料表存在", '是', '否');
    }
}
if ($fail) {
    exit("\n請先補齊上列資料表或欄位（括號內為缺少的欄位）。\n");
}

$meetingId = (string)random_int(90000000000, 99999999999);
$uuid      = base64_encode(random_bytes(16));
$batch     = random_int(1, 127);
$baseMb    = random_int(4000000000, 4200000000);
$start     = time() - 3600;
$local     = fn(int $min) => date('Y-m-d H:i:s', $start + $min * 60);
$utc       = fn(int $min) => gmdate('Y-m-d\TH:i:s\Z', $start + $min * 60);

$sessId = null;
$enr    = [];
$less   = [];

try {
    /* ---------- 假資料（course_id = 0 不會對應到真實課程） ---------- */
    $db->query('INSERT INTO fsl_course_sessions (course_id, sess_batch, sess_altname, sess_batchmode, sess_meetingid)
                VALUES (0, ?, ?, 1, ?)', [$batch, 'WEBHOOK-TEST', $meetingId]);
    $sessId = $db->lastInsertId();

    foreach ([1 => 0, 2 => 7 * 1440] as $no => $offset) {
        $db->query('INSERT INTO fsl_course_lessons (course_id, sess_id, less_no, less_title, less_start_at, less_end_at, less_zoom_id)
                    VALUES (0, ?, ?, ?, ?, ?, ?)',
            [$sessId, $no, 'WEBHOOK-TEST', $local($offset), $local($offset + 60), $meetingId]);
        $less[$no] = $db->lastInsertId();
    }

    // A、B、C 有效學員；D 已取消
    foreach (['A' => 1, 'B' => 1, 'C' => 1, 'D' => 0] as $key => $status) {
        $db->query('INSERT INTO fsl_course_enrolls
                    (mb_id, course_id, sess_id, enr_pay_status, enr_status, enr_zoom_registrant_id, enr_zoom_email)
                    VALUES (?, 0, ?, 1, ?, ?, ?)',
            [$baseMb++, $sessId, $status, "TEST-{$key}-{$meetingId}", strtolower($key) . "{$meetingId}@example.com"]);
        $enr[$key] = $db->lastInsertId();
    }

    $obj = ['id' => (int)$meetingId, 'uuid' => $uuid, 'start_time' => $utc(0)];
    $post = function (string $label, string $event, array $extra = []) use ($obj): void {
        check($label, 200, send($event, ['object' => $obj + $extra])[0]);
    };
    $person = fn(string $event, int $min, string $conn, array $who) => [
        'participant' => $who + ['participant_uuid' => $conn,
            ($event === 'join' ? 'join_time' : 'leave_time') => $utc($min)],
    ];
    $join  = fn(string $label, int $min, string $conn, array $who)
        => $post($label, 'meeting.participant_joined', $person('join', $min, $conn, $who));
    $leave = fn(string $label, int $min, string $conn, array $who)
        => $post($label, 'meeting.participant_left', $person('leave', $min, $conn, $who));

    echo "\n== 2. 安全性與握手 ==\n";
    [$code, $res] = send('endpoint.url_validation', ['plainToken' => 'abc123']);
    check('網址驗證回應 200', 200, $code);
    check('encryptedToken 正確', hash_hmac('sha256', 'abc123', ZOOM_SECRETTOKEN), $res['encryptedToken'] ?? '');
    check('GET 請求拒絕', 405, send('meeting.started', [], ['method' => 'GET'])[0]);
    check('錯誤簽章拒絕', 401, send('meeting.started', [], ['secret' => 'wrong'])[0]);
    check('過期時間戳拒絕', 401, send('meeting.started', [], ['age' => 600])[0]);
    check('未訂閱事件忽略', 200, send('meeting.updated', [])[0]);

    echo "\n== 3. 會議開始 ==\n";
    $post('meeting.started', 'meeting.started');
    check('課次寫入 UUID', $uuid, $db->single('SELECT less_zoom_uuid FROM fsl_course_lessons WHERE less_id = ?', [$less[1]]));
    check('梯次狀態 = 進行中', 1, $db->single('SELECT sess_live_status FROM fsl_course_sessions WHERE sess_id = ?', [$sessId]));

    echo "\n== 4. 進出事件 ==\n";
    $a = ['registrant_id' => "TEST-A-{$meetingId}"];
    $b = ['email' => "b{$meetingId}@example.com"]; // 只靠 Email 對應
    $join('A 加入', 0, 'p1', $a);
    $join('A 加入（重送）', 0, 'p1', $a);
    $join('A 第二裝置加入', 10, 'p2', $a);
    $leave('A 第一裝置離開', 30, 'p1', $a);
    $leave('A 離開（重送）', 30, 'p1', $a);
    $leave('A 亂序：離開先到', 50, 'p3', $a);
    $join('A 亂序：加入後到', 40, 'p3', $a);
    $join('B 加入', 5, 'p4', $b);
    $leave('B 離開', 25, 'p4', $b);
    $join('主持人加入（應忽略）', 0, 'host', ['email' => 'host@example.com']);
    check('進出紀錄筆數（重送不重複）', 4, $db->single(
        'SELECT COUNT(*) FROM fsl_zoom_attend_logs WHERE less_id = ?', [$less[1]]));

    echo "\n== 5. 會議結束 ==\n";
    $post('meeting.ended', 'meeting.ended', ['end_time' => $utc(60)]);
    $post('meeting.ended（重送）', 'meeting.ended', ['end_time' => $utc(60)]);

    $expect = ['A' => [2, 3600, $local(0), $local(60)], 'B' => [2, 1200, $local(5), $local(25)], 'C' => [4, 0, '', '']];
    foreach ($expect as $key => [$status, $secs, $in, $out]) {
        $att = $db->row('SELECT * FROM fsl_course_attendances WHERE enr_id = ? AND less_id = ?', [$enr[$key], $less[1]]);
        $sum = $db->row('SELECT * FROM fsl_course_enrolls WHERE enr_id = ?', [$enr[$key]]);
        check("{$key} 出席狀態", $status, $att['att_status'] ?? '無紀錄');
        check("{$key} 在線秒數", $secs, $att['att_seconds'] ?? '無紀錄');
        check("{$key} 簽到時間", $in, $att['att_checkin_at'] ?? '');
        check("{$key} 簽退時間", $out, $att['att_checkout_at'] ?? '');
        check("{$key} 報名表狀態", $status, $sum['enr_attend_status']);
        check("{$key} 報名表秒數", $secs, $sum['enr_attend_seconds']);
        check("{$key} 完成堂數", $status === 2 ? 1 : 0, $sum['enr_done_lessons']);
    }
    check('D（已取消）不記缺席', 0, $db->single('SELECT COUNT(*) FROM fsl_course_attendances WHERE enr_id = ?', [$enr['D']]));
    check('尚有下一堂，梯次狀態 = 0', 0, $db->single('SELECT sess_live_status FROM fsl_course_sessions WHERE sess_id = ?', [$sessId]));

    echo "\n== 6. 錄影完成 ==\n";
    $rec = 'https://zoom.us/rec/share/TEST';
    $post('recording.completed', 'recording.completed', ['share_url' => $rec, 'password' => 'Ab12cd']);
    $row = $db->row('SELECT less_rec_url, less_rec_passcode FROM fsl_course_lessons WHERE less_id = ?', [$less[1]]);
    check('課次錄影連結', $rec, $row['less_rec_url']);
    check('課次錄影密碼', 'Ab12cd', $row['less_rec_passcode']);
    check('梯次錄影連結', $rec, $db->single('SELECT sess_rec_url FROM fsl_course_sessions WHERE sess_id = ?', [$sessId]));
} catch (Throwable $e) {
    $fail++;
    echo "\n[中斷] " . $e->getMessage() . "\n";
} finally {
    if ($keep) {
        echo "\n假資料已保留：sess_id = {$sessId}\n";
    } elseif ($sessId) {
        // 只刪除本次建立的資料
        foreach ($enr as $id) {
            $db->query('DELETE FROM fsl_zoom_attend_logs WHERE enr_id = ?', [$id]);
            $db->query('DELETE FROM fsl_course_attendances WHERE enr_id = ?', [$id]);
            $db->query('DELETE FROM fsl_course_enrolls WHERE enr_id = ?', [$id]);
        }
        $db->query('DELETE FROM fsl_course_lessons WHERE sess_id = ?', [$sessId]);
        $db->query('DELETE FROM fsl_course_sessions WHERE sess_id = ?', [$sessId]);
        echo "\n假資料已清除。\n";
    }
}

echo "\n結果：通過 {$pass} 項，失敗 {$fail} 項\n";
if ($isCli) {
    exit($fail ? 1 : 0);
}
