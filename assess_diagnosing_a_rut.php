<?php
$DEFAULT_ASSESS_CODE = 'DIAGNOSING_RUT';
require_once __DIR__ . '/5sladmin/includeFiles/assess_guard.inc.php';

$logotitle = '
        <img src="imageFiles/5slLOGO_W_100x100.png" alt="Fifth Season Life" style="width: 36px; height: 36px; margin-top: -12px; object-fit: contain;">
        <span class="brand-text-en fw-bold">
          F<span class="fw-light" style="font-weight:200 !important;font-size:0.85em;">ifth </span>
          S<span class="fw-light" style="font-weight:200 !important;font-size:0.85em;">eason </span>
          L<span class="fw-light" style="font-weight:200 !important;font-size:0.85em;">ife</span><br>
        </span>
';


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

    html,
    body {
      min-height: 100%;
      margin: 0;
      overflow-x: hidden;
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
      /* 0.58 */
      transform: scale(1);
    }

    /* 多層次暗角與柔光遮罩，確保文字高對比與療癒氛圍 */
    .fsl-welcome-vignette {
      position: absolute;
      inset: 0;
      background:
        radial-gradient(circle at center, rgba(16, 14, 12, 0.12) 0%, rgba(12, 11, 10, 0.62) 100%),
        /* rgba(16, 14, 12, 0.28) rgba(12, 11, 10, 0.86) */
        linear-gradient(to bottom, rgba(12, 11, 10, 0.65) 0%, rgba(12, 11, 10, 0.25) 45%, rgba(12, 11, 10, 0.88) 100%);
      /* rgba(12, 11, 10, 0.65) rgba(12, 11, 10, 0.25) rgba(12, 11, 10, 0.88)*/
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

    .delay-1 {
      transition-delay: 0.15s;
    }

    .delay-2 {
      transition-delay: 0.40s;
    }

    .delay-3 {
      transition-delay: 0.68s;
    }

    .delay-4 {
      transition-delay: 0.95s;
    }

    .delay-5 {
      transition-delay: 1.22s;
    }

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

    .rut-container {
      max-width: 760px;
    }

    .opt-card {
      cursor: pointer;
      transition: all .15s ease;
      border: 1.5px solid #dee2e6;
      background: #fff;
    }

    .opt-card:hover {
      border-color: #8f8578;
      background: #fcfbf9;
    }

    .opt-card.selected {
      border-color: #2c2825;
      background: #2c2825;
      color: #fff;
    }

    .stage-pill {
      font-size: .82rem;
      padding: .35rem .8rem;
      border-radius: 50rem;
      background: #e9e6df;
      color: #6c665d;
    }

    .stage-pill.active {
      font-weight: 700;
      color: #1c1a17;
      box-shadow: 0 2px 6px rgba(0, 0, 0, .08);
    }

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

    /* ========================================================================
       全站主要按鈕呼吸光暈效果 (套用於首頁、說明頁、準備頁與情境起始頁)
       ======================================================================== */
    @keyframes fslBtnBreathe {

      0%,
      100% {
        transform: scale(1);
        box-shadow: 0 8px 26px rgba(232, 201, 122, 0.32), 0 0 0 0 rgba(232, 201, 122, 0.35);
      }

      50% {
        transform: scale(1.028);
        box-shadow: 0 12px 36px rgba(232, 201, 122, 0.58), 0 0 0 10px rgba(232, 201, 122, 0);
      }
    }

    .btn-fsl-glow {
      animation: fslBtnBreathe 3.8s ease-in-out infinite;
    }

    .btn-fsl-glow:hover {
      animation-play-state: paused;
      transform: translateY(-2px) scale(1.03);
      box-shadow: 0 14px 38px rgba(232, 201, 122, 0.65);
    }

    /* ========================================================================
       4. 情境起始頁 (Stage Intro) 雲霧溶解夢幻進場 & 頂部等寬下粗線進度軌
       ======================================================================== */
    .fsl-mist-stage {
      position: relative;
      min-height: 100vh;
      width: 100%;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      overflow: hidden;
      background: radial-gradient(circle at 50% 35%, #2a241d 0%, #13110f 75%, #0a0908 100%);
      color: #f7f4ee;
      opacity: 0;
      filter: blur(18px);
      transition: opacity 1.35s cubic-bezier(0.22, 1, 0.36, 1),
        filter 1.55s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .fsl-mist-stage.is-entered {
      opacity: 1;
      filter: blur(0);
    }

    .fsl-mist-stage .mist-reveal {
      opacity: 0;
      filter: blur(10px);
      transform: translateY(18px);
      transition: opacity 1.15s cubic-bezier(0.22, 1, 0.36, 1),
        filter 1.25s cubic-bezier(0.22, 1, 0.36, 1),
        transform 1.15s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .fsl-mist-stage.is-entered .mist-reveal {
      opacity: 1;
      filter: blur(0);
      transform: translateY(0);
    }

    /* 5 個 Stages 平均寬度橫向排列、無圓形底框、下加粗線 */
    .fsl-stage-track {
      display: flex;
      width: 100%;
      gap: 0.75rem;
    }

    .fsl-stage-seg {
      flex: 1 1 0;
      min-width: 0;
      text-align: center;
      padding: 0.45rem 0.25rem 0.65rem;
      border-bottom: 4px solid rgba(255, 255, 255, 0.18);
      color: rgba(247, 244, 238, 0.48);
      font-size: 0.85rem;
      letter-spacing: 0.08em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      transition: border-color 0.6s ease, color 0.6s ease, text-shadow 0.6s ease;
    }

    .fsl-stage-seg.is-done-or-current {
      color: #ffffff;
      font-weight: 700;
      text-shadow: 0 2px 12px rgba(0, 0, 0, 0.65);
    }

    /* 淺色工作區（問答頁 / 暫停頁 / 行動卡）的右上角單色按鈕樣式 */
    .btn-icon-hover-label.is-light-theme {
      color: #57524b;
      border-color: rgba(36, 34, 31, 0.22);
      background: rgba(255, 255, 255, 0.65);
    }

    .btn-icon-hover-label.is-light-theme:hover {
      color: #1b1917;
      border-color: #1b1917;
      background: #ffffff;
    }

    .btn-icon-hover-label.is-light-theme.is-music-on {
      color: #8c6814;
      border-color: #cfa546;
      background: rgba(232, 201, 122, 0.22);
    }

    /* ========================================================================
       強化全站主按鈕呼吸效果（幅度更大、頻率更快：2.4s 循環）
       ======================================================================== */
    @keyframes fslBtnBreathe {

      0%,
      100% {
        transform: scale(1);
        box-shadow: 0 8px 24px rgba(232, 201, 122, 0.35), 0 0 0 0 rgba(232, 201, 122, 0.45);
      }

      50% {
        transform: scale(1.055);
        box-shadow: 0 14px 40px rgba(232, 201, 122, 0.72), 0 0 0 14px rgba(232, 201, 122, 0);
      }
    }

    .btn-fsl-glow {
      animation: fslBtnBreathe 2.4s ease-in-out infinite;
    }

    .btn-fsl-glow:disabled {
      animation: none;
      opacity: 0.45;
      transform: none;
      box-shadow: none;
    }

    /* ========================================================================
       5. 全螢幕沉浸式問答探索頁 (Explore View) - 半透明毛玻璃框 & 依序滑入動畫
       ======================================================================== */
    .fsl-explore-glass-panel {
      background: rgba(20, 18, 16, 0.52);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(232, 201, 122, 0.28);
      border-radius: 1.35rem;
      padding: 1.75rem 2rem;
      box-shadow: 0 14px 40px rgba(0, 0, 0, 0.35);
      color: #f7f4ee;
    }

    /* 1. 題目區塊：先安穩原地淡入 */
    /* ========================================================================
       修正：題目先淡入 -> 選項卡片逐一優雅慢速滑入 (覆蓋 .opt-card-glass 預設速度)
       ======================================================================== */
    .q-header-fade {
      opacity: 0;
      transform: translateY(10px);
      transition: opacity 0.65s ease-out, transform 0.65s ease-out;
    }

    .fsl-welcome-stage.is-entered .q-header-fade {
      opacity: 1;
      transform: translateY(0);
    }

    .opt-card-glass.opt-slide-item {
      opacity: 0;
      transform: translateX(56px);
      transition: opacity 1.05s cubic-bezier(0.16, 1, 0.3, 1),
        transform 1.05s cubic-bezier(0.16, 1, 0.3, 1),
        background 0.22s ease,
        border-color 0.22s ease;
    }

    .fsl-welcome-stage.is-entered .opt-card-glass.opt-slide-item {
      opacity: 1;
      transform: translateX(0);
    }


    /* 選項卡片（半透明毛玻璃，選中時轉為暖金亮框與深金底） */
    .opt-card-glass {
      cursor: pointer;
      background: rgba(255, 255, 255, 0.08);
      border: 1.5px solid rgba(255, 255, 255, 0.22);
      color: #f7f4ee;
      transition: background 0.22s ease, border-color 0.22s ease, transform 0.2s ease;
    }

    .opt-card-glass:hover {
      background: rgba(232, 201, 122, 0.14);
      border-color: rgba(232, 201, 122, 0.58);
      transform: translateX(4px);
    }

    .opt-card-glass.selected {
      background: rgba(232, 201, 122, 0.26);
      border-color: var(--fsl-gold);
      color: #ffffff;
      box-shadow: 0 6px 20px rgba(232, 201, 122, 0.22);
    }

    .fsl-sub-glass-box {
      background: rgba(255, 255, 255, 0.07);
      border: 1px solid rgba(255, 255, 255, 0.16);
      border-radius: 0.85rem;
      color: rgba(247, 244, 238, 0.92);
    }

    .fsl-mist-stage.is-entered .opt-slide-item {
      opacity: 1;
      transform: translateX(0);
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
        <?php echo $logotitle; ?>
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
        <?php echo $logotitle; ?>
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

    <!-- 頂部品牌與右上角三顆單色圖標按鈕（音樂開/閉、回到首頁、暫停休息） -->
    <header class="fsl-welcome-topbar container py-4 d-flex justify-content-between align-items-center">
      <div class="d-flex align-items-center gap-2">
        <?php echo $logotitle; ?>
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

        <button type="button" class="btn-icon-hover-label btn-go-pause" title="暫停休息" aria-label="暫停休息">
          <i class="bi bi-pause-circle fs-6"></i>
          <span class="hover-txt">暫停休息</span>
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
          <div id="prepFlipTimer" class="fsl-countdown-number">60</div>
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
  <!-- ==========================================================================
     4. 全螢幕夢幻情境起始頁 (Stage Intro - 雲霧溶解進場 & 專屬情境背景)
     ========================================================================== -->
  <section id="viewStageIntro" class="fsl-mist-stage d-none">
    <div id="stageIntroBgLayer" class="fsl-welcome-bg"></div>
    <div class="fsl-welcome-vignette"></div>

    <!-- 頂部：品牌與四顆單色控制按鈕 + 5 個 Stages 等寬無框下粗線進度軌 -->
    <header class="fsl-welcome-topbar container pt-4 pb-2">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
          <?php echo $logotitle; ?>
          <span class="text-white-50 small d-none d-sm-inline">｜生命卡點探照燈</span>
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

          <button type="button" class="btn-icon-hover-label btn-go-pause" title="暫停休息" aria-label="暫停休息">
            <i class="bi bi-pause-circle fs-6"></i>
            <span class="hover-txt">暫停休息</span>
          </button>

          <button type="button" class="btn-icon-hover-label btn-go-back" title="返回上一步" aria-label="返回上一步">
            <i class="bi bi-arrow-left fs-6"></i>
            <span class="hover-txt">返回上一步</span>
          </button>
        </div>
      </div>

      <!-- 5 個 Stages 平均寬度排列、無圓形底框、下加粗線 -->
      <div id="siStageTrack" class="fsl-stage-track"></div>
    </header>

    <!-- 中央情境引言與描述區 -->
    <main class="fsl-welcome-center container text-center px-4 my-auto py-4" style="max-width: 700px;">
      <div class="mist-reveal delay-1 mb-3">
        <span id="siBadge" class="fsl-subtitle-pill"></span>
      </div>

      <h1 id="siOpening" class="fsl-main-title mist-reveal delay-2 mb-4" style="font-size: clamp(1.35rem, 2.6vw, 1.95rem); letter-spacing: 0.08em; line-height: 1.55;"></h1>

      <p id="siDesc" class="fsl-intro-text mist-reveal delay-3 mb-4"></p>

      <div id="siQuoteWrap" class="mist-reveal delay-4 mb-5 d-none">
        <blockquote id="siQuote" class="fsl-quote-box fst-italic mb-0"></blockquote>
      </div>

      <!-- 下方呼吸效果主按鈕（已移除底部返回上一步） -->
      <div class="mist-reveal delay-5 d-flex justify-content-center">
        <button type="button" id="btnStageGo" class="btn btn-fsl-glow rounded-pill"></button>
      </div>
    </main>

    <div class="py-2"></div>
  </section>

  <!-- ==========================================================================
     5. 全螢幕沉浸式問答探索頁 (Explore View - 延續情境背景、半透明框 & 依序滑入)
     ========================================================================== -->
  <section id="viewExplore" class="fsl-welcome-stage d-none">
    <div id="exploreBgLayer" class="fsl-welcome-bg"></div>
    <div class="fsl-welcome-vignette"></div>

    <!-- 頂部：品牌與四顆單色控制按鈕 + 5 個 Stages 等寬無框下粗線進度軌 -->
    <header class="fsl-welcome-topbar container pt-4 pb-2">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
          <?php echo $logotitle; ?>
          <span class="text-white-50 small d-none d-sm-inline">｜生命卡點探照燈</span>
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

          <button type="button" class="btn-icon-hover-label btn-go-back" title="返回上一步" aria-label="返回上一步">
            <i class="bi bi-arrow-left fs-6"></i>
            <span class="hover-txt">返回上一步</span>
          </button>
        </div>
      </div>

      <!-- 5 個 Stages 平均寬度排列、無圓形底框、下加粗線 -->
      <div id="exStageTrack" class="fsl-stage-track"></div>
    </header>

    <!-- 中央問答容器（半透明毛玻璃框 + 依序滑入動畫） -->
    <main class="fsl-welcome-center container px-3 my-auto py-3" style="max-width: 760px;">
      <div class="fsl-explore-glass-panel">
        <!-- 階段小標與題號（第一段：先安穩原地淡入） -->
        <div class="d-flex justify-content-between align-items-center small mb-2 q-header-fade" style="transition-delay: 0.05s; color: var(--fsl-gold);">
          <span id="qStageLabel" class="fw-semibold"></span>
          <span id="qCodeLabel" class="font-monospace opacity-75"></span>
        </div>

        <!-- 前導引文 / 前答脈絡 / 提醒 / 備註（第一段：先安穩原地淡入） -->
        <div id="qIntroBox" class="fsl-sub-glass-box p-3 small mb-3 q-header-fade d-none" style="transition-delay: 0.10s;"></div>
        <div id="qContextBox" class="fsl-sub-glass-box p-3 small mb-3 q-header-fade d-none" style="transition-delay: 0.14s;"></div>
        <div id="qReminderBox" class="p-2 px-3 rounded-3 small mb-3 q-header-fade d-none" style="transition-delay: 0.18s; background: rgba(232, 201, 122, 0.18); border: 1px solid rgba(232, 201, 122, 0.45); color: var(--fsl-gold-light);"></div>
        <div id="qNoteBox" class="text-white-50 small mb-2 q-header-fade d-none" style="transition-delay: 0.20s;"></div>

        <!-- 題目主文與作答提示（第一段：先安穩原地淡入） -->
        <h2 class="h4 fw-bold text-white mb-2 q-header-fade" id="qText" style="transition-delay: 0.22s; line-height: 1.6;"></h2>
        <p class="text-white-50 small mb-3 q-header-fade" id="qHint" style="transition-delay: 0.26s;"></p>

        <!-- 第二段：選項列表容器（由 JS renderOptions 動態填入，每張選項帶 opt-slide-item 依序滑入） -->
        <div id="qOptionsList" class="d-grid gap-2 mb-3"></div>
        <div id="qStatusTextBox" class="text-white-50 small mb-3 d-none"></div>

        <!-- 複選指定主要反應區塊 -->
        <div id="primarySelectBox" class="fsl-sub-glass-box p-3 mb-3 d-none">
          <div class="fw-bold small mb-1" style="color: var(--fsl-gold-light);">請選擇一個作為「主要反應」（用於帶出下一階探索）：</div>
          <div id="primaryOptionsList" class="d-flex flex-wrap gap-2 mt-2"></div>
        </div>

        <div id="engineErrorBox" class="alert alert-danger py-2 small d-none"></div>

        <!-- 第三段：底部操作列（等選項滑入後再柔和浮現） -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 mt-2 border-top border-white border-opacity-10 q-header-fade" style="transition-delay: 0.85s;">
          <div class="d-flex gap-2">
            <button type="button" id="btnSkip" class="btn btn-sm btn-outline-light rounded-pill px-3 d-none" style="border-color: rgba(255,255,255,0.28);">這題先跳過</button>
            <button type="button" id="btnOppSkip" class="btn btn-sm btn-outline-warning rounded-pill px-3 d-none"></button>
          </div>
          <button type="button" id="btnNext" class="btn btn-fsl-glow rounded-pill ms-auto" disabled>
            <i class="bi bi-brightness-high-fill me-2"></i>選擇並繼續
          </button>
        </div>
      </div>

    </main>

    <div class="py-2"></div>
  </section>


  <!-- 全域背景音樂播放器 -->
  <audio id="fslBgAudio" loop preload="auto"></audio>

  <!-- ==========================================================================
     6. 全螢幕沉浸式暫停休息頁 (Paused View - 延續主評測背景圖、Fade-In & 呼吸主按鈕)
     ========================================================================== -->
  <section id="viewPaused" class="fsl-welcome-stage d-none">
    <div id="pausedBgLayer" class="fsl-welcome-bg"></div>
    <div class="fsl-welcome-vignette"></div>

    <!-- 頂部品牌與單色控制按鈕 + 5 階段下粗線進度軌 -->
    <header class="fsl-welcome-topbar container pt-4 pb-2">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
          <?php echo $logotitle; ?>
          <span class="text-white-50 small d-none d-sm-inline">｜進度已自動保存</span>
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

          <button type="button" class="btn-icon-hover-label btn-go-back" title="返回上一步" aria-label="返回上一步">
            <i class="bi bi-arrow-left fs-6"></i>
            <span class="hover-txt">返回上一步</span>
          </button>
        </div>
      </div>

      <div id="pausedStageTrack" class="fsl-stage-track"></div>
    </header>

    <!-- 中央半透明休息提示卡 -->
    <main class="fsl-welcome-center container text-center px-3 my-auto py-4" style="max-width: 640px;">
      <div class="fsl-explore-glass-panel p-4 p-md-5">
        <div class="fade-in-step delay-1 mb-3">
          <span class="fsl-subtitle-pill">TAKE A REST</span>
        </div>
        <h2 class="h3 fw-bold text-white fade-in-step delay-2 mb-3" style="letter-spacing: 0.08em;">
          進度已自動保存至您的會員帳號
        </h2>
        <p class="fsl-intro-text fade-in-step delay-3 mb-5">
          妳隨時可以關閉頁面去喝杯水、休息一下；下次登入開啟時，將從目前停留的題目溫柔接續。
        </p>
        <div class="fade-in-step delay-4 d-flex flex-column flex-sm-row justify-content-center align-items-center gap-3">
          <button type="button" id="btnResumeFromPause" class="btn btn-fsl-glow rounded-pill">
            <i class="bi bi-play-circle-fill me-2"></i>繼續探索
          </button>
          <a href="member/devices" class="btn btn-outline-light rounded-pill px-4 py-2" style="border-color: rgba(255,255,255,0.32);">
            返回課程輔具庫
          </a>
        </div>
      </div>
    </main>

    <div class="py-2"></div>
  </section>

  <!-- ==========================================================================
     7. 全螢幕沉浸式完成與向光小行動卡 (Complete View - 主評測背景 & 生成圖檔下載)
     ========================================================================== -->
  <section id="viewComplete" class="fsl-mist-stage d-none">
    <div id="completeBgLayer" class="fsl-welcome-bg"></div>
    <div class="fsl-welcome-vignette"></div>

    <!-- 頂部品牌與控制按鈕 + 5 階段全亮進度軌 -->
    <header class="fsl-welcome-topbar container pt-4 pb-2">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
          <?php echo $logotitle; ?>
          <span class="text-white-50 small d-none d-sm-inline">｜探索完成</span>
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

          <button type="button" class="btn-icon-hover-label btn-go-back" title="查看或修改本次回答" aria-label="查看或修改本次回答">
            <i class="bi bi-arrow-left fs-6"></i>
            <span class="hover-txt">修改回答</span>
          </button>
        </div>
      </div>

      <div id="completeStageTrack" class="fsl-stage-track"></div>
    </header>

    <!-- 中央完成文案與向光小行動卡 -->
    <main class="fsl-welcome-center container px-3 my-auto py-3" style="max-width: 720px;">
      <!-- 頂部引導與鼓勵文案 -->
      <div class="text-center mist-reveal delay-1 mb-4">
        <span class="fsl-subtitle-pill mb-3">完成這次探索</span>
        <h1 class="fsl-main-title mb-3" style="font-size: clamp(1.75rem, 3.6vw, 2.55rem); letter-spacing: 0.08em;">
          這一小步，由妳自己選擇。
        </h1>
        <p class="text-white fw-semibold mb-2" style="font-size: 1.05rem; letter-spacing: 0.06em;">
          謝謝妳，願意陪自己走到這裡。
        </p>
        <p class="text-white-50 small mx-auto mb-3" style="max-width: 560px; line-height: 1.85; letter-spacing: 0.04em;">
          或許這件事情還沒有改變，或許妳也還沒有找到所有答案。但妳已經願意停下來，重新看見、理解，並試著用不同的角度面對它。
        </p>
        <div class="fw-bold mb-3" style="color: var(--fsl-gold-light); font-size: 1.15rem; letter-spacing: 0.1em;">
          光，一直都在妳心裡。
        </div>
        <div class="small text-white-50" style="letter-spacing: 0.14em;">探索成果</div>
      </div>

      <!-- 向光小行動卡本體（半透明質感卡片） -->
      <div class="fsl-explore-glass-panel p-4 p-md-5 mb-3">
        <div class="d-flex justify-content-between align-items-start border-bottom border-white border-opacity-15 pb-3 mb-3">
          <div>
            <div class="small fw-semibold mb-1" style="color: var(--fsl-gold); letter-spacing: 0.08em;">向光小行動卡</div>
            <h2 class="h5 fw-bold text-white mb-0" style="letter-spacing: 0.05em;">留下一個此刻願意做的小選擇</h2>
          </div>
          <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 40px; height: 40px; background: rgba(232, 201, 122, 0.18); border: 1px solid rgba(232, 201, 122, 0.45); color: var(--fsl-gold);">
            <i class="bi bi-heart-fill"></i>
          </span>
        </div>

        <!-- 動態生成的行動卡項目（依序優雅滑入） -->
        <div id="actionCardBody" class="d-grid gap-3 text-start"></div>
      </div>

      <!-- 卡片下方免責聲明小字 -->
      <p class="text-center text-white-50 mb-4" style="font-size: 0.78rem; letter-spacing: 0.05em;">
        這張卡僅整理妳本次已選的答案，不替妳判定原因，也不代表客觀事實。
      </p>

      <!-- 底部操作按鈕組：主呼吸按鈕「下載我的向光小行動卡」 + 兩顆輔助按鈕 -->
      <div class="mist-reveal delay-5 d-flex flex-column align-items-center gap-3">
        <button type="button" id="btnDownloadActionCard" class="btn btn-fsl-glow rounded-pill px-5">
          <i class="bi bi-download me-2"></i>下載我的向光小行動卡
        </button>

        <div class="d-flex flex-wrap justify-content-center gap-2 w-100" style="max-width: 520px;">
          <button type="button" id="btnReviewBack" class="btn btn-outline-light rounded-pill px-4 py-2 flex-fill" style="border-color: rgba(255,255,255,0.32);">
            查看或修改本次回答
          </button>
          <button type="button" id="btnRestartComplete" class="btn btn-outline-light rounded-pill px-4 py-2 flex-fill" style="border-color: rgba(255,255,255,0.32);">
            開始新的探索
          </button>
        </div>
      </div>
    </main>

    <div class="py-2"></div>
  </section>



  <script src="pluginFiles/jquery/jquery-4.0.0.min.js"></script>
  <script src="pluginFiles/bootstrap5/bootstrap.bundle.min.js"></script>
  <script src="5sladmin/scriptFiles/fliptimer/jquery.fliptimer.js" onerror="console.log('fliptimer fallback active')"></script>

  <script>
    const API_URL = '5sladmin/funcFiles/assess_engine.inc.php';
    const ASSESS_CODE    = <?php echo json_encode($assessCode, JSON_UNESCAPED_UNICODE); ?>;
    const INIT_SESS_UUID = <?php echo json_encode($activeSession['sess_uuid'] ?? '', JSON_UNESCAPED_UNICODE); ?>;

    let state = null;
    let selectedOrder = [];
    let primaryOptId = null;
    let prepTimerInterval = null;
    let prepRemainSeconds = 15;
    let isMusicPlaying = false;

    function callApi(payload) {
      const req = Object.assign({
        assess_code: ASSESS_CODE
      }, payload);
      if (!req.sess_uuid && (state?.sess_uuid || INIT_SESS_UUID)) {
        req.sess_uuid = state?.sess_uuid || INIT_SESS_UUID;
      }
      return $.post(API_URL, req, null, 'json').fail((xhr) => {
        console.error('API Error:', xhr.status, xhr.responseText);
        const detail = (xhr.responseText || '').replace(/<[^>]*>/g, '').trim().substring(0, 220);
        alert('伺服器連線異常 (' + xhr.status + ')：\n' + (detail || '請檢查 api_engine.php 語法'));
      });

    }

    function escapeHtml(str) {
      return String(str ?? '').replace(/[&<>"']/g, s => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
      } [s]));
    }

    function toggleBox(selector, text) {
      if (text && String(text).trim() !== '') {
        $(selector).text(text).removeClass('d-none');
      } else {
        $(selector).addClass('d-none').empty();
      }
    }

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
          $display.flipTimer({
            direction: 'down',
            date: targetTime,
            days: false,
            hours: false,
            minutes: false,
            seconds: true
          });
        } catch (e) {}
      }

      prepTimerInterval = setInterval(() => {
        prepRemainSeconds--;
        if (prepRemainSeconds > 0) {
          $display.text(prepRemainSeconds);
        } else {
          $display.text('0');
          stopPrepCountdown();
          callApi({
            action: 'set_mode',
            sess_uuid: state.sess_uuid,
            mode: 'stage-intro',
            stage_idx: 0
          }).then(renderAll);
        }
      }, 1000);
    }

    function syncMusicUi() {
      const $btns = $('.btn-toggle-music');
      const $icons = $('.music-icon');
      const $txts = $('.music-label');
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

    function syncStageAudio(res) {
      const audioEl = document.getElementById('fslBgAudio');
      if (!audioEl) return;

      const a = res.assess || {};
      const st = (res.stages || [])[res.stage_idx] || {};

      // 在情境起始頁、問答探索頁優先取用當前 stage 的音樂，否則回退至評測主體音樂
      const inStageFlow = ['stage-intro', 'explore'].includes(res.mode);
      const targetAudio = (inStageFlow && st.audio_url) ? st.audio_url : (a.audio_url || '');

      if (targetAudio && audioEl.getAttribute('src') !== targetAudio) {
        const wasPlaying = isMusicPlaying;
        audioEl.setAttribute('src', targetAudio);
        if (wasPlaying) {
          audioEl.play().catch(() => {
            isMusicPlaying = false;
            syncMusicUi();
          });
        }
      }
    }


// 將 HEX 色碼轉換為 RGB 物件，供生成同色系色塊與漸層使用
function hexToRgbObj(hex) {
  let clean = String(hex || '').replace('#', '').trim();
  if (clean.length === 3) {
    clean = clean.split('').map(c => c + c).join('');
  }
  if (!/^[0-9a-fA-F]{6}$/.test(clean)) {
    return { r: 232, g: 201, b: 122 }; // 預設暖金色
  }
  return {
    r: parseInt(clean.substring(0, 2), 16),
    g: parseInt(clean.substring(2, 4), 16),
    b: parseInt(clean.substring(4, 6), 16)
  };
}

// 依階段代表色生成「同色系幾何色塊拼接 ＋ 柔光漸層」背景
function buildColorBlockGradient(hexColor) {
  const { r, g, b } = hexToRgbObj(hexColor);
  // 計算提亮版與深沉版同色系色階
  const lr = Math.min(255, r + 38), lg = Math.min(255, g + 38), lb = Math.min(255, b + 38);
  const dr = Math.max(0, Math.round(r * 0.35)), dg = Math.max(0, Math.round(g * 0.35)), db = Math.max(0, Math.round(b * 0.35));

  return [
    // 1. 左上與右下主色柔光暈
    `radial-gradient(circle at 18% 20%, rgba(${lr}, ${lg}, ${lb}, 0.52) 0%, transparent 52%)`,
    `radial-gradient(circle at 84% 82%, rgba(${r}, ${g}, ${b}, 0.45) 0%, transparent 58%)`,
    // 2. 斜向同色系半透明幾何色塊拼接（營造層次與空間感）
    `linear-gradient(128deg, rgba(${r}, ${g}, ${b}, 0.34) 0%, rgba(${r}, ${g}, ${b}, 0.34) 36%, transparent 36.2%)`,
    `linear-gradient(218deg, rgba(${lr}, ${lg}, ${lb}, 0.22) 0%, rgba(${lr}, ${lg}, ${lb}, 0.22) 44%, transparent 44.2%)`,
    `linear-gradient(35deg, rgba(${dr}, ${dg}, ${db}, 0.85) 0%, rgba(${r}, ${g}, ${b}, 0.28) 55%, rgba(16, 14, 12, 0.95) 100%)`
  ].join(', ');
}

function loadStageBg(bgEl, bgUrl, fallbackColor = '') {
  if (bgUrl && String(bgUrl).trim() !== '') {
    const imgLoader = new Image();
    imgLoader.onload = function () {
      bgEl.css('background-image', `url("${bgUrl}")`).addClass('is-loaded');
    };
    imgLoader.src = bgUrl;
    return;
  }

  // 若無上傳背景圖，則以階段代表色生成同色系色塊拼接漸層背景
  if (fallbackColor && String(fallbackColor).trim() !== '') {
    const blockBg = buildColorBlockGradient(fallbackColor);
    bgEl.css('background-image', blockBg).addClass('is-loaded');
  }
}

    function hideAllStages() {
      $('#viewWelcome, #viewGuide, #viewPrep, #viewStageIntro, #viewExplore, #viewPaused, #viewComplete')
        .addClass('d-none')
        .removeClass('is-entered');
    }

    function playStageEntrance($stage, bgEl, bgUrl, onAfterStart, fallbackColor = '') {
      hideAllStages();
      window.scrollTo(0, 0);

      // 確保重置所有進場元素（含題目淡入與選項滑入）
      const $animItems = $stage.find('.fade-in-step, .mist-reveal, .q-header-fade, .opt-slide-item');

      // 1. 暫停過渡動畫並徹底重置為初始狀態
      $stage.css('transition', 'none').removeClass('is-entered').removeClass('d-none');
      $animItems.css('transition', 'none');
      bgEl.css('transition', 'none').removeClass('is-loaded').css('background-image', '');

      // 2. 強制瀏覽器同步計算初始影格
      void $stage[0].offsetWidth;

      // 3. 恢復 CSS 過渡設定並在下一繪製幀啟動進場動畫
      $stage.css('transition', '');
      $animItems.css('transition', '');
      bgEl.css('transition', '');

      requestAnimationFrame(() => {
        $stage.addClass('is-entered');
        loadStageBg(bgEl, bgUrl, fallbackColor);
        if (typeof onAfterStart === 'function') {
          onAfterStart();
        }
      });
    }

    function renderStageTrack($trackEl, stages, activeIdx) {
      $trackEl.empty();
      (stages || []).forEach((item, idx) => {
        const isReached = (idx <= activeIdx);
        const segColor = item.stage_color || '#e8c97a';
        const borderCss = isReached ? `style="border-bottom-color: ${segColor};"` : '';
        $trackEl.append(`
      <div class="fsl-stage-seg ${isReached ? 'is-done-or-current' : ''}" ${borderCss}>
        ${idx + 1}. ${escapeHtml(item.stage_title)}
      </div>
    `);
      });
    }

    function showWelcomeScreen(res) {
      const a = res.assess || {};

      $('#wSubtitle').text(a.subtitle || 'FIFTH SEASON LIFE ASSESSMENT').removeClass('d-none');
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

      playStageEntrance($('#viewWelcome'), $('#welcomeBgLayer'), a.bg_url);
    }

    function showGuideScreen(res) {
      const a = res.assess || {};
      playStageEntrance($('#viewGuide'), $('#guideBgLayer'), a.bg_url);
    }

    function showPrepScreen(res) {
      const a = res.assess || {};

      const audioEl = document.getElementById('fslBgAudio');
      if (audioEl && a.audio_url && audioEl.getAttribute('src') !== a.audio_url) {
        audioEl.setAttribute('src', a.audio_url);
      }

      playStageEntrance($('#viewPrep'), $('#prepBgLayer'), a.bg_url, () => {
        startPrepCountdown(60);
      });
    }

    function showStageIntroScreen(res) {
      const a = res.assess || {};
      const st = (res.stages || [])[res.stage_idx] || {};

      // 1. 渲染頂部 5 個 Stages 等寬下粗線進度軌
      renderStageTrack($('#siStageTrack'), res.stages, res.stage_idx);

      // 2. 填入本情境文字內容
      const stageColor = st.stage_color || '#e8c97a';
      $('#siBadge')
        .text(`第 ${res.stage_idx + 1} 階：${st.stage_title || ''}`)
        .css({
          'border-color': stageColor,
          'color': stageColor
        });
      $('#siOpening').text(st.stage_opening || st.opening_line || '');
      $('#siDesc').text(st.stage_desc || '');

      const quoteTxt = (st.stage_quote || '').trim();
      if (quoteTxt !== '') {
        $('#siQuote').text(quoteTxt).css({
          'border-left-color': stageColor,
          'border-right-color': stageColor
        });
        $('#siQuoteWrap').removeClass('d-none');
      } else {
        $('#siQuoteWrap').addClass('d-none');
      }

      $('#btnStageGo').html(`<i class="bi bi-brightness-high-fill me-2"></i>${escapeHtml(st.stage_cta || st.cta_text || '開始這一階')}`);

      // 3. 觸發雲霧溶解進場（無階段背景圖時自動啟用同色系色塊拼接漸層）
      playStageEntrance($('#viewStageIntro'), $('#stageIntroBgLayer'), st.bg_url || '', null, stageColor);
    }

    function showExploreScreen(res) {
      const a = res.assess || {};
      const st = (res.stages || [])[res.stage_idx] || {};
      const q = res.question || {};

      // 1. 渲染頂部 5 階段下粗線進度軌
      renderStageTrack($('#exStageTrack'), res.stages, res.stage_idx);

      // 2. 填入題目與情境資訊
      $('#engineErrorBox').addClass('d-none').empty();
      $('#qStageLabel').text(`第 ${(q.stage_index ?? 0) + 1} 階・${q.stage_title || ''}`).css('color', st.stage_color || '#e8c97a');
      $('#qCodeLabel').text(q.q_code || '');

      toggleBox('#qIntroBox', q.intro_text);
      toggleBox('#qReminderBox', q.reminder_text);
      toggleBox('#qNoteBox', q.note);
      toggleBox('#qStatusTextBox', q.answer_status_text);

      if (Array.isArray(q.contexts) && q.contexts.length > 0) {
        const ctxHtml = q.contexts.map(c => `<div><span class="text-white-50">${escapeHtml(c.label)}：</span><strong class="text-white">${escapeHtml(c.value)}</strong></div>`).join('');
        $('#qContextBox').html(ctxHtml).removeClass('d-none');
      } else {
        $('#qContextBox').addClass('d-none').empty();
      }

      $('#qText').text(q.q_text || '');
      const isMulti = (q.q_type === 'multi');
      $('#qHint').text(isMulti ? '可複選（將嚴格依您點選的先後順序記錄）' : '請選擇最貼近您現在感受的一個選項');

      selectedOrder = Array.isArray(res.answer?.optionIds) ? [...res.answer.optionIds] : [];
      primaryOptId = res.answer?.primaryOptionId || null;

      // 渲染選項卡片（首次進場帶入滑入動畫，點選選項時不重複觸發滑入）
      renderOptions(q, true);

      q.allow_skip ? $('#btnSkip').removeClass('d-none') : $('#btnSkip').addClass('d-none');
      if (q.opp_skip_enabled) {
        $('#btnOppSkip').text(q.opp_skip_label || '跳過對方視角').removeClass('d-none');
      } else {
        $('#btnOppSkip').addClass('d-none');
      }

      // 3. 觸發整頁 Fade-In 與文字框依序滑入（延續本情境背景圖或同色系色塊背景）
      const stageColor = st.stage_color || '#e8c97a';
      playStageEntrance($('#viewExplore'), $('#exploreBgLayer'), st.bg_url || '', null, stageColor);

    }

    function showPausedScreen(res) {
      const a = res.assess || {};

      renderStageTrack($('#pausedStageTrack'), res.stages, res.stage_idx);

      // 背景使用主評測的背景圖
      playStageEntrance($('#viewPaused'), $('#pausedBgLayer'), a.bg_url || '');
    }

    let generatedCardUrl = '';
    let generatedCardName = '';

    function getActionCardItems(ac) {
      const actLabel = ac.actionCategory ? `小行動｜${ac.actionCategory}` : '向光小行動';
      const list = [{
          label: '我帶走的發現',
          val: ac.perspective,
          icon: 'bi-eye'
        },
        {
          label: actLabel,
          val: ac.action,
          icon: 'bi-brightness-high'
        },
        {
          label: '行動時機',
          val: ac.timing,
          icon: 'bi-clock'
        },
        {
          label: '我可以需要',
          val: ac.support,
          icon: 'bi-heart'
        },
        {
          label: '送給自己的提醒',
          val: ac.reminder,
          icon: 'bi-stars'
        }
      ];
      return list.filter(item => item.val && String(item.val).trim() !== '');
    }

    // 繪製向光小行動卡 PNG 並上傳存檔至 5sladmin/uploadFiles/asse/
async function buildAndSaveActionCardImage(res, autoDownload = false) {
  const a     = res.assess || {};
  const ac    = res.action_card || {};
  const items = getActionCardItems(ac);

  const canvas  = document.createElement('canvas');
  canvas.width  = 1080;
  canvas.height = 1350;
  const ctx     = canvas.getContext('2d');

  // 1. 深邃暖金漸層底色與光暈（純 Canvas 繪製，確保 100% 不受跨域圖片污染）
  const bgGrad = ctx.createLinearGradient(0, 0, 1080, 1350);
  bgGrad.addColorStop(0, '#2c241b');
  bgGrad.addColorStop(0.5, '#181411');
  bgGrad.addColorStop(1, '#0c0a09');
  ctx.fillStyle = bgGrad;
  ctx.fillRect(0, 0, 1080, 1350);

  const glowGrad = ctx.createRadialGradient(540, 260, 40, 540, 260, 560);
  glowGrad.addColorStop(0, 'rgba(232, 201, 122, 0.22)');
  glowGrad.addColorStop(1, 'rgba(232, 201, 122, 0)');
  ctx.fillStyle = glowGrad;
  ctx.fillRect(0, 0, 1080, 1350);

  // 2. 外框金線邊框
  ctx.strokeStyle = 'rgba(232, 201, 122, 0.45)';
  ctx.lineWidth   = 2;
  ctx.strokeRect(48, 48, 984, 1254);

  // 3. 頂部品牌與主標題
  const fontStack = '"Noto Serif TC", "PingFang TC", "Microsoft JhengHei", sans-serif';
  ctx.fillStyle = '#e8c97a';
  ctx.font      = `600 22px ${fontStack}`;
  ctx.fillText('FIFTH SEASON LIFE ｜ 人生第五季', 96, 118);

  ctx.fillStyle = '#ffffff';
  ctx.font      = `700 44px ${fontStack}`;
  ctx.fillText(a.title || '生命卡點探照燈', 96, 180);

  ctx.fillStyle = '#f7e4b2';
  ctx.font      = `500 26px ${fontStack}`;
  ctx.fillText('向光小行動卡 ・ 留下一個此刻願意做的小選擇', 96, 232);

  ctx.strokeStyle = 'rgba(232, 201, 122, 0.35)';
  ctx.beginPath();
  ctx.moveTo(96, 266);
  ctx.lineTo(984, 266);
  ctx.stroke();

  // 4. 繪製各項行動卡內容框
  let curY = 304;
  function wrapLines(text, maxWidth) {
    const chars = Array.from(String(text));
    const lines = [];
    let line = '';
    for (const ch of chars) {
      const test = line + ch;
      if (ctx.measureText(test).width > maxWidth && line !== '') {
        lines.push(line);
        line = ch;
      } else {
        line = test;
      }
    }
    if (line) lines.push(line);
    return lines;
  }

  items.forEach(item => {
    ctx.font = `700 30px ${fontStack}`;
    const valLines = wrapLines(item.val, 820);
    const boxH = 68 + valLines.length * 42;

    ctx.fillStyle = 'rgba(255, 255, 255, 0.07)';
    ctx.fillRect(96, curY, 888, boxH);
    ctx.fillStyle = '#e8c97a';
    ctx.fillRect(96, curY, 6, boxH);

    ctx.fillStyle = '#e8c97a';
    ctx.font      = `600 22px ${fontStack}`;
    ctx.fillText(item.label, 126, curY + 38);

    ctx.fillStyle = '#ffffff';
    ctx.font      = `700 30px ${fontStack}`;
    valLines.forEach((ln, lIdx) => {
      ctx.fillText(ln, 126, curY + 80 + lIdx * 42);
    });

    curY += boxH + 22;
  });

  // 5. 底部結語與日期戳記
  const todayStr = new Date().toISOString().slice(0, 10);
  ctx.fillStyle = '#f7e4b2';
  ctx.font      = `600 26px ${fontStack}`;
  ctx.fillText('光，一直都在妳心裡。', 96, 1210);

  ctx.fillStyle = 'rgba(247, 244, 238, 0.65)';
  ctx.font      = `400 20px ${fontStack}`;
  ctx.fillText('這張卡僅整理妳本次已選的答案，不替妳判定原因，也不代表客觀事實。', 96, 1252);
  ctx.fillText(`紀錄日期：${todayStr}  ｜  場次編號 #${res.sess_id || ''}`, 96, 1284);

  // 6. 轉為 JPEG (品質 0.88) 並上傳存檔至 5sladmin/uploadFiles/asse/
  let dataUrl = '';
  try {
    dataUrl = canvas.toDataURL('image/jpeg', 0.88);
  } catch (err) {
    console.error('Canvas 匯出失敗:', err);
    if (autoDownload) alert('圖檔匯出失敗：' + err.message);
    return;
  }

  const saveRes = await callApi({
    action: 'save_action_card',
    sess_uuid: res.sess_uuid,
    image_base64: dataUrl
  });

  if (saveRes && saveRes.ok) {
    generatedCardUrl  = saveRes.download_url;
    generatedCardName = saveRes.file_name;
    if (autoDownload) {
      triggerFileDownload(generatedCardUrl, generatedCardName);
    }
  } else {
    console.error('後端存檔回應:', saveRes);
    if (autoDownload) {
      alert('伺服器存檔失敗：' + (saveRes?.msg || '請檢查 5sladmin/uploadFiles/asse/ 目錄寫入權限'));
      triggerFileDownload(dataUrl, `我的向光小行動卡_${todayStr}.png`);
    }
  }
}

    function triggerFileDownload(url, filename) {
      const a = document.createElement('a');
      a.href = url;
      a.download = filename || '向光小行動卡.png';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    }

    function showCompleteScreen(res) {
      const a = res.assess || {};
      const ac = res.action_card || {};

      // 5 個階段全亮顯示完成狀態
      renderStageTrack($('#completeStageTrack'), res.stages, (res.stages || []).length);

      const body = $('#actionCardBody').empty();
      const items = getActionCardItems(ac);

      items.forEach((r, idx) => {
        const delaySec = (0.35 + idx * 0.16).toFixed(2);
        body.append(`
      <div class="fsl-glass-box opt-slide-item" style="transition-delay: ${delaySec}s;">
        <div class="small mb-1 d-flex align-items-center gap-2" style="color: var(--fsl-gold); letter-spacing: 0.06em;">
          <i class="bi ${r.icon}"></i>
          <span>${escapeHtml(r.label)}</span>
        </div>
        <div class="fw-bold text-white" style="font-size: 1.05rem; line-height: 1.65;">${escapeHtml(r.val)}</div>
      </div>
    `);
      });

      // 背景使用主評測的背景圖，搭配雲霧溶解進場
      playStageEntrance($('#viewComplete'), $('#completeBgLayer'), a.bg_url || '', () => {
        // 進入完成頁時自動生成並歸檔至 5sladmin/uploadFiles/asse/assecard_{assess_id}_{sess_id}_.png
        generatedCardUrl = '';
        generatedCardName = '';
        buildAndSaveActionCardImage(res, false);
      });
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

      stopPrepCountdown();
      state = res;
      syncStageAudio(res);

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
      if (res.mode === 'stage-intro') {
        showStageIntroScreen(res);
        return;
      }
      if (res.mode === 'explore') {
        showExploreScreen(res);
        return;
      }
      if (res.mode === 'paused') {
        showPausedScreen(res);
        return;
      }
      if (res.mode === 'complete') {
        showCompleteScreen(res);
        return;
      }
    }


    function renderOptions(q, animateSlide = false) {
      const list = $('#qOptionsList').empty();
      const isMulti = (q.q_type === 'multi');
      const exclusives = Array.isArray(q.exclusive_options) ? q.exclusive_options : [];

      (q.options || []).forEach((opt, idx) => {
        const code = opt.opt_code;
        const orderIdx = selectedOrder.indexOf(code);
        const isSel = orderIdx !== -1;
        const badge = (isMulti && isSel) ?
          `<span class="badge bg-warning text-dark ms-2">第 ${orderIdx + 1} 順位</span>` :
          '';

        const slideCls = animateSlide ? 'opt-slide-item' : '';
        const slideStyle = animateSlide ? `style="transition-delay: ${(0.55 + idx * 0.22).toFixed(2)}s;"` : '';

        const card = $(`
      <div class="opt-card-glass rounded-3 p-3 d-flex justify-content-between align-items-center ${isSel ? 'selected' : ''} ${slideCls}" ${slideStyle}>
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
            const i = selectedOrder.indexOf(code);
            if (i !== -1) {
              selectedOrder.splice(i, 1);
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
          renderOptions(q, false);
        });

        list.append(card);
      });

      const needPrimary = (
        isMulti &&
        selectedOrder.length >= 2 && ['required', 'required_when_multiple', 'required_if_multiple'].includes(q.primary_selection)
      );

      if (needPrimary) {
        const pList = $('#primaryOptionsList').empty();
        selectedOrder.forEach(code => {
          const optObj = (q.options || []).find(o => o.opt_code === code);
          if (!optObj) return;
          const isP = (primaryOptId === code);
          const btn = $(`<button type="button" class="btn btn-sm ${isP ? 'btn-warning text-dark fw-bold' : 'btn-outline-light'} rounded-pill">${escapeHtml(optObj.opt_text)}</button>`);
          btn.on('click', () => {
            primaryOptId = code;
            renderOptions(q, false);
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
          callApi({
            action: 'rewind',
            sess_uuid: state.sess_uuid,
            target_q_code: item.q_code
          }).then(renderAll);
        });
        li.append(link);
        ol.append(li);
      });
    }

    // ============================================================================
    // 事件綁定初始化（單一來源，無重複綁定）
    // ============================================================================
    $(function() {

      callApi({
        action: 'init'
      }).then(renderAll);

      // 首頁 -> 說明頁
      $('#btnEnterPrep').on('click', () => {
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'guide',
          stage_idx: 0
        }).then(renderAll);
      });

      // 說明頁 -> 準備頁
      $('#btnGuideNext').on('click', () => {
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'prep',
          stage_idx: 0
        }).then(renderAll);
      });

      // 準備頁 -> 立即進入情境首頁
      $('#btnPrepStartNow').on('click', () => {
        stopPrepCountdown();
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'stage-intro',
          stage_idx: 0
        }).then(renderAll);
      });

      // 繼續上次進度 / 重新開始
      $('#btnResume').on('click', () => {
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'explore'
        }).then(renderAll);
      });

      $('#btnStartNew, #btnRestartComplete').on('click', () => {
        callApi({
          action: 'restart'
        }).then(renderAll);
      });

      // 情境首頁 -> 開始作答 / 返回上一步
      $('#btnStageGo').on('click', () => {
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'explore'
        }).then(renderAll);
      });

      // 共用單色圖標（第 4 顆）：返回上一步（適用於情境起始頁、問答頁、暫停頁與行動卡）
      $(document).on('click', '.btn-go-back', () => {
        stopPrepCountdown();
        if (!state) return;

        const hist = state.history || [];

        if (state.mode === 'paused') {
          callApi({
            action: 'set_mode',
            sess_uuid: state.sess_uuid,
            mode: 'explore'
          }).then(renderAll);
          return;
        }

        if (state.mode === 'complete') {
          if (hist.length > 0) {
            const lastQ = hist[hist.length - 1].q_code;
            callApi({
              action: 'rewind',
              sess_uuid: state.sess_uuid,
              target_q_code: lastQ
            }).then(renderAll);
          }
          return;
        }

        if (state.mode === 'stage-intro') {
          if (hist.length >= 2) {
            const prevQ = hist[hist.length - 2].q_code;
            callApi({
              action: 'rewind',
              sess_uuid: state.sess_uuid,
              target_q_code: prevQ
            }).then(renderAll);
          } else {
            callApi({
              action: 'set_mode',
              sess_uuid: state.sess_uuid,
              mode: 'prep',
              stage_idx: 0
            }).then(renderAll);
          }
          return;
        }

        if (state.mode === 'explore') {
          if (hist.length >= 2) {
            const prevQ = hist[hist.length - 2].q_code;
            callApi({
              action: 'rewind',
              sess_uuid: state.sess_uuid,
              target_q_code: prevQ
            }).then(renderAll);
          } else {
            callApi({
              action: 'set_mode',
              sess_uuid: state.sess_uuid,
              mode: 'stage-intro',
              stage_idx: state.stage_idx || 0
            }).then(renderAll);
          }
        }
      });


      // 問答送出 / 跳過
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

      // 暫停與恢復
      $('#btnResumeFromPause').on('click', () => {
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'explore'
        }).then(renderAll);
      });

      $('#btnReviewBack').on('click', () => {
        const hist = state.history || [];
        if (hist.length > 0) {
          const lastQ = hist[hist.length - 1].q_code;
          callApi({
            action: 'rewind',
            sess_uuid: state.sess_uuid,
            target_q_code: lastQ
          }).then(renderAll);
        }
      });

      // 共用單色圖標：音樂開/閉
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

      // 共用單色圖標：回到首頁
      $(document).on('click', '.btn-go-welcome, #btnGuideHomeIcon, #btnBackToCover', () => {
        stopPrepCountdown();
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'welcome'
        }).then(renderAll);
      });

      // 共用單色圖標：暫停休息
      $(document).on('click', '.btn-go-pause, #btnPause', () => {
        stopPrepCountdown();
        callApi({
          action: 'set_mode',
          sess_uuid: state.sess_uuid,
          mode: 'paused'
        }).then(renderAll);
      });

      // 下載我的向光小行動卡（直接下載已生成於 5sladmin/uploadFiles/asse/ 的圖檔）
      $('#btnDownloadActionCard').on('click', async function() {
        const $btn = $(this).prop('disabled', true);
        try {
          if (generatedCardUrl && generatedCardName) {
            triggerFileDownload(generatedCardUrl, generatedCardName);
          } else if (state) {
            await buildAndSaveActionCardImage(state, true);
          }
        } finally {
          $btn.prop('disabled', false);
        }
      });


    });
  </script>
</body>

</html>