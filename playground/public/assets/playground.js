'use strict';

const byId = id => document.getElementById(id);
const config = byId('playground-config').dataset;
const translations = JSON.parse(config.translations);
const languages = {en: 'English', de: 'Deutsch'};
let locale = document.documentElement.lang;
const t = key => key.split('.').reduce((value, part) => value?.[part], translations[locale]) ?? key;

const dropdown = byId('language-dropdown');
const form = byId('decode-form');
const input = byId('image');
const preview = byId('preview');
const dropzone = byId('dropzone');
const decodeButton = byId('decode-button');
const doctorButton = byId('doctor-button');
const csrf = form.querySelector('[name=_token]').value;

let resultState = JSON.parse(config.result);
let doctorState = JSON.parse(config.doctor);
let raw = resultState?.result ?? null;
let uploadError = null;
let file = null;
let previewUrl = null;
let selectionVersion = 0;
let languagePending = false;

// Theme preference and the next-action icon follow the CorePanel convention.
const media = matchMedia('(prefers-color-scheme: dark)');
const theme = byId('theme');
let themeMode = 'system';
try {
    themeMode = localStorage.getItem('qr-playground-theme') || 'system';
} catch {}
if (!['system', 'light', 'dark'].includes(themeMode)) themeMode = 'system';
const nextTheme = () => ({system: 'light', light: 'dark', dark: 'system'})[themeMode];
function applyTheme() {
    document.documentElement.dataset.theme = themeMode === 'system' ? (media.matches ? 'dark' : 'light') : themeMode;
    const next = nextTheme();
    theme.querySelectorAll('[data-theme-icon]').forEach(icon => icon.toggleAttribute('hidden', icon.dataset.themeIcon !== next));
    theme.title = t(next);
    theme.setAttribute('aria-label', t(next));
}
theme.addEventListener('click', () => {
    themeMode = nextTheme();
    try { localStorage.setItem('qr-playground-theme', themeMode); } catch {}
    applyTheme();
});
media.addEventListener('change', applyTheme);
applyTheme();

function render() {
    applyTheme();
    document.querySelectorAll('[data-i18n]').forEach(el => el.textContent = t(el.dataset.i18n));
    preview.alt = t('preview');
    byId('upload-error').textContent = uploadError ? t(uploadError) : '';
    const status = byId('result-status');
    status.className = 'status';
    byId('result-panel').hidden = raw === null;
    if (resultState?.failure) {
        status.textContent = t('errors.' + resultState.failure);
        status.classList.add('error');
    } else if (resultState?.requestFailed) {
        status.textContent = t('request_failed');
        status.classList.add('error');
    } else if (raw !== null) {
        status.textContent = t(raw === '' ? 'not_found' : 'found') + ' · ' + resultState.elapsed + ' ms';
        status.classList.add(raw === '' ? 'meta' : 'success');
        byId('result').value = raw;
    } else {
        status.textContent = t('empty');
    }
    byId('doctor-panel').hidden = !doctorState;
    if (doctorState) {
        byId('doctor-status').textContent = t(doctorState.requestFailed ? 'request_failed' : doctorState.healthy ? 'healthy' : 'unhealthy');
        byId('doctor-status').className = doctorState.healthy ? 'success' : 'error';
        byId('diagnostics').textContent = doctorState.diagnostics ?? '';
    }
}

async function post(url, data) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf},
        body: data,
    });
    if (response.status === 413) return {failure: 'upload_limit'};
    if (!response.ok && response.status !== 422) throw Error('request');
    return response.json();
}

function busy(button, active) {
    button.disabled = active;
    button.querySelector('.spinner').hidden = !active;
    button.setAttribute('aria-busy', String(active));
}

// Each selection owns its pending image fetch and decode. Older responses cannot
// replace newer selections, render outdated errors, or clear their loading state.
function beginSelection() {
    selectionVersion++;
    file = null;
    raw = null;
    resultState = null;
    uploadError = null;
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    preview.removeAttribute('src');
    preview.hidden = true;
    byId('image-meta').hidden = true;
    busy(decodeButton, false);
    render();
    return selectionVersion;
}

function choose(selected, version = beginSelection()) {
    if (!selected || version !== selectionVersion) return false;
    if (selected.size > 5 * 1024 * 1024) {
        uploadError = 'too_large';
        input.value = '';
        render();
        return false;
    }
    file = selected;
    previewUrl = URL.createObjectURL(file);
    preview.src = previewUrl;
    preview.hidden = false;
    byId('image-meta').hidden = false;
    byId('file-type').textContent = file.type || file.name.split('.').pop();
    byId('file-size').textContent = (file.size / 1024).toFixed(1) + ' KiB';
    byId('dimensions').textContent = '—';
    render();
    return true;
}

