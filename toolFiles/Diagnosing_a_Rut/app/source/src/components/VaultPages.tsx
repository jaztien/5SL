import { useState, type FormEvent } from 'react';
import { BrandIdentity } from './BrandIdentity';

export function PrivacyChoicePage({
  hasExistingRecord,
  isPreparing,
  onSave,
  onCancelOperation,
  onSkip,
  onRestore,
  onClear,
  onBack,
}: {
  hasExistingRecord: boolean;
  isPreparing: boolean;
  onSave: (password: string) => Promise<void>;
  onCancelOperation: () => void;
  onSkip: () => void;
  onRestore: () => void;
  onClear: () => void;
  onBack: () => void;
}) {
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [replaceConfirmed, setReplaceConfirmed] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const cancelSetup = () => {
    setPassword('');
    setConfirmation('');
    setError(null);
    onCancelOperation();
  };

  const chooseNotToSave = () => {
    setPassword('');
    setConfirmation('');
    setError(null);
    onCancelOperation();
    onSkip();
  };

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    if (password.length < 8) {
      setError('請設定至少 8 個字元的密碼。');
      return;
    }
    if (password !== confirmation) {
      setError('兩次輸入的密碼不相同，請再確認一次。');
      return;
    }
    if (hasExistingRecord && !replaceConfirmed) {
      setError('請先勾選確認，或選擇恢復／清除原有紀錄。');
      return;
    }
    try {
      await onSave(password);
      setPassword('');
      setConfirmation('');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : '目前無法設定加密保存，請改選本次不保存。');
    }
  };

  return (
    <div className="app-shell vault-shell">
      <header className="brand-header compact"><BrandIdentity /></header>
      <main className="vault-main">
        <p className="section-kicker">開始探照之前</p>
        <h1>選擇要不要保存</h1>
        <section className="vault-explanation" aria-describedby="vault-warning">
          <h2>想在之後繼續，可以設定恢復密碼</h2>
          <p>妳的進度與完成卡會以加密方式保存在這台裝置。密碼只用來在本機加密及解鎖，不會傳到伺服器；網站也不會收到妳的答案。</p>
          <p>若與他人共用裝置，請使用只有妳知道的密碼；未輸入正確密碼前，探索答案和完成卡不會顯示。</p>
          <p id="vault-warning" className="vault-warning">請記住這組密碼。忘記密碼後，沒有人能替妳找回紀錄。</p>
          <p>不需要輸入姓名、電話或個人故事。若選擇不保存，關閉或重新整理網站後，本次進度就無法恢復。</p>
        </section>

        {hasExistingRecord && (
          <section className="vault-existing-note" aria-label="此裝置已存在加密紀錄">
          <p>這台裝置已有一份加密紀錄。妳可以先輸入原恢復密碼解鎖，也可以清除舊紀錄。</p>
          <div className="vault-existing-actions">
            <button className="button secondary" disabled={isPreparing} onClick={onRestore} type="button">恢復原有紀錄</button>
            <button className="text-button danger" disabled={isPreparing} onClick={onClear} type="button">清除原有紀錄</button>
            </div>
            <p className="vault-warning">若確認保存這次探索，將取代這台裝置現有的加密紀錄。</p>
          </section>
        )}

        <form className="vault-form" onSubmit={submit}>
          <label htmlFor="new-recovery-password">設定恢復密碼（至少 8 個字元）</label>
          <input
            id="new-recovery-password"
            autoComplete="new-password"
            disabled={isPreparing}
            type="password"
            minLength={8}
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            required
          />
          <label htmlFor="confirm-recovery-password">再輸入一次恢復密碼</label>
          <input
            id="confirm-recovery-password"
            autoComplete="new-password"
            disabled={isPreparing}
            type="password"
            minLength={8}
            value={confirmation}
            onChange={(event) => setConfirmation(event.target.value)}
            required
          />
          {hasExistingRecord && (
            <label className="vault-confirm-row">
              <input type="checkbox" checked={replaceConfirmed} disabled={isPreparing} onChange={(event) => setReplaceConfirmed(event.target.checked)} />
              <span>我了解保存本次探索會取代這台裝置原有的加密紀錄</span>
            </label>
          )}
          {error && <p className="engine-error" role="alert">{error}</p>}
          <button className="button primary" type="submit" disabled={isPreparing || (hasExistingRecord && !replaceConfirmed)}>
            {isPreparing ? '正在設定本機加密…' : '設定密碼並開始保存'}
          </button>
        </form>

        <div className="vault-alternatives">
          {isPreparing && <button className="text-button" type="button" onClick={cancelSetup}>取消設定</button>}
          <button className="button secondary" type="button" onClick={chooseNotToSave}>
            {isPreparing ? '取消加密，改為本次不保存' : '本次不保存，繼續'}
          </button>
          <p>不保存模式只在目前開啟的頁面保留進度；暫停後可在同一頁繼續。</p>
          <button className="text-button" disabled={isPreparing} type="button" onClick={onBack}>返回封面</button>
        </div>
      </main>
    </div>
  );
}

