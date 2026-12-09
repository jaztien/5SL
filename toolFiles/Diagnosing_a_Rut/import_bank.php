<?php
require_once dirname(__DIR__, 2) . '/5sladmin/includeFiles/cli.init.inc.php';
require_once ADMIN_PATH . 'includeFiles/db.inc.php';

if (empty($_SESSION['SESS_AD_ID'])) {
    http_response_code(403);
    exit('請先登入管理後台再執行題庫匯入！');
}

$srcFile = __DIR__ . '/app/source/src/data/question-bank.source.json';
$ovrFile = __DIR__ . '/app/source/src/data/approved-overrides.json';

if (!file_exists($srcFile) || !file_exists($ovrFile)) {
    exit('找不到題庫來源 JSON 檔案，請確認 app/source/src/data/ 目錄存在。');
}

$bank      = json_decode((string)file_get_contents($srcFile), true);
$overrides = json_decode((string)file_get_contents($ovrFile), true);

// 1. 套用 approved-overrides.json 的 questionPatches
$patchMap = [];
foreach ($overrides['questionPatches'] ?? [] as $p) {
    $patchMap[$p['id']] = $p['set'] ?? [];
}
$displayRules = $overrides['displayRules'] ?? [];

$stageMeta = [
    'L1' => ['#F2D990', '有些事情，看似已經過去了，卻仍然牽動著我們的心。', '現在，讓我們先不急著判斷或解決，只是輕輕地把光照向這件事，看看究竟是什麼，讓妳如此在意。', '讓我們從照見開始。', '開始照見'],
    'L2' => ['#8FBFB3', '同一件事情，當我們帶著不同的心情去看，眼前的模樣也可能不同。', '這一次，讓我們試著放下原有的判斷，分清楚實際發生的事，與自己心裡的想法和感受。', '先看見事實，再慢慢看見更多。', '開始看見'],
    'L3' => ['#91B8D8', '當我們開始看清楚一件事，也許就能更理解自己的反應。', '那些情緒、念頭與期待，可能藏著我們真正重視的事情。讓我們再往內走一點，試著看懂自己。', '理解，是另一種溫柔的照見。', '開始看懂'],
    'L4' => ['#D7A7BA', '有時候，困住我們的，不一定只有事情本身，也可能是看待事情的角度。', '現在，讓我們試著換一個位置，看看還有哪些可能尚未被看見。不必否定自己的感受，也不必急著認同別人。', '多一個角度，就多一分選擇的空間。', '開始換位'],
    'L5' => ['#9982C7', '走到這裡，妳已經陪伴自己，看見了這件事的不同面向。', '現在，不必急著做出完美的決定。只要回到自己的心，看看此刻的妳，願意為自己選擇什麼。', '妳可以帶著覺察，走出自己的下一步。', '開始選擇'],
];

// 2. 寫入/更新評測主表
$assessCode = 'DIAGNOSING_RUT';
$exist = DB->row("SELECT assess_id FROM fsl_assessments WHERE assess_code = ?", [$assessCode]);
if ($exist) {
    DB->query("DELETE FROM fsl_assessments WHERE assess_id = ?", [$exist['assess_id']]);
}

DB->insert('fsl_assessments', [
    'assess_code'        => $assessCode,
    'assess_category'    => 'assessment',
    'assess_purpose'     => '心理輔具',
    'assess_title'       => '生命卡點探照燈',
    'assess_subtitle'    => '心，才是真正的探照燈。',
    'assess_quote'       => '光，一直都在妳心裡。',
    'assess_intro'       => '陪自己停下來，照見、看見、看懂、換位，然後為此刻的自己，選擇一小步。',
    'entry_q_code'       => $bank['entry'] ?? 'L1-Q01',
    'complete_node'      => 'L5-END',
    'transition_rules'   => json_encode($bank['transition_rules'] ?? [], JSON_UNESCAPED_UNICODE),
    'conditional_routes' => json_encode($overrides['conditionalRoutes'] ?? [], JSON_UNESCAPED_UNICODE),
    'system_controls'    => json_encode($overrides['systemControls'] ?? [], JSON_UNESCAPED_UNICODE),
    'assess_status'      => 1
]);
$assessId = (int)DB->lastInsertId();

