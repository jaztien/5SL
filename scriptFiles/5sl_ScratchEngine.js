/* ==========================================================================
   🏆【5SL 工業級通用型 3D 刮刮樂物理動畫粒子與樣板旗艦引擎 - 獨立外連定型體】
   🎯 檔案名稱：scriptFiles/5sl_ScratchEngine.js
   ========================================================================== */
$(function() {
    class FslScratchEffectEngine {
        constructor() {
            this.canvas          = document.getElementById('fslParallaxCanvas');
            this.ctx             = this.canvas ? this.canvas.getContext('2d') : null;
            this.animId          = null;
            this.particles       = [];
            this.intervalId      = null;
            this.isRevealed      = false;
            this.isScratchLocked = false;
            this.isDrawing       = false;
            this.lastPoint       = null;
            this.strokeCount     = 0;

            this.resizeBound = this.resize.bind(this);
        }

        /**
         * 🎯 智慧型刮刮樂卡片 HTML 樣板生成器 (Template Factory)
         */
        createScratchTemplate(data) {
            const config = $.extend({
                bgUrl:      '', // 整張外框卡片背景圖（選填）
                foilBgUrl:  '', // 刮刮區「表層塗層」可隨時替換的背景圖（留空則使用香檳金箔漸層）
                prizeBgUrl: '', // 刮開後「底層獎項區」可隨時替換的背景圖（選填）
                topBadge:   '★ FIFTH SEASON LUCKY SCRATCH ★',
                title:      'LUCKY PRIZE',
                subTitle:   '人生第五季專屬禮遇刮刮卡',
                points:     '500',
                unit:       'PTS',
                prizeLabel: '恭喜獲得專屬紅利點數購物金！',
                coverTitle: '✦ 刮開塗層 揭曉大獎 ✦',
                coverSub:   '滑鼠或手指來回刮除'
            }, data);

            const prizeBgStyle = config.prizeBgUrl ? `background-image: url('${config.prizeBgUrl}');` : '';
            const prizeBgCls   = config.prizeBgUrl ? 'has-prize-bg' : '';

            return `
                <div data-fsl-bg="${config.bgUrl}"
                     data-foil-bg="${config.foilBgUrl}"
                     data-cover-title="${config.coverTitle}"
                     data-cover-sub="${config.coverSub}"
                     style="width:100%; height:100%; display:flex; flex-direction:column; justify-content:space-between; align-items:center;">
                    <div class="w-100">
                        <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill mb-1" style="font-size:0.7rem; letter-spacing:1px;">${config.topBadge}</span>
                        <h4 class="fw-bold text-white mb-0" style="font-family:'Montserrat'; letter-spacing: 2px;">${config.title}</h4>
                        <p class="text-white-50 m-0" style="font-size: 0.78rem;">${config.subTitle}</p>
                    </div>

                    <!-- 加大型中央刮刮區（佔整張卡片 2/3 以上） -->
                    <div class="fsl-scratch-foil-box">
                        <div class="fsl-scratch-prize-underlay ${prizeBgCls}" id="fslScratchPrizeUnderlay" style="${prizeBgStyle}">
                            <div class="text-warning display-5 mb-2"><i class="bi bi-gift-fill"></i></div>
                            <div style="font-size: 3.2rem; color: #ffc107; font-weight: 900; line-height: 1;">
                                ${config.points} <span style="font-size: 1.35rem;">${config.unit}</span>
                            </div>
                            <div class="text-white small fw-bold mt-2">${config.prizeLabel}</div>
                        </div>
                        <canvas class="fsl-scratch-foil-canvas" id="fslScratchFoilCanvas"></canvas>
                    </div>

                    <!-- 底部引導提示 -->
                    <div id="fslScratchFooterHint" class="text-warning fw-bold text-center w-100" style="font-size: 0.82rem; letter-spacing: 1.2px;">
                        <i class="bi bi-hand-index-thumb-fill me-1"></i> <span id="fslScratchPctText">請刮開上方塗層（已刮除 0%）</span>
                    </div>
                </div>
            `;
        }

        /**
         * 🚀 核心觸發方法
         */
        trigger(config) {
            const self = this;
            const settings = $.extend({
                contentSource: '',
                theme:         'celebration',
                threshold:     48,
                brushSize:     26,
                onReveal:      function() {},
                onConfirm:     function(close) { close(); }
            }, config);

            if (!this.canvas || !this.ctx) return;

            this.isRevealed      = false;
            this.isScratchLocked = false;
            this.isDrawing       = false;
            this.lastPoint       = null;
            this.strokeCount     = 0;

            if (this.animId) { window.cancelAnimationFrame(this.animId); this.animId = null; }
            if (this.intervalId) { clearInterval(this.intervalId); this.intervalId = null; }
            this.particles = [];
            this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

            const $slot = $('#fslDynamicContentSlot');
            $slot.empty();

            let customBgStyle = '';
            const bgMatch = settings.contentSource.match(/data-fsl-bg=["']([^"']+)["']/);
            if (bgMatch && bgMatch[1]) {
                customBgStyle = `background-image: url('${bgMatch[1]}') !important;`;
            }

            const innerHTML = `
                <div class="fsl-fast-spin-pop">
                    <div class="fsl-scratch-card-epic" id="fslScratchEpicCard" style="${customBgStyle}">
                        <div style="position:relative; z-index:5; width:100%; height:100%;">${settings.contentSource}</div>
                    </div>
                </div>`;
            $slot.html(innerHTML);

            // 階段 1：鎖定舞台燈光為靜態不動（is-scratch-standby）
            const $modal = $('#couponGiftModal');
            $modal.addClass('show is-scratch-standby');

            if (!$('#fslCloseCouponBtn').length) {
                $modal.append('<button type="button" class="fsl-close-stage-btn" id="fslCloseCouponBtn" aria-label="關閉卡片"><i class="bi bi-x-lg"></i></button>');
            }

            this.resize();
            $(window).off('resize.fslScratch', this.resizeBound).on('resize.fslScratch', this.resizeBound);

            setTimeout(() => {
                self.bindScratchCanvas(settings);
            }, 250);

            // 階段 3：僅當已揭曉且完全放開滑鼠超過 300ms 後，全新點擊卡片才觸發領獎彈窗
            $(document)
                .off('click.fslScratch')
                .on('click.fslScratch', '#fslScratchEpicCard', function(e) {
                    if (!self.isRevealed || self.isScratchLocked) return;
                    e.preventDefault();
                    settings.onConfirm(() => self.close());
                });
        }

        /**
         * 🎨 繪製刮刮區塗層（優先使用自訂圖片 foilBgUrl，失敗或未設時使用香檳金箔）
         */
        paintFoilLayer(fCtx, width, height, foilBgUrl, coverTitle, coverSub) {
            const drawLabels = (isPhoto) => {
                if (isPhoto) {
                    fCtx.fillStyle = 'rgba(0, 0, 0, 0.28)';
                    fCtx.fillRect(0, 0, width, height);
                }
                fCtx.fillStyle    = isPhoto ? '#ffffff' : 'rgba(22, 24, 27, 0.88)';
                fCtx.font         = 'bold 18px "Noto Sans TC", sans-serif';
                fCtx.textAlign    = 'center';
                fCtx.textBaseline = 'middle';
                if (isPhoto) {
                    fCtx.shadowColor = 'rgba(0,0,0,0.85)';
                    fCtx.shadowBlur  = 8;
                }
                fCtx.fillText(coverTitle, width / 2, height / 2 - 12);

                fCtx.fillStyle = isPhoto ? 'rgba(255, 235, 160, 0.95)' : 'rgba(22, 24, 27, 0.68)';
                fCtx.font      = '13px "Noto Sans TC", sans-serif';
                fCtx.fillText(coverSub, width / 2, height / 2 + 15);
                fCtx.shadowBlur = 0;
            };

            const drawDefaultGold = () => {
                fCtx.globalCompositeOperation = 'source-over';
                const grad = fCtx.createLinearGradient(0, 0, width, height);
                grad.addColorStop(0,    '#b8860b');
                grad.addColorStop(0.35, '#f6d365');
                grad.addColorStop(0.65, '#ffd54f');
                grad.addColorStop(1,    '#996515');
                fCtx.fillStyle = grad;
                fCtx.fillRect(0, 0, width, height);

                fCtx.strokeStyle = 'rgba(255, 255, 255, 0.22)';
                fCtx.lineWidth   = 1;
                for (let i = -height; i < width + height; i += 14) {
                    fCtx.beginPath();
                    fCtx.moveTo(i, 0);
                    fCtx.lineTo(i + height, height);
                    fCtx.stroke();
                }
                drawLabels(false);
            };

            if (!foilBgUrl) {
                drawDefaultGold();
                return;
            }

            const img = new Image();
            img.crossOrigin = 'anonymous';
            img.onload = () => {
                if (this.isRevealed) return;
                fCtx.globalCompositeOperation = 'source-over';
                const scale = Math.max(width / img.width, height / img.height);
                const dw    = img.width * scale;
                const dh    = img.height * scale;
                const dx    = (width - dw) / 2;
                const dy    = (height - dh) / 2;
                fCtx.drawImage(img, dx, dy, dw, dh);
                drawLabels(true);
            };
            img.onerror = () => drawDefaultGold();
            img.src = foilBgUrl;
        }

        /**
         * 🖼️ 隨時動態抽換刮刮區「塗層背景圖」與「底層獎項背景圖」
         */
        setFoilBackground(newFoilUrl, newPrizeUrl = '') {
            const foilEl = document.getElementById('fslScratchFoilCanvas');
            if (foilEl && !this.isRevealed) {
                const $meta      = $('#fslScratchEpicCard [data-cover-title]');
                const coverTitle = $meta.attr('data-cover-title') || '✦ 刮開塗層 揭曉大獎 ✦';
                const coverSub   = $meta.attr('data-cover-sub')   || '滑鼠或手指來回刮除';
                const fCtx       = foilEl.getContext('2d', { willReadFrequently: true });
                this.paintFoilLayer(fCtx, foilEl.width, foilEl.height, newFoilUrl, coverTitle, coverSub);
            }
            if (newPrizeUrl !== '') {
                $('#fslScratchPrizeUnderlay')
                    .addClass('has-prize-bg')
                    .css('background-image', `url('${newPrizeUrl}')`);
            }
        }

        bindScratchCanvas(settings) {
            const self   = this;
            const foilEl = document.getElementById('fslScratchFoilCanvas');
            if (!foilEl) return;

            const $meta      = $('#fslScratchEpicCard [data-cover-title]');
            const foilBgUrl  = $meta.attr('data-foil-bg')    || '';
            const coverTitle = $meta.attr('data-cover-title') || '✦ 刮開塗層 揭曉大獎 ✦';
            const coverSub   = $meta.attr('data-cover-sub')   || '滑鼠或手指來回刮除';

            const rect    = foilEl.parentElement.getBoundingClientRect();
            const width   = Math.max(220, Math.round(rect.width));
            const height  = Math.max(240, Math.round(rect.height));
            foilEl.width  = width;
            foilEl.height = height;

            const fCtx = foilEl.getContext('2d', { willReadFrequently: true });
            this.paintFoilLayer(fCtx, width, height, foilBgUrl, coverTitle, coverSub);

            const getPos = (evt) => {
                const r = foilEl.getBoundingClientRect();
                return { x: evt.clientX - r.left, y: evt.clientY - r.top };
            };

            const erase = (p1, p2) => {
                fCtx.globalCompositeOperation = 'destination-out';
                fCtx.lineCap   = 'round';
                fCtx.lineJoin  = 'round';
                fCtx.lineWidth = settings.brushSize * 2;
                fCtx.beginPath();
                fCtx.moveTo(p1.x, p1.y);
                fCtx.lineTo(p2.x, p2.y);
                fCtx.stroke();

                fCtx.beginPath();
                fCtx.arc(p2.x, p2.y, settings.brushSize, 0, Math.PI * 2);
                fCtx.fill();
            };

            const checkReveal = () => {
                if (self.isRevealed) return;
                const data = fCtx.getImageData(0, 0, width, height).data;
                let cleared = 0;
                let sampled = 0;
                for (let i = 3; i < data.length; i += 64) {
                    sampled++;
                    if (data[i] < 128) cleared++;
                }
                const pct = sampled > 0 ? Math.round((cleared / sampled) * 100) : 0;
                $('#fslScratchPctText').text(`請刮開上方塗層（已刮除 ${pct}%）`);

                if (pct >= settings.threshold) {
                    self.isRevealed = true;
                    self.isDrawing  = false;
                    foilEl.classList.add('is-revealed');

                    $('#couponGiftModal').removeClass('is-scratch-standby');
                    $('#fslScratchEpicCard').addClass('is-celebrating');
                    $('#fslScratchFooterHint')
                        .addClass('fsl-click-hint-pulse')
                        .html('<i class="bi bi-hand-index-thumb-fill me-1"></i> 【 恭喜中獎！點我領取大獎 】');

                    // 🔊【音效觸發點 2】：刮刮卡刮開達標、全開漂浮與煙火彩帶瞬間播放音效
                    if (window.fslPrizeAudio) {
                        window.fslPrizeAudio.play(settings.soundUrl || '');
                    }
                        
                    self.initParticles(settings.theme);
                    const renderLoop = () => {
                        self.render();
                        self.animId = window.requestAnimationFrame(renderLoop);
                    };
                    renderLoop();

                    if (typeof settings.onReveal === 'function') {
                        settings.onReveal();
                    }
                }
            };

            foilEl.onpointerdown = (e) => {
                if (self.isRevealed) return;
                e.stopPropagation();
                self.isDrawing       = true;
                self.isScratchLocked = true;
                foilEl.setPointerCapture(e.pointerId);
                self.lastPoint = getPos(e);
                erase(self.lastPoint, self.lastPoint);
            };

            foilEl.onpointermove = (e) => {
                if (!self.isDrawing || self.isRevealed) return;
                e.stopPropagation();
                const cur = getPos(e);
                erase(self.lastPoint || cur, cur);
                self.lastPoint = cur;
                self.strokeCount++;
                if (self.strokeCount % 5 === 0) checkReveal();
            };

            const releaseScratchLock = () => {
                if (!self.isDrawing && !self.isScratchLocked) return;
                self.isDrawing = false;
                self.lastPoint = null;
                checkReveal();
                setTimeout(() => {
                    self.isScratchLocked = false;
                }, 300);
            };

            foilEl.onpointerup = foilEl.onpointercancel = (e) => {
                e.stopPropagation();
                releaseScratchLock();
            };

            $(window).off('pointerup.fslScratch mouseup.fslScratch').on('pointerup.fslScratch mouseup.fslScratch', releaseScratchLock);
        }

        resize() {
            if (this.canvas) {
                this.canvas.width  = window.innerWidth;
                this.canvas.height = window.innerHeight;
            }
        }

        initParticles(theme) {
            if (this.intervalId) {
                clearInterval(this.intervalId);
                this.intervalId = null;
            }
            this.particles = [];

            const w = this.canvas.width;
            const h = this.canvas.height;
            const colors = theme === 'celebration'
                ? ['#ffc107', '#ff5722', '#e91e63', '#00bcd4', '#4caf50', '#ffffff']
                : ['#ffc107', '#ffe082', '#fff8e1', '#ffd54f', '#ffb300'];

            const self = this;
            if (theme === 'celebration') {
                this.burstFirework(w * 0.2, h * 0.3, colors);
                this.burstFirework(w * 0.8, h * 0.25, colors);
                this.burstFirework(w * 0.5, h * 0.4, colors);
                this.intervalId = setInterval(() => {
                    self.burstFirework(Math.random() * w, Math.random() * (h * 0.5), colors);
                }, 700);
            }

            const count = theme === 'stardust' ? 150 : 65;
            for (let i = 0; i < count; i++) {
                this.particles.push(this.createDropdownParticle(w, h, theme, colors));
            }
        }

        burstFirework(x, y, colors) {
            for (let i = 0; i < 50; i++) {
                this.particles.push({
                    x: x,
                    y: y,
                    type: 'firework',
                    color: colors[Math.floor(Math.random() * colors.length)],
                    angle: Math.random() * Math.PI * 2,
                    speed: Math.random() * 7 + 4,
                    radius: Math.random() * 2.5 + 1.2,
                    alpha: 1,
                    decay: Math.random() * 0.018 + 0.012
                });
            }
        }

        createDropdownParticle(w, h, theme, colors) {
            return {
                x: Math.random() * w,
                y: Math.random() * -h,
                type: theme === 'celebration' ? 'ribbon' : 'dot',
                color: colors[Math.floor(Math.random() * colors.length)],
                w: Math.random() * 6 + 4,
                h: Math.random() * 12 + 6,
                radius: Math.random() * 2.5 + 1,
                speedY: theme === 'celebration' ? (Math.random() * 0.6 + 0.65) : (Math.random() * 2 + 1.5),
                speedX: Math.random() * 0.8 - 0.4,
                rotation: Math.random() * 360,
                rotSpeed: Math.random() * 2 - 1,
                theme: theme
            };
        }

        render() {
            this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
            const w = this.canvas.width;
            const h = this.canvas.height;

            for (let i = this.particles.length - 1; i >= 0; i--) {
                let p = this.particles[i];
                if (p.type === 'firework') {
                    p.x += Math.cos(p.angle) * p.speed;
                    p.y += Math.sin(p.angle) * p.speed + 0.16;
                    p.alpha -= p.decay;

                    this.ctx.save();
                    this.ctx.globalAlpha = p.alpha;
                    this.ctx.beginPath();
                    this.ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
                    this.ctx.fillStyle = p.color;
                    this.ctx.fill();
                    this.ctx.restore();

                    if (p.alpha <= 0) this.particles.splice(i, 1);
                } else {
                    p.y += p.speedY;
                    p.x += p.speedX;
                    if (p.type === 'ribbon') {
                        p.rotation += p.rotSpeed;
                        this.ctx.save();
                        this.ctx.translate(p.x, p.y);
                        this.ctx.rotate(p.rotation * Math.PI / 180);
                        this.ctx.fillStyle = p.color;
                        this.ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                        this.ctx.restore();
                    } else {
                        this.ctx.beginPath();
                        this.ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
                        this.ctx.fillStyle = p.color;
                        this.ctx.fill();
                    }
                    if (p.y > h) {
                        this.particles[i] = this.createDropdownParticle(w, h, p.theme, [p.color]);
                        this.particles[i].y = -20;
                    }
                }
            }
        }

        close() {
            $('#couponGiftModal').removeClass('show is-scratch-standby');
            if (this.animId) {
                window.cancelAnimationFrame(this.animId);
                this.animId = null;
            }
            if (this.intervalId) {
                clearInterval(this.intervalId);
                this.intervalId = null;
            }
            $(window).off('resize.fslScratch pointerup.fslScratch mouseup.fslScratch');
            $(document).off('click.fslScratch');

            if (window.fslPrizeAudio) window.fslPrizeAudio.stop();
            
            setTimeout(() => {
                $('#fslDynamicContentSlot').empty();
                this.particles = [];
                if (this.ctx) this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
            }, 350);
        }
    }

    window.fslScratchEngine = new FslScratchEffectEngine();
});
