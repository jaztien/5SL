<?php
/**
 * 5sladmin/includeFiles/course_lessons.inc.php
 * 課次與課前提醒同步：以 (sess_id, less_no) 更新，保留 less_id、Zoom 欄位、錄影與出席紀錄。
 * 沿用原本的 _fn_calc_course_schedule()。
 */

function _fn_generate_course_lessons($courseId, $sessId, $courseTitle, $sessData)
{
	return _fn_sync_course_lessons($courseId, $sessId, $courseTitle, $sessData, true);
}

/**
 * @param bool $resetTimes true = 依梯次排程重設上課時間（新增或整梯改期）；
 *                         false = 保留現有時間（切換狀態、改名稱，避免蓋掉單堂改期）
 * @return int 有效課次數
 */
function _fn_sync_course_lessons($courseId, $sessId, $courseTitle, $sessData, bool $resetTimes = false)
{
	if ($courseId <= 0 || $sessId <= 0 || empty($sessData['sess_startdate'])) return 0;

	$rows = [];
	foreach (DB->query("SELECT * FROM fsl_course_lessons WHERE sess_id = ?", [(int)$sessId]) as $r) {
		$rows[(int)$r['less_no']] = $r;
	}

	// 停開或刪除：只移除尚未發送的提醒，課次保留
	if (in_array((int)($sessData['sess_status'] ?? 1), [0, 9], true)) {
		foreach ($rows as $r) _fn_drop_lesson_reminder((int)$r['less_id']);
		return 0;
	}

	$calc = _fn_calc_course_schedule(
		$sessData['sess_startdate'],
		$sessData['sess_starttime'] ?? '09:00',
		$sessData['sess_onweek'] ?? '',
		$sessData['sess_lesson'] ?? 1,
		$sessData['sess_duration'] ?? 60
	);
	$total   = count($calc['sessions']);
	$batchNo = (int)($sessData['sess_batch'] ?? 1);
	$subName = !empty($sessData['sess_altname']) ? $sessData['sess_altname'] : "第{$batchNo}梯次";
	$locStr  = trim((string)($sessData['sess_location'] ?? '')) ?: '線上視訊會議室';
	$count   = 0;

	foreach ($calc['sessions'] as $item) {
		$no    = (int)$item['lesson_no'];
		$old   = $rows[$no] ?? null;
		$title = "{$courseTitle} ({$subName}" . ($total > 1 ? " 第{$no}/{$total}堂" : '') . ')';
		unset($rows[$no]);
		$count++;

		// 已上課或延期的紀錄不動
		if ($old && (int)$old['less_status'] !== 9
			&& ((int)$old['less_status'] >= 2 || !empty($old['less_zoom_uuid']))) {
			continue;
		}

		$data = ['less_title' => $title, 'less_location' => $locStr, 'less_status' => 1];
		if (!$old || $resetTimes || (int)$old['less_status'] === 9) {
			$data['less_start_at'] = $item['start_at'];
			$data['less_end_at']   = $item['end_at'];
		}

		if ($old) {
			$lessId = (int)$old['less_id'];
			DB->update('fsl_course_lessons', $data, ['less_id' => $lessId]);
		} else {
			DB->insert('fsl_course_lessons', $data + [
				'course_id' => (int)$courseId, 'sess_id' => (int)$sessId, 'less_no' => $no,
			]);
			$lessId = (int)DB->lastInsertId();
		}

		_fn_save_lesson_reminder((int)$courseId, $lessId, $title,
			$data['less_start_at'] ?? $old['less_start_at']);
	}

	// 堂數減少：多出來且未上課的課次標記刪除
	foreach ($rows as $r) {
		if ((int)$r['less_status'] === 1 && empty($r['less_zoom_uuid'])) {
			DB->update('fsl_course_lessons', ['less_status' => 9], ['less_id' => (int)$r['less_id']]);
			_fn_drop_lesson_reminder((int)$r['less_id']);
		}
	}
	return $count;
}

function _fn_drop_lesson_reminder(int $lessId): void
{
	DB->query("DELETE FROM fsl_schedules
	            WHERE sch_source = 2 AND sch_category = 'remind' AND cses_id = ? AND sch_exec_status = 0", [$lessId]);
}

/** 每堂一筆課前一天提醒；已發送且時間未變者不重發 */
function _fn_save_lesson_reminder(int $courseId, int $lessId, string $title, string $startAt): void
{
	if (strtotime($startAt) <= time()) return;

	$remindAt = date('Y-m-d H:i:s', strtotime($startAt . ' -1 day'));
	$old = DB->row("SELECT sch_id, sch_exec_status, sch_trigger_at FROM fsl_schedules
	                 WHERE sch_source = 2 AND cses_id = ?", [$lessId]);
	if ($old && (int)$old['sch_exec_status'] !== 0 && $old['sch_trigger_at'] === $remindAt) return;

	$data = [
		'sch_source' => 2, 'course_id' => $courseId, 'cses_id' => $lessId,
		'sch_category' => 'remind', 'sch_title' => "【課前提醒】{$title}", 'sch_color' => '#f59e0b',
		'sch_start_at' => $remindAt, 'sch_end_at' => $startAt, 'sch_all_day' => 0,
		'sch_trigger_enable' => 1, 'sch_trigger_at' => $remindAt,
		'sch_target_type' => 2, 'sch_target_ids' => (string)$courseId,
		'sch_channels' => 'noti,email', 'arti_keycode' => 'NOTI_COURSE_START', 'sch_exec_status' => 0,
	];
	if ($old) {
		DB->update('fsl_schedules', $data, ['sch_id' => (int)$old['sch_id']]);
	} else {
		DB->insert('fsl_schedules', $data);
	}
}
