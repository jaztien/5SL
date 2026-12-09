import { questionBank } from '../data/questionBank';

type Props = {
  activeIndex: number;
  completed?: boolean;
};

export function StageProgress({ activeIndex, completed = false }: Props) {
  return (
    <nav className="stage-progress" aria-label="五階探索進度">
      <ol className="stage-progress-list">
        {questionBank.stages.map((stage, index) => {
          const state = completed || index < activeIndex
            ? 'done'
            : index === activeIndex
              ? 'active'
              : 'future';
          const isCurrent = !completed && index === activeIndex;

          return (
            <li
              aria-current={isCurrent ? 'step' : undefined}
              className={`stage-step ${state}`}
              data-stage={index}
              key={stage.stage}
            >
              <span aria-hidden="true" className="stage-segment" />
              <span className="stage-label">{stage.stage_name}</span>
            </li>
          );
        })}
      </ol>
    </nav>
  );
}
