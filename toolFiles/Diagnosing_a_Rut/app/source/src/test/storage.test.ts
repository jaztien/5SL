import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { questionMap } from '../data/questionBank';
import {
  clearExperience,
  clearLegacyExperience,
  createVaultSession,
  encryptExperience,
  ENCRYPTED_STORAGE_KEY,
  hasEncryptedExperience,
  isStoredExperience,
  unlockExperience,
  writeEncryptedExperience,
  type StoredExperience,
} from '../engine/storage';

const LEGACY_KEY = 'life-lightmap-private-test:v1';
const localValues = new Map<string, string>();
const originalNavigator = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
const entryQuestion = questionMap.get('L1-Q01');
if (!entryQuestion) throw new Error('測試需要 L1-Q01');

const validExperience = (): StoredExperience => ({
  session: {
    path: [entryQuestion.id],
    answers: { [entryQuestion.id]: { optionIds: ['A01'] } },
    startedAt: '2026-11-02T00:00:00.000Z',
    updatedAt: '2026-11-02T00:00:00.000Z',
  },
  mode: 'explore',
});

beforeEach(() => {
  localValues.clear();
  Object.defineProperty(globalThis, 'navigator', {
    configurable: true,
    value: { locks: { request: async (_name: string, _options: unknown, action: () => unknown) => action() } },
  });
  Object.defineProperty(globalThis, 'window', {
    configurable: true,
    value: {
      localStorage: {
        getItem: (key: string) => localValues.get(key) ?? null,
        setItem: (key: string, value: string) => localValues.set(key, value),
        removeItem: (key: string) => localValues.delete(key),
      },
    },
  });
});

afterEach(() => {
  localValues.clear();
  if (originalNavigator) Object.defineProperty(globalThis, 'navigator', originalNavigator);
  else Reflect.deleteProperty(globalThis, 'navigator');
});

describe('本機加密續答保護', () => {
  it('只在加密封套儲存答案，不留下密碼或答案明文；重開後可用正確密碼解鎖', async () => {
    const marker = 'PRIVATE-ANSWER-MARKER';
    const experience = validExperience();
    experience.session.updatedAt = marker;
    const serializedExperience = JSON.stringify(experience);
    expect(isStoredExperience(experience)).toBe(true);

    const vault = await createVaultSession('a-long-local-recovery-passphrase');
    const encrypted = await encryptExperience(experience, vault);
    await writeEncryptedExperience(encrypted, vault);

    const storedText = localValues.get(ENCRYPTED_STORAGE_KEY) ?? '';
    expect(storedText).toContain('AES-GCM-256');
    expect(storedText).toContain('PBKDF2-SHA-256');
    expect(storedText).not.toContain('a-long-local-recovery-passphrase');
    expect(storedText).not.toContain(marker);
    expect(storedText).not.toContain(serializedExperience);

    const reopened = await unlockExperience('a-long-local-recovery-passphrase');
    expect(reopened.experience).toEqual(experience);
    expect(hasEncryptedExperience()).toBe(true);
  });

  it('錯誤密碼及遭竄改的密文皆不能取得任何探索資料', async () => {
    const vault = await createVaultSession('another-recovery-passphrase');
    await writeEncryptedExperience(await encryptExperience(validExperience(), vault), vault);

    await expect(unlockExperience('incorrect-password')).rejects.toThrow('忘記恢復密碼後，紀錄無法恢復');

    const saved = JSON.parse(localValues.get(ENCRYPTED_STORAGE_KEY) ?? '{}') as { ciphertext: string };
    saved.ciphertext = `${saved.ciphertext.slice(0, -4)}AAAA`;
    localValues.set(ENCRYPTED_STORAGE_KEY, JSON.stringify(saved));
    await expect(unlockExperience('another-recovery-passphrase')).rejects.toThrow('無法解鎖');
  });

  it('不接受弱密碼，不保存模式無須建立或寫入加密紀錄', async () => {
    await expect(createVaultSession('short')).rejects.toThrow('至少需要 8 個字元');
    expect(hasEncryptedExperience()).toBe(false);
    expect(localValues.size).toBe(0);
  });

  it('刪除舊版未加密存檔且清除功能移除新舊所有本機紀錄', async () => {
    localValues.set(LEGACY_KEY, JSON.stringify(validExperience()));
    expect(clearLegacyExperience()).toBe(true);
    expect(localValues.has(LEGACY_KEY)).toBe(false);

    const vault = await createVaultSession('clear-this-local-record');
    await writeEncryptedExperience(await encryptExperience(validExperience(), vault), vault);
    expect(hasEncryptedExperience()).toBe(true);
    await clearExperience();
    expect(localValues.size).toBe(0);
    expect(hasEncryptedExperience()).toBe(false);
  });

  it('拒絕另一分頁覆寫及在紀錄清除後復活舊內容', async () => {
    const first = await createVaultSession('first-tab-recovery-password');
    const second = await createVaultSession('second-tab-recovery-password');
    const firstRecord = await encryptExperience(validExperience(), first);
    const secondRecord = await encryptExperience(validExperience(), second);

    await writeEncryptedExperience(firstRecord, first);
    await expect(writeEncryptedExperience(secondRecord, second)).rejects.toThrow('另一個分頁變更');
    await expect(unlockExperience('second-tab-recovery-password')).rejects.toThrow('無法解鎖');
    expect((await unlockExperience('first-tab-recovery-password')).experience).toEqual(validExperience());

    await clearExperience();
    await expect(writeEncryptedExperience(await encryptExperience(validExperience(), first), first)).rejects.toThrow('另一個分頁變更');
    expect(hasEncryptedExperience()).toBe(false);
  });

  it('加密計算完成後若操作已取消，就不寫入任何紀錄', async () => {
    const vault = await createVaultSession('cancelled-operation-password');
    const record = await encryptExperience(validExperience(), vault);
    const committed = await writeEncryptedExperience(record, vault, () => false);

    expect(committed).toBe(false);
    expect(localValues.has(ENCRYPTED_STORAGE_KEY)).toBe(false);
  });
});
