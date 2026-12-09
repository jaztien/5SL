import { stageGuides } from '../content/stageGuides';
import { HeartLamp } from './HeartLamp';
import { StageProgress } from './StageProgress';
import { BrandIdentity } from './BrandIdentity';

type Props = {
  stageIndex: number;
  saveStatus?: string | null;
  onContinue: () => void;
  onBack: () => void;
  onPause: () => void;
};

export function StageIntro({ stageIndex, saveStatus, onContinue, onBack, onPause }: Props) {
  const guide = stageGuides[stageIndex] ?? stageGuides[0];

  return (
    <main className="stage-intro-main" data-stage={stageIndex}>
      <div className="stage-intro-topbar">
        <BrandIdentity />
        <div className="stage-intro-top-actions">
          <button className="text-button" onClick={onBack} type="button">{stageIndex === 0 ? '回到準備頁' : '返回上一階'}</button>
          <button className="text-button" onClick={onPause} type="button">暫停</button>
        </div>
      </div>
      <StageProgress activeIndex={stageIndex} />
      {saveStatus && <p className="vault-save-status" role="status">{saveStatus}</p>}
      <section className="stage-intro-card" aria-labelledby="stage-intro-title">
        <p className="stage-number">第 {guide.stageNumber} 階</p>
        <h1 id="stage-intro-title">{guide.name}</h1>
        <HeartLamp className="stage-intro-lamp" />
        <div className="stage-intro-copy">
          <p className="stage-opening">{guide.opening}</p>
          <p>{guide.description}</p>
          <p className="stage-quote">{guide.quote}</p>
        </div>
        <button className="button stage-button" onClick={onContinue} type="button">{guide.cta}</button>
      </section>
    </main>
  );
}
