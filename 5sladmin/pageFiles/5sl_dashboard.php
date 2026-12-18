<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');

define('PAGE_MARK', 'PG_DASHBOARD');
define('PAGE_ITEM', 'ITEM_HOME');
define('PAGE_OPANEL', 1);
define('DRAWER_OPANEL', 0);
define('bkRedir', 1);

require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
@require_once(ADMIN_PATH . 'includeFiles/secrets.inc.php');

// =========================================================================
// 1. 即時在線人數估算（統計近 15 分鐘內活躍會員、管理員與伺服器 Session 檔數）
// =========================================================================
$onlineMembers = 0;
$onlineAdmins  = 1;
$totalMembers  = 0;
try {
    $totalMembers  = (int)DB->single("SELECT COUNT(*) FROM fsl_members WHERE mb_status IN (1, 2)");
    $onlineMembers = (int)DB->single("SELECT COUNT(*) FROM fsl_members WHERE mb_status IN (1, 2) AND mb_updated >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $onlineAdmins  = max(1, (int)DB->single("SELECT COUNT(*) FROM fsl_administrator WHERE ad_status = 1 AND ad_lastlogin >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)"));
} catch (Throwable $e) {
}

$activeSessions = 0;
$sessSavePath   = session_save_path();
if ($sessSavePath !== '' && is_dir($sessSavePath)) {
    $nowTs = time();
    foreach (glob(rtrim($sessSavePath, '/\\') . '/sess_*') ?: [] as $sf) {
        if (is_file($sf) && ($nowTs - @filemtime($sf)) <= 900) {
            $activeSessions++;
        }
    }
}
$onlineTotal = max($onlineMembers + $onlineAdmins, $activeSessions);

// =========================================================================
// 2. LINE Messaging API 推播總額度與已使用量查詢（真實 API + 本機紀錄雙重整合）
// =========================================================================
$lineQuotaTotal = 200; // 預設輕用量免費額度 200 則
$lineQuotaUsed  = 0;
$lineQuotaType  = 'limited';
$lineApiSynced  = false;

$lineToken = defined('LINE_MSG_ACCESS_TOKEN') ? trim((string)LINE_MSG_ACCESS_TOKEN) : '';
if ($lineToken !== '') {
    $fetchLineJson = function (string $endpoint) use ($lineToken): ?array {
        $ch = curl_init('https://' . 'api.line.me' . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $lineToken]
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200) ? (json_decode((string)$resp, true) ?: null) : null;
    };

    $qInfo = $fetchLineJson('/v2/bot/message/quota');
    $cInfo = $fetchLineJson('/v2/bot/message/quota/consumption');
    if (is_array($qInfo) && is_array($cInfo)) {
        $lineQuotaType  = (string)($qInfo['type'] ?? 'limited');
        $lineQuotaTotal = ($lineQuotaType === 'none') ? 999999 : (int)($qInfo['value'] ?? 200);
        $lineQuotaUsed  = (int)($cInfo['totalUsage'] ?? 0);
        $lineApiSynced  = true;
    }
}

// 統計本機系統紀錄的 LINE 推播發送統計（本月 + 近 7 日趨勢）
$localLineMonthCnt = 0;
$lineDailyBars     = [];
try {
    $localLineMonthCnt = (int)DB->single(
        "SELECT COUNT(*) FROM fsl_schedule_logs WHERE channel = 'line' AND send_status = 1 AND DATE_FORMAT(slog_created, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
    );
    if (!$lineApiSynced) {
        $lineQuotaUsed = $localLineMonthCnt;
    }
    for ($d = 6; $d >= 0; $d--) {
        $dayStr = date('Y-m-d', strtotime("-{$d} days"));
        $cnt    = (int)DB->single("SELECT COUNT(*) FROM fsl_schedule_logs WHERE channel = 'line' AND DATE(slog_created) = ?", [$dayStr]);
        $lineDailyBars[] = ['label' => date('m/d', strtotime($dayStr)), 'cnt' => $cnt];
    }
} catch (Throwable $e) {
    for ($d = 6; $d >= 0; $d--) {
        $lineDailyBars[] = ['label' => date('m/d', strtotime("-{$d} days")), 'cnt' => 0];
    }
}
$lineRemain   = max(0, $lineQuotaTotal - $lineQuotaUsed);
$lineUsagePct = ($lineQuotaTotal > 0) ? min(100, round(($lineQuotaUsed / $lineQuotaTotal) * 100, 1)) : 0;

