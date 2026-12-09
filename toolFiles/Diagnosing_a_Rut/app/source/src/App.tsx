import { useEffect, useMemo, useRef, useState } from 'react';
import { toPng } from 'html-to-image';
import { ActionCard } from './components/ActionCard';
import { DownloadActionCard } from './components/DownloadActionCard';
import { HeartLamp } from './components/HeartLamp';
import { PreparePage } from './components/PreparePage';
import { StageIntro } from './components/StageIntro';
import { StageProgress } from './components/StageProgress';
import { BrandIdentity } from './components/BrandIdentity';
import { ClearVaultPage, PrivacyChoicePage, RestoreVaultPage } from './components/VaultPages';
import { approvedOverrides, getQuestion, questionBank } from './data/questionBank';
import {
  buildActionCardData,
  canSkip,
  getAnswerText,
  getContextItems,
  getIntroText,
  getOpponentPerspectiveSkip,
  getStageIndex,
  getVisibleOptions,
  hasOpponentPerspectiveSkip,
  isCompletionNode,
  requiresPrimarySelection,
  rewindSession,
  resolveNext,
  stageName,
} from './engine/flow';
import {
  clearExperience,
  clearLegacyExperience,
  createVaultSession,
  ENCRYPTED_STORAGE_KEY,
  encryptExperience,
  hasEncryptedExperience,
  unlockExperience,
  writeEncryptedExperience,
} from './engine/storage';
import type { StoredExperience, VaultSession } from './engine/storage';
import type { AnswerMap, AnswerValue, FlowSession, Question } from './engine/types';

type ScreenMode = 'welcome' | 'privacy-choice' | 'restore' | 'clear-confirm' | 'prepare' | 'stage-intro' | 'explore' | 'paused' | 'complete';
type SaveStatus = 'idle' | 'saving' | 'saved' | 'error';

function getSaveStatusText(status: SaveStatus): string {
  if (status === 'saving') return '正在以恢復密碼加密保存…';
  if (status === 'saved') return '已加密保存在這台裝置；重新開啟後需輸入恢復密碼。';
  if (status === 'error') return '本次進度尚未成功保存。請保持此頁開啟；如有其他分頁正在使用，先鎖定並重新解鎖紀錄。';
  return '';
}

function createSession(): FlowSession {
  const now = new Date().toISOString();
  return {
    path: [questionBank.entry],
    answers: {},
    startedAt: now,
    updatedAt: now,
  };
}

function touch(session: FlowSession): FlowSession {
  return { ...session, updatedAt: new Date().toISOString() };
}

function optionIndicator(question: Question, selected: boolean): string {
  if (question.type === 'multi') return selected ? '✓' : '';
  return selected ? '●' : '';
}

function selectionHint(question: Question): string {
  return question.type === 'multi'
    ? '可複選，請選出所有符合妳的答案'
    : '請選擇一項最符合妳的答案';
}

