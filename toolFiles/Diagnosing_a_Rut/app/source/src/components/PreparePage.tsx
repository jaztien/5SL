import { HeartLamp } from './HeartLamp';

type Props = {
  onContinue: () => void;
  onBack: () => void;
};

export function PreparePage({ onContinue, onBack }: Props) {
  return (
    <main className="prepare-main">
      <section className="prepare-hero">
        <div>
          <p className="section-kicker">步步向光</p>
          <h1>開始探照之前</h1>
          <p className="prepare-lead">給自己一點時間，先把心裡的事情輕輕放下來，看一看、寫一寫，為接下來的探索做好準備。</p>
        </div>
        <HeartLamp className="prepare-lamp" />
      </section>

      <section className="privacy-note" aria-label="隱私提醒">
        <span className="privacy-icon" aria-hidden="true">⌾</span>
        <div>
          <h2>妳的故事，留在妳手中。</h2>
          <p>這是一段專屬於妳的自我探索。個人私密的生命故事，不需要輸入網站，請將想寫的事情，留在自己的筆記本或紙張上。</p>
        </div>
      </section>

      <section className="prepare-steps" aria-label="探照前的兩個步驟">
        <article className="prepare-step">
          <span className="step-number">01｜</span>
          <div>
            <h2>自由寫下來。</h2>
            <p>最近有什麼事，讓妳不舒服、不痛快、放不下、擔心或委屈？</p>
            <p>拿出紙筆，想到什麼就寫什麼，不必整理，也不必排列整齊。</p>
          </div>
        </article>
        <article className="prepare-step">
          <span className="step-number">02｜</span>
          <div>
            <h2>圈出一件事。</h2>
            <p>看看寫下的這些事情，從中圈出今天最想探索的一件事。</p>
            <p>不必急著解決，我們先陪妳慢慢看清楚。</p>
          </div>
        </article>
      </section>

      <p className="prepare-closing">準備好了，就帶著妳心裡的光，開始探照。</p>
      <div className="prepare-actions">
        <button className="text-button" onClick={onBack} type="button">回到首頁</button>
        <button className="button primary" onClick={onContinue} type="button">我已圈出一件事，開始探照</button>
      </div>
    </main>
  );
}