// =========================================================================
// 3. MySQL 資料庫健康狀況掃描（資料量、索引量、碎片空間、健康評分）
// =========================================================================
$dbTablesCount = 0;
$dbTotalRows   = 0;
$dbDataBytes   = 0;
$dbIndexBytes  = 0;
$dbFreeBytes   = 0;
$dbTopTables   = [];

try {
    $statusRows = DB->query("SHOW TABLE STATUS") ?: [];
    foreach ($statusRows as $st) {
        $dbTablesCount++;
        $rows = (int)($st['Rows'] ?? 0);
        $dLen = (int)($st['Data_length'] ?? 0);
        $iLen = (int)($st['Index_length'] ?? 0);
        $fLen = (int)($st['Data_free'] ?? 0);

        $dbTotalRows  += $rows;
        $dbDataBytes  += $dLen;
        $dbIndexBytes += $iLen;
        $dbFreeBytes  += $fLen;

        $dbTopTables[] = [
            'name'    => (string)($st['Name'] ?? ''),
            'rows'    => $rows,
            'size_kb' => round(($dLen + $iLen) / 1024, 1),
            'free_kb' => round($fLen / 1024, 1)
        ];
    }
    usort($dbTopTables, fn($a, $b) => $b['size_kb'] <=> $a['size_kb']);
    $dbTopTables = array_slice($dbTopTables, 0, 5);
} catch (Throwable $e) {
}

$dbTotalBytes  = max(1, $dbDataBytes + $dbIndexBytes + $dbFreeBytes);
$dbDataMB      = round($dbDataBytes / 1048576, 2);
$dbIndexMB     = round($dbIndexBytes / 1048576, 2);
$dbFreeMB      = round($dbFreeBytes / 1048576, 2);
$fragRatio     = ($dbFreeBytes / $dbTotalBytes) * 100;
$dbHealthScore = max(60, min(100, (int)round(100 - ($fragRatio * 1.5))));

// =========================================================================
// 4. 最近兩個月（本月 + 下月）雙小日曆聯動 fsl_schedules
// =========================================================================
$m1Year  = (int)date('Y');
$m1Month = (int)date('n');
$nextTs  = strtotime('first day of next month');
$m2Year  = (int)date('Y', $nextTs);
$m2Month = (int)date('n', $nextTs);

$rangeStart = sprintf('%04d-%02d-01 00:00:00', $m1Year, $m1Month);
$rangeEnd   = date('Y-m-t 23:59:59', $nextTs);

