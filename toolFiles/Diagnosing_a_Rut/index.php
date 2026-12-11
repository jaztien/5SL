<?php
$DEFAULT_ASSESS_CODE = 'DIAGNOSING_RUT';
//require_once dirname(__DIR__) . '/assess_guard.inc.php';
require_once dirname(__DIR__) . '/assess_guard.inc.php';
?>
<!DOCTYPE html>
<html lang="zh-Hant-TW">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="<?php echo htmlspecialchars(BASE_URL); ?>">
  <title><?php echo htmlspecialchars($assessInfo['assess_title'] ?? '生命卡點探照燈'); ?> | Fifth Season Life 人生第五季</title>
  <link rel="stylesheet" href="pluginFiles/bootstrap5/bootstrap.min.css">
  <link rel="stylesheet" href="pluginFiles/bootstrap-icons/bootstrap-icons.min.css">
  <style>
    :root {
      --fsl-gold: #e8c97a;
      --fsl-gold-light: #f7e4b2;
      --fsl-ink: #1b1917;
      --fsl-paper: #f8f7f4;
    }

    html, body {
      min-height: 100%;
      margin: 0;
      background-color: #121110;
      color: #24221f;
      font-family: "Noto Serif TC", "PingFang TC", "Microsoft JhengHei", serif;
    }

    /* ========================================================================
       1. 沉浸式全螢幕首頁 (Welcome / Cover View) 與 Fade-In 開場動畫
       ======================================================================== */
    .fsl-welcome-stage {
      position: relative;
      min-height: 100vh;
      width: 100%;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      overflow: hidden;
      background: radial-gradient(circle at 50% 35%, #2d261e 0%, #141210 72%, #0b0a09 100%);
      color: #f7f4ee;
      opacity: 0;
      transition: opacity 0.85s ease-out;
    }

    .fsl-welcome-stage.is-entered {
      opacity: 1;
    }

    /* 全螢幕背景圖層（支援動態載入 asseimg_{id}_.jpg 與緩慢呼吸微縮放） */
    .fsl-welcome-bg {
      position: absolute;
      inset: 0;
      background-size: cover;
      background-position: center center;
      background-repeat: no-repeat;
      opacity: 0;
      transform: scale(1.06);
      transition: opacity 1.6s ease-out, transform 14s ease-out;
      z-index: 0;
    }

    .fsl-welcome-bg.is-loaded {
      opacity: 0.58;
      transform: scale(1);
    }

    /* 多層次暗角與柔光遮罩，確保文字高對比與療癒氛圍 */
    .fsl-welcome-vignette {
      position: absolute;
      inset: 0;
      background:
        radial-gradient(circle at center, rgba(16, 14, 12, 0.28) 0%, rgba(12, 11, 10, 0.86) 100%),
        linear-gradient(to bottom, rgba(12, 11, 10, 0.65) 0%, rgba(12, 11, 10, 0.25) 45%, rgba(12, 11, 10, 0.88) 100%);
      z-index: 1;
    }

    .fsl-welcome-topbar,
    .fsl-welcome-center,
    .fsl-welcome-footer {
      position: relative;
      z-index: 2;
    }

    /* 錯落浮現動畫 (Staggered Fade-In Up) */
    .fade-in-step {
      opacity: 0;
      transform: translateY(22px);
      transition: opacity 1.05s cubic-bezier(0.22, 1, 0.36, 1),
                  transform 1.05s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .fsl-welcome-stage.is-entered .fade-in-step {
      opacity: 1;
      transform: translateY(0);
    }

    .delay-1 { transition-delay: 0.15s; }
    .delay-2 { transition-delay: 0.40s; }
    .delay-3 { transition-delay: 0.68s; }
    .delay-4 { transition-delay: 0.95s; }
    .delay-5 { transition-delay: 1.22s; }

    .fsl-subtitle-pill {
      display: inline-block;
      letter-spacing: 0.22em;
      font-size: 0.82rem;
      color: var(--fsl-gold);
      border: 1px solid rgba(232, 201, 122, 0.38);
      background: rgba(232, 201, 122, 0.08);
      padding: 0.4rem 1.25rem;
      border-radius: 50rem;
      backdrop-filter: blur(6px);
    }

    .fsl-main-title {
      font-size: clamp(2.1rem, 4.8vw, 3.6rem);
      font-weight: 700;
      letter-spacing: 0.12em;
      color: #ffffff;
      text-shadow: 0 6px 28px rgba(0, 0, 0, 0.55);
    }

    .fsl-quote-box {
      max-width: 620px;
      margin: 0 auto;
      padding: 0.85rem 1.5rem;
      border-left: 2px solid var(--fsl-gold);
      border-right: 2px solid var(--fsl-gold);
      color: var(--fsl-gold-light);
      font-size: clamp(1.05rem, 2vw, 1.28rem);
      letter-spacing: 0.08em;
      line-height: 1.75;
    }

    .fsl-intro-text {
      max-width: 640px;
      margin: 0 auto;
      color: rgba(247, 244, 238, 0.84);
      font-size: 1rem;
      line-height: 1.95;
      letter-spacing: 0.04em;
      white-space: pre-line;
    }

    .btn-fsl-glow {
      background: linear-gradient(135deg, #e8c97a 0%, #cfa546 100%);
      color: #181614;
      border: none;
      font-weight: 700;
      letter-spacing: 0.1em;
      padding: 0.85rem 2.4rem;
      box-shadow: 0 8px 28px rgba(232, 201, 122, 0.32);
      transition: transform 0.25s ease, box-shadow 0.25s ease;
    }

    .btn-fsl-glow:hover {
      transform: translateY(-2px);
      box-shadow: 0 12px 34px rgba(232, 201, 122, 0.48);
      color: #12100e;
    }
    /* ========================================================================
       說明頁 (Guide View) 半透明圖框與右上角單色圖標 Hover 效果
       ======================================================================== */
    .btn-icon-hover-label {
      display: inline-flex;
      align-items: center;
      gap: 0;
      color: rgba(247, 244, 238, 0.78);
      background: transparent;
      border: 1px solid rgba(255, 255, 255, 0.22);
      border-radius: 50rem;
      padding: 0.45rem 0.65rem;
      font-size: 0.85rem;
      text-decoration: none;
      transition: all 0.28s ease;
      overflow: hidden;
    }

    .btn-icon-hover-label .hover-txt {
      max-width: 0;
      opacity: 0;
      white-space: nowrap;
      overflow: hidden;
      transition: max-width 0.3s ease, opacity 0.25s ease, margin-left 0.25s ease;
    }

    .btn-icon-hover-label:hover {
      color: var(--fsl-gold-light);
      border-color: rgba(232, 201, 122, 0.65);
      background: rgba(20, 18, 16, 0.45);
      padding-right: 0.95rem;
    }

    .btn-icon-hover-label:hover .hover-txt {
      max-width: 5em;
      opacity: 1;
      margin-left: 0.4rem;
    }

    .fsl-glass-box {
      background: rgba(24, 21, 18, 0.52);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
      border: 1px solid rgba(232, 201, 122, 0.28);
      border-left: 3px solid var(--fsl-gold);
      border-radius: 1rem;
      padding: 1.15rem 1.4rem;
      text-align: left;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.28);
      transition: transform 0.25s ease, background 0.25s ease, border-color 0.25s ease;
    }

    .fsl-glass-box:hover {
      background: rgba(30, 26, 22, 0.66);
      border-color: rgba(232, 201, 122, 0.55);
      transform: translateY(-2px);
    }

    .fsl-glass-box-title {
      color: var(--fsl-gold-light);
      font-weight: 700;
      font-size: 1.05rem;
      letter-spacing: 0.06em;
      margin-bottom: 0.38rem;
      display: flex;
      align-items: center;
      gap: 0.55rem;
    }

    .fsl-glass-box-desc {
      color: rgba(247, 244, 238, 0.88);
      font-size: 0.94rem;
      line-height: 1.8;
      margin-bottom: 0;
    }

    /* ========================================================================
       2. 內頁探索容器樣式（準備頁 / 情境首頁 / 問答頁 / 行動卡）
       ======================================================================== */
    .fsl-inner-workspace {
      min-height: 100vh;
      background: var(--fsl-paper);
      color: #24221f;
    }
    /* ========================================================================
       說明頁 (Guide View) 溫柔手札卡片與呼吸感排版
       ======================================================================== */
    .fsl-guide-card {
      background: #ffffff;
      border-radius: 1.5rem;
      box-shadow: 0 12px 40px rgba(27, 25, 23, 0.06);
      border: 1px solid rgba(232, 201, 122, 0.35);
    }

    .fsl-guide-step {
      background: #fcfbf8;
      border-left: 3px solid #cfa546;
      border-radius: 0.75rem;
      padding: 1.15rem 1.35rem;
      transition: transform 0.25s ease, box-shadow 0.25s ease;
    }

    .fsl-guide-step:hover {
      transform: translateX(4px);
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);
    }

    .fsl-guide-step-title {
      font-weight: 700;
      color: #1b1917;
      font-size: 1.05rem;
      margin-bottom: 0.4rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .fsl-guide-step-desc {
      color: #57524b;
      font-size: 0.94rem;
      line-height: 1.8;
      margin-bottom: 0;
    }

    .btn-fsl-dark-gold {
      background: linear-gradient(135deg, #24211e 0%, #141210 100%);
      color: var(--fsl-gold-light);
      border: 1px solid rgba(232, 201, 122, 0.45);
      font-weight: 700;
      letter-spacing: 0.06em;
      padding: 0.85rem 2.2rem;
      box-shadow: 0 8px 24px rgba(20, 18, 16, 0.18);
      transition: all 0.25s ease;
    }

    .btn-fsl-dark-gold:hover {
      transform: translateY(-2px);
      background: linear-gradient(135deg, #2e2a26 0%, #1c1917 100%);
      color: #ffffff;
      box-shadow: 0 12px 30px rgba(20, 18, 16, 0.26);
    }

    .rut-container { max-width: 760px; }
    .opt-card { cursor: pointer; transition: all .15s ease; border: 1.5px solid #dee2e6; background: #fff; }
    .opt-card:hover { border-color: #8f8578; background: #fcfbf9; }
    .opt-card.selected { border-color: #2c2825; background: #2c2825; color: #fff; }
    .stage-pill { font-size: .82rem; padding: .35rem .8rem; border-radius: 50rem; background: #e9e6df; color: #6c665d; }
    .stage-pill.active { font-weight: 700; color: #1c1a17; box-shadow: 0 2px 6px rgba(0,0,0,.08); }

        /* ========================================================================
       準備頁 (Prep View) 倒數計時與音樂狀態樣式
       ======================================================================== */
    .fsl-prep-countdown-wrap {
      display: inline-flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      min-width: 190px;
      padding: 1.25rem 2.25rem;
      border-radius: 1.25rem;
      background: rgba(20, 18, 16, 0.55);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
      border: 1px solid rgba(232, 201, 122, 0.35);
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.32);
    }

    .fsl-countdown-number {
      font-family: 'Montserrat', 'Noto Serif TC', serif;
      font-size: clamp(3.4rem, 7vw, 4.8rem);
      font-weight: 700;
      line-height: 1.05;
      color: var(--fsl-gold);
      text-shadow: 0 4px 20px rgba(232, 201, 122, 0.42);
      letter-spacing: 0.04em;
    }

    .btn-icon-hover-label.is-music-on {
      color: var(--fsl-gold-light);
      border-color: rgba(232, 201, 122, 0.65);
      background: rgba(232, 201, 122, 0.14);
    }

  </style>
</head>
<body>

<!-- ==========================================================================
     1. 全螢幕沉浸式首頁 (Welcome / Cover View - Fade-In 開場)
     ========================================================================== -->
<section id="viewWelcome" class="fsl-welcome-stage d-none">
  <div id="welcomeBgLayer" class="fsl-welcome-bg"></div>
  <div class="fsl-welcome-vignette"></div>

  <!-- 頂部極簡品牌與返回鍵 -->
  <header class="fsl-welcome-topbar container py-4 d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-2">
      <span class="fw-bold text-white" style="letter-spacing: 0.14em;">FIFTH SEASON LIFE</span>
      <span class="text-white-50 small d-none d-sm-inline">｜人生第五季課程輔具</span>
    </div>
    <a href="member/devices" class="btn btn-sm btn-outline-light rounded-pill px-3" style="border-color: rgba(255,255,255,0.28);">
      <i class="bi bi-arrow-left me-1"></i>返回輔具庫
    </a>
  </header>

  <!-- 中央主視覺文案區（assess_subtitle / assess_title / assess_quote / assess_intro） -->
  <main class="fsl-welcome-center container text-center px-4 my-auto py-4">
    <div class="fade-in-step delay-1 mb-3">
      <span id="wSubtitle" class="fsl-subtitle-pill"></span>
    </div>

    <h1 id="wTitle" class="fsl-main-title fade-in-step delay-2 mb-4"></h1>

    <div id="wQuoteWrap" class="fade-in-step delay-3 mb-4 d-none">
      <blockquote id="wQuote" class="fsl-quote-box fst-italic mb-0"></blockquote>
    </div>

    <p id="wIntro" class="fsl-intro-text fade-in-step delay-4 mb-5"></p>

    <div class="fade-in-step delay-5 d-flex justify-content-center align-items-center gap-3 flex-wrap">
      <button type="button" id="btnResume" class="btn btn-fsl-glow rounded-pill d-none">
        <i class="bi bi-play-circle-fill me-2"></i>繼續上次探索進度
      </button>
      <button type="button" id="btnEnterPrep" class="btn btn-fsl-glow rounded-pill">
        <i class="bi bi-brightness-high-fill me-2"></i>開始這趟探索
      </button>
      <button type="button" id="btnStartNew" class="btn btn-outline-light rounded-pill px-4 py-2 d-none" style="border-color: rgba(255,255,255,0.35);">
        重新開始新探索
      </button>
    </div>
  </main>

  <!-- 底部靜心提示 -->
  <footer class="fsl-welcome-footer container py-3 text-center">
    <span class="text-white-50 small" style="letter-spacing: 0.12em;">請找一個安靜、不被打擾的角落，跟隨內在真實的聲音作答</span>
  </footer>
</section>
<!-- ==========================================================================
     2. 全螢幕沉浸式說明頁 (Guide View - 同首頁背景與 Fade-In 開場)
     ========================================================================== -->
<section id="viewGuide" class="fsl-welcome-stage d-none">
  <div id="guideBgLayer" class="fsl-welcome-bg"></div>
  <div class="fsl-welcome-vignette"></div>

  <!-- 頂部品牌與右上角單色圖標（Hover 顯示「回首頁」） -->
  <header class="fsl-welcome-topbar container py-4 d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-2">
      <span class="fw-bold text-white" style="letter-spacing: 0.14em;">FIFTH SEASON LIFE</span>
      <span class="text-white-50 small d-none d-sm-inline">｜探索前說明</span>
    </div>
    <button type="button" id="btnGuideHomeIcon" class="btn-icon-hover-label" title="回首頁" aria-label="回首頁">
      <i class="bi bi-house fs-6"></i>
      <span class="hover-txt">回首頁</span>
    </button>
  </header>

  <!-- 中央半透明圖框與引導文案 -->
  <main class="fsl-welcome-center container px-4 my-auto py-3" style="max-width: 720px;">
    <div class="text-center fade-in-step delay-1 mb-4">
      <span class="fsl-subtitle-pill mb-3">BEFORE WE BEGIN</span>
      <p class="text-white mx-auto mb-0" style="max-width: 580px; font-size: clamp(1.05rem, 2vw, 1.22rem); line-height: 1.85; letter-spacing: 0.05em;">
        給自己一點時間，先把心裡的事情輕輕放下來，看一看、寫一寫，為接下來的探索做好準備。
      </p>
    </div>

    <!-- 三張半透明質感圖框 -->
    <div class="d-grid gap-3 mb-4">
      <div class="fsl-glass-box fade-in-step delay-2">
        <div class="fsl-glass-box-title">
          <i class="bi bi-journal-bookmark" style="color: var(--fsl-gold);"></i>
          <span>妳的故事，留在妳手中</span>
        </div>
        <p class="fsl-glass-box-desc">
          這是一段專屬於妳的自我探索。個人私密的生命故事，不需要輸入網站，請將想寫的事情，留在自己的筆記本或紙張上。
        </p>
      </div>

      <div class="fsl-glass-box fade-in-step delay-3">
        <div class="fsl-glass-box-title">
          <i class="bi bi-pencil" style="color: var(--fsl-gold);"></i>
          <span>自由寫下來</span>
        </div>
        <p class="fsl-glass-box-desc">
          最近有什麼事，讓妳不舒服、不痛快、放不下、擔心或委屈？拿出紙筆，想到什麼就寫什麼，不必整理，也不必排列整齊。
        </p>
      </div>

      <div class="fsl-glass-box fade-in-step delay-4">
        <div class="fsl-glass-box-title">
          <i class="bi bi-record-circle" style="color: var(--fsl-gold);"></i>
          <span>圈出一件事</span>
        </div>
        <p class="fsl-glass-box-desc">
          看看寫下的這些事情，從中圈出今天最想探索的一件事。不必急著解決，我們先陪妳慢慢看清楚。
        </p>
      </div>
    </div>

    <!-- 指定小字與進入準備頁按鈕（已移除下方返回首頁） -->
    <div class="text-center fade-in-step delay-5 pt-2">
      <p class="small mb-3" style="color: var(--fsl-gold-light); letter-spacing: 0.1em;">
        準備好了，就帶著妳心裡的光，開始探照。
      </p>
      <button type="button" id="btnGuideNext" class="btn btn-fsl-glow rounded-pill">
        <i class="bi bi-brightness-high-fill me-2"></i>我已圈出一件事，準備好了開始探照
      </button>
    </div>
  </main>

  <footer class="fsl-welcome-footer container py-3 text-center">
    <span class="text-white-50 small" style="letter-spacing: 0.12em;">不必急著找到答案，允許自己慢慢看清楚</span>
  </footer>
</section>

<!-- ==========================================================================
     3. 全螢幕沉浸式準備頁 (Prep View - 同首頁背景、Fade-In 與倒數自動開始)
     ========================================================================== -->
<section id="viewPrep" class="fsl-welcome-stage d-none">
  <div id="prepBgLayer" class="fsl-welcome-bg"></div>
  <div class="fsl-welcome-vignette"></div>

  <!-- 頂部品牌與右上角三顆單色圖標按鈕（音樂開/閉、回到首頁、暫停休息一下） -->
  <header class="fsl-welcome-topbar container py-4 d-flex justify-content-between align-items-center">
    <div class="d-flex align-items-center gap-2">
      <span class="fw-bold text-white" style="letter-spacing: 0.14em;">FIFTH SEASON LIFE</span>
      <span class="text-white-50 small d-none d-sm-inline">｜靜心準備</span>
    </div>

    <div class="d-flex align-items-center gap-2">
      <button type="button" class="btn-icon-hover-label btn-toggle-music" title="音樂開/閉" aria-label="音樂開/閉">
        <i class="bi bi-volume-mute fs-6 music-icon"></i>
        <span class="hover-txt music-label">音樂開啟</span>
      </button>

      <button type="button" class="btn-icon-hover-label btn-go-welcome" title="回到首頁" aria-label="回到首頁">
        <i class="bi bi-house fs-6"></i>
        <span class="hover-txt">回到首頁</span>
      </button>

      <button type="button" class="btn-icon-hover-label btn-go-pause" title="暫停休息一下" aria-label="暫停休息一下">
        <i class="bi bi-pause-circle fs-6"></i>
        <span class="hover-txt">暫停休息一下</span>
      </button>
    </div>
  </header>

  <!-- 中央靜心引導文案、大字秒數倒數與立即開始按鈕 -->
  <main class="fsl-welcome-center container text-center px-4 my-auto py-4" style="max-width: 680px;">
    <div class="fade-in-step delay-1 mb-3">
      <span class="fsl-subtitle-pill">TAKE A DEEP BREATH</span>
    </div>

    <p class="text-white mx-auto fade-in-step delay-2 mb-4" style="max-width: 580px; font-size: clamp(1.08rem, 2.1vw, 1.28rem); line-height: 1.95; letter-spacing: 0.06em;">
      沖杯咖啡，點上熏香，開啟音樂，找一個安靜、不被打擾的角落，跟隨內在真實的聲音作答...
    </p>

    <!-- 大字秒數倒數區（可調用 fliptimer 或精準秒數倒數） -->
    <div class="fade-in-step delay-3 my-4">
      <div class="fsl-prep-countdown-wrap">
        <div id="prepFlipTimer" class="fsl-countdown-number">15</div>
        <div class="text-white-50 small mt-2" style="letter-spacing: 0.14em;">秒之後自動開始</div>
      </div>
    </div>

    <div class="fade-in-step delay-4 pt-3">
      <button type="button" id="btnPrepStartNow" class="btn btn-fsl-glow rounded-pill">
        <i class="bi bi-brightness-high-fill me-2"></i>準備好了，馬上開始
      </button>
    </div>
  </main>

  <div class="py-2"></div>
</section>

<!-- 全域背景音樂播放器 -->
<audio id="fslBgAudio" loop preload="auto"></audio>


<!-- ==========================================================================
     內頁工作區（包含：預留統一準備頁 -> 情境首頁 -> 問答探索 -> 暫停 -> 完成卡）
     ========================================================================== -->
<div id="innerWorkspace" class="fsl-inner-workspace d-none">
  <div class="container rut-container py-4 py-md-5">

    <!-- 頂部品牌與暫停控制 -->
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <span class="fw-bold tracking-wide">Fifth Season Life</span>
        <span class="text-muted small ms-2">課程輔具・情境探索</span>
      </div>
      <div class="d-flex gap-2">
        <button type="button" id="btnBackToCover" class="btn btn-sm btn-outline-secondary">
          <i class="bi bi-house me-1"></i>首頁
        </button>
        <button type="button" id="btnPause" class="btn btn-sm btn-outline-secondary d-none">
          <i class="bi bi-pause-circle me-1"></i>暫停保存
        </button>
      </div>
    </div>

    <!-- 五階進度列 -->
    <div id="stageProgressBar" class="d-flex flex-wrap gap-2 mb-4 d-none"></div>


    <!-- 3. 階段引導頁 (Stage Intro / 情境首頁) -->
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

    <!-- 4. 問答探索頁 (Explore) -->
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

    <!-- 5. 暫停頁 (Paused) -->
    <div id="viewPaused" class="card border-0 shadow-sm rounded-4 p-4 p-md-5 text-center d-none">
      <h2 class="h4 fw-bold mb-2">進度已自動保存至您的會員帳號</h2>
      <p class="text-muted mb-4">妳隨時可以關閉頁面休息，下次登入開啟時將從目前停留的題目繼續。</p>
      <div>
        <button type="button" id="btnResumeFromPause" class="btn btn-dark px-4 rounded-pill">繼續探索</button>
      </div>
    </div>

    <!-- 6. 完成與向光小行動卡 (Complete) -->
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
</div>

<script src="pluginFiles/jquery/jquery-4.0.0.min.js"></script>
<script src="pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
<script src="5sladmin/scriptFiles/fliptimer/jquery.fliptimer.js" onerror="console.log('fliptimer fallback active')"></script>

<script>
const API_URL        = 'toolFiles/api_engine.php';
const ASSESS_CODE    = <?php echo json_encode($assessCode, JSON_UNESCAPED_UNICODE); ?>;
const INIT_SESS_UUID = <?php echo json_encode($activeSession['sess_uuid'] ?? '', JSON_UNESCAPED_UNICODE); ?>;

let state = null;
let selectedOrder = [];
let primaryOptId = null;

function callApi(payload) {
  const req = Object.assign({ assess_code: ASSESS_CODE }, payload);
  if (!req.sess_uuid && (state?.sess_uuid || INIT_SESS_UUID)) {
    req.sess_uuid = state?.sess_uuid || INIT_SESS_UUID;
  }
  return $.post(API_URL, req, null, 'json').fail(() => {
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

function showWelcomeScreen(res) {
  const a = res.assess || {};
  $('#viewGuide').addClass('d-none').removeClass('is-entered');
  $('#innerWorkspace').addClass('d-none');

  if (a.subtitle) {
    $('#wSubtitle').text(a.subtitle).removeClass('d-none');
  } else {
    $('#wSubtitle').text('FIFTH SEASON LIFE ASSESSMENT').removeClass('d-none');
  }
  $('#wTitle').text(a.title || '');

  if (a.quote && String(a.quote).trim() !== '') {
    $('#wQuote').text(`「${a.quote}」`);
    $('#wQuoteWrap').removeClass('d-none');
  } else {
    $('#wQuoteWrap').addClass('d-none');
  }
  $('#wIntro').text(a.intro || '');

  const hasProgress = (res.history && res.history.length > 1);
  if (hasProgress) {
    $('#btnResume').removeClass('d-none');
    $('#btnEnterPrep').addClass('d-none');
    $('#btnStartNew').removeClass('d-none');
  } else {
    $('#btnResume').addClass('d-none');
    $('#btnEnterPrep').removeClass('d-none');
    $('#btnStartNew').addClass('d-none');
  }

  const $stage = $('#viewWelcome');
  const bgEl   = $('#welcomeBgLayer');

  $stage.removeClass('is-entered').removeClass('d-none');
  bgEl.removeClass('is-loaded');

  // 確保瀏覽器先繪製 opacity: 0 初始影格，再觸發整頁與文字 Fade-In
  setTimeout(() => {
    $stage.addClass('is-entered');
    if (a.bg_url) {
      const imgLoader = new Image();
      imgLoader.onload = function () {
        bgEl.css('background-image', `url("${a.bg_url}")`).addClass('is-loaded');
      };
      imgLoader.src = a.bg_url;
    }
  }, 30);
}

function showGuideScreen(res) {
  const a = res.assess || {};
  $('#viewWelcome').addClass('d-none').removeClass('is-entered');
  $('#innerWorkspace').addClass('d-none');

  const $stage = $('#viewGuide');
  const bgEl   = $('#guideBgLayer');

  // 先重置為隱藏透明狀態並解除 d-none
  $stage.removeClass('is-entered').removeClass('d-none');
  bgEl.removeClass('is-loaded');

  // 延遲 30ms 讓瀏覽器完成首次繪製後，再觸發整頁與三張半透明圖框的 Fade-In
  setTimeout(() => {
    $stage.addClass('is-entered');
    if (a.bg_url) {
      const imgLoader = new Image();
      imgLoader.onload = function () {
        bgEl.css('background-image', `url("${a.bg_url}")`).addClass('is-loaded');
      };
      imgLoader.src = a.bg_url;
    }
  }, 30);
}

let prepTimerInterval = null;
let prepRemainSeconds = 15;
let isMusicPlaying    = false;

function stopPrepCountdown() {
  if (prepTimerInterval) {
    clearInterval(prepTimerInterval);
    prepTimerInterval = null;
  }
}

function startPrepCountdown(seconds = 15) {
  stopPrepCountdown();
  prepRemainSeconds = seconds;
  const $display = $('#prepFlipTimer');
  $display.text(prepRemainSeconds);

  if (typeof $.fn.flipTimer === 'function') {
    try {
      const targetTime = new Date(Date.now() + seconds * 1000);
      $display.flipTimer({ direction: 'down', date: targetTime, days: false, hours: false, minutes: false, seconds: true });
    } catch (e) {}
  }

  prepTimerInterval = setInterval(() => {
    prepRemainSeconds--;
    if (prepRemainSeconds > 0) {
      $display.text(prepRemainSeconds);
    } else {
      $display.text('0');
      stopPrepCountdown();
      callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'stage-intro', stage_idx: 0 }).then(renderAll);
    }
  }, 1000);
}

function syncMusicUi() {
  const $btns  = $('.btn-toggle-music');
  const $icons = $('.music-icon');
  const $txts  = $('.music-label');
  if (isMusicPlaying) {
    $btns.addClass('is-music-on');
    $icons.removeClass('bi-volume-mute').addClass('bi-volume-up-fill');
    $txts.text('音樂關閉');
  } else {
    $btns.removeClass('is-music-on');
    $icons.removeClass('bi-volume-up-fill').addClass('bi-volume-mute');
    $txts.text('音樂開啟');
  }
}

function showPrepScreen(res) {
  const a = res.assess || {};
  $('#viewWelcome, #viewGuide').addClass('d-none').removeClass('is-entered');
  $('#innerWorkspace').addClass('d-none');

  const audioEl = document.getElementById('fslBgAudio');
  if (audioEl && a.audio_url && audioEl.getAttribute('src') !== a.audio_url) {
    audioEl.setAttribute('src', a.audio_url);
  }

  const $stage = $('#viewPrep');
  const bgEl   = $('#prepBgLayer');

  $stage.removeClass('is-entered').removeClass('d-none');
  bgEl.removeClass('is-loaded');

  setTimeout(() => {
    $stage.addClass('is-entered');
    if (a.bg_url) {
      const imgLoader = new Image();
      imgLoader.onload = function () {
        bgEl.css('background-image', `url("${a.bg_url}")`).addClass('is-loaded');
      };
      imgLoader.src = a.bg_url;
    }
    startPrepCountdown(15);
  }, 30);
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

  // 若為 welcome 模式，顯示全螢幕沉浸式首頁
  if (res.mode === 'welcome') {
    showWelcomeScreen(res);
    return;
  }

  if (res.mode === 'guide') {
    showGuideScreen(res);
    return;
  }

  if (res.mode === 'prep') {
    showPrepScreen(res);
    return;
  }
  // 其餘模式切換至內頁工作區
$('#viewWelcome, #viewGuide, #viewPrep').addClass('d-none').removeClass('is-entered');
  $('#innerWorkspace').removeClass('d-none');
  $('#viewGuide, #viewPrep, #viewStageIntro, #viewExplore, #viewPaused, #viewComplete').addClass('d-none');
  $('#btnPause, #stageProgressBar').addClass('d-none');

  if (['stage-intro', 'explore', 'complete'].includes(res.mode)) {
    $('#stageProgressBar').removeClass('d-none').empty();
    (res.stages || []).forEach((st, idx) => {
      const isAct = (idx === res.stage_idx || res.mode === 'complete');
      const bg = isAct ? `style="background:${st.stage_color || '#e6c875'};"` : '';
      $('#stageProgressBar').append(`<span class="stage-pill ${isAct ? 'active' : ''}" ${bg}>${idx + 1}. ${escapeHtml(st.stage_title)}</span>`);
    });
  }

  if (res.mode === 'guide') {
    $('#viewGuide').removeClass('d-none');
    return;
  }

  if (res.mode === 'prep') {
    $('#viewPrep').removeClass('d-none');
    return;
  }

  if (res.mode === 'stage-intro') {
    const st = res.stages[res.stage_idx];
    $('#btnPause').removeClass('d-none');
    $('#siBadge')
      .text(`第 ${res.stage_idx + 1} 階：${st.stage_title}`)
      .css('background', st.stage_color || '#e6c875');
    $('#siOpening').text(st.stage_opening || st.opening_line || '');
    $('#siDesc').text(st.stage_desc || '');
    $('#siQuote').text(st.stage_quote || '');
    $('#btnStageGo').text(st.stage_cta || st.cta_text || '開始這一階');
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

  const needPrimary = (isMulti && selectedOrder.length >= 2 && (q.primary_selection === 'required' || q.primary_selection === 'required_when_multiple'));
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

//**************************** ********************************//
//***************** jQuery FUNCTIONs 區域調用 ******************//
//**************************** ********************************//
$(function () {

  callApi({ action: 'init' }).then(renderAll);

  // 首頁 -> 進入「說明頁 (guide)」
  $('#btnEnterPrep').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'guide', stage_idx: 0 }).then(renderAll);
  });

  // 說明頁 -> 返回首頁 或 進入「準備頁 (prep)」
  $('#btnGuideBack, #btnBackToCover').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'welcome' }).then(renderAll);
  });

  $('#btnGuideNext').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'prep', stage_idx: 0 }).then(renderAll);
  });

  // 準備頁 -> 返回說明頁 或 進入第一階段「情境首頁 (stage-intro)」
  $('#btnPrepBack').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'guide', stage_idx: 0 }).then(renderAll);
  });

  $('#btnPrepNext').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'stage-intro', stage_idx: 0 }).then(renderAll);
  });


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
      callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'prep', stage_idx: 0 }).then(renderAll);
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

  // 右上角單色圖標 -> 回首頁
  $('#btnGuideHomeIcon, #btnBackToCover').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'welcome' }).then(renderAll);
  });

  // 說明頁 -> 進入「準備頁 (prep)」
  $('#btnGuideNext').on('click', () => {
    callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'prep', stage_idx: 0 }).then(renderAll);
  });

  let prepTimerInterval = null;
