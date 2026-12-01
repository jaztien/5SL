<?php
// 宣告為內頁身分，隱藏首頁全螢幕大焦點圖
$current_page = 'scratch';
include_once '5sl_include_header.php';
?>

<link rel="stylesheet" href="./cssFiles/5sl_ScratchEngine.css?t=<?php echo time(); ?>">

<div class="container my-5 py-4" style="max-width: 920px;">



    <div class="fsl-scratch-card" id="fslDailyScratchCard">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="badge bg-warning text-dark fw-bold px-3 py-1 rounded-pill">
                <i class="bi bi-stars me-1"></i>FIFTH SEASON LUCKY SCRATCH
            </span>
            <span class="small text-warning-emphasis" id="scratchProgressHint">請刮開下方金箔</span>
        </div>

        <div class="fsl-scratch-stage">
            <!-- 底層獎項視覺（刮開後揭曉） -->
            <div class="fsl-scratch-prize-layer">
                <div class="text-warning fs-2 mb-1" id="scratchPrizeIcon"><i class="bi bi-gift-fill"></i></div>
                <div class="small text-white-50 mb-1" id="scratchPrizeSub">恭喜獲得專屬禮遇</div>
                <h4 class="fw-bold text-warning mb-1" id="scratchPrizeTitle">載入獎項中...</h4>
                <span class="badge bg-dark border border-warning text-warning font-monospace mt-1" id="scratchPrizeCode"></span>
            </div>

            <!-- 表層金箔刮刮畫布 -->
            <canvas class="fsl-scratch-canvas" id="fslScratchCanvas"></canvas>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-2 pt-1 small text-white-50">
            <span><i class="bi bi-hand-index-thumb me-1 text-warning"></i>支援滑鼠或手指滑動刮除</span>
            <button type="button" class="btn btn-link btn-sm text-warning p-0 text-decoration-none d-none" id="btnScratchInstantReveal">
                直接全部揭曉
            </button>
        </div>
    </div>






</div>

<?php include_once '5sl_include_footer.php'; ?>
<script src="./scriptFiles/5sl_ScratchEngine.js?t=<?php echo time(); ?>"></script>
<script>
    // 頁面載入後初始化範例
    $(function() {

        const scratchHTML = window.fslScratchEngine.createScratchTemplate({
            foilBgUrl: '', // 刮刮區表面可隨時替換的圖片（留空則用香檳金箔）
            prizeBgUrl: 'imageFiles/test/fox.jpg', // 刮開後獎項區底圖（選填）
            points: '500',
            unit: 'PTS',
            title: 'LUCKY SCRATCH!',
            subTitle: '人生第五季・每日幸運刮刮樂',
            prizeLabel: '恭喜獲得 500 PTS 紅利點數！'
        });

        window.fslScratchEngine.trigger({
            contentSource: scratchHTML,
            theme: 'celebration',
            threshold: 70,
            onConfirm: function(closeStage) {
                fslAlert('🎉 恭喜獲得 500 PTS！', '專屬紅利點數已成功發放到您的會員帳戶！', 'success', '開心收下');
                $(document).one('click', '#fslConfirmYes', function() {
                    closeStage();
                });
            }
        });

        // 之後任何時刻也可直接抽換背景圖：
        // window.fslScratchEngine.setFoilBackground('imageFiles/new_cover.jpg', 'imageFiles/new_prize.jpg');


    });
</script>