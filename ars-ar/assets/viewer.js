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
captureCamera(); // čo najskôr, ešte pred načítaním enginu

/* ---------- Obrazovky ---------- */

function show(name) {
	document.querySelectorAll('[data-screen]').forEach((el) => el.classList.toggle('is-visible', el.dataset.screen === name));
	if (name === 'scan') waitCameraControls();
}

/* ---------- Zoom a ostrenie kamery ---------- */

let camTrack = null;
let camControlsDone = false;

/** Zachytí video stopu, ktorú si vyžiada engine (aj 8th Wall), aby sme mohli meniť zoom a ostrenie. */
function captureCamera() {
	const md = navigator.mediaDevices;
	if (!md || !md.getUserMedia || md.__arsCap) return;
	const orig = md.getUserMedia.bind(md);
	md.getUserMedia = async (c) => {
		const s = await orig(c);
		if (c && c.video) {
			const t = s.getVideoTracks()[0];
			if (t) camTrack = t;
		}
		return s;
	};
	md.__arsCap = true;
	// 8th Wall na iOS si môže uložiť getUserMedia skôr – stream zachytíme aj pri priradení do <video>.
	try {
		const desc = Object.getOwnPropertyDescriptor(HTMLMediaElement.prototype, 'srcObject');
		if (desc && desc.set && !HTMLMediaElement.prototype.__arsCap) {
			Object.defineProperty(HTMLMediaElement.prototype, 'srcObject', {
				configurable: true,
				enumerable: desc.enumerable,
				get() { return desc.get.call(this); },
				set(v) {
					try {
						const t = v && v.getVideoTracks && v.getVideoTracks()[0];
						if (t) camTrack = t;
					} catch (e) { /* nič */ }
					desc.set.call(this, v);
				},
			});
			HTMLMediaElement.prototype.__arsCap = true;
		}
	} catch (e) { /* nepodporované */ }
}

function liveTrack() {
	if (camTrack && camTrack.readyState === 'live') return camTrack;
	// Záloha: nájdi živú kameru v ľubovoľnom <video> na stránke.
	for (const v of document.querySelectorAll('video')) {
		const so = v.srcObject;
		const t = so && so.getVideoTracks && so.getVideoTracks().find((x) => x.readyState === 'live');
		if (t) {
			camTrack = t;
			return t;
		}
	}
	return null;
}

async function setZoom(z) {
	const t = liveTrack();
	if (!t) return;
	try { await t.applyConstraints({ advanced: [{ zoom: z }] }); } catch (e) { /* nepodporované */ }
}

/** Engine si kameru niekedy vyžiada až po zobrazení skenovania – skúšame, kým nie je živá. */
function waitCameraControls(n = 0) {
	if (camControlsDone) return;
	if (liveTrack()) {
		setTimeout(initCameraControls, 400); // chvíľu počkať, kým sa kamera rozbehne (iOS dovtedy hlási málo možností)
		return;
	}
	if (n < 40) setTimeout(() => waitCameraControls(n + 1), 500);
	else if (new URLSearchParams(location.search).has('zoom')) zoomNote('Zoom: nenašiel som kameru, ktorú používa AR.');
}

function zoomNote(text) {
	const d = document.createElement('div');
	d.className = 'zoomnote';
	d.textContent = text;
	document.body.appendChild(d);
}

function initCameraControls() {
	if (camControlsDone) return;
	const t = liveTrack();
	if (!t) return waitCameraControls();
	camControlsDone = true;
	const caps = t.getCapabilities ? t.getCapabilities() : {};
	const qs = new URLSearchParams(location.search);
	const stage = document.getElementById('ar') || document.body;

	// Ťuknutie = zaostriť na miesto (kde to telefón dovolí).
	if (caps.focusMode || caps.pointsOfInterest) {
		let back = null;
		stage.addEventListener('click', async (ev) => {
			const tr = liveTrack();
			if (!tr || ev.target.closest('button, a')) return;
			const x = ev.clientX / innerWidth, y = ev.clientY / innerHeight;
			const c = { pointsOfInterest: [{ x, y }] };
			if (caps.focusMode && caps.focusMode.includes('single-shot')) c.focusMode = 'single-shot';
			try { await tr.applyConstraints({ advanced: [c] }); } catch (e) { /* nič */ }
			const ring = document.createElement('div');
			ring.className = 'focus-ring';
			ring.style.left = ev.clientX + 'px';
			ring.style.top = ev.clientY + 'px';
			document.body.appendChild(ring);
			setTimeout(() => ring.remove(), 900);
			// Po chvíli späť na plynulé ostrenie, aby kamera sledovala dielo.
			clearTimeout(back);
			if (caps.focusMode && caps.focusMode.includes('continuous')) {
				back = setTimeout(() => { const tt = liveTrack(); if (tt) tt.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {}); }, 4000);
			}
		});
	}

	if (!caps.zoom || !(caps.zoom.max > caps.zoom.min)) {
		if (qs.has('zoom')) zoomNote('Zoom: kamera „' + (t.label || '?') + '“ ho v AR nehlási' + (caps.zoom ? ' (' + caps.zoom.min + '–' + caps.zoom.max + ')' : '') + '.');
		return;
	}
	const zMin = caps.zoom.min, zMax = Math.min(caps.zoom.max, 10);
	const clamp = (z) => Math.max(zMin, Math.min(zMax, z));
	let zoom = clamp(parseFloat(qs.get('zoom')) > 1 ? parseFloat(qs.get('zoom')) : (cfg.zoom || 1));
	if (zoom !== 1) setZoom(zoom);
	if (!cfg.zoomUi && !qs.has('zoom')) return;

	const box = document.createElement('div');
	box.className = 'zoomctl';
	const steps = [1, 2, 3, 5].filter((z) => z >= zMin && z <= zMax);
	const mark = () => box.querySelectorAll('button').forEach((b) => b.classList.toggle('is-on', Math.abs(parseFloat(b.dataset.z) - zoom) < 0.05));
	steps.forEach((z) => {
		const b = document.createElement('button');
		b.type = 'button';
		b.dataset.z = z;
		b.textContent = z + '×';
		b.addEventListener('click', (ev) => { ev.stopPropagation(); zoom = z; setZoom(z); mark(); label(); });
		box.appendChild(b);
	});
	const lab = document.createElement('span');
	box.appendChild(lab);
	const label = () => { lab.textContent = steps.some((z) => Math.abs(z - zoom) < 0.05) ? '' : zoom.toFixed(1) + '×'; };
	document.body.appendChild(box);
	mark();
	label();

	// Približovanie dvoma prstami.
	let pinch = null;
	const dist = (e) => Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY);
	addEventListener('touchstart', (e) => { if (e.touches.length === 2) pinch = { d: dist(e), z: zoom }; }, { passive: true });
	addEventListener('touchmove', (e) => {
		if (!pinch || e.touches.length !== 2) return;
		zoom = clamp(pinch.z * dist(e) / pinch.d);
		setZoom(zoom);
		mark();
		label();
	}, { passive: true });
	addEventListener('touchend', (e) => { if (e.touches.length < 2) pinch = null; }, { passive: true });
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

