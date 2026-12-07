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

const TRACKING = {
	tight: { filterMinCF: 0.001, filterBeta: 1000 },  // predvolené hodnoty MindAR
	balanced: { filterMinCF: 0.0005, filterBeta: 50 },
	smooth: { filterMinCF: 0.0001, filterBeta: 5 },
};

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
			// One Euro filter: vyššia beta = menšie oneskorenie pri pohybe, nižšie minCF = menej chvenia v pokoji.
			...(TRACKING[cfg.tracking] || TRACKING.tight),
			warmupTolerance: 3,
			missTolerance: 8,
		});
	} catch (err) {
		fail('Nepodarilo sa pripraviť rozpoznávanie. Skús stránku načítať znova.');
		return;
	}

	const { renderer, scene, camera } = mindar;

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
		anchor.group.add(plane);

		anchor.onTargetFound = () => {
			current = index;
			plane.material.opacity = 0;
			playWork(index);
			showHud(work);
			track('found', { w: work.id });
			document.body.classList.add('is-tracking');
		};
		anchor.onTargetLost = () => {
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
