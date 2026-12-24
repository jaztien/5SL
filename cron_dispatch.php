<?php
// cron_dispatch.php
require_once(__DIR__ . '/5sladmin/includeFiles/cron.init.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/db.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/common.lib.php');
require_once(__DIR__ . '/5sladmin/includeFiles/email.inc.php');

if (php_sapi_name() === 'cli' || basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'cron_dispatch.php') {
    $nowLabel = date('Y-m-d H:i:s');
    $qStats   = ['processed' => 0];

    // 1. 先執行 fsl_email_queue 到期信件佇列
    if (function_exists('_fn_email_queue_worker')) {
        $qStats = _fn_email_queue_worker(100, 3);
        if (($qStats['processed'] ?? 0) > 0) {
            echo "[{$nowLabel}] Email 佇列處理：共 {$qStats['processed']} 筆（成功 {$qStats['sent']}，失敗 {$qStats['failed']}）" . PHP_EOL;
        }
    }

    // 2. 掃描 fsl_schedules 到期排程並呼叫 common.lib.php 的共用執行器
    $dueList = DB->query("
        SELECT sch_id
        FROM fsl_schedules
        WHERE sch_trigger_enable = 1
          AND sch_exec_status = 0
          AND sch_trigger_at IS NOT NULL
          AND sch_trigger_at <= NOW()
        ORDER BY sch_trigger_at ASC
        LIMIT 50
    ");

    $ran = 0;
    if (is_array($dueList)) {
        foreach ($dueList as $due) {
            echo "[{$nowLabel}] " . _fn_execute_single_schedule((int)$due['sch_id']) . PHP_EOL;
            $ran++;
        }
    }

    if ($ran === 0 && ($qStats['processed'] ?? 0) === 0) {
        echo "[{$nowLabel}] 目前無到期佇列或排程需執行。" . PHP_EOL;
    }
}
