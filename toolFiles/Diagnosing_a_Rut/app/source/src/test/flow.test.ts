import { describe, expect, it } from 'vitest';
import {
  approvedOverrides,
  findQuestion,
  questionBank,
  sourceBank,
  validateQuestionBank,
} from '../data/questionBank';
import {
  COMPLETE_NODE,
  buildActionCardData,
  getAnswerText,
  getContextItems,
  getIntroText,
  getOpponentPerspectiveSkip,
  getVisibleOptions,
  rewindSession,
  hasOpponentPerspectiveSkip,
  resolveNext,
} from '../engine/flow';
import type { AnswerMap } from '../engine/types';

const answer = (optionIds: string[], primaryOptionId?: string) => ({ optionIds, primaryOptionId });

describe('題庫來源與核准補丁', () => {
  it('保留 95 題與 529 個原始選項，且靜態與動態引用均可解析', () => {
    const questions = questionBank.stages.flatMap((stage) => stage.questions);
    const optionCount = questions.reduce((total, question) => total + question.options.length, 0);
    expect(questions).toHaveLength(95);
    expect(optionCount).toBe(529);
    expect(validateQuestionBank(questionBank)).toEqual([]);
  });

  it('只套用已核准的 L3 題幹修正，原始題庫仍完整保留', () => {
    expect(findQuestion(sourceBank, 'L3-R04-D03')?.text).toBe('最希望保有什麼？');
    expect(findQuestion(questionBank, 'L3-R04-D03')?.text).toBe('當時，妳最擔心會發生什麼情況？');
    expect(approvedOverrides.questionPatches.map((patch) => patch.id)).toEqual(['L3-R04-D03', 'L4-O03']);
  });

  it('L4-O03 五個原有選項固定顯示，並保留探索紀錄免客觀化提醒', () => {
    const question = findQuestion(questionBank, 'L4-O03');
    expect(question?.options).toHaveLength(5);
    expect(question?.reminder).toBe('請只選擇妳目前能確認的情況，不需要推測他人的動機。');
    expect(approvedOverrides.displayRules['L4-O03'].suppressSourceNote).toBe(true);
    expect(approvedOverrides.displayRules['L4-O03'].answerStatusText).toContain('不代表已獲客觀證實');
  });
});

describe('前答帶入與條件分流', () => {
  it('L2-Q02 按感受選項數量分流', () => {
    expect(resolveNext('L2-Q02', answer(['A01']), {})).toBe('L2-Q04');
    expect(resolveNext('L2-Q02', answer(['A01', 'A02']), {})).toBe('L2-Q03');
    expect(resolveNext('L2-Q02', answer(['A08']), {})).toBe('L2-Q04');
  });

  it('動態選項文字與承接語能還原前題已選答案', () => {
    const answers: AnswerMap = {
      'L2-Q02': answer(['A01', 'A02']),
      'L2-Q03': answer(['A02']),
    };
    expect(getVisibleOptions(findQuestion(questionBank, 'L2-Q03')!, answers).map((option) => option.id)).toEqual(['A01', 'A02']);
    expect(getAnswerText(answers, 'L2-Q03')).toBe('生氣');

    const templateQuestion = findQuestion(questionBank, 'L3-E01')!;
    const intro = getIntroText(templateQuestion, ['L3-R01', 'L3-R01-D01', 'L3-E01'], {
      'L3-R01-D01': answer(['A01']),
    });
    expect(intro).toContain('「衝突繼續擴大」');
  });

  it('前答案可帶入第四階，含 L2-Q03 的動態答案', () => {
    const l4Start = findQuestion(questionBank, 'L4-S01')!;
    const context = getContextItems(l4Start, {
      'L2-Q02': answer(['A01', 'A02']),
      'L2-Q03': answer(['A02']),
      'L2-Q05': answer(['A01']),
    });
    expect(context).toContainEqual({ label: '先前選擇的感受', value: '生氣' });
    expect(context).toContainEqual({ label: '先前選擇的反應', value: '沉默或退讓' });
  });

  it('L4-W02 在沒有可帶入選項時依題庫 if_none 前往 L4-W03', () => {
    expect(getVisibleOptions(findQuestion(questionBank, 'L4-W02')!, { 'L4-W01': answer([]) })).toEqual([]);
    expect(resolveNext('L4-W02', answer([]), { 'L4-W01': answer([]) })).toBe('L4-W03');
  });

  it('L2-Q05 的主要反應正確導向全部七條 L3 路徑', () => {
    const expected = ['L3-R01', 'L3-R02', 'L3-R03', 'L3-R04', 'L3-R05', 'L3-R06', 'L3-R00'];
    const actual = expected.map((_, index) => resolveNext(
      'L2-Q06',
      answer(['A01']),
      { 'L2-Q05': answer([`A0${index + 1}`], `A0${index + 1}`) },
    ));
    expect(actual).toEqual(expected);
  });
});

