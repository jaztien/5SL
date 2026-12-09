import {
  approvedOverrides,
  getOption,
  getQuestion,
  getStage,
  questionBank,
} from '../data/questionBank';
import type {
  ActionCardData,
  AnswerMap,
  AnswerValue,
  ContextItem,
  FlowSession,
  Option,
  Question,
} from './types';

export const COMPLETE_NODE = 'L5-END';

export function rewindSession(session: FlowSession, questionId: string): FlowSession | null {
  const index = session.path.indexOf(questionId);
  if (index < 0) return null;

  const path = session.path.slice(0, index + 1);
  const answers = Object.fromEntries(
    Object.entries(session.answers).filter(([id]) => path.includes(id)),
  );
  return { ...session, path, answers };
}

function answerFor(answers: AnswerMap, questionId: string): AnswerValue | undefined {
  return answers[questionId];
}

export function getVisibleOptions(question: Question, answers: AnswerMap): Option[] {
  if (!question.options_from) {
    return question.options;
  }

  const sourceQuestion = getQuestion(question.options_from);
  const selectedIds = answerFor(answers, sourceQuestion.id)?.optionIds ?? [];
  const excluded = new Set(question.exclude_options ?? []);

  return sourceQuestion.options.filter(
    (option) => selectedIds.includes(option.id) && !excluded.has(option.id),
  );
}

export function getOptionText(questionId: string, optionId?: string): string | null {
  return getOption(questionId, optionId)?.text ?? null;
}

export function getAnswerText(answers: AnswerMap, questionId: string): string | null {
  const answer = answerFor(answers, questionId);
  if (!answer || answer.skipped || answer.optionIds.length === 0) return null;

  const labels = answer.optionIds
    .map((optionId) => getOptionText(questionId, optionId))
    .filter((value): value is string => Boolean(value));

  return labels.length ? labels.join('、') : null;
}

export function getPrimaryBehaviorId(answers: AnswerMap): string | null {
  const answer = answerFor(answers, 'L2-Q05');
  if (!answer) return null;
  if (answer.primaryOptionId) return answer.primaryOptionId;
  return answer.optionIds.length === 1 ? answer.optionIds[0] : null;
}

export function requiresPrimarySelection(question: Question, answer: AnswerValue | undefined): boolean {
  return Boolean(
    question.primary_selection === 'required_if_multiple' &&
      answer &&
      answer.optionIds.length > 1 &&
      !answer.primaryOptionId,
  );
}

function getPrimaryEmotionText(answers: AnswerMap): string | null {
  const selectedDetail = getAnswerText(answers, 'L2-Q03');
  if (selectedDetail) return selectedDetail;

  const base = answerFor(answers, 'L2-Q02');
  if (!base || base.optionIds.length !== 1 || base.optionIds[0] === 'A08') return null;
  return getOptionText('L2-Q02', base.optionIds[0]);
}

function getPrimaryBehaviorText(answers: AnswerMap): string | null {
  return getOptionText('L2-Q05', getPrimaryBehaviorId(answers) ?? undefined);
}

export function getContextItems(question: Question, answers: AnswerMap): ContextItem[] {
  const items: ContextItem[] = [];

  for (const key of question.context ?? []) {
    const value = key === 'primary_emotion'
      ? getPrimaryEmotionText(answers)
      : key === 'primary_behavior'
        ? getPrimaryBehaviorText(answers)
        : null;

    if (value) {
      items.push({ label: key === 'primary_emotion' ? '先前選擇的感受' : '先前選擇的反應', value });
    }
  }

  for (const questionId of question.context_from ?? []) {
    const value = getAnswerText(answers, questionId);
    if (value) {
      items.push({ label: '前一步帶走的發現', value });
    }
  }

  return items;
}

export function getIntroText(question: Question, path: string[], answers: AnswerMap): string | null {
  if (!question.intro_template) return null;

  const previousQuestionId = [...path]
    .reverse()
    .find((questionId) => questionId !== question.id && Boolean(getAnswerText(answers, questionId)));
  const lastSelectedText = previousQuestionId ? getAnswerText(answers, previousQuestionId) : null;

  return lastSelectedText
    ? question.intro_template.replace('{{last_selected_text}}', lastSelectedText)
    : null;
}

function resolveL3Entry(answers: AnswerMap): string | undefined {
  const primaryBehavior = getPrimaryBehaviorId(answers);
  if (!primaryBehavior) return undefined;

  const transition = questionBank.transition_rules['L2-Q06 -> L3-ENTRY'];
  if (typeof transition === 'string') return transition;
  return transition?.[`primary_behavior:${primaryBehavior}`];
}

