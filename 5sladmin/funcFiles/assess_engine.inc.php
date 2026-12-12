<?php
/*
命題填寫範例
• primary_selection：當某題為「複選（multi）」且希望學員勾選多個選項後、系統要求點選其中一個作為主要代表（存入 save_single_as 供後續跨階分流使用）時，選擇 required_when_multiple。
• context_keys：填入 ["primary_emotion"]（JSON 陣列格式），題目前方就會自動顯示先前該變數儲存的選項文字。
• context_from：填入 ["L1-Q01"]（JSON 陣列格式），題目前方就會自動帶出指定題號的作答結果。
迴圈次數防呆與強制跳出能力使用方式與命題彈性
• 一般預設行為（不需額外寫 JSON）：只要在後台題目設定 max_loop_attempts = 2，當受測者第 1、2 次進入該題時皆可正常作答；一旦第 3 次又要繞回該題時，引擎會自動略過該題並順著該題的「預設下一題 (next_q_code)」強制往下走。
• 自訂超限專屬出口：若希望強制跳出時前往特定安撫題或結算題（而非原本的預設下一題），只需在該題的 next_rules（JSON）中加入 "max_loop_next": "指定題號" 即可。

*/
require_once dirname(__DIR__) . '/includeFiles/cli.init.inc.php';
require_once dirname(__DIR__) . '/includeFiles/db.inc.php';

header('Content-Type: application/json; charset=utf-8');

$action     = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));
$assessCode = strtoupper(trim((string)($_POST['assess_code'] ?? $_GET['assess_code'] ?? 'DIAGNOSING_RUT')));
$sessUuid   = trim((string)($_POST['sess_uuid'] ?? ''));
$mbId       = !empty($_SESSION['mbID']) ? (int)$_SESSION['mbID'] : 0;

