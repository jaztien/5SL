import { getOption, questionMap } from '../data/questionBank';
import type { FlowSession } from './types';

export const ENCRYPTED_STORAGE_KEY = 'life-lightmap:encrypted-session:v2';
const LEGACY_STORAGE_KEY = 'life-lightmap-private-test:v1';
const ENVELOPE_VERSION = 2;
const KDF_ITERATIONS = 600_000;
const MAX_ENVELOPE_LENGTH = 5_000_000;
const STAGE_COUNT = 5;
export const RECOVERY_PASSWORD_MIN_LENGTH = 8;

export type StoredExperience = {
  session: FlowSession;
  mode: 'prepare' | 'explore' | 'paused' | 'complete' | 'stage-intro';
  stageIntroIndex?: number;
  resumeMode?: 'explore' | 'stage-intro';
};

export type VaultSession = {
  key: CryptoKey;
  salt: Uint8Array;
  snapshot: string | null;
  persisted: boolean;
  allowOverwrite: boolean;
};

export type EncryptedExperienceRecord = {
  version: 2;
  algorithm: 'AES-GCM-256';
  kdf: 'PBKDF2-SHA-256';
  iterations: number;
  salt: string;
  iv: string;
  ciphertext: string;
};

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isStoredMode(value: unknown): value is StoredExperience['mode'] {
  return value === 'prepare' || value === 'explore' || value === 'paused' || value === 'complete' || value === 'stage-intro';
}

function isStageIndex(value: unknown): value is number {
  return Number.isInteger(value) && typeof value === 'number' && value >= 0 && value < STAGE_COUNT;
}

function isAnswerValue(questionId: string, value: unknown): boolean {
  if (!isRecord(value) || !Array.isArray(value.optionIds) || !value.optionIds.every((id) => typeof id === 'string')) {
    return false;
  }
  if (value.primaryOptionId !== undefined && typeof value.primaryOptionId !== 'string') return false;
  if (value.skipped !== undefined && typeof value.skipped !== 'boolean') return false;

  const optionIds = value.optionIds as string[];
  if (!optionIds.every((optionId) => Boolean(getOption(questionId, optionId)))) return false;
  if (typeof value.primaryOptionId === 'string' && !getOption(questionId, value.primaryOptionId)) return false;
  return true;
}

export function isStoredExperience(value: unknown): value is StoredExperience {
  if (!isRecord(value) || !isRecord(value.session) || !isStoredMode(value.mode)) return false;
  const session = value.session;
  if (
    !Array.isArray(session.path) ||
    session.path.length === 0 ||
    !session.path.every((id) => typeof id === 'string' && questionMap.has(id)) ||
    !isRecord(session.answers) ||
    typeof session.startedAt !== 'string' ||
    typeof session.updatedAt !== 'string'
  ) {
    return false;
  }

  const path = session.path as string[];
  const answers = session.answers;
  if (!Object.entries(answers).every(([id, answer]) => path.includes(id) && isAnswerValue(id, answer))) return false;

  const needsStageIndex = value.mode === 'stage-intro' || (value.mode === 'paused' && value.resumeMode === 'stage-intro');
  if (needsStageIndex && !isStageIndex(value.stageIntroIndex)) return false;
  if (value.stageIntroIndex !== undefined && !isStageIndex(value.stageIntroIndex)) return false;
  if (value.mode === 'paused' && value.resumeMode !== 'explore' && value.resumeMode !== 'stage-intro') return false;
  if (value.resumeMode !== undefined && value.mode !== 'paused') return false;
  return true;
}

function getCrypto(): Crypto {
  if (!globalThis.crypto?.subtle || typeof globalThis.crypto.getRandomValues !== 'function') {
    throw new Error('此瀏覽器不支援本機加密，請更新瀏覽器或選擇「本次不保存」。');
  }
  return globalThis.crypto;
}

function getVaultLockManager(): LockManager {
  const locks = globalThis.navigator?.locks;
  if (!locks || typeof locks.request !== 'function') {
    throw new Error('此瀏覽器暫不支援安全的本機多分頁保存。請更新瀏覽器，或選擇「本次不保存」。');
  }
  return locks;
}

const VAULT_WRITE_LOCK = 'step-step-to-light:encrypted-session';

function encodeBase64(bytes: Uint8Array): string {
  let binary = '';
  for (let index = 0; index < bytes.length; index += 1) binary += String.fromCharCode(bytes[index]);
  return btoa(binary);
}

function decodeBase64(encoded: string): Uint8Array {
  const binary = atob(encoded);
  const bytes = new Uint8Array(binary.length);
  for (let index = 0; index < binary.length; index += 1) bytes[index] = binary.charCodeAt(index);
  return bytes;
}

function toArrayBuffer(bytes: Uint8Array): ArrayBuffer {
  const copy = new Uint8Array(bytes.byteLength);
  copy.set(bytes);
  return copy.buffer;
}

function isEncryptedRecord(value: unknown): value is EncryptedExperienceRecord {
  return isRecord(value)
    && value.version === ENVELOPE_VERSION
    && value.algorithm === 'AES-GCM-256'
    && value.kdf === 'PBKDF2-SHA-256'
    && value.iterations === KDF_ITERATIONS
    && typeof value.salt === 'string'
    && typeof value.iv === 'string'
    && typeof value.ciphertext === 'string';
}

async function deriveKey(password: string, salt: Uint8Array): Promise<CryptoKey> {
  const crypto = getCrypto();
  const material = await crypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(password),
    'PBKDF2',
    false,
    ['deriveKey'],
  );
  return crypto.subtle.deriveKey(
    { name: 'PBKDF2', hash: 'SHA-256', salt: toArrayBuffer(salt), iterations: KDF_ITERATIONS },
    material,
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt', 'decrypt'],
  );
}

