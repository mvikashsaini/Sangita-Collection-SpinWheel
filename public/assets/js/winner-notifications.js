(function () {
  'use strict';
  if (!window.fetch || window.__sangitaWinnerNotificationsLoaded) return;
  window.__sangitaWinnerNotificationsLoaded = true;

  var STORAGE_KEY = 'sangita_wn_dismissed';
  var dismissed = false;
  try { dismissed = sessionStorage.getItem(STORAGE_KEY) === '1'; } catch (e) {}
  var settings = null, enabled = false, firstShown = false;
  var items = [], localItems = [], seen = new Set();
  var current = null, shownCount = 0, lastStart = 0, firstReadyAt = null;
  var nextTimer = null, hideTimer = null, fadeTimer = null, pollTimer = null;
  var fetching = false, clockOffset = 0, pollAgain = false;

  function bounded(value, fallback, min, max) {
    if (value === null || value === undefined || value === '') return fallback;
    var n = Number(value);
    return Number.isFinite(n) ? Math.max(min, Math.min(max, Math.floor(n))) : fallback;
  }
  function flag(value) { return value === true || value === 1 || value === '1' || value === 'true'; }
  function config(raw) {
    raw = raw || {};
    var position = String(raw.position || 'bottom-center').toLowerCase().replace(/_/g, '-');
    if (position === 'left' || position === 'right' || position === 'center') position = 'bottom-' + position;
    if (['bottom-left', 'bottom-center', 'bottom-right'].indexOf(position) === -1) position = 'bottom-center';
    var duration = bounded(raw.duration, 5, 3, 10);
    return {
      firstDelay: bounded(raw.first_delay, 8, 0, 60),
      duration: duration,
      interval: Math.max(duration + 2, bounded(raw.interval, 15, 8, 120)),
      poll: bounded(raw.poll == null ? raw.poll_interval : raw.poll, 30, 15, 120),
      sessionCap: bounded(raw.session_cap, 0, 0, 100),
      position: position
    };
  }
  function blocked() {
    var modal = document.querySelector('.modal.is-open, dialog[open], .modal[aria-modal="true"][aria-hidden="false"]');
    var label = document.getElementById('spinBtnLabel');
    return document.hidden || !!modal || !!(label && /spinning/i.test(label.textContent || ''));
  }
  function canShow() {
    return !dismissed && enabled && settings && !blocked() && (!settings.sessionCap || shownCount < settings.sessionCap);
  }
  function cancelNext() { clearTimeout(nextTimer); nextTimer = null; }
  function stopPolling() { clearTimeout(pollTimer); pollTimer = null; }
  function applyPosition(el) {
    var p = settings ? settings.position : 'bottom-center';
    el.classList.remove('wt-bottom-left', 'wt-bottom-center', 'wt-bottom-right');
    el.classList.add('wt-' + p);
  }
  function ensureEl() {
    var el = document.getElementById('winnerToast');
    if (el) return el;
    el = document.createElement('div');
    el.id = 'winnerToast';
    el.className = 'wt-bottom-center';
    el.hidden = true;
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    el.setAttribute('aria-atomic', 'true');
    el.innerHTML = '<div class="wt-card">'
      + '<div class="wt-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h8v5a4 4 0 0 1-8 0V3ZM8 5H4v2a4 4 0 0 0 4 4m8-6h4v2a4 4 0 0 1-4 4m-4 1v5m-4 4h8m-7-4h6v4"/></svg></div>'
      + '<div class="wt-content"><div id="wtKicker"></div>'
      + '<div id="wtText"></div><div id="wtMeta"></div></div>'
      + '<button type="button" id="wtClose" aria-label="Dismiss winner notifications"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg></button></div>';
    (document.body || document.documentElement).appendChild(el);
    applyPosition(el);
    el.querySelector('#wtClose').addEventListener('click', function () {
      dismissed = true;
      try { sessionStorage.setItem(STORAGE_KEY, '1'); } catch (e) {}
      stopPolling(); cancelNext(); hide(true);
      items = []; localItems = [];
    });
    return el;
  }
  function hide(immediate) {
    clearTimeout(hideTimer); hideTimer = null;
    clearTimeout(fadeTimer); fadeTimer = null;
    current = null;
    var el = document.getElementById('winnerToast');
    if (!el) return;
    el.classList.remove('wt-visible');
    if (immediate) el.hidden = true;
    else fadeTimer = setTimeout(function () {
      if (!current) el.hidden = true;
    }, 260);
  }
  function relativeTime(iso) {
    var t = Date.parse(iso);
    if (!Number.isFinite(t)) return '';
    var s = Math.max(0, Math.floor((Date.now() + clockOffset - t) / 1000));
    if (s < 60) return 'just now';
    var m = Math.floor(s / 60), h = Math.floor(m / 60), d = Math.floor(h / 24);
    if (m < 60) return m + (m === 1 ? ' minute ago' : ' minutes ago');
    if (h < 24) return h + (h === 1 ? ' hour ago' : ' hours ago');
    return d + (d === 1 ? ' day ago' : ' days ago');
  }
  function clean(raw) {
    if (!raw || typeof raw !== 'object' || !raw.key || !raw.prize_label) return null;
    var type = raw.type;
    if (type !== 'real' && type !== 'promotional' && type !== 'preview') return null;
    var item = {key: String(raw.key), type: type === 'real' ? 'real' : 'preview', prize_label: String(raw.prize_label).trim().slice(0, 150)};
    if (!item.prize_label) return null;
    if (item.type === 'real') {
      if (typeof raw.display_name !== 'string' || !raw.display_name.trim() || !Number.isFinite(Date.parse(raw.won_at))) return null;
      item.display_name = raw.display_name.trim().split(/\s+/)[0].slice(0, 60);
      item.won_at = raw.won_at;
    }
    if (item.type === 'preview') {
      var msg = typeof raw.message === 'string' ? raw.message.trim().slice(0, 120) : '';
      // Show only generic celebratory copy, never simulated winner activity.
      if (msg && !/\b(won|winner|winning|ago|just now|redeemed|customer)\b/i.test(msg)) item.message = msg;
    }
    return item;
  }
  function render(item) {
    if (!canShow()) return;
    var el = ensureEl();
    clearTimeout(fadeTimer); fadeTimer = null;
    current = item;
    applyPosition(el);
    var kicker = el.querySelector('#wtKicker'), text = el.querySelector('#wtText'), meta = el.querySelector('#wtMeta');
    if (item.type === 'self') {
      kicker.textContent = 'CONGRATULATIONS';
      text.textContent = 'You won ' + item.prize_label + '!';
      meta.textContent = 'Your shopping reward';
    } else if (item.type === 'real') {
      kicker.textContent = 'RECENT WINNER';
      text.textContent = item.display_name + ' won ' + item.prize_label + '!';
      meta.textContent = relativeTime(item.won_at);
    } else {
      kicker.textContent = 'REWARD PREVIEW';
      text.textContent = 'You could win ' + item.prize_label + '!';
      meta.textContent = (item.message ? item.message + ' \u2022 ' : '') + 'Example reward \u2022 Terms apply';
    }
    el.hidden = false;
    el.classList.remove('wt-visible');
    void el.offsetHeight;
    el.classList.add('wt-visible');
    firstShown = true; shownCount++; lastStart = Date.now();
    if (item.type !== 'self') {
      if (items.length && items.every(function (entry) { return seen.has(entry.key); })) seen.clear();
      seen.add(item.key);
    }
    hideTimer = setTimeout(function () { hide(false); schedule(); }, settings.duration * 1000);
  }
  function candidate() {
    if (localItems.length) return localItems[0];
    // Display each item once per cycle; allow a new cycle after all have appeared.
    var next = items.find(function (item) { return !seen.has(item.key); });
    if (next || !items.length) return next;
    return items[0];
  }
  function schedule() {
    if (nextTimer !== null || current || !canShow() || !candidate()) return;
    if (firstReadyAt === null) firstReadyAt = Date.now();
    var wait = !firstShown ? Math.max(0, firstReadyAt + settings.firstDelay * 1000 - Date.now()) : Math.max(0, lastStart + settings.interval * 1000 - Date.now());
    if (localItems.length) wait = Math.min(wait, 400);
    nextTimer = setTimeout(function () {
      nextTimer = null;
      if (!canShow()) return;
      var item = localItems.length ? localItems.shift() : candidate();
      if (item) render(item);
    }, wait);
  }
  function syncVisibility() {
    if (dismissed) return;
    if (blocked()) { cancelNext(); if (current) hide(true); }
    else schedule();
  }
  function disable() {
    enabled = false; items = []; localItems = []; firstReadyAt = null;
    cancelNext(); hide(true);
  }
  function schedulePoll() {
    stopPolling();
    if (!dismissed && !document.hidden) pollTimer = setTimeout(poll, (settings ? settings.poll : 30) * 1000);
  }
  function poll() {
    stopPolling();
    if (dismissed || document.hidden) return;
    if (fetching) { pollAgain = true; return; }
    fetching = true;
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timeout = controller ? setTimeout(function () { controller.abort(); }, 10000) : null;
    var opts = {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}};
    if (controller) opts.signal = controller.signal;
    Promise.resolve().then(function () { return fetch('api/winner-notifications.php', opts); })
      .then(function (response) { if (!response.ok) throw new Error('Notification API error'); return response.json(); })
      .then(function (data) {
        if (dismissed) return;
        if (!data || !flag(data.enabled)) { disable(); return; }
        settings = config(data.display);
        enabled = true;
        var server = Date.parse(data.server_time);
        clockOffset = Number.isFinite(server) ? server - Date.now() : 0;
        var keys = new Set();
        items = (Array.isArray(data.items) ? data.items : []).slice(0, 100).map(clean).filter(function (item) {
          if (!item || keys.has(item.key)) return false;
          keys.add(item.key); return true;
        });
        // A fresh API snapshot supersedes deleted, disabled or withdrawn records.
        seen.forEach(function (key) { if (!keys.has(key)) seen.delete(key); });
        if (current && current.type !== 'self' && !keys.has(current.key)) hide(true);
        if (current && current.type !== 'self') {
          var fresh = items.find(function (item) { return item.key === current.key; });
          if (fresh && (fresh.prize_label !== current.prize_label || fresh.display_name !== current.display_name || fresh.won_at !== current.won_at || fresh.type !== current.type || fresh.message !== current.message)) hide(true);
        }
        var el = document.getElementById('winnerToast');
        if (el) {
          applyPosition(el);
          if (current && current.type === 'real') el.querySelector('#wtMeta').textContent = relativeTime(current.won_at);
        }
        cancelNext(); syncVisibility();
      }).catch(function () {
        // Fail closed; do not continue displaying potentially withdrawn records.
        disable();
      }).finally(function () {
        clearTimeout(timeout); fetching = false;
        if (pollAgain && !dismissed && !document.hidden) { pollAgain = false; poll(); }
        else { pollAgain = false; schedulePoll(); }
      });
  }
  window.SANGITA_NOTIFY_WIN = function (prizeLabel) {
    // Call only after a successful backend spin. This is local to the winner's browser.
    if (dismissed || (settings && !enabled) || !prizeLabel) return;
    var label = String(prizeLabel).trim().slice(0, 150);
    if (!label) return;
    localItems = [{key: 'self-' + Date.now(), type: 'self', prize_label: label}];
    if (!enabled) { if (!fetching) poll(); return; }
    cancelNext(); schedule();
  };
  function start() {
    if (dismissed) return;
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) { stopPolling(); cancelNext(); hide(true); }
      else { enabled = false; poll(); }
    });
    if (window.MutationObserver && document.body) {
      new MutationObserver(function (records) {
        var relevant = records.some(function (r) {
          var node = r.target.nodeType === 1 ? r.target : r.target.parentElement;
          return !node || !node.closest || !node.closest('#winnerToast');
        });
        if (relevant) syncVisibility();
      }).observe(document.body, {subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class', 'open', 'aria-hidden', 'aria-modal']});
    }
    poll();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
  else start();
})();