describe('第四階四視角與核准對方視角路徑', () => {
  it('依 L4-P00 決定 L4-P01 的跳題，所有 P01 選項均用同一條核准路由', () => {
    const optionIds = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06'];
    for (const optionId of optionIds) {
      expect(resolveNext('L4-P01', answer([optionId]), { 'L4-P00': answer(['A01']) })).toBe('L4-P02');
      expect(resolveNext('L4-P01', answer([optionId]), { 'L4-P00': answer(['A02']) })).toBe('L4-PCHK');
    }
    expect(resolveNext('L4-P00', answer(['A03']), {})).toBe('L4-END');
    expect(resolveNext('L4-PCHK', answer(['A01']), {})).toBe('L4-P02');
    expect(resolveNext('L4-PCHK', answer(['A02']), {})).toBe('L4-END');
  });

  it('在對方視角各階段提供明確跳過控制，並導向 L4-END', () => {
    for (const id of ['L4-P00', 'L4-P01', 'L4-PCHK', 'L4-P02', 'L4-P03']) {
      expect(hasOpponentPerspectiveSkip(id)).toBe(true);
    }
    expect(getOpponentPerspectiveSkip()).toEqual({ label: '跳過對方視角', next: 'L4-END' });
  });

  it('四個換位視角的階段節點順序保持完整', () => {
    expect(resolveNext('L3-S01', answer(['A01']), {})).toBe('L4-S01');
    expect(resolveNext('L4-S03', answer(['A01']), {})).toBe('L4-O01');
    expect(resolveNext('L4-O03', answer(['A01']), {})).toBe('L4-W01');
    expect(resolveNext('L4-W03', answer(['A01']), {})).toBe('L4-P00');
  });
});

describe('第五階小循環與向光小行動卡', () => {
  it('L5-Q03 的六個正式出口會前往題庫指定的選擇或單輪小循環', () => {
    expect(resolveNext('L5-Q03', answer(['A01']), {})).toBe('L5-Q04');
    expect(resolveNext('L5-Q03', answer(['A02']), {})).toBe('L5-Q04');
    expect(resolveNext('L5-Q03', answer(['A04']), {})).toBe('L5-L01');
    expect(resolveNext('L5-Q03', answer(['A03']), {})).toBe('L5-L01');
    expect(resolveNext('L5-Q03', answer(['A05']), {})).toBe('L5-L04');
    expect(resolveNext('L5-Q03', answer(['A06']), {})).toBe('L5-Q05');
  });

  it('我做不到可進入單輪小循環並依 L5-L04 全部出口回到選擇或暫不行動', () => {
    expect(resolveNext('L5-L01', answer(['A01']), {})).toBe('L5-L02');
    expect(resolveNext('L5-L02', answer(['A01']), {})).toBe('L5-L03');
    expect(resolveNext('L5-L03', answer(['A01']), {})).toBe('L5-L04');
    expect(resolveNext('L5-L04', answer(['A01']), {})).toBe('L5-Q04');
    expect(resolveNext('L5-L04', answer(['A02']), {})).toBe('L5-L05');
    expect(resolveNext('L5-L04', answer(['A03']), {})).toBe('L5-L05');
    expect(resolveNext('L5-L04', answer(['A04']), {})).toBe('L5-Q04');
    expect(resolveNext('L5-L05', answer(['A01']), {})).toBe('L5-Q04');
    expect(resolveNext('L5-L04', answer(['A05']), {})).toBe('L5-Q05');
    expect(findQuestion(questionBank, 'L5-L04')?.max_loop_attempts).toBe(1);
  });

  it('完成節點產生只含已選資料的個人化小行動卡，並保留最後答案', () => {
    const answers: AnswerMap = {
      'L4-END': answer(['A04']),
      'L5-Q01': answer(['A04']),
      'L5-A04': answer(['A03']),
      'L5-Q04': answer(['A02']),
      'L5-Q05': answer(['A03']),
      'L5-Q06': answer(['A04']),
    };
    expect(buildActionCardData(answers)).toEqual({
      perspective: '我更清楚自己的需要與界線',
      actionCategory: '維護界線',
      action: '先練習一句界線表達',
      timing: '這幾天',
      support: '一點時間與空間',
      reminder: '我有選擇的權利',
    });
    expect(resolveNext('L5-Q06', answer(['A01']), {})).toBe(COMPLETE_NODE);
  });
});

describe('返回修改的下游失效化', () => {
  it('只保留被編輯題目以前的路徑與選答，移除下游動態與成果資料', () => {
    const session = {
      path: ['L1-Q01', 'L1-Q02', 'L2-Q01', 'L4-END', 'L5-Q01'],
      answers: {
        'L1-Q01': answer(['A01']),
        'L1-Q02': answer(['A02']),
        'L2-Q01': answer(['A03']),
        'L4-END': answer(['A04']),
        'L5-Q01': answer(['A05']),
      },
      startedAt: '2026-11-02T00:00:00.000Z',
      updatedAt: '2026-11-02T00:00:00.000Z',
    };

    const rewound = rewindSession(session, 'L1-Q02');
    expect(rewound?.path).toEqual(['L1-Q01', 'L1-Q02']);
    expect(rewound?.answers).toEqual({
      'L1-Q01': answer(['A01']),
      'L1-Q02': answer(['A02']),
    });
    expect(rewindSession(session, 'NOT-A-QUESTION')).toBeNull();
  });
});
