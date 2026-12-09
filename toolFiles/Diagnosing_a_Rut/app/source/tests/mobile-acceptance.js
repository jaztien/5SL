// Run only in the dev Preview console; this file is not included in the production build.
export async function installMobileFrame(width = 390, height = 844) {
  document.getElementById('mobile-acceptance-frame')?.remove();
  const frame = document.createElement('iframe');
  frame.id = 'mobile-acceptance-frame';
  frame.src = '/';
  frame.style.cssText = `position:fixed;z-index:2147483647;top:0;left:0;width:${width}px;height:${height}px;border:0;background:white;`;
  await new Promise((resolve) => {
    frame.addEventListener('load', resolve, { once: true });
    document.body.appendChild(frame);
    if (frame.contentDocument?.readyState === 'complete') resolve(undefined);
  });
  for (let attempt = 0; attempt < 50 && !frame.contentDocument?.querySelector('.app-shell'); attempt += 1) {
    await new Promise((resolve) => setTimeout(resolve, 100));
  }
  if (!frame.contentDocument?.querySelector('.app-shell')) throw new Error('Mobile Preview did not mount the React App');
  return frame;
}

export function createRunner(frame) {
  const getDoc = () => frame.contentDocument;
  const sleep = (ms = 100) => new Promise((resolve) => setTimeout(resolve, ms));
  const assert = (condition, message) => {
    if (!condition) throw new Error(message);
  };
  const log = [];
  const capture = [];
  let path = [];
  const currentDoc = () => {
    const doc = getDoc();
    assert(doc?.querySelector('#root'), 'App not loaded');
    return doc;
  };
  const findButton = (text) => Array.from(currentDoc().querySelectorAll('button')).find((button) => button.textContent.trim() === text);
  const click = async (target) => {
    const button = typeof target === 'string' ? findButton(target) : target;
    assert(button, `Missing button: ${target}`);
    assert(!button.disabled, `Disabled button: ${button.textContent}`);
    button.scrollIntoView({ block: 'center' });
    button.click();
    await sleep();
  };
  const fill = async (id, value) => {
    const input = currentDoc().getElementById(id);
    assert(input, `Missing input ${id}`);
    const setter = Object.getOwnPropertyDescriptor(frame.contentWindow.HTMLInputElement.prototype, 'value').set;
    setter.call(input, value);
    input.dispatchEvent(new frame.contentWindow.Event('input', { bubbles: true }));
    await sleep(30);
  };
  const waitUntil = async (predicate, message, attempts = 100) => {
    for (let attempt = 0; attempt < attempts; attempt += 1) {
      if (predicate()) return;
      await sleep(100);
    }
    throw new Error(message);
  };
  const waitSaved = () => waitUntil(() => currentDoc().querySelector('.vault-save-status')?.textContent.startsWith('已加密'), 'Encrypted save did not finish');
  const checkLayout = (label) => {
    const doc = currentDoc();
    const win = frame.contentWindow;
    const width = win.innerWidth;
    const brand = doc.querySelector('.brand-lockup');
    assert(brand?.textContent === '步步向光｜生命卡點探照燈', `Brand mismatch at ${label}`);
    assert(brand.querySelectorAll('.brand-mark i').length === 3, `Color brand icon missing at ${label}`);
    assert(doc.documentElement.scrollWidth <= width + 1, `Horizontal overflow at ${label}: ${doc.documentElement.scrollWidth}/${width}`);
    const targets = doc.querySelectorAll('.brand-name span, .completion-main > h2 span, button');
    for (const element of targets) {
      if (element.closest('.download-capture-wrap')) continue;
      const rect = element.getBoundingClientRect();
      if (rect.width === 0 || rect.height === 0) continue;
      assert(rect.left >= -1 && rect.right <= width + 1, `Text/button outside viewport at ${label}: ${element.textContent}`);
    }
    const header = doc.querySelector('.explore-header, .stage-intro-topbar');
    if (header) {
      const brandRect = brand.getBoundingClientRect();
      for (const button of header.querySelectorAll('button')) {
        const rect = button.getBoundingClientRect();
        const overlaps = rect.left < brandRect.right && rect.right > brandRect.left && rect.top < brandRect.bottom && rect.bottom > brandRect.top;
        assert(!overlaps, `Brand/control overlap at ${label}`);
      }
    }
    const steps = Array.from(doc.querySelectorAll('.stage-step'));
    if (steps.length) {
      const stageIndex = Number(doc.querySelector('[data-stage].app-shell')?.dataset.stage ?? doc.querySelector('.stage-intro-main')?.dataset.stage);
      const completed = Boolean(doc.querySelector('.completion-shell'));
      for (let index = 0; index < steps.length; index += 1) {
        const expected = completed || index < stageIndex ? 'done' : index === stageIndex ? 'active' : 'future';
        assert(steps[index].classList.contains(expected), `Wrong progress state ${label}: ${index}/${expected}/${steps[index].className}`);
        assert(win.getComputedStyle(steps[index].querySelector('.stage-segment')).height === '3px', 'Progress is not a thin line');
      }
    }
    const snapshot = { label, width, pageHeight: doc.documentElement.scrollHeight, steps: steps.map((step) => step.className) };
    log.push(snapshot);
    return snapshot;
  };
  const reopen = async () => {
    const fresh = await installMobileFrame(Number.parseInt(frame.style.width), Number.parseInt(frame.style.height));
    frame = fresh;
    return currentDoc();
  };
  const configureEncrypted = async (password) => {
    checkLayout('privacy-choice');
    assert(currentDoc().body.textContent.includes('忘記密碼後'), 'Missing password warning');
    await fill('new-recovery-password', password);
    await fill('confirm-recovery-password', password);
    const replace = currentDoc().querySelector('.vault-confirm-row input');
    if (replace) { replace.click(); await sleep(); }
    await click('設定密碼並開始保存');
    await waitUntil(() => currentDoc().querySelector('.prepare-shell'), 'Password setup did not complete');
    await waitSaved();
    checkLayout('prepare');
  };
  const beginEncrypted = async (password) => {
    await click('開始探照');
    await configureEncrypted(password);
  };
  const beginNewAfterCurrent = async (password) => {
    await click('開始新的探索');
    await configureEncrypted(password);
  };
  const restore = async (password) => {
    checkLayout('locked-cover');
    assert(!currentDoc().querySelector('.question-title, #question-title, .action-card'), 'Private data visible while locked');
    await click('恢復我的加密紀錄');
    await fill('restore-recovery-password', password);
    await click('解鎖並恢復紀錄');
    await sleep(1000);
  };
  const runJourney = async ({ pickLongest = false, forceCycle = false } = {}) => {
    const seenStageIntros = [];
    const visitedTitles = [];
    for (let guard = 0; guard < 150; guard += 1) {
      const doc = currentDoc();
      if (doc.querySelector('.completion-shell')) {
        checkLayout('complete');
        assert(doc.querySelector('.completion-main > h2').textContent === '這一小步，由妳自己選擇。', 'Completion title changed');
        assert(doc.querySelectorAll('.action-card-line').length === 4, 'Missing actual four result fields');
        await waitSaved();
        log.push({ label: 'journey-complete', seenStageIntros, questions: visitedTitles.length, forceCycle });
        path = visitedTitles;
        return { seenStageIntros, questions: visitedTitles.length };
      }
      if (doc.querySelector('.prepare-shell')) {
        const continueButton = Array.from(doc.querySelectorAll('button')).find((button) => button.textContent.includes('我已圈出一件事'));
        await click(continueButton);
        continue;
      }
      if (doc.querySelector('.stage-intro-shell')) {
        const index = Number(doc.querySelector('.stage-intro-shell').dataset.stage);
        seenStageIntros.push(index);
        checkLayout(`stage-intro-${index}`);
        await click(doc.querySelector('.stage-button'));
        continue;
      }
      const title = doc.querySelector('#question-title')?.textContent;
      assert(title, `Missing question or completion at iteration ${guard}`);
      checkLayout(`question-${visitedTitles.length}`);
      visitedTitles.push(title);
      const isMulti = Boolean(doc.querySelector('.options-multi'));
      assert(doc.querySelector('.selection-hint').textContent === (isMulti ? '可複選，請選出所有符合妳的答案' : '請選擇一項最符合妳的答案'), 'Question selection hint mismatch');
      let options = Array.from(doc.querySelectorAll('.option-button'));
      if (options.length === 0) { await sleep(250); continue; }
      const cycleOption = forceCycle ? options.find((button) => button.textContent.includes('目前我覺得做不到')) : null;
      if (pickLongest) options.sort((a, b) => b.textContent.length - a.textContent.length);
      await click(cycleOption ?? options[0]);
      if (isMulti && options.length >= 2 && !cycleOption) {
        const nextOption = Array.from(currentDoc().querySelectorAll('.option-button')).find((button) => button.getAttribute('aria-pressed') !== 'true');
        if (nextOption) await click(nextOption);
      }
      const selected = currentDoc().querySelectorAll('.option-button[aria-pressed="true"]');
      assert(selected.length >= 1, 'Option selection not retained');
      if (!isMulti) assert(selected.length === 1, 'Single-choice has multiple selections');
      const primary = currentDoc().querySelector('.primary-selection button');
      if (primary) await click(primary);
      await click('繼續');
      await waitSaved();
    }
    throw new Error('Journey did not complete after 150 iterations');
  };
  const capturePng = async (label = 'actual-results') => {
    const win = frame.contentWindow;
    const doc = currentDoc();
    const card = doc.querySelector('.download-action-card');
    assert(card, 'No PNG card');
    assert(card.querySelectorAll('button, nav, input').length === 0, 'Controls in PNG card');
    assert(!/Manus|私密測試|未公開/.test(card.textContent), 'Test/platform label in PNG card');
    assert(card.querySelectorAll('.download-card-line').length === 4, 'PNG card is not using four results');
    const beforeWidth = card.scrollWidth;
    const beforeHeight = card.scrollHeight;
    const originalClick = win.HTMLAnchorElement.prototype.click;
    let dataUrl = null;
    win.HTMLAnchorElement.prototype.click = function () { dataUrl = this.href; };
    try {
      await click('下載我的向光小行動卡');
      await waitUntil(() => dataUrl || doc.querySelector('.completion-main .engine-error'), 'PNG export timeout');
      assert(dataUrl?.startsWith('data:image/png;base64,'), doc.querySelector('.engine-error')?.textContent ?? 'PNG data was not produced');
      const image = new win.Image();
      image.src = dataUrl;
      await new Promise((resolve, reject) => { image.onload = resolve; image.onerror = reject; });
      assert(image.naturalWidth === beforeWidth && image.naturalHeight === beforeHeight, 'PNG dimensions do not match card');
      const item = { label, width: image.naturalWidth, height: image.naturalHeight, chars: card.textContent.length, dataUrl };
      capture.push(item);
      log.push({ ...item, dataUrl: '<local PNG>' });
      return { width: item.width, height: item.height, chars: item.chars };
    } finally { win.HTMLAnchorElement.prototype.click = originalClick; }
  };
  return { click, fill, sleep, waitUntil, waitSaved, checkLayout, reopen, beginEncrypted, beginNewAfterCurrent, restore, runJourney, capturePng, log, capture, getDoc: currentDoc, getFrame: () => frame, getPath: () => path };
}
