<?php
/**
 * Diagnostika kamier (/ar/?kamery=1): vypíše objektívy, ktoré prehliadač ponúka,
 * ukáže náhľad každého a odkaz na AR s vybraným objektívom (?objektiv=).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ar_url = ars_ar_page_url();
?><!doctype html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title>Objektívy kamery</title>
<style>
*{box-sizing:border-box}
body{margin:0;font:15px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#0d0d0f;color:#f2f2f2;padding:16px 16px calc(24px + env(safe-area-inset-bottom))}
h1{font-size:20px;margin:4px 0 6px}
p.sub{margin:0 0 14px;color:#a3a3a3;font-size:14px}
button,.btn{appearance:none;border:0;border-radius:12px;padding:12px 14px;font:inherit;font-weight:600;background:#fff;color:#111;cursor:pointer;text-decoration:none;display:inline-block;text-align:center}
.btn--ghost{background:rgba(255,255,255,.12);color:#fff}
#prev{width:100%;aspect-ratio:3/4;background:#000;border-radius:14px;object-fit:cover;display:block;margin:0 0 12px}
.lens{background:rgba(255,255,255,.07);border-radius:14px;padding:12px;margin:0 0 10px}
.lens.is-on{outline:2px solid #fff}
.lens b{display:block;font-size:15px}
.lens small{display:block;color:#a3a3a3;margin:2px 0 10px;word-break:break-all}
.lens .row{display:flex;gap:8px}
.lens .row>*{flex:1}
#info{font:12px/1.5 ui-monospace,Menlo,monospace;color:#cfcfcf;background:rgba(255,255,255,.06);border-radius:12px;padding:10px;white-space:pre-wrap;margin:0 0 12px;display:none}
#err{color:#ff8a7a}
</style>
</head>
<body>
<h1>Objektívy kamery</h1>
<p class="sub">Test pre iPhone a Android: aké kamery prehliadač ponúka a ako vyzerá záber z každej.</p>
<video id="prev" playsinline muted autoplay></video>
<pre id="info"></pre>
<p id="err"></p>
<button id="go">Povoliť kameru a nájsť objektívy</button>
<div id="list" style="margin-top:14px"></div>
<p class="sub" style="margin-top:16px">„Skúsiť AR“ otvorí galériu s týmto objektívom. Ak sa video nesprávne prekrýva s dielom alebo poskakuje, objektív sa na AR nehodí.</p>
<script>
(function () {
	var AR = <?php echo wp_json_encode( $ar_url ); ?>;
	var video = document.getElementById('prev'), info = document.getElementById('info'), err = document.getElementById('err'), list = document.getElementById('list');
	var stream = null;
	function stop() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } }
	function guess(label) {
		var l = label.toLowerCase();
		if (/ultra/.test(l)) return '0,5× (ultra široký)';
		if (/tele/.test(l)) return 'teleobjektív (2–5×)';
		if (/triple|dual/.test(l)) return 'kombinovaná – iOS prepína objektívy sám';
		if (/front|predn|user/.test(l)) return 'predná kamera';
		if (/back|rear|zadn|environment|\b0\b/.test(l)) return '1× (hlavný)';
		return '';
	}
	async function open(dev, el) {
		stop(); err.textContent = '';
		Array.prototype.forEach.call(list.children, function (c) { c.classList.remove('is-on'); });
		el.classList.add('is-on');
		try {
			stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { deviceId: { exact: dev.deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } } });
			video.srcObject = stream;
			var tr = stream.getVideoTracks()[0];
			var st = tr.getSettings ? tr.getSettings() : {};
			var caps = tr.getCapabilities ? tr.getCapabilities() : {};
			var lines = ['Kamera: ' + tr.label, 'Rozlíšenie: ' + (st.width || '?') + '×' + (st.height || '?') + (st.frameRate ? ' @ ' + Math.round(st.frameRate) + ' fps' : '')];
			if (caps.zoom) lines.push('Zoom podporovaný: ' + caps.zoom.min + '–' + caps.zoom.max + '× (teraz ' + (st.zoom || 1) + ')');
			else lines.push('Zoom: prehliadač ho nepodporuje');
			if (caps.focusMode) lines.push('Ostrenie: ' + caps.focusMode.join(', '));
			info.textContent = lines.join('\n'); info.style.display = 'block';
		} catch (e) {
			err.textContent = 'Túto kameru sa nepodarilo otvoriť: ' + (e && e.name ? e.name : e);
		}
	}
	document.getElementById('go').addEventListener('click', async function () {
		err.textContent = '';
		try {
			var s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
			s.getTracks().forEach(function (t) { t.stop(); });
			var cams = (await navigator.mediaDevices.enumerateDevices()).filter(function (d) { return d.kind === 'videoinput'; });
			list.innerHTML = '';
			if (!cams.length) { err.textContent = 'Prehliadač neponúka žiadnu kameru.'; return; }
			cams.forEach(function (d, i) {
				var label = d.label || ('Kamera ' + (i + 1));
				var el = document.createElement('div'); el.className = 'lens';
				el.innerHTML = '<b></b><small></small><div class="row"><button type="button">Náhľad</button><a class="btn btn--ghost">Skúsiť AR</a></div>';
				el.querySelector('b').textContent = label;
				el.querySelector('small').textContent = guess(label) || '—';
				el.querySelector('button').addEventListener('click', function () { open(d, el); });
				el.querySelector('a').href = AR + (AR.indexOf('?') < 0 ? '?' : '&') + 'objektiv=' + encodeURIComponent(label);
				list.appendChild(el);
			});
			document.getElementById('go').textContent = 'Načítať znova';
			var c = list.querySelector('.lens'); if (c) c.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		} catch (e) {
			err.textContent = 'Kamera nie je povolená alebo nedostupná (' + (e && e.name ? e.name : e) + '). Stránka musí bežať na https.';
		}
	});
})();
</script>
</body>
</html>
