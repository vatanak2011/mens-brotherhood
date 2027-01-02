/* Live reading: the presenter's page is everyone's page. The voice is in Telegram. */
(function () {
  'use strict';
  var C = window.MBAP, root = document.getElementById('mbp'), body = document.body;
  if (!C || !C.member) return;
  var S = null, B = null, box = null, joined = false, timers = [], shown = 0, following = true, zoom = 1, seen = 0, weak = 0, lock = null, all = false, eye = null;
  var ico = {
    prev: '<path d="M15 5l-7 7 7 7"/>', next: '<path d="M9 5l7 7-7 7"/>', big: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>', plus: '<path d="M5 12h14M12 5v14"/>', minus: '<path d="M5 12h14"/>',
    hand: '<path d="M7 12V6.500a1.500 1.500 0 0 1 3 0V11V4.500a1.500 1.500 0 0 1 3 0V11V5.500a1.500 1.500 0 0 1 3 0V12V8.500a1.500 1.500 0 0 1 3 0V15a6.500 6.500 0 0 1-6.500 6.500c-3 0-4.500-1.300-6-3.700L4 14.200c-.8-1.500 1-2.700 2-1.500z"/>',
    voice: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.500 11.500a6.500 6.500 0 0 0 13 0M12 18v3"/>', out: '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M15 8l4 4-4 4M19 12H9"/>', live: '<circle cx="12" cy="12" r="3"/><path d="M7 7a7 7 0 0 0 0 10M17 7a7 7 0 0 1 0 10M4 4a11 11 0 0 0 0 16M20 4a11 11 0 0 1 0 16"/>'
  };
  function svg(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + ico[n] + '</svg>'; }
  function el(html) { var t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstChild; }
  function text(tag, cls, s) { var e = document.createElement(tag); e.className = cls; e.textContent = s; return e; }
  function $(n) { return box.querySelector('[data-l=' + n + ']'); }
  function call(data) {
    return fetch(C.base + 'api/live', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', 'X-MBAP': C.nonce }, body: JSON.stringify(data) }).then(function (r) { if (!r.ok) throw r; return r.json(); });
  }
  function look() { return fetch(C.base + 'api/live', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (!r.ok) throw r; return r.json(); }); }
  function later(fn, ms) { var t = setInterval(fn, ms); timers.push(t); return t; }
  function lead() { return S && S.me === S.lead; }

  /* ---------- The way in: a button in the reading room ---------- */
  var door = null;
  function gate(live) {
    var stage = root.querySelector('.mbr-stage');
    if (door) { door.remove(); door = null; }
    if (!stage || !(live || C.lead)) return;
    door = el('<button type="button" class="lv-door mbr-glass">' + (live ? '<i></i>' : svg('live')) + '<span></span></button>');
    door.classList.toggle('is-live', !!live);
    door.lastChild.textContent = live ? 'កំពុងអានផ្ទាល់ · ចូលរួម' : 'ចាប់ផ្តើមអានផ្ទាល់';
    door.onclick = function () { if (live) join(); else form(); };
    stage.appendChild(door);
  }
  C.gate = function (live) { if (!box) { C.live = live; gate(live); } };
  gate(C.live);

  /* ---------- Starting ---------- */
  function form() {
    look().then(function (r) {
      if (r.live) return join();
      var d = el('<dialog class="mbap-join lv-form" aria-labelledby="lv-h"><h2 id="lv-h">ចាប់ផ្តើមអានផ្ទាល់</h2><p>ទំព័ររបស់បងប្អូនទាំងអស់នឹងបើកតាមអ្នក។</p><form method="dialog"><label>ចំណងជើង<input type="text" name="t" maxlength="80" placeholder="ឧ. ការសិក្សាព្រះគម្ពីរថ្ងៃសៅរ៍"></label><label>តំណជជែកសំឡេង Telegram<input type="text" inputmode="url" name="v" maxlength="220" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="https://t.me/..."></label><small>ក្នុងក្រុម Telegram សូមចាប់ផ្តើម Voice Chat ជាមុនសិន ហើយកំណត់ឲ្យសមាជិកថ្មីបិទសំឡេង។</small><label class="lv-tell"><input type="checkbox" name="tg" checked><span>ជូនដំណឹងបងប្អូនតាម Telegram</span></label><p class="lv-bad" role="alert" hidden></p><div class="mbap-join-do"><button type="submit" class="is-go">ចាប់ផ្តើម</button><button type="button">បោះបង់</button></div></form></dialog>');
      var f = d.querySelector('form'), bad = d.querySelector('.lv-bad'), go = d.querySelector('.is-go');
      f.v.value = r.voice || '';
      d.querySelector('button:not(.is-go)').onclick = function () { d.close(); };
      d.addEventListener('close', function () { d.remove(); });
      f.onsubmit = function (e) {
        e.preventDefault(); go.disabled = true; bad.hidden = true;
        call({ do: 'start', title: f.t.value, voice: f.v.value, tg: f.tg.checked }).then(function (r) {
          if (r.ok) { d.close(); return open(r); }
          bad.textContent = r.why === 'link' ? 'សូមបញ្ចូលតំណ Telegram ដែលចាប់ផ្តើមដោយ https://t.me/' : 'មិនអាចចាប់ផ្តើមបានទេ។ សូមព្យាយាមម្តងទៀត។';
          bad.hidden = false; go.disabled = false;
        }).catch(function () { bad.textContent = 'មិនអាចចាប់ផ្តើមបានទេ។ សូមពិនិត្យអ៊ីនធឺណិត។'; bad.hidden = false; go.disabled = false; });
      };
      body.appendChild(d); d.showModal();
    }).catch(function () {});
  }
  function join() {
    call({ do: 'join' }).then(function (r) { if (r.live) open(r); else { C.live = false; gate(false); } }).catch(function () {});
  }

  /* ---------- The screen ---------- */
  function open(state) {
    if (box) return;
    fetch(C.base + 'api/reading', { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (d) {
      if (box) return;
      B = d.open === 'text' ? { text: d.text, count: d.text.pages.length, low: 0, ratio: 0.74, title: d.text.title } : { pdf: d.pdf, count: d.pdf.count, low: 1, ratio: d.pdf.ratio, title: d.pdf.title };
      box = el('<section class="lv" role="dialog" aria-modal="true" aria-label="ការអានផ្ទាល់"><header class="lv-top"><span class="lv-on"><i></i>ផ្ទាល់</span><h2 data-l="title"></h2><button type="button" data-l="end" hidden>បញ្ចប់</button><button type="button" data-l="leave">' + svg('out') + '<span>ចាកចេញ</span></button></header>' +
        '<div class="lv-view" data-l="view" tabindex="0"><div class="lv-book" data-l="book"></div></div>' +
        '<div class="lv-lead"><div class="lv-man" data-l="man"></div><p class="lv-name"><strong data-l="lead"></strong><small>អ្នកដឹកនាំ</small></p></div>' +
        '<div class="lv-do"><a class="lv-voice" data-l="voice" target="_blank" rel="noopener">' + svg('voice') + '<span>សំឡេង Telegram</span></a><button type="button" data-l="hand" aria-pressed="false">' + svg('hand') + '<span></span></button><p data-l="say" role="status"></p></div>' +
        '<aside class="lv-people"><h3 data-l="count"></h3><ul data-l="people"></ul></aside>' +
        '<nav class="lv-bar"><button type="button" data-l="prev" aria-label="ទំព័រមុន">' + svg('prev') + '</button><button type="button" class="lv-num" data-l="num" aria-live="polite"></button><button type="button" data-l="next" aria-label="ទំព័របន្ទាប់">' + svg('next') + '</button><button type="button" data-l="out" aria-label="បង្រួម">' + svg('minus') + '</button><button type="button" data-l="in" aria-label="ពង្រីក">' + svg('plus') + '</button><button type="button" data-l="big" aria-pressed="false" aria-label="ពេញអេក្រង់">' + svg('big') + '</button></nav></section>');
      root.appendChild(box); body.classList.add('is-lv'); C.busy = true;
      root.querySelectorAll('.mbr,.mbap-front,.mbap-tabs').forEach(function (n) { n.inert = true; });
      joined = true; following = true; zoom = 1; all = false; seen = state.n; shown = -1;
      wire(); state_(state); go(state.page, false); awake();
      later(follow, 1500); later(function () { call({ do: 'beat' }).then(state_).catch(function () {}); }, 32000 + Math.random() * 6000);
      $('view').focus({ preventScroll: true });
    }).catch(function () {});
  }
  function shut() {
    timers.forEach(clearInterval); timers = [];
    if (lock) { try { lock.release(); } catch (e) {} lock = null; }
    if (eye) { eye.disconnect(); eye = null; } removeEventListener('resize', fit); document.removeEventListener('keydown', keys, true); document.removeEventListener('visibilitychange', awake);
    if (box) box.remove();
    box = null; S = null; joined = false; C.busy = false; body.classList.remove('is-lv');
    root.querySelectorAll('.mbr,.mbap-front,.mbap-tabs').forEach(function (n) { n.inert = false; });
  }
  function ended() { shut(); C.live = false; gate(false); C.info('ការអានផ្ទាល់បានបញ្ចប់ហើយ។'); }
  /** The screen stays on while a man listens. */
  function awake() { if (box && !document.hidden && navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { if (box) lock = l; else l.release(); }).catch(function () {}); }

  /* ---------- Following: a tiny file every 1.5 seconds; the names only when somebody came, went or raised a hand ---------- */
  var asking = false, whoTimer = 0, lastFile = 0;
  function follow() {
    if (!S || asking || document.hidden) return;
    asking = true;
    var slow = weak > 2, stop = new AbortController(), t = setTimeout(function () { stop.abort(); }, 8000);
    if (slow && Date.now() - lastFile < 5000) { asking = false; clearTimeout(t); return; } // The file cannot be read here: ask the site, less often.
    lastFile = Date.now();
    fetch(slow ? C.base + 'api/live' : S.file + '?t=' + Date.now(), { cache: 'no-store', credentials: 'same-origin', signal: stop.signal }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (r) {
      if (!box) return;
      if (slow) return state_(r);
      weak = 0;
      if (r.live === false) return check();
      if (r.n > seen) { seen = r.n; page(r.page); }
      if (r.who > S.who && !whoTimer) whoTimer = setTimeout(function () { whoTimer = 0; look().then(state_).catch(function () {}); }, 300 + Math.random() * Math.min(4000, S.people.length * 60));
    }).catch(function () { weak++; }).then(function () { clearTimeout(t); asking = false; });
  }
  function check() { look().then(function (r) { if (box && !r.live) ended(); else state_(r); }).catch(function () {}); }
  function page(n) { if (S) S.page = n; if (following && !lead()) go(n, true); bar(); }

  function state_(r) {
    if (!box) return;
    if (r.live === false) return ended();
    if (!r.people) return;
    if (S && r.id !== S.id) { S = null; }
    var old = S; S = r;
    if (r.n < seen) { S.page = old ? old.page : r.page; } else { seen = r.n; }
    if (old && old.lead !== r.lead && r.lead === r.me) { following = true; C.info('ឥឡូវអ្នកជាអ្នកដឹកនាំ។ សូមបើកទំព័រ។'); }
    var man = r.people.filter(function (p) { return p.id === r.lead; })[0] || { name: '', id: r.lead };
    $('title').textContent = r.title || B.title;
    $('lead').textContent = man.name;
    var src = man.avatar || C.room + 'man' + (r.lead % 5) + '.webp?v=' + C.v, fig = $('man').querySelector('img');
    if (!fig || fig.getAttribute('src') !== src) {
      $('man').textContent = ''; fig = new Image(); fig.alt = ''; fig.src = src; $('man').appendChild(fig);
      if (!man.avatar && man.photo) { var face = new Image(); face.alt = ''; face.className = 'lv-face'; face.src = man.photo; $('man').appendChild(face); }
    }
    $('voice').hidden = !r.voice; if (r.voice) $('voice').href = r.voice;
    $('end').hidden = !r.runs;
    var me = r.people.filter(function (p) { return p.id === r.me; })[0] || {}, hand = $('hand');
    hand.hidden = lead();
    hand.setAttribute('aria-pressed', !!(me.hand || me.speaks));
    hand.lastChild.textContent = me.speaks ? 'និយាយចប់ហើយ' : me.hand ? 'ដាក់ដៃចុះ' : 'លើកដៃ';
    var up = r.people.filter(function (p) { return p.hand; }).length;
    $('say').textContent = me.speaks ? 'អ្នកអាចនិយាយបាន។ សូមបើកមីក្រូក្នុង Telegram។' : me.hand ? 'អ្នកបានលើកដៃ។ សូមរង់ចាំ។' : r.runs && up ? up + ' នាក់លើកដៃ។ ចុចលើរូបដើម្បីអនុញ្ញាត។' : '';
    box.classList.toggle('is-leader', lead());
    people(); if (!old || (following && !lead())) go(S.page, !!old); bar();
  }

  function people() {
    var ul = $('people'), list = S.people.filter(function (p) { return p.id !== S.lead; }), some = all ? list : list.slice(0, 29);
    $('count').textContent = 'អ្នកចូលរួម ' + S.people.length + ' នាក់';
    var kept = {}; [].forEach.call(ul.children, function (li) { if (li.dataset.id) kept[li.dataset.id] = li; });
    ul.textContent = '';
    some.forEach(function (p) {
      var li = kept[p.id];
      if (!li) { // Pictures that are already there stay, so they are not loaded twice.
        li = document.createElement('li'); li.dataset.id = p.id;
        var b = document.createElement('button'), r = text('span', 'lv-round', p.photo ? '' : p.short); b.type = 'button';
        if (p.photo) { var i = new Image(); i.loading = 'lazy'; i.decoding = 'async'; i.alt = ''; i.width = i.height = 64; i.onerror = function () { r.textContent = p.short; }; i.src = p.photo; r.appendChild(i); }
        b.appendChild(r); b.appendChild(text('span', 'lv-who', '')); li.appendChild(b);
      }
      var btn = li.firstChild; btn.lastChild.textContent = p.id === S.me ? 'អ្នក' : p.name;
      li.className = p.speaks ? 'is-speaking' : p.hand ? 'is-hand' : '';
      btn.setAttribute('aria-label', p.name + (p.speaks ? ' កំពុងនិយាយ' : p.hand ? ' លើកដៃ' : ''));
      btn.onclick = function () { menu(p); };
      ul.appendChild(li);
    });
    if (list.length > some.length) { var m = document.createElement('li'), b = document.createElement('button'); b.type = 'button'; b.appendChild(text('span', 'lv-round', '+' + (list.length - some.length))); b.appendChild(text('span', 'lv-who', 'ទាំងអស់')); b.onclick = function () { all = true; people(); }; m.appendChild(b); ul.appendChild(m); }
  }

  /** What the presenter or the committee can do with one man. */
  function menu(p) {
    var acts = [];
    if (S.runs && p.id !== S.me) { acts.push([p.speaks ? 'បញ្ឈប់ការនិយាយ' : 'អនុញ្ញាតឲ្យនិយាយ', { do: 'allow', user: p.id, on: !p.speaks }]); acts.push(['ប្រគល់ឲ្យគាត់ដឹកនាំ', { do: 'lead', user: p.id }]); }
    if (S.can && p.id === S.me && !lead()) acts.push(['ខ្ញុំដឹកនាំវិញ', { do: 'lead', user: S.me }]);
    if (!acts.length) return;
    var d = el('<dialog class="mbap-join lv-menu"><div class="mbap-join-do"></div></dialog>'), w = d.firstChild;
    d.insertBefore(text('h2', '', p.name), w);
    acts.forEach(function (a, i) { var b = text('button', i ? 'lv-second' : 'is-go', a[0]); b.type = 'button'; b.onclick = function () { d.close(); act(a[1]); }; w.appendChild(b); });
    var x = text('button', '', 'បិទ'); x.type = 'button'; x.onclick = function () { d.close(); }; w.appendChild(x);
    d.addEventListener('close', function () { d.remove(); }); body.appendChild(d); d.showModal();
  }
  function act(data) { return call(data).then(function (r) { if (r.ok === false) throw 0; state_(r); }).catch(function () { C.info('មិនបានជោគជ័យទេ។ សូមព្យាយាមម្តងទៀត។'); }); }

  /* ---------- The book ---------- */
  var wide = false, moving = null;
  function sheet(n) {
    var p = document.createElement('div'); p.className = 'lv-page';
    if (n > B.count || n < B.low) { p.classList.add('is-blank'); return p; }
    p.dataset.n = n;
    if (B.pdf) { var i = new Image(); i.alt = 'ទំព័រ ' + n; i.draggable = false; i.src = B.pdf.url.replace(/n=0$/, 'n=' + n); i.onerror = function () { p.textContent = 'ទំព័រនេះមិនបានបើកទេ។'; }; p.classList.add('is-pic'); p.appendChild(i); return p; }
    var t = document.createElement('div'); t.className = 'lv-text'; p.appendChild(t);
    if (!n) { p.classList.add('is-title'); t.appendChild(text('h3', '', B.text.title)); t.appendChild(text('p', '', B.text.second)); }
    else { t.innerHTML = B.text.pages[n - 1][1]; p.appendChild(text('span', 'lv-folio', n)); } // Escaped by the site.
    return p;
  }
  function pair(n) { return n - n % 2; }
  function put(n) {
    var b = $('book'); b.textContent = '';
    if (wide) { b.appendChild(sheet(pair(n))); b.appendChild(sheet(pair(n) + 1)); mark(n); } else b.appendChild(sheet(n));
  }
  /** On a wide screen two pages lie open; the light shows which one he is on. */
  function mark(n) { [].forEach.call($('book').children, function (p) { p.classList.toggle('is-now', wide && +p.dataset.n === n); }); }
  function fit() {
    if (!box) return;
    var v = $('view'), w = v.clientWidth, h = v.clientHeight, two = w > 760 && w / h > 1.05 && B.ratio <= 1.05, sides = two ? 2 : 1;
    var pw = Math.max(120, Math.min((w - 28) / sides, (h - 30) * B.ratio)) * zoom, changed = two !== wide;
    wide = two;
    box.style.setProperty('--pw', Math.floor(pw) + 'px'); box.style.setProperty('--ph', Math.floor(pw / B.ratio) + 'px');
    box.classList.toggle('is-two', wide); box.classList.toggle('is-zoom', zoom > 1);
    if (changed && shown >= 0) put(shown);
  }
  function go(n, move) {
    n = Math.max(B.low, Math.min(B.count, n));
    if (n === shown) return;
    var from = shown, b = $('book'), calm = !move || from < 0 || root.classList.contains('is-calm') || matchMedia('(prefers-reduced-motion:reduce)').matches;
    shown = n;
    if (moving) { moving.cancel(); moving = null; }
    if (from < 0) fit();
    if (wide && pair(from) === pair(n) && from >= 0) { mark(n); return; }
    if (calm) { put(n); }
    else {
      var fwd = n > from, leaf = document.createElement('div'); leaf.className = 'lv-leaf';
      if (wide) {
        var a = sheet(pair(fwd ? from : n) + 1), c = sheet(pair(fwd ? n : from)); c.classList.add('is-back');
        b.textContent = ''; b.appendChild(sheet(pair(fwd ? from : n))); b.appendChild(sheet(pair(fwd ? n : from) + 1));
        leaf.appendChild(a); leaf.appendChild(c);
      } else { put(fwd ? n : from); leaf.appendChild(sheet(fwd ? from : n)); }
      b.appendChild(leaf);
      var end = wide ? 'rotateY(-180deg)' : 'rotateY(-115deg)', fr = [{ transform: 'rotateY(0deg)', opacity: 1 }, { transform: end, opacity: wide ? 1 : 0 }];
      if (!fwd) fr.reverse();
      moving = leaf.animate(fr, { duration: 720, easing: 'cubic-bezier(.45,.05,.35,1)', fill: 'both' });
      var mine = moving; mine.onfinish = function () { if (moving === mine) { moving = null; put(shown); } }; mine.oncancel = function () { leaf.remove(); };
      $('man').classList.remove('is-turning'); void $('man').offsetWidth; $('man').classList.add('is-turning');
    }
    $('view').scrollTop = 0;
    if (B.pdf) [n + 1, n + 2].forEach(function (k) { if (k <= B.count) new Image().src = B.pdf.url.replace(/n=0$/, 'n=' + k); });
  }
  function bar() {
    if (!box || !S) return;
    var away = !lead() && !following;
    $('num').textContent = away ? 'ត្រឡប់ទៅអ្នកដឹកនាំ' : (shown || 1) + ' / ' + B.count;
    $('num').disabled = !away; box.classList.toggle('is-away', away);
    $('prev').disabled = shown <= B.low; $('next').disabled = shown >= B.count;
    $('out').disabled = zoom <= 1; $('in').disabled = zoom >= 3;
  }

  /* The presenter's turn goes to everyone. Quick turns are sent as one. */
  var sending = false, wanted = null;
  function tell(n) {
    wanted = n; if (sending) return; sending = true;
    var now = wanted; wanted = null;
    call({ do: 'page', page: now }).then(function (r) { if (r.ok === false) return check(); if (r.n > seen) seen = r.n; if (S) S.page = now; }).catch(function () { if (wanted === null) wanted = shown; return new Promise(function (ok) { setTimeout(ok, 1500); }); })
      .then(function () { sending = false; if (wanted !== null && lead()) tell(wanted); });
  }
  function turn(by) {
    var n = Math.max(B.low, Math.min(B.count, shown + by));
    if (n === shown) return;
    if (!lead()) following = n === S.page;
    go(n, true); bar(); if (lead()) tell(n);
  }
  function size(z) {
    var v = $('view'), x = (v.scrollLeft + v.clientWidth / 2) / v.scrollWidth, y = (v.scrollTop + v.clientHeight / 2) / v.scrollHeight;
    zoom = Math.max(1, Math.min(3, z)); fit(); v.scrollLeft = x * v.scrollWidth - v.clientWidth / 2; v.scrollTop = y * v.scrollHeight - v.clientHeight / 2; bar();
  }
  function big(on) { box.classList.toggle('is-big', on); $('big').setAttribute('aria-pressed', on); fit(); }
  function keys(e) {
    if (!box || document.querySelector('dialog:modal')) return;
    if (e.key === 'ArrowRight' || e.key === 'PageDown') { e.preventDefault(); turn(1); }
    if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); turn(-1); }
    if (e.key === 'Escape' && box.classList.contains('is-big')) big(false);
    if (/^(Arrow|Page|Escape)/.test(e.key)) e.stopPropagation();
  }
  function wire() {
    if (window.ResizeObserver) { eye = new ResizeObserver(fit); eye.observe($('view')); } else addEventListener('resize', fit);
    document.addEventListener('keydown', keys, true); document.addEventListener('visibilitychange', awake);
    $('prev').onclick = function () { turn(-1); }; $('next').onclick = function () { turn(1); };
    $('num').onclick = function () { following = true; go(S.page, true); bar(); };
    $('in').onclick = function () { size(zoom + 0.5); }; $('out').onclick = function () { size(zoom - 0.5); };
    $('big').onclick = function () { big(!box.classList.contains('is-big')); };
    $('hand').onclick = function () { var on = $('hand').getAttribute('aria-pressed') !== 'true'; act({ do: 'hand', on: on }); };
    $('leave').onclick = function () {
      if (lead() && S.people.length > 1) return ask('អ្នកជាអ្នកដឹកនាំ។ ប្រសិនបើអ្នកចាកចេញ ទំព័រនឹងឈប់ផ្លាស់ប្តូរ។ អ្នកអាចប្រគល់ឲ្យបងប្អូនម្នាក់ទៀតដោយចុចលើរូបគាត់។', 'ចាកចេញ', leave);
      leave();
    };
    $('end').onclick = function () { ask('បញ្ចប់ការអានផ្ទាល់សម្រាប់ទាំងអស់គ្នា?', 'បញ្ចប់', function () { call({ do: 'end' }).then(ended).catch(function () { C.info('មិនបានជោគជ័យទេ។ សូមព្យាយាមម្តងទៀត។'); }); }); };
    var v = $('view'), s = null;
    v.addEventListener('pointerdown', function (e) { s = e.isPrimary && !e.button && zoom === 1 ? { x: e.clientX, y: e.clientY } : null; });
    v.addEventListener('pointerup', function (e) { if (!s) return; var dx = e.clientX - s.x, dy = e.clientY - s.y; s = null; if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.4) turn(dx < 0 ? 1 : -1); });
    v.addEventListener('pointercancel', function () { s = null; });
    v.addEventListener('dblclick', function () { size(zoom > 1 ? 1 : 2); });
  }
  function leave() { call({ do: 'leave' }).catch(function () {}); shut(); C.live = true; gate(true); }
  function ask(what, yes, fn) {
    var d = el('<dialog class="mbap-join lv-menu"><p></p><div class="mbap-join-do"><button type="button" class="is-go"></button><button type="button">បោះបង់</button></div></dialog>'), b = d.querySelectorAll('button');
    d.firstChild.textContent = what; b[0].textContent = yes; b[0].onclick = function () { d.close(); fn(); }; b[1].onclick = function () { d.close(); };
    d.addEventListener('close', function () { d.remove(); }); body.appendChild(d); d.showModal();
  }
  addEventListener('pagehide', function () { if (joined && !lead()) call({ do: 'leave' }).catch(function () {}); });
  addEventListener('pageshow', function (e) { if (e.persisted && joined) call({ do: 'join' }).then(state_).catch(function () {}); });

  if (new URLSearchParams(location.search).has('live')) { history.replaceState(null, '', C.base); if (C.live) join(); }
})();