preview.addEventListener('load', () => {
    if (previewUrl) byId('dimensions').textContent = preview.naturalWidth + ' × ' + preview.naturalHeight + ' px';
});
preview.addEventListener('error', () => {
    if (!previewUrl) return;
    beginSelection();
    input.value = '';
    uploadError = 'validation';
    render();
});
input.addEventListener('change', () => {
    if (input.files[0]) choose(input.files[0]);
});
for (const event of ['dragenter', 'dragover']) {
    dropzone.addEventListener(event, e => { e.preventDefault(); dropzone.classList.add('dragging'); });
}
for (const event of ['dragleave', 'drop']) {
    dropzone.addEventListener(event, e => { e.preventDefault(); dropzone.classList.remove('dragging'); });
}
dropzone.addEventListener('drop', e => {
    if (!e.dataTransfer.files[0]) return;
    input.value = '';
    choose(e.dataTransfer.files[0]);
});

async function decodeSelected() {
    if (!file) {
        uploadError = 'validation';
        render();
        return;
    }
    const version = selectionVersion;
    uploadError = null;
    raw = null;
    resultState = null;
    render();
    busy(decodeButton, true);
    const data = new FormData();
    data.append('image', file);
    try {
        const result = await post(form.action, data);
        if (version !== selectionVersion) return;
        if (result.failure === 'upload_limit' || result.errors) {
            uploadError = result.failure === 'upload_limit' ? 'too_large' : 'validation';
            return;
        }
        resultState = result;
        raw = typeof result.result === 'string' ? result.result : null;
    } catch {
        if (version === selectionVersion) {
            resultState = {requestFailed: true};
            raw = null;
        }
    } finally {
        if (version === selectionVersion) {
            busy(decodeButton, false);
            render();
        }
    }
}
form.noValidate = true;
form.addEventListener('submit', e => {
    e.preventDefault();
    if (!decodeButton.disabled) void decodeSelected();
});
document.querySelectorAll('[data-sample]').forEach(button => button.addEventListener('click', async () => {
    const version = beginSelection();
    input.value = '';
    busy(decodeButton, true);
    try {
        const response = await fetch('/examples/' + button.dataset.sample);
        if (!response.ok) throw Error('sample');
        const blob = await response.blob();
        if (version !== selectionVersion) return;
        if (choose(new File([blob], button.dataset.sample + '.png', {type: 'image/png'}), version)) {
            await decodeSelected();
        }
    } catch {
        if (version === selectionVersion) {
            uploadError = 'request_failed';
            render();
        }
    } finally {
        if (version === selectionVersion) busy(decodeButton, false);
    }
}));

byId('doctor-form').addEventListener('submit', async e => {
    e.preventDefault();
    if (doctorButton.disabled) return;
    busy(doctorButton, true);
    try {
        doctorState = await post(e.currentTarget.action, new FormData(e.currentTarget));
    } catch {
        doctorState = {requestFailed: true};
    } finally {
        busy(doctorButton, false);
        render();
    }
});

function updateLanguage(next) {
    locale = next;
    document.documentElement.lang = locale;
    const summary = dropdown.querySelector('summary');
    const active = dropdown.querySelector('button[lang="' + locale + '"]');
    summary.querySelector('.locale-flag').replaceWith(active.querySelector('.locale-flag').cloneNode(true));
    summary.title = languages[locale];
    summary.setAttribute('aria-label', t('language') + ': ' + languages[locale]);
    dropdown.closest('nav').setAttribute('aria-label', t('language'));
    dropdown.querySelectorAll('button[lang]').forEach(button => {
        button.setAttribute('aria-current', String(button === active));
        button.querySelector('.check')?.remove();
        if (button === active) {
            const check = document.createElement('span');
            check.className = 'check';
            check.textContent = '✓';
            check.setAttribute('aria-hidden', 'true');
            button.append(check);
        }
    });
    dropdown.open = false;
    render();
}
dropdown.querySelectorAll('form').forEach(languageForm => languageForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (languagePending) return;
    languagePending = true;
    dropdown.querySelectorAll('button[lang]').forEach(button => button.disabled = true);
    try {
        const result = await post(languageForm.action, new FormData(languageForm));
        if (!languages[result.locale]) throw Error('locale');
        updateLanguage(result.locale);
    } catch {
        uploadError = 'request_failed';
        render();
    } finally {
        languagePending = false;
        dropdown.querySelectorAll('button[lang]').forEach(button => button.disabled = false);
    }
}));
document.addEventListener('click', e => { if (!dropdown.contains(e.target)) dropdown.open = false; });
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && dropdown.open) {
        dropdown.open = false;
        dropdown.querySelector('summary').focus();
    }
});

byId('copy').addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(raw ?? '');
        byId('copy').textContent = t('copied');
    } catch {
        byId('result').select();
        byId('copy').textContent = t('selected');
    }
});
byId('download').addEventListener('click', () => {
    const url = URL.createObjectURL(new Blob([raw ?? ''], {type: 'text/plain;charset=utf-8'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'qr-result.txt';
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
});

// Preserve server-rendered fallback validation feedback until interaction.
if (raw !== null) byId('result').value = raw;
