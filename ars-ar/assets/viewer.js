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
async function pickBackCamera() {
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

async function start() {
	show('loading');
	unlockVideo();

	// Najprv si overíme kameru sami, aby sme vedeli ukázať zrozumiteľnú chybu.
	try {
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) throw new Error('unsupported');
		const test = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
		test.getTracks().forEach((t) => t.stop());
		await setupCamera();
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
			plane.material.opacity = 0;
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
