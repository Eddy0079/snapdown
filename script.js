(function () {
  var urlInput = document.getElementById('url');
  var fetchBtn = document.getElementById('fetchBtn');
  var pasteBtn = document.getElementById('pasteBtn');
  var statusEl = document.getElementById('status');
  var resultEl = document.getElementById('result');
  var detectedEl = document.getElementById('detected');
  var qualitySel = document.getElementById('quality');
  var mode = 'video';

  function showStatus(msg, isErr) {
    statusEl.hidden = false;
    statusEl.textContent = msg;
    statusEl.className = 'status' + (isErr ? ' err' : '');
  }
  function hideResult() { resultEl.hidden = true; resultEl.innerHTML = ''; }

  function detect(url) {
    var h = '';
    try { h = new URL(url).hostname.replace(/^www\./, ''); } catch (e) { detectedEl.textContent = ''; return; }
    var map = { 'youtube.com': 'YouTube', 'youtu.be': 'YouTube', 'music.youtube.com': 'YouTube Music',
      'instagram.com': 'Instagram', 'facebook.com': 'Facebook', 'fb.watch': 'Facebook',
      'tiktok.com': 'TikTok', 'vm.tiktok.com': 'TikTok', 'twitter.com': 'X (Twitter)', 'x.com': 'X (Twitter)',
      'twitch.tv': 'Twitch', 'vimeo.com': 'Vimeo', 'soundcloud.com': 'SoundCloud' };
    var name = map[h] || null;
    document.querySelectorAll('#platforms span').forEach(function (s) {
      s.classList.toggle('on', !!name && s.dataset.host === h.split('.')[0]);
    });
    detectedEl.textContent = name ? 'Detected: ' + name + ' link ✓' : '';
  }

  urlInput.addEventListener('input', function () { detect(urlInput.value.trim()); });
  urlInput.addEventListener('paste', function () { setTimeout(function () { detect(urlInput.value.trim()); }, 50); });

  pasteBtn.addEventListener('click', function () {
    if (navigator.clipboard && navigator.clipboard.readText) {
      navigator.clipboard.readText().then(function (t) {
        if (t) { urlInput.value = t.trim(); detect(urlInput.value); urlInput.focus(); }
      }).catch(function () { urlInput.focus(); });
    } else { urlInput.focus(); }
  });

  document.querySelectorAll('#modeSeg button').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('#modeSeg button').forEach(function (x) { x.classList.remove('active'); });
      b.classList.add('active');
      mode = b.dataset.mode;
      qualitySel.style.display = mode === 'audio' ? 'none' : '';
    });
  });

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  fetchBtn.addEventListener('click', function () {
    var url = urlInput.value.trim();
    if (!url) { showStatus('Please paste a video link first.', true); urlInput.focus(); return; }
    hideResult();
    fetchBtn.disabled = true;
    fetchBtn.textContent = 'Fetching…';
    showStatus('Contacting the download service… this can take 10–20 seconds.');

    fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ url: url, mode: mode, quality: qualitySel.value })
    })
    .then(function (r) { return r.json().catch(function () { throw new Error('bad-response'); }); })
    .then(function (j) {
      fetchBtn.disabled = false;
      fetchBtn.textContent = 'Get Download Link →';
      if (!j.ok) { showStatus(j.error || 'Something went wrong. Please try again.', true); return; }
      statusEl.hidden = true;
      resultEl.hidden = false;

      if (j.status === 'picker' && j.picker && j.picker.length) {
        var html = '<div class="pick">';
        j.picker.forEach(function (p, i) {
          html += '<a href="' + esc(p.url) + '" download target="_blank" rel="noopener">'
            + (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="">' : '')
            + 'Download ' + (p.type === 'photo' ? 'photo' : 'video') + ' ' + (i + 1) + '</a>';
        });
        html += '</div><p class="expire">Links expire in a few minutes — download right away.</p>';
        resultEl.innerHTML = html;
        return;
      }

      var label = mode === 'audio' ? 'Download MP3 Audio' : 'Download Video';
      resultEl.innerHTML =
        '<a class="dl" href="' + esc(j.url) + '" download="' + esc(j.filename || '') + '" target="_blank" rel="noopener">⬇️ '
        + label + '<small>' + esc(j.filename || '') + '</small></a>'
        + '<p class="expire">This link expires in a few minutes — tap Download right away.</p>';
    })
    .catch(function () {
      fetchBtn.disabled = false;
      fetchBtn.textContent = 'Get Download Link →';
      showStatus('Could not reach the server. Check your connection and try again.', true);
    });
  });

  urlInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') fetchBtn.click(); });
})();
