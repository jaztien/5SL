<?php
require_once dirname(__DIR__, 2) . '/5sladmin/includeFiles/cli.init.inc.php';
require_once ADMIN_PATH . 'includeFiles/db.inc.php';

header('Content-Type: application/json; charset=utf-8');

$action     = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));
$assessCode = trim((string)($_POST['assess_code'] ?? $_GET['assess_code'] ?? 'DIAGNOSING_RUT'));
$sessUuid   = trim((string)($_POST['sess_uuid'] ?? ''));
$mbId       = !empty($_SESSION['mbID']) ? (int)$_SESSION['mbID'] : 0;

if ($mbId <= 0) {
    echo json_encode([
        'ok'         => false,
        'need_login' => true,
        'msg'        => '請先登入前台會員帳號後再進行探索',
        'login_url'  => BASE_URL . 'login.php' // 請依貴站實際前台登入頁路徑調整
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$assess = DB->row("SELECT * FROM fsl_assessments WHERE assess_code = ? AND assess_status = 1", [$assessCode]);
if (!$assess) {
    echo json_encode(['ok' => false, 'msg' => '找不到啟用中的評測輔具']);
    exit;
}
$assessId         = (int)$assess['assess_id'];
$transitionRules  = json_decode((string)$assess['transition_rules'], true) ?: [];
$conditionalRules = json_decode((string)$assess['conditional_routes'], true) ?: [];
$systemControls   = json_decode((string)$assess['system_controls'], true) ?: [];

// 載入完整題庫索引（供分支與動態選項運算）
$stages = DB->query("SELECT * FROM fsl_assess_stages WHERE assess_id = ? AND stage_status = 1 ORDER BY stage_sort ASC", [$assessId]);
$stageById = [];
$stageOrder = [];
foreach ($stages as $idx => $s) {
    $stageById[(int)$s['stage_id']] = array_merge($s, ['stage_index' => $idx]);
    $stageOrder[] = $s['stage_code'];
}

$qRows = DB->query("SELECT * FROM fsl_assess_questions WHERE assess_id = ? AND q_status = 1 ORDER BY q_sort ASC", [$assessId]);
$oRows = DB->query(
    "SELECT o.* FROM fsl_assess_options o INNER JOIN fsl_assess_questions q ON o.q_id = q.q_id WHERE q.assess_id = ? AND o.opt_status = 1 ORDER BY o.opt_sort ASC",
    [$assessId]
);

$optsByQid = [];
foreach ($oRows as $o) {
    $optsByQid[(int)$o['q_id']][] = $o;
}

$qMap = [];
foreach ($qRows as $q) {
    $st = $stageById[(int)$q['stage_id']] ?? ['stage_code' => '', 'stage_title' => '', 'stage_index' => 0];
    $q['stage_code']        = $st['stage_code'];
    $q['stage_title']       = $st['stage_title'];
    $q['stage_index']       = $st['stage_index'];
    $q['exclusive_options'] = json_decode((string)$q['exclusive_options'], true) ?: [];
    $q['exclude_options']   = json_decode((string)$q['exclude_options'], true) ?: [];
    $q['next_rules']        = json_decode((string)$q['next_rules'], true) ?: [];
    $q['context_keys']      = json_decode((string)$q['context_keys'], true) ?: [];
    $q['context_from']      = json_decode((string)$q['context_from'], true) ?: [];
    $q['tags']              = json_decode((string)$q['tags'], true) ?: [];
    $q['options']           = $optsByQid[(int)$q['q_id']] ?? [];
    $qMap[$q['q_code']]     = $q;
}

function findOption(array $qMap, string $qCode, ?string $optCode, array $visited = []): ?array {
    if (!$optCode || isset($visited[$qCode]) || !isset($qMap[$qCode])) return null;
    $visited[$qCode] = true;
    foreach ($qMap[$qCode]['options'] as $opt) {
        if ($opt['opt_code'] === $optCode) return $opt;
    }
    return !empty($qMap[$qCode]['options_from'])
        ? findOption($qMap, $qMap[$qCode]['options_from'], $optCode, $visited)
        : null;
}

function getVisibleOptions(array $qMap, array $q, array $answers): array {
    if (empty($q['options_from'])) return $q['options'];
    $srcCode  = $q['options_from'];
    $selected = $answers[$srcCode]['optionIds'] ?? [];
    $excluded = $q['exclude_options'] ?? [];
    $srcOpts  = $qMap[$srcCode]['options'] ?? [];
    $out      = [];
    $letters  = range('A', 'Z');
    foreach ($srcOpts as $opt) {
        if (in_array($opt['opt_code'], $selected, true) && !in_array($opt['opt_code'], $excluded, true)) {
            $opt['opt_letter'] = $letters[count($out)] ?? (string)(count($out) + 1);
            $out[] = $opt;
        }
    }
    return $out;
}

function getAnswerText(array $qMap, array $answers, string $qCode): ?string {
    $ans = $answers[$qCode] ?? null;
    if (!$ans || !empty($ans['skipped']) || empty($ans['optionIds'])) return null;
    $labels = [];
    foreach ($ans['optionIds'] as $oid) {
        $opt = findOption($qMap, $qCode, $oid);
        if ($opt) $labels[] = $opt['opt_text'];
    }
    return !empty($labels) ? implode('、', $labels) : null;
}

function getPrimaryBehaviorId(array $answers): ?string {
    $ans = $answers['L2-Q05'] ?? null;
    if (!$ans) return null;
    if (!empty($ans['primaryOptionId'])) return $ans['primaryOptionId'];
    return (count($ans['optionIds'] ?? []) === 1) ? $ans['optionIds'][0] : null;
}

function resolveSystemNode(string $node, array $answers, array $transitionRules, string $completeNode): ?string {
    if ($node === 'L3-ENTRY') {
        $pb = getPrimaryBehaviorId($answers);
        if (!$pb) return null;
        $rule = $transitionRules['L2-Q06 -> L3-ENTRY'] ?? null;
        return is_string($rule) ? $rule : ($rule["primary_behavior:{$pb}"] ?? null);
    }
    return $node;
}

function resolveNext(array $qMap, string $qCode, array $ans, array $answers, array $transitionRules, array $conditionalRules, string $completeNode): ?string {
    $q = $qMap[$qCode];
    $answers[$qCode] = $ans;

    if (!empty($q['options_from']) && !empty($q['if_none_next']) && count(getVisibleOptions($qMap, $q, $answers)) === 0) {
        return resolveSystemNode($q['if_none_next'], $answers, $transitionRules, $completeNode);
    }
    if (!empty($ans['skipped'])) {
        return !empty($q['next_q_code']) ? resolveSystemNode($q['next_q_code'], $answers, $transitionRules, $completeNode) : null;
    }
    if ($qCode === 'L2-Q02') {
        $sub  = array_values(array_filter($ans['optionIds'] ?? [], fn($id) => $id !== 'A08'));
        $rule = (in_array('A08', $ans['optionIds'] ?? [], true) || count($sub) === 0)
            ? 'uncertain'
            : (count($sub) === 1 ? 'one_substantive' : 'multiple_substantive');
        return $q['next_rules'][$rule] ?? null;
    }
    if ($qCode === 'L4-P01') {
        $p00Choice = $answers['L4-P00']['optionIds'][0] ?? null;
        foreach ($conditionalRules as $r) {
            if (($r['questionId'] ?? '') === 'L4-P01' && ($r['whenAnswer']['optionId'] ?? '') === $p00Choice) {
                return $r['next'] ?? null;
            }
        }
    }
    $firstOptId = $ans['optionIds'][0] ?? null;
    $selOpt     = findOption($qMap, $qCode, $firstOptId);
    $rawTarget  = $selOpt['next_q_code'] ?? $q['next_q_code'] ?? null;
    return $rawTarget ? resolveSystemNode($rawTarget, $answers, $transitionRules, $completeNode) : null;
}

function buildPayload(array $sess, array $assess, array $stages, array $qMap, array $systemControls): array {
    $path    = json_decode((string)$sess['path_json'], true) ?: [$assess['entry_q_code']];
    $answers = json_decode((string)$sess['answers_json'], true) ?: [];
    $curCode = end($path);
    $q       = $qMap[$curCode] ?? $qMap[$assess['entry_q_code']];

    // 自動跳過無可用動態選項的題目（如 L4-W02）
    if ($sess['current_mode'] === 'explore' && !empty($q['options_from']) && !empty($q['if_none_next']) && count(getVisibleOptions($qMap, $q, $answers)) === 0) {
        $curCode = $q['if_none_next'];
        $path[]  = $curCode;
        $q       = $qMap[$curCode];
        DB->update('fsl_assess_sessions', [
            'current_q_code' => $curCode,
            'path_json'      => json_encode($path, JSON_UNESCAPED_UNICODE)
        ], ['sess_id' => $sess['sess_id']]);
    }

    $visibleOpts = getVisibleOptions($qMap, $q, $answers);
    $curAns      = $answers[$curCode] ?? ['optionIds' => []];

    // 組合前答脈絡 (context_keys & context_from)
    $contexts = [];
    foreach ($q['context_keys'] as $ck) {
        if ($ck === 'primary_emotion') {
            $val = getAnswerText($qMap, $answers, 'L2-Q03');
            if (!$val) {
                $b = $answers['L2-Q02']['optionIds'] ?? [];
                if (count($b) === 1 && $b[0] !== 'A08') $val = findOption($qMap, 'L2-Q02', $b[0])['opt_text'] ?? null;
            }
            if ($val) $contexts[] = ['label' => '先前選擇的感受', 'value' => $val];
        } elseif ($ck === 'primary_behavior') {
            $pb  = getPrimaryBehaviorId($answers);
            $val = $pb ? (findOption($qMap, 'L2-Q05', $pb)['opt_text'] ?? null) : null;
            if ($val) $contexts[] = ['label' => '先前選擇的反應', 'value' => $val];
        }
    }
    foreach ($q['context_from'] as $cfCode) {
        $val = getAnswerText($qMap, $answers, $cfCode);
        if ($val) $contexts[] = ['label' => '前一步帶走的發現', 'value' => $val];
    }

    // 替換 {{last_selected_text}}
    $introText = null;
    if (!empty($q['intro_template'])) {
        for ($i = count($path) - 1; $i >= 0; $i--) {
            if ($path[$i] !== $curCode) {
                $lt = getAnswerText($qMap, $answers, $path[$i]);
                if ($lt) {
                    $introText = str_replace('{{last_selected_text}}', $lt, $q['intro_template']);
                    break;
                }
            }
        }
    }

    // 歷史軌跡列表
    $history = [];
    foreach ($path as $pCode) {
        $pq = $qMap[$pCode];
        $history[] = [
            'q_code'     => $pCode,
            'q_text'     => $pq['q_text'],
            'ans_text'   => getAnswerText($qMap, $answers, $pCode) ?? (!empty($answers[$pCode]['skipped']) ? '已跳過' : '正在回答'),
            'is_current' => ($pCode === $curCode)
        ];
    }

    // 向光小行動卡資料（完成時使用）
    $actionCard = null;
    if ($sess['current_mode'] === 'complete') {
        $l5Sel    = $answers['L5-Q01']['optionIds'][0] ?? null;
        $actQCode = $l5Sel ? (findOption($qMap, 'L5-Q01', $l5Sel)['next_q_code'] ?? null) : null;
        $actionCard = [
            'perspective'    => getAnswerText($qMap, $answers, 'L4-END'),
            'actionCategory' => $actQCode ? ($qMap[$actQCode]['action_category'] ?? null) : null,
            'action'         => getAnswerText($qMap, $answers, 'L5-L05') ?? ($actQCode ? getAnswerText($qMap, $answers, $actQCode) : null),
            'timing'         => getAnswerText($qMap, $answers, 'L5-Q04'),
            'support'        => getAnswerText($qMap, $answers, 'L5-Q05'),
            'reminder'       => getAnswerText($qMap, $answers, 'L5-Q06'),
        ];
    }

    $oppCtrl = $systemControls['opponentPerspectiveSkip'] ?? ['questionIds' => [], 'label' => '', 'next' => ''];

    return [
        'ok'          => true,
        'sess_uuid'   => $sess['sess_uuid'],
        'mode'        => $sess['current_mode'],
        'stage_idx'   => (int)$sess['current_stage_idx'],
        'stages'      => $stages,
        'assess'      => [
            'title'    => $assess['assess_title'],
            'subtitle' => $assess['assess_subtitle'],
            'quote'    => $assess['assess_quote'],
            'intro'    => $assess['assess_intro'],
        ],
        'question'    => [
            'q_code'             => $q['q_code'],
            'q_text'             => $q['q_text'],
            'q_type'             => $q['q_type'],
            'stage_code'         => $q['stage_code'],
            'stage_title'        => $q['stage_title'],
            'stage_index'        => $q['stage_index'],
            'primary_selection'  => $q['primary_selection'],
            'exclusive_options'  => $q['exclusive_options'],
            'allow_skip'         => ((int)$q['allow_skip'] === 1 && !empty($q['next_q_code'])),
            'opp_skip_enabled'   => in_array($q['q_code'], $oppCtrl['questionIds'] ?? [], true),
            'opp_skip_label'     => $oppCtrl['label'] ?? '跳過對方視角',
            'reminder_text'      => $q['reminder_text'],
            'answer_status_text' => $q['answer_status_text'],
            'note'               => ((int)$q['suppress_source_note'] === 1) ? null : $q['note'],
            'max_loop_attempts'  => (int)$q['max_loop_attempts'],
            'intro_text'         => $introText,
            'contexts'           => $contexts,
            'options'            => $visibleOpts,
        ],
        'answer'      => $curAns,
        'history'     => $history,
        'action_card' => $actionCard
    ];
}

// --- API 路由分派 ---
if ($action === 'init') {
    $sess = DB->row(
        "SELECT * FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status = 1 ORDER BY updated_at DESC, sess_id DESC LIMIT 1",
        [$mbId, $assessId]
    );
    if (!$sess) {
        $uuid = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
        DB->insert('fsl_assess_sessions', [
            'sess_uuid'         => $uuid,
            'assess_id'         => $assessId,
            'mb_id'             => $mbId,
            'current_mode'      => 'welcome',
            'current_stage_idx' => 0,
            'current_q_code'    => $assess['entry_q_code'],
            'path_json'         => json_encode([$assess['entry_q_code']], JSON_UNESCAPED_UNICODE),
            'answers_json'      => json_encode(new stdClass()),
            'sess_status'       => 1
        ]);
        $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ?", [$uuid]);
    }
    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

$sess = null;
if ($action !== 'restart') {
    if ($sessUuid !== '') {
        $sess = DB->row(
            "SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ? AND mb_id = ? AND assess_id = ?",
            [$sessUuid, $mbId, $assessId]
        );
    }
    if (!$sess) {
        $sess = DB->row(
            "SELECT * FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? ORDER BY updated_at DESC, sess_id DESC LIMIT 1",
            [$mbId, $assessId]
        );
    }
    if (!$sess) {
        echo json_encode(['ok' => false, 'msg' => '找不到您的探索紀錄，請重新開始探索']);
        exit;
    }
}


if ($action === 'set_mode') {
    $newMode = trim((string)($_POST['mode'] ?? 'explore'));
    $sIdx    = isset($_POST['stage_idx']) ? (int)$_POST['stage_idx'] : (int)$sess['current_stage_idx'];
    DB->update('fsl_assess_sessions', ['current_mode' => $newMode, 'current_stage_idx' => $sIdx], ['sess_id' => $sess['sess_id']]);
    $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_id = ?", [$sess['sess_id']]);
    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'submit_step') {
    $stepType  = trim((string)($_POST['step_type'] ?? 'answer')); // answer | skip | opp_skip
    $qCode     = trim((string)($_POST['q_code'] ?? ''));
    $optIds    = $_POST['option_ids'] ?? [];
    if (!is_array($optIds)) $optIds = [];
    $primaryId = trim((string)($_POST['primary_option_id'] ?? '')) ?: null;

    if (!isset($qMap[$qCode])) {
        echo json_encode(['ok' => false, 'msg' => '題號不存在']);
        exit;
    }

    $q       = $qMap[$qCode];
    $path    = json_decode((string)$sess['path_json'], true) ?: [$assess['entry_q_code']];
    $answers = json_decode((string)$sess['answers_json'], true) ?: [];

    if ($stepType === 'opp_skip') {
        $ansObj   = ['optionIds' => [], 'skipped' => true];
        $nextCode = $systemControls['opponentPerspectiveSkip']['next'] ?? 'L4-END';
    } elseif ($stepType === 'skip') {
        $ansObj   = ['optionIds' => [], 'skipped' => true];
        $nextCode = resolveNext($qMap, $qCode, $ansObj, $answers, $transitionRules, $conditionalRules, $assess['complete_node']);
    } else {
        $ansObj   = ['optionIds' => array_values($optIds), 'primaryOptionId' => $primaryId];
        $nextCode = resolveNext($qMap, $qCode, $ansObj, $answers, $transitionRules, $conditionalRules, $assess['complete_node']);
    }

    if (!$nextCode) {
        echo json_encode(['ok' => false, 'msg' => '此分支尚未定義下一題路徑']);
        exit;
    }

    // 組合依點選先後順序排列的字母字串（如依序點選 D->E->A => "DEA"）
    $visOpts   = getVisibleOptions($qMap, $q, $answers);
    $letterMap = [];
    foreach ($visOpts as $vo) {
        $letterMap[$vo['opt_code']] = $vo['opt_letter'];
    }
    $orderedLetters = '';
    foreach ($ansObj['optionIds'] as $oid) {
        $orderedLetters .= ($letterMap[$oid] ?? $oid);
    }

    $maxSeq = (int)DB->single("SELECT COALESCE(MAX(step_seq), 0) FROM fsl_assess_answers WHERE sess_id = ?", [$sess['sess_id']]);
    DB->insert('fsl_assess_answers', [
        'sess_id'              => $sess['sess_id'],
        'step_seq'             => $maxSeq + 1,
        'action_type'          => ($stepType === 'answer') ? 'answer' : 'skip',
        'stage_code'           => $q['stage_code'],
        'q_code'               => $qCode,
        'selected_order_str'   => ($orderedLetters !== '') ? $orderedLetters : null,
        'selected_codes_json'  => json_encode($ansObj['optionIds'], JSON_UNESCAPED_UNICODE),
        'primary_opt_code'     => $primaryId,
        'next_q_code_resolved' => $nextCode,
        'is_superseded'        => 0
    ]);

    $answers[$qCode] = $ansObj;

    if ($nextCode === $assess['complete_node']) {
        DB->update('fsl_assess_sessions', [
            'current_mode' => 'complete',
            'answers_json' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'sess_status'  => 2,
            'completed_at' => date('Y-m-d H:i:s')
        ], ['sess_id' => $sess['sess_id']]);
    } else {
        $nextQ       = $qMap[$nextCode];
        $curStageIdx = (int)$q['stage_index'];
        $nxtStageIdx = (int)$nextQ['stage_index'];
        $path[]      = $nextCode;
        $nextMode    = ($nxtStageIdx > $curStageIdx) ? 'stage-intro' : 'explore';

        DB->update('fsl_assess_sessions', [
            'current_mode'      => $nextMode,
            'current_stage_idx' => $nxtStageIdx,
            'current_q_code'    => $nextCode,
            'path_json'         => json_encode($path, JSON_UNESCAPED_UNICODE),
            'answers_json'      => json_encode($answers, JSON_UNESCAPED_UNICODE)
        ], ['sess_id' => $sess['sess_id']]);
    }

    $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_id = ?", [$sess['sess_id']]);
    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'rewind') {
    $targetQ = trim((string)($_POST['target_q_code'] ?? ''));
    $path    = json_decode((string)$sess['path_json'], true) ?: [];
    $idx     = array_search($targetQ, $path, true);
    if ($idx === false) {
        echo json_encode(['ok' => false, 'msg' => '無效的回推題號']);
        exit;
    }

    $droppedCodes = array_slice($path, $idx + 1);
    $newPath      = array_slice($path, 0, $idx + 1);
    $answers      = json_decode((string)$sess['answers_json'], true) ?: [];
    $newAnswers   = array_intersect_key($answers, array_flip($newPath));

    // 標記被回推清除的下游明細為 is_superseded = 1
    if (!empty($droppedCodes)) {
        $placeholders = implode(',', array_fill(0, count($droppedCodes), '?'));
        DB->query(
            "UPDATE fsl_assess_answers SET is_superseded = 1 WHERE sess_id = ? AND q_code IN ({$placeholders})",
            array_merge([$sess['sess_id']], $droppedCodes)
        );
    }

    $tq = $qMap[$targetQ];
    DB->update('fsl_assess_sessions', [
        'current_mode'      => 'explore',
        'current_stage_idx' => (int)$tq['stage_index'],
        'current_q_code'    => $targetQ,
        'path_json'         => json_encode($newPath, JSON_UNESCAPED_UNICODE),
        'answers_json'      => json_encode($newAnswers, JSON_UNESCAPED_UNICODE),
        'sess_status'       => 1
    ], ['sess_id' => $sess['sess_id']]);

    $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_id = ?", [$sess['sess_id']]);
    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'restart') {
    // 將該會員先前進行中的紀錄標記為已結束 (sess_status = 0)，確保每位會員同時只有一筆進行中紀錄
    DB->query(
        "UPDATE fsl_assess_sessions SET sess_status = 0 WHERE mb_id = ? AND assess_id = ? AND sess_status = 1",
        [$mbId, $assessId]
    );

    $uuid = sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
    DB->insert('fsl_assess_sessions', [
        'sess_uuid'         => $uuid,
        'assess_id'         => $assessId,
        'mb_id'             => $mbId,
        'current_mode'      => 'stage-intro',
        'current_stage_idx' => 0,
        'current_q_code'    => $assess['entry_q_code'],
        'path_json'         => json_encode([$assess['entry_q_code']], JSON_UNESCAPED_UNICODE),
        'answers_json'      => json_encode(new stdClass()),
        'sess_status'       => 1
    ]);
    $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ?", [$uuid]);
    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['ok' => false, 'msg' => '未知的操作指令']);
