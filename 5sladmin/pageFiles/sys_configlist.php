<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
//定義本頁面的代碼，用於 SideBar 的開合效果以及本頁面管理權限使用。
define('PAGE_MARK', 'PG_SYSCONFIG');
define('PAGE_ITEM', 'ITEM_SYS');
define('bkRedir', 1);
//頁面基本功能檔案(必須放置於 PAGE_MARK 定義之後)
require_once(ADMIN_PATH . 'includeFiles/page.basic.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
@require_once(ADMIN_PATH . 'includeFiles/secrets.inc.php');

// 1. 讀取一般設定檔 5sl_configurations.json 並展平進 $cr
$cr      = [];
$jsonCfg = _fn_getCachedJsonData(ADMIN_PATH . 'jsonFiles/5sl_configurations.json');
if (is_array($jsonCfg) && !empty($jsonCfg)) {
  $flatCfg = array_merge(...array_values($jsonCfg));
  foreach ($flatCfg as $k => $info) {
    $cr[$k] = is_array($info) ? ($info['config_value'] ?? '') : (string)$info;
  }
}

// 2. 讀取 secrets.inc.php 內的機密常數（優先覆蓋同名鍵值，如 zoom_clientsecret/smtp_pass 等）
$secretConstKeys = [
  'secure_crypto_key',
  'secure_hmac_key',
  'db_host',
  'db_port',
  'db_name',
  'db_user',
  'db_password',
  'zoom_accountid',
  'zoom_clientid',
  'zoom_clientsecret',
  'zoom_secrettoken',
  'smtp_pass',
  'inv_akey',
  'inv_auth',
  'inv_seed',
  'inv_token',
  'qpay_authcode',
  'qpay_hashA1',
  'qpay_hashA2',
  'qpay_hashB1',
  'qpay_hashB2',
  'google_client_id',
  'google_client_secret',
  'line_channel_id',
  'line_channel_secret',
  'line_msg_access_token',
  'line_msg_channel_secret',
  'slp_merchant_id',
  'slp_api_key',
  'slp_client_key',
  'slp_sign_key'

];
foreach ($secretConstKeys as $sk) {
  $constName = strtoupper($sk);
  if (defined($constName)) {
    $cr[$sk] = (string)constant($constName);
  }
}

?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
  <META HTTP-EQUIV="EXPIRES" CONTENT="Mon, 22 Jul 2002 11:12:01 GMT">
  <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" href="../imageFiles/favicon.ico" type="image/ico" />

  <title> Fifth Season Life 人生第五季 | 系統參數設定 </title>
  <!-- -------------------------- CSS Link -------------------------- -->
  <!-- Google Font: Source Sans Pro -->
  <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
  <!-- Bootstrap 5 & Bootstrap Icons -->
  <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <!-- Theme style (AdminLTE 4) -->
  <link rel="stylesheet" href="../cssFiles/adminlte.css">
  <!-- Custom JS style -->
  <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
  <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">
  <!-- -------------------------- /CSS Link -------------------------- -->
  <style>
    /* 測試環境開關開啟時呈現紅色警戒狀態（對應原本 custom-switch-on-danger） */
    .switch-env-danger:checked {
      background-color: #dc3545 !important;
      border-color: #dc3545 !important;
    }

    .switch-env-danger:focus {
      box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25) !important;
    }
  </style>
</head>
<!-- [變更1] 套用 AdminLTE 4 基礎背景與 theme-green 主題 -->