export default function App() {
  const [session, setSession] = useState<FlowSession>(() => createSession());
  const [mode, setMode] = useState<ScreenMode>('welcome');
  const [stageIntroIndex, setStageIntroIndex] = useState(0);
  const [pausedFromMode, setPausedFromMode] = useState<'explore' | 'stage-intro'>('explore');
  const [hasSavedVault, setHasSavedVault] = useState(() => hasEncryptedExperience());
  const [legacyRemoved, setLegacyRemoved] = useState(false);
  const [vaultNotice, setVaultNotice] = useState<string | null>(null);
  const [isClearing, setIsClearing] = useState(false);
  const [saveChoice, setSaveChoice] = useState<'encrypted' | 'temporary' | null>(null);
  const [saveStatus, setSaveStatus] = useState<SaveStatus>('idle');
  const [isPreparingVault, setIsPreparingVault] = useState(false);
  const [isUnlocking, setIsUnlocking] = useState(false);
  const [restoreError, setRestoreError] = useState<string | null>(null);
  const [engineError, setEngineError] = useState<string | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);
  const [isDownloading, setIsDownloading] = useState(false);
  const downloadCardRef = useRef<HTMLDivElement>(null);
  const vaultSessionRef = useRef<VaultSession | null>(null);
  const saveSequenceRef = useRef(0);
  const vaultOperationRef = useRef(0);

  useEffect(() => {
    if (clearLegacyExperience()) setLegacyRemoved(true);
    setHasSavedVault(hasEncryptedExperience());
  }, []);

  useEffect(() => {
    const handleStorageChange = (event: StorageEvent) => {
      if (event.key !== ENCRYPTED_STORAGE_KEY && event.key !== null) return;
      setHasSavedVault(hasEncryptedExperience());
      if (saveChoice !== 'encrypted') return;

      vaultOperationRef.current += 1;
      saveSequenceRef.current += 1;
      vaultSessionRef.current = null;
      setSaveChoice(null);
      setSession(createSession());
      setMode('welcome');
      setSaveStatus('idle');
      setVaultNotice('偵測到另一個分頁變更或清除了本機加密紀錄；為保護隱私，本分頁已鎖定。請重新輸入恢復密碼。');
    };
    window.addEventListener('storage', handleStorageChange);
    return () => window.removeEventListener('storage', handleStorageChange);
  }, [saveChoice]);

  useEffect(() => {
    const shouldSave = mode === 'prepare' || mode === 'explore' || mode === 'paused' || mode === 'complete' || mode === 'stage-intro';
    const vault = vaultSessionRef.current;
    if (!shouldSave || saveChoice !== 'encrypted' || !vault) return;

    const sequence = ++saveSequenceRef.current;
    const experience: StoredExperience = {
      session,
      mode: mode as StoredExperience['mode'],
      ...(mode === 'stage-intro' || (mode === 'paused' && pausedFromMode === 'stage-intro') ? { stageIntroIndex } : {}),
      ...(mode === 'paused' ? { resumeMode: pausedFromMode } : {}),
    };
    setSaveStatus('saving');
    void encryptExperience(experience, vault)
      .then(async (record) => {
        if (saveSequenceRef.current !== sequence) return;
        const committed = await writeEncryptedExperience(
          record,
          vault,
          () => saveSequenceRef.current === sequence && vaultSessionRef.current === vault,
        );
        if (!committed || saveSequenceRef.current !== sequence) return;
        setHasSavedVault(true);
        setSaveStatus('saved');
      })
      .catch((cause: unknown) => {
        if (saveSequenceRef.current !== sequence) return;
        if (cause instanceof Error && cause.message.includes('另一個分頁')) {
          vaultOperationRef.current += 1;
          vaultSessionRef.current = null;
          setSaveChoice(null);
          setSession(createSession());
          setMode('welcome');
          setVaultNotice('本機加密紀錄已在另一個分頁變更或清除；本分頁已鎖定，請重新解鎖。');
          return;
        }
        setSaveStatus('error');
      });

    return () => {
      if (saveSequenceRef.current === sequence) saveSequenceRef.current += 1;
    };
  }, [mode, session, stageIntroIndex, pausedFromMode, saveChoice]);

  const currentQuestionId = session.path[session.path.length - 1];
  const question = useMemo(() => getQuestion(currentQuestionId), [currentQuestionId]);
  const answer = session.answers[currentQuestionId] ?? { optionIds: [] };
  const visibleOptions = useMemo(
    () => getVisibleOptions(question, session.answers),
    [question, session.answers],
  );
  const activeStageIndex = getStageIndex(currentQuestionId);
  const contextItems = getContextItems(question, session.answers);
  const introText = getIntroText(question, session.path, session.answers);
  const needsPrimarySelection = requiresPrimarySelection(question, answer);
  const displayRule = approvedOverrides.displayRules[currentQuestionId];

  useEffect(() => {
    if (mode !== 'explore' || !question.options_from || !question.if_none?.next || visibleOptions.length > 0) {
      return;
    }

    const target = question.if_none.next;
    const timer = window.setTimeout(() => {
      setSession((current) => {
        if (current.path[current.path.length - 1] !== question.id) return current;
        return touch({ ...current, path: [...current.path, target] });
      });
    }, 0);

    return () => window.clearTimeout(timer);
  }, [mode, question.id, question.options_from, question.if_none?.next, visibleOptions.length]);

  const updateAnswer = (nextAnswer: AnswerValue) => {
    setSession((current) =>
      touch({
        ...current,
        answers: { ...current.answers, [currentQuestionId]: nextAnswer },
      }),
    );
    setEngineError(null);
  };

  const toggleOption = (optionId: string) => {
    const exclusive = new Set(question.exclusive_options ?? []);
    const isSelected = answer.optionIds.includes(optionId);
    let optionIds: string[];

    if (question.type === 'single') {
      optionIds = [optionId];
    } else if (exclusive.has(optionId)) {
      optionIds = [optionId];
    } else {
      const withoutExclusive = answer.optionIds.filter((id) => !exclusive.has(id));
      optionIds = isSelected
        ? withoutExclusive.filter((id) => id !== optionId)
        : [...withoutExclusive, optionId];
    }

    updateAnswer({
      optionIds,
      primaryOptionId: optionIds.includes(answer.primaryOptionId ?? '') ? answer.primaryOptionId : undefined,
    });
  };

  const choosePrimary = (optionId: string) => {
    updateAnswer({ ...answer, primaryOptionId: optionId });
  };

  const moveTo = (nextQuestionId: string, answers: AnswerMap = session.answers) => {
    if (isCompletionNode(nextQuestionId)) {
      setSession((current) => touch({ ...current, answers }));
      setMode('complete');
      return;
    }

    const nextStageIndex = getStageIndex(nextQuestionId);
    setSession((current) => touch({
      ...current,
      answers,
      path: [...current.path, nextQuestionId],
    }));

    if (nextStageIndex > activeStageIndex) {
      setStageIntroIndex(nextStageIndex);
      setMode('stage-intro');
    } else {
      setMode('explore');
    }
  };

  const continueFlow = () => {
    if (answer.optionIds.length === 0 || needsPrimarySelection) return;

    const nextQuestionId = resolveNext(currentQuestionId, answer, session.answers);
    const nextAnswers = { ...session.answers, [currentQuestionId]: answer };
    if (!nextQuestionId) {
      setEngineError('這個分支尚未取得下一步。此版本不會自行推測題庫內容，請回報此路徑。');
      return;
    }
    moveTo(nextQuestionId, nextAnswers);
  };

  const skipQuestion = () => {
    const skipped: AnswerValue = { optionIds: [], skipped: true };
    const nextQuestionId = resolveNext(currentQuestionId, skipped, session.answers);
    const nextAnswers = { ...session.answers, [currentQuestionId]: skipped };
    if (!nextQuestionId) {
      setEngineError('這一題的跳過路徑尚未定義。');
      return;
    }
    moveTo(nextQuestionId, nextAnswers);
  };

  const skipOpponentPerspective = () => {
    const skipped: AnswerValue = { optionIds: [], skipped: true };
    const answers = { ...session.answers, [currentQuestionId]: skipped };
    moveTo(getOpponentPerspectiveSkip().next, answers);
  };

  const editFromHistory = (questionId: string) => {
    const rewound = rewindSession(session, questionId);
    if (!rewound) return;
    setSession(touch(rewound));
    setMode('explore');
    setEngineError(null);
  };

  const goBackOneStep = () => {
    if (session.path.length > 1) {
      editFromHistory(session.path[session.path.length - 2]);
    }
  };

  const cancelVaultOperation = () => {
    vaultOperationRef.current += 1;
    setIsPreparingVault(false);
    setIsUnlocking(false);
  };

  const startNew = () => {
    if (isClearing) return;
    cancelVaultOperation();
    saveSequenceRef.current += 1;
    vaultSessionRef.current = null;
    setSaveChoice(null);
    setSession(createSession());
    setMode('privacy-choice');
    setEngineError(null);
    setDownloadError(null);
    setRestoreError(null);
    setVaultNotice(null);
  };

  const beginEncryptedExploration = async (password: string) => {
    const operation = ++vaultOperationRef.current;
    setIsPreparingVault(true);
    try {
      const vault = await createVaultSession(password, hasSavedVault);
      if (vaultOperationRef.current !== operation) return;
      vaultSessionRef.current = vault;
      setSaveChoice('encrypted');
      setStageIntroIndex(0);
      setSession(createSession());
      setSaveStatus('idle');
      setMode('prepare');
      setVaultNotice(null);
    } finally {
      if (vaultOperationRef.current === operation) setIsPreparingVault(false);
    }
  };

  const beginTemporaryExploration = () => {
    cancelVaultOperation();
    saveSequenceRef.current += 1;
    vaultSessionRef.current = null;
    setSaveChoice('temporary');
    setStageIntroIndex(0);
    setSession(createSession());
    setSaveStatus('idle');
    setMode('prepare');
  };

  const restoreEncryptedExploration = async (password: string) => {
    const operation = ++vaultOperationRef.current;
    setIsUnlocking(true);
    setRestoreError(null);
    try {
      const restored = await unlockExperience(password);
      if (vaultOperationRef.current !== operation) return;
      vaultSessionRef.current = restored.vault;
      setSaveChoice('encrypted');
      setSession(restored.experience.session);
      setStageIntroIndex(restored.experience.stageIntroIndex ?? getStageIndex(restored.experience.session.path.at(-1) ?? questionBank.entry));
      setPausedFromMode(restored.experience.resumeMode ?? 'explore');
      setSaveStatus('saved');
      setHasSavedVault(true);
      setVaultNotice(null);
      setMode(restored.experience.mode === 'paused' ? (restored.experience.resumeMode ?? 'explore') : restored.experience.mode);
    } catch (cause) {
      if (vaultOperationRef.current === operation) {
        setRestoreError(cause instanceof Error ? cause.message : '無法解鎖本機紀錄。');
      }
    } finally {
      if (vaultOperationRef.current === operation) setIsUnlocking(false);
    }
  };

  const requestClear = () => {
    cancelVaultOperation();
    saveSequenceRef.current += 1;
    setMode('clear-confirm');
  };

  const lockExperience = () => {
    cancelVaultOperation();
    saveSequenceRef.current += 1;
    vaultSessionRef.current = null;
    setSaveChoice(null);
    setSession(createSession());
    setMode('welcome');
    setRestoreError(null);
    setEngineError(null);
    setSaveStatus('idle');
    setVaultNotice(null);
  };

  const resetEverything = () => {
    cancelVaultOperation();
    saveSequenceRef.current += 1;
    vaultSessionRef.current = null;
    setSaveChoice(null);
    setHasSavedVault(false);
    setSession(createSession());
    setMode('welcome');
    setEngineError(null);
    setDownloadError(null);
    setRestoreError(null);
    setSaveStatus('idle');
    setVaultNotice(null);
    setIsClearing(true);
    void clearExperience()
      .then(() => setHasSavedVault(false))
      .catch(() => {
        setHasSavedVault(hasEncryptedExperience());
        setVaultNotice('目前未能清除本機紀錄，請保持此頁開啟後再試一次。');
      })
      .finally(() => setIsClearing(false));
  };

  const downloadActionCard = async () => {
    if (!downloadCardRef.current) return;
    setDownloadError(null);
    setIsDownloading(true);

    try {
      const node = downloadCardRef.current;
      const width = node.scrollWidth;
      const height = node.scrollHeight;
      const dataUrl = await toPng(node, {
        cacheBust: false,
        pixelRatio: 1,
        width,
        height,
        canvasWidth: width,
        canvasHeight: height,
      });
      const link = document.createElement('a');
      link.download = '我的向光小行動卡.png';
      link.href = dataUrl;
      link.click();
    } catch (error) {
      console.error('向光小行動卡 PNG 產生失敗', error);
      setDownloadError(error instanceof Error ? error.message : '目前無法產生圖片，請稍後再試一次。');
    } finally {
      setIsDownloading(false);
    }
  };

  if (mode === 'privacy-choice') {
    return (
      <PrivacyChoicePage
        hasExistingRecord={hasSavedVault}
        isPreparing={isPreparingVault}
        onSave={beginEncryptedExploration}
        onCancelOperation={cancelVaultOperation}
        onSkip={beginTemporaryExploration}
        onRestore={() => { setRestoreError(null); setMode('restore'); }}
        onClear={requestClear}
        onBack={lockExperience}
      />
    );
  }

  if (mode === 'restore') {
    return (
      <RestoreVaultPage
        error={restoreError}
        isUnlocking={isUnlocking}
        onUnlock={restoreEncryptedExploration}
        onCancelOperation={cancelVaultOperation}
        onClear={requestClear}
        onBack={lockExperience}
      />
    );
  }

  if (mode === 'clear-confirm') {
    return <ClearVaultPage onConfirm={resetEverything} onCancel={lockExperience} />;
  }

  if (mode === 'welcome') {
    return (
      <div className="app-shell landing-shell">
        <header className="brand-header landing-header">
          <BrandIdentity />
        </header>

        <main className="landing-main">
          <section className="landing-hero" aria-labelledby="landing-title">
            <div className="landing-copy">
              <p className="section-kicker">心，才是真正的探照燈。</p>
              <h2 id="landing-title">生命卡點探照燈</h2>
              <p className="landing-quote">光，一直都在妳心裡。</p>
              <p className="landing-description">陪自己停下來，照見、看見、看懂、換位，然後為此刻的自己，選擇一小步。</p>
            </div>
          </section>
          {legacyRemoved && (
            <p className="vault-notice" role="status">為保護隱私，舊版未加密的暫存紀錄已清除，無法恢復。</p>
          )}
          {vaultNotice && <p className="vault-notice" role="status">{vaultNotice}</p>}
          {isClearing && <p className="vault-save-status" role="status">正在安全清除本機加密紀錄…</p>}
          <div className="landing-actions">
            {hasSavedVault && (
              <>
                <button className="button secondary" disabled={isClearing} onClick={() => setMode('restore')} type="button">
                  恢復我的加密紀錄
                </button>
                <button className="text-button danger" disabled={isClearing} onClick={requestClear} type="button">
                  清除本機加密紀錄
                </button>
              </>
            )}
            <button className="button primary" disabled={isClearing} onClick={startNew} type="button">開始探照</button>
          </div>
        </main>
      </div>
    );
  }

  if (mode === 'prepare') {
    return (
      <div className="app-shell prepare-shell">
        <header className="brand-header compact">
          <BrandIdentity />
        </header>
        {saveChoice === 'encrypted' && <p className={`vault-save-status ${saveStatus === 'error' ? 'error' : ''}`} role="status">{getSaveStatusText(saveStatus)}</p>}
        <PreparePage
          onBack={lockExperience}
          onContinue={() => {
            setStageIntroIndex(0);
            setMode('stage-intro');
          }}
        />
      </div>
    );
  }

  if (mode === 'stage-intro') {
    return (
      <div className="app-shell stage-intro-shell" data-stage={stageIntroIndex}>
        <StageIntro
          stageIndex={stageIntroIndex}
          saveStatus={saveChoice === 'encrypted' ? getSaveStatusText(saveStatus) : null}
          onContinue={() => setMode('explore')}
          onBack={() => {
            if (stageIntroIndex === 0) {
              setMode('prepare');
            } else if (session.path.length > 1) {
              editFromHistory(session.path[session.path.length - 2]);
            }
          }}
          onPause={() => {
            setPausedFromMode('stage-intro');
            setMode('paused');
          }}
        />
      </div>
    );
  }

  if (mode === 'paused') {
    return (
      <div className="app-shell pause-shell">
        <header className="brand-header compact">
          <BrandIdentity />
        </header>
        <main className="pause-card">
          <HeartLamp className="pause-lamp" />
          <p className="eyebrow">進度已保留</p>
          <h2>先停在這裡，也可以。</h2>
          {saveChoice === 'encrypted' ? (
            <p>妳的探索紀錄會以恢復密碼加密保存在這台裝置；重新開啟網站後，輸入密碼即可恢復。</p>
          ) : (
            <p>這次選擇不保存。可在目前頁面繼續；關閉或重新整理網站後，本次進度會消失。</p>
          )}
          {saveChoice === 'encrypted' && <p className={`vault-save-status ${saveStatus === 'error' ? 'error' : ''}`} role="status">{getSaveStatusText(saveStatus)}</p>}
          <button className="button primary" onClick={() => setMode(pausedFromMode)} type="button">繼續探索</button>
          {saveChoice === 'encrypted' && <button className="button secondary" disabled={saveStatus !== 'saved'} onClick={lockExperience} type="button">鎖定紀錄並回封面</button>}
          <button className="text-button danger" onClick={requestClear} type="button">清除這台裝置上的紀錄</button>
        </main>
      </div>
    );
  }

  if (mode === 'complete') {
    const cardData = buildActionCardData(session.answers);
    return (
      <div className="app-shell completion-shell">
        <header className="brand-header compact">
          <BrandIdentity />
        </header>
        <StageProgress activeIndex={activeStageIndex} completed />
        {saveChoice === 'encrypted' && <p className={`vault-save-status ${saveStatus === 'error' ? 'error' : ''}`} role="status">{getSaveStatusText(saveStatus)}</p>}
        <main className="completion-main">
          <p className="section-kicker">完成這次探索</p>
          <h2><span>這一小步，</span><wbr /><span>由妳自己選擇。</span></h2>
          <p className="completion-thanks">謝謝妳，願意陪自己走到這裡。</p>
          <p className="completion-intro">或許這件事情還沒有改變，或許妳也還沒有找到所有答案。但妳已經願意停下來，重新看見、理解，並試著用不同的角度面對它。</p>
          <p className="completion-blessing">光，一直都在妳心裡。</p>
          <p className="completion-section-label">探索成果</p>
          <ActionCard data={cardData} />
          <p className="completion-disclaimer">這張卡僅整理妳本次已選的答案，不替妳判定原因，也不代表客觀事實。</p>
          <div className="completion-actions">
            <button className="button primary" disabled={isDownloading} onClick={downloadActionCard} type="button">
              {isDownloading ? '正在製作小行動卡…' : '下載我的向光小行動卡'}
            </button>
            <div className="completion-secondary-actions">
              <button className="button secondary" onClick={() => setMode('explore')} type="button">查看或修改本次回答</button>
              <button className="button secondary" disabled={saveChoice === 'encrypted' && saveStatus === 'saving'} onClick={startNew} type="button">開始新的探索</button>
            </div>
            {saveChoice === 'encrypted' && <button className="text-button" disabled={saveStatus !== 'saved'} onClick={lockExperience} type="button">鎖定紀錄並回封面</button>}
          </div>
          {downloadError && <p className="engine-error" role="alert">{downloadError}</p>}
        </main>
        <div className="download-capture-wrap" aria-hidden="true">
          <DownloadActionCard data={cardData} ref={downloadCardRef} />
        </div>
      </div>
    );
  }

  return (
    <div className="app-shell explore-shell" data-stage={activeStageIndex}>
      <header className="explore-header">
        <BrandIdentity />
          <button className="text-button" onClick={() => { setPausedFromMode('explore'); setMode('paused'); }} type="button">暫停</button>
      </header>

      <StageProgress activeIndex={activeStageIndex} />
      {saveChoice === 'encrypted' && <p className={`vault-save-status ${saveStatus === 'error' ? 'error' : ''}`} role="status">{getSaveStatusText(saveStatus)}</p>}

      <main className="exploration-main">
        <div className="question-meta">
          <span>第 {activeStageIndex + 1} 階</span>
          <span>{stageName(currentQuestionId)}</span>
          {currentQuestionId === 'L5-L04' && <span className="cycle-chip">小循環 1 / 1</span>}
        </div>

        <section className="question-card" aria-labelledby="question-title">
          {introText && <p className="carry-forward">{introText}</p>}
          {contextItems.length > 0 && (
            <div className="context-panel">
              {contextItems.map((item) => (
                <p key={`${item.label}-${item.value}`}><span>{item.label}</span>{item.value}</p>
              ))}
            </div>
          )}
          {question.reminder && <p className="reminder">{question.reminder}</p>}
          {question.note && !displayRule?.suppressSourceNote && <p className="note">{question.note}</p>}
          <h1 id="question-title">{question.text}</h1>
          <p className={`selection-hint ${question.type === 'multi' ? 'multi' : 'single'}`}>
            <span aria-hidden="true" className="hint-indicator" />
            {selectionHint(question)}
          </p>

          <div className={`options options-${question.type}`} role="group" aria-label={question.text}>
            {visibleOptions.map((option) => {
              const selected = answer.optionIds.includes(option.id);
              return (
                <button
                  className={`option-button ${selected ? 'selected' : ''}`}
                  key={option.id}
                  onClick={() => toggleOption(option.id)}
                  type="button"
                  aria-pressed={selected}
                >
                  <span className="option-indicator" aria-hidden="true">{optionIndicator(question, selected)}</span>
                  <span>{option.text}</span>
                </button>
              );
            })}
          </div>
          {displayRule?.answerStatusText && <p className="reminder record-disclaimer">{displayRule.answerStatusText}</p>}

          {needsPrimarySelection && (
            <fieldset className="primary-selection">
              <legend>請選擇一個作為主要反應</legend>
              <p>這會用於帶出下一階的對應探索。</p>
              <div>
                {answer.optionIds.map((optionId) => (
                  <button
                    className={answer.primaryOptionId === optionId ? 'primary-picked' : ''}
                    key={optionId}
                    onClick={() => choosePrimary(optionId)}
                    type="button"
                  >
                    <span aria-hidden="true">{answer.primaryOptionId === optionId ? '●' : '○'}</span>
                    {getQuestion(currentQuestionId).options.find((option) => option.id === optionId)?.text}
                  </button>
                ))}
              </div>
            </fieldset>
          )}

          {engineError && <p className="engine-error" role="alert">{engineError}</p>}

          <div className="question-actions">
            <div className="secondary-actions">
              {canSkip(question) && <button className="text-button" onClick={skipQuestion} type="button">這題先跳過</button>}
              {hasOpponentPerspectiveSkip(currentQuestionId) && (
                <button className="text-button safety-skip" onClick={skipOpponentPerspective} type="button">
                  {getOpponentPerspectiveSkip().label}
                </button>
              )}
            </div>
            <button
              className="button primary"
              disabled={answer.optionIds.length === 0 || needsPrimarySelection}
              onClick={continueFlow}
              type="button"
            >
              繼續
            </button>
          </div>
        </section>

        <div className="below-question-actions">
          <button
            className="text-button"
            disabled={session.path.length === 1}
            onClick={goBackOneStep}
            type="button"
          >
            回上一步修改
          </button>
          <span>答案會保留；修改後會重算後續路徑</span>
        </div>

        <details className="history-panel">
          <summary>查看並修改已回答的題目（{session.path.length}）</summary>
          <ol>
            {session.path.map((questionId, index) => {
              const historyQuestion = getQuestion(questionId);
              const historyAnswer = getAnswerText(session.answers, questionId) ?? (session.answers[questionId]?.skipped ? '已跳過' : '正在回答');
              const isCurrent = questionId === currentQuestionId;
              return (
                <li key={`${questionId}-${index}`}>
                  <button disabled={isCurrent} onClick={() => editFromHistory(questionId)} type="button">
                    <span>{historyQuestion.text}</span>
                    <small>{historyAnswer}</small>
                  </button>
                </li>
              );
            })}
          </ol>
        </details>
      </main>
    </div>
  );
}
