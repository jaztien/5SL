<?php
require_once(__DIR__ . '/5sladmin/includeFiles/cron.init.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/db.inc.php');
require_once(__DIR__ . '/5sladmin/includeFiles/common.lib.php');
//require_once(__DIR__ . '/5sladmin/includeFiles/email.inc.php');



_fn_write_op_log(11, 1199, ['正在測試使用自定義 curl 語法排程'], 9);
// 	/usr/bin/php /home/u638336625/public_html/cron_test2.php
// wget -O /dev/null https://slategray-heron-865885.hostingersite.com/cron_test2.php/
// curl -s "https://slategray-heron-865885.hostingersite.com/cron_test.php" > /dev/null 2>&1
?>