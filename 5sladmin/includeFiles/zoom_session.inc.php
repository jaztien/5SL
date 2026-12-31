<?php
/**
 * 5sladmin/includeFiles/zoom_session.inc.php
 * 開課梯次與 Zoom 會議同步（需先載入 db.inc.php）
 */
require_once __DIR__ . '/../classFiles/ZoomManager.class.php';

function fn_zoom_client(): ZoomUltimateCourseManager
{
    return new ZoomUltimateCourseManager(ZOOM_CLIENTID, ZOOM_CLIENTSECRET, ZOOM_ACCOUNTID);
}

/** 檢查排程是否能建立 Zoom 會議；回傳錯誤訊息，通過回傳空字串 */
function fn_zoom_check_schedule(string $startDate, int $lessons, string $onweek): string
{
    if ($lessons <= 1) {
        return '';
    }
    $days = array_filter(explode(',', $onweek), fn($d) => trim($d) !== '');
    // 未選上課日時，與 _fn_calc_course_schedule 一致，沿用開課日的星期
    if ($days && !in_array((int)date('w', strtotime($startDate)), array_map('intval', $days), true)) {
        return '開課日期必須是所選上課日的其中一天！';
    }
    return $lessons > 60 ? 'Zoom 週期會議最多 60 堂！' : '';
}

/**
 * 尚無會議就建立，已有會議就更新時間，最後回寫梯次與課次。
 * 必須在課次產生之後呼叫。失敗丟例外。
 */
function fn_zoom_sync_session(int $sessID, ?object $zoom = null): void
{
    $s = DB->row('SELECT s.*, c.course_title FROM fsl_course_sessions s
                    JOIN fsl_courses c ON c.course_id = s.course_id
                   WHERE s.sess_id = ?', [$sessID]);
    if (!$s || (int)$s['sess_batchmode'] === 0) {
        return; // 實體課不建會議
    }
    $zoom ??= fn_zoom_client();

    $lessons = max(1, (int)$s['sess_lesson']);
    $type    = $lessons > 1 ? 8 : 2;
    $topic   = $s['course_title'] . ' 第' . $s['sess_batch'] . '梯次';
    $start   = $s['sess_startdate'] . 'T' . date('H:i:s', strtotime($s['sess_starttime'] ?: '14:00:00'));

    $recurrence = $type === 8 ? [
        'type'            => 2, // 每週
        'repeat_interval' => 1,
        'weekly_days'     => implode(',', array_map(fn($d) => (int)$d + 1,
            array_filter(array_map('trim', explode(',', (string)$s['sess_onweek'])), 'is_numeric')
                ?: [date('w', strtotime($s['sess_startdate']))])),
        'end_times'       => $lessons,
    ] : null;

    $meetingId = (string)($s['sess_meetingid'] ?? '');

    if ($meetingId === '') {
        $options = [
            'start_time'       => $start,
            'duration'         => (int)$s['sess_duration'],
            'mute_upon_entry'  => (bool)($s['sess_muteentry'] ?? true),
            'watermark'        => (bool)($s['sess_watermark'] ?? false),
            'require_zoom_login' => (bool)($s['sess_watermark'] ?? false), // 浮水印需登入
            'join_before_host' => (bool)($s['sess_beforehost'] ?? false),
            'jbh_time'         => (int)($s['sess_jbhtime'] ?? 0),
            'auto_recording'   => 'cloud',
        ];
        if ($type === 8) {
            $options['recurrence']        = $recurrence;
            $options['registration_type'] = 1;
        }
        $m = $zoom->createCourse($topic, $type, $options, (bool)($s['sess_secured'] ?? false));
        $meetingId = (string)$m['id'];

        DB->query('UPDATE fsl_course_sessions
                      SET sess_meetingid = ?, sess_passcode = ?, sess_join_url = ?
                    WHERE sess_id = ?',
            [$meetingId, $m['password'] ?? null, $m['join_url'] ?? null, $sessID]);
    } else {
        $data = ['topic' => $topic, 'start_time' => $start, 'duration' => (int)$s['sess_duration']];
        if ($type === 8) {
            $data['recurrence'] = $recurrence;
        }
        $zoom->updateCourse($meetingId, $data);
        $m = $type === 8 ? $zoom->getMeeting($meetingId) : [];
    }

    // 回寫課次
    DB->query('UPDATE fsl_course_lessons SET less_zoom_id = ?, less_zoom_occurrence_id = NULL
                WHERE sess_id = ? AND less_status <> 9', [$meetingId, $sessID]);

    foreach ($m['occurrences'] ?? [] as $i => $o) {
        DB->query('UPDATE fsl_course_lessons SET less_zoom_occurrence_id = ?
                    WHERE sess_id = ? AND less_no = ?', [$o['occurrence_id'], $sessID, $i + 1]);
    }
}

/** 刪除梯次的 Zoom 會議；Zoom 上已不存在則視為成功 */
function fn_zoom_delete_session(int $sessID, ?object $zoom = null): void
{
    $meetingId = (string)DB->single('SELECT sess_meetingid FROM fsl_course_sessions WHERE sess_id = ?', [$sessID]);
    if ($meetingId === '') {
        return;
    }
    try {
        ($zoom ?? fn_zoom_client())->deleteCourse($meetingId);
    } catch (ZoomApiException $e) {
        if ($e->getCode() !== 404) {
            throw $e;
        }
    }
    DB->query('UPDATE fsl_course_sessions SET sess_meetingid = NULL, sess_passcode = NULL, sess_join_url = NULL
                WHERE sess_id = ?', [$sessID]);
}
