import * as THREE from 'three';
import { MindARThree } from 'mindar-image-three';

// Verzia z adresy tohto súboru sa prenesie aj na chroma.js, aby sa po aktualizácii pluginu nenačítala stará verzia z cache.
const { applyChroma } = await import(new URL('./chroma.js' + new URL(import.meta.url).search, import.meta.url).href);

const cfg = window.ARS_AR || {};
const $ = (sel) => document.querySelector(sel);

/* ---------- Štatistiky ---------- */

const session = (() => {
	try {
		let id = sessionStorage.getItem('ars_ar_s');
		if (!id) {
			id = Array.from(crypto.getRandomValues(new Uint8Array(8)), (b) => b.toString(16).padStart(2, '0')).join('');
			sessionStorage.setItem('ars_ar_s', id);
		}
		return id;
	} catch (e) {
		return Array.from({ length: 16 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
	}
})();

function track(event, data = {}, beacon = false) {
	if (!cfg.track || !cfg.api) return;
	const body = JSON.stringify({ s: session, events: [{ e: event, ...data }] });
	try {
		if (beacon && navigator.sendBeacon) {
			navigator.sendBeacon(cfg.api, new Blob([body], { type: 'application/json' }));
			return;
		}
		fetch(cfg.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, keepalive: true }).catch(() => {});
	} catch (e) { /* štatistiky nesmú zhodiť zážitok */ }
}

track('visit');

/* ---------- Obrazovky ---------- */

function show(name) {
	document.querySelectorAll('[data-screen]').forEach((el) => el.classList.toggle('is-visible', el.dataset.screen === name));
}

function fail(message) {
	$('.error__text').textContent = message;
	show('error');
}

function cameraError(err) {
	const ua = navigator.userAgent;
	if (/FBAN|FBAV|Instagram|Messenger|TikTok|Line\//i.test(ua)) {
		return 'Aplikácie ako Instagram či Facebook nepovoľujú kameru vo vstavanom prehliadači. Otvor túto stránku v Safari alebo Chrome (menu ••• → Otvoriť v prehliadači).';
	}
	if (!window.isSecureContext) return 'Stránka musí bežať cez zabezpečené pripojenie (https).';
	if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return 'Tento prehliadač nepodporuje kameru. Skús aktuálne Safari alebo Chrome.';
	if (err && err.name === 'NotAllowedError') {
		return /iPhone|iPad/i.test(ua)
			? 'Prístup ku kamere je zakázaný. Povoľ ho v Nastavenia → Safari → Kamera, alebo ťukni na „aA“ v adresnom riadku → Nastavenia webu.'
			: 'Prístup ku kamere je zakázaný. Povoľ ho cez ikonu zámku vedľa adresy stránky a načítaj ju znova.';
	}
	if (err && (err.name === 'NotFoundError' || err.name === 'OverconstrainedError')) return 'Nenašla sa žiadna kamera.';
	if (err && err.name === 'NotReadableError') return 'Kameru práve používa iná aplikácia. Zatvor ju a skús znova.';
	return 'Niečo sa pokazilo pri spúšťaní kamery. Skús stránku načítať znova.';
}

/* ---------- Video ---------- */

// Jeden spoločný prehrávač: iOS povolí prehrávanie len prvku, ktorý sa „odomkol“ dotykom.
const video = document.createElement('video');
video.setAttribute('playsinline', '');
video.setAttribute('webkit-playsinline', '');
video.crossOrigin = 'anonymous';
video.preload = 'auto';
video.muted = true;

const texture = new THREE.VideoTexture(video);
texture.encoding = THREE.sRGBEncoding;
texture.minFilter = THREE.LinearFilter;
texture.magFilter = THREE.LinearFilter;
texture.generateMipmaps = false;

let soundOn = !!cfg.sound;
let current = null;       // index aktuálneho diela
let watchStart = 0;
let watched = 0;
let completed = false;

const hud = $('[data-hud]');
const buffering = $('[data-buffering]');

function updateSoundButton() {
	document.body.classList.toggle('is-muted', !soundOn);
}

function unlockVideo() {
	// Volá sa priamo z dotyku na tlačidlo – odomkne prehrávanie aj so zvukom.
	const first = cfg.works.find(Boolean);
	if (!first) return;
	video.src = first.video;
	video.dataset.index = String(cfg.works.indexOf(first));
	video.muted = !soundOn;
	const p = video.play();
	if (p && p.then) p.then(() => { if (current === null) video.pause(); }).catch(() => { soundOn = false; video.muted = true; updateSoundButton(); });
}

function playWork(index) {
	const work = cfg.works[index];
	if (!work) return;
	if (video.dataset.index !== String(index)) {
		video.src = work.video;
		video.dataset.index = String(index);
		completed = false;
	} else if (video.ended) {
		video.currentTime = 0;
		completed = false;
	}
	video.loop = !!work.loop;
	video.muted = !soundOn;
	const p = video.play();
	if (p && p.catch) {
		p.catch(() => {
			// Prehliadač nepustil zvuk – skúsime potichu.
			soundOn = false;
			updateSoundButton();
			video.muted = true;
			video.play().catch(() => {});
		});
	}
	watchStart = performance.now();
}

function stopWork(beacon = false) {
	if (current === null) return;
	const work = cfg.works[current];
	if (watchStart) watched += (performance.now() - watchStart) / 1000;
	watchStart = 0;
	video.pause();
	if (work && watched >= 0.5) {
		track('view', { w: work.id, sec: Math.round(watched * 10) / 10, done: completed ? 1 : 0 }, beacon);
	}
	watched = 0;
}

video.addEventListener('ended', () => { completed = true; });
video.addEventListener('timeupdate', () => {
	if (video.duration && video.currentTime >= video.duration - 0.4) completed = true;
});
video.addEventListener('waiting', () => { if (current !== null) buffering.hidden = false; });
video.addEventListener('playing', () => { buffering.hidden = true; });
video.addEventListener('pause', () => { buffering.hidden = true; });

/* ---------- AR ---------- */

let mindar = null;

/*
 * Stabilizácia polohy diela (One Euro filter). Vlastný filter namiesto vstavaného v MindAR,
 * lebo ten filtruje posun aj otočenie rovnakými číslami, hoci majú úplne iné jednotky –
 * buď sa preto video chvelo, alebo zaostávalo. Tu sa posun (v šírkach diela) a otočenie
 * filtrujú zvlášť. minCutoff = pokoj (nižšie = menej chvenia), beta = reakcia na pohyb (vyššie = menšie oneskorenie).
 */
const tuning = { minCutoff: 1, beta: 2, ...(cfg.tracking || {}) };

class OneEuro {
	constructor(size) { this.size = size; this.reset(); }
	reset() { this.x = null; this.dx = null; this.t = 0; }
	static alpha(dt, cutoff) { const r = 2 * Math.PI * cutoff * dt; return r / (r + 1); }
	filter(values, t) {
		if (!this.x) {
			this.x = values.slice();
			this.dx = values.map(() => 0);
			this.t = t;
			return this.x;
		}
		const dt = Math.max(1e-3, t - this.t);
		this.t = t;
		const ad = OneEuro.alpha(dt, 1);
		let speed = 0;
		for (let i = 0; i < this.size; i++) {
			this.dx[i] += ad * ((values[i] - this.x[i]) / dt - this.dx[i]);
			speed += this.dx[i] * this.dx[i];
		}
		// Jedna spoločná rýchlosť pre celý vektor, aby sa osi nerozchádzali.
		const a = OneEuro.alpha(dt, tuning.minCutoff + tuning.beta * Math.sqrt(speed));
		for (let i = 0; i < this.size; i++) this.x[i] += a * (values[i] - this.x[i]);
		return this.x;
	}
}

let trackUpdates = 0;

async function start() {
	show('loading');
	unlockVideo();

	// Najprv si overíme kameru sami, aby sme vedeli ukázať zrozumiteľnú chybu.
	try {
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) throw new Error('unsupported');
		const test = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
		test.getTracks().forEach((t) => t.stop());
	} catch (err) {
		fail(cameraError(err));
		return;
	}

	try {
		mindar = new MindARThree({
			container: $('#ar'),
			imageTargetSrc: cfg.targets,
			maxTrack: 1,
			uiLoading: 'no',
			uiScanning: 'no',
			uiError: 'no',
			// Vstavané vyhladzovanie MindAR vypneme, stabilizuje sa nižšie.
			filterMinCF: 10000,
			filterBeta: 0,
			warmupTolerance: 3,
			missTolerance: 8,
		});
	} catch (err) {
		fail('Nepodarilo sa pripraviť rozpoznávanie. Skús stránku načítať znova.');
		return;
	}

	const { renderer, scene, camera } = mindar;
	// Retina rozlíšenie (3×) zbytočne berie výkon rozpoznávaniu, ktoré beží v tom istom prehliadači.
	renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5));

	cfg.works.forEach((work, index) => {
		if (!work) return;
		const anchor = mindar.addAnchor(index);
		const sc = work.scene || {};
		const height = sc.fit === 'video' && sc.va ? sc.va : work.aspect;
		const material = new THREE.MeshBasicMaterial({ map: texture, transparent: true, opacity: 0, side: THREE.DoubleSide });
		if (work.chroma && work.chroma.on) applyChroma(material, work.chroma);
		const plane = new THREE.Mesh(new THREE.PlaneGeometry(1, height), material);
		const deg = Math.PI / 180;
		const [px = 0, py = 0, pz = 0] = sc.p || [];
		const [rx = 0, ry = 0, rz = 0] = sc.r || [];
		const [sx = 1, sy = 1] = sc.s || [];
		plane.position.set(px, py, pz);
		plane.rotation.set(rx * deg, ry * deg, rz * deg);
		plane.scale.set(sx, sy, 1);
		// Stabilizovaný „držiak“ – MindAR zapisuje surovú polohu do anchor.group, video visí na holderi.
		const holder = new THREE.Group();
		holder.visible = false;
		holder.add(plane);
		scene.add(holder);
		const posFilter = new OneEuro(3);
		const rotFilter = new OneEuro(4);
		const p = new THREE.Vector3();
		const q = new THREE.Quaternion();
		const sc3 = new THREE.Vector3();
		const qPrev = new THREE.Quaternion();
		anchor.onTargetUpdate = () => {
			holder.visible = anchor.group.visible;
			if (!anchor.group.visible) return;
			trackUpdates++;
			anchor.group.matrix.decompose(p, q, sc3);
			const unit = sc3.x || 1;
			if (q.dot(qPrev) < 0) q.set(-q.x, -q.y, -q.z, -q.w); // rovnaké otočenie, kratšia cesta
			const t = performance.now() / 1000;
			const fp = posFilter.filter([p.x / unit, p.y / unit, p.z / unit], t);
			const fq = rotFilter.filter([q.x, q.y, q.z, q.w], t);
			holder.position.set(fp[0] * unit, fp[1] * unit, fp[2] * unit);
			holder.quaternion.set(fq[0], fq[1], fq[2], fq[3]).normalize();
			holder.scale.copy(sc3);
			qPrev.copy(holder.quaternion);
		};

		anchor.onTargetFound = () => {
			posFilter.reset();
			rotFilter.reset();
			qPrev.set(0, 0, 0, 1);
			current = index;
			plane.material.opacity = 0;
			playWork(index);
			showHud(work);
			track('found', { w: work.id });
			document.body.classList.add('is-tracking');
		};
		anchor.onTargetLost = () => {
			holder.visible = false;
			stopWork();
			current = null;
			document.body.classList.remove('is-tracking');
			hideHud();
		};
		anchor.plane = plane;
	});

	try {
		await mindar.start();
	} catch (err) {
		fail(cameraError(err));
		return;
	}

	track('start');
	show('scan');
	if (new URLSearchParams(location.search).has('ladenie')) tuningPanel();

	renderer.setAnimationLoop(() => {
		// Video plynulo „vystúpi“ z diela až keď má prvý snímok.
		mindar.anchors.forEach((a) => {
			if (!a.plane) return;
			const target = a.targetIndex === current && video.readyState >= 2 ? 1 : 0;
			a.plane.material.opacity += (target - a.plane.material.opacity) * 0.18;
		});
		renderer.render(scene, camera);
	});
}

