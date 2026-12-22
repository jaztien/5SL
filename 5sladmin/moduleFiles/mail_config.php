<?php
/**
 * mail_config.php — 郵件系統設定
 *
 * 帳號密碼請放在環境變數（.env / 伺服器設定），不要寫死在程式碼或提交到版本庫。
 */
return [
    // ── SMTP ─────────────────────────────────────────────
    'smtp' => [
        'enabled'  => true,                         // false 則改用 PHP mail()
        'host'     => getenv('MAIL_HOST') ?: 'smtp.example.com',
        'port'     => (int)(getenv('MAIL_PORT') ?: 587),
        'secure'   => getenv('MAIL_SECURE') ?: 'tls', // 'tls' = STARTTLS(587)；'ssl' = SMTPS(465)；'' = 不加密
        'username' => getenv('MAIL_USERNAME') ?: '',
        'password' => getenv('MAIL_PASSWORD') ?: '',
        'timeout'  => 15,
    ],

    // ── 寄件人（From 請使用與 SPF / DKIM 對應的網域）──────
    'from_email' => getenv('MAIL_FROM') ?: 'noreply@example.com',
    'from_name'  => 'Example 網站',
    'site_name'  => 'Example',

    // ── 模板與圖片 ───────────────────────────────────────
    'template_dir'   => __DIR__ . '/templates',
    // 內嵌圖片只允許來自此目錄之下（防止讀取任意檔案），通常是網站根目錄
    'image_base_dir' => rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') ?: dirname(__DIR__),
    // 本站網址：模板中以此開頭的絕對網址會被對應成本機檔案後內嵌
    'site_url'       => 'https://www.example.com',
    'image_max_bytes'=> 2 * 1024 * 1024,           // 單張內嵌圖片上限 2MB
    'cid_domain'     => 'example.com',             // Content-ID 的網域部分

    // ── 除錯：true 時 AJAX 會回傳詳細錯誤（正式環境請關閉）──
    'debug' => false,
];
