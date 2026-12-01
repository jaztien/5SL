/* ==========================================================================
   🚀 工業級幸運大轉盤核心類別引擎 (FslPremiumLotteryWheel - 資料庫動態與待開獎雙模版)
   ========================================================================== */
$(function () {
  class FslPremiumLotteryWheel {
    constructor() {
      this.canvas = document.getElementById("fslLotteryCanvas");
      this.ctx = this.canvas ? this.canvas.getContext("2d") : null;
      this.isSpinning = false;
      this.pendingCtx = null; // 存放來自 grec_status = 4 的待開獎資訊

      const cfg = window.fslWheelConfig || {};
      this.keycode = cfg.keycode || "LUCKY_WHEEL_2026";
      this.isLoggedIn = !!cfg.isLoggedIn;
      this.awards =
        Array.isArray(cfg.awards) && cfg.awards.length > 0
          ? cfg.awards
          : [
              {
                slot: 1,
                name: "300 PTS 紅利",
                color: "#ffc107",
                text: "#121316",
              },
              { slot: 2, name: "再接再厲", color: "#2b3035", text: "#ffffff" },
            ];

      if (this.canvas) this.initWheel();
    }

    initWheel() {
      if (!this.canvas || !this.ctx) return;
      this.canvas.width = 400;
      this.canvas.height = 400;
      const numSectors = Math.max(1, this.awards.length);
      const arcAngle = (Math.PI * 2) / numSectors;
      const radius = 200;

      this.ctx.clearRect(0, 0, 400, 400);

      for (let i = 0; i < numSectors; i++) {
        const angle = i * arcAngle;
        this.ctx.beginPath();
        this.ctx.arc(200, 200, radius, angle, angle + arcAngle);
        this.ctx.lineTo(200, 200);
        this.ctx.fillStyle =
          this.awards[i].color || (i % 2 === 0 ? "#ffc107" : "#2b3035");
        this.ctx.fill();

        this.ctx.lineWidth = 2;
        this.ctx.strokeStyle = "rgba(255, 193, 7, 0.25)";
        this.ctx.stroke();

        this.ctx.save();
        this.ctx.translate(200, 200);
        this.ctx.rotate(angle + arcAngle / 2);
        this.ctx.textAlign = "right";
        this.ctx.textBaseline = "middle";
        this.ctx.fillStyle =
          this.awards[i].text || (i % 2 === 0 ? "#121316" : "#ffffff");
        this.ctx.font = "bold 14px 'Montserrat', 'Noto Sans TC', sans-serif";
        this.ctx.fillText(this.awards[i].name || "", radius - 35, 0);
        this.ctx.restore();
      }
    }

    /**
     * 🎯 從「我的禮品櫃 (grec_status = 4)」開啟幸運大轉盤
     */
    openPendingDraw(grecId, lotTitle, wonItem, allSlots, onClaimConfirm) {
      this.pendingCtx = {
        grecId: grecId,
        lotTitle: lotTitle,
        wonItem: wonItem,
        onClaimConfirm: onClaimConfirm,
      };

      if (Array.isArray(allSlots) && allSlots.length > 0) {
        this.awards = allSlots.map((sr, idx) => {
          const bg = sr.loti_color || (idx % 2 === 0 ? "#ffc107" : "#2b3035");
          const txt =
            bg.toLowerCase().trim() === "#ffc107" ? "#121316" : "#ffffff";
          return {
            slot: parseInt(sr.loti_slot_order, 10) || idx + 1,
            name: sr.loti_label || sr.gift_title || "專屬禮遇",
            color: bg,
            text: txt,
          };
        });
        this.initWheel();
      }

      $("#fslGlobalWheelPanel").fadeIn(300);
    }

    spin() {
      if (this.isSpinning) return;

      if (!this.isLoggedIn) {
        alert("請先登入 Fifth Season Life 會員帳號，即可轉動幸運大轉盤！");
        window.location.href = "login";
        return;
      }

      this.isSpinning = true;
      const self = this;
      const $canvas = $("#fslLotteryCanvas");

      // 模式 A：來自「我的禮品櫃」待開獎紀錄 (grec_status = 4)
      if (this.pendingCtx) {
        const pCtx = this.pendingCtx;
        this.pendingCtx = null;

        const wonSlot = parseInt(pCtx.wonItem.loti_slot_order, 10);
        let awardIndex = self.awards.findIndex((a) => a.slot === wonSlot);
        if (awardIndex < 0) awardIndex = 0;

        const numSectors = self.awards.length;
        const sectorDegrees = 360 / numSectors;
        const targetDegrees =
          2880 + (270 - (awardIndex * sectorDegrees + sectorDegrees / 2));

        $canvas.css({
          transition: "transform 5.2s cubic-bezier(0.25, 1, 0.3, 1.1)",
          transform: `rotate(${targetDegrees}deg)`,
        });

        setTimeout(() => {
          $canvas.css({
            transition: "transform 0s",
            transform: `rotate(${targetDegrees % 360}deg)`,
          });
          self.isSpinning = false;
          $("#fslGlobalWheelPanel").fadeOut(300);

          // 🔊【音效觸發點 3】：輪盤停止、跳出獲獎卡片瞬間播放音效
          if (window.fslPrizeAudio) {
            window.fslPrizeAudio.play();
          }

          if (window.fslEpicEngine) {
            window.fslEpicEngine.trigger({
              contentType: "html",
              contentSource: window.fslEpicEngine.createCouponTemplate({
                bgUrl: "",
                points: String(
                  pCtx.wonItem.disp_val || pCtx.wonItem.loti_label,
                ),
                unit: pCtx.wonItem.disp_unit || "LUCKY PRIZE",
                title: "LUCKY DRAW WINNER!",
                subTitle: `恭喜抽中「${pCtx.wonItem.gift_title || pCtx.wonItem.loti_label}」`,
                label: "★ 點擊下方按鈕立即領收並存入您的帳戶 ★",
              }),
              theme: "celebration",
              onConfirm: function (closeStage) {
                if (typeof pCtx.onClaimConfirm === "function") {
                  pCtx.onClaimConfirm(closeStage);
                } else {
                  closeStage();
                }
              },
            });
          }
        }, 5250);
        return;
      }

      // 模式 B：直接點擊轉盤即時抽獎 (act_draw_lottery)
      if (window.fslLoader) fslLoader.show();

      $.post(
        "./funcFiles/5sl_act_member.php",
        {
          action: "act_draw_lottery",
          lot_keycode: self.keycode,
          auto_claim: 0,
        },
        function (res) {
          if (window.fslLoader) fslLoader.hide();

          if (res.success !== 1) {
            self.isSpinning = false;
            alert(res.message || "目前無法參加抽獎，請稍後再試。");
            return;
          }

          const wonSlot = parseInt(res.slot_order, 10);
          let awardIndex = self.awards.findIndex((a) => a.slot === wonSlot);
          if (awardIndex < 0) awardIndex = 0;

          const numSectors = self.awards.length;
          const sectorDegrees = 360 / numSectors;
          const targetDegrees =
            2880 + (270 - (awardIndex * sectorDegrees + sectorDegrees / 2));

          $canvas.css({
            transition: "transform 5.2s cubic-bezier(0.25, 1, 0.3, 1.1)",
            transform: `rotate(${targetDegrees}deg)`,
          });

          setTimeout(() => {
            $canvas.css({
              transition: "transform 0s",
              transform: `rotate(${targetDegrees % 360}deg)`,
            });
            self.isSpinning = false;
            $("#fslGlobalWheelPanel").fadeOut(300);

            if (window.fslPrizeAudio) {
              window.fslPrizeAudio.play();
            }

            fslEpicEngine.trigger({
              contentType: "html",
              contentSource: fslEpicEngine.createCouponTemplate({
                bgUrl: "",
                points: res.loti_label,
                unit: "LUCKY PRIZE",
                title: "LUCKY DRAW WINNER!",
                subTitle: `恭喜抽中「${res.gift_title}」`,
                label: "★ 點擊下方按鈕立即領收並存入您的帳戶 ★",
              }),
              theme: "celebration",
              onConfirm: function (close) {
                if (res.grec_id && res.grec_id > 0) {
                  $.post(
                    "./funcFiles/5sl_act_member.php",
                    {
                      action: "act_claim_gift",
                      grec_id: res.grec_id,
                    },
                    function (claimRes) {
                      close();
                      if (claimRes.success === 1) {
                        alert(claimRes.message);
                        if (
                          window.location.pathname.indexOf("member/gifts") !==
                          -1
                        ) {
                          window.location.reload();
                        }
                      }
                    },
                    "json",
                  );
                } else {
                  close();
                }
              },
            });
          }, 5250);
        },
        "json",
      ).fail(function () {
        if (window.fslLoader) fslLoader.hide();
        self.isSpinning = false;
        alert("網路連線異常，請稍後再試。");
      });
    }
  }

  const lotteryWheelInstance = new FslPremiumLotteryWheel();
  window.fslLotteryWheel = lotteryWheelInstance;
  window["fslLotteryWheel"] = lotteryWheelInstance;
  $(document)
    .off("click.fslWheel")
    .on("click.fslWheel", "#fslWheelStartBtn", function (e) {
      e.preventDefault();
      if (window.fslLotteryWheel) {
        window.fslLotteryWheel.spin();
      }
    });
  $(document)
    .off("click", "#fslCloseWheelBtn")
    .on("click", "#fslCloseWheelBtn", function (e) {
      e.preventDefault();
      e.stopPropagation();
      $("#fslConfirmAlertMask").addClass("show");
    });
});