$letters = range('A', 'Z');
$qTotal = 0;
$oTotal = 0;

foreach ($bank['stages'] as $sIdx => $stage) {
    $sCode = $stage['stage'];
    $meta  = $stageMeta[$sCode] ?? ['#dee2e6', '', '', '', '繼續'];
    DB->insert('fsl_assess_stages', [
        'assess_id'     => $assessId,
        'stage_code'    => $sCode,
        'stage_title'   => $stage['stage_name'],
        'stage_color'   => $meta[0],
        'stage_opening' => $meta[1],
        'stage_desc'    => $meta[2],
        'stage_quote'   => $meta[3],
        'stage_cta'     => $meta[4],
        'stage_sort'    => ($sIdx + 1) * 10,
        'stage_status'  => 1
    ]);
    $stageId = (int)DB->lastInsertId();

    foreach ($stage['questions'] as $qIdx => $q) {
        $qCode = $q['id'];
        if (!empty($patchMap[$qCode])) {
            $q = array_merge($q, $patchMap[$qCode]);
        }
        $dRule = $displayRules[$qCode] ?? [];

        DB->insert('fsl_assess_questions', [
            'assess_id'            => $assessId,
            'stage_id'             => $stageId,
            'q_code'               => $qCode,
            'q_text'               => $q['text'],
            'q_type'               => $q['type'] ?? 'single',
            'options_from'         => $q['options_from'] ?? null,
            'next_q_code'          => $q['next'] ?? null,
            'action_category'      => $q['action_category'] ?? null,
            'primary_selection'    => $q['primary_selection'] ?? null,
            'save_as'              => $q['save_as'] ?? null,
            'save_single_as'       => $q['save_single_as'] ?? null,
            'exclusive_options'    => isset($q['exclusive_options']) ? json_encode($q['exclusive_options'], JSON_UNESCAPED_UNICODE) : null,
            'exclude_options'      => isset($q['exclude_options']) ? json_encode($q['exclude_options'], JSON_UNESCAPED_UNICODE) : null,
            'next_rules'           => isset($q['next_rules']) ? json_encode($q['next_rules'], JSON_UNESCAPED_UNICODE) : null,
            'selection_rule'       => $q['selection_rule'] ?? null,
            'intro_template'       => $q['intro_template'] ?? null,
            'context_keys'         => isset($q['context']) ? json_encode($q['context'], JSON_UNESCAPED_UNICODE) : null,
            'context_from'         => isset($q['context_from']) ? json_encode($q['context_from'], JSON_UNESCAPED_UNICODE) : null,
            'if_none_next'         => $q['if_none']['next'] ?? null,
            'allow_skip'           => !empty($q['allow_skip']) ? 1 : 0,
            'max_loop_attempts'    => (int)($q['max_loop_attempts'] ?? 0),
            'reminder_text'        => $q['reminder'] ?? null,
            'answer_status_text'   => $dRule['answerStatusText'] ?? null,
            'suppress_source_note' => !empty($dRule['suppressSourceNote']) ? 1 : 0,
            'tags'                 => isset($q['tags']) ? json_encode($q['tags'], JSON_UNESCAPED_UNICODE) : null,
            'note'                 => $q['note'] ?? null,
            'q_sort'               => ($qIdx + 1) * 10,
            'q_status'             => 1
        ]);
        $qId = (int)DB->lastInsertId();
        $qTotal++;

        foreach ($q['options'] ?? [] as $oIdx => $opt) {
            DB->insert('fsl_assess_options', [
                'q_id'        => $qId,
                'opt_code'    => $opt['id'],
                'opt_letter'  => $letters[$oIdx] ?? (string)($oIdx + 1),
                'opt_text'    => $opt['text'],
                'next_q_code' => $opt['next'] ?? null,
                'opt_sort'    => ($oIdx + 1) * 10,
                'opt_status'  => 1
            ]);
            $oTotal++;
        }
    }
}

echo "匯入完成！評測 ID：{$assessId}，共匯入 {$qTotal} 題、{$oTotal} 個選項。";