$schedulesByDate = [];
try {
    $schRows = DB->query("
        SELECT sch_id, sch_source, sch_category, sch_title, sch_color, sch_start_at, sch_end_at, sch_exec_status
        FROM fsl_schedules
        WHERE sch_start_at BETWEEN ? AND ?
        ORDER BY sch_start_at ASC
    ", [$rangeStart, $rangeEnd]) ?: [];

    foreach ($schRows as $sr) {
        $dKey = substr((string)$sr['sch_start_at'], 0, 10);
        $schedulesByDate[$dKey][] = [
            'id'    => (int)$sr['sch_id'],
            'title' => (string)$sr['sch_title'],
            'time'  => substr((string)$sr['sch_start_at'], 11, 5),
            'cat'   => (string)($sr['sch_category'] ?? 'course'),
            'color' => (string)($sr['sch_color'] ?: '#0d6efd'),
            'done'  => (int)($sr['sch_exec_status'] ?? 0)
        ];
    }
} catch (Throwable $e) {
}

/** 渲染單月迷你日曆 HTML（移植「排程與通知日曆」年視圖迷你月曆卡片） */
$fnRenderMiniMonth = function (int $year, int $month) use ($schedulesByDate): string {
    $firstDayTs  = mktime(0, 0, 0, $month, 1, $year);
    $daysInMonth = (int)date('t', $firstDayTs);
    $startDow    = (int)date('w', $firstDayTs); // 0=週日
    $todayStr    = date('Y-m-d');
    $wkHeaders   = ['日', '一', '二', '三', '四', '五', '六'];

    $html  = '<div class="border rounded-3 bg-white p-3 h-100 shadow-xs">';
    $html .= '<div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">';
    $html .= '<span class="fw-bold text-dark"><i class="bi bi-calendar3 text-primary me-1"></i>' . $year . ' 年 ' . $month . ' 月</span>';
    $html .= '<span class="badge text-bg-light border text-muted small">點擊有標記日期檢視排程</span>';
    $html .= '</div>';
    $html .= '<table class="table table-sm table-borderless text-center mb-0 mini-cal-table"><thead><tr class="text-muted small">';
    foreach ($wkHeaders as $idx => $wh) {
        $cls = ($idx === 0) ? 'text-danger' : (($idx === 6) ? 'text-primary' : '');
        $html .= "<th class=\"{$cls}\">{$wh}</th>";
    }
    $html .= '</tr></thead><tbody><tr>';

    for ($blank = 0; $blank < $startDow; $blank++) {
        $html .= '<td></td>';
    }

    $col = $startDow;
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $events  = $schedulesByDate[$dateStr] ?? [];
        $hasEv   = !empty($events);
        $isToday = ($dateStr === $todayStr);

        $cellCls = 'mini-cal-day rounded-2 position-relative';
        if ($isToday) $cellCls .= ' is-today fw-bold';
        if ($hasEv)   $cellCls .= ' has-event fw-bold';

        $dotsHtml = '';
        if ($hasEv) {
            $dotsHtml .= '<div class="d-flex justify-content-center gap-1 mt-1">';
            foreach (array_slice($events, 0, 3) as $ev) {
                $c = htmlspecialchars($ev['color'], ENT_QUOTES);
                $dotsHtml .= "<span style=\"width:6px;height:6px;border-radius:50%;background:{$c};display:inline-block;\"></span>";
            }
            $dotsHtml .= '</div>';
        }

        $titleAttr = $hasEv ? (' title="' . count($events) . ' 筆排程（點擊查看）"') : '';
        $html .= "<td><div class=\"{$cellCls}\" data-date=\"{$dateStr}\"{$titleAttr}><span>{$day}</span>{$dotsHtml}</div></td>";

        $col++;
        if ($col === 7 && $day < $daysInMonth) {
            $html .= '</tr><tr>';
            $col = 0;
        }
    }
    while ($col > 0 && $col < 7) {
        $html .= '<td></td>';
        $col++;
    }
    $html .= '</tr></tbody></table></div>';
    return $html;
};

// =========================================================================
// 5. 撈取最新訂單、最新服務工單、最新雙向對話、最新站內通知
// =========================================================================
$latestOrders  = DB->query("SELECT o.ord_id, o.ord_no, o.ord_total, o.ord_status, o.ord_created, m.mb_name FROM fsl_orders o LEFT JOIN fsl_members m ON o.mb_id = m.mb_id ORDER BY o.ord_id DESC LIMIT 6") ?: [];
$latestTickets = DB->query("SELECT t.tkt_id, t.tkt_no, t.tkt_subject, t.tkt_status, t.tkt_priority, t.tkt_created, m.mb_name FROM fsl_service_tickets t LEFT JOIN fsl_members m ON t.mb_id = m.mb_id ORDER BY t.tkt_id DESC LIMIT 6") ?: [];
$latestMsgs    = DB->query("SELECT msg.msg_id, msg.msg_title, msg.msg_content, msg.msg_reply_status, msg.msg_created, m.mb_name FROM fsl_messages msg LEFT JOIN fsl_members m ON msg.sender_id = m.mb_id WHERE msg.parent_id = 0 AND msg.msg_status = 1 ORDER BY msg.msg_id DESC LIMIT 6") ?: [];
$latestNotis   = DB->query("SELECT no_id, no_category, no_title, no_created FROM fsl_notifications ORDER BY no_id DESC LIMIT 6") ?: [];