// Hlasitosť hlavného videa. iPhone ignoruje video.volume, preto pri hlasitosti pod 100 %
// ide zvuk cez Web Audio (GainNode). Pri 100 % ostáva obyčajné prehrávanie.
let audioCtx = null;
let gainNode = null;
function unlockAudio() {
	try {
		if (!audioCtx) {
			const AC = window.AudioContext || window.webkitAudioContext;
			if (!AC) return;
			audioCtx = new AC();
		}
		if (audioCtx.state === 'suspended') audioCtx.resume();
	} catch (e) { /* bez Web Audio */ }
}
function setVolume(work) {
	const v = work && work.volume != null ? Math.max(0, Math.min(100, +work.volume)) / 100 : 1;
	if (v < 1 && audioCtx && !gainNode) {
		try {
			const src = audioCtx.createMediaElementSource(video);
			gainNode = audioCtx.createGain();
			src.connect(gainNode).connect(audioCtx.destination);
		} catch (e) { gainNode = null; }
	}
	if (gainNode) gainNode.gain.value = v;
	else try { video.volume = v; } catch (e) { /* iOS */ }
}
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
	const first = cfg.works.find((w) => w && w.video);
	if (!first) return;
	video.src = first.video;
	video.dataset.index = String(cfg.works.indexOf(first));
	video.muted = !soundOn;
	unlockAudio();
	const p = video.play();
	if (p && p.then) p.then(() => { if (current === null) video.pause(); }).catch(() => { soundOn = false; video.muted = true; updateSoundButton(); });
}

let mainTimer = null;
function playWork(index, delayed = false) {
	const work = cfg.works[index];
	if (!work) return;
	if (!delayed) startLayers(index);
	clearTimeout(mainTimer);
	if (!work.video) return;
	const main = workLayers(work).find((l) => l.main);
	if (main && main.start > 0 && !delayed) {
		// Hlavné video s oneskorením: prehrávač pripravíme hneď, spustíme neskôr.
		if (video.dataset.index !== String(index)) {
			video.src = work.video;
			video.dataset.index = String(index);
		}
		video.pause();
		video.currentTime = 0;
		completed = false;
		mainTimer = setTimeout(() => { if (current === index) playWork(index, true); }, main.start * 1000);
		return;
	}
	if (video.dataset.index !== String(index)) {
		video.src = work.video;
		video.dataset.index = String(index);
		completed = false;
	} else if (video.ended) {
		video.currentTime = 0;
		completed = false;
	}
	video.loop = !!work.loop;
	setVolume(work);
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
	clearTimeout(mainTimer);
	stopLayers(current);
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
 * Synchronizácia pozadia: rozpoznanie snímky trvá ~0,1–0,3 s. Kým je hotové, živý obraz z kamery
 * je už inde, a preto video na diele „dobieha“. Počas sledovania preto ukazujeme presne tú snímku,
 * z ktorej sa poloha vypočítala – obraz aj video sú vždy spolu (celé o zlomok sekundy oneskorené).
 */
const bgSync = { show() {}, hide() {} };

function syncBackground() {
	const live = mindar.video;
	const loader = mindar.controller && mindar.controller.inputLoader;
	if (!live || !loader || !loader.loadInput) return;
	const make = () => {
		const c = document.createElement('canvas');
		c.style.position = 'absolute';
		c.style.zIndex = '-1';
		c.style.visibility = 'hidden';
		c.style.pointerEvents = 'none';
		live.parentNode.insertBefore(c, live.nextSibling);
		return c;
	};
	const canvases = [make(), make()];
	let pending = 0; // do tohto plátna sa kreslí práve spracúvaná snímka
	let shown = -1;
	let active = false;
	const original = loader.loadInput.bind(loader);
	loader.loadInput = (input) => {
		const c = canvases[pending];
		const w = live.videoWidth;
		const h = live.videoHeight;
		if (w && h) {
			if (c.width !== w || c.height !== h) { c.width = w; c.height = h; }
			c.getContext('2d').drawImage(live, 0, 0, w, h);
		}
		return original(input);
	};
	bgSync.show = () => {
		// Snímka, z ktorej je táto poloha, je v „pending“ – zobrazíme ju a ďalšia sa kreslí do druhého plátna.
		const c = canvases[pending];
		['top', 'left', 'width', 'height'].forEach((k) => { c.style[k] = live.style[k]; });
		c.style.visibility = 'visible';
		if (shown >= 0 && shown !== pending) canvases[shown].style.visibility = 'hidden';
		shown = pending;
		pending = 1 - pending;
		active = true;
	};
	bgSync.hide = () => {
		if (!active) return;
		canvases.forEach((c) => { c.style.visibility = 'hidden'; });
		shown = -1;
		active = false;
	};
}

/* ---------- Kamera: lepšie rozlíšenie a hlavný objektív ---------- */

const RESOLUTIONS = { sd: [640, 480], hd: [1280, 720], fhd: [1920, 1080] };
const cameraInfo = { label: '', size: '' };

/** Hlavná zadná kamera. Virtuálne kamery (Dual/Triple) prepínajú objektívy a rozbíjajú sledovanie. */
/** Skúšobne: ?objektiv=Telephoto → kamera, ktorej názov obsahuje daný text (napr. z /ar/?kamery=1). */
const LENS = (new URLSearchParams(location.search).get('objektiv') || '').trim().toLowerCase();

async function pickLens() {
	try {
		const cams = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput' && d.label);
		const exact = cams.find((d) => d.label.toLowerCase() === LENS);
		const hit = exact || cams.find((d) => d.label.toLowerCase().includes(LENS));
		return hit ? hit.deviceId : null;
	} catch (e) {
		return null;
	}
}

/** Pre všetky enginy: každá požiadavka na kameru dostane vybraný objektív. */
async function forceLens() {
	const id = await pickLens();
	if (!id) return;
	const original = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
	navigator.mediaDevices.getUserMedia = (constraints) => {
		if (!constraints || !constraints.video) return original(constraints);
		const video = { ...(typeof constraints.video === 'object' ? constraints.video : {}) };
		delete video.facingMode;
		video.deviceId = { exact: id };
		return original({ ...constraints, video }).catch(() => original(constraints));
	};
}

async function pickBackCamera() {
	if (LENS) return pickLens();
	try {
		const cams = (await navigator.mediaDevices.enumerateDevices()).filter((d) => d.kind === 'videoinput' && d.label);
		const back = cams.filter((d) => /back|rear|environment|zadn|zadný|rück|arrière|trasera/i.test(d.label));
		if (back.length < 2) return null;
		const avoid = /ultra|wide.?angle|širok|dual|triple|duál|trojit|tele|macro|depth|hĺbk/i;
		const main = back.filter((d) => !avoid.test(d.label));
		// Android: „camera2 0, facing back“ je spravidla hlavný snímač.
		main.sort((a, b) => (/\b0\b/.test(a.label) ? -1 : 0) - (/\b0\b/.test(b.label) ? -1 : 0));
		return main[0] ? main[0].deviceId : null;
	} catch (e) {
		return null;
	}
}

async function setupCamera() {
	const [w, h] = RESOLUTIONS[cfg.camera] || RESOLUTIONS.hd;
	const deviceId = await pickBackCamera();
	const original = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
	// MindAR si kameru vyžiada sám a bez rozlíšenia (prehliadač dá často len 640×480). Doplníme požiadavky.
	navigator.mediaDevices.getUserMedia = async (constraints) => {
		if (!constraints || !constraints.video) return original(constraints);
		const video = { ...(typeof constraints.video === 'object' ? constraints.video : {}) };
		Object.assign(video, { width: { ideal: w }, height: { ideal: h }, frameRate: { ideal: 30 } });
		if (deviceId && !video.deviceId) {
			delete video.facingMode;
			video.deviceId = { exact: deviceId };
		}
		let stream;
		try {
			stream = await original({ ...constraints, video });
		} catch (err) {
			stream = await original(constraints); // záložne pôvodná požiadavka
		}
		const track = stream.getVideoTracks()[0];
		if (track) {
			try {
				const caps = track.getCapabilities ? track.getCapabilities() : {};
				const advanced = [];
				if (caps.focusMode && caps.focusMode.includes('continuous')) advanced.push({ focusMode: 'continuous' });
				if (caps.exposureMode && caps.exposureMode.includes('continuous')) advanced.push({ exposureMode: 'continuous' });
				if (caps.whiteBalanceMode && caps.whiteBalanceMode.includes('continuous')) advanced.push({ whiteBalanceMode: 'continuous' });
				if (advanced.length) await track.applyConstraints({ advanced });
			} catch (e) { /* nepodporované – nevadí */ }
			const st = track.getSettings ? track.getSettings() : {};
			cameraInfo.label = track.label || '';
			cameraInfo.size = st.width ? `${st.width}×${st.height}` : '';
		}
		return stream;
	};
}

/*
 * Stabilizácia polohy diela (One Euro filter). Vlastný filter namiesto vstavaného v MindAR,
 * lebo ten filtruje posun aj otočenie rovnakými číslami, hoci majú úplne iné jednotky –
 * buď sa preto video chvelo, alebo zaostávalo. Tu sa posun (v šírkach diela) a otočenie
 * filtrujú zvlášť. minCutoff = pokoj (nižšie = menej chvenia), beta = reakcia na pohyb (vyššie = menšie oneskorenie).
 */
const tuning = { minCutoff: 1, beta: 2, snap: 150, ...(cfg.tracking || {}) };
// Rozpoznávanie spracúva obraz najviac v tomto rozlíšení (dlhšia strana), zobrazuje sa v plnom.
window.ARS_AR_PROC = Math.max(320, parseInt(new URLSearchParams(location.search).get('spracovanie'), 10) || cfg.proc || 800);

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
		const ad = OneEuro.alpha(dt, 4);
		let speed = 0;
		let err = 0;
		for (let i = 0; i < this.size; i++) {
			const d = values[i] - this.x[i];
			this.dx[i] += ad * (d / dt - this.dx[i]);
			speed += this.dx[i] * this.dx[i];
			err += d * d;
		}
		// Jedna spoločná rýchlosť pre celý vektor, aby sa osi nerozchádzali.
		// „snap“: veľký rozdiel medzi meraním a zobrazením (skutočný pohyb, nie šum) sa dorovná hneď.
		const a = OneEuro.alpha(dt, tuning.minCutoff + tuning.beta * Math.sqrt(speed) + tuning.snap * Math.sqrt(err));
		for (let i = 0; i < this.size; i++) this.x[i] += a * (values[i] - this.x[i]);
		return this.x;
	}
}