export function RestoreVaultPage({
  error,
  isUnlocking,
  onUnlock,
  onCancelOperation,
  onClear,
  onBack,
}: {
  error: string | null;
  isUnlocking: boolean;
  onUnlock: (password: string) => Promise<void>;
  onCancelOperation: () => void;
  onClear: () => void;
  onBack: () => void;
}) {
  const [password, setPassword] = useState('');

  const cancelUnlock = () => {
    setPassword('');
    onCancelOperation();
  };

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    await onUnlock(password);
  };

  return (
    <div className="app-shell vault-shell">
      <header className="brand-header compact"><BrandIdentity /></header>
      <main className="vault-main">
        <p className="section-kicker">本機加密紀錄</p>
        <h1>恢復我的探索</h1>
        <section className="vault-explanation">
          <p>輸入妳設定的恢復密碼，紀錄會在這台裝置解鎖。解鎖前不會顯示探索答案或小行動卡。</p>
          <p className="vault-warning">密碼不會傳到伺服器；忘記密碼後，紀錄無法恢復。</p>
        </section>
        <form className="vault-form" onSubmit={submit}>
          <label htmlFor="restore-recovery-password">恢復密碼</label>
          <input
            id="restore-recovery-password"
            autoComplete="current-password"
            disabled={isUnlocking}
            type="password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            required
          />
          {error && <p className="engine-error" role="alert">{error}</p>}
          <button className="button primary" type="submit" disabled={isUnlocking || password.length === 0}>
            {isUnlocking ? '正在解鎖…' : '解鎖並恢復紀錄'}
          </button>
        </form>
        <div className="vault-alternatives">
          {isUnlocking && <button className="text-button" type="button" onClick={cancelUnlock}>取消恢復</button>}
          <button className="text-button danger" disabled={isUnlocking} type="button" onClick={onClear}>忘記密碼？清除無法恢復的紀錄</button>
          <button className="text-button" disabled={isUnlocking} type="button" onClick={onBack}>返回封面</button>
        </div>
      </main>
    </div>
  );
}

export function ClearVaultPage({ onConfirm, onCancel }: { onConfirm: () => void; onCancel: () => void }) {
  return (
    <div className="app-shell vault-shell">
      <header className="brand-header compact"><BrandIdentity /></header>
      <main className="vault-main vault-clear-main">
        <p className="section-kicker">清除本機資料</p>
        <h1>確定清除這台裝置的紀錄？</h1>
        <section className="vault-explanation">
          <p>這會刪除本機的加密探索紀錄及目前進度，之後無法恢復。此操作不會影響其他裝置。</p>
        </section>
        <button className="button danger-button" type="button" onClick={onConfirm}>確定清除紀錄</button>
        <button className="button secondary" type="button" onClick={onCancel}>保留紀錄</button>
      </main>
    </div>
  );
}
