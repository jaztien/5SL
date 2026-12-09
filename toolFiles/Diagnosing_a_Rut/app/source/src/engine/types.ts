export type QuestionType = 'single' | 'multi';

export interface Option {
  id: string;
  text: string;
  next?: string;
}

export interface Question {
  id: string;
  type: QuestionType;
  text: string;
  options: Option[];
  next?: string;
  exclusive_options?: string[];
  next_rules?: Record<string, string>;
  options_from?: string;
  exclude_options?: string[];
  selection_rule?: string;
  if_none?: { next?: string };
  save_as?: string;
  save_single_as?: string;
  primary_selection?: string;
  allow_skip?: boolean;
  allow_multiple?: boolean;
  intro_template?: string;
  context?: string[];
  context_from?: string[];
  note?: string;
  reminder?: string;
  max_loop_attempts?: number;
  action_category?: string;
  tags?: string[];
}

export interface Stage {
  stage: string;
  stage_name: string;
  questions: Question[];
}

export interface QuestionBank {
  title: string;
  version: string;
  status: string;
  entry: string;
  stage_order: string[];
  transition_rules: Record<string, Record<string, string> | string>;
  stages: Stage[];
}

export interface AnswerValue {
  optionIds: string[];
  primaryOptionId?: string;
  skipped?: boolean;
}

export type AnswerMap = Record<string, AnswerValue>;

export interface FlowSession {
  path: string[];
  answers: AnswerMap;
  startedAt: string;
  updatedAt: string;
}

export interface ContextItem {
  label: string;
  value: string;
}

export interface ActionCardData {
  perspective: string | null;
  actionCategory: string | null;
  action: string | null;
  timing: string | null;
  support: string | null;
  reminder: string | null;
}