let trackUpdates = 0;

const ENGINE = ['8thwall', 'mindar', 'tracear', 'encantar', 'apriltag'].includes(cfg.engine) ? cfg.engine : '8thwall';

/**
 * Okraj videa: plocha presahuje dielo na každej strane o EDGE_OVER (prekryje skutočný okraj
 * diela, ktorý by pri chvení presvital ako tmavá linka) a krajný pás EDGE_FADE sa plynulo stráca
 * (bez zúbkov). Oboje v % šírky diela; doladenie cez ?presah=0.5&prechod=0.4 (0 = vypnuté).
 */
const edgeParams = new URLSearchParams(location.search);
const edgeNum = (k, d) => {
	const v = parseFloat(edgeParams.get(k));
	return Number.isFinite(v) && v >= 0 ? Math.min(v, 10) / 100 : d;
};
const EDGE_OVER = edgeNum('presah', 0.005);
const EDGE_FADE = edgeNum('prechod', 0.004);
const EDGE_BLEED = 1 + 2 * EDGE_OVER;
const edgeMap = (() => {
	const n = 1024;
	const c = document.createElement('canvas');
	c.width = n;
	c.height = n;
	const g = c.getContext('2d');
	const img = g.createImageData(n, n);
	const band = Math.max(0.5, n * EDGE_FADE / EDGE_BLEED);
	for (let y = 0; y < n; y++) {
		for (let x = 0; x < n; x++) {
			const d = Math.min(x + 0.5, y + 0.5, n - x - 0.5, n - y - 0.5);
			const v = Math.round(255 * Math.min(1, Math.max(0, d / band)));
			const i = (y * n + x) * 4;
			img.data[i] = img.data[i + 1] = img.data[i + 2] = v;
			img.data[i + 3] = 255;
		}
	}
	g.putImageData(img, 0, 0);
	const t = new THREE.CanvasTexture(c);
	t.minFilter = THREE.LinearFilter;
	t.generateMipmaps = false;
	return t;
})();

function edgeGeometry(height) {
	return new THREE.PlaneGeometry(EDGE_BLEED, height * EDGE_BLEED);
}

/* ---------- Vrstvy diela ---------- */

/** Vrstvy diela; staré konfigurácie (jedno video + scéna) sa prevedú na jednu vrstvu. */
function workLayers(work) {
	if (Array.isArray(work.layers) && work.layers.length) return work.layers;
	const sc = work.scene || {};
	return [{ id: 'l0', type: 'video', url: work.video, main: true, fit: sc.fit === 'video' ? 'media' : 'target', ma: sc.va || 0, crop: [0, 0, 0, 0], p: sc.p, r: sc.r, s: sc.s, chroma: work.chroma, fade: true, loop: work.loop, start: 0 }];
}

// Médiá vedľajších vrstiev (hlavné video so zvukom ide cez zdieľaný prehrávač `video`).
const layerMedia = {};
function layerMedium(work, layer) {
	const key = work.id + ':' + layer.id;
	if (layerMedia[key]) return layerMedia[key];
	let m;
	if (layer.type === 'image') {
		const tex = new THREE.TextureLoader().load(layer.url, () => { m.ready = true; });
		tex.encoding = THREE.sRGBEncoding;
		m = { tex, ready: false, el: null };
	} else {
		const el = document.createElement('video');
		el.setAttribute('playsinline', '');
		el.setAttribute('webkit-playsinline', '');
		el.crossOrigin = 'anonymous';
		el.muted = true;
		el.preload = 'auto';
		el.loop = !!layer.loop;
		el.src = layer.url;
		const tex = new THREE.VideoTexture(el);
		tex.encoding = THREE.sRGBEncoding;
		tex.minFilter = THREE.LinearFilter;
		tex.generateMipmaps = false;
		m = { tex, el, get ready() { return el.readyState >= 2; } };
	}
	layerMedia[key] = m;
	return m;
}