export async function createVaultSession(password: string, allowOverwrite = false): Promise<VaultSession> {
  if (password.length < RECOVERY_PASSWORD_MIN_LENGTH) {
    throw new Error(`恢復密碼至少需要 ${RECOVERY_PASSWORD_MIN_LENGTH} 個字元。`);
  }
  getVaultLockManager();
  const snapshot = window.localStorage.getItem(ENCRYPTED_STORAGE_KEY);
  if (snapshot !== null && !allowOverwrite) {
    throw new Error('此裝置已有加密紀錄。請先恢復或清除原紀錄，再設定新的恢復密碼。');
  }
  const crypto = getCrypto();
  const salt = crypto.getRandomValues(new Uint8Array(16));
  const key = await deriveKey(password, salt);
  if (window.localStorage.getItem(ENCRYPTED_STORAGE_KEY) !== snapshot) {
    throw new Error('本機紀錄剛在另一個分頁變更；為保護隱私，設定已取消。請重新整理後再試。');
  }
  return { key, salt, snapshot, persisted: false, allowOverwrite };
}

export async function encryptExperience(
  experience: StoredExperience,
  vault: VaultSession,
): Promise<EncryptedExperienceRecord> {
  if (!isStoredExperience(experience)) throw new Error('探索紀錄格式無效，無法保存。');
  const crypto = getCrypto();
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const plaintext = new TextEncoder().encode(JSON.stringify(experience));
  const encrypted = await crypto.subtle.encrypt(
    { name: 'AES-GCM', iv: toArrayBuffer(iv) },
    vault.key,
    toArrayBuffer(plaintext),
  );
  return {
    version: ENVELOPE_VERSION,
    algorithm: 'AES-GCM-256',
    kdf: 'PBKDF2-SHA-256',
    iterations: KDF_ITERATIONS,
    salt: encodeBase64(vault.salt),
    iv: encodeBase64(iv),
    ciphertext: encodeBase64(new Uint8Array(encrypted)),
  };
}

export async function writeEncryptedExperience(
  record: EncryptedExperienceRecord,
  vault: VaultSession,
  shouldCommit: () => boolean = () => true,
): Promise<boolean> {
  return getVaultLockManager().request(VAULT_WRITE_LOCK, { mode: 'exclusive' }, () => {
    if (!shouldCommit()) return false;
    const current = window.localStorage.getItem(ENCRYPTED_STORAGE_KEY);
    if (current !== vault.snapshot) {
      throw new Error('本機加密紀錄已在另一個分頁變更或清除；本次未覆寫，請重新解鎖。');
    }
    if (current !== null && !vault.persisted && !vault.allowOverwrite) {
      throw new Error('本機已有另一份加密紀錄；本次未覆寫，請先恢復或清除原紀錄。');
    }

    const serialized = JSON.stringify(record);
    window.localStorage.setItem(ENCRYPTED_STORAGE_KEY, serialized);
    if (window.localStorage.getItem(ENCRYPTED_STORAGE_KEY) !== serialized) {
      throw new Error('本機加密紀錄未能確認保存，請稍後再試。');
    }
    vault.snapshot = serialized;
    vault.persisted = true;
    vault.allowOverwrite = false;
    return true;
  });
}

export async function unlockExperience(password: string): Promise<{ experience: StoredExperience; vault: VaultSession }> {
  const raw = window.localStorage.getItem(ENCRYPTED_STORAGE_KEY);
  if (!raw || raw.length > MAX_ENVELOPE_LENGTH) throw new Error('找不到有效的加密紀錄。');

  try {
    const parsed: unknown = JSON.parse(raw);
    if (!isEncryptedRecord(parsed)) throw new Error('invalid encrypted record');
    const salt = decodeBase64(parsed.salt);
    const iv = decodeBase64(parsed.iv);
    const ciphertext = decodeBase64(parsed.ciphertext);
    if (salt.length !== 16 || iv.length !== 12 || ciphertext.length < 16) throw new Error('invalid cryptographic parameters');

    const key = await deriveKey(password, salt);
    const decrypted = await getCrypto().subtle.decrypt(
      { name: 'AES-GCM', iv: toArrayBuffer(iv) },
      key,
      toArrayBuffer(ciphertext),
    );
    const experience: unknown = JSON.parse(new TextDecoder().decode(decrypted));
    if (!isStoredExperience(experience)) throw new Error('invalid experience payload');
    if (window.localStorage.getItem(ENCRYPTED_STORAGE_KEY) !== raw) throw new Error('record changed during unlock');
    return { experience, vault: { key, salt, snapshot: raw, persisted: true, allowOverwrite: false } };
  } catch {
    throw new Error('無法解鎖；請確認密碼。忘記恢復密碼後，紀錄無法恢復。');
  }
}

export function hasEncryptedExperience(): boolean {
  try {
    return window.localStorage.getItem(ENCRYPTED_STORAGE_KEY) !== null;
  } catch {
    return false;
  }
}

export function clearLegacyExperience(): boolean {
  const existing = window.localStorage.getItem(LEGACY_STORAGE_KEY);
  if (existing === null) return false;
  window.localStorage.removeItem(LEGACY_STORAGE_KEY);
  return true;
}

export async function clearExperience(): Promise<void> {
  const remove = () => {
    window.localStorage.removeItem(ENCRYPTED_STORAGE_KEY);
    window.localStorage.removeItem(LEGACY_STORAGE_KEY);
  };
  const locks = globalThis.navigator?.locks;
  if (!locks || typeof locks.request !== 'function') {
    remove();
    return;
  }
  await locks.request(VAULT_WRITE_LOCK, { mode: 'exclusive' }, remove);
}
