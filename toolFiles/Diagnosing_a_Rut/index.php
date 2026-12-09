<?php
require_once dirname(__DIR__, 2) . '/5sladmin/includeFiles/cli.init.inc.php';
// 若貴站有前台會員登入檢查或導向機制，可在此處驗證；下方 JS 亦設有 API 未登入攔截
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="<?php echo htmlspecialchars(BASE_URL); ?>">
  <title>生命卡點探照燈 | Fifth Season Life 人生第五季</title>
  <link rel="stylesheet" href="pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <style>
    body { background: #f8f7f4; color: #24221f; }
    .rut-container { max-width: 760px; }
    .opt-card { cursor: pointer; transition: all .15s ease; border: 1.5px solid #dee2e6; background: #fff; }
    .opt-card:hover { border-color: #8f8578; background: #fcfbf9; }
    .opt-card.selected { border-color: #2c2825; background: #2c2825; color: #fff; }
    .stage-pill { font-size: .82rem; padding: .35rem .8rem; border-radius: 50rem; background: #e9e6df; color: #6c665d; }
    .stage-pill.active { font-weight: 700; color: #1c1a17; box-shadow: 0 2px 6px rgba(0,0,0,.08); }
  </style>
</head>
<body>
<div class="container rut-container py-4 py-md-5">

  <!-- 頂部品牌與暫停控制 -->
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <span class="fw-bold tracking-wide">Fifth Season Life</span>
      <span class="text-muted small ms-2">課程輔具・情境探索</span>
    </div>
    <button type="button" id="btnPause" class="btn btn-sm btn-outline-secondary d-none">
      <i class="bi bi-pause-circle me-1"></i>暫停保存
    </button>
  </div>

  <!-- 五階進度列 -->
  <div id="stageProgressBar" class="d-flex flex-wrap gap-2 mb-4 d-none"></div>

  <!-- 1. 歡迎與續接頁 -->
  <div id="viewWelcome" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 text-center d-none">
    <p class="text-muted small mb-2" id="wSubtitle"></p>
    <h1 class="h2 fw-bold mb-3" id="wTitle"></h1>
    <p class="fst-italic text-secondary mb-3" id="wQuote"></p>
    <p class="text-muted mb-4" id="wIntro"></p>
    <div class="d-flex justify-content-center gap-2 flex-wrap">
      <button type="button" id="btnResume" class="btn btn-dark px-4 py-2 rounded-pill d-none">繼續上次進度</button>
      <button type="button" id="btnStartNew" class="btn btn-outline-dark px-4 py-2 rounded-pill">開始新的探索</button>
    </div>
  </div>

  <!-- 2. 階段引導頁 (Stage Intro) -->
  <div id="viewStageIntro" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 d-none">
    <span class="badge rounded-pill text-dark mb-3 align-self-start px-3 py-2" id="siBadge"></span>
    <h2 class="h4 fw-bold mb-3" id="siOpening"></h2>
    <p class="text-muted lh-lg mb-3" id="siDesc"></p>
    <p class="fw-semibold text-secondary mb-4" id="siQuote"></p>
    <div class="d-flex justify-content-between">
      <button type="button" id="btnStageBack" class="btn btn-link text-secondary text-decoration-none px-0">← 返回上一步</button>
      <button type="button" id="btnStageGo" class="btn btn-dark px-4 rounded-pill"></button>
    </div>
  </div>

  <!-- 3. 問答探索頁 (Explore) -->
  <div id="viewExplore" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 d-none">
    <div class="d-flex justify-content-between align-items-center text-muted small mb-2">
      <span id="qStageLabel"></span>
      <span id="qCodeLabel" class="font-monospace"></span>
    </div>

    <div id="qIntroBox" class="alert alert-light border small mb-3 d-none"></div>
    <div id="qContextBox" class="p-3 bg-light rounded-3 small mb-3 d-none"></div>
    <div id="qReminderBox" class="alert alert-warning py-2 px-3 small mb-3 d-none"></div>
    <div id="qNoteBox" class="text-muted small mb-2 d-none"></div>

    <h2 class="h4 fw-bold mb-2" id="qText"></h2>
    <p class="text-muted small mb-3" id="qHint"></p>

    <!-- 選項容器 -->
    <div id="qOptionsList" class="d-grid gap-2 mb-3"></div>
    <div id="qStatusTextBox" class="text-muted small mb-3 d-none"></div>

    <!-- 複選指定主要反應區塊 -->
    <div id="primarySelectBox" class="p-3 border rounded-3 bg-light mb-3 d-none">
      <div class="fw-bold small mb-1">請選擇一個作為「主要反應」（用於帶出下一階探索）：</div>
      <div id="primaryOptionsList" class="d-flex flex-wrap gap-2 mt-2"></div>
    </div>

    <div id="engineErrorBox" class="alert alert-danger py-2 small d-none"></div>

    <!-- 操作列 -->
    <div class="d-flex justify-content-between align-items-center pt-3 border-top">
      <div class="d-flex gap-2">
        <button type="button" id="btnSkip" class="btn btn-sm btn-outline-secondary d-none">這題先跳過</button>
        <button type="button" id="btnOppSkip" class="btn btn-sm btn-outline-warning text-dark d-none"></button>
      </div>
      <button type="button" id="btnNext" class="btn btn-dark px-4 rounded-pill" disabled>繼續</button>
    </div>

    <!-- 歷史路徑回推 -->
    <details class="mt-4 pt-3 border-top small">
      <summary class="text-muted" style="cursor:pointer;">查看或回推修改已回答的題目 (<span id="histCount">0</span>)</summary>
      <ol id="historyList" class="mt-2 ps-3 mb-0 d-grid gap-1"></ol>
    </details>
  </div>

  <!-- 4. 暫停頁 (Paused) -->
  <div id="viewPaused" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 text-center d-none">
    <h2 class="h4 fw-bold mb-2">進度已自動保存至您的會員帳號</h2>
    <p class="text-muted mb-4">妳隨時可以關閉頁面休息，下次登入開啟時將從目前停留的題目繼續。</p>
    <div>
      <button type="button" id="btnResumeFromPause" class="btn btn-dark px-4 rounded-pill">繼續探索</button>
    </div>
  </div>

  <!-- 5. 完成與向光小行動卡 (Complete) -->
  <div id="viewComplete" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 d-none">
    <div class="text-center mb-4">
      <span class="badge bg-dark rounded-pill px-3 py-2 mb-2">探索完成</span>
      <h2 class="h3 fw-bold">我的向光小行動卡</h2>
      <p class="text-muted small">光，一直都在妳心裡。這張卡僅整理妳本次已選的答案。</p>
    </div>
    <div id="actionCardBody" class="p-4 rounded-4 border bg-light d-grid gap-3 mb-4"></div>
    <div class="d-flex justify-content-center gap-2">
      <button type="button" id="btnReviewBack" class="btn btn-outline-dark rounded-pill px-4">回頭修改回答</button>
      <button type="button" id="btnRestartComplete" class="btn btn-dark rounded-pill px-4">開始新的探索</button>
    </div>
  </div>

</div>

<script src="pluginFiles/jquery/jquery-4.0.0.min.js"></script>
<script src="pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
<script>
const API_URL = 'toolFiles/Diagnosing_a_Rut/api_engine.php';
let state = null;
let selectedOrder = [];
let primaryOptId = null;

function callApi(payload) {
  return $.post(API_URL, payload, null, 'json').fail(() => {
    alert('伺服器連線異常，請稍後再試');
  });
}

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, s => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[s]));
}

function toggleBox(selector, text) {
  if (text && String(text).trim() !== '') {
    $(selector).text(text).removeClass('d-none');
  } else {
    $(selector).addClass('d-none').empty();
  }
}

function renderAll(res) {
  if (!res) return;

  if (res.need_login) {
    alert(res.msg || '請先登入前台會員帳號');
    if (res.login_url) window.location.href = res.login_url;
    return;
  }

  if (!res.ok) {
    alert(res.msg || '系統發生錯誤');
    return;
  }

  state = res;

  $('#viewWelcome, #viewStageIntro, #viewExplore, #viewPaused, #viewComplete').addClass('d-none');
  $('#btnPause, #stageProgressBar').addClass('d-none');

  if (['stage-intro', 'explore', 'complete'].includes(res.mode)) {
    $('#stageProgressBar').removeClass('d-none').empty();
    (res.stages || []).forEach((st, idx) => {
      const isAct = (idx === res.stage_idx || res.mode === 'complete');
      const bg = isAct ? `style="background:${st.stage_color || '#e6c875'};"` : '';
      $('#stageProgressBar').append(`<span class="stage-pill ${isAct ? 'active' : ''}" ${bg}>${idx + 1}. ${escapeHtml(st.stage_title)}</span>`);
    });
  }

  if (res.mode === 'welcome') {
    $('#wSubtitle').text(res.assess.subtitle || '');
    $('#wTitle').text(res.assess.title || '');
    $('#wQuote').text(res.assess.quote || '');
    $('#wIntro').text(res.assess.intro || '');
    if (res.history && res.history.length > 1) {
      $('#btnResume').removeClass('d-none');
    } else {
      $('#btnResume').addClass('d-none');
    }
    $('#viewWelcome').removeClass('d-none');
    return;
  }

  if (res.mode === 'stage-intro') {
    const st = res.stages[res.stage_idx];
    $('#btnPause').removeClass('d-none');
    $('#siBadge')
      .text(`第 ${res.stage_idx + 1} 階：${st.stage_title}`)
      .css('background', st.stage_color || '#e6c875');
    $('#siOpening').text(st.opening_line || '');
    $('#siDesc').text(st.stage_desc || '');
    $('#siQuote').text(st.stage_quote || '');
    $('#btnStageGo').text(st.cta_text || '開始這一階');
    $('#viewStageIntro').removeClass('d-none');
    return;
  }

  if (res.mode === 'explore') {
    const q = res.question;
    $('#btnPause').removeClass('d-none');
    $('#engineErrorBox').addClass('d-none').empty();

    $('#qStageLabel').text(`第 ${q.stage_index + 1} 階・${q.stage_title}`);
    $('#qCodeLabel').text(q.q_code);

    toggleBox('#qIntroBox', q.intro_text);
    toggleBox('#qReminderBox', q.reminder_text);
    toggleBox('#qNoteBox', q.note);
    toggleBox('#qStatusTextBox', q.answer_status_text);

    if (Array.isArray(q.contexts) && q.contexts.length > 0) {
      const ctxHtml = q.contexts.map(c => `<div><span class="text-muted">${escapeHtml(c.label)}：</span><strong>${escapeHtml(c.value)}</strong></div>`).join('');
      $('#qContextBox').html(ctxHtml).removeClass('d-none');
    } else {
      $('#qContextBox').addClass('d-none').empty();
    }

    $('#qText').text(q.q_text);
    const isMulti = (q.q_type === 'multi');
    $('#qHint').text(isMulti ? '可複選（將嚴格依您點選的先後順序記錄）' : '請選擇最貼近您現在感受的一個選項');

    selectedOrder = Array.isArray(res.answer?.optionIds) ? [...res.answer.optionIds] : [];
    primaryOptId = res.answer?.primaryOptionId || null;

    renderOptions(q);
    renderHistory(res.history || []);

    q.allow_skip ? $('#btnSkip').removeClass('d-none') : $('#btnSkip').addClass('d-none');
    if (q.opp_skip_enabled) {
      $('#btnOppSkip').text(q.opp_skip_label || '跳過對方視角').removeClass('d-none');
    } else {
      $('#btnOppSkip').addClass('d-none');
    }

    $('#viewExplore').removeClass('d-none');
    return;
  }

  if (res.mode === 'paused') {
    $('#viewPaused').removeClass('d-none');
    return;
  }

  if (res.mode === 'complete') {
    const body = $('#actionCardBody').empty();
    const ac = res.action_card || {};
    const rows = [
      { label: '看見的視角轉換', val: ac.perspective },
      { label: '向光行動方向', val: ac.actionCategory },
      { label: '具體小行動', val: ac.action },
      { label: '行動時機', val: ac.timing },
      { label: '支持資源', val: ac.support },
      { label: '給自己的提醒', val: ac.reminder }
    ];
    rows.forEach(r => {
      if (!r.val) return;
      body.append(`
        <div class="p-3 bg-white rounded-3 border">
          <div class="small text-muted mb-1">${escapeHtml(r.label)}</div>
          <div class="fw-bold">${escapeHtml(r.val)}</div>
        </div>
      `);
    });
    $('#viewComplete').removeClass('d-none');
  }
}

function renderOptions(q) {
  const list = $('#qOptionsList').empty();
  const isMulti = (q.q_type === 'multi');
  const exclusives = Array.isArray(q.exclusive_options) ? q.exclusive_options : [];

  (q.options || []).forEach(opt => {
    const code = opt.opt_code;
    const orderIdx = selectedOrder.indexOf(code);
    const isSel = orderIdx !== -1;
    const badge = (isMulti && isSel)
      ? `<span class="badge bg-warning text-dark ms-2">第 ${orderIdx + 1} 順位</span>`
      : '';

    const card = $(`
      <div class="opt-card rounded-3 p-3 d-flex justify-content-between align-items-center ${isSel ? 'selected' : ''}">
        <div>
          <span class="fw-semibold">${escapeHtml(opt.opt_text)}</span>
          ${opt.opt_subtext ? `<div class="small opacity-75 mt-1">${escapeHtml(opt.opt_subtext)}</div>` : ''}
        </div>
        <div>${badge}</div>
      </div>
    `);

    card.on('click', () => {
      if (!isMulti) {
        selectedOrder = [code];
        primaryOptId = code;
      } else {
        const idx = selectedOrder.indexOf(code);
        if (idx !== -1) {
          selectedOrder.splice(idx, 1);
          if (primaryOptId === code) primaryOptId = null;
        } else {
          if (exclusives.includes(code)) {
            selectedOrder = [code];
          } else {
            selectedOrder = selectedOrder.filter(id => !exclusives.includes(id));
            selectedOrder.push(code);
          }
        }
        if (selectedOrder.length === 1) {
          primaryOptId = selectedOrder[0];
        } else if (!selectedOrder.includes(primaryOptId)) {
          primaryOptId = selectedOrder[0] || null;
        }
      }
      renderOptions(q);
    });

    list.append(card);
  });

  const needPrimary = (isMulti && selectedOrder.length >= 2 && q.primary_selection === 'required');
  if (needPrimary) {
    const pList = $('#primaryOptionsList').empty();
    selectedOrder.forEach(code => {
      const optObj = (q.options || []).find(o => o.opt_code === code);
      if (!optObj) return;
      const isP = (primaryOptId === code);
      const btn = $(`<button type="button" class="btn btn-sm ${isP ? 'btn-dark' : 'btn-outline-dark'} rounded-pill">${escapeHtml(optObj.opt_text)}</button>`);
      btn.on('click', () => {
        primaryOptId = code;
        renderOptions(q);
      });
      pList.append(btn);
    });
    $('#primarySelectBox').removeClass('d-none');
  } else {
    $('#primarySelectBox').addClass('d-none');
  }

  const hasSelection = selectedOrder.length > 0;
  $('#btnNext').prop('disabled', !hasSelection || (needPrimary && !primaryOptId));
}

function renderHistory(history) {
  $('#histCount').text(history.length);
  const ol = $('#historyList').empty();
  history.forEach(item => {
    const li = $(`<li class="text-muted"></li>`);
    const link = $(`<a href="javascript:void(0)" class="text-decoration-none">${escapeHtml(item.q_code)}：${escapeHtml(item.ans_text || '')}</a>`);
    link.on('click', () => {
      callApi({ action: 'rewind', sess_uuid: state.sess_uuid, target_q_code: item.q_code }).then(renderAll);
    });
    li.append(link);
    ol.append(li);
  });
}

$(function () {
  callApi({ action: 'init' }).then(renderAll);

  $('#btnResume').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'explore' }).then(renderAll);
  });

  $('#btnStartNew, #btnRestartComplete').on('click', () => {
    callApi({ action: 'restart' }).then(renderAll);
  });

  $('#btnStageGo').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'explore' }).then(renderAll);
  });

  $('#btnStageBack').on('click', () => {
    const hist = state.history || [];
    if (hist.length >= 2) {
      const prevQ = hist[hist.length - 2].q_code;
      callApi({ action: 'rewind', sess_uuid: state.sess_uuid, target_q_code: prevQ }).then(renderAll);
    } else {
      callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'welcome' }).then(renderAll);
    }
  });

  $('#btnNext').on('click', () => {
    callApi({
      action: 'submit_step',
      sess_uuid: state.sess_uuid,
      step_type: 'answer',
      q_code: state.question.q_code,
      option_ids: selectedOrder,
      primary_option_id: primaryOptId || ''
    }).then(res => {
      if (!res.ok) {
        $('#engineErrorBox').text(res.msg || '送出失敗').removeClass('d-none');
        return;
      }
      renderAll(res);
    });
  });

  $('#btnSkip').on('click', () => {
    callApi({
      action: 'submit_step',
      sess_uuid: state.sess_uuid,
      step_type: 'skip',
      q_code: state.question.q_code
    }).then(renderAll);
  });

  $('#btnOppSkip').on('click', () => {
    callApi({
      action: 'submit_step',
      sess_uuid: state.sess_uuid,
      step_type: 'opp_skip',
      q_code: state.question.q_code
    }).then(renderAll);
  });

  $('#btnPause').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'paused' }).then(renderAll);
  });

  $('#btnResumeFromPause').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'explore' }).then(renderAll);
  });

  $('#btnReviewBack').on('click', () => {
    const hist = state.history || [];
    if (hist.length > 0) {
      const lastQ = hist[hist.length - 1].q_code;
      callApi({ action: 'rewind', sess_uuid: state.sess_uuid, target_q_code: lastQ }).then(renderAll);
    }
  });
});
</script>
</body>
</html>