/** Rovina vrstvy: výška podľa diela alebo média, orez cez UV. */
function layerGeometry(work, layer) {
	const [l = 0, t = 0, r = 0, b = 0] = layer.crop || [];
	const w = Math.max(0.05, 1 - l - r);
	const h = Math.max(0.05, 1 - t - b);
	const height = layer.fit === 'media' && layer.ma ? layer.ma * h / w : work.aspect;
	const g = edgeGeometry(height);
	const uv = g.attributes.uv;
	for (let i = 0; i < uv.count; i++) uv.setXY(i, l + uv.getX(i) * w, b + uv.getY(i) * h);
	uv.needsUpdate = true;
	return g;
}

/** Spoločné: skupina vrstiev pre dielo (umiestnenie z editora, chroma key). Šírka diela = 1. */
function makePlane(work) {
	const group = new THREE.Group();
	const deg = Math.PI / 180;
	workLayers(work).forEach((layer, i) => {
		const medium = layer.main ? { tex: texture, el: video, get ready() { return video.readyState >= 2; } } : layerMedium(work, layer);
		const material = new THREE.MeshBasicMaterial({ map: medium.tex, alphaMap: edgeMap, transparent: true, opacity: 0, side: THREE.DoubleSide, depthWrite: false });
		if (layer.chroma && layer.chroma.on) applyChroma(material, layer.chroma);
		const mesh = new THREE.Mesh(layerGeometry(work, layer), material);
		const [px = 0, py = 0, pz = 0] = layer.p || [];
		const [rx = 0, ry = 0, rz = 0] = layer.r || [];
		const [sx = 1, sy = 1] = layer.s || [];
		mesh.position.set(px, py, pz);
		mesh.rotation.set(rx * deg, ry * deg, rz * deg);
		mesh.scale.set(sx, sy, 1);
		mesh.renderOrder = 10 + i;
		mesh.userData = { layer, medium };
		group.add(mesh);
	});
	return group;
}

let foundAt = 0;
const layerTimers = [];

function startLayers(index) {
	const work = cfg.works[index];
	foundAt = performance.now();
	layerTimers.splice(0).forEach(clearTimeout);
	workLayers(work).forEach((layer) => {
		if (layer.main || layer.type !== 'video') return;
		const m = layerMedium(work, layer);
		const go = () => { m.el.currentTime = 0; m.el.play().catch(() => {}); };
		if (layer.start > 0) layerTimers.push(setTimeout(go, layer.start * 1000));
		else go();
	});
}

function stopLayers(index) {
	layerTimers.splice(0).forEach(clearTimeout);
	const work = cfg.works[index];
	if (!work) return;
	workLayers(work).forEach((layer) => {
		if (!layer.main && layer.type === 'video') layerMedium(work, layer).el.pause();
	});
}

function setPlaneOpacity(plane, v) {
	plane.children.forEach((m) => { m.material.opacity = v; });
}

function onFound(index, plane) {
	const work = cfg.works[index];
	current = index;
	setPlaneOpacity(plane, 0);
	playWork(index);
	showHud(work);
	track('found', { w: work.id });
	document.body.classList.add('is-tracking');
}

function onLost() {
	stopWork();
	current = null;
	document.body.classList.remove('is-tracking');
	hideHud();
}

function fadePlane(index, plane) {
	const elapsed = (performance.now() - foundAt) / 1000;
	plane.children.forEach((mesh) => {
		const { layer, medium } = mesh.userData;
		const on = index === current && medium.ready && elapsed >= (layer.start || 0);
		const target = on ? (layer.alpha == null ? 1 : layer.alpha / 100) : 0;
		const mat = mesh.material;
		mat.opacity = layer.fade === false ? target : mat.opacity + (target - mat.opacity) * 0.18;
	});
}

/* ---------- 8th Wall (skúšobný režim: /ar/?engine=8thwall) ---------- */

function loadImage(url) {
	return new Promise((resolve, reject) => {
		const img = new Image();
		img.crossOrigin = 'anonymous';
		img.onload = () => resolve(img);
		img.onerror = () => reject(new Error('img'));
		img.src = url;
	});
}

/**
 * Cieľ pre 8th Wall priamo z fotky diela (tak ako image-target-cli): výrez 3:4 zo stredu,
 * na šírku orientované diela sa otočia o 90°, čiernobiely obrázok 480×640.
 */
async function make8wTarget(work, index) {
	const img = await loadImage(work.image);
	const W = img.naturalWidth;
	const H = img.naturalHeight;
	const isRotated = W > H;
	const [w, h] = isRotated ? [H, W] : [W, H]; // rozmery v otočenom rámci
	let crop;
	if (w / 3 > h / 4) {
		const cw = Math.round((h * 3) / 4);
		crop = { left: Math.round((w - cw) / 2), top: 0, width: cw, height: h };
	} else {
		const ch = Math.round((w * 4) / 3);
		crop = { left: 0, top: Math.round((h - ch) / 2), width: w, height: ch };
	}
	const rot = document.createElement('canvas');
	rot.width = w;
	rot.height = h;
	const rc = rot.getContext('2d');
	if (isRotated) {
		rc.translate(w, 0);
		rc.rotate(Math.PI / 2); // v smere hodinových ručičiek, ako sharp.rotate(90)
	}
	rc.drawImage(img, 0, 0);
	const out = document.createElement('canvas');
	out.width = 480;
	out.height = 640;
	const oc = out.getContext('2d');
	oc.filter = 'grayscale(1)';
	oc.drawImage(rot, crop.left, crop.top, crop.width, crop.height, 0, 0, 480, 640);
	const blob = await new Promise((r) => out.toBlob(r, 'image/jpeg', 0.92));
	return {
		data: {
			imagePath: URL.createObjectURL(blob),
			metadata: null,
			name: 'w' + index,
			type: 'PLANAR',
			properties: { ...crop, isRotated, originalWidth: w, originalHeight: h },
			resources: {},
		},
		// Koľko „šírok diela“ zodpovedá jednotke 8th Wall (výška výrezu v otočenom rámci).
		unit: W / crop.height,
	};
}

function loadXR8() {
	if (window.XR8) return Promise.resolve(window.XR8);
	return new Promise((resolve, reject) => {
		const s = document.createElement('script');
		s.src = cfg.xr8;
		s.async = true;
		s.crossOrigin = 'anonymous';
		s.dataset.preloadChunks = 'slam';
		s.onerror = () => reject(new Error('xr8'));
		window.addEventListener('xrloaded', () => resolve(window.XR8), { once: true });
		document.head.appendChild(s);
	});
}

