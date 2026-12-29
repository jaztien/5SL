<?php
$frontInit = dirname(__DIR__) . '/includeFiles/cli.init.inc.php';
require_once file_exists($frontInit) ? $frontInit : (dirname(__DIR__) . '/5sladmin/includeFiles/cli.init.inc.php');
require_once ADMIN_PATH . 'includeFiles/db.inc.php';
require_once ADMIN_PATH . 'includeFiles/common.lib.php';
require_once ADMIN_PATH . 'includeFiles/email.inc.php';
//////////////////////////////////////////////////////////////////////////////////
//-------------------------------- 基礎傳遞值篩查 --------------------------------//
//////////////////////////////////////////////////////////////////////////////////
$datapass = true;
$action = $_POST['action'] ?? '';
$dataForm = isset($_POST['dataForm']) ? $_POST['dataForm'] : null;

if (empty($action)) {
    echo json_encode(array('success' => 0, 'code' => '[@-errorcode-@]', 'message' => '傳遞值 $action 為空白或遺失，表單傳送失敗！請聯絡相關管理人員！！'));
    exit();
}
//////////////////////////////////////////////////////////////////////////////////
//--------------------------- 整合訊息傳遞錯誤結果並輸出 ---------------------------//
//////////////////////////////////////////////////////////////////////////////////
if ($datapass == false) {
    echo json_encode(array('success' => 0, 'code' => '[@-errorcode-@]', 'message' => '遺失必要傳遞值，表單傳送失敗！請聯絡相關管理人員！！'));
    exit();
}
//////////////////////////////////////////////////////////////////////////////////
//----------------------------- 執行 action 操作 ------------------------------//
//////////////////////////////////////////////////////////////////////////////////
$mb_id  = isset($_SESSION['mbID']) ? (int)$_SESSION['mbID'] : 0;
$mb_lvl = isset($_SESSION['mbLevel']) ? (int)$_SESSION['mbLevel'] : 3; // 預設黃金VIP等級3

