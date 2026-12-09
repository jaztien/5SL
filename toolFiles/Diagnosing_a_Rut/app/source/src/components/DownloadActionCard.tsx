import { forwardRef } from 'react';
import type { ActionCardData } from '../engine/types';
import { HeartLamp } from './HeartLamp';

type Props = {
  data: ActionCardData;
};

type CardLineProps = {
  label: string;
  value: string | null;
  emphasis?: boolean;
};

function DownloadCardLine({ label, value, emphasis = false }: CardLineProps) {
  if (!value) return null;
  return (
    <div className={`download-card-line ${emphasis ? 'download-card-reminder' : ''}`}>
      <span>{label}</span>
      <strong>{value}</strong>
    </div>
  );
}

export const DownloadActionCard = forwardRef<HTMLDivElement, Props>(function DownloadActionCard({ data }, ref) {
  return (
    <article className="download-action-card" ref={ref} aria-hidden="true">
      <div className="download-card-aura aura-violet" />
      <div className="download-card-aura aura-gold" />
      <header className="download-card-header">
        <p>步步向光｜生命卡點探照燈</p>
        <HeartLamp className="download-card-lamp" alt="" />
      </header>
      <p className="download-card-kicker">向光小行動卡</p>
      <h1>我的向光小行動卡</h1>
      <p className="download-card-subtitle">留下一個此刻願意做的小選擇</p>
      <section className="download-card-results">
        <DownloadCardLine label="我帶走的發現" value={data.perspective} />
        <DownloadCardLine label={data.actionCategory ? `小行動｜${data.actionCategory}` : '小行動'} value={data.action} />
        <DownloadCardLine label="我可以需要" value={data.support} />
        <DownloadCardLine label="送給自己的提醒" value={data.reminder} emphasis />
      </section>
      <footer>
        <p>光，一直都在妳心裡。</p>
        <small>這張卡僅整理妳本次已選的答案，不替妳判定原因，也不代表客觀事實。</small>
      </footer>
    </article>
  );
});
