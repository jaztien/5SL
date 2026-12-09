import rawSource from './question-bank.source.json';
import overrides from './approved-overrides.json';
import type { Option, Question, QuestionBank, Stage } from '../engine/types';

type QuestionPatch = {
  id: string;
  set: Partial<Question>;
  reason: string;
};

type ConditionalRoute = {
  questionId: string;
  whenAnswer: { questionId: string; optionId: string };
  next: string;
  reason: string;
};

export type ApprovedOverrides = {
  questionPatches: QuestionPatch[];
  conditionalRoutes: ConditionalRoute[];
  displayRules: Record<string, {
    suppressSourceNote?: boolean;
    answerStatusText?: string;
    reason: string;
  }>;
  systemNodes: Record<string, 'router' | 'complete'>;
  systemControls: {
    opponentPerspectiveSkip: {
      questionIds: string[];
      label: string;
      next: string;
      reason: string;
    };
  };
};

export const sourceBank = rawSource as QuestionBank;
export const approvedOverrides = overrides as ApprovedOverrides;

export function cloneBank(bank: QuestionBank): QuestionBank {
  return JSON.parse(JSON.stringify(bank)) as QuestionBank;
}

export function applyApprovedOverrides(
  bank: QuestionBank,
  patchSet: ApprovedOverrides,
): QuestionBank {
  const patched = cloneBank(bank);

  for (const patch of patchSet.questionPatches) {
    const question = patched.stages
      .flatMap((stage) => stage.questions)
      .find((item) => item.id === patch.id);

    if (!question) {
      throw new Error(`核准補丁找不到題目：${patch.id}`);
    }

    Object.assign(question, patch.set);
  }

  return patched;
}

export const questionBank = applyApprovedOverrides(sourceBank, approvedOverrides);
export const questions = questionBank.stages.flatMap((stage) => stage.questions);
export const questionMap = new Map(questions.map((question) => [question.id, question]));
export const stageMap = new Map(
  questionBank.stages.flatMap((stage) =>
    stage.questions.map((question) => [question.id, stage]),
  ),
);

export function getQuestion(questionId: string): Question {
  const question = questionMap.get(questionId);
  if (!question) {
    throw new Error(`找不到題目：${questionId}`);
  }
  return question;
}

function resolveOption(questionId: string, optionId: string, visited: Set<string>): Option | undefined {
  if (visited.has(questionId)) return undefined;
  visited.add(questionId);
  const question = getQuestion(questionId);
  const direct = question.options.find((option) => option.id === optionId);
  if (direct) return direct;
  return question.options_from
    ? resolveOption(question.options_from, optionId, visited)
    : undefined;
}

export function getOption(questionId: string, optionId?: string): Option | undefined {
  if (!optionId) return undefined;
  return resolveOption(questionId, optionId, new Set());
}

export function getStage(questionId: string): Stage {
  const stage = stageMap.get(questionId);
  if (!stage) {
    throw new Error(`找不到題目所屬階段：${questionId}`);
  }
  return stage;
}

export function findQuestion(bank: QuestionBank, questionId: string): Question | undefined {
  return bank.stages.flatMap((stage) => stage.questions).find((question) => question.id === questionId);
}

export function validateQuestionBank(bank: QuestionBank): string[] {
  const issues: string[] = [];
  const allQuestions = bank.stages.flatMap((stage) => stage.questions);
  const ids = new Set(allQuestions.map((question) => question.id));
  const systemNodes = new Set(Object.keys(approvedOverrides.systemNodes));
  const targetsExist = (source: string, target: string) => {
    if (!ids.has(target) && !systemNodes.has(target)) {
      issues.push(`${source} 指向不存在的目標：${target}`);
    }
  };

  if (ids.size !== allQuestions.length) {
    issues.push('題目 ID 重複');
  }

  for (const question of allQuestions) {
    const optionIds = new Set(question.options.map((option) => option.id));
    if (optionIds.size !== question.options.length) {
      issues.push(`${question.id} 的選項 ID 重複`);
    }

    for (const target of [question.next, ...question.options.map((option) => option.next)]) {
      if (target) targetsExist(question.id, target);
    }

    if (question.options_from && !ids.has(question.options_from)) {
      issues.push(`${question.id} options_from 不存在：${question.options_from}`);
    }

    for (const [rule, target] of Object.entries(question.next_rules ?? {})) {
      targetsExist(`${question.id}.next_rules.${rule}`, target);
    }

    if (question.if_none?.next) {
      targetsExist(`${question.id}.if_none`, question.if_none.next);
    }
  }

  for (const [transitionName, rule] of Object.entries(bank.transition_rules)) {
    if (typeof rule === 'string') {
      targetsExist(transitionName, rule);
    } else {
      for (const [condition, target] of Object.entries(rule)) {
        targetsExist(`${transitionName}.${condition}`, target);
      }
    }
  }

  for (const route of approvedOverrides.conditionalRoutes) {
    if (!ids.has(route.questionId) || !ids.has(route.whenAnswer.questionId) || !ids.has(route.next)) {
      issues.push(`核准條件路由無效：${route.questionId}`);
    }
  }

  return issues;
}
