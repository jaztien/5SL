import { HeartLamp } from './HeartLamp';
import type { ActionCardData } from '../engine/types';

type Props = {
  data: ActionCardData;
};

type CardLineProps = {
  label: string;
  value: string | null;
  emphasis?: boolean;
};

function CardLine({ label, value, emphasis = false }: CardLineProps) {
  if (!value) return null;
  return (
    <div className={`action-card-line ${emphasis ? 'action-card-reminder' : ''}`}>
      <span>{label}</span>
      <strong>{value}</strong>
    </div>
  );
}

export function ActionCard({ data }: Props) {
  return (
    <section className="action-card" aria-labelledby="action-card-title">
      <header className="action-card-heading">
        <div>
          <p className="eyebrow">向光小行動卡</p>
          <h2 id="action-card-title">留下一個此刻願意做的小選擇</h2>
        </div>
        <HeartLamp className="action-card-lamp" />
      </header>
      <CardLine label="我帶走的發現" value={data.perspective} />
      <CardLine label={data.actionCategory ? `小行動｜${data.actionCategory}` : '小行動'} value={data.action} />
      <CardLine label="我可以需要" value={data.support} />
      <CardLine label="送給自己的提醒" value={data.reminder} emphasis />
    </section>
  );
}