// 1. 登入狀態檢核
if ($mbId <= 0) {
    echo json_encode([
        'ok'         => false,
        'need_login' => true,
        'msg'        => '請先登入前台會員帳號後再進行探索',
        'login_url'  => BASE_URL . 'login'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. 取得評測輔具主檔與全域規則
$assess = DB->row("SELECT * FROM fsl_assessments WHERE UPPER(assess_code) = ? AND assess_status = 1", [$assessCode]);
if (!$assess) {
    echo json_encode(['ok' => false, 'msg' => '找不到啟用中的評測輔具']);
    exit;
}
$assessId         = (int)$assess['assess_id'];
$transitionRules  = json_decode((string)$assess['transition_rules'], true) ?: [];
$conditionalRules = json_decode((string)$assess['conditional_routes'], true) ?: [];
$systemControls   = json_decode((string)$assess['system_controls'], true) ?: [];

// 3. 載入完整情境階段、題目與選項索引
$stages = DB->query("SELECT * FROM fsl_assess_stages WHERE assess_id = ? AND stage_status = 1 ORDER BY stage_sort ASC, stage_id ASC", [$assessId]) ?: [];
$stageById  = [];
$stageOrder = [];
foreach ($stages as $idx => $s) {
    $stageById[(int)$s['stage_id']] = array_merge($s, ['stage_index' => $idx]);
    $stageOrder[] = $s['stage_code'];
}

$qRows = DB->query("SELECT * FROM fsl_assess_questions WHERE assess_id = ? AND q_status = 1 ORDER BY q_sort ASC, q_id ASC", [$assessId]) ?: [];
$oRows = DB->query(
    "SELECT o.* FROM fsl_assess_options o INNER JOIN fsl_assess_questions q ON o.q_id = q.q_id WHERE q.assess_id = ? AND o.opt_status = 1 ORDER BY o.opt_sort ASC, o.opt_id ASC",
    [$assessId]
) ?: [];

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

/**
 * 遞迴尋找選項定義（支援透過 options_from 繼承上游題目選項）
 */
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

/**
 * 取得某題當前應顯示的可選選項清單（支援動態帶入上游選項並過濾 exclude_options）
 */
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

/**
 * 取得指定題號的已選答案顯示文字（多選以頓號串接）
 */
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

/**
 * 【通用化核心】依各題設定的 save_as / save_single_as 動態收集命名變數池
 */
function collectNamedVars(array $qMap, array $answers): array {
    $vars = [];
    foreach ($qMap as $code => $q) {
        $ans = $answers[$code] ?? null;
        if (!$ans || !empty($ans['skipped']) || empty($ans['optionIds'])) continue;

        $optIds   = $ans['optionIds'];
        $exclOpts = $q['exclusive_options'] ?? [];
        $subIds   = array_values(array_filter($optIds, fn($id) => !in_array($id, $exclOpts, true)));

        if (!empty($q['save_as'])) {
            $vars[$q['save_as']] = $optIds;
        }

        // 決定本題的單一代表選項（優先取 primaryOptionId，其次取唯一實質選項）
        $singleVal = null;
        if (!empty($ans['primaryOptionId'])) {
            $singleVal = $ans['primaryOptionId'];
        } elseif (count($subIds) === 1) {
            $singleVal = $subIds[0];
        } elseif (count($optIds) === 1 && empty($exclOpts)) {
            $singleVal = $optIds[0];
        }

        if ($singleVal !== null) {
            if (!empty($q['save_single_as'])) {
                $vars[$q['save_single_as']] = $singleVal;
            }
            // 自動記錄每題單一代表選項，供跨階分流規則比對
            $vars['_single_' . $code] = $singleVal;
        }
    }
    return $vars;
}

/**
 * 【通用化核心】解析跨階分流虛擬節點（支援 "Q_CODE -> NODE" 與變數條件比對）
 */
function resolveTransitionNode(string $node, array $qMap, array $answers, array $transitionRules, string $completeNode): ?string {
    if ($node === $completeNode || isset($qMap[$node])) {
        return $node;
    }

    // 1. 尋找 transition_rules 中符合該虛擬節點的規則
    $matchedRule = null;
    if (isset($transitionRules[$node])) {
        $matchedRule = $transitionRules[$node];
    } else {
        foreach ($transitionRules as $ruleKey => $ruleVal) {
            if (preg_match('/->\s*' . preg_quote($node, '/') . '$/', (string)$ruleKey)) {
                $matchedRule = $ruleVal;
                break;
            }
        }
    }

    if ($matchedRule === null) {
        return null;
    }
    if (is_string($matchedRule)) {
        return $matchedRule;
    }

    if (is_array($matchedRule)) {
        $namedVars = collectNamedVars($qMap, $answers);

        // 2. 優先比對明確指定的變數條件（如 "primary_behavior:A01": "L3-R01"）
        foreach ($matchedRule as $condExpr => $targetQ) {
            if (strpos((string)$condExpr, ':') !== false) {
                [$vKey, $expectedOpt] = explode(':', (string)$condExpr, 2);
                $vKey        = trim($vKey);
                $expectedOpt = trim($expectedOpt);
                $actualVal   = $namedVars[$vKey] ?? null;
                $destStr     = is_array($targetQ) ? ($targetQ['next'] ?? $targetQ['target'] ?? '') : (string)$targetQ;

                if (is_array($actualVal) && in_array($expectedOpt, $actualVal, true) && $destStr !== '') {
                    return $destStr;
                }
                if (!is_array($actualVal) && (string)$actualVal === $expectedOpt && $destStr !== '') {
                    return $destStr;
                }
            }
        }

        // 3. 自動比對上游題目選出的單一代表選項代碼（如 A01~A07）
        foreach ($matchedRule as $condExpr => $targetQ) {
            if (strpos((string)$condExpr, ':') !== false) {
                [, $expectedOpt] = explode(':', (string)$condExpr, 2);
                $expectedOpt = trim($expectedOpt);
                $destStr     = is_array($targetQ) ? ($targetQ['next'] ?? $targetQ['target'] ?? '') : (string)$targetQ;
                foreach ($namedVars as $k => $v) {
                    if (strpos((string)$k, '_single_') === 0 && !is_array($v) && (string)$v === $expectedOpt && $destStr !== '') {
                        return $destStr;
                    }
                }
            }
        }

        // 4. 安全兜底處理（徹底避免 Array to string conversion）
        if (!empty($matchedRule['default'])) {
            $def = $matchedRule['default'];
            return is_array($def) ? ($def['next'] ?? $def['target'] ?? null) : (string)$def;
        }
        $lastTarget = end($matchedRule);
        if (is_string($lastTarget) && $lastTarget !== '') {
            return $lastTarget;
        }
        if (is_array($lastTarget)) {
            return $lastTarget['next'] ?? $lastTarget['target'] ?? null;
        }
    }

    return null;
}


/**
 * 【迴圈防呆核心】計算題號在當前有效路徑中的出現次數，若達 max_loop_attempts 上限則回傳強制跳出目標題號
 */
function checkLoopLimitRedirect(array $qMap, string $targetQCode, array $path, array $answers, array $transitionRules, string $completeNode, int $depth = 0): ?string {
    if ($depth > 10 || $targetQCode === $completeNode || !isset($qMap[$targetQCode])) {
        return $targetQCode;
    }

    $targetQ = $qMap[$targetQCode];
    $maxLoop = (int)($targetQ['max_loop_attempts'] ?? 0);
    if ($maxLoop <= 0) {
        return $targetQCode;
    }

    // 計算該題號在目前已走訪路徑中出現的次數
    $counts   = array_count_values($path);
    $usedLoop = (int)($counts[$targetQCode] ?? 0);

    // 若已達或超過最大允許進入次數，觸發強制跳出
    if ($usedLoop >= $maxLoop) {
        $escapeRaw = $targetQ['next_rules']['max_loop_next']
            ?? (!empty($targetQ['next_q_code']) ? $targetQ['next_q_code'] : null)
            ?? (!empty($targetQ['if_none_next']) ? $targetQ['if_none_next'] : $completeNode);

        $resolvedEscape = resolveTransitionNode($escapeRaw, $qMap, $answers, $transitionRules, $completeNode);
        if ($resolvedEscape && $resolvedEscape !== $targetQCode) {
            // 遞迴檢查跳出後的目標題目是否也設有迴圈上限
            return checkLoopLimitRedirect($qMap, $resolvedEscape, $path, $answers, $transitionRules, $completeNode, $depth + 1);
        }
        return $completeNode;
    }

    return $targetQCode;
}

/**
 * 【通用化核心】統一計算下一題路徑（完全資料驅動，無任何硬編碼題號）
 */
function resolveNext(array $qMap, string $qCode, array $ans, array $answers, array $transitionRules, array $conditionalRules, string $completeNode, array $path = []): ?string {
    $q = $qMap[$qCode];
    $answers[$qCode] = $ans;
    $resolvedTarget  = null;

    // 1. 動態選項題若無任何可顯示選項，依 if_none_next 跳轉
    if (!empty($q['options_from']) && !empty($q['if_none_next']) && count(getVisibleOptions($qMap, $q, $answers)) === 0) {
        $resolvedTarget = resolveTransitionNode($q['if_none_next'], $qMap, $answers, $transitionRules, $completeNode);
    }
    // 2. 略過本題時走預設 next_q_code
    elseif (!empty($ans['skipped'])) {
        $resolvedTarget = !empty($q['next_q_code'])
            ? resolveTransitionNode($q['next_q_code'], $qMap, $answers, $transitionRules, $completeNode)
            : null;
    } else {
        $optIds   = $ans['optionIds'] ?? [];
        $exclOpts = $q['exclusive_options'] ?? [];

        // 3. 題目層級的條件式下一題規則 (q.next_rules JSON)
        if (!empty($q['next_rules']) && is_array($q['next_rules'])) {
            if (isset($q['next_rules']['uncertain']) || isset($q['next_rules']['one_substantive']) || isset($q['next_rules']['multiple_substantive'])) {
                $hasExclusive = !empty(array_intersect($optIds, $exclOpts));
                $substantive  = array_values(array_filter($optIds, fn($id) => !in_array($id, $exclOpts, true)));
                $bucket = ($hasExclusive || count($substantive) === 0)
                    ? 'uncertain'
                    : (count($substantive) === 1 ? 'one_substantive' : 'multiple_substantive');
                if (!empty($q['next_rules'][$bucket])) {
                    $resolvedTarget = resolveTransitionNode($q['next_rules'][$bucket], $qMap, $answers, $transitionRules, $completeNode);
                }
            }
            if (!$resolvedTarget) {
                foreach ($optIds as $oid) {
                    if (!empty($q['next_rules'][$oid])) {
                        $resolvedTarget = resolveTransitionNode($q['next_rules'][$oid], $qMap, $answers, $transitionRules, $completeNode);
                        break;
                    }
                }
            }
        }

        // 4. 全域上游條件跳題規則 (assess.conditional_routes JSON)
        if (!$resolvedTarget && !empty($conditionalRules) && is_array($conditionalRules)) {
            foreach ($conditionalRules as $r) {
                if (($r['questionId'] ?? '') === $qCode && !empty($r['whenAnswer'])) {
                    $targetSrcQ  = $r['whenAnswer']['questionId'] ?? '';
                    $expectedOpt = $r['whenAnswer']['optionId'] ?? '';
                    $srcSelected = $answers[$targetSrcQ]['optionIds'] ?? [];
                    if ($targetSrcQ !== '' && in_array($expectedOpt, $srcSelected, true) && !empty($r['next'])) {
                        $resolvedTarget = resolveTransitionNode($r['next'], $qMap, $answers, $transitionRules, $completeNode);
                        break;
                    }
                }
            }
        }

        // 5. 選項層級優先跳題 (opt.next_q_code) -> 題目預設下一題 (q.next_q_code)
        if (!$resolvedTarget) {
            $firstOptId = $optIds[0] ?? null;
            $selOpt     = findOption($qMap, $qCode, $firstOptId);
            $rawTarget  = $selOpt['next_q_code'] ?? $q['next_q_code'] ?? null;
            $resolvedTarget = $rawTarget
                ? resolveTransitionNode($rawTarget, $qMap, $answers, $transitionRules, $completeNode)
                : null;
        }
    }

    // 6. 統一檢查目標題目是否已達 max_loop_attempts 上限，若超限則強制跳出
    if ($resolvedTarget) {
        return checkLoopLimitRedirect($qMap, $resolvedTarget, $path, $answers, $transitionRules, $completeNode);
    }

    return null;
}


/**
 * 組裝回傳給前端畫面的完整狀態負載
 */
function buildPayload(array $sess, array $assess, array $stages, array $qMap, array $systemControls): array {
    $path    = json_decode((string)$sess['path_json'], true) ?: [$assess['entry_q_code']];
    $answers = json_decode((string)$sess['answers_json'], true) ?: [];
    $curCode = end($path);
    $q       = $qMap[$curCode] ?? $qMap[$assess['entry_q_code']];
    $pathCounts     = array_count_values($path);
    $curLoopAttempt = (int)($pathCounts[$q['q_code']] ?? 1);
    $maxLoopLimit   = (int)$q['max_loop_attempts'];

    // 自動跳過無可用動態選項的題目
    if ($sess['current_mode'] === 'explore' && !empty($q['options_from']) && !empty($q['if_none_next']) && count(getVisibleOptions($qMap, $q, $answers)) === 0) {
        $resolvedSkip = resolveTransitionNode(
            $q['if_none_next'],
            $qMap,
            $answers,
            json_decode((string)$assess['transition_rules'], true) ?: [],
            $assess['complete_node']
        );
        if ($resolvedSkip && isset($qMap[$resolvedSkip])) {
            $curCode = $resolvedSkip;
            $path[]  = $curCode;
            $q       = $qMap[$curCode];
            DB->update('fsl_assess_sessions', [
                'current_q_code' => $curCode,
                'path_json'      => json_encode($path, JSON_UNESCAPED_UNICODE)
            ], ['sess_id' => $sess['sess_id']]);
        }
    }

    $visibleOpts = getVisibleOptions($qMap, $q, $answers);
    $curAns      = $answers[$curCode] ?? ['optionIds' => []];

    // 通用前答脈絡提示 (context_keys 讀取命名變數池，context_from 讀取指定題號答案)
    $contexts  = [];
    $namedVars = collectNamedVars($qMap, $answers);
    $varLabels = $systemControls['contextKeyLabels'] ?? [
        'primary_emotion'  => '先前選擇的感受',
        'primary_behavior' => '先前選擇的反應'
    ];

    foreach ($q['context_keys'] as $ck) {
        $varVal = $namedVars[$ck] ?? null;
        if (!$varVal) continue;
        $optCodes = is_array($varVal) ? $varVal : [$varVal];
        $texts    = [];
        foreach ($qMap as $mq) {
            foreach ($mq['options'] as $mo) {
                if (in_array($mo['opt_code'], $optCodes, true)) {
                    $texts[$mo['opt_code']] = $mo['opt_text'];
                }
            }
        }
        if (!empty($texts)) {
            $contexts[] = [
                'label' => $varLabels[$ck] ?? '前一步的關鍵選擇',
                'value' => implode('、', array_values($texts))
            ];
        }
    }

    foreach ($q['context_from'] as $cfCode) {
        $val = getAnswerText($qMap, $answers, $cfCode);
        if ($val) {
            $contexts[] = ['label' => '前一步帶走的發現', 'value' => $val];
        }
    }

    // 替換 {{last_selected_text}} 與任意 {{var:變數名}} 動態模板
    $introText = null;
    if (!empty($q['intro_template'])) {
        $tpl = $q['intro_template'];
        if (strpos($tpl, '{{last_selected_text}}') !== false) {
            for ($i = count($path) - 1; $i >= 0; $i--) {
                if ($path[$i] !== $curCode) {
                    $lt = getAnswerText($qMap, $answers, $path[$i]);
                    if ($lt) {
                        $tpl = str_replace('{{last_selected_text}}', $lt, $tpl);
                        break;
                    }
                }
            }
        }
        $introText = $tpl;
    }

    // 歷史軌跡列表
    $history = [];
    foreach ($path as $pCode) {
        if (!isset($qMap[$pCode])) continue;
        $pq = $qMap[$pCode];
        $history[] = [
            'q_code'     => $pCode,
            'q_text'     => $pq['q_text'],
            'ans_text'   => getAnswerText($qMap, $answers, $pCode) ?? (!empty($answers[$pCode]['skipped']) ? '已跳過' : '正在回答'),
            'is_current' => ($pCode === $curCode)
        ];
    }

    // 通用結算行動卡資料（支援透過 system_controls.actionCardMapping 自訂對應題號，並保留預設相容性）
    $actionCard = null;
    if ($sess['current_mode'] === 'complete') {
        $cardCfg = $systemControls['actionCardMapping'] ?? [
            'perspective_q'  => 'L4-END',
            'branch_root_q'  => 'L5-Q01',
            'override_act_q' => 'L5-L05',
            'timing_q'       => 'L5-Q04',
            'support_q'      => 'L5-Q05',
            'reminder_q'     => 'L5-Q06'
        ];
        $branchRootQ = $cardCfg['branch_root_q'] ?? '';
        $branchSel   = ($branchRootQ !== '') ? ($answers[$branchRootQ]['optionIds'][0] ?? null) : null;
        $actQCode    = ($branchSel && $branchRootQ !== '') ? (findOption($qMap, $branchRootQ, $branchSel)['next_q_code'] ?? null) : null;
        $overrideQ   = $cardCfg['override_act_q'] ?? '';

        $actionCard = [
            'perspective'    => !empty($cardCfg['perspective_q']) ? getAnswerText($qMap, $answers, $cardCfg['perspective_q']) : null,
            'actionCategory' => ($actQCode && isset($qMap[$actQCode])) ? ($qMap[$actQCode]['action_category'] ?? null) : null,
            'action'         => ($overrideQ !== '' ? getAnswerText($qMap, $answers, $overrideQ) : null)
                ?? ($actQCode ? getAnswerText($qMap, $answers, $actQCode) : null),
            'timing'         => !empty($cardCfg['timing_q']) ? getAnswerText($qMap, $answers, $cardCfg['timing_q']) : null,
            'support'        => !empty($cardCfg['support_q']) ? getAnswerText($qMap, $answers, $cardCfg['support_q']) : null,
            'reminder'       => !empty($cardCfg['reminder_q']) ? getAnswerText($qMap, $answers, $cardCfg['reminder_q']) : null,
        ];
    }

    $oppCtrl = $systemControls['opponentPerspectiveSkip'] ?? ['questionIds' => [], 'label' => '', 'next' => ''];
    
    // 1. 取得評測主檔全螢幕背景圖網址 (/5sladmin/uploadFiles/asse/asseimg_{id}_.jpg)
    $assessBgUrl  = '';
    $assessDiskBg = ADMIN_PATH . 'uploadFiles/asse/asseimg_' . $assess['assess_id'] . '_.jpg';
    if (file_exists($assessDiskBg)) {
        $assessBgUrl = ADMIN_URL . 'uploadFiles/asse/asseimg_' . $assess['assess_id'] . '_.jpg?v=' . filemtime($assessDiskBg);
    }
    // 取得評測背景音樂網址 (/5sladmin/uploadFiles/asse/asseimg_{id}_.mp3)
    $assessAudioUrl  = '';
    $assessDiskAudio = ADMIN_PATH . 'uploadFiles/asse/asseimg_' . $assess['assess_id'] . '_.mp3';
    if (file_exists($assessDiskAudio)) {
        $assessAudioUrl = ADMIN_URL . 'uploadFiles/asse/asseimg_' . $assess['assess_id'] . '_.mp3?v=' . filemtime($assessDiskAudio);
    }

    // 2. 為每個階段附上專屬全螢幕背景圖網址 (/5sladmin/uploadFiles/asse/assestg_{stage_id}_.jpg)
    foreach ($stages as &$stItem) {
        $stgId = (int)$stItem['stage_id'];

        // 情境專屬背景圖
        $stgDiskBg = ADMIN_PATH . 'uploadFiles/asse/assestg_' . $stgId . '_.jpg';
        $stItem['bg_url'] = file_exists($stgDiskBg)
            ? (ADMIN_URL . 'uploadFiles/asse/assestg_' . $stgId . '_.jpg?v=' . filemtime($stgDiskBg))
            : '';

        // 情境專屬背景音樂
        $stgDiskAudio = ADMIN_PATH . 'uploadFiles/asse/assestg_' . $stgId . '_.mp3';
        $stItem['audio_url'] = file_exists($stgDiskAudio)
            ? (ADMIN_URL . 'uploadFiles/asse/assestg_' . $stgId . '_.mp3?v=' . filemtime($stgDiskAudio))
            : '';
    }
    unset($stItem);


    return [
        'ok'          => true,
        'sess_id'     => (int)$sess['sess_id'],
        'sess_uuid'   => $sess['sess_uuid'],
        'mode'        => $sess['current_mode'],
        'stage_idx'   => (int)$sess['current_stage_idx'],
        'stages'      => $stages,
        'assess'      => [
            'title'    => $assess['assess_title'],
            'subtitle' => $assess['assess_subtitle'],
            'quote'    => $assess['assess_quote'],
            'intro'    => $assess['assess_intro'],
            'bg_url'   => $assessBgUrl,
            'audio_url' => $assessAudioUrl,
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
            'max_loop_attempts'    => $maxLoopLimit,
            'loop_attempt_current' => $curLoopAttempt,
            'is_final_loop_try'    => ($maxLoopLimit > 0 && $curLoopAttempt >= $maxLoopLimit),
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

// 輔助：生成標準 UUIDv4
function generateAssessUuid(): string {
    $bytes    = random_bytes(16);
    $bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
    $bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

// =========================================================================
// API 路由分派（含授權額度 max_attempts 與有效狀態 sess_status != 0 保護）
// =========================================================================
if ($action === 'init') {
    // 檢查會員是否具備有效授權記錄 (sess_status != 0)
    $authStat = DB->row(
        "SELECT COUNT(*) AS used_attempts, MAX(max_attempts) AS max_attempts FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status != 0",
        [$mbId, $assessId]
    );
    $usedAttempts = (int)($authStat['used_attempts'] ?? 0);
    $maxAttempts  = (int)($authStat['max_attempts'] ?? 0);

    if ($usedAttempts === 0) {
        echo json_encode(['ok' => false, 'msg' => '您尚未獲得此課程輔具的使用授權，請等待課程講師開通後再行進入！'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 優先續接進行中場次 (sess_status = 1)
    $sess = null;
    if ($sessUuid !== '') {
        $sess = DB->row(
            "SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ? AND mb_id = ? AND assess_id = ? AND sess_status = 1",
            [$sessUuid, $mbId, $assessId]
        );
    }
    if (!$sess) {
        $sess = DB->row(
            "SELECT * FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status = 1 ORDER BY updated_at DESC, sess_id DESC LIMIT 1",
            [$mbId, $assessId]
        );
    }

    // 若無進行中場次，檢核是否未超過最高使用次數 (0=無限次)，未超限則開新場次
    if (!$sess) {
        if ($maxAttempts > 0 && $usedAttempts >= $maxAttempts) {
            echo json_encode(['ok' => false, 'msg' => "您已達到此課程輔具的最高使用次數上限（{$maxAttempts} 次）！"], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $uuid = generateAssessUuid();
        DB->insert('fsl_assess_sessions', [
            'sess_uuid'         => $uuid,
            'assess_id'         => $assessId,
            'mb_id'             => $mbId,
            'current_mode'      => 'welcome',
            'current_stage_idx' => 0,
            'current_q_code'    => $assess['entry_q_code'],
            'path_json'         => json_encode([$assess['entry_q_code']], JSON_UNESCAPED_UNICODE),
            'answers_json'      => json_encode(new stdClass()),
            'sess_status'       => 1,
            'max_attempts'      => $maxAttempts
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
            "SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ? AND mb_id = ? AND assess_id = ? AND sess_status != 0",
            [$sessUuid, $mbId, $assessId]
        );
    }
    if (!$sess) {
        $sess = DB->row(
            "SELECT * FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status != 0 ORDER BY updated_at DESC, sess_id DESC LIMIT 1",
            [$mbId, $assessId]
        );
    }
    if (!$sess) {
        echo json_encode(['ok' => false, 'msg' => '找不到有效的探索授權紀錄，請返回課程輔具中心確認狀態'], JSON_UNESCAPED_UNICODE);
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
    try {
        $stepType  = trim((string)($_POST['step_type'] ?? 'answer'));
        $qCode     = trim((string)($_POST['q_code'] ?? ''));
        $optIds    = $_POST['option_ids'] ?? [];
        if (!is_array($optIds)) $optIds = [];
        $primaryId = trim((string)($_POST['primary_option_id'] ?? '')) ?: null;

        if (!isset($qMap[$qCode])) {
            echo json_encode(['ok' => false, 'msg' => '題號不存在：' . $qCode], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $q       = $qMap[$qCode];
        $path    = json_decode((string)$sess['path_json'], true) ?: [$assess['entry_q_code']];
        $answers = json_decode((string)$sess['answers_json'], true) ?: [];

        if ($stepType === 'opp_skip') {
            $ansObj   = ['optionIds' => [], 'skipped' => true];
            $nextCode = $systemControls['opponentPerspectiveSkip']['next'] ?? $assess['complete_node'];
        } elseif ($stepType === 'skip') {
            $ansObj   = ['optionIds' => [], 'skipped' => true];
            $nextCode = resolveNext($qMap, $qCode, $ansObj, $answers, $transitionRules, $conditionalRules, $assess['complete_node'], $path);
        } else {
            $ansObj   = ['optionIds' => array_values($optIds), 'primaryOptionId' => $primaryId];
            $nextCode = resolveNext($qMap, $qCode, $ansObj, $answers, $transitionRules, $conditionalRules, $assess['complete_node'], $path);
        }

        if (!$nextCode || ($nextCode !== $assess['complete_node'] && !isset($qMap[$nextCode]))) {
            echo json_encode([
                'ok'  => false,
                'msg' => '跨階分流目標題號無效（解析結果：' . ($nextCode ?: '空值') . '），請檢查 transition_rules 設定'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $visOpts   = getVisibleOptions($qMap, $q, $answers);
        $letterMap = [];
        foreach ($visOpts as $vo) {
            $letterMap[$vo['opt_code']] = $vo['opt_letter'];
        }
        $orderedLetters = '';
        foreach ($ansObj['optionIds'] as $oid) {
            $orderedLetters .= ($letterMap[$oid] ?? $oid);
        }
        /*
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
        */
        $maxSeq = (int)DB->single("SELECT COALESCE(MAX(step_seq), 0) FROM fsl_assess_answers WHERE sess_id = ?", [$sess['sess_id']]);
        DB->insert('fsl_assess_answers', [
            'sess_id'              => $sess['sess_id'],
            'step_seq'             => $maxSeq + 1,
            'action_type'          => ($stepType === 'answer') ? 1 : 2,
            'q_code'               => $qCode,
            'selected_codes'       => !empty($ansObj['optionIds']) ? implode(',', $ansObj['optionIds']) : null,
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
    } catch (\Throwable $e) {
        echo json_encode([
            'ok'  => false,
            'msg' => '系統執行異常 (Line ' . $e->getLine() . ')：' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}


if ($action === 'rewind') {
    $targetQ = trim((string)($_POST['target_q_code'] ?? ''));
    $path    = json_decode((string)$sess['path_json'], true) ?: [];
    $idx     = array_search($targetQ, $path, true);
    if ($idx === false) {
        echo json_encode(['ok' => false, 'msg' => '無效的回推題號'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $droppedCodes = array_slice($path, $idx + 1);
    $newPath      = array_slice($path, 0, $idx + 1);
    $answers      = json_decode((string)$sess['answers_json'], true) ?: [];
    $newAnswers   = array_intersect_key($answers, array_flip($newPath));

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
    // 檢核授權與最高使用次數 (0=無限次)，避免無限重開繞過上限
    $authStat = DB->row(
        "SELECT COUNT(*) AS used_attempts, MAX(max_attempts) AS max_attempts FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status != 0",
        [$mbId, $assessId]
    );
    $usedAttempts = (int)($authStat['used_attempts'] ?? 0);
    $maxAttempts  = (int)($authStat['max_attempts'] ?? 0);

    if ($usedAttempts === 0) {
        echo json_encode(['ok' => false, 'msg' => '您尚未獲得此課程輔具的使用授權！'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 若目前已有進行中 (sess_status=1) 的未完成場次，直接重置該場次進度而不額外消耗次數
    $inProgress = DB->row(
        "SELECT * FROM fsl_assess_sessions WHERE mb_id = ? AND assess_id = ? AND sess_status = 1 ORDER BY sess_id DESC LIMIT 1",
        [$mbId, $assessId]
    );

    if ($inProgress) {
        DB->query("UPDATE fsl_assess_answers SET is_superseded = 1 WHERE sess_id = ?", [$inProgress['sess_id']]);
        DB->update('fsl_assess_sessions', [
            'current_mode'      => 'stage-intro',
            'current_stage_idx' => 0,
            'current_q_code'    => $assess['entry_q_code'],
            'path_json'         => json_encode([$assess['entry_q_code']], JSON_UNESCAPED_UNICODE),
            'answers_json'      => json_encode(new stdClass()),
            'sess_status'       => 1
        ], ['sess_id' => $inProgress['sess_id']]);
        $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_id = ?", [$inProgress['sess_id']]);
    } else {
        // 若所有既有場次皆已完成 (sess_status=2)，檢查是否還有剩餘可用次數開啟新場次
        if ($maxAttempts > 0 && $usedAttempts >= $maxAttempts) {
            echo json_encode(['ok' => false, 'msg' => "您已達到此課程輔具的最高使用次數上限（{$maxAttempts} 次），無法重新開始！"], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $uuid = generateAssessUuid();
        DB->insert('fsl_assess_sessions', [
            'sess_uuid'         => $uuid,
            'assess_id'         => $assessId,
            'mb_id'             => $mbId,
            'current_mode'      => 'welcome',//stage-intro
            'current_stage_idx' => 0,
            'current_q_code'    => $assess['entry_q_code'],
            'path_json'         => json_encode([$assess['entry_q_code']], JSON_UNESCAPED_UNICODE),
            'answers_json'      => json_encode(new stdClass()),
            'sess_status'       => 1,
            'max_attempts'      => $maxAttempts
        ]);
        $sess = DB->row("SELECT * FROM fsl_assess_sessions WHERE sess_uuid = ?", [$uuid]);
    }

    echo json_encode(buildPayload($sess, $assess, $stages, $qMap, $systemControls), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'save_action_card') {
    $imgData = trim((string)($_POST['image_base64'] ?? ''));
    if ($imgData === '' || strpos($imgData, 'data:image/jpeg;base64,') !== 0) {
        echo json_encode(['ok' => false, 'msg' => '無效的 JPEG 卡片圖檔資料'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 還原傳輸過程中可能被轉為空格的 '+' 號，再進行嚴格 Base64 解碼
    $rawBase64 = str_replace(' ', '+', substr($imgData, strlen('data:image/jpeg;base64,')));
    $binData   = base64_decode($rawBase64, true);

    // 驗證解碼後的二進位開頭確實為標準 JPEG 檔頭 (\xFF\xD8\xFF)
    if ($binData === false || strncmp($binData, "\xFF\xD8\xFF", 3) !== 0) {
        echo json_encode(['ok' => false, 'msg' => 'JPEG 圖檔編碼驗證失敗'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $uploadDir = ADMIN_PATH . 'uploadFiles/asse/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $sid      = (int)$sess['sess_id'];
    $safeUuid = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)$sess['sess_uuid']);
    $fileName = "assecard_{$assessId}_{$sid}_{$safeUuid}_.jpg";
    $diskPath = $uploadDir . $fileName;

    if (file_put_contents($diskPath, $binData) === false) {
        echo json_encode(['ok' => false, 'msg' => '無法寫入圖檔至伺服器目錄，請檢查權限'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $downloadUrl = BASE_URL . '5sladmin/funcFiles/assess_engine.inc.php?action=download_action_card&assess_code=' . rawurlencode($assessCode) . '&sess_uuid=' . rawurlencode($safeUuid) . '&t=' . time();

    echo json_encode([
        'ok'           => true,
        'file_name'    => "我的向光小行動卡_{$sid}.jpg",
        'download_url' => $downloadUrl
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'download_action_card') {
    $uploadDir = ADMIN_PATH . 'uploadFiles/asse/';
    $sid       = (int)$sess['sess_id'];
    $safeUuid  = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)$sess['sess_uuid']);
    $diskPath  = $uploadDir . "assecard_{$assessId}_{$sid}_{$safeUuid}_.jpg";

    if (!file_exists($diskPath) || filesize($diskPath) < 100) {
        header('HTTP/1.1 404 Not Found');
        echo '找不到對應的行動卡圖檔';
        exit;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (function_exists('header_remove')) {
        header_remove();
    }

    $downloadName = "我的向光小行動卡_{$sid}.jpg";

    header('Content-Type: image/jpeg');
    header('Content-Transfer-Encoding: binary');
    header('Content-Disposition: attachment; filename="action_card_' . $sid . '.jpg"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('Content-Length: ' . filesize($diskPath));
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    readfile($diskPath);
    exit;
}


echo json_encode(['ok' => false, 'msg' => '未知的操作指令'], JSON_UNESCAPED_UNICODE);
