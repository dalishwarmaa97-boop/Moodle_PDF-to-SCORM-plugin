/*
  ModernLMS SCORM Viewer runtime
  ------------------------------
  This file controls:
  - page navigation
  - page buttons
  - custom page scrollbar / mouse wheel
  - active reading time
  - progress calculation
  - SCORM 1.2 / 2004 communication
  - resume / completion state

  UI layout and colors are in style.css.
  HTML structure is in viewer.html.
*/

(() => {
  'use strict';

  const cfg = window.MLMS_CONFIG || {};
  const TITLE = String(cfg.title || 'PDF Course');
  const VERSION = cfg.version === '2004' ? '2004' : '1.2';
  const TOTAL = Math.max(1, Number(cfg.pages) || 1);
  const MIN_SECONDS = Math.max(0, Number(cfg.minSeconds) || 0);
  const RULE = cfg.rule === 'lastpage_time' ? 'lastpage_time' : 'lastpage';
  const REQUIRE_ALL = cfg.requireAll !== false;

  let page = 1;
  let visited = new Set();
  let activeSeconds = 0;
  let sessionSeconds = 0;
  let api = null;
  let initialized = false;
  let completed = false;
  let lastTick = Date.now();

  const $ = id => document.getElementById(id);

  $('courseTitle').textContent = TITLE;
  $('total').textContent = TOTAL;
  $('rule').textContent = RULE === 'lastpage_time'
    ? ('all required pages + ' + Math.ceil(MIN_SECONDS / 60) + ' min active reading')
    : (REQUIRE_ALL ? 'every page visited' : 'final page reached');

  function findAPI(win, name) {
    let tries = 0;
    while (win && tries < 12) {
      try {
        if (win[name]) return win[name];
        if (win.parent && win.parent !== win) win = win.parent;
        else break;
      } catch (e) {
        break;
      }
      tries++;
    }
    try {
      if (window.opener && window.opener[name]) return window.opener[name];
    } catch (e) {}
    return null;
  }

  function call(method, arg) {
    try {
      return api && api[method] ? api[method](arg ?? '') : null;
    } catch (e) {
      return null;
    }
  }

  function initSCORM() {
    api = VERSION === '2004'
      ? findAPI(window, 'API_1484_11')
      : findAPI(window, 'API');

    if (!api) {
      $('status').innerHTML = '<span class="viewer-warn">Preview mode</span> — SCORM API not detected.';
      restoreLocal();
      render();
      return;
    }

    const ok = VERSION === '2004'
      ? call('Initialize', '')
      : call('LMSInitialize', '');

    initialized = ok === true || ok === 'true';
    if (!initialized) {
      $('status').innerHTML = '<span class="viewer-warn">LMS connection failed</span>';
      return;
    }

    const loc = VERSION === '2004'
      ? call('GetValue', 'cmi.location')
      : call('LMSGetValue', 'cmi.core.lesson_location');

    const sus = VERSION === '2004'
      ? call('GetValue', 'cmi.suspend_data')
      : call('LMSGetValue', 'cmi.suspend_data');

    if (parseInt(loc, 10) > 0) {
      page = Math.min(TOTAL, Math.max(1, parseInt(loc, 10)));
    }

    if (sus) {
      try {
        const d = JSON.parse(sus);
        (d.v || []).forEach(x => visited.add(x));
        if (d.t) activeSeconds = Math.max(activeSeconds, d.t);
        if (d.c) completed = true;
      } catch (e) {}
    }

    if (!completed) {
      if (VERSION === '2004') {
        api.SetValue('cmi.completion_status', 'incomplete');
        api.SetValue('cmi.exit', 'suspend');
      } else {
        api.LMSSetValue('cmi.core.lesson_status', 'incomplete');
        api.LMSSetValue('cmi.core.exit', 'suspend');
      }
    }

    $('status').innerHTML = '<span class="viewer-good">Connected to LMS</span>';
    render();
    commit();
  }

  function renderPages() {
    const box = $('pages');
    box.innerHTML = '';
    for (let i = 1; i <= TOTAL; i++) {
      const b = document.createElement('button');
      b.className = 'viewer-page-button' +
        (visited.has(i) ? ' visited' : '') +
        (i === page ? ' current' : '');
      b.textContent = i;
      b.onclick = () => go(i);
      box.appendChild(b);
    }
  }

  function pdfURL() {
    return 'course.pdf?mlms_page=' + page +
      '&mlms_reload=' + Date.now() +
      '#page=' + page +
      '&zoom=page-fit&toolbar=0&navpanes=0&scrollbar=0';
  }

  function loadPDFPage(force) {
    const f = $('pdf');
    const target = pdfURL();
    if (!force && f.dataset.page === String(page)) return;

    f.dataset.page = String(page);
    f.src = 'about:blank';
    setTimeout(() => { f.src = target; }, 35);
  }

  function go(n) {
    n = Math.max(1, Math.min(TOTAL, n));
    if (n === page && $('pdf').dataset.page === String(page)) return;

    page = n;
    visited.add(n);
    loadPDFPage(true);
    render();
    saveState();
    checkComplete();
  }

  function progressValue() {
    return TOTAL > 0 ? Math.round((visited.size / TOTAL) * 100) : 0;
  }

  function fmtTime(sec) {
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return h > 0
      ? String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0')
      : String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
  }

  function updateScrollThumb() {
    const track = $('scrollTrack');
    const thumb = $('scrollThumb');
    if (!track || !thumb) return;

    if (TOTAL <= 1) {
      thumb.style.transform = 'translateY(0px)';
      thumb.style.height = '100%';
      return;
    }

    thumb.style.height = '54px';
    const travel = Math.max(0, track.clientHeight - thumb.offsetHeight);
    const ratio = (page - 1) / (TOTAL - 1);
    thumb.style.transform = 'translateY(' + Math.round(travel * ratio) + 'px)';
  }

  function render() {
    visited.add(page);
    $('page').textContent = page;
    $('prev').disabled = page <= 1;
    $('next').disabled = page >= TOTAL;
    $('next').textContent = page >= TOTAL ? 'Final page' : 'Next';

    const p = progressValue();
    $('progress').textContent = p + '%';
    $('progressbar').style.width = p + '%';
    $('time').textContent = fmtTime(activeSeconds);

    renderPages();
    requestAnimationFrame(updateScrollThumb);
    if (!$('pdf').dataset.page) loadPDFPage(true);
  }

  function allDone() {
    return REQUIRE_ALL ? visited.size >= TOTAL : page >= TOTAL;
  }

  function checkComplete() {
    if (completed) return;
    const pageOK = allDone() && page >= TOTAL;
    const timeOK = RULE !== 'lastpage_time' || activeSeconds >= MIN_SECONDS;

    if (pageOK && timeOK) {
      completed = true;
      reportComplete();
      $('status').innerHTML = '<span class="viewer-good">Completed</span> — completion reported to LMS.';
    }
  }

  function state() {
    return JSON.stringify({
      v: [...visited].sort((a, b) => a - b),
      t: activeSeconds,
      c: completed
    });
  }

  function storageKey() {
    return 'mlms-scorm-' + TITLE;
  }

  function saveState() {
    localStorage.setItem(storageKey(), state());
    if (!initialized) return;

    try {
      if (VERSION === '2004') {
        api.SetValue('cmi.location', String(page));
        api.SetValue('cmi.suspend_data', state());
        api.SetValue('cmi.progress_measure', String(Math.min(1, progressValue() / 100)));
        api.SetValue('cmi.exit', 'suspend');
      } else {
        api.LMSSetValue('cmi.core.lesson_location', String(page));
        api.LMSSetValue('cmi.suspend_data', state());
        api.LMSSetValue('cmi.core.exit', 'suspend');
      }
      commit();
    } catch (e) {}
  }

  function restoreLocal() {
    const s = localStorage.getItem(storageKey());
    if (!s) return;

    try {
      const d = JSON.parse(s);
      (d.v || []).forEach(x => visited.add(x));
      activeSeconds = d.t || 0;
      completed = !!d.c;
    } catch (e) {}
  }

  function scorm12Time(sec) {
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return String(h).padStart(4, '0') + ':' +
      String(m).padStart(2, '0') + ':' +
      String(s).padStart(2, '0') + '.00';
  }

  function scorm2004Time(sec) {
    return 'PT' + Math.max(0, sec) + 'S';
  }

  function reportTime() {
    if (!initialized) return;
    try {
      if (VERSION === '2004') api.SetValue('cmi.session_time', scorm2004Time(sessionSeconds));
      else api.LMSSetValue('cmi.core.session_time', scorm12Time(sessionSeconds));
    } catch (e) {}
  }

  function reportComplete() {
    saveState();
    if (!initialized) return;

    try {
      if (VERSION === '2004') {
        api.SetValue('cmi.completion_status', 'completed');
        api.SetValue('cmi.success_status', 'passed');
        api.SetValue('cmi.progress_measure', '1');
        api.SetValue('cmi.score.scaled', '1');
        api.SetValue('cmi.score.raw', '100');
      } else {
        api.LMSSetValue('cmi.core.lesson_status', 'completed');
        api.LMSSetValue('cmi.core.score.raw', '100');
      }
      reportTime();
      commit();
    } catch (e) {}
  }

  function commit() {
    if (!initialized) return;
    try {
      if (VERSION === '2004') api.Commit('');
      else api.LMSCommit('');
    } catch (e) {}
  }

  function finish() {
    saveState();
    reportTime();
    if (!initialized) return;
    try {
      if (VERSION === '2004') api.Terminate('');
      else api.LMSFinish('');
    } catch (e) {}
  }

  $('prev').onclick = () => go(page - 1);
  $('next').onclick = () => go(page + 1);

  let wheelGate = 0;
  $('viewer').addEventListener('wheel', e => {
    e.preventDefault();
    const now = Date.now();
    if (now - wheelGate < 260) return;
    if (Math.abs(e.deltaY) < 4) return;
    wheelGate = now;
    go(page + (e.deltaY > 0 ? 1 : -1));
  }, { passive: false });

  $('scrollTrack').addEventListener('pointerdown', e => {
    if (e.target === $('scrollThumb')) return;
    const r = $('scrollTrack').getBoundingClientRect();
    const ratio = Math.max(0, Math.min(1, (e.clientY - r.top) / Math.max(1, r.height)));
    go(Math.round(ratio * (TOTAL - 1)) + 1);
  });

  let dragging = false;
  let dragStartY = 0;
  let dragStartPage = 1;

  $('scrollThumb').addEventListener('pointerdown', e => {
    e.preventDefault();
    e.stopPropagation();
    dragging = true;
    dragStartY = e.clientY;
    dragStartPage = page;
    try { $('scrollThumb').setPointerCapture(e.pointerId); } catch (_) {}
  });

  $('scrollThumb').addEventListener('pointermove', e => {
    if (!dragging || TOTAL <= 1) return;
    const track = $('scrollTrack');
    const thumb = $('scrollThumb');
    const travel = Math.max(1, track.clientHeight - thumb.offsetHeight);
    const delta = (e.clientY - dragStartY) / travel;
    let target = Math.round((dragStartPage - 1) + delta * (TOTAL - 1)) + 1;
    target = Math.max(1, Math.min(TOTAL, target));
    if (target !== page) go(target);
  });

  function endDrag() { dragging = false; }
  $('scrollThumb').addEventListener('pointerup', endDrag);
  $('scrollThumb').addEventListener('pointercancel', endDrag);
  window.addEventListener('resize', updateScrollThumb);

  setInterval(() => {
    const now = Date.now();
    if (!document.hidden && document.hasFocus()) {
      const delta = Math.max(0, Math.min(2, Math.round((now - lastTick) / 1000)));
      activeSeconds += delta;
      sessionSeconds += delta;
      render();
      if (activeSeconds % 10 === 0) saveState();
      checkComplete();
    }
    lastTick = now;
  }, 1000);

  document.addEventListener('visibilitychange', () => {
    lastTick = Date.now();
    saveState();
  });
  window.addEventListener('focus', () => { lastTick = Date.now(); });
  window.addEventListener('blur', saveState);
  window.addEventListener('beforeunload', finish);
  window.addEventListener('load', initSCORM);
})();