async function start8w() {
	let XR8;
	const targets = [];
	try {
		window.THREE = THREE;
		XR8 = await loadXR8();
		await XR8.loadChunk('slam');
		for (let i = 0; i < cfg.works.length; i++) {
			if (cfg.works[i] && cfg.works[i].image) targets[i] = await make8wTarget(cfg.works[i], i);
		}
	} catch (err) {
		console.error('XR8 load', err);
		fail('Nepodarilo sa načítať 8th Wall. Skús stránku načítať znova.');
		return;
	}

	const holders = {};
	let started8w = false;
	const sceneModule = {
		name: 'ars-ar',
		onStart: () => {
			const { scene, renderer } = XR8.Threejs.xrScene();
			// XR8 nastavuje farebný priestor len pre novšie three.js; bez toho by video bolo tmavšie a kontrastnejšie.
			renderer.outputEncoding = THREE.sRGBEncoding;
			Object.keys(holders).forEach((k) => { delete holders[k]; });
			cfg.works.forEach((work, index) => {
				if (!work || !targets[index]) return;
				const holder = new THREE.Group();
				holder.visible = false;
				const inner = new THREE.Group();
				inner.scale.setScalar(targets[index].unit);
				const plane = makePlane(work);
				inner.add(plane);
				holder.add(inner);
				scene.add(holder);
				holders['w' + index] = { holder, plane, index, pos: new OneEuro(3), rot: new OneEuro(4), q: new THREE.Quaternion() };
			});
			show('scan');
			if (!started8w) {
				started8w = true;
				track('start');
				if (new URLSearchParams(location.search).has('ladenie')) tuningPanel();
			}
		},
		onUpdate: () => {
			Object.values(holders).forEach(({ index, plane }) => fadePlane(index, plane));
		},
		listeners: [
			{ event: 'reality.imagefound', process: ({ detail }) => place(detail, true) },
			{ event: 'reality.imageupdated', process: ({ detail }) => place(detail, false) },
			{ event: 'reality.imagelost', process: ({ detail }) => {
				const h = holders[detail.name];
				if (!h) return;
				const hide = () => {
					h.lostTimer = null;
					h.holder.visible = false;
					if (current === h.index) onLost();
				};
				// So SLAM ostane dielo ukotvené ešte chvíľu (napr. keď časť diela vyjde zo záberu), bez preblikávania.
				if (slam && LOCK) h.lostTimer = setTimeout(hide, 1200);
				else hide();
			} },
		],
	};
	// Ukotvenie v priestore: so SLAM sa kamera hýbe v pevnom svete a dielo na stene sa nehýbe.
	// Poloha diela sa preto dá priemerovať dlho (chvenie rozpoznávania zmizne) a pohyb mobilu
	// zvládne SLAM bez oneskorenia. Veľká odchýlka (dielo sa naozaj posunulo, SLAM sa zmýlil) sa dorovná hneď.
	const qs = new URLSearchParams(location.search);
	const LOCK = qs.get('zamok') !== '0';
	const LOCK_TAU = Math.max(0.05, parseFloat(qs.get('pokoj')) || 2.5); // s, čím viac, tým pokojnejšie
	const SNAP_POS = 0.12; // v šírkach diela
	const SNAP_ANG = 10 * Math.PI / 180;
	const tmpV = new THREE.Vector3();
	const tmpQ = new THREE.Quaternion();
	function place(detail, found) {
		const h = holders[detail.name];
		if (!h) return;
		trackUpdates++;
		if (h.lostTimer) {
			clearTimeout(h.lostTimer);
			h.lostTimer = null;
		}
		const unit = detail.scale || 1;
		const p = detail.position;
		const r = detail.rotation;
		const t = performance.now() / 1000;
		const fresh = found || !h.holder.visible;
		if (fresh) {
			h.pos.reset();
			h.rot.reset();
			h.q.set(0, 0, 0, 1);
		}
		if (slam && LOCK) {
			tmpV.set(p.x, p.y, p.z);
			tmpQ.set(r.x, r.y, r.z, r.w);
			const err = h.holder.position.distanceTo(tmpV) / unit;
			const ang = h.holder.quaternion.angleTo(tmpQ);
			if (fresh || err > SNAP_POS || ang > SNAP_ANG) {
				h.holder.position.copy(tmpV);
				h.holder.quaternion.copy(tmpQ);
				h.s = unit;
			} else {
				const dt = Math.min(0.2, Math.max(0.001, t - (h.t || t)));
				// Šum rozpoznávania (do ~3 % šírky, ~2,5°) sa priemeruje pomaly a rovnomerne,
				// až väčšie odchýlky (posun SLAM) zrýchlia dorovnanie.
				const rel = Math.max(0, err - 0.03) / 0.02 + Math.max(0, ang - 2.5 * Math.PI / 180) / (1.5 * Math.PI / 180);
				const a = 1 - Math.exp(-dt * (1 + rel * rel) / LOCK_TAU);
				h.holder.position.lerp(tmpV, a);
				h.holder.quaternion.slerp(tmpQ, a);
				h.s += (unit - h.s) * a;
			}
			h.t = t;
			h.holder.scale.setScalar(h.s);
		} else {
			// Bez SLAM sa hýbe dielo voči kamere: One Euro filter (nastaviteľný v ?ladenie=1). Poloha v šírkach diela.
			const sign = h.q.x * r.x + h.q.y * r.y + h.q.z * r.z + h.q.w * r.w < 0 ? -1 : 1;
			const fp = h.pos.filter([p.x / unit, p.y / unit, p.z / unit], t);
			const fq = h.rot.filter([r.x * sign, r.y * sign, r.z * sign, r.w * sign], t);
			h.holder.position.set(fp[0] * unit, fp[1] * unit, fp[2] * unit);
			h.holder.quaternion.set(fq[0], fq[1], fq[2], fq[3]).normalize();
			h.q.copy(h.holder.quaternion);
			h.holder.scale.setScalar(detail.scale);
		}
		h.holder.visible = true;
		if (found && current !== h.index) onFound(h.index, h.plane);
	}

	const canvas = document.createElement('canvas');
	canvas.className = 'xr8-canvas';
	$('#ar').appendChild(canvas);
	// Plátno na celú obrazovku (ako XRExtras.FullWindowCanvas), rozlíšenie max 1,5× kvôli výkonu.
	const fit = () => {
		const dpr = Math.min(window.devicePixelRatio || 1, 1.5);
		canvas.width = Math.round(window.innerWidth * dpr);
		canvas.height = Math.round(window.innerHeight * dpr);
	};
	fit();
	window.addEventListener('resize', fit);
	// Licencia 8th Wall vyžaduje uvedenie autora, copyrightu a odkazu na licenciu.
	const credit = document.createElement('div');
	credit.className = 'xr8-credit';
	credit.innerHTML = `8th Wall Engine © Niantic Spatial, Inc. · <a href="${cfg.xr8.replace('xr.js', 'LICENSE')}" target="_blank" rel="noopener">licencia a vylúčenie záruk</a>`;
	document.body.appendChild(credit);

	const urlSlam = new URLSearchParams(location.search).get('slam') !== '0';
	const front = new URLSearchParams(location.search).get('kamera') === 'predna'; // len na testovanie
	let slam = urlSlam && (await motionPermission);

	const run = () => {
		XR8.XrController.configure({
			imageTargetData: targets.filter(Boolean).map((t) => t.data),
			// SLAM (sledovanie pohybu mobilu v priestore) drží video stabilnejšie. Bez senzorov ide len obraz.
			disableWorldTracking: !slam,
		});
		XR8.addCameraPipelineModules([
			XR8.GlTextureRenderer.pipelineModule(),
			XR8.Threejs.pipelineModule(),
			XR8.XrController.pipelineModule(),
			sceneModule,
			{
				name: 'ars-ar-errors',
				onCameraStatusChange: (e) => {
					if (e.status === 'failed') {
						console.error('XR8 camera', JSON.stringify(e));
						fail(cameraError({ name: 'NotAllowedError' }));
					}
				},
				onException: (e) => {
					console.error('XR8', e);
					if (slam && e && e.type === 'permission') {
						// Senzory pohybu nepovolené → reštart len so sledovaním obrazu.
						slam = false;
						XR8.stop();
						XR8.clearCameraPipelineModules();
						setTimeout(run, 0);
						return;
					}
					fail('Rozšírená realita sa na tomto zariadení nespustila.');
				},
			},
		]);
		XR8.run({
			canvas,
			allowedDevices: XR8.XrConfig.device().ANY,
			cameraConfig: { direction: front ? XR8.XrConfig.camera().FRONT : XR8.XrConfig.camera().BACK },
		});
	};
	run();
}

