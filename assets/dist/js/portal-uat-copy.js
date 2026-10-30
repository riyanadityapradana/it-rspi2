'use strict';
document.querySelectorAll('[data-uat-card]').forEach(function (card) {
  const input = card.querySelector('#pti-uat-url');
  const button = card.querySelector('[data-uat-copy]');
  const label = card.querySelector('[data-uat-expiry-label]');
  const feedback = card.querySelector('[data-uat-copy-status]');
  const expires = Number(card.dataset.uatExpires);
  const serverNow = Number(card.dataset.uatServerNow);
  const started = performance.now();
  const currentTime = function () { return serverNow + performance.now() - started; };
  const expire = function () {
    if (!expires || !input.value || currentTime() < expires) return false;
    button.disabled = true;
    button.classList.remove('btn-primary'); button.classList.add('btn-secondary');
    label.textContent = 'Tautan telah kedaluwarsa. Hubungi tim IT untuk tindak lanjut.';
    label.classList.remove('text-muted'); label.classList.add('text-danger');
    feedback.textContent = '';
    return true;
  };
  const fallbackCopy = function (url) {
    // HTTP lokal memakai fallback; kotak URL yang terlihat tetap berisi alamat lokal.
    const text = document.createElement('textarea');
    const previousFocus = document.activeElement;
    text.value = url;
    text.readOnly = true;
    text.style.position = 'fixed'; text.style.left = '-9999px';
    document.body.appendChild(text);
    try {
      text.focus(); text.select(); text.setSelectionRange(0, text.value.length);
      if (!document.execCommand('copy')) throw new Error('Clipboard unavailable');
    } finally {
      text.remove();
      if (previousFocus && previousFocus.focus) previousFocus.focus();
    }
  };
  button.addEventListener('click', async function () {
    if (expire() || button.disabled) return;
    const copyUrl = input.value.replace(/^http:\/\/192\.168\.1\.108\//, 'https://it.rspelitainsani.com/');
    try {
      if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
        try { await navigator.clipboard.writeText(copyUrl); } catch (error) { fallbackCopy(copyUrl); }
      } else { fallbackCopy(copyUrl); }
      if (!expire()) { feedback.className = 'd-block mt-2 small text-success'; feedback.textContent = 'Tautan disalin!'; }
    } catch (error) {
      feedback.className = 'd-block mt-2 small text-danger';
      feedback.textContent = 'Tautan belum dapat disalin otomatis. Periksa izin clipboard, lalu coba lagi.';
    }
  });
  expire();
  if (expires && input.value) {
    const timer = window.setInterval(function () { if (expire()) window.clearInterval(timer); }, 1000);
    document.addEventListener('visibilitychange', expire);
    window.addEventListener('focus', expire);
  }
});
