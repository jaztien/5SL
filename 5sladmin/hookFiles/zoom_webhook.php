<?php
/**
 * 5sladmin/hookFiles/zoom_webhook.php
 * Zoom Webhook 接收程式（PHP 8.3 + PDO MySQL）
 *
 * 訂閱事件：meeting.started、meeting.ended、meeting.participant_joined、
 *           meeting.participant_left、recording.completed
 * 資料庫時間一律以 Asia/Taipei 儲存。
 */
declare(strict_types=1);

ini_set('display_errors', '0');
const TZ = 'Asia/Taipei';

function respond(int $code, array $body = []): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body ?: ['status' => $code]);
    exit;
}

/* ---------- 1. 接收與簽章驗證 ---------- */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405);
}

$secretsFile = __DIR__ . '/../includeFiles/secrets.inc.php';
if (is_file($secretsFile)) {
    require_once $secretsFile;
}
if (!defined('ZOOM_SECRETTOKEN') || ZOOM_SECRETTOKEN === '') {
    error_log('[ZoomHook] 讀不到 ZOOM_SECRETTOKEN');
    respond(500);
}

$raw       = (string)file_get_contents('php://input');
$timestamp = (string)($_SERVER['HTTP_X_ZM_REQUEST_TIMESTAMP'] ?? '');
$signature = (string)($_SERVER['HTTP_X_ZM_SIGNATURE'] ?? '');
$expected  = 'v0=' . hash_hmac('sha256', "v0:{$timestamp}:{$raw}", ZOOM_SECRETTOKEN);

if (!ctype_digit($timestamp)
    || abs(time() - (int)$timestamp) > 300   // 防重放
    || !hash_equals($expected, $signature)) {
    error_log('[ZoomHook] 簽章驗證失敗');
    respond(401);
}

$data  = json_decode($raw, true);
$event = (string)($data['event'] ?? '');

// Zoom 後台按「Validate」時的握手
if ($event === 'endpoint.url_validation') {
    $plain = (string)($data['payload']['plainToken'] ?? '');
    respond(200, [
        'plainToken'     => $plain,
        'encryptedToken' => hash_hmac('sha256', $plain, ZOOM_SECRETTOKEN),
    ]);
}

$handled = ['meeting.started', 'meeting.ended', 'meeting.participant_joined',
            'meeting.participant_left', 'recording.completed'];
if (!in_array($event, $handled, true)) {
    respond(200);
}

/* ---------- 2. 共用函式 ---------- */

/** Zoom 的 UTC 時間轉台北時間 */
function toTaipei(?string $iso): ?string
{
    if (!$iso) {
        return null;
    }
    return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone(TZ))->format('Y-m-d H:i:s');
}