/* ---------- TraceAR (skúšobný režim: /ar/?engine=tracear) ---------- */

async function startTracear() {
	const base = new URL('./vendor/tracear/', import.meta.url);
	let Tracear;
	let TracearThree;
	let compileImage;
	const targets = [];
	const indexOf = []; // poradie markera → index diela
	try {
		({ Tracear } = await import(new URL('index.js', base).href));
		({ TracearThree } = await import(new URL('three.js', base).href));
		({ compileImage } = await import(new URL('compiler.js', base).href));
		// Marker sa skompiluje priamo v mobile z fotky diela (~0,1 s na dielo), netreba nič pripravovať v adminovi.
		for (let i = 0; i < cfg.works.length; i++) {
			const work = cfg.works[i];
			if (!work || !work.image) continue;
			const img = await loadImage(work.image);
			const c = document.createElement('canvas');
			const k = Math.min(1, 512 / Math.max(img.naturalWidth, img.naturalHeight));
			c.width = Math.round(img.naturalWidth * k);
			c.height = Math.round(img.naturalHeight * k);
			c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
			const { data } = await compileImage(c);
			targets.push(data);
			indexOf.push(i);
		}
	} catch (err) {
		console.error('TraceAR load', err);
		fail('Nepodarilo sa načítať TraceAR. Skús stránku načítať znova.');
		return;
	}

	const stage = $('#ar');
	let tracker;
	try {
		tracker = await Tracear.create({
			container: stage,
			targets,
			maxTracked: 1,
			maxProcessSize: parseInt(new URLSearchParams(location.search).get('spracovanie'), 10) || 640,
		});
	} catch (err) {
		console.error('TraceAR create', err);
		fail('Rozšírená realita sa na tomto zariadení nespustila.');
		return;
	}

	const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
	renderer.outputEncoding = THREE.sRGBEncoding;
	renderer.setClearColor(0x000000, 0);
	renderer.domElement.style.position = 'absolute';
	stage.appendChild(renderer.domElement);
	const scene = new THREE.Scene();
	const t3 = new TracearThree(tracker);
	const planes = [];
	indexOf.forEach((workIndex, markerIndex) => {
		const anchor = t3.anchor(markerIndex);
		const plane = makePlane(cfg.works[workIndex]);
		anchor.add(plane);
		scene.add(anchor);
		planes[markerIndex] = plane;
	});

	tracker.on('targetFound', ({ index }) => onFound(indexOf[index], planes[index]));
	tracker.on('targetLost', ({ index }) => { if (current === indexOf[index]) onLost(); });
	tracker.on('update', () => { trackUpdates++; });
	tracker.on('error', ({ message }) => console.error('TraceAR', message));

	try {
		await tracker.start();
	} catch (err) {
		fail(cameraError(err));
		return;
	}

	// Video aj 3D plátno majú rovnaký obdĺžnik („cover“ na celú obrazovku), aby projekcia sedela na obraz.
	const v = tracker.video;
	const layout = () => {
		const vw = v.videoWidth || 1280;
		const vh = v.videoHeight || 720;
		const cw = stage.clientWidth;
		const ch = stage.clientHeight;
		const k = Math.max(cw / vw, ch / vh);
		const w = vw * k;
		const h = vh * k;
		[v, renderer.domElement].forEach((el, i) => {
			Object.assign(el.style, { position: 'absolute', zIndex: String(i), left: `${(cw - w) / 2}px`, top: `${(ch - h) / 2}px`, width: `${w}px`, height: `${h}px`, objectFit: 'fill' });
		});
		renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5) * Math.min(1, Math.max(cw / w, ch / h)));
		renderer.setSize(w, h, false);
	};
	layout();
	v.addEventListener('loadedmetadata', layout);
	window.addEventListener('resize', layout);

	renderer.setAnimationLoop(() => {
		t3.update();
		planes.forEach((plane, markerIndex) => fadePlane(indexOf[markerIndex], plane));
		renderer.render(scene, t3.camera);
	});

	show('scan');
	track('start');
	if (new URLSearchParams(location.search).has('ladenie')) tuningPanel();
}

/* ---------- Spoločné pre TraceAR/AprilTag: video aj 3D plátno v rovnakom obdĺžniku („cover“) ---------- */

function coverLayout(stage, v, renderer) {
	const layout = () => {
		const vw = v.videoWidth || 1280;
		const vh = v.videoHeight || 720;
		const cw = stage.clientWidth;
		const ch = stage.clientHeight;
		const k = Math.max(cw / vw, ch / vh);
		const w = vw * k;
		const h = vh * k;
		[v, renderer.domElement].forEach((el, i) => {
			Object.assign(el.style, { position: 'absolute', zIndex: String(i), left: `${(cw - w) / 2}px`, top: `${(ch - h) / 2}px`, width: `${w}px`, height: `${h}px`, objectFit: 'fill' });
		});
		renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.5) * Math.min(1, Math.max(cw / w, ch / h)));
		renderer.setSize(w, h, false);
	};
	layout();
	v.addEventListener('loadedmetadata', layout);
	v.addEventListener('resize', layout);
	window.addEventListener('resize', layout);
	return layout;
}

/* ---------- encantar.js (skúšobný režim: /ar/?engine=encantar) ---------- */

