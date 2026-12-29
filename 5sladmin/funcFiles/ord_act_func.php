<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
require_once(ADMIN_PATH . 'includeFiles/common.lib.php');

header('Content-Type: application/json; charset=utf-8');

// 1. 驗證管理者登入 Session 與 CSRF Token
if (empty($_SESSION['SESS_AD_ID'])) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '登入已逾時，請重新登入後台系統！']);
  exit();
}

$token    = $_POST['token'] ?? '';
$formAcce = trim((string)($_POST['formAcce'] ?? ''));
$formData = (array)($_POST['arrDatA'] ?? array());
$ordID    = (int)($_POST['ordID'] ?? 0);

if (function_exists('_fn_chkToken') && !_fn_chkToken($token)) {
  echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '安全驗證失敗（Token 無效），請重新整理頁面後再試！']);
  exit();
}

switch ($formAcce) {

  // =========================================================================
  // 1. 更新收件人資訊、物流追蹤單號與訂單狀態 (func_ord_updateShipping)
  // =========================================================================
  case 'func_ord_updateShipping':
    if ($ordID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的訂單 ID！']);
      exit();
    }

    $ordRow = DB->row("SELECT ord_id, mb_id, ord_no, ord_status FROM fsl_orders WHERE ord_id = ?", array($ordID));
    if (!$ordRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到該筆訂單資料！']);
      exit();
    }

    $mbId       = (int)$ordRow['mb_id'];
    $oldStatus  = (int)$ordRow['ord_status'];
    $newStatus  = (int)($formData['ord_status'] ?? $oldStatus);
    $carrier    = trim((string)($formData['ord_shipping_carrier'] ?? ''));
    $shippingNo = trim((string)($formData['ord_shipping_no'] ?? ''));
    $adminNote  = trim((string)($formData['ord_admin_note'] ?? ''));

    $recvName  = trim((string)($formData['ord_receiver_name'] ?? ''));
    $recvPhone = trim((string)($formData['ord_receiver_phone'] ?? ''));
    $recvAddr  = trim((string)($formData['ord_receiver_addr'] ?? $formData['ord_receiver_address'] ?? ''));

    $upd = array(
      'ord_status'           => $newStatus,
      'ord_shipping_carrier' => ($carrier !== '' ? $carrier : null),
      'ord_shipping_no'      => ($shippingNo !== '' ? $shippingNo : null),
      'ord_admin_note'       => ($adminNote !== '' ? $adminNote : null),
      'ord_receiver_name'    => ($recvName !== '' ? _fn_secure_crypto($recvName, 'en') : null),
      'ord_receiver_phone'   => ($recvPhone !== '' ? _fn_secure_crypto($recvPhone, 'en') : null),
      'ord_receiver_address' => ($recvAddr !== '' ? _fn_secure_crypto($recvAddr, 'en') : null)
    );

    // 狀態首次切換為「3 - 已出貨配送中」：站內信 + 同步紫韻品牌 Email（不發 LINE 推播）
    if ($oldStatus !== 3 && $newStatus === 3) {
      $upd['ord_shipped_at'] = date('Y-m-d H:i:s');
      $trackTxt = ($shippingNo !== '') ? "（物流：{$carrier}，追蹤單號：{$shippingNo}）" : '';
      if ($mbId > 0 && function_exists('_fn_send_member_noti')) {
        _fn_send_member_noti(
          $mbId,
          "【商品出貨通知】訂單 {$ordRow['ord_no']} 已寄出！",
          "親愛的 {{member_name}} 您好，您的訂單（{$ordRow['ord_no']}）已完成打包並交寄出貨{$trackTxt}，請留意近期包裹配送動態。",
          [
            'category' => 2, // 1-system, 2-order, 3-support, 4-promo
            'cta_text' => '前往訂單中心查詢配送',
            'cta_url'  => 'https://www.5seasonlife.com/member/orders'
          ]
        );
      }
    }

    DB->update('fsl_orders', $upd, ['ord_id' => $ordID]);

    // ---------------------------------------------------------------------
    // 狀態首次切換為「4 - 已完成」：
    // 若訂單內含課程 -> 自動建立/註冊 Zoom 學員專屬連結 -> 產生會議室ID與加密連結後
    // 發送「唯一一則」整合課務/宣傳訊息的 LINE 推播 ＋ 同步電子郵件與站內訊息
    // ---------------------------------------------------------------------
    $extraToast = '';
    if ($oldStatus !== 4 && $newStatus === 4) {
      $nowStr = date('Y-m-d H:i:s');
      DB->query("UPDATE fsl_orders SET ord_paid_at = COALESCE(ord_paid_at, ?) WHERE ord_id = ?", [$nowStr, $ordID]);

      // 1. 撈取該訂單底下所有課程報名紀錄
      $enrolls = DB->query("
        SELECT e.enr_id, e.course_id, e.sess_id, e.enr_pay_status,
               c.course_title,
               s.sess_batch, s.sess_startdate, s.sess_starttime, s.sess_duration, s.sess_meetingid, s.sess_passcode
        FROM fsl_course_enrolls e
        INNER JOIN fsl_courses c ON e.course_id = c.course_id
        LEFT JOIN fsl_course_sessions s ON e.sess_id = s.sess_id
        WHERE e.ord_id = ? AND e.enr_status != 0
      ", [$ordID]) ?: [];

      $zoomCards  = [];
      $firstZoom  = '';
      if (!empty($enrolls)) {
        require_once(__DIR__ . '/../includeFiles/zoom_api.inc.php');

        foreach ($enrolls as $enr) {
          $enrId  = (int)$enr['enr_id'];
          $sessId = (int)$enr['sess_id'];

          // 確保報名付款狀態已轉為有效
          if ((int)$enr['enr_pay_status'] === 0) {
            DB->query("UPDATE fsl_course_enrolls SET enr_pay_status = 1 WHERE enr_id = ?", [$enrId]);
            if ($sessId > 0) {
              DB->query("UPDATE fsl_course_sessions SET sess_enrollee = sess_enrollee + 1 WHERE sess_id = ?", [$sessId]);
            }
          }

          // 若該梯次尚未建立 Zoom 會議室，先自動向 Zoom 建立一間雲端會議室
          $meetId   = preg_replace('/\s+/', '', (string)($enr['sess_meetingid'] ?? ''));
          $meetPass = (string)($enr['sess_passcode'] ?? '');
          if ($sessId > 0 && $meetId === '' && function_exists('_fn_zoom_create_meeting')) {
            $startIso = (!empty($enr['sess_startdate']) ? $enr['sess_startdate'] : date('Y-m-d', strtotime('+1 day')))
                      . 'T' . substr((string)($enr['sess_starttime'] ?? '19:00:00'), 0, 8);
            $zm = _fn_zoom_create_meeting([
              'topic'               => ($enr['course_title'] ?? '人生第五季課程') . ' - 第' . (int)$enr['sess_batch'] . '梯',
              'start_time'          => $startIso,
              'duration'            => max(30, (int)($enr['sess_duration'] ?? 90)),
              'enable_registration' => true
            ]);
            if (!empty($zm['ok']) && !empty($zm['meeting_id'])) {
              $meetId   = $zm['meeting_id'];
              $meetPass = $zm['password'] ?? '';
              DB->update('fsl_course_sessions', [
                'sess_meetingid' => $meetId,
                'sess_passcode'  => $meetPass,
                'sess_join_url'  => $zm['join_url'] ?? '',
                'sess_start_url' => $zm['start_url'] ?? ''
              ], ['sess_id' => $sessId]);
            }
          }

          // 註冊學員個人專屬 Zoom 加密連結（傳入 false 避免重複發信，由下方統一發送一則完整通知）
          if (function_exists('_fn_enroll_register_zoom')) {
            $regRes = _fn_enroll_register_zoom($enrId, false);
            if (!empty($regRes['ok']) && !empty($regRes['zoom_url'])) {
              if ($firstZoom === '') {
                $firstZoom = $regRes['zoom_url'];
              }
              $timeTxt = !empty($enr['sess_startdate'])
                ? ($enr['sess_startdate'] . ' ' . substr((string)($enr['sess_starttime'] ?? ''), 0, 5))
                : '依課務公告時間';
              $zoomCards[] = "📚 課程名稱：{$enr['course_title']}（第 " . max(1, (int)$enr['sess_batch']) . " 梯）\n"
                           . "🕒 上課時間：{$timeTxt}\n"
                           . "🔑 會議室 ID：{$meetId}" . ($meetPass !== '' ? "｜密碼：{$meetPass}" : "") . "\n"
                           . "🔗 個人專屬加密連結（請勿轉傳）：\n{$regRes['zoom_url']}";
            }
          }
        }
      }

      // 2. 組合統一通知內文（包含課堂加密連結 + 課務/優惠/宣傳訊息）
      $promoFooter = "✨ 【人生第五季課務與專屬禮遇】\n"
                   . "• 課前 15 分鐘即可點擊專屬連結進入 Zoom 候教室，建議提前測試耳機與鏡頭。\n"
                   . "• 完成課程簽到與課後回饋還可累積 PTS 紅利點數，兌換限定學習素材與一對一顧問諮詢優惠！";
      if ($adminNote !== '') {
        $promoFooter .= "\n📌 顧問團隊補充提醒：{$adminNote}";
      }

      if (!empty($zoomCards)) {
        $noticeTitle   = "【課程開通與 Zoom 專屬教室連結】訂單 {$ordRow['ord_no']} 已核定完成！";
        $noticeContent = "親愛的 {{member_name}} 您好，您的訂單（{$ordRow['ord_no']}）已核定完成並完成 Zoom 教室註冊！以下是您的個人專屬上課資訊：\n\n"
                       . implode("\n\n", $zoomCards)
                       . "\n\n------------------------------\n"
                       . $promoFooter;
        // 僅當成功產生會議室 ID 與加密連結時，才帶入 $linePushPayload 發送唯一一則 LINE 推播
        $linePushPayload = $noticeTitle . "\n\n" . $noticeContent;
        $ctaText         = '立即前往我的專屬課程';
        $ctaUrl          = 'https://www.5seasonlife.com/member/courses';
        $extraToast      = '（已完成 Zoom 學員註冊並發送唯一 LINE 推播、Email 與站內通知！）';
      } else {
        // 純實體／數位商品完成訂單：僅發站內信與同步 Email，不發 LINE 推播
        $noticeTitle     = "【訂單完成通知】訂單 {$ordRow['ord_no']} 已完成確認";
        $noticeContent   = "親愛的 {{member_name}} 您好，您的訂單（{$ordRow['ord_no']}）已處理完成！感謝您對人生第五季的支持與信任。"
                         . ($adminNote !== '' ? "\n補充說明：{$adminNote}" : '');
        $linePushPayload = '';
        $ctaText         = '前往訂單中心查看明細';
        $ctaUrl          = 'https://www.5seasonlife.com/member/orders';
        $extraToast      = '（已發送站內通知與同步電子郵件！）';
      }

      // -------------- 進行抽獎名額配發 ----------------------------- //
      if (function_exists('_fn_dispatch_eligible_lotteries')) {
        $grantedLots = _fn_dispatch_eligible_lotteries($mbId, "ORD_ID:{$ordID}");
        foreach ($grantedLots as $gl) {
          $noticeContent .= "\n\n🎁 【專屬禮遇驚喜】您已獲得 1 次「{$gl['lot_title']}」抽獎／刮刮卡機會，登入官網會員中心即可立即開啟！";
          if ($linePushPayload !== '') {
            $linePushPayload .= "\n\n🎁 【專屬禮遇驚喜】您已獲得 1 次「{$gl['lot_title']}」抽獎／刮刮卡機會，登入官網會員中心即可立即開啟！";
          }
        }
      }

      // 統一透過新版 _fn_send_member_noti() 發送站內通知、紫韻品牌 Email 與選填 LINE 推播
      if ($mbId > 0 && function_exists('_fn_send_member_noti')) {
        _fn_send_member_noti(
          $mbId,
          $noticeTitle,
          $noticeContent,
          [
            'category'  => 2,
            'line_text' => $linePushPayload,
            'cta_text'  => $ctaText,
            'cta_url'   => $ctaUrl
          ]
        );
      }
    }

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => '訂單狀態與配送資訊已更新！' . $extraToast
    ]);
    exit();
  break;


  // =========================================================================
  // 2. 確認收款入帳（依系統設定 inv_enable 自動決定是否同步開立電子發票）
  // =========================================================================
  case 'func_ord_issueInvoice':
  case 'func_ord_confirmPaid': // 同時相容新舊 action 名稱
    if ($ordID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的訂單 ID！']);
      exit();
    }

    $ordRow = DB->row("SELECT ord_id, mb_id, ord_no, ord_total, ord_status FROM fsl_orders WHERE ord_id = ?", array($ordID));
    if (!$ordRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到該筆訂單！']);
      exit();
    }

    $nowStr    = date('Y-m-d H:i:s');
    $invEnable = ((string)get_config_value('inv_enable', 'value', '1') === '1');

    // 1. 無論是否啟用電子發票，一律先更新訂單為「2-已付款處理中」與報名紀錄「1-已付款」
    if ((int)$ordRow['ord_status'] === 1) {
      DB->update('fsl_orders', ['ord_status' => 2], ['ord_id' => $ordID]);
      DB->query("UPDATE fsl_course_enrolls SET enr_pay_status = 1 WHERE ord_id = ? AND enr_pay_status = 0", array($ordID));
    }

    // 2. 依系統設定 inv_enable 決定是否同步開立電子發票
    if ($invEnable) {
      $invNo  = 'EF-' . mt_rand(10000000, 99999999);
      $randCd = str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);
      DB->query(
        "UPDATE fsl_invoices SET inv_status = 1, inv_paid_at = COALESCE(inv_paid_at, ?), inv_issued_at = ?, inv_no = COALESCE(inv_no, ?), inv_random_code = COALESCE(inv_random_code, ?) WHERE ord_id = ?",
        array($nowStr, $nowStr, $invNo, $randCd, $ordID)
      );
    }

    // 3. 依是否開立發票，組合對應的會員通知標題與內容
    $fmtTotal  = number_format((float)$ordRow['ord_total']);
    $notiTitle = $invEnable
      ? "【收款與電子發票開立通知】訂單 {$ordRow['ord_no']}"
      : "【收款入帳確認通知】訂單 {$ordRow['ord_no']}";
    $notiBody  = $invEnable
      ? "親愛的 {{member_name}} 您好，我們已確認收到您的訂單（{$ordRow['ord_no']}，實付 NT$ {$fmtTotal}）款項，電子發票已正式開立，歡迎至「訂單與發票中心」檢視明細。"
      : "親愛的 {{member_name}} 您好，我們已確認收到您的訂單（{$ordRow['ord_no']}，實付 NT$ {$fmtTotal}）款項，您可隨時至會員中心「我的訂購」檢視明細。";

    $extraTip = '';
    if ((int)$ordRow['mb_id'] > 0) {
      $notiRes = _fn_send_member_noti(
        (int)$ordRow['mb_id'],
        $notiTitle,
        $notiBody,
        [
          'category' => 2, // 1-system, 2-order, 3-support, 4-promo
          'cta_text' => '前往會員中心我的訂購',
          'cta_url'  => 'https://www.5seasonlife.com/member/orders'
        ]
      );
      if (!empty($notiRes['mail_sent'])) {
        $extraTip = '（已同步寄出 Email 通知信）';
      }
    }

    $doneMsg = $invEnable
      ? "已確認收款入帳、開立電子發票並通知會員！{$extraTip}"
      : "已確認收款入帳並通知會員（目前系統未啟用電子發票）！{$extraTip}";

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => $doneMsg
    ]);
    exit();
  break;

  // =========================================================================
  // 3. 執行電子發票作廢 / 折讓 (func_ord_voidInvoice)
  // =========================================================================
  case 'func_ord_voidInvoice':
    if ($ordID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的訂單 ID！']);
      exit();
    }

    $nowStr = date('Y-m-d H:i:s');
    DB->update('fsl_invoices', ['inv_status' => 2, 'inv_voided_at' => $nowStr], ['ord_id' => $ordID]);

    echo json_encode([
      'RTN'     => 1,
      'msgType' => 'success',
      'msgStr'  => '電子發票已執行作廢 / 折讓歸檔！'
    ]);
    exit();
    break;

  // =========================================================================
  // 4. 售後退換貨審核處理與自動退還 PTS 點數 (func_ord_refundAction)
  // =========================================================================
  case 'func_ord_refundAction':
    $refID      = (int)($_POST['refID'] ?? 0);
    $refundAct  = trim((string)($_POST['refundAct'] ?? ''));
    $adminReply = trim((string)($_POST['adminReply'] ?? ''));

    if ($ordID <= 0 || $refID <= 0) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '無效的訂單或售後申請 ID！']);
      exit();
    }

    $refRow = DB->row("
      SELECT r.*, o.mb_id, o.ord_no
      FROM fsl_refunds r
      INNER JOIN fsl_orders o ON r.ord_id = o.ord_id
      WHERE r.ref_id = ? AND r.ord_id = ?
    ", array($refID, $ordID));

    if (!$refRow) {
      echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '找不到該筆售後退換貨申請紀錄！']);
      exit();
    }

    $mbId   = (int)$refRow['mb_id'];
    $nowStr = date('Y-m-d H:i:s');

    if ($refundAct === 'approve') {
      $finalReply = ($adminReply !== '') ? $adminReply : '審核通過，請依指示辦理退貨/後續流程';
      DB->update('fsl_refunds', [
        'ref_status'      => 2,
        'ref_admin_note' => $finalReply
      ], ['ref_id' => $refID]);

      $extraTip = '';
      if ($mbId > 0) {
        $notiRes = _fn_send_member_noti(
          $mbId,
          "【售後申請審核通過】單號 {$refRow['ref_no']}",
          "親愛的 {{member_name}} 您好，您的售後申請（單號：{$refRow['ref_no']}，關聯訂單：{$refRow['ord_no']}）已審核通過。\n客服回覆：{$finalReply}",
          [
            'category' => 2, // 1-system, 2-order, 3-support, 4-promo
            'cta_text' => '前往訂單中心查看進度',
            'cta_url'  => 'https://www.5seasonlife.com/member/orders'
          ]
        );
        if (!empty($notiRes['mail_sent'])) {
          $extraTip = '（已同步寄出 Email 通知信）';
        }
      }

      echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => "已核准售後申請並通知會員！{$extraTip}"]);
      exit();

    } elseif ($refundAct === 'reject') {
      $finalReply = ($adminReply !== '') ? $adminReply : '經審核不符合退換貨條件';
      DB->update('fsl_refunds', [
        'ref_status'       => 4,
        'ref_admin_note'  => $finalReply,
        'ref_completed_at' => $nowStr
      ], ['ref_id' => $refID]);

      DB->update('fsl_orders', ['ord_status' => 4], ['ord_id' => $ordID]);

      $extraTip = '';
      if ($mbId > 0) {
        $notiRes = _fn_send_member_noti(
          $mbId,
          "【售後申請結果通知】單號 {$refRow['ref_no']}",
          "親愛的 {{member_name}} 您好，您的售後申請（單號：{$refRow['ref_no']}，關聯訂單：{$refRow['ord_no']}）未能通過審核。\n審核說明：{$finalReply}",
          [
            'category' => 2,
            'cta_text' => '前往訂單中心查看明細',
            'cta_url'  => 'https://www.5seasonlife.com/member/orders'
          ]
        );
        if (!empty($notiRes['mail_sent'])) {
          $extraTip = '（已同步寄出 Email 通知信）';
        }
      }

      echo json_encode(['RTN' => 1, 'msgType' => 'info', 'msgStr' => "已駁回售後申請並通知會員！{$extraTip}"]);
      exit();

    } elseif ($refundAct === 'complete') {
      $finalReply = ($adminReply !== '') ? $adminReply : '已完成退款作業與點數退還';
      $invEnable  = ((string)get_config_value('inv_enable', 'value', '1') === '1');

      // 1. 更新退換貨申請為 3-已完成退款/換貨
      DB->update('fsl_refunds', [
        'ref_status'       => 3,
        'ref_admin_note'  => $finalReply,
        'ref_completed_at' => $nowStr
      ], ['ref_id' => $refID]);

      // 2. 更新訂單狀態為 6-已退費/取消；若系統啟用電子發票則同步作廢發票
      DB->update('fsl_orders', ['ord_status' => 6], ['ord_id' => $ordID]);
      if ($invEnable) {
        DB->update('fsl_invoices', ['inv_status' => 2, 'inv_voided_at' => $nowStr], ['ord_id' => $ordID]);
      }

      // 3. 若有折抵 PTS 點數，自動退還並寫入 fsl_points 流水帳與校準餘額
      $ptsReturn = (int)$refRow['ref_pts_return'];
      if ($ptsReturn > 0) {
        $ptInfo    = _fn_get_pointinfo($mbId);
        $newPoints = $ptInfo['available'] + $ptsReturn;
        DB->insert('fsl_points', array(
          'pt_date'       => $nowStr,
          'mb_id'         => $mbId,
          'pt_income'     => 1,
          'pt_type'       => 5,
          'pt_for'        => 2,
          'pt_forid'      => $ordID,
          'pt_trade'      => $ptsReturn,
          'pt_redeem'     => 0,
          'pt_freepoints' => 0,
          'pt_available'  => $newPoints,
          'pt_memo'       => "訂單 {$refRow['ord_no']} 退費退還折抵點數",
          'pt_status'     => 1
        ));
        _fn_get_pointinfo($mbId, true);
      }

      $extraTip = '';
      if ($mbId > 0) {
        $fmtRefund = number_format((float)$refRow['ref_amount']);
        $ptsTip    = ($ptsReturn > 0) ? "，並已退還 {$ptsReturn} PTS 紅利點數" : '';
        $notiRes   = _fn_send_member_noti(
          $mbId,
          "【退款完成通知】單號 {$refRow['ref_no']}",
          "親愛的 {{member_name}} 您好，您的售後退款（單號：{$refRow['ref_no']}，退款金額 NT$ {$fmtRefund}{$ptsTip}）已處理完畢。\n備註說明：{$finalReply}",
          [
            'category' => 2,
            'cta_text' => '前往會員中心確認明細',
            'cta_url'  => 'https://www.5seasonlife.com/member/orders'
          ]
        );
        if (!empty($notiRes['mail_sent'])) {
          $extraTip = '（已同步寄出 Email 通知信）';
        }
      }

      $doneMsg = $invEnable
        ? "已完成退款、作廢發票並自動退還折抵 PTS 點數！{$extraTip}"
        : "已完成退款並自動退還折抵 PTS 點數！{$extraTip}";

      echo json_encode(['RTN' => 1, 'msgType' => 'success', 'msgStr' => $doneMsg]);
      exit();
    }

    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的審核動作！']);
    exit();
  break;

  default:
    echo json_encode(['RTN' => 0, 'msgType' => 'error', 'msgStr' => '未知的操作指令！']);
    exit();
    break;
}
