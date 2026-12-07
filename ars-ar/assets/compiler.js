/* Kompilácia rozpoznávania priamo v prehliadači administrátora. */
const cfg = window.ARS_AR_COMPILE;
const btn = document.getElementById('ars-ar-compile');
const progress = document.querySelector('.ars-ar-progress');
const bar = document.querySelector('.ars-ar-progress__bar');
const label = document.querySelector('.ars-ar-progress__label');

function loadImage(url) {
	return new Promise((resolve, reject) => {
		const img = new Image();
		img.crossOrigin = 'anonymous';
		img.onload = () => resolve(img);
		img.onerror = () => reject(new Error('Nepodarilo sa načítať obrázok: ' + url));
		img.src = url;
	});
}

function setProgress(p, text) {
	bar.style.width = Math.max(2, Math.min(100, p)) + '%';
	if (text) label.textContent = text;
}

async function compile() {
	if (!cfg || !cfg.works.length) return;
	btn.disabled = true;
	progress.hidden = false;
	window.onbeforeunload = () => 'Rozpoznávanie sa ešte pripravuje.';

	try {
		setProgress(1, 'Načítavam knižnicu…');
		await import(cfg.mindar);
		const Compiler = window.MINDAR.IMAGE.Compiler;

		setProgress(3, 'Načítavam fotky diel…');
		const images = [];
		for (const w of cfg.works) images.push(await loadImage(w.image));

		const compiler = new Compiler();
		await compiler.compileImageTargets(images, (p) => {
			setProgress(5 + p * 0.9, 'Analyzujem diela… ' + Math.round(p) + ' %');
		});

		setProgress(96, 'Ukladám…');
		const data = compiler.exportData();
		const form = new FormData();
		form.append('action', 'ars_ar_save_targets');
		form.append('nonce', cfg.nonce);
		form.append('hash', cfg.hash);
		form.append('works', JSON.stringify(cfg.works.map((w) => w.id)));
		// Počet bodov, ktoré sa dajú sledovať – ukazovateľ kvality fotky diela.
		form.append('quality', JSON.stringify((compiler.data || []).map((d) => {
			try { return d.trackingData[0].points.length; } catch (e) { return 0; }
		})));
		form.append('mind', new Blob([data], { type: 'application/octet-stream' }), 'targets.mind');

		const res = await fetch(cfg.ajax, { method: 'POST', body: form, credentials: 'same-origin' });
		const json = await res.json().catch(() => null);
		if (!json || !json.success) throw new Error((json && json.data) || 'Server odpovedal chybou (' + res.status + ').');

		setProgress(100, 'Hotovo. Rozpoznávanie ' + json.data.count + ' diel je naživo.');
		window.onbeforeunload = null;
		setTimeout(() => location.replace(location.href.replace(/&autostart=1/, '')), 1200);
	} catch (err) {
		window.onbeforeunload = null;
		console.error(err);
		label.textContent = 'Chyba: ' + err.message;
		label.classList.add('is-error');
		btn.disabled = false;
	}
}

if (btn) {
	btn.addEventListener('click', compile);
	if (cfg && cfg.autostart) compile();
}