async function startEncantar() {
	let AR;
	try {
		AR = await import(new URL('./vendor/encantar/encantar.module.min.js', import.meta.url).href);
		if (!AR.isSupported()) throw new Error('unsupported');
	} catch (err) {
		console.error('encantar load', err);
		fail('encantar.js sa na tomto zariadení nespustil.');
		return;
	}

	const params = new URLSearchParams(location.search);
	const tracker = AR.Tracker.Image({ resolution: params.get('spracovanie') || 'sm+' });
	const units = {}; // názov cieľa → šírka diela v jednotkách encantaru
	try {
		const list = [];
		for (let i = 0; i < cfg.works.length; i++) {
			const work = cfg.works[i];
			if (!work || !work.image) continue;
			const img = await loadImage(work.image);
			// Kratšia strana obrázka má v priestore encantaru 2 jednotky.
			units['w' + i] = img.naturalWidth <= img.naturalHeight ? 2 : 2 * img.naturalWidth / img.naturalHeight;
			list.push({ name: 'w' + i, image: img });
		}
		await tracker.database.add(list);
	} catch (err) {
		console.error('encantar db', err);
		fail('Nepodarilo sa pripraviť diela na rozpoznávanie.');
		return;
	}

	const stage = $('#ar');
	document.body.classList.add('is-encantar');
	const viewport = AR.Viewport({ container: stage, fullscreenUI: false });
	let arSession;
	try {
		arSession = await AR.startSession({
			mode: 'immersive',
			viewport,
			trackers: [tracker],
			sources: [AR.Source.Camera({ resolution: 'md+', constraints: { facingMode: 'environment' } })],
		});
	} catch (err) {
		console.error('encantar session', err);
		fail(cameraError(err));
		return;
	}

	const renderer = new THREE.WebGLRenderer({ canvas: arSession.viewport.canvas, alpha: true, antialias: true });
	renderer.outputEncoding = THREE.sRGBEncoding;
	const resize = () => {
		const size = arSession.viewport.virtualSize;
		renderer.setPixelRatio(1);
		renderer.setSize(size.width, size.height, false);
	};
	resize();
	arSession.viewport.addEventListener('resize', resize);

	const scene = new THREE.Scene();
	const camera = new THREE.PerspectiveCamera();
	scene.add(camera);
	const holders = {};
	cfg.works.forEach((work, i) => {
		if (!units['w' + i]) return;
		const origin = new THREE.Group();
		origin.visible = false;
		const inner = new THREE.Group();
		inner.scale.setScalar(units['w' + i]);
		const plane = makePlane(work);
		inner.add(plane);
		origin.add(inner);
		scene.add(origin);
		holders['w' + i] = { origin, plane, index: i };
	});

	tracker.addEventListener('targetfound', (e) => {
		const h = holders[e.referenceImage.name];
		if (h) onFound(h.index, h.plane);
	});
	tracker.addEventListener('targetlost', (e) => {
		const h = holders[e.referenceImage.name];
		if (h && current === h.index) onLost();
	});

	const tmp = new THREE.Matrix4();
	const animate = (time, frame) => {
		const seen = {};
		for (const result of frame.results) {
			if (!result.of('image-tracker') || !result.trackables.length) continue;
			const trackable = result.trackables[0];
			const h = holders[trackable.referenceImage.name];
			if (!h) continue;
			camera.projectionMatrix.fromArray(result.viewer.view.projectionMatrix.read());
			camera.projectionMatrixInverse.copy(camera.projectionMatrix).invert();
			tmp.fromArray(result.viewer.pose.transform.matrix.read());
			tmp.decompose(camera.position, camera.quaternion, camera.scale);
			tmp.fromArray(trackable.pose.transform.matrix.read());
			tmp.decompose(h.origin.position, h.origin.quaternion, h.origin.scale);
			seen[trackable.referenceImage.name] = true;
			trackUpdates++;
		}
		Object.entries(holders).forEach(([k, h]) => {
			h.origin.visible = !!seen[k];
			fadePlane(h.index, h.plane);
		});
		renderer.render(scene, camera);
		arSession.requestAnimationFrame(animate);
	};
	arSession.requestAnimationFrame(animate);

	show('scan');
	track('start');
	if (params.has('ladenie')) tuningPanel();
}

/* ---------- AprilTag 3 (skúšobný režim: /ar/?engine=apriltag) ---------- */

