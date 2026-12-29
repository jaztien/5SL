<?php
// 5sladmin/pageFiles/test_email_preview.php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');
require_once(ADMIN_PATH . 'includeFiles/email.inc.php');

// 權限防護：僅限已登入後台管理員預覽
if (empty($_SESSION['SESS_AD_ID'])) {
    exit('請先登入後台再進行預覽');
}
/*
$html = _fn_email_wrap_brand_layout(
    '<p>親愛的王小明您好，您的任務獎勵已發放！</p>',
    '【任務達成通知】完成新手引導',
    ['cta_text' => '立即前往會員中心', 'cta_url' => 'https://5seasonlife.com']
);
*/
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>信件品牌外框預覽</title>
    <link rel="stylesheet" href="../pluginFiles/googleapis/fonts.googleapis.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap5/bootstrap.min.css">
    <link rel="stylesheet" href="../pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../pluginFiles/datatables3/datatables.min.css">
    <link rel="stylesheet" href="../pluginFiles/flatpickr/flatpickr.min.css">
    <link rel="stylesheet" href="../cssFiles/adminlte.css">
    <link rel="stylesheet" href="../cssFiles/5sl.formaccess.css?t=<?php echo time(); ?>">
    <link rel="stylesheet" href="../cssFiles/5sl_iniframe.css?t=<?php echo time(); ?>">

</head>

<!-- <body style="margin:0; padding:0;" background="../../imageFiles/test/<?= mt_rand(1, 18); ?>.jpg"> -->

<body style="margin:0; padding:0;">

    <?php
    $getTitle  = trim((string)($userFormARR['mb_title'] ?? $userFormARR['display_name'] ?? "貴賓"));
    $acsCode     = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 4);
    $verifyToken = bin2hex(random_bytes(16));

    if (!function_exists('_fn_email_sending')) {
        require_once dirname(__DIR__) . '/5sladmin/includeFiles/email.inc.php';
    }

    $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $verifyUrl = $scheme . $_SERVER['HTTP_HOST'] . BASE_URL . '5sl_verify_email.php?token=' . $verifyToken;

    $safeTitle = htmlspecialchars($getTitle, ENT_QUOTES, 'UTF-8');
    $safeCode  = htmlspecialchars($acsCode, ENT_QUOTES, 'UTF-8');
    $safeUrl   = htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8');

    $subject = "【Fifth Season Life 人生第五季】會員帳號電子信箱驗證信（識別碼：{$acsCode}）";
    $rawBody = <<<HTML
                        <p style="margin:0 0 14px 0;">親愛的 <strong>{$safeNick}</strong> 您好：</p>
                        <p style="margin:0 0 16px 0;">恭喜您已完成所有個人基本資料與專屬頭像設定，您的 <strong>Fifth Season Life 人生第五季</strong> 會員帳戶已正式啟用！</p>
                        <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:16px 20px; margin:18px 0; text-align:center;">
                            <div style="font-size:13px; color:#5e4970; margin-bottom:4px;">首次完善資料獎勵點數已入帳</div>
                            <div style="font-size:24px; font-weight:bold; color:#5d079e;">+{$profile_bonus} PTS</div>
                            <div style="font-size:13px; color:#6c757d; margin-top:4px;">目前可用點數總餘額：<strong>{$new_pts} PTS</strong></div>
                        </div>
                        <p style="margin:0;">您可以隨時使用紅利點數折抵課程或商品消費，祝福您在人生第五季開啟美好的探索旅程！</p>
                HTML;

    $wrappedHtml = function_exists('_fn_email_wrap_brand_layout')
        ? _fn_email_wrap_brand_layout($rawBody, '會員帳號電子信箱驗證', [
            'cta_text' => '立即驗證電子信箱',
            'cta_url'  => $verifyUrl
        ])
        : $rawBody;

    echo $wrappedHtml;

    ?>


    <script src="../pluginFiles/jquery/jquery-4.0.0.min.js"></script>
    <script src="../pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
    <script src="../pluginFiles/datatables3/datatables.min.js"></script>
    <script src="../pluginFiles/flatpickr/flatpickr.min.js"></script>
    <script src="../pluginFiles/flatpickr/location/zh_tw.js"></script>
    <script src="../scriptFiles/adminlte.js"></script>
    <script src="../scriptFiles/page.basic.js"></script>
    <script src="../scriptFiles/iframe-state-keeper.js"></script>
    <script src="../scriptFiles/form.init.inc.js<?php echo '?t=' . time(); ?>"></script>
    <script>
        $(document).ready(function() {
            //fslShowMask('正在派發專屬上課連結...', '系統正在產生授權連結並發送通知信，請稍候。');
        });
    </script>
</body>