/* ---------- HUD ---------- */

let hideTimer = null;

function showHud(work) {
	clearTimeout(hideTimer);
	$('[data-title]').textContent = work.title;
	const link = $('[data-link]');
	if (work.link) {
		link.href = work.link;
		link.textContent = work.linkText;
		link.hidden = false;
	} else {
		link.hidden = true;
	}
	hud.hidden = false;
	requestAnimationFrame(() => hud.classList.add('is-visible'));
}

function hideHud() {
	// Odkaz nechávame chvíľu viditeľný, aby sa naň dalo ťuknúť aj po odvrátení mobilu.
	clearTimeout(hideTimer);
	hideTimer = setTimeout(() => {
		hud.classList.remove('is-visible');
		setTimeout(() => { if (!hud.classList.contains('is-visible')) hud.hidden = true; }, 300);
	}, 4000);
}

/* ---------- Ovládanie ---------- */

document.addEventListener('click', (e) => {
	const action = e.target.closest('[data-action]')?.dataset.action;
	if (action === 'start') start();
	if (action === 'reload') location.reload();
	if (action === 'sound') {
		soundOn = !soundOn;
		video.muted = !soundOn;
		updateSoundButton();
		if (current !== null && video.paused) video.play().catch(() => {});
	}
});

updateSoundButton();

