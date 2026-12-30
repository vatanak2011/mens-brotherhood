/* Brotherhood app window. Runs before the portal's own scripts (mbp.js, room.js) and works beside them. */
(function () {
  'use strict';
  var C = window.MBAP, doc = document, body = doc.body, root = doc.getElementById('mbp');
  var box = root.querySelector('.mbx-drawer'), boot = doc.getElementById('mbap-boot');
  var standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  var ua = navigator.userAgent;
  var ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var inApp = /Telegram|FBAN|FBAV|FB_IAB|Instagram|Line\//i.test(ua) || !!window.TelegramWebviewProxy;
  var params = new URLSearchParams(location.search);
  body.classList.toggle('is-standalone', standalone);

  function el(html) { var t = doc.createElement('template'); t.innerHTML = html.trim(); return t.content.firstChild; }
  function get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } }
  function set(k, v) { try { if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function post(what, data) {
    return fetch(C.base + 'api/' + what, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-MBAP': C.nonce }, body: JSON.stringify(data || {}), keepalive: true })
      .then(function (r) { if (!r.ok) throw r; return r.json(); });
  }
  function forget() { return window.caches ? caches.delete('mbap-read') : Promise.resolve(); }

  /* ---------- Golden hint under the hide button, until it is used once ---------- */
  (function () {
    var top = box && box.querySelector('.mbs-top');
    if (!top || !top.querySelector('.mbs-fold') || get('mbap-tip')) return;
    var tip = el('<button type="button" class="mbap-tip">Hey, click to hide me</button>');
    top.appendChild(tip);
    top.addEventListener('click', function (e) {
      if (!e.target.closest('.mbs-fold, .mbap-tip')) return;
      set('mbap-tip', 1); tip.remove();
    });
  })();

  /* ---------- Opening screen ---------- */
  if (boot) {
    var hide = function () { boot.classList.add('is-done'); setTimeout(function () { boot.remove(); }, 350); };
    if (standalone) { addEventListener('load', hide); setTimeout(hide, 2500); } else boot.remove();
  }

  /* ---------- Older phones and slow connections get the portal's own simple mode ---------- */
  var net = navigator.connection || {};
  if (net.saveData || /2g/.test(net.effectiveType || '') || (navigator.deviceMemory && navigator.deviceMemory <= 2)) root.classList.add('is-calm');

  /* ---------- One notice bar ---------- */
  var notes = {}, order = ['offline', 'signedout', 'info'], bar = null;
  function note(kind, data) {
    if (data) notes[kind] = data; else delete notes[kind];
    if (bar) { bar.remove(); bar = null; }
    var top = order.filter(function (k) { return notes[k]; })[0];
    if (!top) return;
    var n = notes[top];
    bar = el('<div class="mbap-note is-' + top + '" role="status"><span></span></div>');
    bar.firstChild.textContent = n.text;
    if (n.label) { var b = el('<button type="button"></button>'); b.textContent = n.label; b.onclick = n.act; bar.appendChild(b); }
    root.appendChild(bar);
  }
  function info(text) { note('info', { text: text, label: 'យល់ព្រម', act: function () { note('info'); } }); setTimeout(function () { if (notes.info && notes.info.text === text) note('info'); }, 6000); }
  C.info = info;
  function reload() { location.reload(); }

  /* ---------- Place in the book and bookmarks: kept on the device until the site has them ---------- */
  var marks = {}; (C.marks || []).forEach(function (k) { marks[k] = 1; });
  function pendingPlace() { var p = get('mbap-place'); return p && p.uid === C.uid ? p : null; }
  function pendingMarks() { var l = get('mbap-ops'); return Array.isArray(l) ? l.filter(function (o) { return o.uid === C.uid; }) : []; }
  pendingMarks().forEach(function (o) { var k = o.book + ':' + o.page; if (o.on) marks[k] = 1; else delete marks[k]; });

  /* The room reads its starting page from this data, so a place kept offline is used at once. */
  var slot = root.querySelector('.mbr-data');
  if (slot) {
    var data = JSON.parse(slot.textContent), waiting = pendingPlace(), asked = parseInt(params.get('read'), 10);
    if (asked > 0) { data.page = asked; history.replaceState(null, '', C.base); set('mbap-place', { uid: C.uid, book: C.book, page: asked, t: now() }); slot.textContent = JSON.stringify(data); }
    else if (waiting && waiting.book === C.book) { data.page = waiting.page; slot.textContent = JSON.stringify(data); }
  }
  function now() { return Math.floor(Date.now() / 1000); }

  var syncing = false, timer = 0;
  function sync() {
    clearTimeout(timer);
    if (!C.member || syncing) return;
    var place = pendingPlace(), ops = pendingMarks();
    if (!place && !ops.length) return;
    syncing = true;
    post('sync', { place: place, marks: ops }).then(function (r) {
      var p = get('mbap-place'), left = get('mbap-ops') || [];
      if (p && place && p.t === place.t && p.page === place.page) set('mbap-place', null);
      left = left.filter(function (o) { return !ops.some(function (d) { return d.uid === o.uid && d.book === o.book && d.page === o.page && d.t === o.t; }); });
      set('mbap-ops', left.length ? left : null);
      if (!left.length) { marks = {}; r.marks.forEach(function (k) { marks[k] = 1; }); paint(); }
      save();
    }).catch(function () {}).then(function () { syncing = false; });
  }
  function soon() { clearTimeout(timer); timer = setTimeout(sync, 2500); }
  /** Asks for the book, so that the service worker keeps the newest copy. */
  function save() { if (C.member && navigator.serviceWorker && navigator.serviceWorker.controller) fetch(C.base + 'api/reading', { credentials: 'same-origin' }).catch(function () {}); }

  function mark(key) {
    var i = key.lastIndexOf(':'), on = !marks[key], ops = (get('mbap-ops') || []).filter(function (o) { return !(o.uid === C.uid && o.book + ':' + o.page === key); });
    ops.push({ uid: C.uid, book: key.slice(0, i), page: +key.slice(i + 1), on: on, t: now() });
    set('mbap-ops', ops);
    if (on) marks[key] = 1; else delete marks[key];
    paint(); sync();
  }
  function paint() {
    root.querySelectorAll('[data-mark]').forEach(function (b) {
      var on = !!marks[b.dataset.mark], text = b.querySelector('span');
      b.setAttribute('aria-pressed', on);
      if (text) text.textContent = on ? 'បានចំណាំ' : 'ចំណាំ';
    });
  }

  /* ---------- Texts that the portal's scripts write in English ---------- */
  var words = { 'Offline': 'មិននៅទីនេះ', 'Reading now': 'កំពុងអាន', 'In the room': 'នៅក្នុងបន្ទប់', 'Role': 'តួនាទី', 'Profession': 'មុខរបរ', 'Group': 'ក្រុម', 'My character': 'រូបតុក្កតារបស់ខ្ញុំ', 'View profile': 'មើលប្រវត្តិរូប', 'Copied': 'បានចម្លង',
    'This page did not load. Check your connection, then turn the page and come back.': 'ទំព័រនេះមិនបានបើកទេ។ សូមពិនិត្យអ៊ីនធឺណិត រួចបើកទំព័រម្តងទៀត។',
    'Photo ready.': '', 'Put your face inside the circle.': '', 'One moment, the camera is starting. Tap again.': '', 'That picture could not be used. Try another one.': '', 'Please take your photo first.': '', 'The camera could not open. Allow the camera, or choose a photo.': '',
    'Choose a PDF file first.': 'សូមជ្រើសរើសឯកសារ PDF ជាមុនសិន។', 'Opening the PDF…': 'កំពុងបើក PDF…', 'Finished.': 'រួចរាល់។', 'Cancelled. Nothing was changed.': 'បានបោះបង់។ គ្មានអ្វីផ្លាស់ប្តូរទេ។', 'This file is not a working PDF.': 'ឯកសារនេះមិនមែនជា PDF ត្រឹមត្រូវទេ។', 'This PDF is locked with a password. Save a copy without the password and try again.': 'PDF នេះមានពាក្យសម្ងាត់។ សូមរក្សាទុកច្បាប់ចម្លងគ្មានពាក្យសម្ងាត់ រួចព្យាយាមម្តងទៀត។', 'The PDF could not be added. Please try again.': 'មិនអាចបន្ថែម PDF បានទេ។ សូមព្យាយាមម្តងទៀត។', 'The website did not answer. Please try again.': 'គេហទំព័រមិនឆ្លើយតប។ សូមព្យាយាមម្តងទៀត។' };
  var shapes = [[/^(\d+) here now$/, 'នៅទីនេះ $1 នាក់'], [/^(\d+) brothers?$/, 'បងប្អូន $1 នាក់'], [/^Page ([\d–]+) of (\d+)$/, 'ទំព័រ $1 / $2'], [/^(.*) · You$/, '$1 · អ្នក'], [/^Meet more brothers \((\d+) of (\d+)\)$/, 'ស្គាល់បងប្អូនបន្ថែម ($1 / $2)'], [/^Page (\d+) of (\d+)\. Keep this page open until it is finished\.$/, 'ទំព័រ $1 / $2។ សូមកុំបិទទំព័រនេះរហូតដល់រួចរាល់។']];
  var where = '.mbr-count,.mbr-num,.mbr-name,.mbr-card,.mbr-more,.mbk-say,.mbb-say,[data-copy],.is-lost';
  function speak(node) {
    var t = node.nodeValue, s = t.trim(), out = words.hasOwnProperty(s) ? words[s] : null;
    if (!s || !node.parentElement || node.parentElement.closest('h3,.mbr-line')) return; // A man's own name is never translated.
    for (var i = 0; out === null && i < shapes.length; i++) if (shapes[i][0].test(s)) out = s.replace(shapes[i][0], shapes[i][1]);
    if (out !== null && out !== s) node.nodeValue = out;
  }
  function speakAll(el) {
    var scope = el.closest && el.closest(where) ? [el] : el.querySelectorAll ? el.querySelectorAll(where) : [];
    [].forEach.call(scope, function (e) { var w = doc.createTreeWalker(e, 4), n, l = []; while ((n = w.nextNode())) l.push(n); l.forEach(speak); });
  }
  new MutationObserver(function (list) { list.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) speakAll(n); else if (n.nodeType === 3 && n.parentElement && n.parentElement.closest(where)) speak(n); }); }); }).observe(root, { childList: true, subtree: true });

  /* A bookmark button in the room's own bar, and the page he is on. */
  var num = root.querySelector('[data-r=num]'), place = 0, mine = null;
  if (num) {
    mine = el('<button type="button" class="mbap-bookmark" aria-label="ចំណាំទំព័រនេះ" aria-pressed="false" data-mark=""><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.500 3.500h11v17L12 16l-5.500 4.500z"/></svg></button>');
    num.closest('.mbr-bar').appendChild(mine);
    var first = true;
    new MutationObserver(function () {
      var m = /(\d+)(?:–(\d+))?\s*(?:of|\/)/.exec(num.textContent), n = m ? +m[1] : 0;
      if (!n || n === place) return;
      place = n;
      mine.dataset.mark = C.book + ':' + n; paint();
      if (first) { first = false; return; } // Drawing the room is not reading.
      set('mbap-place', { uid: C.uid, book: C.book, page: n, t: now() });
      soon();
    }).observe(num, { childList: true, characterData: true, subtree: true });
  }

  /* ---------- Tabs. For members the workspace is a screen of the app, not a window over it ---------- */
  var tabs = root.querySelectorAll('.mbap-tab');
  if (C.member && box) {
    box.showModal = function () { if (!box.open) { box.show(); box.scrollTop = 0; } };
    doc.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' || !box.open || doc.querySelector('dialog:modal')) return;
      var menu = box.querySelector('.is-menu .mbs-shut');
      (menu || box.querySelector('.mbx-close')).click();
    });
  }
  function light(view) {
    if (![].some.call(tabs, function (t) { return t.dataset.views.split(' ').indexOf(view) > -1; })) view = 'home'; // A section added to the portal later.
    tabs.forEach(function (t) { if (t.dataset.views.split(' ').indexOf(view) > -1) t.setAttribute('aria-current', 'page'); else t.removeAttribute('aria-current'); });
  }
  function current() { return new URLSearchParams(location.search).get('mbp') || ''; }
  function settle() {
    light(current());
    var open = box && box.open && !box.classList.contains('is-closing');
    root.querySelectorAll(':scope > .mbr, :scope > .mbap-front').forEach(function (n) { n.inert = !!(C.member && open); });
    // The room can sit inside the portal's panel; there it must stay usable.
    var wake = function () { var r = box && box.querySelector('.mbr'); if (r) r.inert = false; };
    wake(); setTimeout(wake, 0);
    paint(); screens();
  }
  root.addEventListener('mbp:shown', settle);
  root.addEventListener('mbp:leave', function () { setTimeout(settle, 0); });
  addEventListener('popstate', function () { light(current()); });

  doc.addEventListener('click', function (e) {
    var t = e.target.closest('a,button');
    if (!t || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (t.dataset.tab) {
      var view = new URL(t.href).searchParams.get('mbp') || '';
      if (/^(code|book)/.test(stale) && !typed) { e.stopPropagation(); return; } // Something newer is waiting: open it as a whole page.
      light(view);
      if (!view) { // The room is already on this page.
        e.preventDefault(); e.stopPropagation();
        if (box.open) box.querySelector('.mbx-close').click(); else scrollTo({ top: 0, behavior: 'smooth' });
      }
      return;
    }
    if (t.hasAttribute('data-full')) { e.stopPropagation(); return; } // Opens as a whole page.
    if (t.hasAttribute('data-open')) {
      var d = doc.querySelector(t.getAttribute('href'));
      e.preventDefault(); e.stopPropagation();
      if (d) { d.open = true; d.scrollIntoView({ block: 'center' }); }
      return;
    }
    if (t.dataset.mark) { e.preventDefault(); e.stopPropagation(); mark(t.dataset.mark); return; }
    if (t.hasAttribute('data-install')) { e.preventDefault(); offer(true); return; }
    if (t.href && /[?&]action=logout/.test(t.href)) { e.preventDefault(); e.stopPropagation(); leave(t.href); }
  }, true);

  /** Signing out also clears the book and the notifications from this device. */
  function leave(href) {
    var go = function () { location.href = href; };
    setTimeout(go, 3000);
    set('mbap-place', null); set('mbap-ops', null);
    Promise.all([forget(), unsubscribe()]).then(go, go);
  }

  /* On a phone people expect to stay signed in. The box can still be unticked. */
  function remember() { var r = root.querySelector('[name=mbp_remember]'); if (r && !r.dataset.seen) { r.dataset.seen = 1; r.checked = true; } }

  /* ---------- Connection, session, updates ---------- */
  var checking = false, wasOffline = false;
  function offline() {
    wasOffline = true;
    note('offline', { text: C.member ? 'គ្មានអ៊ីនធឺណិត។ អ្នកអាចអានបន្តបាន ទំព័ររបស់អ្នកនឹងរក្សាទុកពេលមានអ៊ីនធឺណិតវិញ។' : 'គ្មានអ៊ីនធឺណិត។ សូមភ្ជាប់អ៊ីនធឺណិតដើម្បីចូលគណនី។', label: 'សាកម្តងទៀត', act: check });
    // After a moment it shrinks to a small sign, so that it does not cover the screen.
    setTimeout(function () {
      if (!notes.offline || !bar || !bar.classList.contains('is-offline')) return;
      bar.classList.add('is-small'); bar.firstChild.textContent = ''; bar.lastChild.textContent = 'គ្មានអ៊ីនធឺណិត';
      bar.lastChild.setAttribute('aria-label', 'គ្មានអ៊ីនធឺណិត។ សាកម្តងទៀត');
    }, 6000);
  }
  function check() {
    if (checking) return;
    checking = true;
    var stop = new AbortController(), t = setTimeout(function () { stop.abort(); }, 12000);
    fetch(C.base + 'api/ping', { cache: 'no-store', credentials: 'same-origin', signal: stop.signal })
      .then(function (r) { if (!r.ok) throw 0; return r.json(); })
      .then(function (s) {
        note('offline');
        if (s.nonce) C.nonce = s.nonce;
        if (C.member && !s.member) { forget(); note('signedout', { text: 'ការចូលគណនីរបស់អ្នកបានផុតកំណត់។', label: 'ចូលគណនី', act: function () { location.href = C.base + '?mbp=login'; } }); }
        if (C.gate) C.gate(!!s.live);
        renew(s);
        if (wasOffline) { wasOffline = false; info('មានអ៊ីនធឺណិតវិញហើយ។'); }
        if (s.member) sync();
      }).catch(offline).then(function () { clearTimeout(t); checking = false; });
  }
  addEventListener('offline', check); // The browser's own signal can be wrong (VPN), so the site itself is asked.
  addEventListener('online', check);
  if (!navigator.onLine) check();
  var away = 0, back = Date.now();
  doc.addEventListener('visibilitychange', function () {
    if (doc.hidden) { away = Date.now(); sync(); } else if (Date.now() - away > 15000) { back = Date.now(); check(); }
  });
  setInterval(function () { if (!doc.hidden) check(); }, 60000);
  setInterval(apply, 5000);
  if (!C.member) forget();

  /* ---------- Updates come in by themselves ----------
     Every screen is loaded from the site when it is opened. This is for a screen that is already open: when the
     site has something newer it is loaded again, but never while he is typing, reading a book page or in a window. */
  var stale = '', typed = false, touched = Date.now();
  ['pointerdown', 'keydown', 'scroll', 'wheel'].forEach(function (n) { doc.addEventListener(n, function () { touched = Date.now(); }, { capture: true, passive: true }); });
  root.addEventListener('input', function (e) { if (e.target.closest('form,[data-book-up]')) typed = true; });
  root.addEventListener('change', function (e) { if (e.target.type === 'file') typed = true; });
  root.addEventListener('mbp:shown', function () { typed = false; });
  function renew(s) {
    var was = (C.stamp || '.').split('.'), is = (s.stamp || '.').split('.');
    stale = s.build !== C.build ? 'code' : !s.stamp ? '' : was[1] !== is[1] ? 'book' : was[0] !== is[0] ? 'posts' : '';
    if (stale === 'posts' && !box.open) stale = ''; // The room shows no posts; the other screens load them when opened.
    if (stale) stale += ':' + s.build + s.stamp;
    apply();
  }
  function apply() {
    if (!stale || C.busy || typed || notes.offline || doc.querySelector('dialog:modal') || root.querySelector('[data-cam=live],[data-cam=done]')) return;
    if (!doc.hidden && Date.now() - back > 4000 && Date.now() - touched < 20000) return;
    var last = ''; try { last = sessionStorage.getItem('mbap-renewed'); sessionStorage.setItem('mbap-renewed', stale); } catch (e) { return; }
    if (last === stale) return; // Once per change, never in a circle.
    reload();
  }
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(C.base + 'sw', { scope: C.base, updateViaCache: 'none' }).then(function (reg) {
      doc.addEventListener('visibilitychange', function () { if (!doc.hidden) reg.update().catch(function () {}); });
    }).catch(function (e) { console.warn('[mbap] service worker not registered', e); });
    navigator.serviceWorker.ready.then(function () { setTimeout(save, 1500); });
    navigator.serviceWorker.addEventListener('controllerchange', save);
  }

  /* ---------- Installing ---------- */
  var event = null, installed = false, card = null;
  var share = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3m0 0L8 7m4-4l4 4M7 11H5v10h14V11h-2"/></svg>';
  var plus = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8.500v7M8.500 12h7"/></svg>';
  function guide() {
    var mac = !ios && /Macintosh/.test(ua) && /Safari/.test(ua) && !/Chrome|Chromium|Edg|Firefox/.test(ua);
    if (inApp) return ['ចុចម៉ឺនុយ ⋮ ឬ ⋯ នៅទីនេះ', ios ? 'ជ្រើស <b>Open in Safari</b>' : 'ជ្រើស <b>Open in Chrome</b>', 'ចុច <b>ដំឡើងកម្មវិធី</b> ម្តងទៀត'];
    if (ios) return ['បើកទំព័រនេះក្នុង <b>Safari</b>', 'ចុច ' + share + ' <b>Share</b> (អាចនៅក្រោម ⋯)', 'ជ្រើស ' + plus + ' <b>Add to Home Screen</b>', 'ចុច <b>Add</b>'];
    if (mac) return ['បើកម៉ឺនុយ <b>File</b>', 'ជ្រើស <b>Add to Dock</b>', 'ចុច <b>Add</b>'];
    return ['បើកម៉ឺនុយកម្មវិធីរុករក ⋮ ឬ ⋯', 'ជ្រើស <b>Install app</b> ឬ <b>Add to Home screen</b>', 'បើមិនឃើញ សូមបើកទំព័រនេះក្នុង Chrome ឬ Edge'];
  }
  function close() { if (card) { card.close(); card.remove(); card = null; } }
  function offer(force) {
    if (standalone || card) return;
    if (installed) { info('បានដំឡើងកម្មវិធីរួចហើយ។ សូមបើកវាពីអេក្រង់ដើម។'); return; }
    if (!force && Date.now() - (get('mbap-later') || 0) < 14 * 864e5) return;
    card = el('<dialog class="mbap-join" aria-labelledby="mbap-join-h"><img alt="" width="84" height="84"><h2 id="mbap-join-h">ចូលរួមជាមួយបងប្អូនបុរស</h2><p>ដំឡើងកម្មវិធីរបស់យើង ហើយរក្សាទំនាក់ទំនងជាមួយបងប្អូនគ្រប់ទីកន្លែង។</p><div class="mbap-how"></div><div class="mbap-join-do"><button type="button" class="is-go"></button><button type="button">ពេលក្រោយ</button></div></dialog>');
    card.querySelector('img').src = C.icon;
    var how = card.querySelector('.mbap-how'), b = card.querySelectorAll('button');
    function steps() { how.innerHTML = '<ol>' + guide().map(function (s) { return '<li><div>' + s + '</div></li>'; }).join('') + '</ol>'; b[0].remove(); b[1].textContent = 'បិទ'; }
    b[0].textContent = 'ដំឡើងកម្មវិធី';
    if (!event) steps();
    b[0].onclick = function () {
      if (!event) return steps();
      var ev = event; event = null;
      ev.prompt();
      ev.userChoice.then(function (r) { if (r.outcome !== 'accepted') set('mbap-later', Date.now()); close(); });
    };
    b[1].onclick = function () { set('mbap-later', Date.now()); close(); };
    card.addEventListener('cancel', function () { set('mbap-later', Date.now()); setTimeout(close, 0); });
    body.appendChild(card); card.showModal();
  }
  /** Not while he is typing or in another window. */
  function invite() { if (!C.busy && !doc.querySelector('dialog:modal') && !(box && box.open)) offer(false); }
  addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); event = e; if (card) { close(); offer(true); } else setTimeout(invite, 6000); });
  addEventListener('appinstalled', function () { installed = true; event = null; close(); info('បានដំឡើងរួចរាល់។ សូមបើកវាពីអេក្រង់ដើម។'); });
  if (!standalone && params.has('install')) { history.replaceState(null, '', C.base); setTimeout(function () { offer(true); }, 1200); }
  else if (!standalone && ios) setTimeout(invite, 6000);

  /* ---------- Notifications: asked only after he reads what they are for and presses the button ---------- */
  var can = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  function subscription() { return can ? navigator.serviceWorker.getRegistration(C.base).then(function (r) { return r ? r.pushManager.getSubscription() : null; }) : Promise.resolve(null); }
  function unsubscribe() {
    return subscription().then(function (s) {
      if (!s) return;
      return Promise.all([C.member ? post('push', { remove: s.endpoint }).catch(function () {}) : 0, s.unsubscribe()]);
    }).catch(function () {});
  }
  function bytes(s) { s = atob(s.replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(s, function (c) { return c.charCodeAt(0); }); }
  function screens() {
    remember();
    var push = root.querySelector('[data-push]');
    if (push && !push.dataset.ready) {
      push.dataset.ready = 1;
      var on = push.querySelector('[data-push-on]'), off = push.querySelector('[data-push-off]'), test = push.querySelector('[data-push-test]'), say = push.querySelector('[data-push-say]');
      var draw = function (text) {
        subscription().then(function (s) {
          on.hidden = !can || !!s || Notification.permission === 'denied'; off.hidden = test.hidden = !s;
          say.textContent = text || (!can ? (ios && !standalone ? 'លើ iPhone និង iPad សូមដំឡើងកម្មវិធីជាមុនសិន។ បន្ទាប់មកបើកវាពីអេក្រង់ដើម ហើយត្រឡប់មកទីនេះវិញ។' : 'កម្មវិធីរុករកនេះមិនអាចបង្ហាញការជូនដំណឹងបានទេ។')
            : Notification.permission === 'denied' ? 'ការជូនដំណឹងត្រូវបានបិទ។ សូមអនុញ្ញាតក្នុងការកំណត់នៃកម្មវិធីរុករក ឬទូរសព្ទ រួចត្រឡប់មកវិញ។' : s ? 'កំពុងបើកលើឧបករណ៍នេះ។' : 'កំពុងបិទលើឧបករណ៍នេះ។');
        });
      };
      on.onclick = function () {
        on.disabled = true;
        Notification.requestPermission().then(function (p) {
          if (p !== 'granted') return draw();
          return key().then(function (k) {
            return navigator.serviceWorker.ready.then(function (r) { return r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(k) }); });
          }).then(function (s) {
            return post('push', { add: s.endpoint }).then(function (r) { if (!r.ok) throw 0; draw(); }, function (e) { s.unsubscribe(); throw e; });
          });
        }).catch(function () { draw('មិនអាចបើកការជូនដំណឹងបានទេ។ សូមព្យាយាមម្តងទៀត។'); }).then(function () { on.disabled = false; });
      };
      off.onclick = function () { unsubscribe().then(function () { draw(); }); };
      test.onclick = function () { say.textContent = 'កំពុងផ្ញើ…'; post('test').then(function (r) { draw(r.sent ? 'បានផ្ញើ។ វានឹងបង្ហាញក្នុងពេលបន្តិចទៀត។' : 'មិនអាចផ្ញើសារបានទេ។ សូមបិទ រួចបើកការជូនដំណឹងម្តងទៀត។'); }, function () { draw('មិនអាចផ្ញើសារបានទេ។'); }); };
      push.addEventListener('change', function () {
        var list = [].map.call(push.querySelectorAll('[data-pref]:checked'), function (i) { return i.value; });
        post('push', { prefs: list }).then(function () { say.textContent = 'បានរក្សាទុក។'; }, function () { say.textContent = 'មិនបានរក្សាទុកទេ។ សូមពិនិត្យអ៊ីនធឺណិត។'; });
      });
      draw();
    }
    var clear = root.querySelector('[data-forget]');
    if (clear && !clear.onclick) clear.onclick = function () { forget().then(function () { root.querySelector('[data-forget-say]').textContent = 'បានលុប។ សៀវភៅនឹងរក្សាទុកម្តងទៀត ពេលអ្នកបើកកម្មវិធីដោយមានអ៊ីនធឺណិត។'; }); };
  }
  /** The key is in the page only when it was opened directly on this screen. */
  function key() {
    if (C.vapid) return Promise.resolve(C.vapid);
    return fetch(C.base + '?mbp=app', { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { C.vapid = /"vapid":"([\w-]+)"/.exec(t)[1]; return C.vapid; });
  }

  doc.addEventListener('DOMContentLoaded', function () {
    settle(); sync();
    var toast = root.querySelector('.mbap-toast');
    if (toast) setTimeout(function () { toast.remove(); }, 6000);
  });
})();
