<div class="container-fluid py-3">
  <!-- 頁首總覽卡片 -->
  <div class="card card-outline card-primary shadow-sm mb-4">
    <div class="card-header">
      <h3 class="card-title text-light fw-bold">
        <i class="bi bi-book-half me-2"></i>課程輔具與通用評測引擎 — 後台參數設定與操作手冊
      </h3>
      <div class="card-tools">
        <span class="badge text-bg-info">適用引擎：assess_engine.inc.php</span>
      </div>
    </div>
    <div class="card-body">
      <p class="text-muted mb-3">
        本系統採用<strong>「資料驅動（Data-Driven）」</strong>通用題庫引擎，無須修改 PHP 程式碼，僅透過後台設定題號、變數與 JSON 規則，即可建立多階段情境探索、動態帶入前題選項、條件跳題與專屬結算行動卡。
      </p>

      <!-- 核心檔案與媒體命名速查表 -->
      <div class="row g-3">
        <div class="col-md-6">
          <div class="p-3 bg-light border rounded-3 h-100">
            <h6 class="fw-bold text-dark mb-2"><i class="bi bi-diagram-3-fill text-primary me-1"></i>系統核心檔案架構</h6>
            <ul class="small mb-0 ps-3 lh-lg">
              <li><code>5sladmin/includeFiles/assess_guard.inc.php</code>：前台入口權限與次數守衛</li>
              <li><code>5sladmin/funcFiles/assess_engine.inc.php</code>：通用問答狀態機、跳題與行動卡生成引擎</li>
              <li><code>5sladmin/assess_detail.php</code>：後台評測主檔、情境、題庫編輯與 JSON 健檢</li>
              <li><code>5sladmin/sess_detail.php</code>：梯次單堂課次綁定與一鍵解鎖控制台</li>
            </ul>
          </div>
        </div>
        <div class="col-md-6">
          <div class="p-3 bg-light border rounded-3 h-100">
            <h6 class="fw-bold text-dark mb-2"><i class="bi bi-folder-check text-success me-1"></i>媒體與行動卡歸檔命名規則（<code>uploadFiles/asse/</code>）</h6>
            <ul class="small mb-0 ps-3 lh-lg">
              <li><strong>主檔背景圖 / 縮圖</strong>：<code>asseimg_{assess_id}_.jpg</code>、<code>_thumb.jpg</code></li>
              <li><strong>主檔背景音樂</strong>：<code>asseimg_{assess_id}_.mp3</code>（無階段音樂時自動沿用）</li>
              <li><strong>情境階段圖 / 音樂</strong>：<code>assestg_{stage_id}_.jpg</code>、<code>assestg_{stage_id}_.mp3</code></li>
              <li><strong>學員向光小行動卡</strong>：<code>assecard_{assess_id}_{sess_id}_{sess_uuid}_.jpg</code>（受身分驗證保護）</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- 手風琴式詳細參數手冊 -->
  <div class="accordion shadow-sm" id="assessManualAccordion">

    <!-- =====================================================================
         第一章：評測主檔參數設定 (fsl_assessments)
         ===================================================================== -->
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secMainAssess" aria-expanded="true">
          <span class="badge text-bg-primary me-2">1</span> 評測主檔參數與全域規則設定（fsl_assessments）
        </button>
      </h2>
      <div id="secMainAssess" class="accordion-collapse collapse show" data-bs-parent="#assessManualAccordion">
        <div class="accordion-body">
          <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm align-middle small">
              <thead class="table-light">
                <tr>
                  <th style="width: 190px;">參數欄位</th>
                  <th style="width: 110px;">格式</th>
                  <th>意義與作用說明</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><code>assess_code</code></td>
                  <td>英文大寫代碼</td>
                  <td>唯一識別碼（如 <code>DIAGNOSING_RUT</code>），用於前台網址與引擎載入對應題庫。</td>
                </tr>
                <tr>
                  <td><code>entry_q_code</code></td>
                  <td>題號字串</td>
                  <td>新場次啟動後進入的第一道題目代碼（例如 <code>L1-Q01</code>）。</td>
                </tr>
                <tr>
                  <td><code>complete_node</code></td>
                  <td>節點字串</td>
                  <td>代表探索結束的虛擬終點名稱（預設 <code>COMPLETE</code>）。當任何題目跳轉至此節點時，系統自動結算並產生行動卡。</td>
                </tr>
                <tr>
                  <td><code>transition_rules</code></td>
                  <td>JSON 物件</td>
                  <td><strong>跨階分流規則</strong>。用於處理虛擬中繼節點（如 <code>L2-Q06 -&gt; L3-ENTRY</code>），依據變數池（如 <code>primary_behavior</code>）導向不同分支題號。</td>
                </tr>
                <tr>
                  <td><code>conditional_routes</code></td>
                  <td>JSON 陣列</td>
                  <td><strong>上游條件跳題</strong>。當受測者到達某題時，若先前某題曾選過特定選項，強制改變下一題路徑。</td>
                </tr>
                <tr>
                  <td><code>system_controls</code></td>
                  <td>JSON 物件</td>
                  <td><strong>系統特殊控制與結算卡對應</strong>。可自訂「跳過對方視角按鈕」、變數顯示標籤，以及結算行動卡各欄位讀取的題號。</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-bold text-primary">範例 A：跨階分流規則（transition_rules）</label>
              <pre class="bg-dark text-warning p-3 rounded-3 small mb-0" style="max-height: 260px; overflow: auto;"><code>{
                "L3-S01 -&gt; L4-S01": "L4-S01",
                "L4-END -&gt; L5-Q01": "L5-Q01",
                "L2-Q06 -&gt; L3-ENTRY": {
                    "primary_behavior:A01": "L3-R01",
                    "primary_behavior:A02": "L3-R02",
                    "primary_behavior:A03": "L3-R03",
                    "default": "L3-R00"
                }
                }</code></pre>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-bold text-primary">範例 B：特殊控制與結算卡對應（system_controls）</label>
              <pre class="bg-dark text-warning p-3 rounded-3 small mb-0" style="max-height: 260px; overflow: auto;"><code>{
                "opponentPerspectiveSkip": {
                    "questionIds": ["L4-S01", "L4-P01"],
                    "label": "跳過對方視角",
                    "next": "L4-END"
                },
                "contextKeyLabels": {
                    "primary_emotion": "先前選擇的感受",
                    "primary_behavior": "先前選擇的反應"
                },
                "actionCardMapping": {
                    "perspective_q": "L4-END",
                    "branch_root_q": "L5-Q01",
                    "override_act_q": "L5-L05",
                    "timing_q": "L5-Q04",
                    "support_q": "L5-Q05",
                    "reminder_q": "L5-Q06"
                }
                }</code></pre>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- =====================================================================
         第二章：情境階段設定 (fsl_assess_stages)
         ===================================================================== -->
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secStages">
          <span class="badge text-bg-info me-2">2</span> 情境階段設定（fsl_assess_stages）
        </button>
      </h2>
      <div id="secStages" class="accordion-collapse collapse" data-bs-parent="#assessManualAccordion">
        <div class="accordion-body">
          <p class="small text-muted">每個評測可切分為多個情境階段（例如 5 個 Stages），前台頂部會自動依 <code>stage_sort</code> 等寬排列進度底線，並在跨入新階段時播放「雲霧溶解」情境起始頁。</p>
          <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle small mb-0">
              <thead class="table-light">
                <tr>
                  <th style="width: 180px;">參數欄位</th>
                  <th>意義與前台呈現位置</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><code>stage_title</code></td>
                  <td>階段短名稱（如「遇見」、「照見」），顯示於頂部進度軌與情境徽章。</td>
                </tr>
                <tr>
                  <td><code>stage_color</code></td>
                  <td>階段代表色（HEX 色碼，如 <code>#e8c97a</code>）。處於該階段或已完成時，頂部進度軌下粗線會亮起此顏色。</td>
                </tr>
                <tr>
                  <td><code>stage_opening</code></td>
                  <td>情境起始頁的主開場標題文字。</td>
                </tr>
                <tr>
                  <td><code>stage_desc</code> / <code>stage_quote</code></td>
                  <td>情境起始頁的引導描述內文與金句框（未填寫金句時自動隱藏金句框）。</td>
                </tr>
                <tr>
                  <td><code>stage_cta</code></td>
                  <td>情境起始頁底部呼吸按鈕文字（如「開始第一階探索」）。</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- =====================================================================
         第三章：題目與進階跳題變數設定 (fsl_assess_questions)
         ===================================================================== -->
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secQuestions">
          <span class="badge text-bg-warning me-2">3</span> 題目、變數記憶與進階跳題參數（fsl_assess_questions）
        </button>
      </h2>
      <div id="secQuestions" class="accordion-collapse collapse" data-bs-parent="#assessManualAccordion">
        <div class="accordion-body">
          <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm align-middle small">
              <thead class="table-light">
                <tr>
                  <th style="width: 190px;">參數欄位</th>
                  <th style="width: 110px;">格式</th>
                  <th>意義與設置方式</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><code>q_type</code></td>
                  <td><code>single</code> / <code>multi</code></td>
                  <td><code>single</code> 為單選題；<code>multi</code> 為複選題（前台會自動標記「第 1 順位、第 2 順位」）。</td>
                </tr>
                <tr>
                  <td><code>next_q_code</code></td>
                  <td>題號 / 虛擬節點</td>
                  <td>本題預設下一題代碼（例如 <code>L1-Q02</code>、<code>L3-ENTRY</code> 或 <code>COMPLETE</code>）。</td>
                </tr>
                <tr>
                  <td><code>save_single_as</code></td>
                  <td>變數名稱</td>
                  <td><strong>【關鍵】</strong>將本題選出的「單一代表選項代碼（如 <code>A01</code>）」存入變數池，供後續 <code>transition_rules</code> 分流或 <code>context_keys</code> 顯示。</td>
                </tr>
                <tr>
                  <td><code>save_as</code></td>
                  <td>變數名稱</td>
                  <td>將本題勾選的「完整選項代碼陣列（如 <code>["A01","A03"]</code>）」存入變數池。</td>
                </tr>
                <tr>
                  <td><code>primary_selection</code></td>
                  <td>模式字串</td>
                  <td>設為 <code>required_if_multiple</code> 時，若複選題勾選 ≥ 2 項，前台會跳出按鈕列要求學員指定 1 項「主要反應」並存入 <code>save_single_as</code>。</td>
                </tr>
                <tr>
                  <td><code>exclusive_options</code></td>
                  <td>JSON 陣列</td>
                  <td>互斥選項代碼（如 <code>["A08"]</code> 還不確定）。勾選此項時會自動清除其他選項；勾選其他選項時也會自動取消此項。</td>
                </tr>
                <tr>
                  <td><code>next_rules</code></td>
                  <td>JSON 物件</td>
                  <td><strong>條件式下一題規則</strong>（優先權高於預設 <code>next_q_code</code>）。支援依「實質選項數量」或「特定選項代碼」分流，亦可設定 <code>max_loop_next</code>。</td>
                </tr>
                <tr>
                  <td><code>options_from</code> &amp; <code>exclude_options</code></td>
                  <td>題號 + JSON 陣列</td>
                  <td>動態帶入上游某題已勾選的選項作為本題選項，並排除 <code>exclude_options</code>（如排除「不確定」）。若過濾後無選項則自動跳轉 <code>if_none_next</code>。</td>
                </tr>
                <tr>
                  <td><code>context_keys</code> &amp; <code>context_from</code></td>
                  <td>JSON 陣列</td>
                  <td>在題目上方顯示前答脈絡提示框。<code>context_keys</code> 讀取變數名（如 <code>["primary_emotion"]</code>）；<code>context_from</code> 直接讀取指定題號答案（如 <code>["L1-Q01"]</code>）。</td>
                </tr>
                <tr>
                  <td><code>intro_template</code></td>
                  <td>文字模板</td>
                  <td>題目前導引文，支援插入 <code>{{last_selected_text}}</code> 自動替換為上一題選擇的文字。</td>
                </tr>
                <tr>
                  <td><code>max_loop_attempts</code></td>
                  <td>整數（≥ 0）</td>
                  <td><strong>迴圈防呆次數上限</strong>。<code>0</code> = 不限制；<code>&gt; 0</code>（如 <code>2</code>）表示本題在同場次最多進入 2 次，第 3 次嘗試進入時強制跳出至 <code>next_rules.max_loop_next</code> 或預設下一題。</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-bold text-warning-emphasis">範例 A：複選題依有效選項數量分流（next_rules）</label>
              <pre class="bg-dark text-warning p-3 rounded-3 small mb-0" style="max-height: 220px; overflow: auto;"><code>{
                "multiple_substantive": "L2-Q03",
                "one_substantive": "L2-Q04",
                "uncertain": "L2-Q04"
                }</code></pre>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-bold text-warning-emphasis">範例 B：依特定選項分流 ＋ 迴圈超限逃生出口</label>
              <pre class="bg-dark text-warning p-3 rounded-3 small mb-0" style="max-height: 220px; overflow: auto;"><code>{
                "A01": "L3-DETAIL-A",
                "A02": "L3-DETAIL-B",
                "max_loop_next": "L4-S01"
                }</code></pre>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- =====================================================================
         第四章：課程輔具開通、次數與撤銷管理 SOP
         ===================================================================== -->
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button collapsed fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#secAuthSop">
          <span class="badge text-bg-success me-2">4</span> 課程輔具開通授權、次數規則與撤銷控管 SOP
        </button>
      </h2>
      <div id="secAuthSop" class="accordion-collapse collapse" data-bs-parent="#assessManualAccordion">
        <div class="accordion-body small">
          <div class="alert alert-warning py-2 mb-3">
            <i class="bi bi-shield-lock-fill me-1"></i>
            <strong>核心安全原則：</strong>所有課程輔具預設皆為「未解鎖鎖定」狀態，學員即使已購買課程，也必須由講師或管理員開通授權後才能啟動。
          </div>

          <div class="row g-3">
            <div class="col-md-4">
              <div class="p-3 border rounded-3 bg-light h-100">
                <h6 class="fw-bold text-dark"><i class="bi bi-1-circle-fill text-primary me-1"></i>使用次數上限規則（max_attempts）</h6>
                <ul class="ps-3 mb-0 lh-lg">
                  <li><strong><code>0</code>（預設）</strong>：代表<strong>無限次使用</strong>，學員完成後可隨時重新開始新探索。</li>
                  <li><strong><code>&gt; 0</code>（如 <code>1</code>, <code>3</code>）</strong>：限制該學員在此輔具的最大完成次數；未完成的進行中場次可隨時續接，不重複扣次。</li>
                </ul>
              </div>
            </div>
            <div class="col-md-4">
              <div class="p-3 border rounded-3 bg-light h-100">
                <h6 class="fw-bold text-dark"><i class="bi bi-2-circle-fill text-success me-1"></i>隨堂進度一鍵開通（sess_detail.php）</h6>
                <ol class="ps-3 mb-0 lh-lg">
                  <li>進入「課程梯次中控台」→ 切換至<strong>「Tab 2 課堂排課安排」</strong>。</li>
                  <li>點擊該堂課次列開啟編輯彈窗，選擇「搭配課程輔具」與「最高次數」。</li>
                  <li>選擇開通對象（<strong>梯次全員</strong>或<strong>僅已簽到/完課學員</strong>），點擊<strong>「一鍵開通」</strong>即自動發送通知並解鎖。</li>
                </ol>
              </div>
            </div>
            <div class="col-md-4">
              <div class="p-3 border rounded-3 bg-light h-100">
                <h6 class="fw-bold text-dark"><i class="bi bi-3-circle-fill text-danger me-1"></i>個別調整與撤銷鎖定（assess_detail.php）</h6>
                <ol class="ps-3 mb-0 lh-lg">
                  <li>進入評測明細頁的<strong>「Tab 4 作答場次與進度紀錄」</strong>。</li>
                  <li>可針對單一學員修改最高使用次數（<code>0</code> 為無限次）。</li>
                  <li>點擊<strong>「撤銷」</strong>按鈕可將場次設為 <code>sess_status = 0</code>，保留歷史紀錄並立即恢復前台鎖定遮罩。</li>
                </ol>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>