$pendingOrdCnt = (int)DB->single("SELECT COUNT(*) FROM fsl_orders WHERE ord_status IN (1, 2, 3, 5)");
$pendingTktCnt = (int)DB->single("SELECT COUNT(*) FROM fsl_service_tickets WHERE tkt_status IN (0, 1)");
$pendingMsgCnt = (int)DB->single("SELECT COUNT(*) FROM fsl_messages WHERE parent_id = 0 AND msg_status = 1 AND msg_reply_status = 0");
?>
<!doctype html>
<html lang="zh-Hant-TW">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fifth Season Life 人生第五季 | 營運數據與訊息儀表板</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
    <style>
        .mini-cal-table th,
        .mini-cal-table td {
            padding: 3px 2px;
            width: 14.28%;
        }

        .mini-cal-day {
            padding: 5px 2px;
            min-height: 36px;
            font-size: 0.85rem;
            border: 1px solid transparent;
            transition: all 0.15s;
        }

        .mini-cal-day.is-today {
            background-color: #fff3cd;
            border-color: #ffc107;
            color: #664d03;
        }

        .mini-cal-day.has-event {
            background-color: #eef5ff;
            border-color: #b6d4fe;
            color: #084298;
            cursor: pointer;
        }

        .mini-cal-day.has-event:hover {
            background-color: #0d6efd;
            color: #fff;
            transform: translateY(-1px);
        }

        .pulse-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #198754;
            display: inline-block;
            box-shadow: 0 0 0 0 rgba(25, 135, 84, 0.7);
            animation: pulseGreen 1.8s infinite;
        }

        @keyframes pulseGreen {
            0% {
                box-shadow: 0 0 0 0 rgba(25, 135, 84, 0.7);
            }

            70% {
                box-shadow: 0 0 0 8px rgba(25, 135, 84, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(25, 135, 84, 0);
            }
        }
    </style>
</head>

<body class="bg-body-tertiary theme-cyan p-2">

    <div class="container-fluid py-2">
        <!-- 頂部標題與即時在線指示器 -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h4 class="mb-0 fw-bold"><i class="bi bi-speedometer2 me-2"></i>營運數據與訊息指揮儀表板</h4>
                <h6 class="m-0 fw-light text-muted fs-7 lh-ms">即時監控在線人數、LINE 推播額度、資料庫健康度、近兩月排程與最新客服動態</h6>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-white text-dark border px-3 py-2 shadow-xs">
                    <span class="pulse-dot me-2"></span>目前在線：<strong class="text-success"><?php echo $onlineTotal; ?></strong> 人（會員 <?php echo $onlineMembers; ?>/管理員 <?php echo $onlineAdmins; ?>）
                </span>
                <button type="button" class="btn btn-outline-primary btn-sm fw-bold" style="padding:2px;" onclick="location.reload();">
                    <i class="bi bi-arrow-clockwise me-1"></i>即時刷新
                </button>
            </div>
        </div>

        <!-- 1. 四大核心即時 KPI 卡片 -->
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3">
                <a href="ord_list" class="text-decoration-none">
                    <div class="card border-0 shadow-sm border-start border-4 border-danger h-100">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small text-muted fw-semibold">尚未完成訂單</div>
                                <div class="fs-4 fw-bold text-danger mt-1"><?php echo $pendingOrdCnt; ?> 筆</div>
                            </div>
                            <i class="bi bi-bag-check fs-2 text-danger opacity-25"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="srv_ticket_list" class="text-decoration-none">
                    <div class="card border-0 shadow-sm border-start border-4 border-warning h-100">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small text-muted fw-semibold">待處理服務工單</div>
                                <div class="fs-4 fw-bold text-warning-emphasis mt-1"><?php echo $pendingTktCnt; ?> 件</div>
                            </div>
                            <i class="bi bi-headset fs-2 text-warning opacity-50"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="msg_list" class="text-decoration-none">
                    <div class="card border-0 shadow-sm border-start border-4 border-primary h-100">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small text-muted fw-semibold">待回覆雙向對話</div>
                                <div class="fs-4 fw-bold text-primary mt-1"><?php echo $pendingMsgCnt; ?> 串</div>
                            </div>
                            <i class="bi bi-chat-dots fs-2 text-primary opacity-25"></i>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-xl-3">
                <a href="mb_list" class="text-decoration-none">
                    <div class="card border-0 shadow-sm border-start border-4 border-success h-100">
                        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="small text-muted fw-semibold">在線人數/有效會員總數</div>
                                <div class="fs-4 fw-bold text-success mt-1"><?php echo $onlineTotal; ?> <span class="fs-6 fw-normal text-muted">/ <?php echo number_format($totalMembers); ?></span></div>
                            </div>
                            <i class="bi bi-people-fill fs-2 text-success opacity-25"></i>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- 2. 核心雙圖表區：LINE 推播總量與使用量圖表 + MySQL 資料庫健康狀況圖表 -->
        <div class="row g-3 mb-3">
            <!-- 左圖表：LINE Messaging API 推播總額度與使用量 -->
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-chat-fill text-success me-2"></i>LINE 官方帳號推播總額度與使用量</span>
                        <span class="badge <?php echo $lineApiSynced ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                            <?php echo $lineApiSynced ? 'LINE API 即時同步' : '本機統計模式'; ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-center g-3">
                            <!-- 圓環進度圖 (SVG Donut) -->
                            <div class="col-sm-5 text-center">
                                <?php
                                $radius     = 52;
                                $circum     = 2 * M_PI * $radius;
                                $dashOffset = $circum * (1 - ($lineUsagePct / 100));
                                $ringColor  = ($lineUsagePct >= 85) ? '#dc3545' : (($lineUsagePct >= 60) ? '#ffc107' : '#198754');
                                ?>
                                <svg width="140" height="140" viewBox="0 0 140 140">
                                    <circle cx="70" cy="70" r="<?php echo $radius; ?>" fill="none" stroke="#e9ecef" stroke-width="14" />
                                    <circle cx="70" cy="70" r="<?php echo $radius; ?>" fill="none" stroke="<?php echo $ringColor; ?>" stroke-width="14"
                                        stroke-dasharray="<?php echo round($circum, 2); ?>"
                                        stroke-dashoffset="<?php echo round($dashOffset, 2); ?>"
                                        stroke-linecap="round" transform="rotate(-90 70 70)" />
                                    <text x="70" y="66" text-anchor="middle" font-size="20" font-weight="bold" fill="#212529"><?php echo $lineUsagePct; ?>%</text>
                                    <text x="70" y="86" text-anchor="middle" font-size="11" fill="#6c757d">本月已用比例</text>
                                </svg>
                            </div>
                            <!-- 額度數據 + 近 7 日推播長條圖 -->
                            <div class="col-sm-7">
                                <div class="row g-2 text-center mb-3">
                                    <div class="col-4">
                                        <div class="p-2 bg-light rounded border">
                                            <div class="text-muted" style="font-size:0.72rem;">月推播總額度</div>
                                            <div class="fw-bold text-dark"><?php echo ($lineQuotaType === 'none') ? '無上限' : number_format($lineQuotaTotal); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="p-2 bg-light rounded border">
                                            <div class="text-muted" style="font-size:0.72rem;">本月已發送</div>
                                            <div class="fw-bold text-success"><?php echo number_format($lineQuotaUsed); ?> 則</div>
                                        </div>
                                    </div>
                                    <div class="col-4">
                                        <div class="p-2 bg-light rounded border">
                                            <div class="text-muted" style="font-size:0.72rem;">剩餘可用則數</div>
                                            <div class="fw-bold text-primary"><?php echo ($lineQuotaType === 'none') ? '∞' : number_format($lineRemain); ?></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="small fw-bold text-muted mb-1">近 7 日系統 LINE 推播發送趨勢：</div>
                                <?php $maxBar = max(1, max(array_column($lineDailyBars, 'cnt'))); ?>
                                <div class="d-flex align-items-end justify-content-between gap-1 pt-2 px-2 bg-light rounded border" style="height: 78px;">
                                    <?php foreach ($lineDailyBars as $bar):
                                        $hPct = max(8, (int)round(($bar['cnt'] / $maxBar) * 100));
                                    ?>
                                        <div class="text-center flex-fill">
                                            <div class="bg-success rounded-top mx-auto" style="width: 16px; height: <?php echo (int)($hPct * 0.42); ?>px;" title="<?php echo $bar['label'] . ': ' . $bar['cnt'] . ' 則'; ?>"></div>
                                            <div style="font-size: 0.65rem;" class="text-muted mt-1"><?php echo $bar['label']; ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 右圖表：MySQL 資料庫健康狀況圖表 -->
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="bi bi-database-check text-info me-2"></i>MySQL 資料庫健康狀況監控</span>
                        <a href="sys_db_maint" class="btn btn-outline-secondary btn-xs">前往資料表維護</a>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-center g-3">
                            <div class="col-sm-4 text-center">
                                <?php $hColor = ($dbHealthScore >= 90) ? 'text-success' : (($dbHealthScore >= 75) ? 'text-warning' : 'text-danger'); ?>
                                <div class="p-3 rounded-3 bg-light border">
                                    <div class="small text-muted mb-1">健康評分指標</div>
                                    <div class="display-5 fw-bold <?php echo $hColor; ?>"><?php echo $dbHealthScore; ?><span class="fs-6">分</span></div>
                                    <span class="badge <?php echo ($dbHealthScore >= 90) ? 'text-bg-success' : 'text-bg-warning'; ?>">
                                        <?php echo ($dbHealthScore >= 90) ? '運作極佳' : '建議執行最佳化'; ?>
                                    </span>
                                </div>
                                <div class="small text-muted mt-2">共 <strong><?php echo $dbTablesCount; ?></strong> 張表/<strong><?php echo number_format($dbTotalRows); ?></strong> 筆資料</div>
                            </div>

                            <div class="col-sm-8 small">
                                <?php
                                $pData  = round(($dbDataBytes / $dbTotalBytes) * 100, 1);
                                $pIndex = round(($dbIndexBytes / $dbTotalBytes) * 100, 1);
                                $pFree  = round(($dbFreeBytes / $dbTotalBytes) * 100, 1);
                                ?>
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="fw-bold text-dark">儲存空間結構分布</span>
                                    <span class="text-muted">資料 <?php echo $dbDataMB; ?>MB/索引 <?php echo $dbIndexMB; ?>MB/碎片 <?php echo $dbFreeMB; ?>MB</span>
                                </div>
                                <div class="progress mb-3" style="height: 12px;">
                                    <div class="progress-bar bg-primary" style="width: <?php echo $pData; ?>%" title="有效資料"></div>
                                    <div class="progress-bar bg-info" style="width: <?php echo $pIndex; ?>%" title="索引空間"></div>
                                    <div class="progress-bar bg-danger" style="width: <?php echo $pFree; ?>%" title="碎片空間"></div>
                                </div>

                                <div class="fw-bold text-muted mb-1">容量前 5 大資料表：</div>
                                <?php $maxTblKb = max(1, $dbTopTables[0]['size_kb'] ?? 1); ?>
                                <?php foreach ($dbTopTables as $tb):
                                    $wPct = max(6, (int)round(($tb['size_kb'] / $maxTblKb) * 100));
                                ?>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="font-monospace text-truncate" style="width: 145px;" title="<?php echo htmlspecialchars($tb['name']); ?>"><?php echo htmlspecialchars($tb['name']); ?></span>
                                        <div class="progress flex-grow-1" style="height: 7px;">
                                            <div class="progress-bar bg-secondary" style="width: <?php echo $wPct; ?>%"></div>
                                        </div>
                                        <span class="text-muted text-end" style="width: 68px;"><?php echo $tb['size_kb']; ?> KB</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. 最近兩個月（本月 + 下月）雙小日曆聯動 fsl_schedules -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold"><i class="bi bi-calendar-week text-primary me-2"></i>最近兩個月排程與課務行事曆（本月 ＋ 下月）</span>
                <div class="d-flex align-items-center gap-2 small">
                    <span><span style="width:8px;height:8px;border-radius:50%;background:#3b82f6;display:inline-block;"></span> 課程堂次</span>
                    <span><span style="width:8px;height:8px;border-radius:50%;background:#f59e0b;display:inline-block;"></span> 課前提醒</span>
                    <span><span style="width:8px;height:8px;border-radius:50%;background:#10b981;display:inline-block;"></span> 顧問預約</span>
                    <a href="sch_calendar" class="btn btn-outline-primary btn-xs ms-2">開啟完整排程日曆</a>
                </div>
            </div>
            <div class="card-body bg-light">
                <div class="row g-3">
                    <div class="col-md-6"><?php echo $fnRenderMiniMonth($m1Year, $m1Month); ?></div>
                    <div class="col-md-6"><?php echo $fnRenderMiniMonth($m2Year, $m2Month); ?></div>
                </div>
            </div>
        </div>

        <!-- 4. 最新動態四聯面板（最新訂單/最新服務工單/最新雙向對話/最新站內通知） -->
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="bi bi-receipt text-danger me-1"></i>最新訂單動態</span>
                        <a href="ord_list" class="small text-decoration-none">全部訂單 &raquo;</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <tbody>
                                <?php
                                $ordStaBadges = [
                                    1 => '<span class="badge text-bg-danger">待付款</span>',
                                    2 => '<span class="badge text-bg-warning text-dark">處理中</span>',
                                    3 => '<span class="badge text-bg-primary">已出貨</span>',
                                    4 => '<span class="badge text-bg-success">已完成</span>',
                                    5 => '<span class="badge text-bg-info text-dark">退費中</span>',
                                    6 => '<span class="badge text-bg-secondary">已取消</span>'
                                ];
                                foreach ($latestOrders as $lo): ?>
                                    <tr>
                                        <td><a href="ord_detail?currID=<?php echo (int)$lo['ord_id']; ?>" class="font-monospace fw-bold text-decoration-none"><?php echo htmlspecialchars($lo['ord_no']); ?></a></td>
                                        <td><?php echo htmlspecialchars(_fn_safe_dec_name($lo['mb_name']) ?: '會員'); ?></td>
                                        <td class="text-end fw-bold">NT$ <?php echo number_format((float)$lo['ord_total']); ?></td>
                                        <td class="text-end"><?php echo $ordStaBadges[(int)$lo['ord_status']] ?? ''; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="bi bi-headset text-warning me-1"></i>最新服務工單</span>
                        <a href="srv_ticket_list" class="small text-decoration-none">全部工單 &raquo;</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <tbody>
                                <?php foreach ($latestTickets as $lt): ?>
                                    <tr>
                                        <td><a href="srv_ticket_detail?currID=<?php echo (int)$lt['tkt_id']; ?>" class="font-monospace fw-bold text-decoration-none"><?php echo htmlspecialchars($lt['tkt_no']); ?></a></td>
                                        <td class="text-truncate" style="max-width: 210px;"><?php echo htmlspecialchars($lt['tkt_subject']); ?></td>
                                        <td class="text-end">
                                            <?php echo ((int)$lt['tkt_status'] === 0) ? '<span class="badge text-bg-danger">待受理</span>' : (((int)$lt['tkt_status'] === 1) ? '<span class="badge text-bg-primary">處理中</span>' : '<span class="badge text-bg-success">已結案</span>'); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="bi bi-chat-dots text-primary me-1"></i>最新雙向對話留言</span>
                        <a href="msg_list" class="small text-decoration-none">對話中心 &raquo;</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <tbody>
                                <?php foreach ($latestMsgs as $lm): ?>
                                    <tr>
                                        <td class="fw-bold text-nowrap"><?php echo htmlspecialchars(_fn_safe_dec_name($lm['mb_name']) ?: '會員'); ?></td>
                                        <td class="text-truncate" style="max-width: 220px;">
                                            <a href="msg_detail?currID=<?php echo (int)$lm['msg_id']; ?>" class="text-dark text-decoration-none">
                                                <?php echo htmlspecialchars(mb_substr(strip_tags($lm['msg_content']), 0, 38)); ?>
                                            </a>
                                        </td>
                                        <td class="text-end">
                                            <?php echo ((int)$lm['msg_reply_status'] === 0) ? '<span class="badge text-bg-danger">待回覆</span>' : '<span class="badge text-bg-secondary">已回覆</span>'; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white py-2 d-flex justify-content-between align-items-center">
                        <span class="fw-bold small"><i class="bi bi-bell text-success me-1"></i>最新站內通知推播紀錄</span>
                        <a href="noti_list" class="small text-decoration-none">通知中心 &raquo;</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <tbody>
                                <?php foreach ($latestNotis as $ln): ?>
                                    <tr>
                                        <td class="text-truncate" style="max-width: 280px;"><?php echo htmlspecialchars($ln['no_title']); ?></td>
                                        <td class="text-end text-muted text-nowrap"><?php echo substr((string)$ln['no_created'], 5, 11); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="dayScheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2 bg-dark text-white">
                    <h6 class="modal-title fw-bold"><i class="bi bi-calendar-event text-warning me-2"></i><span id="modalDateTitle"></span> 排程明細</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3" id="modalDayEventsBody"></div>
                <div class="modal-footer py-2">
                    <a href="sch_calendar" class="btn btn-primary btn-sm">前往排程日曆管理</a>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">關閉</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script src="../scriptFiles/iframe-state-keeper.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script>
        const SCHEDULES_MAP = <?php echo json_encode((object)$schedulesByDate, JSON_UNESCAPED_UNICODE); ?>;

        function doReDirect() {
            window.history.back();
        }

        function doButReset() {
            location.reload(true);
        }
        //*************************** *********************************//
        //***************** jQuery FUNCTIONs 區域調用 ******************//
        //*************************** *********************************//
        $(document).ready(function() {


            $('.mini-cal-day.has-event').on('click', function() {
                const dateStr = $(this).attr('data-date');
                const list = SCHEDULES_MAP[dateStr] || [];
                $('#modalDateTitle').text(dateStr);

                let html = '<div class="list-group list-group-flush small">';
                list.forEach(ev => {
                    const statusBadge = (ev.done === 1) ?
                        '<span class="badge text-bg-success">已執行/完課</span>' :
                        '<span class="badge text-bg-warning text-dark">待執行</span>';
                    html += `
                        <div class="list-group-item px-1 d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <span class="badge me-1" style="background:${ev.color};">${ev.time}</span>
                                <strong>${$('<div>').text(ev.title).html()}</strong>
                            </div>
                            ${statusBadge}
                        </div>`;
                });
                html += '</div>';
                $('#modalDayEventsBody').html(html);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('dayScheduleModal')).show();
            });

            //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
            $('body').on('keypress click', function() {
                let timerElm = window.parent.$('#timer_on_exhausted');
                if (timerElm.length) {
                    timerElm.backward_timer('reset');
                }
            });
            //--------- 寫回當前頁面的檔案名稱至外框 Footer ---------//
            if (window.parent.$('#currBaseFile').length) {
                var path = window.location.pathname;
                var fileName = path.split("/").pop().replace(/\.php$/i, '');
                window.parent.$('#currBaseFile').html(fileName + '.php');
            }
            //-------- 加載完成後更改外框主頁中樹狀目錄開合狀態 --------//
            if (window.parent && typeof window.parent.treeviewCheck === 'function') {
                window.parent.treeviewCheck('<?php echo PAGE_ITEM; ?>', '<?php echo PAGE_MARK; ?>', '');
            }
        });
    </script>
</body>

</html>