<body class="bg-body-tertiary theme-gray">

  <!-- 全頁框：[變更2] .wrapper 改為 .app-wrapper -->
  <div class="app-wrapper">
    <!-- 頁內全頁內容：[變更3] .content-wrapper 改為 .app-main -->
    <main class="app-main">
      <!-- 頁頭導覽條：[變更4] .content-header 改為 .app-content-header -->
      <div class="app-content-header">
        <div class="container-fluid">
          <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
              <h4 class="m-0">系統參數設定</h4>
            </div>
            <div class="col-sm-6 small">
              <ol class="breadcrumb float-sm-end mb-0">
                <li class="breadcrumb-item prevLink" onClick="window.location.replace('5sl_dashboard');">首頁
                <li class="breadcrumb-item">系統設定管理</li>
                <li class="breadcrumb-item active">系統參數設定</li>
              </ol>
            </div>
          </div>
        </div>
      </div>
      <!-- /頁頭導覽條 -->

      <!-- 主要內容區域：[變更6] .content 改為 .app-content -->
      <div class="app-content">
        <div class="container-fluid tab-pane active" id="sysinfo">
          <form id="form_sysinfo" name="form_sysinfo" method="post" action="../funcFiles/sys_act_func.php" data-formmode="infoupdate" data-func="func_sys_config" class="needs-validation" novalidate>
            <div class="row g-3">
              <!-- ==================== 左側欄位 ==================== -->
              <div class="col-md-6">

                <!-- 1. 公司基本資料卡片（修正 LOGO 層級浮於色塊上方） -->
                <div class="card shadow-sm mb-3 overflow-hidden">
                  <div class="card-header text-bg-info bg-gradient py-3 pb-5 text-center border-0">
                    <h4 class="mb-1 fw-bold">Fifth Season Life</h4>
                    <div class="small opacity-75">人生第五季生命藝術工作室</div>
                  </div>
                  <!-- [修正] 加上 position-relative z-1 提升層級 -->
                  <div class="text-center position-relative z-1" style="margin-top: -42px;">
                    <img class="rounded-circle shadow border border-3 border-white bg-white" src="../imageFiles/logoSRGB.jpg" alt="5SL Logo" width="84" height="84">
                  </div>
                  <div class="card-body pt-3">
                    <div class="mb-3">
                      <label for="comp_fullname" class="form-label">公司全名</label>
                      <input type="text" class="form-control" id="comp_fullname" name="comp_fullname" value="<?php echo $cr['comp_fullname'] ?? ''; ?>" placeholder="公司全名" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="comp_enname" class="form-label">公司英文全名</label>
                      <input type="text" class="form-control" id="comp_enname" name="comp_enname" value="<?php echo $cr['comp_enname'] ?? ''; ?>" placeholder="公司英文全名" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="comp_shortname" class="form-label">公司簡稱</label>
                        <input type="text" class="form-control" id="comp_shortname" name="comp_shortname" value="<?php echo $cr['comp_shortname'] ?? ''; ?>" placeholder="公司簡稱" required<?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="comp_enshort" class="form-label">公司英文簡稱</label>
                        <input type="text" class="form-control" id="comp_enshort" name="comp_enshort" value="<?php echo $cr['comp_enshort'] ?? ''; ?>" placeholder="公司英文簡稱" required<?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="comp_abbr" class="form-label">公司縮寫</label>
                        <input type="text" class="form-control" id="comp_abbr" name="comp_abbr" value="<?php echo $cr['comp_abbr'] ?? ''; ?>" placeholder="公司縮寫" required<?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="comp_enabbr" class="form-label">公司英文縮寫</label>
                        <input type="text" class="form-control" id="comp_enabbr" name="comp_enabbr" value="<?php echo $cr['comp_enabbr'] ?? ''; ?>" placeholder="公司英文縮寫" required<?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="comp_address" class="form-label">公司住址</label>
                      <input type="text" class="form-control" id="comp_address" name="comp_address" value="<?php echo $cr['comp_address'] ?? ''; ?>" placeholder="公司住址" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="comp_email" class="form-label">電子郵件</label>
                      <input type="email" class="form-control" id="comp_email" name="comp_email" value="<?php echo $cr['comp_email'] ?? ''; ?>" placeholder="電子郵件" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="comp_tel" class="form-label">公司電話</label>
                      <input type="text" class="form-control" id="comp_tel" name="comp_tel" value="<?php echo $cr['comp_tel'] ?? ''; ?>" placeholder="公司電話" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="comp_tollfree" class="form-label">免付費電話</label>
                      <input type="text" class="form-control" id="comp_tollfree" name="comp_tollfree" value="<?php echo $cr['comp_tollfree'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="comp_fax" class="form-label">傳真號碼</label>
                      <input type="text" class="form-control" id="comp_fax" name="comp_fax" value="<?php echo $cr['comp_fax'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-0">
                      <label for="comp_fax" class="form-label">官網網址</label>
                      <input type="text" class="form-control" id="comp_url" name="comp_url" value="<?php echo $cr['comp_url'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

                <!-- 1-2. 站內加密設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-dark bg-gradient d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0"><i class="bi bi-wallet2 me-2 text-warning"></i>站內加密設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between p-2 mb-3 bg-light rounded border">
                      <div>
                        <div class="text-danger" style="font-size: 0.72rem;">更改以下的加密金鑰會導致之前的加密儲存資料無法正常解密，必須同步重新加密之前的舊資料。</div>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="slp_api_key" class="form-label">可逆式加密金鑰</label>
                      <input type="text" class="form-control" id="secure_crypto_key" name="secure_crypto_key" value="<?php echo htmlspecialchars($cr['secure_crypto_key'] ?? ''); ?>" placeholder="請填入可逆式加密金鑰" readonly>
                    </div>
                    <div class="mb-3">
                      <label for="slp_client_key" class="form-label">Hash HMAC 金鑰</label>
                      <input type="text" class="form-control" id="secure_hmac_key" name="secure_hmac_key" value="<?php echo htmlspecialchars($cr['secure_hmac_key'] ?? ''); ?>" placeholder="請填入 HMAC 金鑰" readonly>
                    </div>
                  </div>
                </div>

                <!-- 2. 郵件與 SMTP 設定卡片 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-danger">
                    <h5 class="card-title mb-0"><i class="bi bi-envelope-at me-2"></i>郵件與 SMTP 設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between p-2 mb-3 bg-light rounded border">
                      <div>
                        <span class="fw-bold text-dark small"><i class="bi bi-envelope-check-fill text-primary me-1"></i>全站站內通知同步寄送電子郵件</span>
                        <div class="text-muted" style="font-size: 0.72rem;">開啟後，凡發送站內通知皆同步寄出相同內容 Email</div>
                      </div>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="mail_noti_enable" name="mail_noti_enable" value="1" <?php echo (!isset($cr['mail_noti_enable']) || $cr['mail_noti_enable'] == "1") ? " checked" : ""; ?><?php echo NdisAble; ?>>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="mail_notifyadd" class="form-label">系統通知信箱</label>
                      <input type="email" class="form-control" id="mail_notifyadd" name="mail_notifyadd" value="<?php echo $cr['mail_notifyadd'] ?? ''; ?>" placeholder="系統通知信箱" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="mail_notifytItle" class="form-label">通知對象</label>
                      <input type="text" class="form-control" id="mail_notifytItle" name="mail_notifytItle" value="<?php echo $cr['mail_notifytItle'] ?? ''; ?>" placeholder="通知對象" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="mail_cc1add" class="form-label">副本信箱1</label>
                        <input type="text" class="form-control" id="mail_cc1add" name="mail_cc1add" value="<?php echo $cr['mail_cc1add'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="mail_cc1title" class="form-label">副本信箱1抬頭</label>
                        <input type="text" class="form-control" id="mail_cc1title" name="mail_cc1title" value="<?php echo $cr['mail_cc1title'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="mail_cc2add" class="form-label">副本信箱2</label>
                        <input type="text" class="form-control" id="mail_cc2add" name="mail_cc2add" value="<?php echo $cr['mail_cc2add'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="mail_cc2title" class="form-label">副本信箱2抬頭</label>
                        <input type="text" class="form-control" id="mail_cc2title" name="mail_cc2title" value="<?php echo $cr['mail_cc2title'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="mail_bcc1add" class="form-label">密件副本信箱1</label>
                        <input type="text" class="form-control" id="mail_bcc1add" name="mail_bcc1add" value="<?php echo $cr['mail_bcc1add'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="mail_bcc1title" class="form-label">密件副本信箱1抬頭</label>
                        <input type="text" class="form-control" id="mail_bcc1title" name="mail_bcc1title" value="<?php echo $cr['mail_bcc1title'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="mail_bcc2add" class="form-label">密件副本信箱2</label>
                        <input type="text" class="form-control" id="mail_bcc2add" name="mail_bcc2add" value="<?php echo $cr['mail_bcc2add'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="mail_bcc2title" class="form-label">密件副本信箱2抬頭</label>
                        <input type="text" class="form-control" id="mail_bcc2title" name="mail_bcc2title" value="<?php echo $cr['mail_bcc2title'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <hr class="grouphr">
                    <div class="groupfield fw-bold mb-2 text-secondary">SMTP 伺服器</div>
                    <div class="mb-3">
                      <label for="mail_fromadd" class="form-label">寄件信箱</label>
                      <input type="text" class="form-control" id="mail_fromadd" name="mail_fromadd" value="<?php echo $cr['mail_fromadd'] ?? ''; ?>" placeholder="寄件信箱" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="mail_fromtitle" class="form-label">寄件人抬頭</label>
                      <input type="text" class="form-control" id="mail_fromtitle" name="mail_fromtitle" value="<?php echo $cr['mail_fromtitle'] ?? ''; ?>" placeholder="寄件人抬頭" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="smtp_host" class="form-label">SMTP 伺服器</label>
                      <input type="text" class="form-control" id="smtp_host" name="smtp_host" value="<?php echo $cr['smtp_host'] ?? ''; ?>" placeholder="SMTP 伺服器" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="smtp_accuont" class="form-label"><i class="bi bi-question-circle-fill text-dark me-1" data-bs-toggle="tooltip" data-bs-placement="top" title="Gmail 或 Google Workspace 信箱"></i>SMTP 使用者帳號</label>
                        <input type="text" class="form-control" id="smtp_accuont" name="smtp_accuont" value="<?php echo $cr['smtp_accuont'] ?? ''; ?>" placeholder="SMTP 帳號" required<?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="smtp_pass" class="form-label">SMTP 密碼</label>
                        <input type="text" class="form-control" id="smtp_pass" name="smtp_pass" value="<?php echo $cr['smtp_pass'] ?? ''; ?>" placeholder="SMTP 密碼" required<?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2">
                      <div class="col-sm-4">
                        <label for="smtp_smode" class="form-label">加密方式 smtp_smode</label>
                        <select class="form-select" id="smtp_smode" name="smtp_smode" <?php echo NreadOnly; ?>>
                          <option value="tls" <?php if (isset($cr['smtp_smode']) && $cr['smtp_smode'] == "tls") echo " selected"; ?>>TLS</option>
                          <option value="ssl" <?php if (isset($cr['smtp_smode']) && $cr['smtp_smode'] == "ssl") echo " selected"; ?>>SSL</option>
                        </select>
                      </div>
                      <div class="col-sm-4">
                        <label for="smtp_tlsport" class="form-label">TLS 連接埠</label>
                        <input type="text" class="form-control" id="smtp_tlsport" name="smtp_tlsport" value="<?php echo $cr['smtp_tlsport'] ?? ''; ?>" placeholder="TLS 連接埠" required<?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-4">
                        <label for="smtp_sslport" class="form-label">SSL 連接埠</label>
                        <input type="text" class="form-control" id="smtp_sslport" name="smtp_sslport" value="<?php echo $cr['smtp_sslport'] ?? ''; ?>" placeholder="SSL 連接埠" required<?php echo NreadOnly; ?>>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- 3. Zoom API 設定卡片 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-primary bg-gradient d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0"><i class="bi bi-camera-video me-2"></i>Zoom API</h5>
                    <button type="button" id="btnZoomPing" class="btn btn-sm btn-light text-primary fw-semibold ms-auto" title="測試 Zoom API 連線" data-bs-toggle="tooltip" data-bs-placement="top">
                      <i class="bi bi-plug-fill me-1"></i>測試連線
                    </button>
                  </div>
                  <div class="card-body">
                    <div class="mb-3">
                      <label for="zoom_accountid" class="form-label">帳戶ID (Account ID)</label>
                      <input type="text" class="form-control" id="zoom_accountid" name="zoom_accountid" value="<?php echo $cr['zoom_accountid'] ?? ''; ?>" placeholder="帳戶ID(Account ID)" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="zoom_clientid" class="form-label">用戶ID (Client ID)</label>
                      <input type="text" class="form-control" id="zoom_clientid" name="zoom_clientid" value="<?php echo $cr['zoom_clientid'] ?? ''; ?>" placeholder="用戶ID(Client ID)" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="zoom_clientsecret" class="form-label">用戶密鑰 (Client Secret)</label>
                      <input type="text" class="form-control" id="zoom_clientsecret" name="zoom_clientsecret" value="<?php echo $cr['zoom_clientsecret'] ?? ''; ?>" placeholder="用戶密鑰(Client Secret)" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-0">
                      <label for="zoom_secrettoken" class="form-label">安全憑證 (Secret Token)</label>
                      <input type="text" class="form-control" id="zoom_secrettoken" name="zoom_secrettoken" value="<?php echo $cr['zoom_secrettoken'] ?? ''; ?>" placeholder="安全憑證(Secret Token)" required<?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

                <!-- 3-2. Google & LINE 第三方登入與推播憑證卡片 -->

                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-danger bg-gradient d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0"><i class="bi bi-google fs-4 me-2"></i> Google OAuth 憑證</h5>
                    <button type="button" id="btnGooglePing" class="btn btn-sm btn-light text-danger fw-semibold ms-auto" title="驗證 Google 憑證及官方帳號連線" data-bs-toggle="tooltip" data-bs-placement="top">
                      <i class="bi bi-plug-fill me-1"></i>測試連線
                    </button>
                  </div>
                  <div class="card-body">
                    <div class="fw-bold small text-danger mb-2"><i class="bi bi-google me-1"></i>Google OAuth 2.0 登入</div>
                    <div class="mb-3">
                      <label for="google_client_id" class="form-label">Google Client ID</label>
                      <input type="text" class="form-control" id="google_client_id" name="google_client_id" value="<?php echo htmlspecialchars($cr['google_client_id'] ?? ''); ?>" placeholder="://googleusercontent.com" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="google_client_secret" class="form-label">Google Client Secret</label>
                      <input type="text" class="form-control" id="google_client_secret" name="google_client_secret" value="<?php echo htmlspecialchars($cr['google_client_secret'] ?? ''); ?>" placeholder="GOCSPX-xxxx" <?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-success bg-gradient d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0"><i class="bi bi-line fs-4 me-2"></i> LINE OAuth 憑證</h5>
                    <button type="button" id="btnLinePing" class="btn btn-sm btn-light text-success fw-semibold ms-auto" title="驗證 LINE 憑證及官方帳號連線" data-bs-toggle="tooltip" data-bs-placement="top">
                      <i class="bi bi-plug-fill me-1"></i>測試連線
                    </button>
                  </div>
                  <div class="card-body">
                    <hr class="grouphr">
                    <div class="fw-bold small text-success mb-2"><i class="bi bi-chat-fill me-1"></i>LINE Login v2.1 &amp; Messaging API 推播</div>
                    <div class="row g-2 mb-3">
                      <div class="mb-3">
                        <label for="line_channel_id" class="form-label">LINE Login Channel ID</label>
                        <input type="text" class="form-control" id="line_channel_id" name="line_channel_id" value="<?php echo htmlspecialchars($cr['line_channel_id'] ?? ''); ?>" placeholder="純數字 Channel ID" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="mb-3">
                        <label for="line_oa_basic_id" class="form-label">官方帳號 ID（含 @） </label>
                        <input type="text" class="form-control" id="line_oa_basic_id" name="line_oa_basic_id" value="<?php echo htmlspecialchars($cr['line_oa_basic_id'] ?? ''); ?>" placeholder="例如：@5slstudio" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="line_channel_secret" class="form-label">LINE Login Channel Secret</label>
                      <input type="text" class="form-control" id="line_channel_secret" name="line_channel_secret" value="<?php echo htmlspecialchars($cr['line_channel_secret'] ?? ''); ?>" placeholder="LINE Login Channel Secret" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="line_msg_channel_secret" class="form-label">Messaging API Channel Secret（Webhook 簽章）</label>
                      <input type="text" class="form-control" id="line_msg_channel_secret" name="line_msg_channel_secret" value="<?php echo htmlspecialchars($cr['line_msg_channel_secret'] ?? ''); ?>" placeholder="Messaging API Channel Secret" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-0">
                      <label for="line_msg_access_token" class="form-label">Messaging API Access Token（Long-lived） </label>
                      <input type="text" class="form-control" id="line_msg_access_token" name="line_msg_access_token" value="<?php echo htmlspecialchars($cr['line_msg_access_token'] ?? ''); ?>" placeholder="貼上長期有效的 Channel Access Token" <?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

              </div>
              <!-- /左側欄位 -->

              <!-- ==================== 右側欄位 ==================== -->
              <div class="col-md-6">

                <!-- 4. 系統訊息設定卡片 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-warning">
                    <h5 class="card-title mb-0"><i class="bi bi-hdd-rack me-2"></i>系統訊息與維修模式</h5>
                  </div>
                  <div class="card-body">
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="sys_serverstatus" class="form-label">主機停機狀態</label>
                        <select class="form-select" id="sys_serverstatus" name="sys_serverstatus" <?php echo NreadOnly; ?>>
                          <option value="1" <?php if (!isset($cr['sys_serverstatus']) || $cr['sys_serverstatus'] == 1) echo " selected"; ?>>1 - 正常運行中</option>
                          <option value="2" <?php if (isset($cr['sys_serverstatus']) && $cr['sys_serverstatus'] >= 2) echo " selected"; ?>>2 - 停機維修模式</option>
                        </select>
                      </div>
                      <div class="col-sm-6">
                        <label for="sys_maintkey" class="form-label">維修人員通行密鑰</label>
                        <input type="text" class="form-control" id="sys_maintkey" name="sys_maintkey" value="<?php echo htmlspecialchars($cr['sys_maintkey'] ?? '5sl_staff_2026'); ?>" placeholder="例如：5sl_staff_2026" <?php echo NreadOnly; ?>>
                      </div>
                    </div>

                    <!-- 維修人員專屬預覽網址提示列（選為停機維修模式時自動亮起） -->
                    <div id="maintBypassHintBox" class="p-2 px-3 mb-3 rounded border border-warning bg-warning-subtle small <?php echo (isset($cr['sys_serverstatus']) && (int)$cr['sys_serverstatus'] >= 2) ? '' : 'd-none'; ?>">
                      <div class="fw-bold text-dark mb-1"><i class="bi bi-shield-lock-fill text-warning me-1"></i>維修人員前台正常瀏覽網址：</div>
                      <div class="input-group input-group-sm">
                        <input type="text" class="form-control font-monospace bg-white" id="maintPreviewUrlInput" readonly value="">
                        <button type="button" class="btn btn-dark text-warning fw-bold" id="btnCopyMaintUrl">複製網址</button>
                      </div>
                    </div>

                    <div class="mb-3">
                      <label for="sys_stopbrief" class="form-label">停機簡述（彈窗標題）</label>
                      <input type="text" class="form-control" id="sys_stopbrief" name="sys_stopbrief" value="<?php echo htmlspecialchars($cr['sys_stopbrief'] ?? ''); ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="sys_stopdes" class="form-label">停機說明（彈窗內容）</label>
                      <textarea class="form-control" id="sys_stopdes" name="sys_stopdes" rows="3" <?php echo NreadOnly; ?>><?php echo htmlspecialchars($cr['sys_stopdes'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-0">
                      <label for="sys_stopdirto" class="form-label">停機指向網址（選填）</label>
                      <input type="text" class="form-control" id="sys_stopdirto" name="sys_stopdirto" value="<?php echo htmlspecialchars($cr['sys_stopdirto'] ?? ''); ?>" <?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

                <!-- 4-2. 資料庫設定卡片（含維修模式資料庫開關） -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-fsl-plum">
                    <h5 class="card-title mb-0"><i class="bi bi-database-gear me-2"></i>資料庫設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="mb-3">
                      <label for="db_dbstatus" class="form-label fw-bold">資料庫啟用狀態</label>
                      <select class="form-select" id="db_dbstatus" name="db_dbstatus" <?php echo NreadOnly; ?>>
                        <option value="1" <?php if (!isset($cr['db_dbstatus']) || $cr['db_dbstatus'] == 1) echo " selected"; ?>>1 - 資料庫正常啟用</option>
                        <option value="2" <?php if (isset($cr['db_dbstatus']) && $cr['db_dbstatus'] == 2) echo " selected"; ?>>2 - 資料庫停機維護（前台隱藏花絮與價格區）</option>
                      </select>
                      <div class="form-text text-muted small">當「主機停機狀態 = 2」且本項設為「2」時，首頁將跳過資料庫連線並隱藏「課程&amp;活動花絮」、「課程價格方案」與導航列「價格」按鈕。</div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-8">
                        <label for="db_host" class="form-label">資料庫主機 (DB_HOST)</label>
                        <input type="text" class="form-control" id="db_host" name="db_host" value="<?php echo htmlspecialchars($cr['db_host'] ?? '127.0.0.1'); ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-4">
                        <label for="db_port" class="form-label">連接埠 (DB_PORT)</label>
                        <input type="text" class="form-control" id="db_port" name="db_port" value="<?php echo htmlspecialchars($cr['db_port'] ?? '3306'); ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2">
                      <div class="col-sm-4">
                        <label for="db_name" class="form-label">資料庫名稱</label>
                        <input type="text" class="form-control" id="db_name" name="db_name" value="<?php echo htmlspecialchars($cr['db_name'] ?? ''); ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-4">
                        <label for="db_user" class="form-label">資料庫帳號</label>
                        <input type="text" class="form-control" id="db_user" name="db_user" value="<?php echo htmlspecialchars($cr['db_user'] ?? ''); ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-4">
                        <label for="db_password" class="form-label">資料庫密碼</label>
                        <input type="text" class="form-control" id="db_password" name="db_password" value="<?php echo htmlspecialchars($cr['db_password'] ?? ''); ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- 5. 後台功能參數設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-info">
                    <h5 class="card-title mb-0"><i class="bi bi-sliders me-2"></i>後台功能參數設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="mb-3">
                      <label for="sys_version" class="form-label">系統版本</label>
                      <input type="text" class="form-control" id="sys_version" name="sys_version" value="<?php echo $cr['sys_version'] ?? ''; ?>">
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="sys_lang" class="form-label">主顯示語言</label>
                        <select class="form-select" id="sys_lang" name="sys_lang">
                          <option value="zh-tw" selected>繁體中文</option>
                        </select>
                      </div>
                      <div class="col-sm-6">
                        <label for="sys_idleout" class="form-label">閒置登出時限</label>
                        <input type="text" class="form-control" id="sys_idleout" name="sys_idleout" value="<?php echo $cr['sys_idleout'] ?? ''; ?>" placeholder="閒置登出時限" required>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="page_title" class="form-label">頁面抬頭</label>
                      <input type="text" class="form-control" id="page_title" name="page_title" value="<?php echo $cr['page_title'] ?? ''; ?>" placeholder="頁面抬頭" required>
                    </div>
                    <div class="mb-0">
                      <label for="page_metades" class="form-label">頁面描述</label>
                      <textarea class="form-control" id="page_metades" name="page_metades" rows="3"><?php echo $cr['page_metades'] ?? ''; ?></textarea>
                    </div>
                  </div>
                </div>
                <!-- 5-2. SHOPLINE Payments 線上金流參數設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-dark bg-gradient d-flex align-items-center justify-content-between">
                    <h5 class="card-title mb-0"><i class="bi bi-wallet2 me-2 text-warning"></i>SHOPLINE Payments 線上金流</h5>
                    <span class="badge bg-warning text-dark ms-auto">主力金流</span>
                  </div>
                  <div class="card-body">
                    <div class="d-flex align-items-center gap-3">
                      <span class="fw-semibold text-success">正式環境 (Live)</span>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input switch-env-danger" type="checkbox" role="switch" id="slp_test" name="slp_test" value="1" <?php echo (!isset($cr['slp_test']) || $cr['slp_test'] == "1") ? " checked" : ""; ?><?php echo NdisAble; ?>>
                        <label class="form-check-label fw-semibold text-danger" for="slp_test">沙盒測試環境 (Sandbox)</label>
                      </div>
                    </div>
                    <hr>
                    <div class="mb-3">
                      <label for="slp_merchant_id" class="form-label">特店編號 (Merchant ID)</label>
                      <input type="text" class="form-control" id="slp_merchant_id" name="slp_merchant_id" value="<?php echo htmlspecialchars($cr['slp_merchant_id'] ?? ''); ?>" placeholder="請填入 SHOPLINE Payments Merchant ID" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="slp_api_key" class="form-label">API 金鑰 (API Key)</label>
                      <input type="text" class="form-control" id="slp_api_key" name="slp_api_key" value="<?php echo htmlspecialchars($cr['slp_api_key'] ?? ''); ?>" placeholder="請填入 API Key" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="slp_client_key" class="form-label">前端用戶金鑰 (Client Key)</label>
                      <input type="text" class="form-control" id="slp_client_key" name="slp_client_key" value="<?php echo htmlspecialchars($cr['slp_client_key'] ?? ''); ?>" placeholder="請填入 Client Key" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="slp_sign_key" class="form-label">Webhook 簽章密鑰 (Sign Key)</label>
                      <input type="text" class="form-control" id="slp_sign_key" name="slp_sign_key" value="<?php echo htmlspecialchars($cr['slp_sign_key'] ?? ''); ?>" placeholder="請填入 Webhook Sign Key（用於驗證付款成功通知）" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="p-2 bg-light rounded border small text-muted">
                      <strong>Webhook 通知接收網址（請貼至 SHOPLINE 後台）：</strong><br>
                      <code class="text-primary">https://xn--cjs57rx3scsg.com</code>
                    </div>
                  </div>
                </div>

                <!-- 6. 線上支付參數設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-primary">
                    <h5 class="card-title mb-0"><i class="bi bi-credit-card me-2"></i>線上支付參數設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="d-flex align-items-center gap-3">
                      <span class="fw-semibold text-success">正式環境</span>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input switch-env-danger" type="checkbox" role="switch" id="qpay_test" name="qpay_test" value="1" <?php echo isset($cr['qpay_test']) && $cr['qpay_test'] == "1" ? " checked" : ""; ?><?php echo NdisAble; ?>>
                        <label class="form-check-label fw-semibold text-danger" for="qpay_test">測試環境</label>
                      </div>
                    </div>
                    <hr>
                    <div class="mb-3">
                      <label for="qpay_url" class="form-label">正式API網址</label>
                      <input type="text" class="form-control" id="qpay_url" name="qpay_url" value="<?php echo $cr['qpay_url'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="qpay_testurl" class="form-label">測試API網址</label>
                      <input type="text" class="form-control" id="qpay_testurl" name="qpay_testurl" value="<?php echo $cr['qpay_testurl'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="qpay_shopno" class="form-label">商店代號</label>
                      <input type="text" class="form-control" id="qpay_shopno" name="qpay_shopno" value="<?php echo $cr['qpay_shopno'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="qpay_authcode" class="form-label">授權認證金鑰</label>
                      <input type="text" class="form-control" id="qpay_authcode" name="qpay_authcode" value="<?php echo $cr['qpay_authcode'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="qpay_hashA1" class="form-label">雜湊值A1</label>
                        <input type="text" class="form-control" id="qpay_hashA1" name="qpay_hashA1" value="<?php echo $cr['qpay_hashA1'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="qpay_hashA2" class="form-label">雜湊值A2</label>
                        <input type="text" class="form-control" id="qpay_hashA2" name="qpay_hashA2" value="<?php echo $cr['qpay_hashA2'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="qpay_hashB1" class="form-label">雜湊值B1</label>
                        <input type="text" class="form-control" id="qpay_hashB1" name="qpay_hashB1" value="<?php echo $cr['qpay_hashB1'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="qpay_hashB2" class="form-label">雜湊值B2</label>
                        <input type="text" class="form-control" id="qpay_hashB2" name="qpay_hashB2" value="<?php echo $cr['qpay_hashB2'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="qpay_returnurl" class="form-label">回傳值接收器URL(即時)</label>
                      <input type="text" class="form-control" id="qpay_returnurl" name="qpay_returnurl" value="<?php echo $cr['qpay_returnurl'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-0">
                      <label for="qpay_backendurl" class="form-label">回傳值接收器URL(排程)</label>
                      <input type="text" class="form-control" id="qpay_backendurl" name="qpay_backendurl" value="<?php echo $cr['qpay_backendurl'] ?? ''; ?>" <?php echo NreadOnly; ?>>
                    </div>
                  </div>
                </div>

                <!-- 7. 發票開立參數設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-success">
                    <h5 class="card-title mb-0"><i class="bi bi-receipt me-2"></i>發票開立參數設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between p-2 mb-3 bg-light rounded border">
                      <div>
                        <span class="fw-bold text-dark small"><i class="bi bi-receipt-cutoff text-success me-1"></i>啟用電子發票自動開立功能</span>
                        <div class="text-muted" style="font-size: 0.72rem;">關閉時改採紙本發票或免開發票，所有電子發票開立功能暫停使用</div>
                      </div>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="inv_enable" name="inv_enable" value="1" <?php echo (!isset($cr['inv_enable']) || $cr['inv_enable'] == "1") ? " checked" : ""; ?><?php echo NdisAble; ?>>
                      </div>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                      <span class="fw-semibold text-success">正式環境</span>
                      <div class="form-check form-switch mb-0">
                        <input class="form-check-input switch-env-danger" type="checkbox" role="switch" id="inv_test" name="inv_test" value="1" <?php echo isset($cr['inv_test']) && $cr['inv_test'] == "1" ? " checked" : ""; ?><?php echo NdisAble; ?>>
                        <label class="form-check-label fw-semibold text-danger" for="inv_test">測試環境</label>
                      </div>
                    </div>
                    <hr>
                    <div class="mb-3">
                      <label for="inv_url" class="form-label">正式API網址</label>
                      <input type="text" class="form-control" id="inv_url" name="inv_url" value="<?php echo $cr['inv_url'] ?? ''; ?>" placeholder="正式API網址" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="inv_testurl" class="form-label">測試API網址</label>
                      <input type="text" class="form-control" id="inv_testurl" name="inv_testurl" value="<?php echo $cr['inv_testurl'] ?? ''; ?>" placeholder="測試API網址" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="inv_taxid" class="form-label">營業人統一編號</label>
                        <input type="text" class="form-control" id="inv_taxid" name="inv_taxid" value="<?php echo $cr['inv_taxid'] ?? ''; ?>" placeholder="營業人統一編號" required<?php echo NreadOnly; ?>>
                      </div>
                      <div class="col-sm-6">
                        <label for="inv_seed" class="form-label">編碼鹽值</label>
                        <input type="text" class="form-control" id="inv_seed" name="inv_seed" value="<?php echo $cr['inv_seed'] ?? ''; ?>" placeholder="編碼鹽值" required<?php echo NreadOnly; ?>>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label for="inv_akey" class="form-label">啟動序號</label>
                      <input type="text" class="form-control" id="inv_akey" name="inv_akey" value="<?php echo $cr['inv_akey'] ?? ''; ?>" placeholder="啟動序號" required<?php echo NreadOnly; ?>>
                    </div>
                    <div class="mb-3">
                      <label for="inv_auth" class="form-label">驗證編碼</label>
                      <input type="text" class="form-control" id="inv_auth" name="inv_auth" value="<?php echo $cr['inv_auth'] ?? ''; ?>" placeholder="驗證編碼" required readonly>
                    </div>
                    <div class="mb-3">
                      <label for="inv_token" class="form-label">用戶認證碼</label>
                      <div class="input-group">
                        <input type="text" class="form-control" id="inv_token" name="inv_token" value="<?php echo $cr['inv_token'] ?? ''; ?>" placeholder="用戶認證碼" required>
                        <button type="button" id="getNewToken" name="getNewToken" class="btn btn-success">重新取得認證碼</button>
                      </div>
                    </div>
                    <div class="mb-0">
                      <label for="inv_tokendate" class="form-label">認證碼取得日期時間</label>
                      <input type="text" class="form-control" id="inv_tokendate" name="inv_tokendate" value="<?php echo $cr['inv_tokendate'] ?? ''; ?>" placeholder="認證碼取得日期時間" required readonly>
                    </div>
                  </div>
                </div>

                <!-- 8. 圖像參數設定 -->
                <div class="card shadow-sm mb-3">
                  <div class="card-header text-bg-secondary">
                    <h5 class="card-title mb-0"><i class="bi bi-images me-2"></i>圖像參數設定</h5>
                  </div>
                  <div class="card-body">
                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="image_title" class="form-label">主顯示語言</label>
                        <input type="text" class="form-control" id="image_title" name="image_title" value="<?php echo $cr['image_title'] ?? ''; ?>">
                      </div>
                      <div class="col-sm-6">
                        <label for="web_title" class="form-label">備用標題</label>
                        <input type="text" class="form-control" id="web_title" name="web_title" value="<?php echo $cr['web_title'] ?? ''; ?>">
                      </div>
                    </div>

                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="md_photoW" class="form-label">課程商品圖像尺寸：寬</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_photoW" name="md_photoW" value="<?php echo $cr['md_photoW'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                      <div class="col-sm-6">
                        <label for="md_photoH" class="form-label">高</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_photoH" name="md_photoH" value="<?php echo $cr['md_photoH'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                    </div>

                    <div class="row g-2 mb-3">
                      <div class="col-sm-6">
                        <label for="md_thumbMW" class="form-label">課程商品中縮圖尺寸：寬</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_thumbMW" name="md_thumbMW" value="<?php echo $cr['md_thumbMW'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                      <div class="col-sm-6">
                        <label for="md_thumbMH" class="form-label">高</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_thumbMH" name="md_thumbMH" value="<?php echo $cr['md_thumbMH'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                    </div>

                    <div class="row g-2 mb-0">
                      <div class="col-sm-6">
                        <label for="md_thumbSW" class="form-label">課程商品小縮圖尺寸：寬</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_thumbSW" name="md_thumbSW" value="<?php echo $cr['md_thumbSW'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                      <div class="col-sm-6">
                        <label for="md_thumbSH" class="form-label">高</label>
                        <div class="input-group">
                          <input type="text" class="form-control" id="md_thumbSH" name="md_thumbSH" value="<?php echo $cr['md_thumbSH'] ?? ''; ?>">
                          <span class="input-group-text">px</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

              </div>
              <!-- /右側欄位 -->
            </div>
          </form>
        </div>
      </div>
      <!-- /主要內容區域 -->
    </main>
    <!-- /頁內全頁內容 -->
  </div>
  <!-- /全頁框 -->

  <!-- ------------------------ Scripts Link ------------------------ -->
  <!-- jQuery -->
  <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <!-- Bootstrap 5 -->
  <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <!-- 5SeasonLife App -->
  <script src="../scriptFiles/adminlte.js"></script>
  <script src="../scriptFiles/page.basic.js"></script>
  <script src="../scriptFiles/iframe-state-keeper.js"></script>
  <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
  <!-- ------------------------ /Scripts Link ------------------------ -->
  <script type="text/javascript">
    // 內建 Bootstrap 5 原生表單驗證
    function validateBS5Form($form) {
      if (!$form || $form.length === 0) return true;
      const formEl = $form.get(0);
      const isValid = formEl.checkValidity();
      formEl.classList.add('was-validated');
      return isValid;
    }

    // 安全提示呼叫（兼容 showBS5Toast 與舊版 toastr）
    function sendNotify(type, msg) {
      if (window.parent && typeof window.parent.showBS5Toast === 'function') {
        window.parent.showBS5Toast(type, msg);
      } else if (window.parent && window.parent.toastr) {
        window.parent.toastr[type](msg);
      } else {
        alert(msg);
      }
    }
    ////////////////////////////////////////////////////////////////     
    // ------------------ JAVASCRIPTS FUNCTIONs ----------------- //
    ////////////////////////////////////////////////////////////////
    function doReDirect() {
      window.history.back();
    }

    // 當「儲存」按鈕按下時的動作
    function doButSave() {
      var frm = $('#form_sysinfo');
      if (!validateBS5Form(frm)) {
        sendNotify('warning', '請檢查標示紅框的必填或格式錯誤欄位！');
        return false;
      } else {
        ajaxPOST(frm);
      }
    }

    // 當「重置」按鈕按下時的動作
    function doButReset() {
      location.reload(true);
    }

    // 當「刪除」按鈕按下時的動作
    function doButDelete() {
      return false;
    }

    // --------------------------- AJAX POST --------------------- //
    function ajaxPOST(frm) {
      var $frm = frm || $('#form_sysinfo');
      var url = $frm.prop('action');
      var typE = $frm.prop('method');
      var accE = $frm.data('func');
      var datA = $frm.serializeArray();

      if (!$("#qpay_test").is(':checked')) {
        datA.push({
          name: 'qpay_test',
          value: '0'
        });
      }
      if (!$("#inv_test").is(':checked')) {
        datA.push({
          name: 'inv_test',
          value: '0'
        });
      }
      //電子郵件啟用開關未勾選時的 '0' 預設值
      if (!$("#mail_noti_enable").is(':checked')) {
        datA.push({
          name: 'mail_noti_enable',
          value: '0'
        });
      }
      //電子發票啟用開關未勾選時的 '0' 預設值
      if (!$("#inv_enable").is(':checked')) {
        datA.push({
          name: 'inv_enable',
          value: '0'
        });
      }

      if (!$("#slp_test").is(':checked')) {
        datA.push({
          name: 'slp_test',
          value: '0'
        });
      }

      $.ajax({
        type: typE,
        url: url,
        data: {
          'arrDatA': datA,
          'formAcce': accE,
          'token': getTokenVal()
        },
        dataType: 'json',
        success: function(data) {
          if (typeof resetDirtyState === 'function') { resetDirtyState(); } //重新制定預設狀態+關閉儲存鍵
          $frm.removeClass('was-validated');
          sendNotify(data['msgType'] || 'success', data['msgStr'] || '系統參數已更新！');
        },
        error: function(data) {
          console.log(data);
          sendNotify('error', '系統讀寫錯誤，請聯絡管理人員！！');
        }
      });
    }

    //*************************** *********************************//
    //***************** jQuery FUNCTIONs 區域調用 ******************//
    //*************************** *********************************//
    $(document).ready(function() {

      //* iFrame 頁面中安全滯留倒數功能 scripts
      //-------- iFrame 頁面中安全滯留倒數功能 scripts --------//
      $('body').on('keypress click', function() {

        if (window.parent && window.parent.$) {
          let timerElm = window.parent.$('#timer_on_exhausted');
          if (timerElm.length) {
            timerElm.backward_timer('reset');
          }
        }
      });

      //------------------ QPay & 發票 API 測試/運行環境同步切換 ---------------------------
      $("#qpay_test, #inv_test").on('change', function() {
        var isChecked = $(this).is(":checked");
        var trigerOn = ($(this).prop("id") == 'qpay_test') ? $("#inv_test") : $("#qpay_test");
        trigerOn.prop('checked', isChecked);
      });

      //---------------- ZOOM API Check -------------------------
      $("#btnZoomPing").on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>測試中...');
        $.post('../funcFiles/sys_act_func.php', {
          formAcce: 'func_zoom_ping',
          arrDatA: [0],
          token: getTokenVal(),
          zoom_accountid: $('#zoom_accountid').val(),
          zoom_clientid: $('#zoom_clientid').val(),
          zoom_clientsecret: $('#zoom_clientsecret').val()
        }, function(res) {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify(res.msgType || 'info', res.msgStr);
        }, 'json').fail(function() {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify('error', '無法連線至伺服器執行 Zoom API 測試！');
        });
      });
      //---------------- Google & LINE API Check ----------------
      $("#btnOAuthPing").on('click', function() { //func_google_ping
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>測試中...');
        $.post('../funcFiles/sys_act_func.php', {
          formAcce: 'func_oauth_ping',
          arrDatA: [0],
          token: getTokenVal(),
          google_client_id: $('#google_client_id').val(),
          google_client_secret: $('#google_client_secret').val(),
          line_channel_id: $('#line_channel_id').val(),
          line_channel_secret: $('#line_channel_secret').val(),
          line_msg_access_token: $('#line_msg_access_token').val()
        }, function(res) {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify(res.msgType || 'info', res.msgStr);
        }, 'json').fail(function() {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify('error', '無法連線至伺服器執行 Google/LINE 測試！');
        });
      });

      $("#btnLinePing").on('click', function() { //func_google_ping
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>測試中...');
        $.post('../funcFiles/sys_act_func.php', {
          formAcce: 'func_line_ping',
          arrDatA: [0],
          token: getTokenVal(),
          line_channel_id: $('#line_channel_id').val(),
          line_channel_secret: $('#line_channel_secret').val(),
          line_msg_access_token: $('#line_msg_access_token').val()
        }, function(res) {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify(res.msgType || 'info', res.msgStr);
        }, 'json').fail(function() {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify('error', '無法連線至伺服器執行 LINE 測試！');
        });
      });


      $("#btnGooglePing").on('click', function() { //func_google_ping
        const $btn = $(this);
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>測試中...');
        $.post('../funcFiles/sys_act_func.php', {
          formAcce: 'func_google_ping',
          arrDatA: [0],
          token: getTokenVal(),
          google_client_id: $('#google_client_id').val(),
          google_client_secret: $('#google_client_secret').val(),
        }, function(res) {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify(res.msgType || 'info', res.msgStr);
        }, 'json').fail(function() {
          $btn.prop('disabled', false).html('<i class="bi bi-plug-fill me-1"></i>測試連線');
          sendNotify('error', '無法連線至伺服器執行 Google 測試！');
        });
      });


      //自動把 smtp_pass、zoom_clientsecret、inv_auth、qpay_hash* 等機密欄位轉成密碼遮罩並附上「👁️ 顯示/隱藏」按鈕
      const secretIds = [
        'secure_crypto_key', 'secure_hmac_key',
        'db_host', 'db_port', 'db_name', 'db_user', 'db_password', 'smtp_pass',
        'zoom_accountid', 'zoom_clientid', 'zoom_clientsecret', 'zoom_secrettoken',
        'google_client_id', 'google_client_secret',
        'line_channel_id', 'line_channel_secret', 'line_msg_channel_secret', 'line_msg_access_token',
        'inv_akey', 'inv_auth', 'inv_seed', 'inv_token',
        'qpay_authcode', 'qpay_hashA1', 'qpay_hashA2', 'qpay_hashB1', 'qpay_hashB2', 'slp_merchant_id',
        'slp_api_key', 'slp_client_key', 'slp_sign_key', 'sys_maintkey'

      ];
      secretIds.forEach(function(id) {
        const $inp = $('#' + id);
        if ($inp.length && !$inp.parent().hasClass('input-group')) {
          $inp.attr('type', 'password').wrap('<div class="input-group"></div>');
          const $btn = $('<button type="button" class="btn btn-outline-secondary" title="顯示/隱藏金鑰"><i class="bi bi-eye"></i></button>');
          $btn.on('click', function() {
            const isPwd = $inp.attr('type') === 'password';
            $inp.attr('type', isPwd ? 'text' : 'password');
            $(this).find('i').attr('class', isPwd ? 'bi bi-eye-slash' : 'bi bi-eye');
          });
          $inp.after($btn);
        }
      });
      // 維修模式預覽網址即時同步與一鍵複製
      function syncMaintPreviewUrl() {
        const isMaint = parseInt($('#sys_serverstatus').val(), 10) >= 2;
        const key = ($('#sys_maintkey').val() || '').trim();
        const baseHome = window.location.origin + '<?php echo BASE_URL; ?>index.php';
        $('#maintPreviewUrlInput').val(key ? `${baseHome}?maint_key=${encodeURIComponent(key)}` : baseHome);
        $('#maintBypassHintBox').toggleClass('d-none', !isMaint);
      }
      syncMaintPreviewUrl();
      $('#sys_serverstatus, #sys_maintkey').on('change input', syncMaintPreviewUrl);

      $('#btnCopyMaintUrl').on('click', function() {
        const url = $('#maintPreviewUrlInput').val();
        navigator.clipboard.writeText(url).then(() => sendNotify('success', '已複製維修人員通行網址！'));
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