let prepRemainSeconds = 15; // 預設倒數秒數（可依需求調整）
let isMusicPlaying    = false;

function stopPrepCountdown() {
  if (prepTimerInterval) {
    clearInterval(prepTimerInterval);
    prepTimerInterval = null;
  }
}

function startPrepCountdown(seconds = 15) {
  stopPrepCountdown();
  prepRemainSeconds = seconds;
  const $display = $('#prepFlipTimer');
  $display.text(prepRemainSeconds);

  // 若專案的 fliptimer 外掛已載入且支援初始化，同步嘗試調用
  if (typeof $.fn.flipTimer === 'function') {
    try {
      const targetTime = new Date(Date.now() + seconds * 1000);
      $display.flipTimer({ direction: 'down', date: targetTime, days: false, hours: false, minutes: false, seconds: true });
    } catch (e) {}
  }

  prepTimerInterval = setInterval(() => {
    prepRemainSeconds--;
    if (prepRemainSeconds > 0) {
      $display.text(prepRemainSeconds);
    } else {
      $display.text('0');
      stopPrepCountdown();
      // 倒數結束自動進入第一階段「情境首頁」
      callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'stage-intro', stage_idx: 0 }).then(renderAll);
    }
  }, 1000);
}

function syncMusicUi() {
  const $btns  = $('.btn-toggle-music');
  const $icons = $('.music-icon');
  const $txts  = $('.music-label');
  if (isMusicPlaying) {
    $btns.addClass('is-music-on');
    $icons.removeClass('bi-volume-mute').addClass('bi-volume-up-fill');
    $txts.text('音樂關閉');
  } else {
    $btns.removeClass('is-music-on');
    $icons.removeClass('bi-volume-up-fill').addClass('bi-volume-mute');
    $txts.text('音樂開啟');
  }
}

