/**
 * AR štúdio – editor diela s vrstvami (podobne ako Artivive Bridge).
 * Vrstvy sa ukladajú ako JSON do skrytého poľa ars_layers a uložia sa tlačidlom Uložiť.
 * Jednotky: šírka diela = 1, stred diela = 0 (ako prehrávač /ar/).
 */
/* global wp */
import * as THREE from './vendor/three/three.module.js';
import { OrbitControls } from './vendor/three/OrbitControls.js';
import { TransformControls } from './vendor/three/TransformControls.js';

const ver = new URL(import.meta.url).search;
const { applyChroma, CHROMA_DEFAULTS, rgbToHex, normExtra } = await import(new URL('./chroma.js' + ver, import.meta.url).href);
const { icon } = await import(new URL('./studio-icons.js' + ver, import.meta.url).href);

const form = document.querySelector('[data-bx]');
if (form) init(form);

function init(form) {
	const q = (sel) => form.querySelector(sel);
	const qa = (sel) => Array.from(form.querySelectorAll(sel));
	const setIcon = (el, name) => { if (el) el.innerHTML = icon(name); };
	document.querySelectorAll('[data-ic]').forEach((el) => { el.outerHTML = icon(el.dataset.ic); });
	// Šírka poľa s názvom podľa textu (Safari nepozná field-sizing).
	(() => {
		const t = document.querySelector('.bx-title');
		if (!t || CSS.supports('field-sizing', 'content')) return;
		const m = document.createElement('span');
		m.style.cssText = 'position:absolute;visibility:hidden;white-space:pre;';
		document.body.appendChild(m);
		const fit = () => {
			const cs = getComputedStyle(t);
			m.style.font = cs.font;
			m.style.letterSpacing = cs.letterSpacing;
			m.textContent = t.value || t.placeholder;
			t.style.width = `${m.offsetWidth + parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight) + 4}px`;
		};
		t.addEventListener('input', fit);
		fit();
	})();
	const stage = q('[data-stage]');
	const layersInput = q('[name="ars_layers"]');
	const deg = Math.PI / 180;
	const round = (v, n = 4) => Math.round(v * 10 ** n) / 10 ** n;
	const uid = () => 'l' + Math.random().toString(36).slice(2, 9);

	let layers = [];
	try { layers = JSON.parse(layersInput.value || '[]'); } catch (e) { layers = []; }
	if (!Array.isArray(layers)) layers = [];
	let targetUrl = form.dataset.target || '';
	let targetAspect = parseFloat(form.dataset.targetAspect) || 0.75;
	let selected = null; // id vrstvy, null = dielo
	let view = '2d';
	let picking = false;
	let dirty = false;

	const defaults = (type) => ({
		id: uid(), name: type === 'image' ? 'Obrázok' : 'Video', type, media: 0, url: '', ma: 0, fit: 'media',
		crop: [0, 0, 0, 0], p: [0, 0, 0], r: [0, 0, 0], s: [1, 1], chroma: { ...CHROMA_DEFAULTS, on: false },
		visible: true, locked: false, fade: true, sound: false, loop: false, start: 0,
	});
	layers = layers.map((l) => ({ ...defaults(l.type), ...l, alpha: 100, chroma: { ...CHROMA_DEFAULTS, ...(l.chroma || {}), extra: ((l.chroma && l.chroma.extra) || []).map((c) => normExtra(c, l.chroma)) } }));
	// Staršie vypnuté „Odstrániť farbu“ = hlavná farba vypnutá okom.
	layers.forEach((l) => { if (!l.chroma.on && !l.chroma.removed && l.chroma.hide === undefined) l.chroma.hide = true; });

	/* ---------- Three.js ---------- */

	const renderer = new THREE.WebGLRenderer({ antialias: true });
	renderer.outputEncoding = THREE.sRGBEncoding;
	renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
	renderer.setClearColor(0xc9c9c6);
	stage.prepend(renderer.domElement);
	renderer.domElement.tabIndex = 0;

	const scene = new THREE.Scene();
	const persp = new THREE.PerspectiveCamera(40, 1, 0.01, 200);
	const ortho = new THREE.OrthographicCamera(-1, 1, 1, -1, -100, 100);
	ortho.position.set(0, 0, 10);
	let camera = ortho;

	const orbitO = new OrbitControls(ortho, renderer.domElement);
	orbitO.enableRotate = false;
	orbitO.mouseButtons = { LEFT: THREE.MOUSE.PAN, MIDDLE: THREE.MOUSE.DOLLY, RIGHT: THREE.MOUSE.PAN };
	orbitO.touches = { ONE: THREE.TOUCH.PAN, TWO: THREE.TOUCH.DOLLY_PAN };
	orbitO.screenSpacePanning = true;
	const orbitP = new OrbitControls(persp, renderer.domElement);
	orbitP.enableDamping = true;
	orbitP.enabled = false;

	const loader = new THREE.TextureLoader();
	const targetMat = new THREE.MeshBasicMaterial({ color: 0x9a9a96 });
	const targetMesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), targetMat);
	scene.add(targetMesh);
	let targetTex = null;
	const checkerTex = makeChecker();
	const frame = new THREE.LineSegments(new THREE.EdgesGeometry(new THREE.PlaneGeometry(1, 1)), new THREE.LineBasicMaterial({ color: 0x6a6a66 }));
	scene.add(frame);
	const grid = new THREE.GridHelper(6, 24, 0x8a8a86, 0xaaaaa6);
	grid.visible = false;
	scene.add(grid);

	const tc = new TransformControls(ortho, renderer.domElement);
	tc.setSize(1.2);
	scene.add(tc);
	let dragging = false;
	tc.addEventListener('dragging-changed', (e) => {
		dragging = e.value;
		orbitO.enabled = !e.value && camera === ortho;
		orbitP.enabled = !e.value && camera === persp;
		if (e.value) pushUndo();
	});
	tc.addEventListener('objectChange', () => fromMesh());

	/* ---------- Médiá vrstiev ---------- */

	const media = {}; // id → { el, tex, mesh, setChroma, url }

	function ensureMedia(layer) {
		let m = media[layer.id];
		if (m && m.url === layer.url && m.type === layer.type) return m;
		if (m) disposeMedia(layer.id);
		m = { url: layer.url, type: layer.type };
		if (layer.type === 'image') {
			m.tex = layer.url ? loader.load(layer.url, (t) => {
				if (t.image && t.image.width && !layer.ma) { layer.ma = round(t.image.height / t.image.width, 5); syncLayer(layer); save(false); }
			}) : null;
			if (m.tex) m.tex.encoding = THREE.sRGBEncoding;
		} else {
			const el = document.createElement('video');
			el.crossOrigin = 'anonymous';
			el.muted = true;
			el.loop = true;
			el.playsInline = true;
			el.setAttribute('playsinline', '');
			el.preload = 'auto';
			if (layer.url) el.src = layer.url;
			el.addEventListener('loadedmetadata', () => {
				if (el.videoWidth) {
					const ma = round(el.videoHeight / el.videoWidth, 5);
					if (layer.ma !== ma) { layer.ma = ma; syncLayer(layer); save(false); }
				}
				if (Math.max(el.videoWidth, el.videoHeight) > 1920) message(`Video „${layer.name}“ má ${el.videoWidth}×${el.videoHeight} px. Na mobile stačí 1280×720, najviac 1920×1080.`);
				updateDuration();
			});
			el.addEventListener('error', () => { if (el.getAttribute('src')) message(`Video „${layer.name}“ sa nepodarilo načítať.`); });
			m.el = el;
			m.tex = new THREE.VideoTexture(el);
			m.tex.encoding = THREE.sRGBEncoding;
			m.tex.minFilter = THREE.LinearFilter;
			m.tex.generateMipmaps = false;
			el.play().then(() => { if (!clock.playing && view !== 'preview') el.pause(); }).catch(() => {});
		}
		const mat = new THREE.MeshBasicMaterial({ map: m.tex, transparent: true, side: THREE.DoubleSide, depthTest: false, depthWrite: false });
		m.setChroma = applyChroma(mat, layer.chroma);
		m.mesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), mat);
		m.mesh.userData.id = layer.id;
		scene.add(m.mesh);
		media[layer.id] = m;
		return m;
	}

	function disposeMedia(id) {
		const m = media[id];
		if (!m) return;
		if (tc.object === m.mesh) tc.detach();
		scene.remove(m.mesh);
		m.mesh.geometry.dispose();
		m.mesh.material.dispose();
		if (m.tex) m.tex.dispose();
		if (m.el) { m.el.pause(); m.el.removeAttribute('src'); m.el.load(); }
		delete media[id];
	}

	function layerHeight(l) {
		const [cl, ct, cr, cb] = l.crop;
		const w = Math.max(0.05, 1 - cl - cr);
		const h = Math.max(0.05, 1 - ct - cb);
		return l.fit === 'media' && l.ma ? l.ma * h / w : targetAspect;
	}

	/** Stav vrstvy → mesh. */
	function syncLayer(l) {
		const m = ensureMedia(l);
		const g = new THREE.PlaneGeometry(1, layerHeight(l));
		const [cl, ct, cr, cb] = l.crop;
		const uv = g.attributes.uv;
		for (let i = 0; i < uv.count; i++) uv.setXY(i, cl + uv.getX(i) * (1 - cl - cr), cb + uv.getY(i) * (1 - ct - cb));
		m.mesh.geometry.dispose();
		m.mesh.geometry = g;
		m.mesh.position.fromArray(l.p);
		m.mesh.rotation.set(l.r[0] * deg, l.r[1] * deg, l.r[2] * deg);
		m.mesh.scale.set(l.s[0], l.s[1], 1);
		m.setChroma(l.chroma);
		m.mesh.renderOrder = 10 + layers.indexOf(l);
		m.mesh.material.opacity = l.visible ? (l.alpha == null ? 100 : l.alpha) / 100 : 0;
		m.mesh.visible = l.visible && !!l.url;
	}

	function syncAll() {
		Object.keys(media).forEach((id) => { if (!layers.find((l) => l.id === id)) disposeMedia(id); });
		layers.forEach(syncLayer);
		attachGizmo();
		renderList();
		updateDuration();
		refresh();
	}

	const sel = () => layers.find((l) => l.id === selected) || null;
	let cropping = false;

	function attachGizmo() {
		const l = sel();
		const m = l && media[l.id];
		if (l && m && m.mesh.visible && !l.locked && view !== 'preview' && !picking && !cropping) {
			tc.attach(m.mesh);
			tc.visible = true;
			tc.enabled = true;
		} else {
			tc.detach();
		}
		q('[data-floatbar]').hidden = !l || view === 'preview';
		if (typeof drawCrop === 'function') drawCrop();
	}

	let lastScale = null;
	function fromMesh() {
		const l = sel();
		if (!l) return;
		const m = media[l.id].mesh;
		if (tc.mode === 'scale' && q('[data-lock]').checked && lastScale) {
			const ratio = lastScale.y / lastScale.x;
			if (Math.abs(m.scale.x - lastScale.x) >= Math.abs(m.scale.y - lastScale.y)) m.scale.y = m.scale.x * ratio;
			else m.scale.x = m.scale.y / ratio;
		}
		m.scale.x = Math.max(0.01, m.scale.x);
		m.scale.y = Math.max(0.01, m.scale.y);
		m.scale.z = 1;
		lastScale = m.scale.clone();
		l.p = m.position.toArray().map((v) => round(v));
		l.r = [m.rotation.x, m.rotation.y, m.rotation.z].map((v) => round(v / deg, 2));
		l.s = [round(m.scale.x), round(m.scale.y)];
		save();
		fillPanel();
	}

	/* ---------- Uloženie do formulára ---------- */

	function save(markDirty = true) {
		layersInput.value = JSON.stringify(layers);
		if (markDirty) setDirty();
	}
	function setDirty() {
		dirty = true;
		q('[data-dirty]').hidden = false;
	}
	form.addEventListener('input', (e) => { if (e.target.name) setDirty(); });
	form.addEventListener('submit', () => { save(false); dirty = false; });
	window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

	/* ---------- Späť ---------- */

	const undoStack = [];
	function pushUndo() {
		const snap = JSON.stringify(layers);
		if (undoStack[undoStack.length - 1] !== snap) undoStack.push(snap);
		if (undoStack.length > 60) undoStack.shift();
		q('[data-act="undo"]').disabled = false;
	}
	function undo() {
		const snap = undoStack.pop();
		q('[data-act="undo"]').disabled = !undoStack.length;
		if (!snap) return;
		layers = JSON.parse(snap);
		if (!sel()) selected = null;
		syncAll();
		fillPanel();
		save();
	}

	/* ---------- Zoznam vrstiev ---------- */

	const list = q('[data-list]');
	// Náhľady vrstiev v zozname: obrázok priamo, z videa jedna snímka (raz, uložená).
	const thumbs = {};
	function thumbFor(l) {
		if (!l.url) return '';
		if (l.type === 'image') return l.url;
		if (thumbs[l.url] !== undefined) return thumbs[l.url];
		thumbs[l.url] = '';
		const v = document.createElement('video');
		v.muted = true; v.playsInline = true; v.preload = 'auto'; v.crossOrigin = 'anonymous';
		v.addEventListener('loadeddata', () => { v.currentTime = Math.min(0.5, (v.duration || 1) / 2); }, { once: true });
		v.addEventListener('seeked', () => {
			try {
				const c = document.createElement('canvas');
				c.width = 96; c.height = Math.max(1, Math.round(96 * v.videoHeight / v.videoWidth)) || 54;
				c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
				thumbs[l.url] = c.toDataURL('image/jpeg', 0.7);
				renderList();
			} catch (e) { /* iný pôvod videa – ostane ikona */ }
			v.removeAttribute('src'); v.load();
		}, { once: true });
		v.src = l.url;
		return '';
	}

	function renderList() {
		list.innerHTML = '';
		const workItem = q('.bx-item--work');
		if (workItem) workItem.classList.toggle('is-selected', !selected);
		// Hore v zozname = vpredu = posledná v poli.
		[...layers].reverse().forEach((l) => {
			const li = document.createElement('li');
			li.className = 'bx-item' + (l.id === selected ? ' is-selected' : '') + (l.visible ? '' : ' is-hidden');
			li.dataset.id = l.id;
			const th = thumbFor(l);
			const kind = th ? '' : icon(l.type === 'image' ? 'image' : 'film');
			li.innerHTML = `<span class="bx-item__thumb"${th ? ` style="background-image:url('${th}')"` : ''}>${kind}</span><span class="bx-item__name"></span>`
				+ `<span class="bx-item__flags">${l.sound ? icon('sound') : ''}${l.locked ? icon('lock') : ''}${l.start ? `<small>+${l.start}s</small>` : ''}</span>`;
			li.querySelector('.bx-item__name').textContent = l.name || 'Vrstva';
			list.appendChild(li);
		});
		if (!layers.length) list.innerHTML = '<li class="bx-item bx-item--empty">Zatiaľ žiadna vrstva</li>';
	}
	list.addEventListener('click', (e) => {
		const li = e.target.closest('[data-id]');
		if (!li) return;
		if (dragJustEnded) return;
		select(li.dataset.id);
	});

	// Poradie vrstiev ťahaním (myš aj prst). Hore v zozname = vpredu.
	let drag = null;
	let dragJustEnded = false;
	list.addEventListener('pointerdown', (e) => {
		const li = e.target.closest('[data-id]');
		if (!li || e.button > 0) return;
		drag = { li, y0: e.clientY, on: false, id: e.pointerId };
	});
	window.addEventListener('pointermove', (e) => {
		if (!drag || e.pointerId !== drag.id) return;
		const dy = e.clientY - drag.y0;
		if (!drag.on) {
			if (Math.abs(dy) < 6) return;
			drag.on = true;
			drag.li.classList.add('is-dragging');
			try { list.setPointerCapture(e.pointerId); } catch (err) { /* nič */ }
		}
		e.preventDefault();
		// Presuň položku v DOM, keď prejde cez stred suseda.
		const items = [...list.querySelectorAll('[data-id]')].filter((x) => x !== drag.li);
		let before = null;
		for (const it of items) {
			const r = it.getBoundingClientRect();
			if (e.clientY < r.top + r.height / 2) { before = it; break; }
		}
		if (before) { if (drag.li.nextSibling !== before) list.insertBefore(drag.li, before); }
		else if (list.lastElementChild !== drag.li) list.appendChild(drag.li);
	}, { passive: false });
	const endDrag = (e) => {
		if (!drag || (e && e.pointerId !== drag.id)) return;
		const d = drag;
		drag = null;
		if (!d.on) return;
		d.li.classList.remove('is-dragging');
		dragJustEnded = true;
		setTimeout(() => { dragJustEnded = false; }, 0);
		const order = [...list.querySelectorAll('[data-id]')].map((x) => x.dataset.id).reverse();
		if (order.join() === layers.map((l) => l.id).join()) return;
		pushUndo();
		layers = order.map((id) => layers.find((l) => l.id === id));
		syncAll();
		save();
	};
	window.addEventListener('pointerup', endDrag);
	window.addEventListener('pointercancel', endDrag);

	function select(id) {
		selected = id;
		setPicking(false);
		const l = sel();
		q('[data-panel="work"]').hidden = !!l;
		q('[data-panel="layer"]').hidden = !l;
		if (l) lastScale = media[l.id] ? media[l.id].mesh.scale.clone() : null;
		renderList();
		attachGizmo();
		fillPanel();
	}

	/* ---------- Panel nastavení vrstvy ---------- */

	// Modrá výplň tenkých posuvníkov (podiel hodnoty v --p).
	function paintRange(el) {
		const min = +el.min || 0, max = el.max === '' ? 100 : +el.max;
		el.style.setProperty('--p', `${max > min ? ((+el.value - min) / (max - min)) * 100 : 0}%`);
	}
	const paintRanges = () => qa('.bx-side input[type=range]').forEach(paintRange);
	document.addEventListener('input', (e) => { if (e.target.matches && e.target.matches('.bx-side input[type=range]')) paintRange(e.target); });
	function fillPanel() { fillPanelInner(); paintRanges(); }
	function fillPanelInner() {
		const l = sel();
		if (!l) return;
		const set = (el, v) => { if (el && document.activeElement !== el) { if (el.type === 'checkbox') el.checked = !!v; else el.value = v; } };
		set(q('[data-l="name"]'), l.name);
		qa('[data-f="px"]').forEach((el) => set(el, round(l.p[0] * 100, 1)));
		qa('[data-f="py"]').forEach((el) => set(el, round(l.p[1] * 100, 1)));
		qa('[data-f="pz"]').forEach((el) => set(el, round(l.p[2] * 100, 1)));
		qa('[data-f="rx"]').forEach((el) => set(el, round(l.r[0], 1)));
		qa('[data-f="ry"]').forEach((el) => set(el, round(l.r[1], 1)));
		qa('[data-f="rz"]').forEach((el) => set(el, round(l.r[2], 1)));
		qa('[data-f="sx"]').forEach((el) => set(el, round(l.s[0] * 100, 1)));
		qa('[data-f="sy"]').forEach((el) => set(el, round(l.s[1] * 100, 1)));
		set(q('[data-f="fit"]'), l.fit);
		qa('[data-crop]').forEach((el) => set(el, round(l.crop[+el.dataset.crop] * 100, 1)));
		renderKeys(l, set);
		set(q('[data-l="sound"]'), l.sound);
		set(q('[data-l="loop"]'), l.loop);
		set(q('[data-l="fade"]'), l.fade);
		qa('[data-l="start"]').forEach((el) => set(el, l.start));
		qa('[data-l="volume"]').forEach((el) => set(el, l.volume == null ? 100 : l.volume));
		qa('[data-only="video"]').forEach((el) => { el.hidden = l.type !== 'video'; });
		q('[data-vol]').hidden = l.type !== 'video' || !l.sound;
		q('[data-act="toggle-visible"]').classList.toggle('is-off', !l.visible);
		q('[data-act="toggle-lock"]').classList.toggle('is-on', l.locked);
		setIcon(q('[data-act="toggle-visible"]'), l.visible ? 'eye' : 'eye-off');
		setIcon(q('[data-act="toggle-lock"]'), l.locked ? 'lock' : 'unlock');
	}

	qa('[data-f]').forEach((el) => {
		el.addEventListener('focus', pushUndo);
		if (el.type === 'range') el.addEventListener('pointerdown', pushUndo);
		el.addEventListener('input', () => {
			const l = sel();
			if (!l) return;
			const f = el.dataset.f;
			if (f === 'fit') {
				pushUndo();
				l.fit = el.value;
			} else {
				const v = parseFloat(el.value);
				if (!Number.isFinite(v)) return;
				if (f[0] === 'p') l.p['xyz'.indexOf(f[1])] = round(v / 100);
				if (f[0] === 'r') l.r['xyz'.indexOf(f[1])] = round(v, 2);
				if (f[0] === 's') {
					const i = f[1] === 'x' ? 0 : 1;
					const next = Math.max(0.01, v / 100);
					if (q('[data-lock]').checked) {
						const ratio = next / l.s[i];
						l.s = l.s.map((s) => round(s * ratio));
					}
					l.s[i] = round(next);
				}
			}
			syncLayer(l);
			lastScale = media[l.id].mesh.scale.clone();
			save();
			fillPanel();
		});
	});

	qa('[data-crop]').forEach((el) => {
		el.addEventListener('focus', pushUndo);
		el.addEventListener('input', () => {
			const l = sel();
			const v = parseFloat(el.value);
			if (!l || !Number.isFinite(v)) return;
			const i = +el.dataset.crop;
			const other = l.crop[i % 2 === 0 ? 2 - i : 4 - i];
			l.crop[i] = round(Math.max(0, Math.min(95 - other * 100, v)) / 100);
			if (l.fit === 'target') l.fit = 'media';
			syncLayer(l);
			save();
			fillPanel();
		});
	});

	/* ---------- Odstraňované farby: zbaliteľné riadky ---------- */
	// i = 0 je hlavná farba (priamo v l.chroma), 1–3 sú l.chroma.extra.
	const keyOf = (l, i) => (i === 0 ? l.chroma : l.chroma.extra[i - 1]);
	const keyCount = (l) => (l.chroma.removed ? 0 : 1 + (l.chroma.extra || []).length);
	const openKeys = new Set();
	function syncOn(l) {
		const c = l.chroma;
		c.on = !c.removed && (!c.hide || (c.extra || []).some((e) => !e.hide));
	}
	function renderKeys(l, set) {
		const box = q('[data-keys]');
		const n = keyCount(l);
		const sig = `${l.id}:${n}:` + [...openKeys].join(',');
		if (box.dataset.sig !== sig) {
			box.dataset.sig = sig;
			const sl = (i, k, t) => `<label>${t} <output data-ko="${k}" data-i="${i}"></output><input type="range" min="0" max="100" data-kf="${k}" data-i="${i}"></label>`;
			let html = '';
			for (let i = 0; i < n; i++) {
				const open = openKeys.has(`${l.id}:${i}`);
				html += `<div class="bx-key${open ? ' is-open' : ''}" data-i="${i}"><div class="bx-colorrow">`
					+ `<input type="color" data-kc data-i="${i}">`
					+ `<button type="button" class="bx-btn bx-btn--ghost bx-btn--icon" data-act="pick-color" data-slot="${i}" title="Kvapkadlo">${icon('pipette')}</button>`
					+ `<button type="button" class="bx-btn bx-btn--ghost bx-btn--icon bx-key-del" data-act="toggle-key" data-slot="${i}" title="Zapnúť / vypnúť" data-keye="${i}"></button>`
					+ `<button type="button" class="bx-btn bx-btn--ghost bx-btn--icon" data-act="remove-color" data-slot="${i}" title="Zmazať farbu">${icon('trash')}</button>`
					+ `<button type="button" class="bx-key-more" data-act="toggle-key-open" data-slot="${i}" title="Nastavenia farby">${icon('down')}</button>`
					+ `</div><div class="bx-key-body">${sl(i, 'show', 'Priehľadnosť')}${sl(i, 'tol', 'Tolerancia')}${sl(i, 'soft', 'Mäkkosť okraja')}${sl(i, 'spill', 'Potlačiť presvit farby')}</div></div>`;
			}
			box.innerHTML = html;
		}
		for (let i = 0; i < n; i++) {
			const k = keyOf(l, i);
			set(q(`[data-kc][data-i="${i}"]`), k.color);
			['show', 'tol', 'soft', 'spill'].forEach((f) => { set(q(`[data-kf="${f}"][data-i="${i}"]`), k[f]); q(`[data-ko="${f}"][data-i="${i}"]`).textContent = k[f]; });
			const eye = q(`[data-keye="${i}"]`);
			eye.innerHTML = icon(k.hide ? 'eye-off' : 'eye');
			q(`.bx-key[data-i="${i}"]`).classList.toggle('is-off', !!k.hide);
		}
		q('[data-act="add-color"]').hidden = n >= 4;
	}
	q('[data-keys]').addEventListener('pointerdown', (e) => { if (e.target.matches('[data-kc],[data-kf]')) pushUndo(); });
	q('[data-keys]').addEventListener('input', (e) => {
		const l = sel();
		const el = e.target;
		if (!l) return;
		const k = keyOf(l, +el.dataset.i);
		if (el.matches('[data-kc]')) k.color = el.value;
		else if (el.matches('[data-kf]')) k[el.dataset.kf] = parseInt(el.value, 10);
		else return;
		syncLayer(l);
		save();
		fillPanel();
	});

	qa('[data-l]').forEach((el) => {
		el.addEventListener('focus', pushUndo);
		el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => {
			const l = sel();
			if (!l) return;
			const k = el.dataset.l;
			if (el.type === 'checkbox') {
				pushUndo();
				l[k] = el.checked;
				// Zvuk môže mať len jedna vrstva.
				if (k === 'sound' && el.checked) layers.forEach((o) => { if (o !== l) o.sound = false; });
			} else if (k === 'start') {
				l.start = Math.max(0, round(parseFloat(el.value) || 0, 2));
			} else if (k === 'volume') {
				l.volume = Math.max(0, Math.min(100, parseInt(el.value, 10) || 0));
				if (media[l.id] && media[l.id].el) media[l.id].el.volume = l.volume / 100;
			} else {
				l[k] = el.value;
			}
			renderList();
			updateDuration();
			save();
			fillPanel();
		});
	});

	q('[data-checker]').addEventListener('change', updateTargetMaterial);

	/* ---------- Akcie ---------- */

	form.addEventListener('click', (e) => {
		const btn = e.target.closest('button');
		if (!btn || !form.contains(btn) || btn.type === 'submit') return;
		if (btn.dataset.view) setView(btn.dataset.view);
		if (btn.dataset.tool) setTool(btn.dataset.tool);
		const act = btn.dataset.act;
		if (!act) return;
		const l = sel();
		switch (act) {
		case 'undo': undo(); break;
		case 'add-layer': pickMedia('any', (a) => addLayer(a.type === 'image' ? 'image' : 'video', a)); break;
		case 'add-video': pickMedia('video', (a) => addLayer('video', a)); break;
		case 'add-image': pickMedia('image', (a) => addLayer('image', a)); break;
		case 'pick-target': pickMedia('image', setTargetFromAttachment); break;
		case 'select-work': select(null); break;
		case 'replace':
			if (l) pickMedia(l.type, (a) => { pushUndo(); l.media = a.id; l.url = a.url; l.ma = a.width && a.height ? round(a.height / a.width, 5) : 0; syncAll(); save(); });
			break;
		case 'duplicate':
			if (l) {
				pushUndo();
				const copy = { ...JSON.parse(JSON.stringify(l)), id: uid(), name: l.name + ' (kópia)', sound: false };
				copy.p = [l.p[0] + 0.05, l.p[1] - 0.05, l.p[2]];
				layers.splice(layers.indexOf(l) + 1, 0, copy);
				syncAll();
				select(copy.id);
				save();
			}
			break;
		case 'toggle-visible': if (l) { pushUndo(); l.visible = !l.visible; syncAll(); fillPanel(); save(); } break;
		case 'toggle-lock': if (l) { pushUndo(); l.locked = !l.locked; syncAll(); fillPanel(); save(); } break;
		case 'delete':
			if (l && window.confirm(`Zmazať vrstvu „${l.name}“?`)) {
				pushUndo();
				layers.splice(layers.indexOf(l), 1);
				select(null);
				syncAll();
				save();
			}
			break;
		case 'fit':
			if (l) {
				pushUndo();
				// Orezať súbor tak, aby presne pokryl dielo (ako „Scale & Crop to Trigger Image“).
				const ma = l.ma || targetAspect;
				l.crop = [0, 0, 0, 0];
				if (ma > targetAspect) {
					const c = (1 - targetAspect / ma) / 2;
					l.crop = [0, round(c), 0, round(c)];
				} else if (ma < targetAspect) {
					const c = (1 - ma / targetAspect) / 2;
					l.crop = [round(c), 0, round(c), 0];
				}
				l.fit = 'media';
				l.p = [0, 0, 0];
				l.r = [0, 0, 0];
				l.s = [1, 1];
				syncLayer(l);
				save();
				fillPanel();
				frameCamera();
			}
			break;
		case 'reset-crop': if (l) { pushUndo(); l.crop = [0, 0, 0, 0]; syncLayer(l); save(); fillPanel(); } break;
		case 'pick-color': {
			const slot = +(btn.dataset.slot || 0);
			if (picking && pickSlot === slot) setPicking(false);
			else { pickSlot = slot; setPicking(true); }
			break;
		}
		case 'toggle-key':
			if (l) {
				pushUndo();
				const k = keyOf(l, +btn.dataset.slot);
				k.hide = !k.hide;
				syncOn(l);
				syncLayer(l);
				save();
				fillPanel();
			}
			break;
		case 'toggle-key-open':
			if (l) {
				const id = `${l.id}:${btn.dataset.slot}`;
				if (openKeys.has(id)) openKeys.delete(id); else openKeys.add(id);
				fillPanel();
			}
			break;
		case 'add-color':
			if (l && l.chroma.removed) {
				// Všetky farby boli zmazané: nová farba sa stane hlavnou.
				pushUndo();
				Object.assign(l.chroma, { removed: false, on: true, hide: false, color: '#ffffff', show: 0 });
				syncLayer(l);
				save();
				fillPanel();
				pickSlot = 0;
				setPicking(true);
			} else if (l && (l.chroma.extra || []).length < 3) {
				pushUndo();
				l.chroma.extra = [...(l.chroma.extra || []), { ...normExtra('#ffffff', l.chroma), show: 0, hide: false }];
				syncOn(l);
				syncLayer(l);
				save();
				fillPanel();
				pickSlot = l.chroma.extra.length;
				setPicking(true);
			}
			break;
		case 'remove-color':
			if (l) {
				pushUndo();
				const slot = +btn.dataset.slot;
				const ex = l.chroma.extra || [];
				if (slot > 0) l.chroma.extra = ex.filter((c, i) => i !== slot - 1);
				else if (ex.length) {
					// Zmazaná prvá farba: jej miesto zaujme nasledujúca.
					const [first, ...rest] = ex;
					Object.assign(l.chroma, { color: first.color, show: first.show, hide: !!first.hide, tol: first.tol, soft: first.soft, spill: first.spill, extra: rest });
				} else Object.assign(l.chroma, { on: false, removed: true });
				syncOn(l);
				if (picking) setPicking(false);
				syncLayer(l);
				save();
				fillPanel();
			}
			break;
		case 'crop-mode': setCrop(!cropping); break;
		case 'play': togglePlay(); break;
		case 'stop': stopClock(); break;
		default: break;
		}
	});

	function addLayer(type, a) {
		pushUndo();
		const l = defaults(type);
		l.media = a.id;
		l.url = a.url;
		l.name = (a.title || l.name).slice(0, 60);
		l.ma = a.width && a.height ? round(a.height / a.width, 5) : 0;
		if (type === 'video' && !layers.some((o) => o.sound)) l.sound = true;
		if (type === 'video') l.loop = true;
		layers.push(l);
		syncAll();
		select(l.id);
		save();
		frameCamera();
	}

	const frames = {};
	function pickMedia(type, done) {
		if (!window.wp || !wp.media) { message('Knižnica médií sa nenačítala. Obnov stránku.'); return; }
		frames[type] = frames[type] || wp.media({
			title: type === 'image' ? 'Vyber obrázok' : type === 'video' ? 'Vyber video' : 'Vyber video alebo obrázok',
			button: { text: 'Použiť' },
			library: { type: type === 'any' ? ['video', 'image'] : type },
			multiple: false,
		});
		frames[type].off('select');
		frames[type].on('select', () => {
			const a = frames[type].state().get('selection').first().toJSON();
			if (a.type === 'video' && a.filesizeInBytes > 25 * 1024 * 1024) {
				window.alert(`Video má ${Math.round(a.filesizeInBytes / 1048576)} MB. Na mobilných dátach sa bude dlho načítavať – odporúčame do 20 MB.`);
			}
			done(a);
		});
		frames[type].open();
		// Vždy otvoriť knižnicu, nie záložku nahrávania.
		try { frames[type].content.mode('browse'); } catch (e) { /* staršie WP */ }
	}

	function setTargetFromAttachment(a) {
		const url = a.sizes ? (a.sizes.large || a.sizes.full || {}).url || a.url : a.url;
		q('[name="ars_target_id"]').value = a.id;
		['[data-trigger-preview]', '[data-chip-img]'].forEach((s) => {
			const el = q(s);
			if (s === '[data-chip-img]') el.innerHTML = '';
			else { const e = el.querySelector('.bx-trigger__empty'); if (e) e.remove(); }
			el.style.backgroundImage = `url("${url}")`;
		});
		setDirty();
		setTarget(url);
		checkSimilar(a.sizes && a.sizes.medium ? a.sizes.medium.url : url);
	}

	/* ---------- Podobnosť s fotkami iných diel ---------- */
	// dHash (64 bitov) + korelácia 32×32 v odtieňoch sivej. Engine (8th Wall) si veľmi podobné fotky môže zameniť.
	const grayCache = {};
	function gray(url, w, h) {
		const key = url + '|' + w + 'x' + h;
		if (!grayCache[key]) {
			grayCache[key] = new Promise((resolve) => {
				const img = new Image();
				img.crossOrigin = 'anonymous';
				img.onload = () => {
					try {
						const c = document.createElement('canvas');
						c.width = w; c.height = h;
						const x = c.getContext('2d', { willReadFrequently: true });
						x.drawImage(img, 0, 0, w, h);
						const d = x.getImageData(0, 0, w, h).data;
						const g = new Float32Array(w * h);
						for (let i = 0; i < w * h; i++) g[i] = 0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2];
						resolve(g);
					} catch (e) { resolve(null); }
				};
				img.onerror = () => resolve(null);
				img.src = url;
			});
		}
		return grayCache[key];
	}
	async function features(url) {
		const [d, n] = await Promise.all([gray(url, 9, 8), gray(url, 32, 32)]);
		if (!d || !n) return null;
		const bits = [];
		for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) bits.push(d[y * 9 + x] > d[y * 9 + x + 1] ? 1 : 0);
		let m = 0;
		n.forEach((v) => { m += v; });
		m /= n.length;
		let s = 0;
		const z = n.map((v) => v - m);
		z.forEach((v) => { s += v * v; });
		s = Math.sqrt(s) || 1;
		return { bits, z: z.map((v) => v / s) };
	}
	function similarity(a, b) {
		let ham = 0;
		for (let i = 0; i < 64; i++) ham += a.bits[i] !== b.bits[i] ? 1 : 0;
		let ncc = 0;
		for (let i = 0; i < a.z.length; i++) ncc += a.z[i] * b.z[i];
		return { ham, ncc };
	}
	let others = [];
	try { others = JSON.parse(form.dataset.others || '[]'); } catch (e) { others = []; }
	let similarRun = 0;
	async function checkSimilar(url) {
		const box = q('[data-similar]');
		if (!box || !url || !others.length) { if (box) box.hidden = true; return; }
		const run = ++similarRun;
		const mine = await features(url);
		if (!mine || run !== similarRun) return;
		const hits = [];
		for (const o of others) {
			const f = await features(o.url);
			if (!f) continue;
			const { ham, ncc } = similarity(mine, f);
			if (ham <= 12 || ncc >= 0.9) hits.push({ o, score: Math.max(1 - ham / 64, ncc) });
		}
		if (run !== similarRun) return;
		hits.sort((a, b) => b.score - a.score);
		if (!hits.length) { box.hidden = true; box.innerHTML = ''; return; }
		box.innerHTML = '';
		const p = document.createElement('p');
		p.innerHTML = '<strong>Pozor, fotka je veľmi podobná inému dielu.</strong> Kamera si ich môže zameniť. Orež fotku na časť, ktorou sa dielo odlišuje, alebo použi detail.';
		box.appendChild(p);
		const ul = document.createElement('ul');
		hits.slice(0, 4).forEach(({ o, score }) => {
			const li = document.createElement('li');
			const im = document.createElement('img');
			im.src = o.url; im.alt = '';
			const a = document.createElement('a');
			a.href = o.edit; a.target = '_blank'; a.textContent = o.title || 'Bez názvu';
			const sm = document.createElement('small');
			sm.textContent = ' · zhoda ' + Math.round(score * 100) + ' %';
			li.append(im, a, sm);
			ul.appendChild(li);
		});
		box.appendChild(ul);
		box.hidden = false;
	}
	if (form.dataset.target) checkSimilar(form.dataset.target);

	/* ---------- Pohľady a nástroje ---------- */

	function setTool(tool) {
		if (cropping) setCrop(false);
		tc.setMode(tool);
		qa('[data-tool]').forEach((b) => b.classList.toggle('is-active', b.dataset.tool === tool));
		const l = sel();
		if (l && media[l.id]) lastScale = media[l.id].mesh.scale.clone();
		applyAxes();
	}

	function applyAxes() {
		const flat = view === '2d';
		const mode = tc.mode;
		tc.showX = !(flat && mode === 'rotate');
		tc.showY = !(flat && mode === 'rotate');
		tc.showZ = mode === 'translate' ? !flat : mode === 'rotate';
		if (mode === 'scale') tc.showZ = false;
	}

	function setView(next) {
		view = next;
		qa('[data-view]').forEach((b) => b.classList.toggle('is-active', b.dataset.view === next));
		form.classList.toggle('is-preview', next === 'preview');
		camera = next === '2d' ? ortho : persp;
		tc.camera = camera;
		orbitO.enabled = camera === ortho;
		orbitP.enabled = camera === persp;
		grid.visible = next === '3d';
		frame.visible = next !== 'preview';
		if (next === 'preview') startClock(0);
		else stopClock();
		attachGizmo();
		applyAxes();
		frameCamera();
	}

	/* ---------- Časová os ---------- */

	const clock = { playing: false, t0: 0, offset: 0 };
	let duration = 0;
	const now = () => (clock.playing ? clock.offset + (performance.now() - clock.t0) / 1000 : clock.offset);

	function updateDuration() {
		duration = 0;
		layers.forEach((l) => {
			const m = media[l.id];
			const len = l.type === 'video' && m && m.el && Number.isFinite(m.el.duration) ? m.el.duration : 0;
			duration = Math.max(duration, (l.start || 0) + len);
		});
		duration = Math.round(duration * 10) / 10;
		q('[data-duration]').textContent = String(duration);
	}

	function startClock(t) {
		clock.offset = t;
		clock.t0 = performance.now();
		clock.playing = true;
		setIcon(q('[data-act="play"]'), 'pause');
		layers.forEach((l) => {
			const m = media[l.id];
			if (!m || !m.el) return;
			m.el.loop = !!l.loop;
			m.el.muted = !l.sound; m.el.volume = (l.volume == null ? 100 : l.volume) / 100;
			m.el.pause();
			const local = t - (l.start || 0);
			m.el.currentTime = Math.max(0, local);
		});
	}
	function pauseClock() {
		clock.offset = now();
		clock.playing = false;
		setIcon(q('[data-act="play"]'), 'play');
		Object.values(media).forEach((m) => { if (m.el) m.el.pause(); });
	}
	function stopClock() {
		pauseClock();
		clock.offset = 0;
		Object.values(media).forEach((m) => { if (m.el) { m.el.muted = true; m.el.currentTime = 0; } });
	}
	function togglePlay() {
		if (clock.playing) pauseClock();
		else startClock(duration && now() >= duration ? 0 : now());
	}

	const scrub = q('[data-scrub]');
	scrub.addEventListener('input', () => {
		const t = (scrub.value / 1000) * (duration || 0);
		const wasPlaying = clock.playing;
		pauseClock();
		clock.offset = t;
		layers.forEach((l) => {
			const m = media[l.id];
			if (m && m.el) m.el.currentTime = Math.max(0, t - (l.start || 0));
		});
		if (wasPlaying) startClock(t);
	});

	function tickClock() {
		const t = now();
		const timing = clock.playing || view === 'preview';
		layers.forEach((l) => {
			const m = media[l.id];
			if (!m) return;
			const on = l.visible && !!l.url && (!timing || t >= (l.start || 0));
			m.mesh.visible = on;
			if (m.el && clock.playing) {
				const local = t - (l.start || 0);
				const shouldPlay = local >= 0 && (l.loop || local < (m.el.duration || Infinity));
				if (shouldPlay && m.el.paused) { m.el.muted = !l.sound; m.el.volume = (l.volume == null ? 100 : l.volume) / 100; m.el.play().catch(() => { m.el.muted = true; m.el.play().catch(() => {}); }); }
				if (!shouldPlay && !m.el.paused) m.el.pause();
			}
		});
		if (clock.playing && duration && t >= duration && !layers.some((l) => l.loop)) pauseClock();
		const fmt = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${(s % 60).toFixed(1).padStart(4, '0')}`;
		q('[data-time]').textContent = fmt(Math.max(0, t));
		if (!scrub.matches(':active') && duration) scrub.value = String(Math.min(1000, Math.round((t % (duration || 1)) / duration * 1000)));
	}

	/* ---------- Výber na plátne a kvapkadlo ---------- */

	const raycaster = new THREE.Raycaster();
	const pointer = new THREE.Vector2();
	let downAt = null;

	let pickSlot = 0;
	function setPicking(on) {
		const l = sel();
		picking = on && !!l && !!media[l.id];
		form.classList.toggle('is-picking', picking);
		q('[data-pickhint]').hidden = !picking;
		qa('[data-act="pick-color"]').forEach((b) => b.classList.toggle('is-active', picking && +(b.dataset.slot || 0) === pickSlot));
		attachGizmo();
	}

	renderer.domElement.addEventListener('pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
	renderer.domElement.addEventListener('pointerup', (e) => {
		if (!downAt || dragging) { downAt = null; return; }
		const moved = Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]);
		downAt = null;
		if (moved > 6 || view === 'preview') return;
		const rect = renderer.domElement.getBoundingClientRect();
		pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
		raycaster.setFromCamera(pointer, camera);
		if (picking) {
			const l = sel();
			const hit = raycaster.intersectObject(media[l.id].mesh)[0];
			if (!hit || !hit.uv) return;
			const color = sampleLayer(l, hit.uv);
			if (!color) return;
			pushUndo();
			// Vybraná farba hneď zmizne (priehľadnosť 0).
			if (pickSlot > 0 && l.chroma.extra && l.chroma.extra.length >= pickSlot) Object.assign(l.chroma.extra[pickSlot - 1], { color, show: 0, hide: false });
			else Object.assign(l.chroma, { color, show: 0, hide: false });
			syncOn(l);
			syncLayer(l);
			save();
			fillPanel();
			setPicking(false);
			return;
		}
		if (tc.dragging || tc.axis) return;
		// Klik na vrstvu ju vyberie (najvrchnejšia viditeľná), klik mimo vyberie dielo.
		const meshes = layers.map((l) => media[l.id] && media[l.id].mesh).filter((m) => m && m.visible);
		const hits = raycaster.intersectObjects(meshes);
		if (hits.length) {
			hits.sort((a, b) => b.object.renderOrder - a.object.renderOrder);
			select(hits[0].object.userData.id);
		} else {
			select(null);
		}
	});

	const sampler = document.createElement('canvas');
	function sampleLayer(l, uv) {
		const m = media[l.id];
		const src = m.el || (m.tex && m.tex.image);
		const w = m.el ? m.el.videoWidth : src && src.width;
		const h = m.el ? m.el.videoHeight : src && src.height;
		if (!w || !h) return null;
		const k = Math.min(1, 960 / Math.max(w, h));
		sampler.width = Math.round(w * k);
		sampler.height = Math.round(h * k);
		const ctx = sampler.getContext('2d', { willReadFrequently: true });
		ctx.drawImage(src, 0, 0, sampler.width, sampler.height);
		const x = Math.min(sampler.width - 3, Math.max(0, Math.round(uv.x * sampler.width) - 1));
		const y = Math.min(sampler.height - 3, Math.max(0, Math.round((1 - uv.y) * sampler.height) - 1));
		try {
			const d = ctx.getImageData(x, y, 3, 3).data;
			let r = 0; let g = 0; let b = 0;
			for (let i = 0; i < d.length; i += 4) { r += d[i]; g += d[i + 1]; b += d[i + 2]; }
			return rgbToHex(r / 9, g / 9, b / 9);
		} catch (err) {
			message('Súbor je na inom serveri, ktorý nedovolí čítať farby. Vyber farbu ručne.');
			return null;
		}
	}

	/* ---------- Dielo (trigger) ---------- */

	function setTarget(url) {
		targetUrl = url || '';
		if (targetTex) { targetTex.dispose(); targetTex = null; }
		if (!targetUrl) { updateTargetMaterial(); refresh(); return; }
		loader.load(targetUrl, (tex) => {
			tex.encoding = THREE.sRGBEncoding;
			targetTex = tex;
			if (tex.image && tex.image.width) targetAspect = tex.image.height / tex.image.width;
			updateTargetMaterial();
			layers.forEach(syncLayer);
			frameCamera();
			refresh();
		}, undefined, () => message('Fotku diela sa nepodarilo načítať.'));
	}

	function updateTargetMaterial() {
		const checker = q('[data-checker]').checked;
		targetMat.map = checker ? checkerTex : targetTex;
		targetMat.color.set(targetMat.map ? 0xffffff : 0x9a9a96);
		if (checker) checkerTex.repeat.set(8, 8 * targetAspect);
		targetMat.needsUpdate = true;
		targetMesh.geometry.dispose();
		targetMesh.geometry = new THREE.PlaneGeometry(1, targetAspect);
		frame.geometry.dispose();
		frame.geometry = new THREE.EdgesGeometry(targetMesh.geometry);
		grid.position.y = -targetAspect / 2;
	}

	/* ---------- Kamera a vykresľovanie ---------- */

	function frameCamera() {
		const w = stage.clientWidth || 1;
		const h = stage.clientHeight || 1;
		const aspect = w / h;
		let size = Math.max(1, targetAspect);
		layers.forEach((l) => { size = Math.max(size, Math.abs(l.s[0]) + Math.abs(l.p[0]) * 2, Math.abs(l.s[1]) * layerHeight(l) + Math.abs(l.p[1]) * 2); });
		size *= 1.25;
		const halfH = Math.max(size / 2, size / 2 / aspect);
		ortho.left = -halfH * aspect;
		ortho.right = halfH * aspect;
		ortho.top = halfH;
		ortho.bottom = -halfH;
		ortho.zoom = 1;
		ortho.position.set(0, 0, 10);
		orbitO.target.set(0, 0, 0);
		ortho.updateProjectionMatrix();
		orbitO.update();
		persp.aspect = aspect;
		const dist = halfH / Math.tan((persp.fov * deg) / 2) * 1.05;
		const dir = view === 'preview' ? new THREE.Vector3(0.25, 0.08, 1) : new THREE.Vector3(0.6, 0.35, 1);
		persp.position.copy(dir.normalize().multiplyScalar(dist));
		persp.updateProjectionMatrix();
		orbitP.target.set(0, 0, 0);
		orbitP.update();
	}

	function resize() {
		const w = stage.clientWidth;
		const h = stage.clientHeight;
		if (!w || !h) return;
		renderer.setSize(w, h, false);
		const aspect = w / h;
		const halfH = (ortho.top - ortho.bottom) / 2;
		ortho.left = -halfH * aspect;
		ortho.right = halfH * aspect;
		ortho.updateProjectionMatrix();
		persp.aspect = aspect;
		persp.updateProjectionMatrix();
	}
	new ResizeObserver(resize).observe(stage);

	function refresh() {
		q('[data-empty]').hidden = !!targetUrl || layers.length > 0;
	}

	let msgTimer = null;
	function message(text) {
		const el = q('[data-msg]');
		clearTimeout(msgTimer);
		el.textContent = text;
		el.hidden = !text;
		if (text) msgTimer = setTimeout(() => { el.hidden = true; }, 8000);
	}

	document.addEventListener('keydown', (e) => {
		const typing = ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement.tagName);
		if ((e.ctrlKey || e.metaKey) && e.key === 'z' && !e.shiftKey && !typing) { e.preventDefault(); undo(); return; }
		if (typing) return;
		if (e.key === 'w') setTool('translate');
		if (e.key === 'e') setTool('rotate');
		if (e.key === 'r') setTool('scale');
		if (e.key === 'c') setCrop(!cropping);
		if (e.key === 'Escape') { setPicking(false); setCrop(false); }
		if ((e.key === 'Delete' || e.key === 'Backspace') && sel()) { e.preventDefault(); q('[data-act="delete"]').click(); }
	});

	/* ---------- Orez na plátne (ťahanie okrajov, obsah ostáva na mieste) ---------- */
	const SVGNS = 'http://www.w3.org/2000/svg';
	const cropUi = document.createElementNS(SVGNS, 'svg');
	cropUi.setAttribute('class', 'bx-cropui');
	cropUi.innerHTML = '<path class="bx-cropui__shade" fill-rule="evenodd"/><polygon class="bx-cropui__full"/><polygon class="bx-cropui__box"/>'
		+ ['0', '1', '2', '3'].map((i) => `<g class="bx-cropui__h" data-edge="${i}"><line/><line class="hit"/></g>`).join('');
	stage.appendChild(cropUi);
	cropUi.style.display = 'none';

	function setCrop(on) {
		const l = sel();
		const next = !!on && !!l && !!media[l.id] && !!l.url && !l.locked && view !== 'preview';
		if (next && !cropping && l.fit === 'target') {
			// Prepni na vlastný pomer strán tak, aby sa obraz nezmenil.
			const h = layerHeight(l);
			l.fit = 'media';
			l.s = [l.s[0], round(l.s[1] * h / layerHeight(l))];
			syncLayer(l);
		}
		cropping = next;
		q('[data-act="crop-mode"]').classList.toggle('is-active', cropping);
		qa('[data-tool]').forEach((b) => b.classList.toggle('is-active', !cropping && b.dataset.tool === tc.mode));
		form.classList.toggle('is-cropping', cropping);
		attachGizmo();
	}

	/** Celé médium vrstvy v súradniciach scény: stred, rozmery, otočenie. */
	function mediaFrame(l) {
		const mesh = media[l.id].mesh;
		const [cl, ct, cr, cb] = l.crop;
		const fw = Math.max(0.05, 1 - cl - cr);
		const fh = Math.max(0.05, 1 - ct - cb);
		const Mw = l.s[0] / fw;
		const Mh = (l.s[1] * layerHeight(l)) / fh;
		const quat = mesh.quaternion.clone();
		const off = new THREE.Vector3((cl + fw / 2 - 0.5) * Mw, -(ct + fh / 2 - 0.5) * Mh, 0).applyQuaternion(quat);
		return { Mw, Mh, quat, c: new THREE.Vector3().fromArray(l.p).sub(off) };
	}
	function framePoint(fr, u, v) {
		return new THREE.Vector3((u - 0.5) * fr.Mw, -(v - 0.5) * fr.Mh, 0).applyQuaternion(fr.quat).add(fr.c);
	}
	function toScreen(p3) {
		const r = renderer.domElement.getBoundingClientRect();
		const v = p3.clone().project(camera);
		return [(v.x + 1) / 2 * r.width, (1 - v.y) / 2 * r.height];
	}
	// Celé médium priesvitne pod orezom, aby bolo vidno, čo sa odreže.
	const ghost = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), new THREE.MeshBasicMaterial({ transparent: true, opacity: 0.35, depthWrite: false }));
	ghost.renderOrder = 5;
	ghost.visible = false;
	scene.add(ghost);
	function drawCrop() {
		const l = sel();
		if (!cropping || !l || !media[l.id]) { cropUi.style.display = 'none'; ghost.visible = false; return; }
		cropUi.style.display = '';
		const fr = mediaFrame(l);
		const tex = media[l.id].tex;
		if (ghost.material.map !== tex) { ghost.material.map = tex || null; ghost.material.needsUpdate = true; }
		ghost.position.copy(fr.c);
		ghost.quaternion.copy(fr.quat);
		ghost.scale.set(fr.Mw, fr.Mh, 1);
		ghost.visible = !!tex;
		const [cl, ct, cr, cb] = l.crop;
		const pts = (rect) => rect.map(([u, v]) => toScreen(framePoint(fr, u, v)));
		const full = pts([[0, 0], [1, 0], [1, 1], [0, 1]]);
		const box = pts([[cl, ct], [1 - cr, ct], [1 - cr, 1 - cb], [cl, 1 - cb]]);
		const poly = (a) => a.map((p) => p.join(',')).join(' ');
		const path = (a) => 'M' + a.map((p) => p.join(',')).join('L') + 'Z';
		cropUi.querySelector('.bx-cropui__shade').setAttribute('d', path(full) + path(box));
		cropUi.querySelector('.bx-cropui__full').setAttribute('points', poly(full));
		cropUi.querySelector('.bx-cropui__box').setAttribute('points', poly(box));
		// Úchopy na hranách: 0 = ľavo, 1 = hore, 2 = vpravo, 3 = dole.
		const edges = [[box[3], box[0]], [box[0], box[1]], [box[1], box[2]], [box[2], box[3]]];
		edges.forEach(([a, b], i) => {
			const mx = (a[0] + b[0]) / 2, my = (a[1] + b[1]) / 2;
			const dx = b[0] - a[0], dy = b[1] - a[1];
			const len = Math.hypot(dx, dy) || 1;
			const k = Math.min(18, len / 3) / len;
			cropUi.querySelectorAll(`[data-edge="${i}"] line`).forEach((ln) => {
				ln.setAttribute('x1', mx - dx * k); ln.setAttribute('y1', my - dy * k);
				ln.setAttribute('x2', mx + dx * k); ln.setAttribute('y2', my + dy * k);
			});
		});
	}

	let cropDrag = null;
	cropUi.addEventListener('pointerdown', (e) => {
		const h = e.target.closest('[data-edge]');
		const l = sel();
		if (!h || !l) return;
		e.preventDefault();
		e.stopPropagation();
		pushUndo();
		cropUi.setPointerCapture(e.pointerId);
		cropDrag = { edge: +h.dataset.edge, fr: mediaFrame(l) };
	});
	cropUi.addEventListener('pointermove', (e) => {
		const l = sel();
		if (!cropDrag || !l) return;
		const { fr, edge } = cropDrag;
		const r = renderer.domElement.getBoundingClientRect();
		pointer.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
		raycaster.setFromCamera(pointer, camera);
		const plane = new THREE.Plane().setFromNormalAndCoplanarPoint(new THREE.Vector3(0, 0, 1).applyQuaternion(fr.quat), fr.c);
		const hit = raycaster.ray.intersectPlane(plane, new THREE.Vector3());
		if (!hit) return;
		const local = hit.sub(fr.c).applyQuaternion(fr.quat.clone().invert());
		const u = local.x / fr.Mw + 0.5;
		const v = -local.y / fr.Mh + 0.5;
		const c = l.crop.slice();
		const MIN = 0.05;
		if (edge === 0) c[0] = Math.min(Math.max(0, u), 1 - c[2] - MIN);
		if (edge === 2) c[2] = Math.min(Math.max(0, 1 - u), 1 - c[0] - MIN);
		if (edge === 1) c[1] = Math.min(Math.max(0, v), 1 - c[3] - MIN);
		if (edge === 3) c[3] = Math.min(Math.max(0, 1 - v), 1 - c[1] - MIN);
		l.crop = c.map((x) => round(x));
		const [cl, ct, cr, cb] = l.crop;
		const fw = 1 - cl - cr, fh = 1 - ct - cb;
		l.s = [round(fr.Mw * fw), round((fr.Mh * fh) / layerHeight(l))];
		l.p = framePoint(fr, cl + fw / 2, ct + fh / 2).toArray().map((x) => round(x));
		syncLayer(l);
		drawCrop();
	});
	const endCrop = () => {
		if (!cropDrag) return;
		cropDrag = null;
		const l = sel();
		if (l) { lastScale = media[l.id].mesh.scale.clone(); save(); fillPanel(); }
	};
	cropUi.addEventListener('pointerup', endCrop);
	cropUi.addEventListener('pointercancel', endCrop);

	renderer.setAnimationLoop(() => {
		if (camera === persp) orbitP.update();
		tickClock();
		renderer.render(scene, camera);
		if (cropping) drawCrop();
	});

	// Štart
	updateTargetMaterial();
	syncAll();
	save(false);
	resize();
	frameCamera();
	setTarget(targetUrl);
	select(null);
}

function makeChecker() {
	const c = document.createElement('canvas');
	c.width = c.height = 32;
	const ctx = c.getContext('2d');
	ctx.fillStyle = '#ffffff';
	ctx.fillRect(0, 0, 32, 32);
	ctx.fillStyle = '#c8cbd0';
	ctx.fillRect(0, 0, 16, 16);
	ctx.fillRect(16, 16, 16, 16);
	const tex = new THREE.CanvasTexture(c);
	tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
	tex.magFilter = THREE.NearestFilter;
	tex.encoding = THREE.sRGBEncoding;
	return tex;
}