document.addEventListener('visibilitychange', () => {
	if (document.hidden) stopWork(true);
	else if (current !== null) playWork(current);
});
window.addEventListener('pagehide', () => stopWork(true));

/* ---------- Režim ladenia: /ar/?ladenie=1 ---------- */

function tuningPanel() {
	const box = document.createElement('div');
	box.className = 'tuning';
	box.innerHTML = `
		<strong>Ladenie sledovania</strong>
		<label>Pokoj (menej chvenia ←) <output data-o="minCutoff"></output>
			<input type="range" min="0.05" max="5" step="0.05" data-t="minCutoff"></label>
		<label>Reakcia na pohyb (→ menšie oneskorenie) <output data-o="beta"></output>
			<input type="range" min="0" max="20" step="0.1" data-t="beta"></label>
		<p data-fps></p>
		<p class="tuning__note">Nájdené hodnoty zadaj v adminovi: AR Galéria → Nastavenia → Sledovanie diela → Vlastné.</p>`;
	document.body.appendChild(box);
	box.querySelectorAll('[data-t]').forEach((el) => {
		const k = el.dataset.t;
		el.value = tuning[k];
		box.querySelector(`[data-o="${k}"]`).textContent = tuning[k];
		el.addEventListener('input', () => {
			tuning[k] = parseFloat(el.value);
			box.querySelector(`[data-o="${k}"]`).textContent = el.value;
		});
	});
	let last = trackUpdates;
	setInterval(() => {
		box.querySelector('[data-fps]').textContent = `Rozpoznávanie: ${trackUpdates - last} snímok/s (pod 15 už video viditeľne poskakuje)`;
		last = trackUpdates;
	}, 1000);
}