/** 先比 UUID，再用會議 ID + 最接近的上課時間（前後 12 小時內） */
function findLesson(DB $db, string $meetingId, string $uuid, ?string $startAt): ?array
{
    $base = 'SELECT l.less_id, l.sess_id, l.less_start_at, s.sess_batchmode
               FROM fsl_course_lessons l
               JOIN fsl_course_sessions s ON s.sess_id = l.sess_id ';

    if ($uuid !== '') {
        $row = $db->row($base . 'WHERE l.less_zoom_uuid = ? AND l.less_status <> 9 LIMIT 1', [$uuid]);
        if ($row) {
            return $row;
        }
    }
    if ($meetingId === '' || $startAt === null) {
        return null;
    }

    return $db->row($base . '
        WHERE l.less_status <> 9
          AND (l.less_zoom_id = ? OR s.sess_meetingid = ?)
          AND ABS(TIMESTAMPDIFF(SECOND, l.less_start_at, ?)) <= 43200
        ORDER BY ABS(TIMESTAMPDIFF(SECOND, l.less_start_at, ?))
        LIMIT 1', [$meetingId, $meetingId, $startAt, $startAt]) ?: null;
}

function findEnrollment(DB $db, int $sessId, string $registrantId, string $email): ?int
{
    foreach (['enr_zoom_registrant_id' => $registrantId, 'enr_zoom_email' => $email] as $column => $value) {
        if ($value === '') {
            continue;
        }
        $id = $db->single("SELECT enr_id FROM fsl_course_enrolls
                           WHERE sess_id = ? AND {$column} = ? AND enr_status <> 0 LIMIT 1",
                    [$sessId, $value]);
        if ($id !== false) {
            return (int)$id;
        }
    }
    return null;
}

/** 依進出紀錄重算逐堂出席（重疊時段不重複計算，例如手機與電腦同時在線） */
function recalcAttendance(DB $db, int $enrId, int $lessId): void
{
    $rows = $db->query('SELECT log_join_at, log_leave_at FROM fsl_zoom_attend_logs
                         WHERE enr_id = ? AND less_id = ? AND log_join_at IS NOT NULL
                         ORDER BY log_join_at', [$enrId, $lessId]);
    if (!$rows) {
        return;
    }

    $seconds = 0;
    $coveredTo = 0;
    $checkout = null;
    $online = false;

    foreach ($rows as $r) {
        if ($r['log_leave_at'] === null) {
            $online = true;
            continue;
        }
        $from = max(strtotime($r['log_join_at']), $coveredTo);
        $to   = strtotime($r['log_leave_at']);
        if ($to > $from) {
            $seconds  += $to - $from;
            $coveredTo = $to;
        }
        $checkout = max($checkout ?? '', $r['log_leave_at']);
    }

    $db->query('UPDATE fsl_course_attendances
                   SET att_status = ?, att_checkin_at = ?, att_checkout_at = ?, att_seconds = ?
                 WHERE enr_id = ? AND less_id = ?',
        [$online ? 1 : 2, $rows[0]['log_join_at'], $online ? null : $checkout, $seconds, $enrId, $lessId]);
}

/** 把逐堂資料彙總回報名表 */
function syncEnrollment(DB $db, int $enrId, int $lessId): void
{
    $att = $db->row('SELECT att_status, att_checkin_at, att_checkout_at
                         FROM fsl_course_attendances WHERE enr_id = ? AND less_id = ?',
                 [$enrId, $lessId]);
    $sum = $db->row('SELECT COALESCE(SUM(att_seconds), 0) AS secs, COALESCE(SUM(att_status = 2), 0) AS done
                         FROM fsl_course_attendances WHERE enr_id = ?', [$enrId]);

    $db->query('UPDATE fsl_course_enrolls
                   SET enr_attend_status = ?, enr_checkin_at = ?, enr_checkout_at = ?,
                       enr_attend_seconds = ?, enr_done_lessons = GREATEST(enr_done_lessons, ?),
                       enr_last_watched = COALESCE(?, enr_last_watched)
                 WHERE enr_id = ?',
        [$att['att_status'], $att['att_checkin_at'], $att['att_checkout_at'],
         $sum['secs'], $sum['done'], $att['att_checkin_at'], $enrId]);
}

/* ---------- 3. 事件處理 ---------- */

function handleParticipant(DB $db, array $lesson, array $p, bool $joined): void
{
    $time = toTaipei($p[$joined ? 'join_time' : 'leave_time'] ?? null);
    $enrId = findEnrollment($db, (int)$lesson['sess_id'],
        (string)($p['registrant_id'] ?? ''), (string)($p['email'] ?? ''));

    if ($time === null || $enrId === null) {
        // 主持人、助教或無法辨識者；不記錄個資
        error_log("[ZoomHook] 無法對應學員 less_id={$lesson['less_id']}");
        return;
    }
    $lessId = (int)$lesson['less_id'];
    $uuid   = (string)($p['participant_uuid'] ?? $p['user_id'] ?? '');

    // 同時作為列鎖，讓同一學員的事件依序處理
    $db->query('INSERT INTO fsl_course_attendances (enr_id, less_id) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE att_id = att_id', [$enrId, $lessId]);

    $key    = [$enrId, $lessId, $uuid];
    $where  = 'enr_id = ? AND less_id = ? AND participant_uuid = ?';
    $column = $joined ? 'log_join_at' : 'log_leave_at';

    // Zoom 重送的相同事件直接略過
    $exists = $db->single("SELECT 1 FROM fsl_zoom_attend_logs WHERE {$where} AND {$column} = ?",
        [...$key, $time]);

    if (!$exists) {
        // 配對另一半（事件可能不按順序到達）
        $match = $joined
            ? 'log_join_at IS NULL AND log_leave_at >= ? ORDER BY log_leave_at'
            : 'log_leave_at IS NULL AND log_join_at <= ? ORDER BY log_join_at DESC';
        $logId = $db->single("SELECT log_id FROM fsl_zoom_attend_logs WHERE {$where} AND {$match} LIMIT 1",
            [...$key, $time]);

        if ($logId !== false) {
            $db->query("UPDATE fsl_zoom_attend_logs SET {$column} = ? WHERE log_id = ?", [$time, $logId]);
        } else {
            $db->query("INSERT INTO fsl_zoom_attend_logs (enr_id, less_id, participant_uuid, {$column})
                        VALUES (?, ?, ?, ?)", [...$key, $time]);
        }
    }

    recalcAttendance($db, $enrId, $lessId);
    syncEnrollment($db, $enrId, $lessId);
}

function handleEnded(DB $db, array $lesson, ?string $endAt): void
{
    if ($endAt === null) {
        return;
    }
    $lessId = (int)$lesson['less_id'];

    // 沒收到離開事件者，以會議結束時間簽退
    $open = $db->column('SELECT DISTINCT enr_id FROM fsl_zoom_attend_logs
                         WHERE less_id = ? AND log_leave_at IS NULL', [$lessId]);
    $db->query('UPDATE fsl_zoom_attend_logs SET log_leave_at = ?
                 WHERE less_id = ? AND log_leave_at IS NULL', [$endAt, $lessId]);
    foreach ($open as $enrId) {
        recalcAttendance($db, (int)$enrId, $lessId);
        syncEnrollment($db, (int)$enrId, $lessId);
    }

    // 標記為已上完，避免之後編輯梯次時被改動
    if (strtotime($endAt) >= strtotime($lesson['less_start_at']) + 900) {
        $db->query('UPDATE fsl_course_lessons SET less_status = 2 WHERE less_id = ?', [$lessId]);
    }

    // 純線上課才自動記缺席；開課不到 15 分鐘就結束視為測試
    if ((int)$lesson['sess_batchmode'] === 1
        && strtotime($endAt) >= strtotime($lesson['less_start_at']) + 900) {
        $absent = $db->column('SELECT e.enr_id FROM fsl_course_enrolls e
                               WHERE e.sess_id = ? AND e.enr_status IN (1, 2) AND e.enr_pay_status IN (1, 2)
                                 AND NOT EXISTS (SELECT 1 FROM fsl_course_attendances a
                                                  WHERE a.enr_id = e.enr_id AND a.less_id = ?)',
                        [$lesson['sess_id'], $lessId]);
        foreach ($absent as $enrId) {
            $db->query('INSERT IGNORE INTO fsl_course_attendances (enr_id, less_id, att_status)
                        VALUES (?, ?, 4)', [$enrId, $lessId]);
            syncEnrollment($db, (int)$enrId, $lessId);
        }
    }

    // 還有下一堂就回到 0，否則歸檔
    $remaining = $db->single('SELECT COUNT(*) FROM fsl_course_lessons WHERE sess_id = ? AND less_start_at > ?',
        [$lesson['sess_id'], $lesson['less_start_at']]);
    $db->query('UPDATE fsl_course_sessions SET sess_live_status = ? WHERE sess_id = ?',
        [$remaining > 0 ? 0 : 2, $lesson['sess_id']]);
}

/* ---------- 4. 執行 ---------- */

try {
    // 沿用全站資料庫連線（不可引用 init.inc.php，它需要管理員登入）
    require_once __DIR__ . '/../includeFiles/db.inc.php';
    $db = DB;

    // READ COMMITTED：取得列鎖後能讀到其他請求剛寫入的資料
    $db->query('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

    $obj    = $data['payload']['object'] ?? [];
    $uuid   = (string)($obj['uuid'] ?? '');
    $lesson = findLesson($db, (string)($obj['id'] ?? ''), $uuid, toTaipei($obj['start_time'] ?? null));

    if ($lesson === null) {
        error_log("[ZoomHook] 找不到課次 event={$event} meeting=" . ($obj['id'] ?? '?'));
        respond(200);
    }

    $db->beginTransaction();

    switch ($event) {
        case 'meeting.started':
            $db->query('UPDATE fsl_course_lessons SET less_zoom_uuid = ? WHERE less_id = ?',
                [$uuid, $lesson['less_id']]);
            $db->query('UPDATE fsl_course_sessions SET sess_live_status = 1 WHERE sess_id = ?',
                [$lesson['sess_id']]);
            break;

        case 'meeting.participant_joined':
        case 'meeting.participant_left':
            handleParticipant($db, $lesson, $obj['participant'] ?? [], $event === 'meeting.participant_joined');
            break;

        case 'meeting.ended':
            handleEnded($db, $lesson, toTaipei($obj['end_time'] ?? null));
            break;

        case 'recording.completed':
            $url  = (string)($obj['share_url'] ?? '');
            $pass = mb_substr((string)($obj['password'] ?? ''), 0, 32);
            if ($url !== '') {
                $db->query('UPDATE fsl_course_lessons SET less_rec_url = ?, less_rec_passcode = ?
                             WHERE less_id = ?', [$url, $pass, $lesson['less_id']]);
                $db->query('UPDATE fsl_course_sessions SET sess_rec_url = ?, sess_rec_passcode = ?
                             WHERE sess_id = ?', [$url, $pass, $lesson['sess_id']]);
            }
            break;
    }

    $db->commit();
    respond(200);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log("[ZoomHook] {$event}: " . $e->getMessage());
    respond(500); // 讓 Zoom 稍後重送
}
