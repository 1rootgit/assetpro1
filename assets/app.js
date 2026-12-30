/* AssetPro — shared behaviour & UI layer */
(function () {
  'use strict';

  var root = document.documentElement;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var AP = window.AP = window.AP || {};

  /* ---------------------------------------------------------- Theme */
  function currentTheme() { return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'; }
  function setTheme(t, persist) {
    if (!reduce && persist !== false) {
      root.classList.add('theme-anim');
      setTimeout(function () { root.classList.remove('theme-anim'); }, 380);
    }
    root.setAttribute('data-theme', t);
    if (persist !== false) { try { localStorage.setItem('ap-theme', t); } catch (e) {} }
    document.dispatchEvent(new CustomEvent('ap:theme', { detail: t }));
  }
  AP.toggleTheme = function () { setTheme(currentTheme() === 'dark' ? 'light' : 'dark'); };
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-theme-toggle]')) AP.toggleTheme();
  });
  // Always print on a light background.
  var themeBeforePrint = null;
  window.addEventListener('beforeprint', function () {
    themeBeforePrint = currentTheme();
    if (themeBeforePrint === 'dark') setTheme('light', false);
  });
  window.addEventListener('afterprint', function () {
    if (themeBeforePrint === 'dark') setTheme('dark', false);
    themeBeforePrint = null;
  });

  /* ------------------------------------------------- Mobile sidebar */
  var side = $('#sidebar'), menuBtn = $('#menu-btn'), scrim = $('#scrim');
  function toggleSide(open) {
    if (!side) return;
    side.classList.toggle('open', open);
    if (scrim) scrim.classList.toggle('show', open);
    if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (menuBtn) menuBtn.addEventListener('click', function () { toggleSide(!side.classList.contains('open')); });
  if (scrim) scrim.addEventListener('click', function () { toggleSide(false); });

  /* --------------------------------------------------------- Toasts */
  var toastBox = null;
  AP.toast = function (message, type, ms) {
    type = type || 'success';
    ms = ms || (type === 'error' ? 7000 : 4500);
    if (!toastBox) {
      toastBox = document.createElement('div');
      toastBox.className = 'toasts';
      toastBox.setAttribute('role', 'status');
      toastBox.setAttribute('aria-live', 'polite');
      document.body.appendChild(toastBox);
    }
    var el = document.createElement('div');
    el.className = 'toast ' + type;
    el.style.setProperty('--dur', ms + 'ms');
    el.innerHTML = '<span class="toast-ico" aria-hidden="true"></span><div class="toast-msg"></div>' +
                   '<button type="button" class="toast-x" aria-label="Fermer">✕</button><span class="toast-bar"></span>';
    $('.toast-ico', el).textContent = { success: '✓', error: '✕', warn: '!' }[type] || 'i';
    $('.toast-msg', el).textContent = message;
    toastBox.appendChild(el);

    var timer, remaining = ms, started = 0;
    function close() {
      clearTimeout(timer);
      el.classList.add('out');
      setTimeout(function () { el.remove(); }, reduce ? 0 : 220);
    }
    function start() { started = Date.now(); timer = setTimeout(close, remaining); }
    el.addEventListener('mouseenter', function () { clearTimeout(timer); remaining -= Date.now() - started; });
    el.addEventListener('mouseleave', start);
    $('.toast-x', el).addEventListener('click', close);
    start();
  };
  // Flash messages rendered by PHP become toasts.
  $$('.notice[data-flash]').forEach(function (n, i) {
    var type = n.classList.contains('error') ? 'error' : n.classList.contains('warn') ? 'warn' : 'success';
    var msg = n.textContent.trim();
    n.remove();
    setTimeout(function () { AP.toast(msg, type); }, i * 120);
  });

  /* -------------------------------------------------- Confirm modal */
  AP.confirm = function (message, opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      var prev = document.activeElement;
      var wrap = document.createElement('div');
      wrap.className = 'modal-backdrop';
      wrap.innerHTML =
        '<div class="modal' + (opts.danger ? ' danger' : '') + '" role="alertdialog" aria-modal="true" aria-labelledby="ap-m-title" aria-describedby="ap-m-msg">' +
        '<div class="modal-icon" aria-hidden="true">' + (opts.danger ? '!' : '?') + '</div>' +
        '<h2 id="ap-m-title"></h2><p id="ap-m-msg"></p>' +
        '<div class="modal-actions"><button type="button" class="btn" data-no></button>' +
        '<button type="button" class="btn ' + (opts.danger ? 'danger-solid' : 'primary') + '" data-yes></button></div></div>';
      $('#ap-m-title', wrap).textContent = opts.title || (opts.danger ? 'Confirmer cette action' : 'Confirmation');
      $('#ap-m-msg', wrap).textContent = message;
      var yes = $('[data-yes]', wrap), no = $('[data-no]', wrap);
      yes.textContent = opts.confirmLabel || 'Confirmer';
      no.textContent = opts.cancelLabel || 'Annuler';
      document.body.appendChild(wrap);
      document.body.classList.add('no-scroll');
      (opts.danger ? no : yes).focus();

      function done(result) {
        document.removeEventListener('keydown', onKey, true);
        document.body.classList.remove('no-scroll');
        wrap.classList.add('closing');
        setTimeout(function () { wrap.remove(); }, reduce ? 0 : 160);
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
        resolve(result);
      }
      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(false); }
        else if (e.key === 'Tab') {
          e.preventDefault();
          (document.activeElement === yes ? no : yes).focus();
        }
      }
      document.addEventListener('keydown', onKey, true);
      yes.addEventListener('click', function () { done(true); });
      no.addEventListener('click', function () { done(false); });
      wrap.addEventListener('mousedown', function (e) { if (e.target === wrap) done(false); });
    });
  };

  // Forms carrying data-confirm get the styled dialog instead of window.confirm.
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!(f instanceof HTMLFormElement)) return;
    var msg = f.getAttribute('data-confirm');
    if (!msg || f.__confirmed) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    var submitter = e.submitter || f.querySelector('button');
    var label = submitter ? submitter.textContent.trim() : '';
    var danger = !!(submitter && submitter.classList.contains('danger'));
    AP.confirm(msg, { danger: danger, confirmLabel: label || 'Confirmer' }).then(function (ok) {
      if (!ok) return;
      f.__confirmed = true;
      if (f.requestSubmit) { try { f.requestSubmit(submitter && submitter.form === f ? submitter : undefined); } catch (err) { f.submit(); } }
      else f.submit();
      setTimeout(function () { f.__confirmed = false; }, 0);
    });
  });

  /* ------------------------------ Submit feedback (no double posts) */
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!(f instanceof HTMLFormElement) || e.defaultPrevented) return;
    if (f.hasAttribute('data-live') || f.hasAttribute('data-no-loading')) return;
    if (f.__busy) { e.preventDefault(); return; }
    f.__busy = true;
    var b = e.submitter || f.querySelector('button.btn');
    if (b && b.classList.contains('btn')) {
      b.style.minWidth = b.offsetWidth + 'px';
      b.classList.add('is-loading');
    }
  });
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    $$('form').forEach(function (f) { f.__busy = false; });
    $$('.btn.is-loading').forEach(function (b) { b.classList.remove('is-loading'); });
  });

  /* ---------------------------------------------------------- Ripple */
  document.addEventListener('pointerdown', function (e) {
    if (reduce) return;
    var b = e.target.closest('.btn');
    if (!b || b.classList.contains('is-loading')) return;
    var r = b.getBoundingClientRect(), s = Math.max(r.width, r.height) * 2;
    var d = document.createElement('span');
    d.className = 'ripple';
    d.style.cssText = 'width:' + s + 'px;height:' + s + 'px;left:' + (e.clientX - r.left - s / 2) + 'px;top:' + (e.clientY - r.top - s / 2) + 'px';
    b.appendChild(d);
    setTimeout(function () { d.remove(); }, 650);
  });

  /* ------------------------------------------------ Count-up on KPIs */
  if (!reduce) {
    $$('.stats .stat strong:not([id])').forEach(function (el, i) {
      var raw = el.textContent.trim();
      var m = raw.match(/^(\d[\d\s\u00a0\u202f]*)(?:,(\d+))?(\s*DA)?$/);
      if (!m) return;
      var target = parseFloat(m[1].replace(/[\s\u00a0\u202f]/g, '') + (m[2] ? '.' + m[2] : ''));
      if (!isFinite(target) || target === 0) return;
      var dec = m[2] ? m[2].length : 0, suffix = m[3] || '';
      var nf = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: dec, maximumFractionDigits: dec });
      var dur = Math.min(1200, 550 + Math.log10(target + 1) * 150), t0 = null;
      el.textContent = nf.format(0) + suffix;
      function frame(t) {
        if (t0 === null) t0 = t;
        var p = Math.min(1, (t - t0) / dur), eased = 1 - Math.pow(1 - p, 3);
        if (p < 1) { el.textContent = nf.format(target * eased) + suffix; requestAnimationFrame(frame); }
        else el.textContent = raw;
      }
      setTimeout(function () { requestAnimationFrame(frame); }, (i % 4) * 60);
    });
  }

  /* ------------------------------------------- Live filtering (AJAX) */
  var loadbar = null;
  function bar(state) {
    if (!loadbar) { loadbar = document.createElement('div'); loadbar.className = 'loadbar'; document.body.appendChild(loadbar); }
    if (state === 'start') { loadbar.className = 'loadbar'; void loadbar.offsetWidth; loadbar.className = 'loadbar on'; }
    else loadbar.className = 'loadbar done';
  }
  $$('form[data-live]').forEach(function (form) {
    var target = $('#live-results');
    if (!target) return;
    var timer = null, ctl = null;

    function buildUrl() {
      var p = new URLSearchParams();
      new FormData(form).forEach(function (v, k) { if (String(v).trim() !== '') p.append(k, v); });
      var qs = p.toString();
      return location.pathname + (qs ? '?' + qs : '');
    }
    function run() {
      var url = buildUrl();
      if (ctl) ctl.abort();
      ctl = window.AbortController ? new AbortController() : null;
      target.classList.add('is-loading');
      bar('start');
      fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }, signal: ctl ? ctl.signal : undefined })
        .then(function (r) {
          if (r.redirected || !r.ok) { location.href = url; return null; }
          return r.text();
        })
        .then(function (html) {
          if (html === null) return;
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var next = doc.getElementById('live-results');
          if (!next) { location.href = url; return; }
          target.innerHTML = next.innerHTML;
          var s1 = $('.page-head .sub'), s2 = doc.querySelector('.page-head .sub');
          if (s1 && s2) s1.textContent = s2.textContent;
          history.replaceState(null, '', url);
          target.classList.remove('is-loading');
          if (!reduce) {
            $$('tbody tr, .eq-card', target).forEach(function (row, i) {
              row.classList.add('row-in');
              row.style.animationDelay = Math.min(i, 12) * 28 + 'ms';
            });
          }
          bar('done');
        })
        .catch(function (err) {
          if (err && err.name === 'AbortError') return;
          target.classList.remove('is-loading');
          bar('done');
          AP.toast('Impossible de mettre à jour la liste. Vérifiez la connexion.', 'error');
        });
    }
    form.addEventListener('input', function (e) {
      if (e.target.matches('input[type=search], input[type=text]')) { clearTimeout(timer); timer = setTimeout(run, 300); }
    });
    form.addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') run(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(timer); run(); });
  });

  // Whole-row navigation on tables flagged data-rowlink.
  document.addEventListener('click', function (e) {
    var tr = e.target.closest('table[data-rowlink] tbody tr');
    if (!tr || e.target.closest('a, button, input, select, textarea, label, form')) return;
    if (window.getSelection && String(window.getSelection())) return;
    var a = tr.querySelector('a[href]');
    if (!a) return;
    if (e.metaKey || e.ctrlKey) window.open(a.href, '_blank'); else location.href = a.href;
  });

  /* -------------------------------------------- Password visibility */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-toggle-password]');
    if (!b) return;
    var i = b.parentElement.querySelector('input');
    if (!i) return;
    var show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    b.textContent = show ? 'Masquer' : 'Afficher';
    b.setAttribute('aria-pressed', show ? 'true' : 'false');
  });

  /* ----------------------------------------- Equipment view + clock */
  function applyEqView(mode) {
    var on = mode === 'cards' ? 'cards' : 'table';
    root.setAttribute('data-eq-view', on);
    try { localStorage.setItem('ap-eq-view', on); } catch (e) {}
    $$('[data-view-mode]').forEach(function (b) {
      var active = b.getAttribute('data-view-mode') === on;
      b.classList.toggle('is-on', active);
      b.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }
  if ($$('[data-view-mode]').length) {
    applyEqView(root.getAttribute('data-eq-view') === 'cards' ? 'cards' : 'table');
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-view-mode]');
      if (b) applyEqView(b.getAttribute('data-view-mode'));
    });
  }
  var clock = $('[data-clock]');
  if (clock) {
    var tick = function () {
      clock.textContent = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    };
    tick();
    setInterval(tick, 30000);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b || !navigator.clipboard) return;
    var text = b.getAttribute('data-copy') || '';
    navigator.clipboard.writeText(text).then(function () { AP.toast('Lien copié.'); }).catch(function () {
      AP.toast('Impossible de copier le lien.', 'error');
    });
  });

  /* ------------------------------------------------ Command palette */
  var navLinks = $$('.nav a');
  if (navLinks.length) {
    var plain = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    var base = [];
    navLinks.forEach(function (a) {
      var l = a.querySelector('span');
      base.push({ label: l ? l.textContent.trim() : a.textContent.trim(), hint: 'Aller à', href: a.getAttribute('href') });
    });
    base.push(
      { label: 'Nouvel équipement', hint: 'Créer', href: 'equipment_form.php' },
      { label: 'Enregistrer une intervention', hint: 'Créer', href: 'maintenance_form.php' },
      { label: 'Étiquettes QR', hint: 'Imprimer', href: 'equipment_labels.php' },
      { label: 'Exporter les équipements (Excel)', hint: 'Exporter', href: 'export.php?type=equipment&format=excel' },
      { label: 'Exporter la maintenance (Excel)', hint: 'Exporter', href: 'export.php?type=maintenance&format=excel' },
      { label: 'Basculer le thème clair / sombre', hint: 'Affichage', run: AP.toggleTheme }
    );
    if ($('.eq-grid')) {
      base.push(
        { label: 'Afficher les équipements en cartes', hint: 'Affichage', run: function () { applyEqView('cards'); } },
        { label: 'Afficher les équipements en tableau', hint: 'Affichage', run: function () { applyEqView('table'); } }
      );
    }

    var palette = null;
    var closePalette = function () {};
    AP.openPalette = function () {
      if (palette) return;
      var prev = document.activeElement, active = 0, list = base.slice();
      var wrap = document.createElement('div');
      wrap.className = 'modal-backdrop palette-backdrop';
      wrap.innerHTML = '<div class="palette" role="dialog" aria-modal="true" aria-label="Recherche rapide">' +
        '<input type="text" placeholder="Aller à une page, une action, ou chercher un équipement…" aria-label="Recherche rapide" autocomplete="off">' +
        '<ul role="listbox"></ul><div class="palette-foot"><span><kbd>↑</kbd> <kbd>↓</kbd> naviguer</span><span><kbd>↵</kbd> ouvrir</span><span><kbd>Échap</kbd> fermer</span></div></div>';
      document.body.appendChild(wrap);
      document.body.classList.add('no-scroll');
      palette = wrap;
      var input = $('input', wrap), ul = $('ul', wrap);

      function render() {
        ul.innerHTML = '';
        if (!list.length) { ul.innerHTML = '<li class="palette-empty">Aucun résultat.</li>'; return; }
        list.forEach(function (it, i) {
          var li = document.createElement('li');
          li.setAttribute('role', 'option');
          if (i === active) li.className = 'active';
          var b = document.createElement('button');
          b.type = 'button';
          var s1 = document.createElement('span'); s1.textContent = it.label;
          var s2 = document.createElement('small'); s2.textContent = it.hint;
          b.appendChild(s1); b.appendChild(s2);
          b.addEventListener('mousemove', function () { if (active !== i) { active = i; mark(); } });
          b.addEventListener('click', function () { go(it); });
          li.appendChild(b); ul.appendChild(li);
        });
      }
      function mark() {
        $$('li', ul).forEach(function (li, i) { li.classList.toggle('active', i === active); });
        var cur = $$('li', ul)[active];
        if (cur && cur.scrollIntoView) cur.scrollIntoView({ block: 'nearest' });
      }
      function go(it) {
        closePalette();
        if (it.run) it.run(); else if (it.href) location.href = it.href;
      }
      input.addEventListener('input', function () {
        var q = plain(input.value.trim());
        list = q ? base.filter(function (it) { return plain(it.label).indexOf(q) !== -1; }) : base.slice();
        if (input.value.trim().length >= 2) {
          list.unshift({ label: 'Chercher « ' + input.value.trim() + ' » dans les équipements', hint: 'Équipements', href: 'equipment.php?q=' + encodeURIComponent(input.value.trim()) });
        }
        active = 0; render();
      });
      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); closePalette(); }
        else if (e.key === 'ArrowDown') { e.preventDefault(); if (list.length) { active = (active + 1) % list.length; mark(); } }
        else if (e.key === 'ArrowUp') { e.preventDefault(); if (list.length) { active = (active - 1 + list.length) % list.length; mark(); } }
        else if (e.key === 'Enter') { e.preventDefault(); if (list[active]) go(list[active]); }
        else if (e.key === 'Tab') e.preventDefault();
      }
      document.addEventListener('keydown', onKey, true);
      wrap.addEventListener('mousedown', function (e) { if (e.target === wrap) closePalette(); });
      closePalette = function () {
        document.removeEventListener('keydown', onKey, true);
        document.body.classList.remove('no-scroll');
        wrap.classList.add('closing');
        setTimeout(function () { wrap.remove(); }, reduce ? 0 : 160);
        palette = null;
        if (prev && prev.focus) { try { prev.focus(); } catch (e) {} }
      };
      render();
      input.focus();
      toggleSide(false);
    };
    document.addEventListener('click', function (e) { if (e.target.closest('[data-palette]')) AP.openPalette(); });
  }

  // Keyboard shortcuts: Ctrl/⌘+K opens the palette, "/" jumps to the page's search box.
  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      if (AP.openPalette) { e.preventDefault(); AP.openPalette(); }
    } else if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey) {
      var s = $('.filters input[type=search]');
      if (s) { e.preventDefault(); s.focus(); s.select(); }
    } else if (e.key === 'Escape' && side && side.classList.contains('open')) {
      toggleSide(false);
    }
  });

  /* --------------------------------------- Inventory scan niceties */
  var fb = $('#scan-feedback');
  if (fb && window.MutationObserver) {
    // Replay the pop/shake animation on every scan, even when the state is unchanged.
    new MutationObserver(function () {
      fb.style.animation = 'none'; void fb.offsetWidth; fb.style.animation = '';
    }).observe(fb, { attributes: true, attributeFilter: ['class'] });
  }
  var sp = $('#stat-progress'), pb = $('.progress');
  if (sp && pb && window.MutationObserver) {
    pb.classList.toggle('done', sp.textContent.trim() === '100%');
    new MutationObserver(function () {
      var full = sp.textContent.trim() === '100%';
      if (full && !pb.classList.contains('done')) AP.toast('Inventaire complet : tous les équipements attendus ont été retrouvés.', 'success', 6500);
      pb.classList.toggle('done', full);
    }).observe(sp, { childList: true, characterData: true, subtree: true });
  }

  /* ------------------------------------------------------- QR codes */
  var qrs = $$('[data-qr]');
  if (qrs.length) {
    qrs.forEach(function (el) {
      if (!window.QRCode) { el.textContent = 'QR indisponible hors ligne'; return; }
      var size = parseInt(el.getAttribute('data-size') || '120', 10);
      new QRCode(el, { text: el.getAttribute('data-qr'), width: size, height: size, correctLevel: QRCode.CorrectLevel.M });
    });
  }

  /* --------------------------------------- Skeleton loaders for live results */
  (function () {
    var target = $('#live-results');
    if (!target) return;
    var skeletonHtml = '' +
      '<div class="skeleton-row"><div class="skeleton-avatar skeleton"></div>' +
      '<div class="skeleton-col"><div class="skeleton-title skeleton"></div>' +
      '<div class="skeleton-text skeleton"></div><div class="skeleton-text skeleton" style="width:45%"></div></div></div>' +
      '<div class="skeleton-row"><div class="skeleton-avatar skeleton"></div>' +
      '<div class="skeleton-col"><div class="skeleton-title skeleton"></div>' +
      '<div class="skeleton-text skeleton"></div><div class="skeleton-text skeleton" style="width:45%"></div></div></div>' +
      '<div class="skeleton-row"><div class="skeleton-avatar skeleton"></div>' +
      '<div class="skeleton-col"><div class="skeleton-title skeleton"></div>' +
      '<div class="skeleton-text skeleton"></div><div class="skeleton-text skeleton" style="width:45%"></div></div></div>';
    var showSkeletons = function () { target.innerHTML = skeletonHtml; target.classList.add('is-loading'); };
    var hideSkeletons = function () { target.classList.remove('is-loading'); };
    // Expose globally so inline PHP/JS can trigger
    window.AP = window.AP || {};
    window.AP.showSkeletons = showSkeletons;
    window.AP.hideSkeletons = hideSkeletons;
  })();

  /* --------------------------------------- Scroll-to-top button */
  (function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var btn = document.createElement('button');
    btn.className = 'btn scroll-top';
    btn.innerHTML = '<span style="font-size:.9rem;font-weight:700">↑</span>';
    btn.setAttribute('aria-label', 'Remonter en haut');
    btn.style.cssText = 'position:fixed;right:20px;bottom:20px;z-index:100;opacity:0;pointer-events:none;transition:opacity .3s,transform .3s;border-radius:12px;padding:10px 14px;box-shadow:var(--shadow-lg);';
    document.body.appendChild(btn);
    var visible = false;
    var toggle = function () {
      var show = window.scrollY > 300;
      if (show !== visible) {
        visible = show;
        btn.style.opacity = show ? '1' : '0';
        btn.style.pointerEvents = show ? 'auto' : 'none';
        btn.style.transform = show ? 'translateY(0)' : 'translateY(10px)';
      }
    };
    window.addEventListener('scroll', toggle, { passive: true });
    btn.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    toggle();
  })();

  /* --------------------------------------- Page entrance fade */
  (function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    document.body.style.opacity = '0';
    document.body.style.transition = 'opacity .5s ease';
    window.addEventListener('load', function () {
      requestAnimationFrame(function () {
        document.body.style.opacity = '1';
      });
    });
  })();
})();
