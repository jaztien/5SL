<?php
require_once(__DIR__ . '/5sladmin/includeFiles/cron.init.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/db.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/common.lib.php');
//require_once(__DIR__ . '/5sladmin/includeFiles/email.inc.php');



_fn_write_op_log(11, 1197, ['正在測試使用自定義 php 語法排程'], 9);
// 	/usr/bin/php /domains/slategray-heron-865885.hostingersite.com/public_html/cron_test3.php
// wget -O /dev/null https://slategray-heron-865885.hostingersite.com/cron_test2.php/
// curl -s "https://slategray-heron-865885.hostingersite.com/cron_test.php" > /dev/null 2>&1
?>