async function startApriltag() {
	const params = new URLSearchParams(location.search);
	const byTag = {};
	cfg.works.forEach((work, i) => { if (work && work.tag) byTag[work.tag.id] = i; });
	if (!Object.keys(byTag).length) {
		fail('Žiadne dielo nemá nastavenú značku AprilTag (skutočná šírka diela v cm v administrácii).');
		return;
	}

	const worker = new Worker(new URL('./apriltag-worker.js' + new URL(import.meta.url).search, import.meta.url));
	const ready = new Promise((resolve) => worker.addEventListener('message', (e) => { if (e.data.type === 'ready') resolve(); }));
	worker.postMessage({ type: 'config', decimate: parseFloat(params.get('decimate')) || 2, sizes: cfg.works.filter((w) => w && w.tag).map((w) => [w.tag.id, w.tag.size]) });

	const stage = $('#ar');
	const v = document.createElement('video');
	v.setAttribute('playsinline', '');
	v.muted = true;
	stage.appendChild(v);
	try {
		const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } });
		v.srcObject = stream;
		const camTrack = stream.getVideoTracks()[0];
		const caps = camTrack.getCapabilities ? camTrack.getCapabilities() : {};
		if (caps.focusMode && caps.focusMode.includes('continuous')) camTrack.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
		await v.play();
		const st = camTrack.getSettings();
		cameraInfo.label = camTrack.label || '';
		cameraInfo.size = st.width ? `${st.width}×${st.height}` : '';
	} catch (err) {
		fail(cameraError(err));
		return;
	}
	await ready;

	const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
	renderer.outputEncoding = THREE.sRGBEncoding;
	renderer.setClearColor(0x000000, 0);
	stage.appendChild(renderer.domElement);
	coverLayout(stage, v, renderer);

	const scene = new THREE.Scene();
	const camera = new THREE.PerspectiveCamera(50, 1, 0.01, 1000);
	const holders = {};
	Object.entries(byTag).forEach(([id, index]) => {
		const work = cfg.works[index];
		const { width, size, gap, place } = work.tag;
		const height = width * work.aspect;
		// Stred značky voči stredu diela (m), značka je pod dielom.
		const tx = place === 'center' ? 0 : (place === 'right' ? width / 2 - size / 2 : -width / 2 + size / 2);
		const ty = -height / 2 - gap - size / 2;
		const holder = new THREE.Group();
		holder.visible = false;
		holder.matrixAutoUpdate = false;
		const inner = new THREE.Group();
		inner.position.set(-tx, -ty, 0);
		inner.scale.setScalar(width);
		const plane = makePlane(work);
		inner.add(plane);
		holder.add(inner);
		scene.add(holder);
		holders[id] = { holder, plane, index, pos: new OneEuro(3), rot: new OneEuro(4), q: new THREE.Quaternion(), last: 0, unit: width };
	});

	// Ohnisko kamery v pixeloch: zorný uhol dlhšej strany (bežný hlavný objektív mobilu ≈ 67°).
	const fov = (parseFloat(params.get('fov')) || 67) * Math.PI / 180;
	const maxProc = parseInt(params.get('spracovanie'), 10) || 960;
	const canvas = document.createElement('canvas');
	const ctx = canvas.getContext('2d', { willReadFrequently: true });
	let busy = false;
	let spare = null;
	const F = new THREE.Matrix4().makeScale(1, -1, -1); // OpenCV (y dole, z dopredu) ↔ three.js
	const m = new THREE.Matrix4();
	const p = new THREE.Vector3();
	const q = new THREE.Quaternion();
	const s = new THREE.Vector3();

	const sendFrame = () => {
		if (busy || !v.videoWidth) return;
		const k = Math.min(1, maxProc / Math.max(v.videoWidth, v.videoHeight));
		const w = Math.round(v.videoWidth * k);
		const h = Math.round(v.videoHeight * k);
		if (canvas.width !== w || canvas.height !== h) {
			canvas.width = w;
			canvas.height = h;
			spare = null;
		}
		ctx.drawImage(v, 0, 0, w, h);
		const rgba = ctx.getImageData(0, 0, w, h).data;
		const gray = spare && spare.byteLength === w * h ? new Uint8Array(spare) : new Uint8Array(w * h);
		for (let i = 0, j = 0; j < gray.length; i += 4, j++) gray[j] = (rgba[i] * 77 + rgba[i + 1] * 150 + rgba[i + 2] * 29) >> 8;
		const f = Math.max(w, h) / 2 / Math.tan(fov / 2);
		busy = true;
		worker.postMessage({ type: 'frame', t: performance.now(), width: w, height: h, fx: f, fy: f, cx: w / 2, cy: h / 2, pixels: gray.buffer }, [gray.buffer]);
		camera.fov = 2 * Math.atan(h / 2 / f) * 180 / Math.PI;
		camera.aspect = w / h;
		camera.updateProjectionMatrix();
	};

	worker.onmessage = (e) => {
		if (e.data.type !== 'result') return;
		busy = false;
		spare = e.data.pixels;
		const now = performance.now();
		const t = now / 1000;
		e.data.list.forEach((det) => {
			const h = holders[det.id];
			if (!h || !det.pose) return;
			trackUpdates++;
			const R = det.pose.R; // po stĺpcoch
			const tv = det.pose.t;
			m.set(
				R[0][0], R[1][0], R[2][0], tv[0],
				R[0][1], R[1][1], R[2][1], tv[1],
				R[0][2], R[1][2], R[2][2], tv[2],
				0, 0, 0, 1,
			);
			m.premultiply(F).multiply(F);
			m.decompose(p, q, s);
			const wasVisible = h.holder.visible;
			if (!wasVisible) {
				h.pos.reset();
				h.rot.reset();
				h.q.set(0, 0, 0, 1);
			}
			if (q.dot(h.q) < 0) q.set(-q.x, -q.y, -q.z, -q.w);
			const fp = h.pos.filter([p.x / h.unit, p.y / h.unit, p.z / h.unit], t);
			const fq = h.rot.filter([q.x, q.y, q.z, q.w], t);
			p.set(fp[0] * h.unit, fp[1] * h.unit, fp[2] * h.unit);
			q.set(fq[0], fq[1], fq[2], fq[3]).normalize();
			h.q.copy(q);
			h.holder.matrix.compose(p, q, s.set(1, 1, 1));
			h.holder.visible = true;
			h.last = now;
			if (!wasVisible) onFound(h.index, h.plane);
		});
		sendFrame();
	};

	renderer.setAnimationLoop(() => {
		const now = performance.now();
		Object.values(holders).forEach((h) => {
			// Značka sa stratila (zakrytá, mimo záberu) dlhšie ako 0,4 s.
			if (h.holder.visible && now - h.last > 400) {
				h.holder.visible = false;
				if (current === h.index) onLost();
			}
			fadePlane(h.index, h.plane);
		});
		sendFrame();
		renderer.render(scene, camera);
	});

	show('scan');
	track('start');
	if (params.has('ladenie')) tuningPanel();
}

/** iOS: povolenie pohybových senzorov sa musí vyžiadať priamo pri ťuknutí, inak ho Safari zamietne. */
function requestMotion() {
	const asks = [window.DeviceOrientationEvent, window.DeviceMotionEvent]
		.filter((E) => E && typeof E.requestPermission === 'function')
		.map((E) => E.requestPermission().catch(() => 'denied'));
	return Promise.all(asks).then((r) => r.every((x) => x === 'granted'));
}

let motionPermission = Promise.resolve(true);

async function start() {
	captureCamera();
	if (ENGINE === '8thwall') motionPermission = requestMotion();
	show('loading');
	unlockVideo();

	// Najprv si overíme kameru sami, aby sme vedeli ukázať zrozumiteľnú chybu.
	try {
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) throw new Error('unsupported');
		const test = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
		test.getTracks().forEach((t) => t.stop());
		if (ENGINE === 'mindar') await setupCamera();
		else if (LENS) await forceLens();
	} catch (err) {
		fail(cameraError(err));
		return;
	}

	if (ENGINE === '8thwall') {
		start8w();
		return;
	}
	if (ENGINE === 'tracear') {
		startTracear();
		return;
	}
	if (ENGINE === 'encantar') {
		startEncantar();
		return;
	}
	if (ENGINE === 'apriltag') {
		startApriltag();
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
		const plane = makePlane(work);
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
		const lastRaw = new THREE.Matrix4();
		anchor.onTargetUpdate = () => {
			if (anchor.group.visible) {
				// Nová poloha → ukáž snímku, z ktorej vznikla. Rovnaká poloha = dielo sa práve
				// nenašlo (MindAR drží starú) → živý obraz, nech kamera nezamrzne.
				if (!anchor.group.matrix.equals(lastRaw)) bgSync.show();
				else bgSync.hide();
				lastRaw.copy(anchor.group.matrix);
			}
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
			setPlaneOpacity(plane, 0);
			playWork(index);
			showHud(work);
			track('found', { w: work.id });
			document.body.classList.add('is-tracking');
		};
		anchor.onTargetLost = () => {
			holder.visible = false;
			bgSync.hide();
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

	if (new URLSearchParams(location.search).get('sync') !== '0') syncBackground();

	track('start');
	show('scan');
	if (new URLSearchParams(location.search).has('ladenie')) tuningPanel();

	renderer.setAnimationLoop(() => {
		// Video plynulo „vystúpi“ z diela až keď má prvý snímok.
		mindar.anchors.forEach((a) => {
			if (a.plane) fadePlane(a.targetIndex, a.plane);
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
		if (soundOn) unlockAudio();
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
		<label>Dorovnanie po pohybe (→ rýchlejšie) <output data-o="snap"></output>
			<input type="range" min="0" max="500" step="10" data-t="snap"></label>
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
		box.querySelector('[data-fps]').textContent = `Rozpoznávanie: ${trackUpdates - last} snímok/s (pod 15 už video viditeľne poskakuje) · kamera ${cameraInfo.size} ${cameraInfo.label}`;
		last = trackUpdates;
	}, 1000);
}
