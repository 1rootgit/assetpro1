/* AssetPro — physical inventory scanner */
(function () {
  var app = document.getElementById('scan-app');
  if (!app) return;

  var campaignId = app.dataset.campaign, csrf = app.dataset.csrf;
  var $ = function (id) { return document.getElementById(id); };
  var fb = $('scan-feedback'), icon = $('scan-icon'), title = $('scan-title'), sub = $('scan-sub');
  var recent = $('recent-scans'), resumeBtn = $('resume-scan'), readerWrap = $('reader-wrap');
  var addBox = $('add-prompt'), addText = $('add-text');

  var busy = false, paused = false, sound = true, lastVal = '', lastTime = 0, pendingValue = '';
  var scanner = null, cameras = [], camIdx = -1, torchFeature = null, torchOn = false, running = false, wake = null;
  var DEDUPE_MS = 3000;

  /* ---------- feedback: colour, sound, vibration ---------- */
  var audioCtx = null;
  function unlockAudio() {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume();
    } catch (e) {}
  }
  document.addEventListener('click', unlockAudio, { once: true });
  document.addEventListener('touchstart', unlockAudio, { once: true });

  function beep(kind) {
    if (!sound) return;
    try {
      unlockAudio();
      var o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.connect(g); g.connect(audioCtx.destination);
      o.type = 'sine'; o.frequency.value = { ok: 880, warn: 560, err: 220 }[kind] || 440; g.gain.value = 0.18;
      o.start(); o.stop(audioCtx.currentTime + (kind === 'ok' ? 0.12 : 0.28));
    } catch (e) {}
  }
  function buzz(p) { try { if (navigator.vibrate) navigator.vibrate(p); } catch (e) {} }
  function show(kind, t, s) {
    fb.className = 'scan-feedback ' + kind;
    icon.textContent = { ok: '✅', warn: '⚠️', err: '❌', ready: '📷' }[kind] || '📷';
    title.textContent = t; sub.textContent = s || '';
  }

  function appendRecent(code, name) {
    if (recent.dataset.empty === '1') { recent.innerHTML = ''; delete recent.dataset.empty; }
    var li = document.createElement('li');
    li.textContent = code + ' — ' + name;
    recent.insertBefore(li, recent.firstChild);
    while (recent.children.length > 20) recent.removeChild(recent.lastChild);
  }
  function updateStats(scanned, total) {
    var pct = total ? Math.round(scanned * 100 / total) : 0;
    $('stat-scanned').textContent = scanned;
    $('stat-missing').textContent = Math.max(0, total - scanned);
    $('stat-progress').textContent = pct + '%';
    $('progress-bar').style.width = pct + '%';
  }

  /* ---------- pause / resume ---------- */
  function hideAdd() { addBox.hidden = true; pendingValue = ''; }
  function pauseScan() {
    paused = true; resumeBtn.hidden = false; readerWrap.classList.add('scan-paused');
    try { if (scanner && running) scanner.pause(true); } catch (e) {}
  }
  function resumeScan() {
    paused = false; lastVal = ''; lastTime = 0; resumeBtn.hidden = true; readerWrap.classList.remove('scan-paused');
    try { if (scanner && running) scanner.resume(); } catch (e) {}
    hideAdd(); show('ready', 'Prêt à scanner', 'Visez le QR code suivant.');
  }
  resumeBtn.addEventListener('click', resumeScan);

  /* ---------- send one scan ---------- */
  async function submitScan(value, source, addMissing) {
    value = (value || '').trim();
    if (!value) return;
    var now = Date.now();
    if (source === 'camera') {
      if (paused || busy) return;
      if (value === lastVal && now - lastTime < DEDUPE_MS) { lastTime = now; return; } // same code still in view
    } else if (busy) return;
    lastVal = value; lastTime = now; busy = true;
    if (!addMissing) hideAdd();

    try {
      var d = new FormData();
      d.append('campaign_id', campaignId); d.append('scan_value', value); d.append('csrf', csrf);
      if (addMissing) d.append('add_if_missing', '1');
      var r = await fetch('stocktake_scan.php', { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } });
      var j = await r.json();

      if (j.ok && !j.duplicate) {
        show('ok', j.equipment, j.code + ' · ' + j.scanned + ' / ' + j.total); beep('ok'); buzz(60);
        $('manual-code').value = ''; appendRecent(j.code, j.equipment); updateStats(j.scanned, j.total);
        hideAdd();
        if (source === 'camera' && $('opt-pause').checked) pauseScan();
      } else if (j.ok) {
        show('warn', 'Déjà scanné', j.equipment + ' (' + j.code + ')'); beep('warn'); buzz([40, 40, 40]); updateStats(j.scanned, j.total);
      } else if (j.can_add) {
        show('warn', 'Hors liste', j.message); beep('warn'); buzz([40, 40, 40]);
        pendingValue = value; addText.textContent = j.equipment + ' — l’ajouter à la liste et le valider ?'; addBox.hidden = false;
      } else {
        show('err', 'Non reconnu', j.message || 'Erreur'); beep('err'); buzz(200);
      }
    } catch (e) {
      show('err', 'Erreur de connexion', 'Vérifiez le réseau, puis réessayez.'); beep('err');
    } finally {
      setTimeout(function () { busy = false; }, 350);
    }
  }

  $('add-confirm').addEventListener('click', function () { if (pendingValue) submitScan(pendingValue, 'manual', true); });
  $('manual-submit').addEventListener('click', function () { submitScan($('manual-code').value, 'manual'); });
  $('manual-code').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); submitScan(e.target.value, 'manual'); }
  });

  /* ---------- camera ---------- */
  var qrbox = function (w, h) { var s = Math.floor(Math.min(w, h) * 0.78); return { width: s, height: s }; };

  async function startCamera(camera) {
    if (!window.Html5Qrcode) { show('err', 'Scanner indisponible', 'Saisissez le code manuellement.'); return; }
    if (!scanner) {
      scanner = new Html5Qrcode('reader', {
        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
        experimentalFeatures: { useBarCodeDetectorIfSupported: true },
        verbose: false
      });
    }
    try {
      await scanner.start(camera || { facingMode: 'environment' },
        { fps: 15, qrbox: qrbox, aspectRatio: 1.0, disableFlip: true },
        function (t) { submitScan(t, 'camera'); }, function () {});
      running = true;
      try { await scanner.applyVideoConstraints({ focusMode: 'continuous' }); } catch (e) {}
      try { var f = scanner.getRunningTrackCameraCapabilities().torchFeature(); torchFeature = f.isSupported() ? f : null; } catch (e) { torchFeature = null; }
      $('btn-torch').hidden = !torchFeature; torchOn = false;
      try { if (!cameras.length) cameras = await Html5Qrcode.getCameras(); $('btn-switch').hidden = cameras.length < 2; } catch (e) {}
      if (!paused) show('ready', 'Prêt à scanner', 'Visez le QR code : le scan est automatique.');
      try { if (navigator.wakeLock) wake = await navigator.wakeLock.request('screen'); } catch (e) {}
    } catch (e) {
      running = false;
      show('err', 'Caméra indisponible', 'Autorisez la caméra (HTTPS requis) ou saisissez le code manuellement.');
    }
  }
  async function stopCamera() {
    if (scanner && running) { try { await scanner.stop(); } catch (e) {} running = false; }
    try { if (wake) { wake.release(); wake = null; } } catch (e) {}
  }

  $('btn-torch').addEventListener('click', async function () {
    if (!torchFeature) return;
    try { torchOn = !torchOn; await torchFeature.apply(torchOn); $('btn-torch').textContent = torchOn ? '🔦 Lampe : ON' : '🔦 Lampe'; } catch (e) {}
  });
  $('btn-switch').addEventListener('click', async function () {
    if (cameras.length < 2) return;
    camIdx = (camIdx + 1) % cameras.length; await stopCamera(); await startCamera(cameras[camIdx].id);
  });
  $('btn-sound').addEventListener('click', function () {
    sound = !sound; $('btn-sound').textContent = sound ? '🔊 Son' : '🔇 Muet'; unlockAudio();
  });

  // Save battery: stop the camera while the tab is hidden
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stopCamera();
    else if (!running) startCamera(camIdx >= 0 && cameras[camIdx] ? cameras[camIdx].id : null);
  });

  startCamera();
})();