try {

    $guest_allowed = [
        'act_member_login',
        'act_member_logout',
        'act_member_addnew',
        'act_resend_verify',
        'act_send_reset_pwd',
        'act_do_reset_pwd',
        'act_cart_add',
        'act_toggle_wishlist',
        'act_contact_submit'
    ];


    if ($mb_id <= 0 && !in_array($action, $guest_allowed, true)) {
        echo json_encode(['success' => 0, 'need_login' => 1, 'code' => '[@-errorcode-@]', 'message' => '']);
        exit();
    }
    switch ($action) {
        // =========================================================================
        // 動作 act_member_login ：會員登入
        // =========================================================================
        case 'act_member_login':
            // 取得前端傳來的輸入帳號密碼，未定義時預設為空值
            $loginAccount = trim((string)($_POST['loginAccount'] ?? ''));
            $loginPass    = (string)($_POST['loginPass'] ?? '');
            $isLine       = $_POST['isLine'] ?? 0;
            $isGoogle     = $_POST['isGoogle'] ?? 0;
            $lineSUB      = trim((string)($_POST['lineSUB'] ?? ''));
            $googleSUB    = trim((string)($_POST['googleSUB'] ?? ''));
            $toTable      = "";
            $toSUB        = "";

            // 1. 安全檢查：同時啟用或同時傳入驗證碼則拒絕（第三方登入與傳統登入共用防錯）
            if (!empty($isLine) && !empty($isGoogle)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => 'Line 以及 Google 不得同時選擇！請重新登入！！']);
                exit();
            }
            if (empty($isLine) && empty($isGoogle) && !empty($lineSUB) && !empty($googleSUB)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => 'Line 以及 Google 驗證碼不得同時做為登入驗證使用！第三方登入綁定失敗！！', 'loginStatus' => 5]);
                exit();
            }

            // 2. 主流程：判斷是第三方登入還是傳統帳密登入
            $allowed_3rd_cols = ['mb_linesub', 'mb_googlesub'];

            if (!empty($isLine) || !empty($isGoogle)) {
                $isLineLogin = !empty($isLine);
                $toSUB       = $isLineLogin ? $lineSUB : $googleSUB;
                $targetName  = $isLineLogin ? 'Line' : 'Google';

                if (empty($toSUB)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "{$targetName} 驗證碼不得為空值！請重新登入！！"]);
                    exit();
                }

                $toTable = $isLineLogin ? 'mb_linesub' : 'mb_googlesub';
                if (!in_array($toTable, $allowed_3rd_cols, true)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '不支援的第三方登入驗證欄位！']);
                    exit();
                }

                $res = DB->row("SELECT * FROM fsl_members WHERE {$toTable} = ? AND mb_status <= ?", [$toSUB, 6]);
            } else {
                if (empty($loginAccount) || empty($loginPass)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '帳號密碼不得為空值！請重新登入！！']);
                    exit();
                }

                $toTable = !empty($lineSUB) ? 'mb_linesub' : (!empty($googleSUB) ? 'mb_googlesub' : '');
                $toSUB   = !empty($lineSUB) ? $lineSUB : $googleSUB;

                $hashAccount = _fn_hash_hmac(strtolower($loginAccount));
                $res = DB->row("SELECT * FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= ?", [$hashAccount, 6]);
            }

            // 3. 驗證搜尋結果與權限狀態
            if ($res) {
                $subUp = 0;

                // 步驟 A：傳統帳密登入必須先通過密碼驗證（防止未授權探測帳號驗證狀態）
                if ((empty($isLine) && empty($isGoogle)) && !password_verify($loginPass, $res['mb_password'])) {
                    echo json_encode([
                        'success'     => 0,
                        'code'        => '[@-errorcode-@]',
                        'message'     => '密碼錯誤！登入失敗！！',
                        'loginStatus' => 4
                    ]);
                    exit();
                }

                // 步驟 B：獨立檢查信箱是否已完成驗證 (mb_email_verified === 0 則限制登入)
                // 注意：絕不寫入 $_SESSION['mbID']，防止重整頁面直接繞過驗證登入
                if ((int)($res['mb_email_verified'] ?? 0) === 0) {
                    unset($_SESSION['mbID']);
                    $_SESSION['pendingVerifyMbID'] = (int)$res['mb_id'];

                    echo json_encode([
                        'success'     => 0,
                        'code'        => '[@-errorcode-@]',
                        'message'     => '會員 ' . $res['mb_title'] . ' 尚未完成電子信箱驗證，請前往收信點擊驗證連結，或點擊下方按鈕重新發送驗證郵件！',
                        'loginStatus' => 2
                    ]);
                    exit();
                }

                // 步驟 C：通過驗證，清除暫存鍵並處理第三方帳號綁定
                unset($_SESSION['pendingVerifyMbID']);

                if (!empty($toTable) && !empty($toSUB) && in_array($toTable, $allowed_3rd_cols, true)) {
                    $subUp = DB->update('fsl_members', ['mb_updated' => '[EXPR]NOW()', $toTable => $toSUB], ['mb_id' => $res['mb_id']]);
                }

                // 步驟 D：原子性檢查並更新 mb_firstlogin（0 -> 1），僅在真正首次登入瞬間發放 100 PTS 見面禮
                $loginBonus       = 100;
                $isFirstLoginGift = false;
                $nowPoints        = (int)($res['mb_points'] ?? 0);
                $mbIdInt          = (int)$res['mb_id'];

                if ((int)($res['mb_firstlogin'] ?? 0) === 0) {
                    $affected = DB->query(
                        "UPDATE fsl_members SET mb_firstlogin = 1, mb_points = mb_points + ?, mb_updated = NOW() WHERE mb_id = ? AND mb_firstlogin = 0",
                        [$loginBonus, $mbIdInt]
                    );

                    // 確認資料庫確實成功將 mb_firstlogin 從 0 更新為 1（防止連點併發重複發放）
                    $isUpdated = is_numeric($affected) ? ((int)$affected > 0) : !empty($affected);
                    if ($isUpdated) {
                        $nowPoints = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mbIdInt]);

                        DB->query(
                            "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                             VALUES (?, 1, 2, 1, ?, ?, 0, ?, ?, '首次登入會員中心獎勵', 1)",
                            [$mbIdInt, $mbIdInt, $loginBonus, $loginBonus, $nowPoints]
                        );
                        $isFirstLoginGift = true;
                    }
                }

                $expireTime = time() + 86400;
                $deTokenAccount = !empty($res['mb_email'])
                    ? _fn_secure_crypto($res['mb_email'], 'de')
                    : (!empty($res['mb_linesub']) ? $res['mb_linesub'] : ($res['mb_googlesub'] ?? ''));

                $mergeStr   = $mbIdInt . '|' . $deTokenAccount . '|' . $expireTime;
                $enTokenStr = _fn_secure_crypto($mergeStr);

                $mbJS      = _fn_getCachedJsonData(ADMIN_PATH . "jsonFiles/member.json");
                $buyerCode = substr($deTokenAccount, -4);

                // 步驟 E：寫入完整正式登入 Session
                $_SESSION['mbID']          = $mbIdInt;
                $_SESSION['mbLevel']       = (int)$res['mb_level'];
                $_SESSION['mbGrade']       = $mbJS['levels'][(int)$res['mb_level']]['title'] ?? '';
                $_SESSION['mbTitle']       = $res['mb_title'];
                $_SESSION['mbGender']      = $res['mb_gender'];
                $_SESSION['mbEmail']       = !empty($res['mb_email']) ? _fn_secure_crypto($res['mb_email'], 'de') : '';
                $_SESSION['buyerCode']     = $buyerCode;
                $_SESSION['mbPoints']      = $nowPoints;
                $_SESSION['mbStatus']      = (int)$res['mb_status'];
                $_SESSION['mbAvatar']      = ADMIN_URL . 'uploadFiles/mb/mbphoto_' . $mbIdInt . '_.jpg?t=' . time();
                $_SESSION['mbAvatarThumb'] = ADMIN_URL . 'uploadFiles/mb/mbphoto_' . $mbIdInt . '_thumb.jpg?t=' . time();

                // 若為首次登入禮，發送站內通知與紫韻品牌祝賀郵件
                if ($isFirstLoginGift) {
                    if (!function_exists('_fn_send_member_noti')) {
                        require_once dirname(__DIR__) . '/5sladmin/includeFiles/common.lib.php';
                    }
                    if (function_exists('_fn_send_member_noti')) {
                        $safeNick = htmlspecialchars((string)$res['mb_title'], ENT_QUOTES, 'UTF-8');
                        $giftHtml = <<<HTML
                            <p style="margin:0 0 14px 0;">親愛的 <strong>{$safeNick}</strong> 您好：</p>
                            <p style="margin:0 0 16px 0;">歡迎首度登入 <strong>Fifth Season Life 人生第五季</strong> 會員中心！我們為您準備了一份見面禮：</p>
                            <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:16px 20px; margin:18px 0; text-align:center;">
                                <div style="font-size:13px; color:#5e4970; margin-bottom:4px;">首次登入見面禮點數已入帳</div>
                                <div style="font-size:24px; font-weight:bold; color:#5d079e;">+{$loginBonus} PTS</div>
                                <div style="font-size:13px; color:#6c757d; margin-top:4px;">目前可用點數總餘額：<strong>{$nowPoints} PTS</strong></div>
                            </div>
                            <p style="margin:0;">提醒您：前往個人資料頁補齊完整基本資料與頭像，還能再領取額外完善獎勵點數喔！</p>
                        HTML;

                        _fn_send_member_noti(
                            $mbIdInt,
                            "【首次登入見面禮】歡迎來到人生第五季，贈送您 {$loginBonus} PTS 紅利！",
                            $giftHtml,
                            [
                                'category' => 1,
                                'cta_text' => '立即前往會員中心',
                                'cta_url'  => 'https://5seasonlife.com',
                                'sync_email' => false // 不同步寄送郵件
                            ]
                        );
                    }
                }

                $from3rd = !empty($toTable) ? ($toTable === 'mb_linesub' ? 'Line 登入' : 'Google 登入') : '第三方登入';
                $Note3rd = '會員 ' . $res['mb_title'] . ' 登入成功';
                $Note3rd .= (!empty($toTable) && !empty($toSUB) && !empty($subUp)) ? "；並同時綁定{$from3rd}帳號！！"
                    : ((!empty($isLine) || !empty($isGoogle)) && empty($subUp) ? "；但{$from3rd}帳號綁定失敗！！" : '！！');

                if ($isFirstLoginGift) {
                    $Note3rd .= "\n🎉 恭喜獲得「首次登入見面禮」{$loginBonus} PTS 紅利點數（目前餘額：{$nowPoints} PTS）！";
                }

                _fn_write_op_log(1, 101, [], 1, $mbIdInt);

                echo json_encode([
                    'success'            => 1,
                    'code'               => '[@-successcode-@]',
                    'message'            => $Note3rd,
                    'loginStatus'        => 1,
                    'need_complete'      => ((int)$res['mb_status'] === 2) ? 1 : 0,
                    'first_login_reward' => $isFirstLoginGift ? 1 : 0,
                    'reward_pts'         => $isFirstLoginGift ? $loginBonus : 0,
                    'new_pts'            => $nowPoints
                ]);
                exit();

            } else {
                echo json_encode([
                    'success'     => 0,
                    'code'        => '[@-errorcode-@]',
                    'message'     => (!empty($isLine) || !empty($isGoogle) ? '查無相應第三方登入驗證碼的帳戶，請建立一個新帳戶，或是綁定一個已註冊帳戶！' : '無此帳號或密碼錯誤，登入失敗！請聯絡管理人員！！'),
                    'loginStatus' => (!empty($isLine) || !empty($isGoogle)) ? 5 : 3
                ]);
                exit();
            }
            break;
        // =========================================================================
        // 動作 act_member_logout ：會員登出
        // =========================================================================
        case 'act_member_logout':
            // ==========================================
            // 💡 3. 【實體核心】安全登出清除機制
            // ==========================================
            // 清空記憶體中的所有 Session 變數
            $_SESSION = [];
            // 釋放當前 Session 所註冊的所有變數
            session_unset();
            // 徹底摧毀伺服器端對應的實體 Session 檔案
            session_destroy();
            // 💡 額外保險：同步消除瀏覽器端的 Session Cookie 檔案
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params["path"],
                    $params["domain"],
                    $params["secure"],
                    $params["httponly"]
                );
            }
            // 💡 4. 清除完畢後，透過 PHP 後端 header 重新導向回網站首頁
            // 加上 exit 防止後續的程式碼在背景繼續執行，確保資安安全
            if ($mb_id > 0) _fn_write_op_log(1, 102, [], 1, $mb_id);
            echo json_encode([
                'success' => 1,
                'msgType' => 'error',
                'msgStr' => '您已安全登出系統！!'
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_member_addnew ：新會員註冊 (mb_status=2 待完善資料 + mb_email_verified=0 寄發驗證信)
        // =========================================================================
        case "act_member_addnew":
            // 1. 同時相容 dataForm[userForm] 與扁平 $_POST 傳參，徹底避免 Undefined array key 警告
            $userFormARR = is_array($dataForm['userForm'] ?? null) ? $dataForm['userForm'] : $_POST;

            $deAccount = strtolower(trim((string)($userFormARR['mb_email'] ?? $userFormARR['email'] ?? '')));
            $rawPass   = (string)($userFormARR['mb_password'] ?? $userFormARR['password'] ?? '');
            $getUser   = trim((string)($userFormARR['mb_name'] ?? $userFormARR['real_name'] ?? ''));
            $getTitle  = trim((string)($userFormARR['mb_title'] ?? $userFormARR['display_name'] ?? $getUser));

            $rawGender = (string)($userFormARR['mb_gender'] ?? $userFormARR['gender'] ?? 'N');
            $genderMap = ['M' => 'M', 'F' => 'F', 'N' => 'N', 'male' => 'M', 'female' => 'F', 'other' => 'N'];
            $getGender = $genderMap[$rawGender] ?? 'N';

            $rawBirth  = trim((string)($userFormARR['mb_birth'] ?? ''));
            $getBirth  = ($rawBirth !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawBirth)) ? $rawBirth : null;

            // 2. 基礎欄位與格式驗證
            if (!filter_var($deAccount, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入正確的電子信箱格式！']);
                exit();
            }
            if (strlen($rawPass) < 8) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '登入密碼長度至少需 8 個字元！']);
                exit();
            }
            if ($getUser === '' || $getTitle === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整填寫真實姓名與顯示暱稱！']);
                exit();
            }

            // 3. 檢查帳號是否重複註冊（比對 HMAC 雜湊值）
            $enAccount     = _fn_secure_crypto($deAccount, 'en');
            $enAccountHash = _fn_hash_hmac($deAccount);
            $chkDup = DB->single("SELECT mb_id FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= ?", [$enAccountHash, 6]);
            if ($chkDup && (int)$chkDup > 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此電子信箱已被註冊，請直接前往登入或使用忘記密碼！']);
                exit();
            }

            DB->beginTransaction();
            try {
                // 4. 寫入會員主表：mb_status = 2 (資料待完善) 且 mb_email_verified = 0 (信箱未驗證限制登入)
                $insertData = [
                    'mb_email'        => $enAccount,
                    'mb_email_hash'   => $enAccountHash,
                    'mb_password'       => password_hash($rawPass, PASSWORD_DEFAULT),
                    'mb_name'           => _fn_secure_crypto($getUser, 'en'),
                    'mb_title'          => $getTitle,
                    'mb_gender'         => $getGender,
                    'mb_birth'          => $getBirth,
                    'mb_cellphone'      => !empty($userFormARR['mb_cellphone']) ? _fn_secure_crypto(trim((string)$userFormARR['mb_cellphone']), 'en') : null,
                    'mb_add'            => !empty($userFormARR['mb_add']) ? _fn_secure_crypto(trim((string)$userFormARR['mb_add']), 'en') : null,
                    'mb_linesub'        => !empty($userFormARR['mb_linesub']) ? trim((string)$userFormARR['mb_linesub']) : null,
                    'mb_googlesub'      => !empty($userFormARR['mb_googlesub']) ? trim((string)$userFormARR['mb_googlesub']) : null,
                    'mb_level'          => 1,
                    'mb_points'         => 0,
                    'mb_status'         => 2, // 2 = 資料完善中（補齊電話/地址後升級為 1 並領獎）
                    'mb_email_verified' => 0  // 0 = 電子信箱尚未驗證（驗證通過後方可登入）
                ];

                $mbID = (int)DB->insert('fsl_members', $insertData);
                if ($mbID <= 0) {
                    throw new Exception('建立會員基本資料失敗');
                }

                // 5. 產生 32 碼安全驗證 Token 與 4 碼識別碼，寫入 fsl_verify_codes (有效期限 30 分鐘)
                $verifyToken = bin2hex(random_bytes(16));
                $acsCode     = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 4);
                $expireTime  = date('Y-m-d H:i:s', strtotime('+30 minutes'));

                DB->query(
                    "INSERT INTO fsl_verify_codes (mb_id, vc_verifycode, vc_acscode, vc_expiretime, vc_mode) VALUES (?, ?, ?, ?, 1)",
                    [$mbID, $verifyToken, $acsCode, $expireTime]
                );

                DB->commit();

                // 6. 確保載入後台郵件函式庫，組合紫韻品牌 HTML 驗證信並透過 SMTP 發送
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
                    <p style="margin:0 0 14px 0;">親愛的 <strong>{$safeTitle}</strong> 您好：</p>
                    <p style="margin:0 0 16px 0;">感謝您註冊成為【 <strong style="color:#5e4970;">Fifth Season Life 人生第五季 】</strong>會員！請點擊下方按鈕以啟用您的電子信箱（自動驗證連結將於 <strong>30 分鐘</strong>後失效，驗證安全識別碼僅在手動驗證時使用。）：</p>
                    <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:14px 18px; margin:18px 0; text-align:center;">
                        <span style="font-size:13px; color:#5e4970; display:block; margin-bottom:4px;">本次驗證安全識別碼</span>
                        <strong style="font-size:22px; color:#5d079e; letter-spacing:4px;">{$safeCode}</strong>
                    </div>
                    <p style="margin:16px 0 6px 0; font-size:13px; color:#6c757d;">若下方按鈕無法點擊，請複製以下網址至瀏覽器開啟：</p>
                    <p style="margin:0 0 16px 0; font-size:12px; word-break:break-all;"><a href="{$safeUrl}" style="color:#5d079e;">{$safeUrl}</a></p>
                    <p style="margin:0; font-size:13px; color:#888888;">※ 若您未曾註冊本網站，請直接忽略此信件即可。</p>
                HTML;

                $wrappedHtml = function_exists('_fn_email_wrap_brand_layout')
                    ? _fn_email_wrap_brand_layout($rawBody, '會員帳號電子信箱驗證', [
                        'cta_text' => '立即驗證電子信箱',
                        'cta_url'  => $verifyUrl
                    ])
                    : $rawBody;

                $mailRes = _fn_email_sending(
                    $subject,
                    $wrappedHtml,
                    [[$deAccount, $getTitle]],
                    [],
                    [],
                    [],
                    [],
                    [],
                    ['return_detail' => true]
                );

                $mailOk  = (is_array($mailRes) && !empty($mailRes['ok']));
                $respMsg = $mailOk
                    ? "註冊成功！系統已將驗證連結寄送至 {$deAccount}（識別碼：{$acsCode}），請於 30 分鐘內前往信箱點擊連結完成驗證！"
                    : "註冊資料已建立，但驗證信寄送異常（" . ($mailRes['msg'] ?? 'SMTP 連線失敗') . "），請稍後至登入頁點擊「重發驗證信」！";

                echo json_encode([
                    'success'    => 1,
                    'code'       => '[@-successcode-@]',
                    'message'    => $respMsg,
                    'newid'      => $mbID,
                    'verify_url' => $verifyUrl
                ]);
                exit();
            } catch (Exception $e) {
                DB->rollBack();
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '註冊處理失敗：' . $e->getMessage()]);
                exit();
            }
            break;
        // =========================================================================
        // 動作 act_resend_verify ：重發會員註冊信箱驗證連結 (對齊 mb_email_verified + 60秒冷卻)
        // =========================================================================
        case "act_resend_verify":
            $emailInput = strtolower(trim((string)($_POST['email'] ?? '')));
            $targetMbId = (int)($_SESSION['pendingVerifyMbID'] ?? 0);

            // 1. 支援從輸入框 Email 查詢，或從未驗證登入暫存鍵查詢
            if ($emailInput !== '') {
                if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入正確的電子信箱格式！']);
                    exit();
                }
                $hashAcc = _fn_hash_hmac($emailInput);
                $member  = DB->row(
                    "SELECT mb_id, mb_email, mb_title, mb_status, mb_email_verified FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= 6",
                    [$hashAcc]
                );
            } elseif ($targetMbId > 0) {
                $member  = DB->row(
                    "SELECT mb_id, mb_email, mb_title, mb_status, mb_email_verified FROM fsl_members WHERE mb_id = ? AND mb_status <= 6",
                    [$targetMbId]
                );
            } else {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入您註冊時填寫的電子信箱！']);
                exit();
            }

            if (!$member) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '查無此電子信箱的註冊紀錄，請先完成免費註冊！']);
                exit();
            }
            if ((int)($member['mb_email_verified'] ?? 0) === 1) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的電子信箱已經完成驗證，請直接登入即可！']);
                exit();
            }

            $mId       = (int)$member['mb_id'];
            $userEmail = !empty($member['mb_email']) ? _fn_secure_crypto($member['mb_email'], 'de') : $emailInput;
            $userTitle = $member['mb_title'] ?: '第五季會員';

            // 2. 60 秒冷卻檢查（比對該會員最新一筆驗證碼的到期時間，防止惡意連點重發）
            $latestVc = DB->row(
                "SELECT vc_expiretime FROM fsl_verify_codes WHERE mb_id = ? AND vc_mode = 1 ORDER BY vc_id DESC LIMIT 1",
                [$mId]
            );
            if ($latestVc && !empty($latestVc['vc_expiretime'])) {
                $remainSec = strtotime($latestVc['vc_expiretime']) - time();
                if ($remainSec > (29 * 60)) {
                    $waitSec = $remainSec - (29 * 60);
                    echo json_encode([
                        'success' => 0,
                        'code'    => '[@-errorcode-@]',
                        'message' => "驗證信剛剛已寄出，請稍候 {$waitSec} 秒後再試（或檢查垃圾郵件匣）。"
                    ]);
                    exit();
                }
            }

            // 3. 清除舊驗證碼並產生全新 32 碼 Token
            DB->query("DELETE FROM fsl_verify_codes WHERE mb_id = ? AND vc_mode = 1", [$mId]);

            $verifyToken = bin2hex(random_bytes(16));
            $acsCode     = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 4);
            $expireTime  = date('Y-m-d H:i:s', strtotime('+30 minutes'));

            DB->query(
                "INSERT INTO fsl_verify_codes (mb_id, vc_verifycode, vc_acscode, vc_expiretime, vc_mode) VALUES (?, ?, ?, ?, 1)",
                [$mId, $verifyToken, $acsCode, $expireTime]
            );

            // 4. 確保載入後台郵件函式庫，組合紫韻品牌 HTML 驗證信並透過 SMTP 發送
            if (!function_exists('_fn_email_sending')) {
                require_once dirname(__DIR__) . '/5sladmin/includeFiles/email.inc.php';
            }

            $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $baseDir   = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
            $verifyUrl = $scheme . $_SERVER['HTTP_HOST'] . $baseDir . '/5sl_verify_email.php?token=' . $verifyToken;

            $safeTitle = htmlspecialchars($userTitle, ENT_QUOTES, 'UTF-8');
            $safeCode  = htmlspecialchars($acsCode, ENT_QUOTES, 'UTF-8');
            $safeUrl   = htmlspecialchars($verifyUrl, ENT_QUOTES, 'UTF-8');

            $subject = "【Fifth Season Life 人生第五季】重發會員信箱驗證信（識別碼：{$acsCode}）";
            $rawBody = <<<HTML
                <p style="margin:0 0 14px 0;">親愛的 <strong>{$safeTitle}</strong> 您好：</p>
                <p style="margin:0 0 16px 0;">您申請重新發送會員帳號驗證連結，請點擊下方按鈕完成電子信箱認證（自動驗證連結將於 <strong>30 分鐘</strong>後失效，驗證安全識別碼僅在手動驗證時使用。）：</p>
                <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:14px 18px; margin:18px 0; text-align:center;">
                    <span style="font-size:13px; color:#5e4970; display:block; margin-bottom:4px;">本次驗證安全識別碼</span>
                    <strong style="font-size:22px; color:#5d079e; letter-spacing:4px;">{$safeCode}</strong>
                </div>
                <p style="margin:16px 0 6px 0; font-size:13px; color:#6c757d;">若下方按鈕無法點擊，請複製以下網址至瀏覽器開啟：</p>
                <p style="margin:0 0 16px 0; font-size:12px; word-break:break-all;"><a href="{$safeUrl}" style="color:#5d079e;">{$safeUrl}</a></p>
                <p style="margin:0; font-size:13px; color:#888888;">※ 若您未曾註冊本網站，請直接忽略此信件即可。</p>
            HTML;

            $wrappedHtml = function_exists('_fn_email_wrap_brand_layout')
                ? _fn_email_wrap_brand_layout($rawBody, '重發會員信箱驗證信', [
                    'cta_text' => '立即驗證電子信箱',
                    'cta_url'  => $verifyUrl
                ])
                : $rawBody;

            $mailRes = _fn_email_sending(
                $subject,
                $wrappedHtml,
                [[$userEmail, $userTitle]],
                [], [], [], [], [],
                ['return_detail' => true]
            );

            if (!is_array($mailRes) || empty($mailRes['ok'])) {
                echo json_encode([
                    'success' => 0,
                    'code'    => '[@-errorcode-@]',
                    'message' => '驗證信寄送失敗（' . ($mailRes['msg'] ?? 'SMTP 連線異常') . '），請稍後再試！'
                ]);
                exit();
            }

            echo json_encode([
                'success'    => 1,
                'code'       => '[@-successcode-@]',
                'message'    => "新的驗證連結已重新寄送至 {$userEmail}（識別碼：{$acsCode}），請前往收信並點擊連結！",
                'verify_url' => $verifyUrl
            ]);
            exit();
            break;

        // =========================================================================
        // 動作 act_update_profile ：更新會員個人資料(強制加密) + 頭像中心裁切雙尺寸 JPG
        // =========================================================================
        case "act_update_profile":
            $mb_name      = trim($_POST['mb_name'] ?? '');
            $mb_gender    = trim($_POST['mb_gender'] ?? 'N');
            $mb_title     = trim($_POST['mb_title'] ?? '');
            $mb_cellphone = trim($_POST['mb_cellphone'] ?? '');
            $mb_birth     = trim($_POST['mb_birth'] ?? '');
            $mb_city      = trim($_POST['mb_city'] ?? '');
            $mb_district  = trim($_POST['mb_district'] ?? '');
            $mb_add       = trim($_POST['mb_add'] ?? '');
            $mb_line      = trim($_POST['mb_line'] ?? '');

            // 1. 必填與格式驗證
            if ($mb_name === '' || $mb_title === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '真實姓名與顯示暱稱為必填欄位']);
                exit;
            }
            if (!in_array($mb_gender, ['M', 'F', 'N'], true)) {
                $mb_gender = 'N';
            }
            if ($mb_birth !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $mb_birth)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '出生年月日格式須為 yyyy-mm-dd']);
                exit;
            }
            $birth_db = ($mb_birth !== '') ? $mb_birth : null;

            // 2. 處理大頭貼上傳：中心正方形裁切並轉存為 400x400 主圖與 100x100 縮圖 (JPG)
            $main_photo_name  = null;
            $thumb_photo_name = null;

            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $file_tmp  = $_FILES['avatar']['tmp_name'];
                $file_size = (int)$_FILES['avatar']['size'];

                if ($file_size > 2 * 1024 * 1024) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '大頭貼檔案不可超過 2MB']);
                    exit;
                }

                // 檢查真實圖片類型並建立來源畫布
                $img_info = @getimagesize($file_tmp);
                if ($img_info === false) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無法辨識的圖片檔案格式']);
                    exit;
                }

                $src_w = $img_info[0]; // 取得圖片寬度 (int)
                $src_h = $img_info[1]; // 取得圖片高度 (int)
                $mime  = $img_info['mime'];

                switch ($mime) {
                    case 'image/jpeg':
                        $src_img = @imagecreatefromjpeg($file_tmp);
                        break;
                    case 'image/png':
                        $src_img = @imagecreatefrompng($file_tmp);
                        break;
                    case 'image/webp':
                        $src_img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file_tmp) : false;
                        break;
                    default:
                        $src_img = false;
                        break;
                }

                if (!$src_img) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '僅支援 JPG、PNG 或 WebP 圖片格式']);
                    exit;
                }

                // 計算中心正方形裁切座標（取短邊為基準，避免人物變形）
                $crop_size = min($src_w, $src_h);
                $src_x     = (int)floor(($src_w - $crop_size) / 2);
                $src_y     = (int)floor(($src_h - $crop_size) / 2);

                $upload_dir = ADMIN_PATH . 'uploadFiles/mb/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $main_photo_name  = 'mbphoto_' . $mb_id . '_.jpg';
                $thumb_photo_name = 'mbphoto_' . $mb_id . '_thumb.jpg';

                // 輔助閉包：產生指定邊長之白底 JPG（防 PNG/WebP 透明背景轉 JPG 變黑）
                $save_square_jpg = function ($target_size, $dest_path) use ($src_img, $src_x, $src_y, $crop_size) {
                    $dst_img  = imagecreatetruecolor($target_size, $target_size);
                    $white_bg = imagecolorallocate($dst_img, 255, 255, 255);
                    imagefill($dst_img, 0, 0, $white_bg);
                    imagecopyresampled($dst_img, $src_img, 0, 0, $src_x, $src_y, $target_size, $target_size, $crop_size, $crop_size);
                    $saved = imagejpeg($dst_img, $dest_path, 88);
                    unset($dst_img); // 取代已棄用的 imagedestroy()
                    if ($saved && file_exists($dest_path)) {
                        @chmod($dest_path, 0644);
                    }
                    return $saved;
                };

                $ok_main  = $save_square_jpg(400, $upload_dir . $main_photo_name);
                $ok_thumb = $save_square_jpg(100, $upload_dir . $thumb_photo_name);
                unset($src_img); // 取代已棄用的 imagedestroy()

                if (!$ok_main || !$ok_thumb) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '頭像裁切儲存失敗，請檢查伺服器目錄權限']);
                    exit;
                }
            }

            // 3. 強制使用 _fn_secure_crypto() 加密三大敏感欄位
            $enc_name      = _fn_secure_crypto($mb_name, 'en');
            $enc_cellphone = _fn_secure_crypto($mb_cellphone, 'en');
            $enc_add       = _fn_secure_crypto($mb_add, 'en');

            // 4. 檢查「完善個人資料」全欄位與「個人專屬頭像」是否皆已完備
            $required_profile_fields = [
                $mb_name,
                $mb_gender,
                $mb_title,
                $mb_cellphone,
                $mb_birth,
                $mb_city,
                $mb_district,
                $mb_add
            ];

            // 檢查伺服器是否已存有該會員的專屬大頭貼（包含本次剛上傳裁切或先前已上傳）
            $avatar_disk_path = ADMIN_PATH . 'uploadFiles/mb/mbphoto_' . $mb_id . '_.jpg';
            $has_avatar       = ($main_photo_name !== null) || file_exists($avatar_disk_path);

            $is_all_filled = $has_avatar;
            if ($is_all_filled) {
                foreach ($required_profile_fields as $val) {
                    if ($val === '' || $val === null || $val === '0') {
                        $is_all_filled = false;
                        break;
                    }
                }
            }
            // 查詢會員目前資料庫狀態，僅當原本 mb_status === 2 且全欄位皆已填妥時，執行首次升級與點數獎勵
            $curr_member   = DB->row("SELECT mb_status, mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
            $orig_status   = (int)($curr_member['mb_status'] ?? 1);
            $profile_bonus = 100; // 首次完善個人資料獎勵點數（可依需求調整）
            $grant_reward  = ($orig_status === 2 && $is_all_filled);

            DB->beginTransaction();
            try {
                // 5. 更新 fsl_members 資料表（若符合首次完善條件，同步將 mb_status 升級為 1 並加上獎勵點數）
                if ($grant_reward) {
                    $sql_upd = "
                        UPDATE fsl_members 
                        SET mb_name = ?, mb_gender = ?, mb_title = ?, mb_cellphone = ?, mb_birth = ?, mb_city = ?, mb_district = ?, mb_add = ?,
                            mb_status = 1, mb_points = mb_points + ?, mb_updated = NOW(), mb_line = ?
                        WHERE mb_id = ?
                    ";
                    DB->query($sql_upd, [
                        $enc_name,
                        $mb_gender,
                        $mb_title,
                        $enc_cellphone,
                        $birth_db,
                        $mb_city,
                        $mb_district,
                        $enc_add,
                        $profile_bonus,
                        $mb_line,
                        $mb_id
                    ]);

                    $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                    $_SESSION['mbStatus'] = 1;
                    $_SESSION['mbPoints'] = $new_pts;

                    // 同步寫入 fsl_points 紅利點數明細流水帳
                    DB->query(
                        "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                         VALUES (?, 1, 2, 1, ?, ?, 0, ?, ?, '首次完整填寫個人基本資料獎勵', 1)",
                        [$mb_id, $mb_id, $profile_bonus, $profile_bonus, $new_pts]
                    );
                } else {
                    $sql_upd = "
                        UPDATE fsl_members 
                        SET mb_name = ?, mb_gender = ?, mb_title = ?, mb_cellphone = ?, mb_birth = ?, mb_city = ?, mb_district = ?, mb_add = ?, mb_updated = NOW(), mb_line = ?
                        WHERE mb_id = ?
                    ";
                    DB->query($sql_upd, [
                        $enc_name,
                        $mb_gender,
                        $mb_title,
                        $enc_cellphone,
                        $birth_db,
                        $mb_city,
                        $mb_district,
                        $enc_add,
                        $mb_line,
                        $mb_id
                    ]);
                }

                DB->commit();
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }
            // 5.5 若符合首次完善資料升級與點數獎勵 ($grant_reward === true)，發送站內通知與祝賀郵件
            if ($grant_reward) {
                if (!function_exists('_fn_send_member_noti')) {
                    require_once dirname(__DIR__) . '/5sladmin/includeFiles/common.lib.php';
                }
                if (function_exists('_fn_send_member_noti')) {
                    $safeNick = htmlspecialchars($mb_title, ENT_QUOTES, 'UTF-8');
                    $htmlMsg  = <<<HTML
                        <p style="margin:0 0 14px 0;">親愛的 <strong>{$safeNick}</strong> 您好：</p>
                        <p style="margin:0 0 16px 0;">恭喜您已完成所有個人基本資料與專屬頭像設定，您的 <strong>Fifth Season Life 人生第五季</strong> 會員帳戶已正式啟用！</p>
                        <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:16px 20px; margin:18px 0; text-align:center;">
                            <div style="font-size:13px; color:#5e4970; margin-bottom:4px;">首次完善資料獎勵點數已入帳</div>
                            <div style="font-size:24px; font-weight:bold; color:#5d079e;">+{$profile_bonus} PTS</div>
                            <div style="font-size:13px; color:#6c757d; margin-top:4px;">目前可用點數總餘額：<strong>{$new_pts} PTS</strong></div>
                        </div>
                        <p style="margin:0;">您可以隨時使用紅利點數折抵課程或商品消費，祝福您在人生第五季開啟美好的探索旅程！</p>
                    HTML;

                    _fn_send_member_noti(
                        (int)$mb_id,
                        "【歡迎加入人生第五季】帳戶已正式啟用，贈送您 {$profile_bonus} PTS 獎勵！",
                        $htmlMsg,
                        [
                            'category' => 1, // 1-system
                            'cta_text' => '前往會員中心探索課程',
                            'cta_url'  => 'https://www.5seasonlife.com/courses'
                        ]
                    );
                }
            }

            if ($main_photo_name !== null) {
                $_SESSION['mbAvatar']      = ADMIN_URL . 'uploadFiles/mb/' . $main_photo_name . '?t=' . time();
                $_SESSION['mbAvatarThumb'] = ADMIN_URL . 'uploadFiles/mb/' . $thumb_photo_name . '?t=' . time();
            }

            // 6. 同步更新 Session 顯示暱稱
            $_SESSION['mbTitle'] = $mb_title;
            $tip_msg = ($orig_status === 2 && !$has_avatar)
                ? '個人資料已加密更新！（提示：上傳您的專屬個人頭像並補齊所有欄位，即可正式啟用帳戶並領取 ' . $profile_bonus . ' PTS 獎勵！）'
                : '個人資料已加密更新，頭像亦已同步裁切儲存！';
            _fn_write_op_log(10, 1001, ['個人基本資料與聯絡資訊']);

            echo json_encode([
                'success'          => 1,
                'code'             => '[@-successcode-@]',
                'message' => $grant_reward
                    ? "恭喜您完成所有個人資料與頭像設定！帳戶已正式啟用，並獲得 {$profile_bonus} PTS 獎勵點數！"
                    : $tip_msg,
                'avatar_url'       => $_SESSION['mbAvatarThumb'] ?? null,
                'profile_upgraded' => $grant_reward ? 1 : 0,
                'reward_pts'       => $grant_reward ? $profile_bonus : 0,
                'new_pts'          => $_SESSION['mbPoints'] ?? null
            ]);

            exit;
            break;
        // =========================================================================
        // 動作 act_change_password ：主動變更密碼
        // =========================================================================
        case "act_change_password":
            $current_pwd = $_POST['current_password'] ?? '';
            $new_pwd     = $_POST['new_password'] ?? '';
            $confirm_pwd = $_POST['confirm_password'] ?? '';

            if ($current_pwd === '' || $new_pwd === '' || $confirm_pwd === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整填寫所有密碼欄位']);
                exit;
            }
            if (strlen($new_pwd) < 8) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '新密碼長度至少需 8 個字元']);
                exit;
            }
            if ($new_pwd !== $confirm_pwd) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '兩次輸入的新密碼不一致']);
                exit;
            }
            if ($current_pwd === $new_pwd) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '新密碼不可與目前使用的密碼相同']);
                exit;
            }

            // 1. 查詢會員目前資料庫密碼（請確認密碼欄位名稱為 mb_password 或 mb_password）
            $member = DB->row("SELECT mb_id, mb_password FROM fsl_members WHERE mb_id = ?", [$mb_id]);
            if (!$member) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到會員帳號資料']);
                exit;
            }

            $db_hash = $member['mb_password'] ?? '';
            // 兼容 password_hash 與舊版 md5 / 明碼比對
            $is_valid_old = password_verify($current_pwd, $db_hash)
                || ($db_hash === md5($current_pwd))
                || ($db_hash === $current_pwd);

            if (!$is_valid_old) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '目前使用的密碼輸入錯誤，請重新確認']);
                exit;
            }

            // 2. 使用安全雜湊加密新密碼並寫入資料庫
            $new_hash = password_hash($new_pwd, PASSWORD_DEFAULT);
            DB->query("UPDATE fsl_members SET mb_password = ? WHERE mb_id = ?", [$new_hash, $mb_id]);
            _fn_write_op_log(1, 103);
            echo json_encode([
                'success' => 1,
                'code'    => '[@-successcode-@]',
                'message' => '登入密碼已成功更新！下次登入請使用您的新密碼。'
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_send_reset_pwd ：寄發密碼重設驗證信（同時支援登入頁輸入信箱與已登入會員）
        // =========================================================================
        case "act_send_reset_pwd":
            $emailInput = strtolower(trim($_POST['email'] ?? ''));

            if ($emailInput !== '') {
                if (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入正確的電子信箱格式']);
                    exit;
                }
                $hashAcc = _fn_hash_hmac($emailInput);
                $member  = DB->row("SELECT mb_id, mb_email, mb_title, mb_status FROM fsl_members WHERE mb_email_hash = ? AND mb_status <= 6", [$hashAcc]);
            } elseif ($mb_id > 0) {
                $member  = DB->row("SELECT mb_id, mb_email, mb_title, mb_status FROM fsl_members WHERE mb_id = ? AND mb_status <= 6", [$mb_id]);
            } else {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入您註冊時填寫的電子信箱']);
                exit;
            }

            if (!$member || empty($member['mb_email'])) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '查無此電子信箱的註冊紀錄，請確認是否輸入正確']);
                exit;
            }

            $targetMbId = (int)$member['mb_id'];
            $userEmail  = _fn_secure_crypto($member['mb_email'], 'de');
            $userName   = $member['mb_title'] ?: '第五季尊榮會員';

            // 清除舊的重設密碼 Token（vc_mode = 2）並寫入全新 30 分鐘有效 Token
            DB->query("DELETE FROM fsl_verify_codes WHERE mb_id = ? AND vc_mode = 2", [$targetMbId]);

            $resetToken = bin2hex(random_bytes(16));
            $acsCode    = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 4);
            $expireTime = date('Y-m-d H:i:s', strtotime('+30 minutes'));

            DB->query(
                "INSERT INTO fsl_verify_codes (mb_id, vc_verifycode, vc_acscode, vc_expiretime, vc_mode) VALUES (?, ?, ?, ?, 2)",
                [$targetMbId, $resetToken, $acsCode, $expireTime]
            );

            // 確保載入後台郵件函式庫，組合紫韻品牌 HTML 重設密碼信並透過 SMTP 發送
            if (!function_exists('_fn_email_sending')) {
                require_once dirname(__DIR__) . '/5sladmin/includeFiles/email.inc.php';
            }

            $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $resetUrl = $scheme . $_SERVER['HTTP_HOST'] . BASE_URL . '5sl_reset_pwd.php?token=' . $resetToken;

            $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
            $safeCode = htmlspecialchars($acsCode, ENT_QUOTES, 'UTF-8');
            $safeUrl  = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');

            $subject = "【Fifth Season Life 人生第五季】會員密碼重設驗證信（識別碼：{$acsCode}）";
            $rawBody = <<<HTML
                <p style="margin:0 0 14px 0;">親愛的 <strong>貴賓</strong> 您好：</p>
                <p style="margin:0 0 16px 0;">我們收到了您的會員密碼重設申請，請點擊下方按鈕設定您的新密碼（自動連結將於 <strong>30 分鐘</strong>後失效，重設安全識別碼僅在無法自動重設時使用。）：</p>
                <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:14px 18px; margin:18px 0; text-align:center;">
                    <span style="font-size:13px; color:#5e4970; display:block; margin-bottom:4px;">本次重設安全識別碼</span>
                    <strong style="font-size:22px; color:#5d079e; letter-spacing:4px;">{$safeCode}</strong>
                </div>
                <p style="margin:16px 0 6px 0; font-size:13px; color:#6c757d;">若上方按鈕無法點擊，請複製以下網址至瀏覽器開啟：</p>
                <p style="margin:0 0 16px 0; font-size:12px; word-break:break-all;"><a href="{$safeUrl}" style="color:#5d079e;">{$safeUrl}</a></p>
                <p style="margin:0; font-size:13px; color:#888888;">※ 若非您本人申請重設密碼，請直接忽略此信件，您的原密碼仍維持安全有效。</p>
            HTML;

            $wrappedHtml = function_exists('_fn_email_wrap_brand_layout')
                ? _fn_email_wrap_brand_layout($rawBody, '會員密碼重設驗證', [
                    'cta_text' => '立即重設登入密碼',
                    'cta_url'  => $resetUrl
                ])
                : $rawBody;

            $mailRes = _fn_email_sending(
                $subject,
                $wrappedHtml,
                [[$userEmail, $userName]],
                [], [], [], [], [],
                ['return_detail' => true]
            );

            if (!is_array($mailRes) || empty($mailRes['ok'])) {
                echo json_encode([
                    'success' => 0,
                    'code'    => '[@-errorcode-@]',
                    'message' => '密碼重設信寄送失敗（' . ($mailRes['msg'] ?? 'SMTP 連線異常') . '），請稍後再試！'
                ]);
                exit();
            }

            echo json_encode([
                'success'   => 1,
                'code'      => '[@-successcode-@]',
                'message'   => "密碼重設驗證信已寄送至 {$userEmail}（識別碼：{$acsCode}），請於 30 分鐘內前往收信！",
                'reset_url' => $resetUrl // 本機開發測試可直接複製此網址開啟
            ]);
            exit();
            break;

        // =========================================================================
        // 動作 act_do_reset_pwd ：驗證 Token 並更新會員新密碼 (vc_mode = 2)
        // =========================================================================
        case "act_do_reset_pwd":
            $token      = trim($_POST['token'] ?? '');
            $newPwd     = $_POST['new_password'] ?? '';
            $confirmPwd = $_POST['confirm_password'] ?? '';

            if ($token === '' || !preg_match('/^[a-f0-9]{32}$/i', $token)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的重設連結憑證']);
                exit;
            }
            if (strlen($newPwd) < 8) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '新密碼長度至少需 8 個字元']);
                exit;
            }
            if ($newPwd !== $confirmPwd) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '兩次輸入的新密碼不一致']);
                exit;
            }

            $vcRow = DB->row(
                "SELECT vc_id, mb_id, vc_expiretime FROM fsl_verify_codes WHERE vc_verifycode = ? AND vc_mode = 2 LIMIT 1",
                [$token]
            );
            if (!$vcRow) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此密碼重設連結已失效或已被使用過，請重新申請']);
                exit;
            }
            if (strtotime($vcRow['vc_expiretime']) < time()) {
                DB->query("DELETE FROM fsl_verify_codes WHERE vc_id = ?", [(int)$vcRow['vc_id']]);
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '重設連結已超過 30 分鐘有效期限，請返回登入頁重新申請']);
                exit;
            }

            $targetMbId = (int)$vcRow['mb_id'];
            $newHash    = password_hash($newPwd, PASSWORD_DEFAULT);

            DB->beginTransaction();
            try {
                DB->query("UPDATE fsl_members SET mb_password = ?, mb_updated = NOW() WHERE mb_id = ?", [$newHash, $targetMbId]);
                DB->query("DELETE FROM fsl_verify_codes WHERE mb_id = ? AND vc_mode = 2", [$targetMbId]);
                DB->commit();

                echo json_encode([
                    'success' => 1,
                    'code'    => '[@-successcode-@]',
                    'message' => '密碼已成功重設！請使用您的新密碼重新登入。'
                ]);
                exit;
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }
            break;
        // =========================================================================
        // 動作 act_read_one ：單則訊息標記為已讀
        // =========================================================================
        case "act_read_one":
            $no_id = (int)($_POST['no_id'] ?? 0);
            if ($no_id > 0) {
                // 利用 UNIQUE KEY (no_id, mb_id) 搭配 INSERT IGNORE 防止重複寫入報錯
                $sql = "INSERT IGNORE INTO fsl_notification_reads (no_id, mb_id) VALUES (?, ?)";
                DB->query($sql, [$no_id, $mb_id]);
            }
            echo json_encode(['success' => 1, 'code' => '[@-successcode-@]', 'message' => '訊息標記為已讀']);
            exit;
            break;
        // =========================================================================
        // 動作 act_read_all ：全部訊息標示為已讀
        // =========================================================================
        case "act_read_all":
            $sql = "
                INSERT IGNORE INTO fsl_notification_reads (no_id, mb_id)
                SELECT n.no_id, ?
                FROM fsl_notifications n
                LEFT JOIN fsl_notification_reads r ON n.no_id = r.no_id AND r.mb_id = ?
                WHERE (n.mb_id = ? OR n.mb_id IS NULL)
                AND n.no_minlvl <= ?
                AND r.nor_id IS NULL
            ";
            DB->query($sql, [$mb_id, $mb_id, $mb_id, $mb_lvl]);
            echo json_encode(['success' => 1, 'code' => '[@-successcode-@]', 'message' => '全部訊息標示為已讀']);
            exit;
            break;
        // =========================================================================
        // 動作 act_submit_ticket ：送出客服諮詢工單（同步寫入前台問答表 + 後台服務工單中心表）
        // =========================================================================
        case "act_submit_ticket":
            $category = trim($_POST['category'] ?? '');
            $subject  = trim($_POST['subject'] ?? '');
            $message  = trim($_POST['message'] ?? '');

            if ($category === '' || $subject === '' || $message === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整填寫問題分類、主旨與詳細內容']);
                exit;
            }

            // 產生唯一工單編號（如 TKT-20261128-842）
            $ticket_no = 'TKT-' . date('Ymd') . '-' . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);

            // 1. 寫入前台歷史問答主表與明細表 (fsl_support_tickets + fsl_support_replies)
            $sql_ticket = "
                INSERT INTO fsl_support_tickets (spt_ticketno, mb_id, spt_category, spt_subject, spt_status)
                VALUES (?, ?, ?, ?, 2)
            ";
            $insert_res = DB->query($sql_ticket, [$ticket_no, $mb_id, $category, $subject]);
            $spt_id = is_numeric($insert_res) && $insert_res > 0
                ? (int)$insert_res
                : (int)DB->single("SELECT spt_id FROM fsl_support_tickets WHERE spt_ticketno = ?", [$ticket_no]);

            DB->query(
                "INSERT INTO fsl_support_replies (spt_id, spr_sender, spr_senderid, spr_message) VALUES (?, 1, ?, ?)",
                [$spt_id, $mb_id, $message]
            );

            // 2. 同步雙寫入後台「服務工單中心」資料表 (fsl_service_tickets)，讓後台紅燈徽章與受理列表即時收到
            $tktTypeMap = [
                '課程與報名相關' => 1,
                '訂單與帳務問題' => 2,
                '發票與統編修改' => 3,
                '網站與系統操作' => 4,
                '其他問題建議'   => 5
            ];
            $tktType = $tktTypeMap[$category] ?? 5;

            try {
                DB->query(
                    "INSERT INTO fsl_service_tickets (tkt_no, mb_id, tkt_type, tkt_priority, tkt_subject, tkt_content, tkt_status)
                     VALUES (?, ?, ?, 2, ?, ?, 0)",
                    [$ticket_no, $mb_id, $tktType, "[{$category}] {$subject}", $message]
                );
            } catch (Throwable $e) {
            }

            // 3. 寫入全站操作紀錄 (9-901 工單立案)
            if (function_exists('_fn_write_op_log')) {
                _fn_write_op_log(9, 901, [$ticket_no, $category, $subject]);
            }

            echo json_encode([
                'success'   => 1,
                'code'      => '[@-successcode-@]',
                'message'   => '客服工單已成功送出！',
                'ticket_no' => $ticket_no,
                'created'   => date('Y-m-d H:i')
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_draw_lottery ：優惠卡片(mode=1) 與 幸運輪盤(mode=2) 統一抽獎引擎
        // =========================================================================
        case "act_draw_lottery":
            $lot_keycode = trim($_POST['lot_keycode'] ?? '');
            $auto_claim  = (int)($_POST['auto_claim'] ?? 0); // 1=抽出後立即自動領收(適合優惠卡片)，0=存入待領取(適合輪盤)

            if ($lot_keycode === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '缺少活動代碼參數']);
                exit;
            }

            // 1. 查詢活動設定與狀態
            $lottery = DB->row("SELECT * FROM fsl_lotteries WHERE lot_keycode = ? AND lot_status = 1", [$lot_keycode]);
            if (!$lottery) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此活動目前未開放或已結束']);
                exit;
            }

            $lot_id   = (int)$lottery['lot_id'];
            $lot_mode = (int)$lottery['lot_mode']; // 1=優惠卡片, 2=幸運輪盤
            $now_str  = date('Y-m-d H:i:s');

            // 2. 檢核活動起訖時間與會員等級資格
            if (!empty($lottery['lot_start_at']) && $now_str < $lottery['lot_start_at']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '活動尚未開始，敬請期待']);
                exit;
            }
            if (!empty($lottery['lot_end_at']) && $now_str > $lottery['lot_end_at']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '活動已截止，感謝您的參與']);
                exit;
            }
            if ($mb_lvl < (int)$lottery['lot_min_lvl']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的會員等級尚未達到此活動參與資格']);
                exit;
            }

            // 3. 檢核每位會員參加次數上限 (依 lot_limit_period 計算週期)
            $limit_max = (int)$lottery['lot_limit_per_user'];
            if ($limit_max > 0) {
                $period = (int)$lottery['lot_limit_period'];
                $time_cond = "";
                if ($period === 1) {
                    $time_cond = " AND DATE(grec_created) = CURDATE()";
                } elseif ($period === 2) {
                    $time_cond = " AND YEARWEEK(grec_created, 1) = YEARWEEK(CURDATE(), 1)";
                } elseif ($period === 3) {
                    $time_cond = " AND DATE_FORMAT(grec_created, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
                }

                $used_count = (int)DB->single(
                    "SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND grec_source_type = ? AND grec_source_id = ?{$time_cond}",
                    [$mb_id, $lot_mode, $lot_id]
                );

                if ($used_count >= $limit_max) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您本期的參與／領取次數已達上限']);
                    exit;
                }
            }

            DB->beginTransaction();
            try {
                // 4. 若活動需消耗 PTS 點數，使用 FOR UPDATE 鎖定會員點數列防連點透支
                $cost_pts = (int)$lottery['lot_cost_pts'];
                if ($cost_pts > 0) {
                    $curr_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ? FOR UPDATE", [$mb_id]);
                    if ($curr_pts < $cost_pts) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "您的紅利點數不足（需消耗 {$cost_pts} PTS）"]);
                        exit;
                    }
                    DB->query("UPDATE fsl_members SET mb_points = mb_points - ? WHERE mb_id = ? AND mb_points >= ?", [$cost_pts, $mb_id, $cost_pts]);
                    $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                    $_SESSION['mbPoints'] = $new_pts;

                    $memo = '參與抽獎消耗：' . $lottery['lot_title'];
                    DB->query(
                        "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status) VALUES (?, 0, 4, 5, ?, ?, 0, 0, ?, ?, 1)",
                        [$mb_id, $lot_id, -$cost_pts, $new_pts, $memo]
                    );
                }

                // 5. 撈取獎項池中「尚有名額」且「禮品啟用中」的有效格位
                $sql_items = "
                    SELECT li.*, g.gift_title, g.gift_pts, g.gift_valid_days, g.gift_total_quota, g.gift_issued_count
                    FROM fsl_lottery_items li
                    LEFT JOIN fsl_gifts g ON li.gift_id = g.gift_id
                    WHERE li.lot_id = ?
                      AND (li.loti_quota = -1 OR li.loti_quota > li.loti_won_count)
                      AND (li.gift_id IS NULL OR (g.gift_status = 1 AND (g.gift_total_quota = -1 OR g.gift_total_quota > g.gift_issued_count)))
                    ORDER BY li.loti_slot_order ASC
                ";
                $items = DB->query($sql_items, [$lot_id]);
                if (empty($items)) {
                    DB->rollBack();
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '活動獎項已全數發放完畢']);
                    exit;
                }

                // 6. 依權重隨機擇一中獎項目
                $total_weight = 0;
                foreach ($items as $it) {
                    $total_weight += max(1, (int)$it['loti_weight']);
                }
                $rand_num   = mt_rand(1, $total_weight);
                $acc_weight = 0;
                $won_item   = $items[0];

                foreach ($items as $it) {
                    $acc_weight += max(1, (int)$it['loti_weight']);
                    if ($rand_num <= $acc_weight) {
                        $won_item = $it;
                        break;
                    }
                }

                // 7. 累計獎項抽出次數
                DB->query("UPDATE fsl_lottery_items SET loti_won_count = loti_won_count + 1 WHERE loti_id = ?", [(int)$won_item['loti_id']]);

                // 8. 寫入會員禮品領收子表 (fsl_gift_records)
                $grec_id     = 0;
                $won_gift_id = (int)($won_item['gift_id'] ?? 0);

                if ($won_gift_id > 0) {
                    $valid_days  = (int)($won_item['gift_valid_days'] ?? 30);
                    $expired_at  = ($valid_days > 0) ? date('Y-m-d H:i:s', strtotime("+{$valid_days} days")) : null;
                    $init_status = ($auto_claim === 1) ? 1 : 0;
                    $claimed_at  = ($auto_claim === 1) ? $now_str : null;

                    $sql_grec = "
                        INSERT INTO fsl_gift_records (gift_id, mb_id, grec_source_type, grec_source_id, grec_status, grec_claimed_at, grec_expired_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ";
                    $ins_res = DB->query($sql_grec, [$won_gift_id, $mb_id, $lot_mode, $lot_id, $init_status, $claimed_at, $expired_at]);
                    $grec_id = is_numeric($ins_res) && $ins_res > 0
                        ? (int)$ins_res
                        : (int)DB->single("SELECT MAX(grec_id) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ?", [$mb_id, $won_gift_id]);

                    DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [$won_gift_id]);

                    $gift_pts = (int)($won_item['gift_pts'] ?? 0);
                    if ($auto_claim === 1 && $gift_pts > 0) {
                        DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$gift_pts, $mb_id]);
                        $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                        $_SESSION['mbPoints'] = $new_pts;

                        $memo = '活動獲得：' . ($won_item['gift_title'] ?? $won_item['loti_label']);
                        DB->query(
                            "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status) VALUES (?, 1, 2, 4, ?, ?, 0, ?, ?, ?, 1)",
                            [$mb_id, $grec_id, $gift_pts, $gift_pts, $new_pts, $memo]
                        );
                    }
                }

                DB->commit();
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }


            echo json_encode([
                'success'    => 1,
                'code'       => '[@-successcode-@]',
                'message'    => '抽獎／領取處理完成！',
                'slot_order' => (int)$won_item['loti_slot_order'],
                'loti_label' => $won_item['loti_label'],
                'gift_id'    => $won_gift_id,
                'gift_title' => $won_item['gift_title'] ?? $won_item['loti_label'],
                'grec_id'    => $grec_id,
                'claimed'    => ($auto_claim === 1) ? 1 : 0,
                'user_pts'   => $_SESSION['mbPoints'] ?? null
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_claim_gift ：會員點擊領收待領禮品 (點數入帳 + 解鎖數位商品下載)
        // =========================================================================
        case "act_claim_gift":
            $grec_id = (int)($_POST['grec_id'] ?? 0);
            if ($grec_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的禮品領收編號']);
                exit;
            }

            // 1. 查詢該筆領收紀錄與禮品主檔（限定本人且狀態為 0-待領取）
            $sql_rec = "
                SELECT r.*, g.gift_type, g.gift_title, g.gift_pts, g.gift_discount_usd, g.gift_merch_ids
                FROM fsl_gift_records r
                INNER JOIN fsl_gifts g ON r.gift_id = g.gift_id
                WHERE r.grec_id = ? AND r.mb_id = ?
            ";
            $rec = DB->row($sql_rec, [$grec_id, $mb_id]);

            if (!$rec) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到該筆禮品紀錄']);
                exit;
            }
            if ((int)$rec['grec_status'] !== 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此禮品已領取過或已失效']);
                exit;
            }
            if (!empty($rec['grec_expired_at']) && date('Y-m-d H:i:s') > $rec['grec_expired_at']) {
                DB->query("UPDATE fsl_gift_records SET grec_status = 9 WHERE grec_id = ?", [$grec_id]);
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，此禮品已超過領取期限']);
                exit;
            }

            // 2. 檢查禮品是否包含實體商品（若有實體商品，狀態轉為 2-實體寄送中；純點數/數位商品轉為 1-已領取）
            $next_status = 1;
            $digital_files = [];
            $merch_ids_str = trim($rec['gift_merch_ids'] ?? '');

            if ($merch_ids_str !== '') {
                $id_arr = array_filter(array_map('intval', explode(',', $merch_ids_str)));
                if (!empty($id_arr)) {
                    $placeholders = implode(',', array_fill(0, count($id_arr), '?'));
                    $merches = DB->query(
                        "SELECT merch_id, merch_type, merch_title, merch_download_url, merch_file_format FROM fsl_merchandise WHERE merch_id IN ($placeholders)",
                        $id_arr
                    );
                    if (is_array($merches)) {
                        foreach ($merches as $m) {
                            if ((int)$m['merch_type'] === 1) {
                                $next_status = 2; // 內含實體書籍或工具包，標記為待寄送
                            } elseif ((int)$m['merch_type'] === 2 && !empty($m['merch_download_url'])) {
                                $digital_files[] = [
                                    'title'  => $m['merch_title'],
                                    'format' => $m['merch_file_format'],
                                    'url'    => $m['merch_download_url']
                                ];
                            }
                        }
                    }
                }
            }

            // 3. 更新領收紀錄狀態與領取時間
            DB->query(
                "UPDATE fsl_gift_records SET grec_status = ?, grec_claimed_at = NOW() WHERE grec_id = ? AND grec_status = 0",
                [$next_status, $grec_id]
            );

            // 4. 若禮品內含紅利點數，同步更新 fsl_members 總餘額並寫入 mb_points 流水帳子表
            $add_pts = (int)$rec['gift_pts'];
            if ($add_pts > 0) {
                DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$add_pts, $mb_id]);

                // 查詢更新後的最新可用總點數，確保 pt_available 帳務精準
                $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                $_SESSION['mbPoints'] = $new_pts;

                // 寫入點數明細子表 (pt_income=1收入, pt_type=2活動贈點, pt_for=4禮品領取, pt_forid=$grec_id)
                $memo = '領取禮品：' . $rec['gift_title'];
                $sql_mbp = "
                    INSERT INTO fsl_points 
                    (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                    VALUES (?, 1, 2, 4, ?, ?, 0, ?, ?, ?, 1)
                ";
                DB->query($sql_mbp, [$mb_id, $grec_id, $add_pts, $add_pts, $new_pts, $memo]);
            }
            _fn_write_op_log(4, 401, [$rec['gift_title'], $grec_id]);
            echo json_encode([
                'success'       => 1,
                'code'          => '[@-successcode-@]',
                'message'       => ($next_status === 2) ? '禮品已領取！實體贈品將盡快為您安排寄出。' : '禮品已成功領取並入帳！',
                'grec_status'   => $next_status,
                'added_pts'     => $add_pts,
                'user_pts'      => $_SESSION['mbPoints'] ?? null,
                'digital_files' => $digital_files
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_redeem_code ：輸入活動優惠代碼即時兌換歸戶 (對應 gifts.gift_code)
        // =========================================================================
        case "act_redeem_code":
            $code = strtoupper(trim($_POST['code'] ?? ''));
            if ($code === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入活動優惠代碼']);
                exit;
            }

            // 1. 查詢對應的禮品設定 (比對 gift_code 且狀態為啟用)
            $gift = DB->row("SELECT * FROM fsl_gifts WHERE UPPER(gift_code) = ? AND gift_status = 1", [$code]);
            if (!$gift) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "無效或已停用的優惠代碼「{$code}」"]);
                exit;
            }

            $gift_id     = (int)$gift['gift_id'];
            $target_type = (int)$gift['gift_target_type'];

            // 2. 檢核領取對象資格 (1=指定等級, 2=指定特定會員ID)
            if ($target_type === 1 && $mb_lvl < (int)$gift['gift_target_minlvl']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的會員等級尚未達到此代碼兌換資格']);
                exit;
            }
            if ($target_type === 2) {
                $allow_ids = array_filter(array_map('intval', explode(',', $gift['gift_target_mbids'] ?? '')));
                if (!in_array($mb_id, $allow_ids, true)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此為特定會員專屬代碼，您不符合兌換對象資格']);
                    exit;
                }
            }

            // 3. 檢核是否超過總發放名額上限
            $total_quota = (int)$gift['gift_total_quota'];
            if ($total_quota !== -1 && (int)$gift['gift_issued_count'] >= $total_quota) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，此優惠代碼名額已全數兌換完畢']);
                exit;
            }

            // 4. 防止同一會員重複兌換相同代碼
            $already_used = (int)DB->single(
                "SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ? AND grec_source_type = 1",
                [$mb_id, $gift_id]
            );
            if ($already_used > 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "您已經兌換過「{$code}」，請勿重複輸入"]);
                exit;
            }

            // 5. 計算到期時間並寫入會員禮品領收子表 (兌換代碼直接設為 1-已領取歸戶)
            $valid_days = (int)$gift['gift_valid_days'];
            $expired_at = ($valid_days > 0) ? date('Y-m-d H:i:s', strtotime("+{$valid_days} days")) : null;
            $expired_fmt = $expired_at ? date('Y-m-d', strtotime($expired_at)) : '永久有效';

            $ins_res = DB->query(
                "INSERT INTO fsl_gift_records (gift_id, mb_id, grec_source_type, grec_status, grec_claimed_at, grec_expired_at) VALUES (?, ?, 1, 1, NOW(), ?)",
                [$gift_id, $mb_id, $expired_at]
            );
            $grec_id = is_numeric($ins_res) && $ins_res > 0
                ? (int)$ins_res
                : (int)DB->single("SELECT MAX(grec_id) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ?", [$mb_id, $gift_id]);

            // 累計禮品總發放數
            DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [$gift_id]);

            // 6. 若禮品內含紅利點數，同步入帳並寫入 mb_points 流水帳子表
            $add_pts = (int)$gift['gift_pts'];
            $new_pts = null;
            if ($add_pts > 0) {
                DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$add_pts, $mb_id]);
                $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                if (isset($_SESSION['mbPoints'])) {
                    $_SESSION['mbPoints'] = $new_pts;
                }

                $memo = '兌換優惠代碼：' . $gift['gift_title'] . " ({$code})";
                DB->query(
                    "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status) VALUES (?, 1, 2, 4, ?, ?, 0, ?, ?, ?, 1)",
                    [$mb_id, $grec_id, $add_pts, $add_pts, $new_pts, $memo]
                );
            }
            _fn_write_op_log(4, 401, [$gift['gift_title'], $grec_id]);
            echo json_encode([
                'success'      => 1,
                'code'         => '[@-successcode-@]',
                'message'      => "序號「{$code}」兌換成功！已為您將「{$gift['gift_title']}」歸戶。",
                'gift_code'    => $code,
                'gift_title'   => $gift['gift_title'],
                'gift_sub'     => $gift['gift_subtitle'] ?? '透過專屬優惠代碼兌換成功，可於結帳或禮品櫃使用。',
                'added_pts'    => $add_pts,
                'discount_usd' => (float)$gift['gift_discount_usd'],
                'expired_str'  => $expired_fmt,
                'new_pts'      => $new_pts
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_claim_vip_gift ：領取 VIP 等級專屬每月優惠禮遇 (gifts.gift_target_type = 1)
        // =========================================================================
        case "act_claim_vip_gift":
            $gift_id = (int)($_POST['gift_id'] ?? 0);
            if ($gift_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的 VIP 禮遇項目編號']);
                exit;
            }

            // 1. 查詢該 VIP 專屬禮品設定
            $gift = DB->row("SELECT * FROM fsl_gifts WHERE gift_id = ? AND gift_target_type = 1 AND gift_status = 1", [$gift_id]);
            if (!$gift) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到此 VIP 專屬禮遇活動或已下架']);
                exit;
            }

            // 2. 檢核會員等級是否達標
            $req_lvl = (int)$gift['gift_target_minlvl'];
            if ($mb_lvl < $req_lvl) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的會員等級尚未達到此專屬禮遇解鎖門檻']);
                exit;
            }

            // 3. 檢核總發放名額上限
            $total_quota = (int)$gift['gift_total_quota'];
            if ($total_quota !== -1 && (int)$gift['gift_issued_count'] >= $total_quota) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，本月 VIP 專屬禮遇名額已全數領取完畢']);
                exit;
            }

            // 4. 檢核本月是否已領取過此 VIP 禮遇 (grec_source_type = 5 代表等級/任務專屬領取)
            $claimed_this_month = (int)DB->single(
                "SELECT COUNT(*) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ? AND grec_source_type = 5 AND DATE_FORMAT(grec_created, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
                [$mb_id, $gift_id]
            );
            if ($claimed_this_month > 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您本月已經領取過此項 VIP 專屬禮遇囉！']);
                exit;
            }

            // 5. 檢查禮品是否內含實體商品（決定領收狀態為 1-已領取 或 2-實體寄送中）
            $next_status = 1;
            $merch_ids_str = trim($gift['gift_merch_ids'] ?? '');
            if ($merch_ids_str !== '') {
                $id_arr = array_filter(array_map('intval', explode(',', $merch_ids_str)));
                if (!empty($id_arr)) {
                    $placeholders = implode(',', array_fill(0, count($id_arr), '?'));
                    $merches = DB->query("SELECT merch_type FROM fsl_merchandise WHERE merch_id IN ($placeholders)", $id_arr);
                    if (is_array($merches)) {
                        foreach ($merches as $m) {
                            if ((int)$m['merch_type'] === 1) {
                                $next_status = 2;
                                break;
                            }
                        }
                    }
                }
            }

            // 6. 寫入會員禮品領收子表 (fsl_gift_records)
            $valid_days = (int)$gift['gift_valid_days'];
            $expired_at = ($valid_days > 0) ? date('Y-m-d H:i:s', strtotime("+{$valid_days} days")) : null;

            DB->query(
                "INSERT INTO fsl_gift_records (gift_id, mb_id, grec_source_type, grec_status, grec_claimed_at, grec_expired_at) VALUES (?, ?, 5, ?, NOW(), ?)",
                [$gift_id, $mb_id, $next_status, $expired_at]
            );
            $grec_id = (int)DB->single("SELECT MAX(grec_id) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ?", [$mb_id, $gift_id]);

            // 累計禮品總發放數
            DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [$gift_id]);

            // 7. 若內含紅利點數，同步更新 fsl_members.mb_points 並寫入 fsl_points 流水帳子表
            $add_pts = (int)$gift['gift_pts'];
            $new_pts = null;
            if ($add_pts > 0) {
                DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$add_pts, $mb_id]);
                $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                if (isset($_SESSION['mbPoints'])) {
                    $_SESSION['mbPoints'] = $new_pts;
                }

                $memo = 'VIP 專屬禮遇領取：' . $gift['gift_title'];
                DB->query(
                    "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status) VALUES (?, 1, 2, 4, ?, ?, 0, ?, ?, ?, 1)",
                    [$mb_id, $grec_id, $add_pts, $add_pts, $new_pts, $memo]
                );
            }
            _fn_write_op_log(4, 401, [$gift['gift_title'], $grec_id]);
            echo json_encode([
                'success'    => 1,
                'code'       => '[@-successcode-@]',
                'message'    => "VIP 專屬禮遇「{$gift['gift_title']}」已成功領取並歸戶！",
                'gift_title' => $gift['gift_title'],
                'added_pts'  => $add_pts,
                'new_pts'    => $new_pts
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_submit_refund ：送出退換貨與退費申請 (關聯 fsl_orders 與 fsl_invoices)
        // =========================================================================
        case "act_submit_refund":
            $ord_no     = strtoupper(trim($_POST['ord_no'] ?? ''));
            $ref_type   = (int)($_POST['ref_type'] ?? 1);
            $ref_detail = trim($_POST['ref_detail'] ?? '');

            if ($ord_no === '' || $ref_detail === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整填寫訂單編號與詳細原因說明']);
                exit;
            }
            if (!in_array($ref_type, [1, 2, 3], true)) {
                $ref_type = 1;
            }

            // 1. 驗證訂單是否屬於本人且狀態允許申請售後 (2=已付款處理中, 3=實體已出貨, 4=已完成)
            $sql_ord = "
                SELECT o.ord_id, o.ord_no, o.ord_total, o.ord_pts_used, o.ord_status, i.inv_id
                FROM fsl_orders o
                LEFT JOIN fsl_invoices i ON o.ord_id = i.ord_id
                WHERE UPPER(o.ord_no) = ? AND o.mb_id = ?
            ";
            $ord = DB->row($sql_ord, [$ord_no, $mb_id]);

            if (!$ord) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "找不到屬於您的訂單編號「{$ord_no}」"]);
                exit;
            }
            if (!in_array((int)$ord['ord_status'], [2, 3, 4], true)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此訂單目前狀態無法重複申請退費（可能為待付款、退費中或已取消）']);
                exit;
            }

            $ord_id  = (int)$ord['ord_id'];
            $inv_id  = !empty($ord['inv_id']) ? (int)$ord['inv_id'] : null;
            $ref_no  = 'REF-' . date('Ymd') . '-' . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);

            // 預設預計退款金額（換貨 ref_type=3 則金額為 0）
            $ref_amount     = ($ref_type === 3) ? 0.00 : (float)$ord['ord_total'];
            $ref_pts_return = ($ref_type === 1) ? (int)$ord['ord_pts_used'] : 0;

            $type_labels = [
                1 => '全額退費申請',
                2 => '部分比例退費申請',
                3 => '實體商品瑕疵換貨'
            ];
            $ref_reason = $type_labels[$ref_type];

            // 2. 寫入 fsl_refunds 退費申請表（原生 SQL 一律使用 DB->query）
            $sql_ins_ref = "
                INSERT INTO fsl_refunds (ref_no, ord_id, inv_id, mb_id, ref_type, ref_reason, ref_detail, ref_amount, ref_pts_return, ref_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ";
            DB->query($sql_ins_ref, [
                $ref_no,
                $ord_id,
                $inv_id,
                $mb_id,
                $ref_type,
                $ref_reason,
                $ref_detail,
                $ref_amount,
                $ref_pts_return
            ]);

            // 3. 同步將原訂單狀態更新為 5-退費申請中
            DB->query("UPDATE fsl_orders SET ord_status = 5 WHERE ord_id = ? AND mb_id = ?", [$ord_id, $mb_id]);
            _fn_write_op_log(7, 702, [$ord['ord_no'], $ref_no]);
            echo json_encode([
                'success'      => 1,
                'code'         => '[@-successcode-@]',
                'message'      => "售後申請單（{$ref_no}）已成功送出！我們將於 3 個工作日內完成審核。",
                'ref_no'       => $ref_no,
                'ord_no'       => $ord['ord_no'],
                'ref_type_txt' => $ref_reason,
                'ref_amount'   => $ref_amount
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_reschedule_session ：一對一顧問預約自助改期 (直接換時段 或 另訂時段客服工單)
        // =========================================================================
        case "act_reschedule_session":
            $enr_id      = (int)($_POST['enr_id'] ?? 0);
            $new_sess_raw = trim($_POST['new_sess_id'] ?? '');
            $custom_note = trim($_POST['custom_note'] ?? '');

            if ($enr_id <= 0 || $new_sess_raw === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請選擇要變更的預約時段或申請方式']);
                exit;
            }

            // 1. 驗證原報名紀錄是否屬於本人且狀態允許改期
            $sql_enr = "
                SELECT e.enr_id, e.course_id, e.sess_id, e.enr_status, c.course_title, s.sess_startdate, s.sess_starttime
                FROM fsl_course_enrolls e
                INNER JOIN fsl_courses c ON e.course_id = c.course_id
                INNER JOIN fsl_course_sessions s ON e.sess_id = s.sess_id
                WHERE e.enr_id = ? AND e.mb_id = ?
            ";
            $enr = DB->row($sql_enr, [$enr_id, $mb_id]);
            if (!$enr || in_array((int)$enr['enr_status'], [0, 3], true)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到可改期的有效預約紀錄']);
                exit;
            }

            // =====================================================================
            // 分支 A：會員選擇「無合適時段，請聯絡另訂時段」(custom_request)
            // =====================================================================
            if ($new_sess_raw === 'custom_request') {
                if ($custom_note === '') {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請填寫您方便的期望時段與需求說明']);
                    exit;
                }

                // 1) 將報名紀錄狀態更新為 4-申請改期或延梯中，並寫入備註
                DB->query(
                    "UPDATE fsl_course_enrolls SET enr_status = 4, enr_note = ? WHERE enr_id = ? AND mb_id = ?",
                    ['[申請另訂時段] ' . $custom_note, $enr_id, $mb_id]
                );

                // 2) 自動在客服工單系統建立一筆「課程與觀看權限」追蹤工單，讓客服後台與訊息中心同步呈現
                $ticket_no = 'TKT-' . date('Ymd') . '-' . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);
                $orig_dt   = $enr['sess_startdate'] . ' ' . substr($enr['sess_starttime'], 0, 5);
                $subj      = "一對一顧問預約另訂時段申請：{$enr['course_title']}";
                $full_msg  = "【系統自動建立之改期協調申請】\n預約項目：{$enr['course_title']}\n原定時段：{$orig_dt}\n會員期望時段與備註：\n{$custom_note}";

                DB->query(
                    "INSERT INTO fsl_support_tickets (spt_ticketno, mb_id, spt_category, spt_subject, spt_status) VALUES (?, ?, '課程與觀看權限', ?, 2)",
                    [$ticket_no, $mb_id, $subj]
                );
                $spt_id = (int)DB->single("SELECT spt_id FROM fsl_support_tickets WHERE spt_ticketno = ?", [$ticket_no]);

                if ($spt_id > 0) {
                    DB->query(
                        "INSERT INTO fsl_support_replies (spt_id, spr_sender, spr_senderid, spr_message) VALUES (?, 1, ?, ?)",
                        [$spt_id, $mb_id, $full_msg]
                    );
                }

                echo json_encode([
                    'success' => 1,
                    'code'    => '[@-successcode-@]',
                    'mode'    => 'custom_request',
                    'message' => "已為您送出另訂時段協調申請（追蹤工單：{$ticket_no}），專屬顧問助理將於 1 個工作日內與您確認新時段！"
                ]);
                exit;
            }

            // =====================================================================
            // 分支 B：會員從既定空檔中直接選擇新時段
            // =====================================================================
            $new_sess_id = (int)$new_sess_raw;
            $old_sess_id = (int)$enr['sess_id'];

            if ($old_sess_id === $new_sess_id) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您選擇的時段與原本相同，無需變更']);
                exit;
            }

            $new_sess = DB->row(
                "SELECT s.sess_id, s.sess_startdate, s.sess_starttime, s.sess_duration, s.sess_enrollee, c.course_max
                 FROM fsl_course_sessions s
                 INNER JOIN fsl_courses c ON s.course_id = c.course_id
                 WHERE s.sess_id = ? AND s.course_id = ? AND s.sess_status = 1",
                [$new_sess_id, (int)$enr['course_id']]
            );
            if (!$new_sess || (int)$new_sess['sess_enrollee'] >= (int)$new_sess['course_max']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，該時段剛剛已被其他會員預約額滿，請選擇其他時段']);
                exit;
            }

            // 釋放舊時段名額、佔用新時段名額，並更新報名紀錄
            DB->query("UPDATE fsl_course_sessions SET sess_enrollee = GREATEST(0, sess_enrollee - 1) WHERE sess_id = ?", [$old_sess_id]);
            DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [$new_sess_id]);
            DB->query(
                "UPDATE fsl_course_enrolls SET sess_id = ?, enr_status = 1, enr_note = CONCAT(IFNULL(enr_note,''), ' [會員自助改期]') WHERE enr_id = ?",
                [$new_sess_id, $enr_id]
            );

            $week_chars = ['日', '一', '二', '三', '四', '五', '六'];
            $ts_start   = strtotime($new_sess['sess_startdate'] . ' ' . $new_sess['sess_starttime']);
            $ts_end     = $ts_start + ((int)$new_sess['sess_duration'] * 60);
            $new_time_str = date('Y-m-d', $ts_start) . ' (' . $week_chars[(int)date('w', $ts_start)] . ') ' . date('H:i', $ts_start) . ' - ' . date('H:i', $ts_end);

            echo json_encode([
                'success'      => 1,
                'code'         => '[@-successcode-@]',
                'mode'         => 'direct_slot',
                'message'      => "預約時段已成功變更為「{$new_time_str}」！",
                'new_time_str' => $new_time_str
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_claim_quest ：領取階段任務獎勵 & 終極達成大禮包 (fsl_quests -> fsl_gifts)
        // =========================================================================
        case "act_claim_quest":
            $quest_id  = (int)($_POST['quest_id'] ?? 0);
            $recv_name = trim($_POST['receiver_name'] ?? '');
            $recv_tel  = trim($_POST['receiver_phone'] ?? '');
            $recv_addr = trim($_POST['receiver_address'] ?? '');

            if ($quest_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的任務編號參數']);
                exit;
            }

            // 1. 查詢任務定義與關聯的 fsl_gifts 獎品設定
            $sql_q = "
                SELECT q.*, g.gift_title, g.gift_pts, g.gift_merch_ids, g.gift_valid_days
                FROM fsl_quests q
                INNER JOIN fsl_gifts g ON q.gift_id = g.gift_id
                WHERE q.quest_id = ? AND q.quest_status = 1
            ";
            $quest = DB->row($sql_q, [$quest_id]);
            if (!$quest) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到此任務或活動已結束']);
                exit;
            }

            $tier_lvl = (int)$quest['quest_tier_lvl'];
            $is_grand = (int)$quest['quest_is_grand'];




            DB->beginTransaction();
            try {
                // 2. 鎖定該會員在此任務的進度紀錄，防止連點重複領獎
                $qrec = DB->row("SELECT * FROM fsl_quest_records WHERE mb_id = ? AND quest_id = ? FOR UPDATE", [$mb_id, $quest_id]);

                if ($is_grand === 1) {
                    $total_normal = (int)DB->single(
                        "SELECT COUNT(*) FROM fsl_quests WHERE quest_tier_lvl = ? AND quest_is_grand = 0 AND quest_status = 1",
                        [$tier_lvl]
                    );
                    $done_normal = (int)DB->single(
                        "SELECT COUNT(*) FROM fsl_quest_records qr
                         INNER JOIN fsl_quests q ON qr.quest_id = q.quest_id
                         WHERE qr.mb_id = ? AND q.quest_tier_lvl = ? AND q.quest_is_grand = 0 AND q.quest_status = 1 AND qr.qrec_status = 2",
                        [$mb_id, $tier_lvl]
                    );
                    if ($total_normal === 0 || $done_normal < $total_normal) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請先完成並領取本階段所有任務後，再領取終極大禮包']);
                        exit;
                    }
                    if ($qrec && (int)$qrec['qrec_status'] === 2) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您已經領取過本階段的終極達成大禮包囉！']);
                        exit;
                    }
                } else {
                    if (!$qrec || (int)$qrec['qrec_status'] !== 1) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此任務尚未達成領獎條件，或您已經領取過獎勵']);
                        exit;
                    }
                }


                // 3. 檢查獎品是否內含實體商品或數位下載檔
                $has_physical  = false;
                $digital_files = [];
                $merch_ids_str = trim($quest['gift_merch_ids'] ?? '');

                if ($merch_ids_str !== '') {
                    $id_arr = array_filter(array_map('intval', explode(',', $merch_ids_str)));
                    if (!empty($id_arr)) {
                        $placeholders = implode(',', array_fill(0, count($id_arr), '?'));
                        $merches = DB->query(
                            "SELECT merch_id, merch_type, merch_title, merch_download_url, merch_file_format FROM fsl_merchandise WHERE merch_id IN ($placeholders)",
                            $id_arr
                        );
                        if (is_array($merches)) {
                            foreach ($merches as $m) {
                                if ((int)$m['merch_type'] === 1) {
                                    $has_physical = true;
                                } elseif ((int)$m['merch_type'] === 2 && !empty($m['merch_download_url'])) {
                                    $digital_files[] = [
                                        'title'  => $m['merch_title'],
                                        'format' => $m['merch_file_format'],
                                        'url'    => $m['merch_download_url']
                                    ];
                                }
                            }
                        }
                    }
                }

                // 若內含實體商品（非終極自動預設寄送時）檢核寄送資訊
                $shipping_note = null;
                if ($has_physical) {
                    if ($recv_name !== '' && $recv_addr !== '') {
                        $shipping_note = "收件人：{$recv_name} / 電話：{$recv_tel} / 地址：{$recv_addr}";
                    } else {
                        $shipping_note = "已登記實體獎品寄送（將依會員資料聯絡地址寄出）";
                    }
                }

                // 4. 寫入 fsl_gift_records 禮品領收紀錄 (grec_source_type = 5 代表任務獎勵)
                $gift_id    = (int)$quest['gift_id'];
                $valid_days = (int)$quest['gift_valid_days'];
                $expired_at = ($valid_days > 0) ? date('Y-m-d H:i:s', strtotime("+{$valid_days} days")) : null;
                $grec_stat  = $has_physical ? 2 : 1; // 2=實體寄送中, 1=已領取入帳

                DB->query(
                    "INSERT INTO fsl_gift_records (gift_id, mb_id, grec_source_type, grec_source_id, grec_status, grec_claimed_at, grec_expired_at, grec_shipping_note)
                    VALUES (?, ?, 5, ?, ?, NOW(), ?, ?)",
                    [$gift_id, $mb_id, $quest_id, $grec_stat, $expired_at, $shipping_note]
                );
                $grec_id = (int)DB->single("SELECT MAX(grec_id) FROM fsl_gift_records WHERE mb_id = ? AND gift_id = ?", [$mb_id, $gift_id]);

                DB->query("UPDATE fsl_gifts SET gift_issued_count = gift_issued_count + 1 WHERE gift_id = ?", [$gift_id]);

                // 5. 更新或寫入 fsl_quest_records 為 2-已完成並領取獎勵
                if ($qrec) {
                    DB->query(
                        "UPDATE fsl_quest_records SET qrec_status = 2, qrec_claimed_at = NOW(), grec_id = ? WHERE qrec_id = ?",
                        [$grec_id, (int)$qrec['qrec_id']]
                    );
                } else {
                    DB->query(
                        "INSERT INTO fsl_quest_records (quest_id, mb_id, qrec_curr_val, qrec_status, qrec_completed_at, qrec_claimed_at, grec_id)
                        VALUES (?, ?, ?, 2, NOW(), NOW(), ?)",
                        [$quest_id, $mb_id, (int)$quest['quest_target_val'], $grec_id]
                    );
                }

                // 6. 若獎品內含紅利點數，同步更新 fsl_members.mb_points 並寫入 fsl_points 流水帳子表
                $add_pts = (int)$quest['gift_pts'];
                $new_pts = null;
                if ($add_pts > 0) {
                    DB->query("UPDATE fsl_members SET mb_points = mb_points + ? WHERE mb_id = ?", [$add_pts, $mb_id]);
                    $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                    if (isset($_SESSION['mbPoints'])) {
                        $_SESSION['mbPoints'] = $new_pts;
                    }

                    $memo = '達成任務獎勵：' . $quest['quest_title'];
                    DB->query(
                        "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                        VALUES (?, 1, 2, 4, ?, ?, 0, ?, ?, ?, 1)",
                        [$mb_id, $grec_id, $add_pts, $add_pts, $new_pts, $memo]
                    );
                }


                DB->commit();
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }




            // 7. 計算該等級任務群最新達成進度，回傳給前端即時更新進度條與終極大禮解鎖狀態
            $total_tier_q = (int)DB->single(
                "SELECT COUNT(*) FROM fsl_quests WHERE quest_tier_lvl = ? AND quest_is_grand = 0 AND quest_status = 1",
                [$tier_lvl]
            );
            $done_tier_q = (int)DB->single(
                "SELECT COUNT(*) FROM fsl_quest_records qr
                 INNER JOIN fsl_quests q ON qr.quest_id = q.quest_id
                 WHERE qr.mb_id = ? AND q.quest_tier_lvl = ? AND q.quest_is_grand = 0 AND q.quest_status = 1 AND qr.qrec_status = 2",
                [$mb_id, $tier_lvl]
            );

            echo json_encode([
                'success'       => 1,
                'code'          => '[@-successcode-@]',
                'message'       => $has_physical
                    ? "任務獎勵「{$quest['gift_title']}」已登記寄送，我們將於 3 個工作日內安排宅配寄出！"
                    : "恭喜完成任務！「{$quest['gift_title']}」已成功領取並入帳！",
                'quest_title'   => $quest['quest_title'],
                'gift_title'    => $quest['gift_title'],
                'has_physical'  => $has_physical ? 1 : 0,
                'added_pts'     => $add_pts,
                'new_pts'       => $new_pts,
                'digital_files' => $digital_files,
                'done_count'    => $done_tier_q,
                'total_count'   => $total_tier_q
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_cart_add ：全站一鍵加入購物車 / 立即預約課程與時段
        // =========================================================================
        case "act_cart_add":
            if ($mb_id <= 0) {
                echo json_encode(['success' => 0, 'need_login' => 1, 'message' => '請先登入會員帳號']);
                exit;
            }

            $item_type = (int)($_POST['item_type'] ?? 1); // 1=課程或顧問預約, 2=實體或數位商品
            $course_id = (int)($_POST['course_id'] ?? 0);
            $sess_id   = (int)($_POST['sess_id'] ?? 0);
            $merch_id  = (int)($_POST['merch_id'] ?? 0);
            $qty       = max(1, (int)($_POST['qty'] ?? 1));
            $item_title = '';

            if ($item_type === 1) {
                if ($course_id <= 0) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '缺少課程項目參數']);
                    exit;
                }
                $course = DB->row("SELECT course_id, course_title, course_type, course_max FROM fsl_courses WHERE course_id = ? AND course_status = 1", [$course_id]);
                if (!$course) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到該課程或目前已下架']);
                    exit;
                }
                $item_title = $course['course_title'];

                // 若前端未指定梯次 sess_id，自動抓取該課程最新開放的梯次/空檔時段
                if ($sess_id <= 0) {
                    $auto_sess = DB->row(
                        "SELECT sess_id FROM fsl_course_sessions WHERE course_id = ? AND sess_status = 1 AND sess_enrollee < ? ORDER BY sess_startdate ASC, sess_starttime ASC LIMIT 1",
                        [$course_id, (int)$course['course_max']]
                    );
                    if ($auto_sess) {
                        $sess_id = (int)$auto_sess['sess_id'];
                    }
                }

                // 檢查購物車是否已存在相同課程梯次（課程/預約數量固定為 1，不重複疊加）
                $exist = DB->row(
                    "SELECT cart_id FROM fsl_cart_items WHERE mb_id = ? AND cart_item_type = 1 AND course_id = ? AND sess_id = ?",
                    [$mb_id, $course_id, $sess_id]
                );
                if (!$exist) {
                    DB->query(
                        "INSERT INTO fsl_cart_items (mb_id, cart_item_type, course_id, sess_id, merch_id, cart_qty) VALUES (?, 1, ?, ?, NULL, 1)",
                        [$mb_id, $course_id, $sess_id]
                    );
                }
            } else {
                if ($merch_id <= 0) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '缺少商品項目參數']);
                    exit;
                }
                $merch = DB->row("SELECT merch_id, merch_title, merch_type, merch_stock FROM fsl_merchandise WHERE merch_id = ? AND merch_status = 1", [$merch_id]);
                if (!$merch) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到該商品或目前已停售']);
                    exit;
                }
                if ((int)$merch['merch_stock'] === 0) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，此商品目前已售完']);
                    exit;
                }
                $item_title = $merch['merch_title'];

                // 數位物件 (merch_type=2) 固定數量 1；實體商品可累加數量
                $exist = DB->row(
                    "SELECT cart_id, cart_qty FROM fsl_cart_items WHERE mb_id = ? AND cart_item_type = 2 AND merch_id = ?",
                    [$mb_id, $merch_id]
                );
                if ($exist) {
                    $new_qty = ((int)$merch['merch_type'] === 2) ? 1 : ((int)$exist['cart_qty'] + $qty);
                    DB->query("UPDATE fsl_cart_items SET cart_qty = ? WHERE cart_id = ?", [$new_qty, (int)$exist['cart_id']]);
                } else {
                    $ins_qty = ((int)$merch['merch_type'] === 2) ? 1 : $qty;
                    DB->query(
                        "INSERT INTO fsl_cart_items (mb_id, cart_item_type, course_id, sess_id, merch_id, cart_qty) VALUES (?, 2, NULL, NULL, ?, ?)",
                        [$mb_id, $merch_id, $ins_qty]
                    );
                }
            }

            $cart_count = (int)DB->single("SELECT COUNT(*) FROM fsl_cart_items WHERE mb_id = ?", [$mb_id]);

            echo json_encode([
                'success'    => 1,
                'code'       => '[@-successcode-@]',
                'message'    => "「{$item_title}」已加入購物車！",
                'item_title' => $item_title,
                'cart_count' => $cart_count
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_cart_update ：購物車調整商品數量 或 刪除單項
        // =========================================================================
        case "act_cart_update":
            $cart_id = (int)($_POST['cart_id'] ?? 0);
            $op      = trim($_POST['op'] ?? 'remove'); // qty | session | remove
            $qty     = max(1, (int)($_POST['qty'] ?? 1));
            $sess_id = (int)($_POST['sess_id'] ?? 0);

            if ($cart_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的購物車項目編號']);
                exit;
            }

            if ($op === 'qty') {
                DB->query("UPDATE fsl_cart_items SET cart_qty = ? WHERE cart_id = ? AND mb_id = ?", [$qty, $cart_id, $mb_id]);
            } elseif ($op === 'session') {
                DB->query("UPDATE fsl_cart_items SET sess_id = ? WHERE cart_id = ? AND mb_id = ?", [$sess_id, $cart_id, $mb_id]);
            } else {
                DB->query("DELETE FROM fsl_cart_items WHERE cart_id = ? AND mb_id = ?", [$cart_id, $mb_id]);
            }


            $cart_count = (int)DB->single("SELECT COUNT(*) FROM fsl_cart_items WHERE mb_id = ?", [$mb_id]);

            echo json_encode([
                'success'    => 1,
                'code'       => '[@-successcode-@]',
                'message'    => '購物車內容已更新',
                'cart_count' => $cart_count
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_checkout ：極簡一鍵結帳 (寫入訂單 + 明細 + 課程報名 + 發票 + 點數流水)
        // =========================================================================
        case "act_checkout":
            $use_pts      = max(0, (int)($_POST['use_pts'] ?? 0));
            $grec_id      = (int)($_POST['grec_id'] ?? 0);
            $pay_gateway  = trim((string)($_POST['pay_gateway'] ?? 'ECPay'));
            $pay_method   = trim((string)($_POST['pay_method'] ?? 'Credit'));
            $inv_type     = (int)($_POST['inv_type'] ?? 1); // 1=個人二聯式, 2=公司三聯式
            $carrier_type = (int)($_POST['carrier_type'] ?? -1); // 0=會員載具, 1=手機條碼, 2=自然人憑證
            $inv_tax_id   = trim((string)($_POST['inv_tax_id'] ?? ''));
            $inv_comp     = trim((string)($_POST['inv_company_title'] ?? ''));
            $inv_carrier  = strtoupper(trim((string)($_POST['inv_carrier_code'] ?? '')));
            $save_def_inv = (int)($_POST['save_default_inv'] ?? 0);
            $recv_name    = trim((string)($_POST['receiver_name'] ?? ''));
            $recv_phone   = trim((string)($_POST['receiver_phone'] ?? ''));
            $recv_addr    = trim((string)($_POST['receiver_address'] ?? ''));
            $ord_note     = trim((string)($_POST['ord_note'] ?? ''));

            // 若前端未傳 carrier_type，則依是否有填寫載具條碼自動判斷
            if ($carrier_type === -1) {
                $carrier_type = ($inv_carrier !== '') ? 1 : 0;
            }

            // 0. 檢核電子發票與載具格式（inv_type === 0 代表全站未啟用電子發票，改採紙本或免開發票）
            if ($inv_type === 0) {
                $carrier_type = 0;
                $inv_carrier  = '';
            } elseif ($inv_type === 1) {
                if ($carrier_type === 1 && !preg_match('/^\/[0-9A-Z.\-+]{7}$/', $inv_carrier)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '手機條碼載具格式不符（應為 / 開頭加上 7 碼英數字或符號，如 /AB12345）']);
                    exit;
                }
                if ($carrier_type === 2 && !preg_match('/^[A-Z]{2}[0-9]{14}$/', $inv_carrier)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '自然人憑證條碼格式不符（應為 2 碼大寫英文 + 14 碼數字）']);
                    exit;
                }
                if ($carrier_type === 0) {
                    $inv_carrier = '';
                }
                $inv_tax_id = '';
                $inv_comp   = '';
            } else {
                if (!preg_match('/^\d{8}$/', $inv_tax_id) || $inv_comp === '') {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '開立三聯式公司發票請完整填寫 8 碼統一編號與公司抬頭']);
                    exit;
                }
                $carrier_type = 0;
                $inv_carrier  = '';
            }

            // 1. 撈取購物車內所有項目與最新價格（含 parent_id 支援特惠子方案）
            $sql_cart = "
                SELECT ci.*,
                       c.parent_id, c.course_title, c.course_cost, c.course_type,
                       s.sess_batch, s.sess_startdate, s.sess_starttime,
                       m.merch_title, m.merch_type, m.merch_price_twd, m.merch_price_usd, m.merch_sale_usd
                FROM fsl_cart_items ci
                LEFT JOIN fsl_courses c ON ci.cart_item_type = 1 AND ci.course_id = c.course_id
                LEFT JOIN fsl_course_sessions s ON ci.cart_item_type = 1 AND ci.sess_id = s.sess_id
                LEFT JOIN fsl_merchandise m ON ci.cart_item_type = 2 AND ci.merch_id = m.merch_id
                WHERE ci.mb_id = ?
                ORDER BY ci.cart_id ASC
            ";
            $cart_rows = DB->query($sql_cart, [$mb_id]);
            if (empty($cart_rows)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的購物車目前是空的']);
                exit;
            }

            // 2. 計算商品小計、是否包含實體商品、驗證資格條件、整理明細快照
            $subtotal        = 0.00;
            $has_physical    = false;
            $order_snapshots = [];

            foreach ($cart_rows as $cr) {
                $qty = max(1, (int)$cr['cart_qty']);
                if ((int)$cr['cart_item_type'] === 1) {
                    $cid = (int)$cr['course_id'];

                    // 結帳前再次核對該課程/特惠子方案是否符合優惠資格規則
                    if (function_exists('_fn_checkEligibility')) {
                        $elig = _fn_checkEligibility(DB, $mb_id, 1, $cid);
                        if (!$elig['pass']) {
                            echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => $elig['message']]);
                            exit;
                        }
                    }

                    $title = $cr['course_title'];
                    if (!empty($cr['sess_startdate'])) {
                        $title .= ' (' . $cr['sess_startdate'] . ' ' . substr($cr['sess_starttime'], 0, 5) . ')';
                    }
                    $unit_price = (float)$cr['course_cost'];
                    $item_sub   = $unit_price * $qty;
                    $subtotal  += $item_sub;

                    // 若為特惠子方案 (parent_id > 0)，修課報名紀錄一律綁定主課程 ID
                    $master_cid = ((int)($cr['parent_id'] ?? 0) > 0) ? (int)$cr['parent_id'] : $cid;

                    $order_snapshots[] = [
                        'ordi_type'        => 1,
                        'course_id'        => $cid,
                        'master_course_id' => $master_cid,
                        'sess_id'          => !empty($cr['sess_id']) ? (int)$cr['sess_id'] : null,
                        'merch_id'         => null,
                        'ordi_title'       => $title,
                        'ordi_unit_price'  => $unit_price,
                        'ordi_qty'         => $qty,
                        'ordi_subtotal'    => $item_sub
                    ];
                } else {
                    if ((int)$cr['merch_type'] === 1) {
                        $has_physical = true;
                    }
                    $twd_p = (float)$cr['merch_price_twd'];
                    if ($twd_p <= 0) {
                        $usd_p = ($cr['merch_sale_usd'] !== null) ? (float)$cr['merch_sale_usd'] : (float)$cr['merch_price_usd'];
                        $twd_p = round($usd_p * 32);
                    }
                    $item_sub  = $twd_p * $qty;
                    $subtotal += $item_sub;

                    $order_snapshots[] = [
                        'ordi_type'        => 2,
                        'course_id'        => null,
                        'master_course_id' => null,
                        'sess_id'          => null,
                        'merch_id'         => (int)$cr['merch_id'],
                        'ordi_title'       => $cr['merch_title'],
                        'ordi_unit_price'  => $twd_p,
                        'ordi_qty'         => $qty,
                        'ordi_subtotal'    => $item_sub
                    ];
                }
            }

            if ($has_physical && ($recv_name === '' || $recv_phone === '' || $recv_addr === '')) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '訂單內含實體商品，請完整填寫收件人姓名、電話與配送地址']);
                exit;
            }

            DB->beginTransaction();
            try {
                // 3. 鎖定並驗證優惠券折抵 (grec_id)，防止同一張券在雙視窗同時折抵
                $coupon_discount = 0.00;
                $valid_grec_id   = null;
                if ($grec_id > 0) {
                    $coupon = DB->row(
                        "SELECT r.grec_id, g.gift_discount_usd FROM fsl_gift_records r INNER JOIN fsl_gifts g ON r.gift_id = g.gift_id WHERE r.grec_id = ? AND r.mb_id = ? AND r.grec_status = 1 FOR UPDATE",
                        [$grec_id, $mb_id]
                    );
                    if ($coupon && (float)$coupon['gift_discount_usd'] > 0) {
                        $coupon_discount = round((float)$coupon['gift_discount_usd'] * 32);
                        $valid_grec_id   = $grec_id;
                    }
                }

                // 4. 鎖定並驗證會員可用 PTS 紅利點數餘額
                $curr_pts        = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ? FOR UPDATE", [$mb_id]);
                $max_deduct_pts  = max(0, (int)floor($subtotal - $coupon_discount));
                $actual_pts_used = min($use_pts, $curr_pts, $max_deduct_pts);

                $final_total = max(0.00, $subtotal - $coupon_discount - $actual_pts_used);
                $ord_no      = 'ORD-' . date('Ymd') . '-' . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);
                $ord_status  = ($final_total <= 0) ? 2 : 1;

                // 5. 寫入訂購訂單主表 (fsl_orders)
                $sql_ord = "
                    INSERT INTO fsl_orders
                    (ord_no, mb_id, ord_currency, ord_subtotal, ord_discount, ord_pts_used, ord_shipping_fee, ord_total, grec_id, ord_receiver_name, ord_receiver_phone, ord_receiver_address, ord_note, ord_status)
                    VALUES (?, ?, 'TWD', ?, ?, ?, 0.00, ?, ?, ?, ?, ?, ?, ?)
                ";
                DB->query($sql_ord, [
                    $ord_no,
                    $mb_id,
                    $subtotal,
                    $coupon_discount,
                    $actual_pts_used,
                    $final_total,
                    $valid_grec_id,
                    ($recv_name ?: null),
                    ($recv_phone ?: null),
                    ($recv_addr ?: null),
                    ($ord_note ?: null),
                    $ord_status
                ]);
                $ord_id = (int)DB->single("SELECT ord_id FROM fsl_orders WHERE ord_no = ?", [$ord_no]);

                // 6. 寫入訂單明細子表 (fsl_order_items) & 同步寫入課程報名紀錄 (fsl_course_enrolls)
                foreach ($order_snapshots as $snap) {
                    DB->query(
                        "INSERT INTO fsl_order_items (ord_id, ordi_type, course_id, sess_id, merch_id, ordi_title, ordi_unit_price, ordi_qty, ordi_subtotal)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$ord_id, $snap['ordi_type'], $snap['course_id'], $snap['sess_id'], $snap['merch_id'], $snap['ordi_title'], $snap['ordi_unit_price'], $snap['ordi_qty'], $snap['ordi_subtotal']]
                    );

                    // 若為課程或一對一顧問預約，自動寫入主課程報名紀錄表 (master_course_id)
                    if ($snap['ordi_type'] === 1 && !empty($snap['master_course_id'])) {
                        $sessVal = (int)($snap['sess_id'] ?? 0);
                        $enr_pay = ($final_total <= 0) ? 2 : 0; // 2=免費或折抵完成, 0=待付款占名額
                        DB->query(
                            "INSERT IGNORE INTO fsl_course_enrolls (mb_id, course_id, sess_id, ord_id, enr_pay_status, enr_status) VALUES (?, ?, ?, ?, ?, 1)",
                            [$mb_id, $snap['master_course_id'], $sessVal, $ord_id, $enr_pay]
                        );
                        if ($final_total <= 0 && $sessVal > 0) {
                            DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [$sessVal]);
                        }
                    } elseif ($snap['ordi_type'] === 2 && !empty($snap['merch_id'])) {
                        DB->query("UPDATE fsl_merchandise SET merch_sold = merch_sold + ? WHERE merch_id = ?", [$snap['ordi_qty'], $snap['merch_id']]);
                    }
                }

                // 7. 寫入發票收據與支付紀錄表 (fsl_invoices，含完整載具類型與統編資訊)
                $inv_stat    = ($final_total <= 0) ? 1 : 0;
                $paid_at     = ($final_total <= 0) ? date('Y-m-d H:i:s') : null;
                $gateway_use = ($final_total <= 0) ? 'PTS全額折抵/免費' : $pay_gateway;

                DB->query(
                    "INSERT INTO fsl_invoices (ord_id, mb_id, inv_pay_gateway, inv_pay_method, inv_paid_amount, inv_paid_at, inv_type, inv_tax_id, inv_company_title, inv_carrier_type, inv_carrier_code, inv_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [$ord_id, $mb_id, $gateway_use, $pay_method, $final_total, $paid_at, $inv_type, ($inv_tax_id ?: null), ($inv_comp ?: null), $carrier_type, ($inv_carrier ?: null), $inv_stat]
                );

                // 8. 若勾選記憶常用電子發票載具，同步更新 fsl_members
                if ($save_def_inv === 1) {
                    DB->query(
                        "UPDATE fsl_members SET mb_inv_type = ?, mb_carrier_type = ?, mb_carrier_code = ?, mb_tax_id = ?, mb_company_title = ? WHERE mb_id = ?",
                        [$inv_type, $carrier_type, ($inv_carrier ?: null), ($inv_tax_id ?: null), ($inv_comp ?: null), $mb_id]
                    );
                }

                // 9. 若使用了優惠券，標記為 3-已使用完畢
                if ($valid_grec_id !== null) {
                    DB->query("UPDATE fsl_gift_records SET grec_status = 3 WHERE grec_id = ?", [$valid_grec_id]);
                }

                // 10. 若折抵了 PTS 點數，扣除會員餘額並寫入 fsl_points 流水帳
                if ($actual_pts_used > 0) {
                    DB->query("UPDATE fsl_members SET mb_points = mb_points - ? WHERE mb_id = ? AND mb_points >= ?", [$actual_pts_used, $mb_id, $actual_pts_used]);
                    $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                    $_SESSION['mbPoints'] = $new_pts;

                    $memo = "訂單結帳點數折抵：{$ord_no}";
                    DB->query(
                        "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                         VALUES (?, 0, 3, 2, ?, ?, 0, 0, ?, ?, 1)",
                        [$mb_id, $ord_id, -$actual_pts_used, $new_pts, $memo]
                    );
                    _fn_write_op_log(3, 302, [$ord_no, $actual_pts_used, $curr_pts, $new_pts]);
                }

                // 11. 清空該會員購物車
                DB->query("DELETE FROM fsl_cart_items WHERE mb_id = ?", [$mb_id]);

                DB->commit();
                if ($final_total <= 0 && function_exists('_fn_send_member_notice')) {
                    $totalItemCnt = array_sum(array_column($order_snapshots, 'ordi_qty'));
                    $nTitle = "【預約／訂購待核定通知】訂單 {$ord_no}";
                    $nBody  = "親愛的會員您好，您有 {$totalItemCnt} 筆課程或商品已完成預約或訂購（訂單編號：{$ord_no}），目前狀態為「準備中（等待管理者核定）」，請至「會員中心 ＞ 我的訂購」檢視最新進度！";
                    _fn_send_member_notice($mb_id, 2, $nTitle, $nBody, '');
                }
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }
            _fn_write_op_log(2, 203, [$ord_no]);
            echo json_encode([
                'success'     => 1,
                'code'        => '[@-successcode-@]',
                'message'     => "訂單（{$ord_no}）已建立成功！",
                'ord_no'      => $ord_no,
                'final_total' => $final_total
            ]);
            exit;
            break;

        // =========================================================================
        // 動作 act_toggle_wishlist ：全站一鍵加入/移除「收藏與追蹤」(fsl_wishlists)
        // =========================================================================
        case "act_toggle_wishlist":
            if ($mb_id <= 0) {
                echo json_encode(['success' => 0, 'need_login' => 1, 'message' => '請先登入會員帳號即可加入收藏']);
                exit;
            }

            $target_type = (int)($_POST['target_type'] ?? 0); // 1=課程, 2=商品, 3=文章
            $target_id   = (int)($_POST['target_id'] ?? 0);
            $force_op    = trim($_POST['op'] ?? 'toggle');    // toggle | remove

            if ($target_type < 1 || $target_type > 3 || $target_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的收藏項目參數']);
                exit;
            }

            $exist = DB->row(
                "SELECT wish_id FROM fsl_wishlists WHERE mb_id = ? AND wish_target_type = ? AND wish_target_id = ?",
                [$mb_id, $target_type, $target_id]
            );

            if ($exist || $force_op === 'remove') {
                DB->query(
                    "DELETE FROM fsl_wishlists WHERE mb_id = ? AND wish_target_type = ? AND wish_target_id = ?",
                    [$mb_id, $target_type, $target_id]
                );
                $is_wishlist = 0;
                $msg         = '已從您的「收藏與追蹤」清單移除';
            } else {
                DB->query(
                    "INSERT IGNORE INTO fsl_wishlists (mb_id, wish_target_type, wish_target_id) VALUES (?, ?, ?)",
                    [$mb_id, $target_type, $target_id]
                );
                $is_wishlist = 1;
                $msg         = '已加入您的「收藏與追蹤」清單！';
            }

            $wishlist_total = (int)DB->single("SELECT COUNT(*) FROM fsl_wishlists WHERE mb_id = ?", [$mb_id]);

            echo json_encode([
                'success'        => 1,
                'code'           => '[@-successcode-@]',
                'is_wishlist'    => $is_wishlist,
                'wishlist_total' => $wishlist_total,
                'message'        => $msg
            ]);
            exit;
            break;
        // =========================================================================
        // 動作 act_book_consult ：立即預約一對一顧問輔導 (支援免費次數扣除 或 付費加入購物車)
        // =========================================================================
        case "act_book_consult":
            $course_id      = (int)($_POST['course_id'] ?? 0);
            $sess_id        = (int)($_POST['sess_id'] ?? 0);
            $use_free_quota = (int)($_POST['use_free_quota'] ?? 0);
            $topic_note     = trim((string)($_POST['topic_note'] ?? ''));

            if ($course_id <= 0 || $sess_id <= 0 || $topic_note === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整選擇輔導主題、時段並填寫諮詢重點！']);
                exit();
            }

            // 1. 驗證服務與時段有效性
            $sess = DB->row(
                "SELECT s.sess_id, s.course_id, s.sess_enrollee, s.sess_startdate, s.sess_starttime, c.course_title, c.course_max
                 FROM fsl_course_sessions s
                 INNER JOIN fsl_courses c ON s.course_id = c.course_id
                 WHERE s.sess_id = ? AND s.course_id = ? AND c.course_type = 2 AND c.course_status = 1 AND s.sess_status = 1",
                [$sess_id, $course_id]
            );
            if (!$sess) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到該顧問時段或已停止開放']);
                exit();
            }

            // 檢查該會員是否已預約過同一時段
            $dup = DB->single(
                "SELECT enr_id FROM fsl_course_enrolls WHERE mb_id = ? AND course_id = ? AND sess_id = ? AND enr_status != 0",
                [$mb_id, $course_id, $sess_id]
            );
            if ($dup) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您已經預約過此時段囉，請勿重複預約！']);
                exit();
            }

            // =====================================================================
            // 分支 A：使用 VIP 免費輔導額度扣除（立即寫入 fsl_course_enrolls 完成預約）
            // =====================================================================
            if ($use_free_quota === 1) {
                DB->beginTransaction();
                try {
                    // 鎖定會員額度與時段名額，防止併發超扣
                    $curr_quota = (int)DB->single("SELECT mb_free_consult_quota FROM fsl_members WHERE mb_id = ? FOR UPDATE", [$mb_id]);
                    if ($curr_quota <= 0) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的免費一對一輔導額度已用畢，請改選「單次付費加購預約」！']);
                        exit();
                    }

                    $curr_enrollee = (int)DB->single("SELECT sess_enrollee FROM fsl_course_sessions WHERE sess_id = ? FOR UPDATE", [$sess_id]);
                    if ($curr_enrollee >= (int)$sess['course_max']) {
                        DB->rollBack();
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，該時段剛剛已被其他會員預約額滿，請選擇其他時段！']);
                        exit();
                    }

                    // 1) 扣除 1 次免費額度
                    DB->query("UPDATE fsl_members SET mb_free_consult_quota = mb_free_consult_quota - 1 WHERE mb_id = ? AND mb_free_consult_quota > 0", [$mb_id]);

                    // 2) 佔用該時段名額 +1
                    DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [$sess_id]);

                    // 3) 寫入 fsl_course_enrolls（enr_pay_status=2 免費折抵完成, enr_quota_type=2 免費額度扣除）
                    DB->query(
                        "INSERT INTO fsl_course_enrolls (mb_id, course_id, sess_id, ord_id, enr_quota_type, enr_pay_status, enr_status, enr_note, enr_topic)
                         VALUES (?, ?, ?, NULL, 2, 2, 1, '使用 VIP 免費輔導額度預約', ?)",
                        [$mb_id, $course_id, $sess_id, $topic_note]
                    );

                    DB->commit();

                    echo json_encode([
                        'success' => 1,
                        'code'    => '[@-successcode-@]',
                        'mode'    => 'free_booked',
                        'message' => "預約成功！已為您扣除 1 次免費輔導額度並鎖定「{$sess['course_title']}」時段。"
                    ]);
                    exit();
                } catch (Exception $e) {
                    DB->rollBack();
                    throw $e;
                }
            }

            // =====================================================================
            // 分支 B：單次付費購買（加入購物車 fsl_cart_items 並跳轉 5sl_myCart.php 結帳）
            // =====================================================================
            if ((int)$sess['sess_enrollee'] >= (int)$sess['course_max']) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '很抱歉，該時段已額滿，請選擇其他空檔時段！']);
                exit();
            }

            $exist_cart = DB->row(
                "SELECT cart_id FROM fsl_cart_items WHERE mb_id = ? AND cart_item_type = 1 AND course_id = ? AND sess_id = ?",
                [$mb_id, $course_id, $sess_id]
            );
            if (!$exist_cart) {
                DB->query(
                    "INSERT INTO fsl_cart_items (mb_id, cart_item_type, course_id, sess_id, merch_id, cart_qty) VALUES (?, 1, ?, ?, NULL, 1)",
                    [$mb_id, $course_id, $sess_id]
                );
            }

            echo json_encode([
                'success' => 1,
                'code'    => '[@-successcode-@]',
                'mode'    => 'paid_cart',
                'message' => '已將一對一顧問預約加入購物車，正在為您導向結帳頁面...'
            ]);
            exit();
            break;
        // =========================================================================
        // 動作 act_access_resource ：驗證素材存取權限 + 記錄使用次數/計次扣減
        // =========================================================================
        case "act_access_resource":
            $res_id   = (int)($_POST['res_id'] ?? 0);
            $use_mode = trim((string)($_POST['use_mode'] ?? 'preview')); // preview | download

            if ($res_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的素材資源編號']);
                exit();
            }

            $resRow = DB->row("SELECT * FROM fsl_resources WHERE res_id = ? AND res_status = 1", [$res_id]);
            if (!$resRow) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '找不到該素材資源或目前已下架']);
                exit();
            }

            // 1. 檢核預覽/下載開關權限
            if ($use_mode === 'preview' && (int)$resRow['res_can_preview'] !== 1) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此素材未開放線上預覽']);
                exit();
            }
            if ($use_mode === 'download' && (int)$resRow['res_can_download'] !== 1) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此素材僅限線上瀏覽，未開放檔案下載']);
                exit();
            }

            // 2. 查詢會員是否已有授權紀錄 (fsl_resource_access)
            $accRow = DB->row("SELECT * FROM fsl_resource_access WHERE mb_id = ? AND res_id = ?", [$mb_id, $res_id]);

            // 3. 若尚無授權紀錄，依據 res_auth_rule 檢核是否符合自動免費開通資格
            if (!$accRow) {
                $auth_rule   = (int)$resRow['res_auth_rule'];
                $auto_unlock = false;

                // 優先檢查：是否在指定允許會員 ID 清單內 (res_allow_mbids)
                $allow_ids = array_filter(array_map('intval', explode(',', (string)($resRow['res_allow_mbids'] ?? ''))));
                if (!empty($allow_ids) && in_array($mb_id, $allow_ids, true)) {
                    $auto_unlock = true;
                }

                if (!$auto_unlock) {
                    if ($auth_rule === 0) {
                        $auto_unlock = true; // 全站會員免費公開
                    } elseif ($auth_rule === 2 && (int)$resRow['course_id'] > 0) {
                        // 需已報名關聯課程且已付款 (enr_pay_status IN (1, 2))
                        $enrolled = DB->single(
                            "SELECT enr_id FROM fsl_course_enrolls WHERE mb_id = ? AND course_id = ? AND enr_pay_status IN (1, 2) AND enr_status != 0 LIMIT 1",
                            [$mb_id, (int)$resRow['course_id']]
                        );
                        if ($enrolled) $auto_unlock = true;
                    } elseif ($auth_rule === 3) {
                        // 依會員等級門檻
                        if ($mb_lvl >= (int)$resRow['res_min_level']) {
                            $auto_unlock = true;
                        }
                    }
                }

                if (!$auto_unlock) {
                    echo json_encode([
                        'success'     => 0,
                        'need_unlock' => 1,
                        'code'        => '[@-errorcode-@]',
                        'message'     => '您尚未取得此專屬素材的存取權限，請確認符合等級/修課條件，或使用點數兌換解鎖！'
                    ]);
                    exit();
                }

                // 自動建立授權子表紀錄
                $usage_mode = (int)$resRow['res_usage_mode'];
                $max_cnt    = ($usage_mode === 2) ? (int)$resRow['res_usage_limit'] : 0;
                $exp_at     = ($usage_mode === 3 && (int)$resRow['res_valid_days'] > 0)
                    ? date('Y-m-d H:i:s', strtotime('+' . (int)$resRow['res_valid_days'] . ' days'))
                    : null;

                DB->query(
                    "INSERT INTO fsl_resource_access (res_id, mb_id, racc_grant_type, racc_used_count, racc_max_count, racc_expire_at, racc_status)
                     VALUES (?, ?, 1, 0, ?, ?, 1)",
                    [$res_id, $mb_id, $max_cnt, $exp_at]
                );
                $accRow = DB->row("SELECT * FROM fsl_resource_access WHERE mb_id = ? AND res_id = ?", [$mb_id, $res_id]);
            }

            // 4. 檢核授權狀態、計日效期與計次上限
            if ((int)$accRow['racc_status'] !== 1) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您的素材授權次數已用盡或已過期失效']);
                exit();
            }
            if (!empty($accRow['racc_expire_at']) && strtotime($accRow['racc_expire_at']) < time()) {
                DB->query("UPDATE fsl_resource_access SET racc_status = 3 WHERE racc_id = ?", [(int)$accRow['racc_id']]);
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此素材的計日觀看/下載效期已屆滿']);
                exit();
            }
            $max_allowed = (int)$accRow['racc_max_count'];
            $used_now    = (int)$accRow['racc_used_count'];
            if ($max_allowed > 0 && $used_now >= $max_allowed) {
                DB->query("UPDATE fsl_resource_access SET racc_status = 2 WHERE racc_id = ?", [(int)$accRow['racc_id']]);
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此素材的計次額度已全數使用完畢']);
                exit();
            }

            // 5. 更新會員已使用次數與全站總使用次數 (res_count + 1)
            $next_used   = $used_now + 1;
            $next_status = ($max_allowed > 0 && $next_used >= $max_allowed) ? 2 : 1;

            DB->query(
                "UPDATE fsl_resource_access SET racc_used_count = ?, racc_last_used = NOW(), racc_status = ? WHERE racc_id = ?",
                [$next_used, $next_status, (int)$accRow['racc_id']]
            );
            DB->query("UPDATE fsl_resources SET res_count = res_count + 1 WHERE res_id = ?", [$res_id]);

            $remain_str = ($max_allowed > 0) ? max(0, $max_allowed - $next_used) . ' 次' : '不限次數';
            if ($use_mode === 'download') {
                _fn_write_op_log(5, 501, [$resRow['res_title'], $resRow['res_group_title'] ?: '限定內容專區']);
            } else {
                _fn_write_op_log(5, 502, [$resRow['res_title'], $resRow['res_group_title'] ?: '限定內容專區']);
            }
            echo json_encode([
                'success'       => 1,
                'code'          => '[@-successcode-@]',
                'res_id'        => $res_id,
                'res_type'      => (int)$resRow['res_type'],
                'res_title'     => $resRow['res_title'],
                'res_body'      => $resRow['res_body'] ?? '',
                'res_media_url' => $resRow['res_media_url'] ?? '',
                'res_file_ext'  => $resRow['res_file_ext'] ?? '',
                'can_download'  => (int)$resRow['res_can_download'],
                'remain_str'    => $remain_str,
                'racc_rated'    => (int)$accRow['racc_rated'],
                'res_ratetop'   => (int)$resRow['res_ratetop'],
                'res_count'     => (int)$resRow['res_count'] + 1
            ]);
            exit();
            break;
        // =========================================================================
        // 動作 act_redeem_resource ：使用 PTS 點數一鍵兌換解鎖素材 (寫入 fsl_points)
        // =========================================================================
        case "act_redeem_resource":
            $res_id = (int)($_POST['res_id'] ?? 0);
            if ($res_id <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的素材編號']);
                exit();
            }

            $resRow = DB->row("SELECT * FROM fsl_resources WHERE res_id = ? AND res_status = 1", [$res_id]);
            if (!$resRow || (int)$resRow['res_cost_pts'] <= 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此素材不支援點數兌換或已下架']);
                exit();
            }

            $cost_pts = (int)$resRow['res_cost_pts'];

            DB->beginTransaction();
            try {
                // 檢查是否已擁有有效授權
                $existAcc = DB->row("SELECT racc_id, racc_status FROM fsl_resource_access WHERE mb_id = ? AND res_id = ? FOR UPDATE", [$mb_id, $res_id]);
                if ($existAcc && (int)$existAcc['racc_status'] === 1) {
                    DB->rollBack();
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您已經擁有此素材的有效使用權限，可直接開啟！']);
                    exit();
                }

                // 鎖定會員點數餘額防超扣
                $curr_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ? FOR UPDATE", [$mb_id]);
                if ($curr_pts < $cost_pts) {
                    DB->rollBack();
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => "您的紅利點數不足（需 {$cost_pts} PTS，目前餘額 {$curr_pts} PTS）"]);
                    exit();
                }

                // 1. 扣除會員點數
                DB->query("UPDATE fsl_members SET mb_points = mb_points - ? WHERE mb_id = ? AND mb_points >= ?", [$cost_pts, $mb_id, $cost_pts]);
                $new_pts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                $_SESSION['mbPoints'] = $new_pts;

                // 2. 寫入或重設 fsl_resource_access 授權紀錄
                $usage_mode = (int)$resRow['res_usage_mode'];
                $max_cnt    = ($usage_mode === 2) ? (int)$resRow['res_usage_limit'] : 0;
                $exp_at     = ($usage_mode === 3 && (int)$resRow['res_valid_days'] > 0)
                    ? date('Y-m-d H:i:s', strtotime('+' . (int)$resRow['res_valid_days'] . ' days'))
                    : null;

                if ($existAcc) {
                    DB->query(
                        "UPDATE fsl_resource_access SET racc_grant_type = 2, racc_pts_spent = racc_pts_spent + ?, racc_used_count = 0, racc_max_count = ?, racc_expire_at = ?, racc_status = 1 WHERE racc_id = ?",
                        [$cost_pts, $max_cnt, $exp_at, (int)$existAcc['racc_id']]
                    );
                    $racc_id = (int)$existAcc['racc_id'];
                } else {
                    DB->query(
                        "INSERT INTO fsl_resource_access (res_id, mb_id, racc_grant_type, racc_pts_spent, racc_used_count, racc_max_count, racc_expire_at, racc_status)
                         VALUES (?, ?, 2, ?, 0, ?, ?, 1)",
                        [$res_id, $mb_id, $cost_pts, $max_cnt, $exp_at]
                    );
                    $racc_id = (int)DB->single("SELECT racc_id FROM fsl_resource_access WHERE mb_id = ? AND res_id = ?", [$mb_id, $res_id]);
                }

                // 3. 寫入 fsl_points 紅利明細子表
                $memo = '兌換限定素材：' . $resRow['res_title'];
                DB->query(
                    "INSERT INTO fsl_points (mb_id, pt_income, pt_type, pt_for, pt_forid, pt_trade, pt_redeem, pt_freepoints, pt_available, pt_memo, pt_status)
                     VALUES (?, 0, 3, 6, ?, ?, 0, 0, ?, ?, 1)",
                    [$mb_id, $racc_id, -$cost_pts, $new_pts, $memo]
                );

                DB->commit();

                echo json_encode([
                    'success' => 1,
                    'code'    => '[@-successcode-@]',
                    'message' => "已成功扣除 {$cost_pts} PTS 解鎖「{$resRow['res_title']}」！",
                    'new_pts' => $new_pts
                ]);
                exit();
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }
            break;
        // =========================================================================
        // 動作 act_rate_resource ：素材好評/負評評價 (更新 res_ratetop / res_ratebottom)
        // =========================================================================
        case "act_rate_resource":
            $res_id = (int)($_POST['res_id'] ?? 0);
            $vote   = (int)($_POST['vote'] ?? 0); // 1=好評(讚), -1=負評(踩)

            if ($res_id <= 0 || !in_array($vote, [1, -1], true)) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '無效的評價參數']);
                exit();
            }

            $accRow = DB->row("SELECT racc_id, racc_rated FROM fsl_resource_access WHERE mb_id = ? AND res_id = ?", [$mb_id, $res_id]);
            if (!$accRow) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請先開啟或兌換此素材後再進行評價']);
                exit();
            }

            $old_vote = (int)$accRow['racc_rated'];
            if ($old_vote === $vote) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您已經送出過相同評價囉！']);
                exit();
            }

            DB->beginTransaction();
            try {
                // 若先前投過相反票，先扣回舊票數
                if ($old_vote === 1) {
                    DB->query("UPDATE fsl_resources SET res_ratetop = GREATEST(0, res_ratetop - 1) WHERE res_id = ?", [$res_id]);
                } elseif ($old_vote === -1) {
                    DB->query("UPDATE fsl_resources SET res_ratebottom = GREATEST(0, res_ratebottom - 1) WHERE res_id = ?", [$res_id]);
                }

                // 加上新票數
                if ($vote === 1) {
                    DB->query("UPDATE fsl_resources SET res_ratetop = res_ratetop + 1 WHERE res_id = ?", [$res_id]);
                } else {
                    DB->query("UPDATE fsl_resources SET res_ratebottom = res_ratebottom + 1 WHERE res_id = ?", [$res_id]);
                }

                DB->query("UPDATE fsl_resource_access SET racc_rated = ? WHERE racc_id = ?", [$vote, (int)$accRow['racc_id']]);
                DB->commit();

                $stats = DB->row("SELECT res_ratetop, res_ratebottom FROM fsl_resources WHERE res_id = ?", [$res_id]);
                echo json_encode([
                    'success'        => 1,
                    'code'           => '[@-successcode-@]',
                    'message'        => '感謝您的寶貴評價！',
                    'res_ratetop'    => (int)$stats['res_ratetop'],
                    'res_ratebottom' => (int)$stats['res_ratebottom']
                ]);
                exit();
            } catch (Exception $e) {
                DB->rollBack();
                throw $e;
            }
            break;
        // =========================================================================
        // 動作 act_save_default_invoice ：儲存會員預設電子發票載具與統編設定
        // =========================================================================
        case "act_save_default_invoice":
            $inv_type      = (int)($_POST['inv_type'] ?? 1);       // 1=二聯式個人, 2=三聯式公司
            $carrier_type  = (int)($_POST['carrier_type'] ?? 0);   // 0=會員載具, 1=手機條碼, 2=自然人憑證
            $carrier_code  = strtoupper(trim((string)($_POST['carrier_code'] ?? '')));
            $tax_id        = trim((string)($_POST['tax_id'] ?? ''));
            $company_title = trim((string)($_POST['company_title'] ?? ''));

            if ($inv_type === 1) {
                if ($carrier_type === 1 && !preg_match('/^\/[0-9A-Z.\-+]{7}$/', $carrier_code)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '手機條碼載具格式不符（應為 / 開頭加上 7 碼英數字或符號，如 /AB12345）']);
                    exit();
                }
                if ($carrier_type === 2 && !preg_match('/^[A-Z]{2}[0-9]{14}$/', $carrier_code)) {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '自然人憑證條碼格式不符（應為 2 碼大寫英文 + 14 碼數字）']);
                    exit();
                }
                if ($carrier_type === 0) $carrier_code = '';
                $tax_id = '';
                $company_title = '';
            } else {
                if (!preg_match('/^\d{8}$/', $tax_id) || $company_title === '') {
                    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '開立三聯式公司發票請完整填寫 8 碼統一編號與公司抬頭！']);
                    exit();
                }
                $carrier_type = 0;
                $carrier_code = '';
            }

            DB->query(
                "UPDATE fsl_members SET mb_inv_type = ?, mb_carrier_type = ?, mb_carrier_code = ?, mb_tax_id = ?, mb_company_title = ? WHERE mb_id = ?",
                [$inv_type, $carrier_type, ($carrier_code ?: null), ($tax_id ?: null), ($company_title ?: null), $mb_id]
            );

            echo json_encode([
                'success' => 1,
                'code'    => '[@-successcode-@]',
                'message' => '預設電子發票載具與抬頭設定已成功儲存！下次結帳時將自動為您帶入。'
            ]);
            exit();
            break;

        // =========================================================================
        // 動作 act_chat_send ：會員發送雙向即時訊息 + 觸發自動應答機器人 (fsl_messages + fsl_robot)
        // =========================================================================
        case "act_chat_send":
            $parent_id = (int)($_POST['parent_id'] ?? 0);
            $content   = trim((string)($_POST['content'] ?? ''));

            if ($content === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請輸入訊息內容！']);
                exit();
            }

            $nowStr = date('Y-m-d H:i:s');

            // 1. 取得或建立會員專屬對話主串 (parent_id = 0, sender_type = 1, sender_id = $mb_id)
            if ($parent_id <= 0) {
                $parent_id = (int)DB->single(
                    "SELECT msg_id FROM fsl_messages WHERE parent_id = 0 AND sender_type = 1 AND sender_id = ? AND msg_status = 1 ORDER BY msg_id DESC LIMIT 1",
                    [$mb_id]
                );
            }

            if ($parent_id <= 0) {
                $shortTitle = mb_strimwidth($content, 0, 40, '...', 'UTF-8');
                DB->query(
                    "INSERT INTO fsl_messages (parent_id, msg_created, msg_category, sender_type, sender_id, target_mode, msg_title, msg_content, msg_reply_status, msg_last_reply_at, msg_status)
                     VALUES (0, ?, 1, 1, ?, 1, ?, ?, 0, ?, 1)",
                    [$nowStr, $mb_id, "線上諮詢：{$shortTitle}", $content, $nowStr]
                );
                $parent_id = (int)DB->lastInsertId();
            } else {
                DB->query(
                    "INSERT INTO fsl_messages (parent_id, msg_created, msg_category, sender_type, sender_id, target_mode, msg_title, msg_content, msg_reply_status, msg_status)
                     VALUES (?, ?, 1, 1, ?, 1, '會員追問回覆', ?, 0, 1)",
                    [$parent_id, $nowStr, $mb_id, $content]
                );
                DB->query(
                    "UPDATE fsl_messages SET msg_reply_status = 0, msg_last_reply_at = ? WHERE msg_id = ?",
                    [$nowStr, $parent_id]
                );
            }

            // 2. 比對自動應答知識庫 (fsl_robot)
            $botReplyText = '';
            $matchedRobId = 0;
            try {
                $robRows = DB->query("SELECT * FROM fsl_robot WHERE rob_status = 1 ORDER BY rob_id ASC") ?: [];
                $lowerMsg = mb_strtolower($content, 'UTF-8');
                foreach ($robRows as $rb) {
                    $kwRaw = (string)($rb['rob_keywords'] ?? $rb['rob_keyword'] ?? '');
                    $ansRaw = (string)($rb['rob_answer'] ?? $rb['rob_reply'] ?? $rb['rob_content'] ?? '');
                    if ($kwRaw === '' || $ansRaw === '') continue;

                    $kws = array_filter(array_map('trim', explode(',', $kwRaw)));
                    foreach ($kws as $kw) {
                        if ($kw !== '' && mb_stripos($lowerMsg, mb_strtolower($kw, 'UTF-8')) !== false) {
                            $botReplyText = $ansRaw;
                            $matchedRobId = (int)$rb['rob_id'];
                            break 2;
                        }
                    }
                }
            } catch (Throwable $e) {
            }

            // 3. 若命中自動應答，立即寫入機器人回覆 (sender_type = 3, sender_id = $matchedRobId, target_mode = 2)
            if ($botReplyText !== '' && $matchedRobId > 0) {
                $botTime = date('Y-m-d H:i:s');
                $targetJson = json_encode([(int)$mb_id]);
                DB->query(
                    "INSERT INTO fsl_messages (parent_id, msg_created, msg_category, sender_type, sender_id, target_mode, target_mb_ids, msg_title, msg_content, msg_reply_status, msg_status)
                     VALUES (?, ?, 1, 3, ?, 2, ?, '智能助理自動回覆', ?, 2, 1)",
                    [$parent_id, $botTime, $matchedRobId, $targetJson, $botReplyText]
                );
                $botMsgId = (int)DB->lastInsertId();
                // 會員當下已在對話框看到，自動寫入已讀
                if ($botMsgId > 0) {
                    try {
                        DB->query("INSERT IGNORE INTO fsl_message_reads (msg_id, mb_id, is_read) VALUES (?, ?, 1)", [$botMsgId, $mb_id]);
                    } catch (Throwable $e) {
                    }
                }
                // 更新主串狀態為 2-機器人已自動回覆(待覆核)
                DB->query("UPDATE fsl_messages SET msg_reply_status = 2, msg_last_reply_at = ? WHERE msg_id = ?", [$botTime, $parent_id]);
                try {
                    DB->query("UPDATE fsl_robot SET rob_hit_count = rob_hit_count + 1 WHERE rob_id = ?", [$matchedRobId]);
                } catch (Throwable $e) {
                }
            }

            echo json_encode([
                'success'     => 1,
                'code'        => '[@-successcode-@]',
                'parent_id'   => $parent_id,
                'user_time'   => date('m/d H:i', strtotime($nowStr)),
                'bot_replied' => ($botReplyText !== '') ? 1 : 0,
                'bot_text'    => $botReplyText,
                'bot_time'    => date('m/d H:i')
            ]);
            exit();
            break;

        // =========================================================================
        // 動作 act_chat_mark_read ：會員開啟對話框時將客服/機器人回覆標記為已讀 (fsl_message_reads)
        // =========================================================================
        case "act_chat_mark_read":
            try {
                $unreadIds = DB->query(
                    "SELECT m.msg_id
                     FROM fsl_messages m
                     LEFT JOIN fsl_message_reads rd ON m.msg_id = rd.msg_id AND rd.mb_id = ?
                     WHERE m.msg_status = 1 AND m.sender_type IN (2, 3) AND rd.msg_id IS NULL
                       AND (
                         (m.target_mode IN (2, 3) AND JSON_CONTAINS(m.target_mb_ids, CAST(? AS JSON)))
                         OR m.parent_id IN (SELECT p.msg_id FROM fsl_messages p WHERE p.parent_id = 0 AND p.sender_type = 1 AND p.sender_id = ?)
                       )",
                    [$mb_id, (string)$mb_id, $mb_id]
                ) ?: [];
                foreach ($unreadIds as $u) {
                    DB->query("INSERT IGNORE INTO fsl_message_reads (msg_id, mb_id, is_read) VALUES (?, ?, 1)", [(int)$u['msg_id'], $mb_id]);
                }
            } catch (Throwable $e) {
            }
            echo json_encode(['success' => 1]);
            exit();
            break;


        // =========================================================================
        // 動作 act_consult_apply ：會員申請一對一顧問諮詢開放時段 (fsl_schedules sch_source=3 + fsl_consult_bookings)
        // =========================================================================
        case "act_consult_apply":
            $sch_id = (int)($_POST['sch_id'] ?? 0);
            $topic  = trim((string)($_POST['bkg_topic'] ?? ''));
            $note   = trim((string)($_POST['bkg_note'] ?? ''));

            if ($sch_id <= 0 || $topic === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請選擇諮詢時段並填寫您想諮詢的主題！']);
                exit();
            }

            // 1. 檢查開放時段是否存在且尚未確認人選
            $slot = DB->row("SELECT * FROM fsl_schedules WHERE sch_id = ? AND sch_source = 3 AND sch_exec_status = 0", [$sch_id]);
            if (!$slot) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此時段不存在或已關閉預約！']);
                exit();
            }
            $confirmedCnt = (int)DB->single("SELECT COUNT(*) FROM fsl_consult_bookings WHERE sch_id = ? AND bkg_status = 1", [$sch_id]);
            if ($confirmedCnt > 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '此時段剛剛已由顧問確認人選，請改選其他開放時段！']);
                exit();
            }

            // 2. 檢核 fsl_eligibility_rules (erule_target_type = 4) 資格條件
            $rules = DB->query(
                "SELECT * FROM fsl_eligibility_rules WHERE erule_target_type = 4 AND erule_target_id = ? AND erule_status = 1 ORDER BY erule_sort ASC",
                [$sch_id]
            ) ?: [];

            if (!empty($rules)) {
                $mbRow = DB->row("SELECT * FROM fsl_members WHERE mb_id = ?", [$mb_id]);
                $spent = null;
                foreach ($rules as $rl) {
                    $rType = trim((string)$rl['erule_type']);
                    $rOp   = strtoupper(trim((string)$rl['erule_operator']));
                    $rVal  = trim((string)$rl['erule_val']);
                    $rFail = $rl['erule_fail_msg'] ?: '您目前尚未符合此時段的預約資格條件';
                    $pass  = true;

                    if ($rType === 'mb_level') {
                        $list = array_map('trim', explode(',', $rVal));
                        $pass = ($rOp === 'IN') ? in_array((string)($mbRow['mb_level'] ?? 1), $list, true) : ((string)($mbRow['mb_level'] ?? 1) === $rVal);
                    } elseif ($rType === 'total_spent') {
                        if ($spent === null) {
                            $spent = (float)DB->single("SELECT COALESCE(SUM(ord_total), 0) FROM fsl_orders WHERE mb_id = ? AND ord_status IN (2,3,4)", [$mb_id]);
                        }
                        $pass = ($spent >= (float)$rVal);
                    } elseif ($rType === 'gender') {
                        $pass = ((string)($mbRow['mb_gender'] ?? '') === $rVal);
                    } elseif ($rType === 'city') {
                        $list = array_map('trim', explode(',', $rVal));
                        $pass = in_array((string)($mbRow['mb_city'] ?? ''), $list, true);
                    }

                    if (!$pass) {
                        echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => $rFail]);
                        exit();
                    }
                }
            }

            // 3. 檢查是否重複申請同一時段
            $dup = (int)DB->single("SELECT COUNT(*) FROM fsl_consult_bookings WHERE sch_id = ? AND mb_id = ? AND bkg_status IN (0,1)", [$sch_id, $mb_id]);
            if ($dup > 0) {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '您已提出過此時段的預約申請，請靜候顧問審核通知！']);
                exit();
            }

            $hostAdId = (int)($slot['sch_target_ids'] ?? 0);
            $bkgNo    = 'BKG-' . date('Ymd') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);

            DB->query(
                "INSERT INTO fsl_consult_bookings (bkg_no, sch_id, mb_id, host_ad_id, bkg_topic, bkg_note, bkg_status)
                 VALUES (?, ?, ?, ?, ?, ?, 0)",
                [$bkgNo, $sch_id, $mb_id, ($hostAdId > 0 ? $hostAdId : null), $topic, ($note !== '' ? $note : null)]
            );

            // 4. 通知負責管理人 (紫韻品牌 Email) + 會員申請受理通知 + 操作紀錄
            if (!function_exists('_fn_email_sending')) {
                require_once dirname(__DIR__) . '/5sladmin/includeFiles/email.inc.php';
            }
            if (!function_exists('_fn_send_member_noti')) {
                require_once dirname(__DIR__) . '/5sladmin/includeFiles/common.lib.php';
            }

            $slotStr = date('Y-m-d H:i', strtotime($slot['sch_start_at']));
            $mTitle  = $_SESSION['mbTitle'] ?? "會員 #{$mb_id}";

            // (A) 寄發通知信給負責顧問 / 管理人 (fsl_administrator)
            if ($hostAdId > 0) {
                $adm = DB->row("SELECT ad_name, ad_email FROM fsl_administrator WHERE ad_id = ?", [$hostAdId]);
                if ($adm && !empty($adm['ad_email']) && filter_var(trim($adm['ad_email']), FILTER_VALIDATE_EMAIL)) {
                    $safeAdmName = htmlspecialchars((string)($adm['ad_name'] ?: '顧問'), ENT_QUOTES, 'UTF-8');
                    $safeMTitle  = htmlspecialchars((string)$mTitle, ENT_QUOTES, 'UTF-8');
                    $safeBkgNo   = htmlspecialchars($bkgNo, ENT_QUOTES, 'UTF-8');
                    $safeSlot    = htmlspecialchars($slotStr, ENT_QUOTES, 'UTF-8');
                    $safeTopic   = htmlspecialchars($topic, ENT_QUOTES, 'UTF-8');
                    $safeNote    = $note !== '' ? nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) : '（無額外備註）';

                    $admSubject = "【一對一諮詢新預約申請】{$mTitle} 申請預約 {$slotStr}";
                    $admRawBody = <<<HTML
                        <p style="margin:0 0 14px 0;">您好 <strong>{$safeAdmName}</strong>：</p>
                        <p style="margin:0 0 16px 0;">會員 <strong>{$safeMTitle}</strong> 剛剛提出了一對一顧問諮詢預約申請，請登入後台進行審核與時段確認：</p>
                        <div style="background-color:#fff2fd; border:1px solid #d6bcfa; border-radius:8px; padding:16px 20px; margin:16px 0; font-size:14px; line-height:1.8;">
                            <div><strong style="color:#5d079e;">預約單號：</strong>{$safeBkgNo}</div>
                            <div><strong style="color:#5d079e;">申請會員：</strong>{$safeMTitle}</div>
                            <div><strong style="color:#5d079e;">預約時段：</strong>{$safeSlot}</div>
                            <div><strong style="color:#5d079e;">諮詢主題：</strong>{$safeTopic}</div>
                            <div><strong style="color:#5d079e;">補充說明：</strong>{$safeNote}</div>
                        </div>
                        <p style="margin:0; font-size:13px; color:#6c757d;">確認通過後，系統將自動為雙方建立並推播專屬線上會議連結。</p>
                    HTML;

                    $admWrappedHtml = function_exists('_fn_email_wrap_brand_layout')
                        ? _fn_email_wrap_brand_layout($admRawBody, '一對一諮詢新預約申請通知', [
                            'cta_text' => '前往後台審核預約申請',
                            'cta_url'  => 'https://www.5seasonlife.com/5sladmin/'
                        ])
                        : $admRawBody;

                    _fn_email_sending(
                        $admSubject,
                        $admWrappedHtml,
                        [[trim($adm['ad_email']), (string)($adm['ad_name'] ?? '顧問')]],
                        [], [], [], [], [],
                        ['return_detail' => true]
                    );
                }
            }

            // (B) 同步寫入申請會員的站內通知紀錄（並依系統設定決定是否寄出受理確認信）
            if ($mb_id > 0 && function_exists('_fn_send_member_noti')) {
                _fn_send_member_noti(
                    $mb_id,
                    "【一對一諮詢預約已受理】單號 {$bkgNo}",
                    "親愛的 {{member_name}} 您好，我們已收到您的一對一顧問諮詢預約申請（單號：{$bkgNo}，預約時段：{$slotStr}，主題：{$topic}）。\n顧問審核確認後，系統將立即為您發送專屬會議室連結。",
                    [
                        'category' => 1,
                        'cta_text' => '前往會員中心查看進度',
                        'cta_url'  => 'https://5seasonlife.com'
                    ]
                );
            }

            if (function_exists('_fn_write_op_log')) {
                _fn_write_op_log(9, 901, [$bkgNo, '一對一顧問諮詢預約', "{$slotStr} - {$topic}"]);
            }

            echo json_encode([
                'success' => 1,
                'code'    => '[@-successcode-@]',
                'message' => "預約申請【{$bkgNo}】已成功送出！顧問審核確認最終歸屬後，系統將立即推播 Zoom 會議室連結給您。",
                'bkg_no'  => $bkgNo
            ]);
            exit();
            break;


        case "act_unbind_oauth":
            $provider = trim((string)($_POST['provider'] ?? ''));
            if (!in_array($provider, ['google', 'line'], true)) {
                echo json_encode(['success' => 0, 'message' => '無效的社群平台參數']);
                exit();
            }
            $m = DB->row("SELECT mb_email, mb_googlesub, mb_linesub FROM fsl_members WHERE mb_id = ?", [$mb_id]);
            $hasMail = !empty($m['mb_email']);
            $hasG    = !empty($m['mb_googlesub']);
            $hasL    = !empty($m['mb_linesub']);

            if (!$hasMail && (($provider === 'google' && !$hasL) || ($provider === 'line' && !$hasG))) {
                echo json_encode(['success' => 0, 'message' => '這是您唯一的登入方式，無法解除綁定！']);
                exit();
            }

            if ($provider === 'google') {
                DB->update('fsl_members', ['mb_googlesub' => null, 'mb_updated' => '[EXPR]NOW()'], ['mb_id' => $mb_id]);
            } else {
                DB->update('fsl_members', ['mb_linesub' => null, 'mb_line_friend' => 0, 'mb_updated' => '[EXPR]NOW()'], ['mb_id' => $mb_id]);
            }
            echo json_encode(['success' => 1, 'message' => '已成功解除綁定']);
            exit();
            break;

        // =========================================================================
        // 動作 act_contact_submit ：首頁「與我們取得聯繫」表單寫入後台服務工單 (fsl_service_tickets)
        // =========================================================================
        case "act_contact_submit":
            $username     = trim((string)($_POST['username'] ?? ''));
            $phone        = trim((string)($_POST['phone'] ?? ''));
            $email        = trim((string)($_POST['email'] ?? ''));
            $projectType  = (int)($_POST['project_type'] ?? 4);
            $projectLabel = trim((string)($_POST['project_label'] ?? '一般諮詢'));
            $message      = trim((string)($_POST['message'] ?? ''));

            if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $message === '') {
                echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '請完整填寫姓名、正確的電子信箱與需求描述！']);
                exit();
            }

            $tktNo      = 'TKT-' . date('Ymd') . '-' . str_pad(mt_rand(1, 999), 3, '0', STR_PAD_LEFT);
            $senderTag  = ($mb_id > 0) ? "已登入會員 #{$mb_id}" : "官網訪客";
            $tktSubject = "[官網聯繫｜{$projectLabel}] {$username}";
            $tktContent = "【來源身份】{$senderTag}\n"
                . "【聯絡姓名】{$username}\n"
                . "【電子信箱】{$email}\n"
                . "【聯絡電話】" . ($phone !== '' ? $phone : '未填寫') . "\n"
                . "【諮詢類別】{$projectLabel}\n"
                . "------------------------------\n"
                . $message;

            // 1. 寫入後台「服務工單中心」資料表 (fsl_service_tickets)，讓後台紅燈徽章即時收到
            $contactTktType = ($projectType === 1) ? 1 : (($projectType === 4) ? 2 : 5);
            DB->query(
                "INSERT INTO fsl_service_tickets (tkt_no, mb_id, tkt_type, tkt_priority, tkt_subject, tkt_content, tkt_status)
              VALUES (?, ?, ?, 2, ?, ?, 0)",
                [$tktNo, $mb_id, $contactTktType, $tktSubject, $tktContent]
            );

            // 2. 若為已登入會員，同步寫入前台問答紀錄與操作紀錄
            if ($mb_id > 0) {
                DB->query(
                    "INSERT INTO fsl_support_tickets (spt_ticketno, mb_id, spt_category, spt_subject, spt_status) VALUES (?, ?, ?, ?, 2)",
                    [$tktNo, $mb_id, $projectLabel, $tktSubject]
                );
                $sptId = (int)DB->single("SELECT spt_id FROM fsl_support_tickets WHERE spt_ticketno = ?", [$tktNo]);
                if ($sptId > 0) {
                    DB->query(
                        "INSERT INTO fsl_support_replies (spt_id, spr_sender, spr_senderid, spr_message) VALUES (?, 1, ?, ?)",
                        [$sptId, $mb_id, $tktContent]
                    );
                }
                if (function_exists('_fn_write_op_log')) {
                    _fn_write_op_log(9, 901, [$tktNo, $projectLabel, $tktSubject]);
                }
            }

            echo json_encode([
                'success'   => 1,
                'code'      => '[@-successcode-@]',
                'message'   => '我們已收到您的聯繫需求，專屬顧問團隊將於 1 個工作日內透過信箱或電話與您聯繫！',
                'ticket_no' => $tktNo
            ]);
            exit();
            break;





        // =========================================================================
        // 動作 act_lottery_draw_pending ：取得等待開獎紀錄 (grec_status = 4) 之獎項與轉盤格位
        // =========================================================================
        case "act_lottery_draw_pending":
            $grecId = (int)($_POST['grec_id'] ?? 0);
            $rec    = DB->row("
                SELECT gr.*, l.lot_mode, l.lot_title, l.lot_subtitle
                FROM fsl_gift_records gr
                INNER JOIN fsl_lotteries l ON gr.grec_source_id = l.lot_id
                WHERE gr.grec_id = ? AND gr.mb_id = ? AND gr.grec_status = 4
            ", [$grecId, $mb_id]);

            if (!$rec) {
                echo json_encode(['success' => 0, 'message' => '找不到待開獎紀錄或已開獎完畢！']);
                exit();
            }

            $lotId   = (int)$rec['grec_source_id'];
            $lotMode = (int)$rec['lot_mode'];
            $items   = DB->query("
                SELECT li.*, g.gift_title, g.gift_pts, g.gift_discount_usd
                FROM fsl_lottery_items li
                LEFT JOIN fsl_gifts g ON li.gift_id = g.gift_id
                WHERE li.lot_id = ? AND (li.loti_quota = -1 OR li.loti_quota > li.loti_won_count)
                ORDER BY li.loti_slot_order ASC
            ", [$lotId]) ?: [];

            $won = null;
            if (!empty($rec['gift_id'])) {
                foreach ($items as $it) {
                    if ((int)$it['gift_id'] === (int)$rec['gift_id']) {
                        $won = $it;
                        break;
                    }
                }
            }
            if (!$won && !empty($items)) {
                $won = _fn_lottery_weighted_pick($items);
            }

            $won['disp_val']  = ((int)($won['gift_pts'] ?? 0) > 0) ? (int)$won['gift_pts'] : (int)round((float)($won['gift_discount_usd'] ?? 0) * 32);
            $won['disp_unit'] = ((int)($won['gift_pts'] ?? 0) > 0) ? 'PTS' : 'TWD折抵';

            echo json_encode([
                'success'   => 1,
                'lot_mode'  => $lotMode,
                'lot_title' => $rec['lot_title'],
                'won_item'  => $won,
                'all_slots' => $items
            ], JSON_UNESCAPED_UNICODE);
            exit();
            break;

        // =========================================================================
        // 動作 act_lottery_confirm_claim ：確認領取開獎結果 -> 寫入 gift_id 並完成虛擬入帳/實體建單
        // =========================================================================
        case "act_lottery_confirm_claim":
            $grecId = (int)($_POST['grec_id'] ?? 0);
            $giftId = (int)($_POST['gift_id'] ?? 0);
            $rec    = DB->row("SELECT * FROM fsl_gift_records WHERE grec_id = ? AND mb_id = ? AND grec_status = 4", [$grecId, $mb_id]);

            if (!$rec) {
                echo json_encode(['success' => 0, 'message' => '開獎紀錄無效或已領取！']);
                exit();
            }

            $res = _fn_lottery_fulfill_gift($mb_id, $giftId, $grecId);

            // 同步更新 Session 點數與累計獎項抽出次數
            $latestPts = (int)DB->single("SELECT mb_points FROM fsl_members WHERE mb_id = ?", [$mb_id]);
            $_SESSION['mbPoints'] = $latestPts;

            if ($giftId > 0) {
                DB->query(
                    "UPDATE fsl_lottery_items SET loti_won_count = loti_won_count + 1 WHERE lot_id = ? AND gift_id = ? LIMIT 1",
                    [(int)$rec['grec_source_id'], $giftId]
                );
            }

            echo json_encode([
                'success'  => !empty($res['ok']) ? 1 : 0,
                'message'  => $res['msg'] ?? '領獎完成',
                'user_pts' => $latestPts
            ], JSON_UNESCAPED_UNICODE);
            exit();
            break;

        // =========================================================================
        // 動作 act_lottery_abandon ：會員點擊放棄獎項 -> 標記 grec_status = 8
        // =========================================================================
        case "act_lottery_abandon":
            $grecId = (int)($_POST['grec_id'] ?? 0);
            DB->query("UPDATE fsl_gift_records SET grec_status = 8 WHERE grec_id = ? AND mb_id = ? AND grec_status = 4", [$grecId, $mb_id]);
            echo json_encode(['success' => 1, 'message' => '已放棄本次獎項']);
            exit();
            break;









        /////////////////////////////////////////////////////////////////////////////////////
        default: // 無動作預設
            echo json_encode([
                'success' => 0,
                'code' => '[@-errorcode-@]',
                'message' => '無效的請求動作!'
            ]);
            exit();
            break;
    }
} catch (Exception $e) {
    echo json_encode(['success' => 0, 'code' => '[@-errorcode-@]', 'message' => '系統處理異常，請稍後再試', 'error' => $e->getMessage()]);
    exit();
}