</html>
<!--
        <div style="background-color:#fffafe; padding:30px 12px; font-family:'PingFang TC','Microsoft JhengHei',sans-serif; color:#333333;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; margin:0 auto; background-color:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #d6bcfa; box-shadow:0 4px 16px rgba(93,7,158,0.08);">
                <tr>
                    <td style="background-color:#fff2fd; padding:24px 28px 20px 28px; text-align:center; border-bottom:3px solid #d6bcfa;">
                        <a href="{$siteUrl}" target="_blank" style="text-decoration:none; display:inline-block;">
                            <img src="../../imageFiles/logoSRGB.png" alt="{$brandName}" style="max-height:56px; width:auto; border:0; vertical-align:middle;">
                        </a>
                        <div style="margin-top:8px; font-size:12px; font-weight:200; font-family: 'Montserrat', 'Noto Sans TC', sans-serif; color:#5d079e; letter-spacing:2px;"><span style="font-weight:bold;font-size:1.2em;">F</span>ifth <span style="font-weight:bold;font-size:1.2em;">S</span>eason <span style="font-weight:bold;font-size:1.2em;">L</span>ife</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:8px 32px 8px 32px; font-size:15px; line-height:1.85; color:#333333; background-color:#ffffff;">
                        <h2 style="margin:0 0 18px 0; padding-top:12px; padding-bottom:12px; border-bottom:2px solid #d6bcfa; font-size:19px; font-weight:bold; color:#5d079e; line-height:1.2;">歡迎加入 Fifth Season Life 人生第五季，Jaz！獻上您的啟程見面禮</h2>
                        <h3>親愛的 Jaz，歡迎來到人生第五季</h3><p>感謝您註冊成為 <strong>Fifth Season Life 人生第五季</strong> 的夥伴。</p><p>我們已為您的帳戶存入啟程見面禮 <strong style="color:#d97706;">1000 PTS</strong> 紅利點數，可用於折抵專屬療癒課程與限量周邊商品。</p>
                        <div style="margin:28px 0 10px 0; text-align:center;">
                            <a href="' . $safeCtaUrl . '" target="_blank" style="display:inline-block; background-color:#5d079e; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; font-weight:bold; letter-spacing:0.8px; border:1px solid #48057c; box-shadow:0 3px 8px rgba(93,7,158,0.22);">立即前往會員中心</a>
                        </div>
                        <div style="margin-top:28px; font-size:11px; text-align:center; color:#866d99;">此信件為系統自動發送，請勿直接回覆。</div>
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#fff2fd; padding:22px 28px; text-align:center; font-size:12px; line-height:1.75; color:#5e4970; border-top:2px solid #d6bcfa;">
                        <div style="font-weight:bold; font-size:13px; color:#5d079e; margin-bottom:4px;">人生第五季生命藝術工作室</div>
                        <div>服務據點：{$address} ｜ 聯絡電話：{$contactTel}</div>
                        <div><a href="{$siteUrl}" target="_blank" style="color:#5d079e; font-weight:bold; text-decoration:underline;">https://www.5seasonlife.com</a></div>
                        <div style="margin-top:8px; font-size:11px; color:#866d99;">Copyright &copy; {$year} Fifth Season Life All Rights Reserved.</div>
                    </td>
                </tr>
            </table>
        </div>
        <div style="background-color:#f8f9fa; padding:30px 12px; font-family:'PingFang TC','Microsoft JhengHei',sans-serif; color:#212529;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px; margin:0 auto; background-color:#ffffff;">
                <tr>
                    <td style="padding:8px 32px 8px 32px; font-size:15px; line-height:1.65; background-color:#ffffff;">
                        <h2 style="margin:0 0 18px 0; padding-top:12px; padding-bottom:12px; border-bottom:1px solid #dee2e6; font-size:19px; font-weight:bold; color:#212529; line-height:1.2;">歡迎加入 Fifth Season Life 人生第五季，Jaz！獻上您的啟程見面禮</h2>
                        <h3>親愛的 Jaz，歡迎來到人生第五季</h3><p>感謝您註冊成為 <strong>Fifth Season Life 人生第五季</strong> 的夥伴。</p><p>我們已為您的帳戶存入啟程見面禮 <strong style="color:#dc3545;">1000 PTS</strong> 紅利點數，可用於折抵專屬療癒課程與限量周邊商品。</p>
                        <div style="margin:48px 0 10px 0; text-align:center;">
                            <a href="{$safeCtaUrl}" target="_blank" style="display:inline-block; background-color:#212529; color:#ffffff; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; font-weight:bold; letter-spacing:0.8px; border:1px solid #6c757d; box-shadow:0 3px 4px #212529;">立即前往會員中心</a>
                        </div>
                        <div style="margin-top:12px; font-size:11px; text-align:center; color:#6c757d;">此信件為系統自動發送，請勿直接回覆。</div>
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#ffffff; font-size:12px; font-weight:200; color:#212529; padding:24px 28px 28px 28px; font-family: 'Montserrat', 'Noto Sans TC', sans-serif;">
                        <div style="text-align:right; border-top:1px solid #dee2e6; padding:12px 0 12px 0;">
                            <a href="{$siteUrl}" target="_blank" style="text-decoration:none; cursor:pointer;">
                                <img src="{$logoUrl}" alt="{$brandName}" title="{$brandName}" style="max-height:36px; width:auto; border:0; vertical-align:text-bottom; margin-right:8px;">
                            </a>
                            <span style="font-weight:bold;font-size:1.2em;">F</span>ifth
                            <span style="font-weight:bold;font-size:1.2em;">S</span>eason
                            <span style="font-weight:bold;font-size:1.2em;">L</span>ife
                            人生第五季管理團隊
                        </div>
                    </td>
                </tr>
            </table>
        </div>
-->