function resolveSystemNode(node: string, answers: AnswerMap): string | undefined {
  if (node === 'L3-ENTRY') return resolveL3Entry(answers);
  if (node === COMPLETE_NODE) return COMPLETE_NODE;
  return node;
}

export function resolveNext(
  questionId: string,
  answer: AnswerValue,
  answersBeforeAnswer: AnswerMap,
): string | undefined {
  const question = getQuestion(questionId);
  const answers = { ...answersBeforeAnswer, [questionId]: answer };

  if (
    question.options_from &&
    question.if_none?.next &&
    getVisibleOptions(question, answers).length === 0
  ) {
    return resolveSystemNode(question.if_none.next, answers);
  }

  if (answer.skipped) {
    return question.next ? resolveSystemNode(question.next, answers) : undefined;
  }

  if (questionId === 'L2-Q02') {
    const substantive = answer.optionIds.filter((optionId) => optionId !== 'A08');
    const rule = answer.optionIds.includes('A08') || substantive.length === 0 //當 L2-Q02 題目回答中包含A08「還不確定」，或是沒有任何選擇時
      ? 'uncertain' //標註（index）為「uncertain」
      : substantive.length === 1 //當只圈選一個非A08的答案時
        ? 'one_substantive'//標註（index）為「one_substantive」
        : 'multiple_substantive';//當只圈選一個以上不包含A08的答案時，標註（index）為「multiple_substantive」
    return question.next_rules?.[rule]; //自資料欄位 next_rules 陣列中賦予 index 以取得下一個目標題，例如：next_rules['one_substantive'] = "L2-Q04"
  }

  if (questionId === 'L4-P01') {//當問題是 L4-P01 時
    //找出題目 L4-P00 的回答，並取出它第一個被選中的選項 ID，存進 p00Choice 變數裡
    const p00Choice = answerFor(answers, 'L4-P00')?.optionIds[0];
    //「跳題規則清單」裡面，用 .find() 搜尋第一筆同時符合以下三個條件的規則
    const conditional = approvedOverrides.conditionalRoutes.find(
      (route) =>
        route.questionId === questionId && //針對目前這題（L4-P01)
        route.whenAnswer.questionId === 'L4-P00' && //這條規則的判斷依據是看 L4-P00 這一題
        route.whenAnswer.optionId === p00Choice, //這條規則要求的 L4-P00 選項，剛好等於使用者剛才選的答案（p00Choice）
    );
    return conditional?.next;
  }

  const selectedOption = getOption(questionId, answer.optionIds[0]);
  const rawTarget = selectedOption?.next ?? question.next;
  return rawTarget ? resolveSystemNode(rawTarget, answers) : undefined;
}

export function canSkip(question: Question): boolean {
  return Boolean(question.allow_skip && question.next);
}

export function hasOpponentPerspectiveSkip(questionId: string): boolean {
  return approvedOverrides.systemControls.opponentPerspectiveSkip.questionIds.includes(questionId);
}

export function getOpponentPerspectiveSkip(): { label: string; next: string } {
  const control = approvedOverrides.systemControls.opponentPerspectiveSkip;
  return { label: control.label, next: control.next };
}

export function isCompletionNode(node: string | undefined): boolean {
  return node === COMPLETE_NODE;
}

function getActionCategory(answers: AnswerMap): string | null {
  const selected = answerFor(answers, 'L5-Q01')?.optionIds[0];
  const actionQuestionId = getOption('L5-Q01', selected)?.next;
  if (!actionQuestionId) return null;
  return getQuestion(actionQuestionId).action_category ?? null;
}

function getChosenAction(answers: AnswerMap): string | null {
  const revised = getAnswerText(answers, 'L5-L05');
  if (revised) return revised;

  const selected = answerFor(answers, 'L5-Q01')?.optionIds[0];
  const actionQuestionId = getOption('L5-Q01', selected)?.next;
  return actionQuestionId ? getAnswerText(answers, actionQuestionId) : null;
}

export function buildActionCardData(answers: AnswerMap): ActionCardData {
  return {
    perspective: getAnswerText(answers, 'L4-END'),
    actionCategory: getActionCategory(answers),
    action: getChosenAction(answers),
    timing: getAnswerText(answers, 'L5-Q04'),
    support: getAnswerText(answers, 'L5-Q05'),
    reminder: getAnswerText(answers, 'L5-Q06'),
  };
}

export function getStageIndex(questionId: string): number {
  const stage = getStage(questionId);
  return questionBank.stage_order.indexOf(stage.stage);
}

export function stageName(questionId: string): string {
  return getStage(questionId).stage_name;
}