function showPrepScreen(res) {
  const a = res.assess || {};
  $('#viewWelcome, #viewGuide').addClass('d-none').removeClass('is-entered');
  $('#innerWorkspace').addClass('d-none');

  // 載入本評測背景音樂網址（若有上傳 MP3）
  const audioEl = document.getElementById('fslBgAudio');
  if (audioEl && a.audio_url && audioEl.getAttribute('src') !== a.audio_url) {
    audioEl.setAttribute('src', a.audio_url);
  }

  const $stage = $('#viewPrep');
  const bgEl   = $('#prepBgLayer');

  $stage.removeClass('is-entered').removeClass('d-none');
  bgEl.removeClass('is-loaded');

// 準備頁 -> 「準備好了，馬上開始」立即進入情境首頁
$('#btnPrepStartNow').on('click', () => {
  stopPrepCountdown();
  callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'stage-intro', stage_idx: 0 }).then(renderAll);
});

// 共用：右上角單色按鈕「音樂開/閉」
$(document).on('click', '.btn-toggle-music', () => {
  const audioEl = document.getElementById('fslBgAudio');
  if (!audioEl || !audioEl.getAttribute('src')) {
    alert('本課程輔具尚未設定背景音樂檔');
    return;
  }
  if (audioEl.paused) {
    audioEl.play().then(() => {
      isMusicPlaying = true;
      syncMusicUi();
    }).catch(() => {
      alert('請點擊畫面後再開啟背景音樂');
    });
  } else {
    audioEl.pause();
    isMusicPlaying = false;
    syncMusicUi();
  }
});

// 共用：右上角單色按鈕「回到首頁」
$(document).on('click', '.btn-go-welcome, #btnGuideHomeIcon, #btnBackToCover', () => {
  stopPrepCountdown();
  callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'welcome' }).then(renderAll);
});

// 共用：右上角單色按鈕「暫停休息一下」
$(document).on('click', '.btn-go-pause, #btnPause', () => {
  stopPrepCountdown();
  callApi({ action: 'set_mode', sess_uuid: state.sess_uuid, mode: 'paused' }).then(renderAll);
});


  
  setTimeout(() => {
    $stage.addClass('is-entered');
    if (a.bg_url) {
      const imgLoader = new Image();
      imgLoader.onload = function () {
        bgEl.css('background-image', `url("${a.bg_url}")`).addClass('is-loaded');
      };
      imgLoader.src = a.bg_url;
    }
    startPrepCountdown(60);
  }, 30);
}


});
</script>
</body>
</html>
