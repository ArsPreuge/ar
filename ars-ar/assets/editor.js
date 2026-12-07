/**
 * Editor scény v adminovi: umiestnenie videa voči dielu v 2D / 3D a odstránenie farby z videa.
 * Výsledok sa ukladá do skrytých polí ars_scene a ars_chroma a uloží sa spolu s dielom.
 */
import * as THREE from './vendor/three/three.module.js';
import { OrbitControls } from './vendor/three/OrbitControls.js';
import { TransformControls } from './vendor/three/TransformControls.js';

const { applyChroma, CHROMA_DEFAULTS, rgbToHex } = await import(
	new URL('./chroma.js' + new URL(import.meta.url).search, import.meta.url).href
);

const root = document.querySelector('[data-editor]');
if (root) init(root);

function init(root) {
	const q = (sel) => root.querySelector(sel);
	const qa = (sel) => Array.from(root.querySelectorAll(sel));
	const stage = q('[data-stage]');
	const sceneInput = q('[name="ars_scene"]');
	const chromaInput = q('[name="ars_chroma"]');

	const parse = (el, def) => { try { return { ...def, ...JSON.parse(el.value || '{}') }; } catch (e) { return { ...def }; } };
	let state = parse(sceneInput, { fit: 'target', va: 0, p: [0, 0, 0], r: [0, 0, 0], s: [1, 1] });
	let chroma = parse(chromaInput, CHROMA_DEFAULTS);

	let targetUrl = root.dataset.target || '';
	let targetAspect = parseFloat(root.dataset.targetAspect) || 1;
	let libraryVideo = root.dataset.video || '';
	let view = '2d';
	let picking = false;

	/* ---------- Three.js ---------- */

	const renderer = new THREE.WebGLRenderer({ antialias: true });
	renderer.outputEncoding = THREE.sRGBEncoding;
	renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
	renderer.setClearColor(0x23282d);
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

	// Dielo
	const loader = new THREE.TextureLoader();
	const targetMat = new THREE.MeshBasicMaterial({ color: 0x3a3f44 });
	const targetMesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), targetMat);
	targetMesh.renderOrder = 0;
	scene.add(targetMesh);
	let targetTex = null;
	const checkerTex = makeChecker();

	const frame = new THREE.LineSegments(new THREE.EdgesGeometry(new THREE.PlaneGeometry(1, 1)), new THREE.LineBasicMaterial({ color: 0x8c8f94 }));
	scene.add(frame);
	const grid = new THREE.GridHelper(6, 24, 0x50575e, 0x3c434a);
	grid.visible = false;
	scene.add(grid);

	// Video
	const video = document.createElement('video');
	video.crossOrigin = 'anonymous';
	video.muted = true;
	video.loop = true;
	video.playsInline = true;
	video.setAttribute('playsinline', '');
	video.preload = 'auto';
	const videoTex = new THREE.VideoTexture(video);
	videoTex.encoding = THREE.sRGBEncoding;
	videoTex.minFilter = THREE.LinearFilter;
	videoTex.generateMipmaps = false;
	// V AR je video vždy nad obrazom z kamery, preto ho ani v editore nič nezakrýva.
	const videoMat = new THREE.MeshBasicMaterial({ map: videoTex, transparent: true, side: THREE.DoubleSide, depthTest: false });
	const setChroma = applyChroma(videoMat, chroma);
	const videoMesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), videoMat);
	videoMesh.renderOrder = 1;
	videoMesh.visible = false;
	scene.add(videoMesh);

	const tc = new TransformControls(ortho, renderer.domElement);
	tc.setSize(1.3);
	tc.attach(videoMesh);
	scene.add(tc);
	tc.addEventListener('dragging-changed', (e) => {
		orbitO.enabled = !e.value && camera === ortho;
		orbitP.enabled = !e.value && camera === persp;
		if (e.value) pushUndo();
	});
	tc.addEventListener('objectChange', () => fromMesh());

	/* ---------- Stav ↔ scéna ↔ polia ---------- */

	const deg = Math.PI / 180;
	const round = (v, n = 4) => Math.round(v * 10 ** n) / 10 ** n;
	const videoHeight = () => (state.fit === 'video' && state.va ? state.va : targetAspect);

	function toMesh() {
		videoMesh.geometry.dispose();
		videoMesh.geometry = new THREE.PlaneGeometry(1, videoHeight());
		videoMesh.position.fromArray(state.p);
		videoMesh.rotation.set(state.r[0] * deg, state.r[1] * deg, state.r[2] * deg);
		videoMesh.scale.set(state.s[0], state.s[1], 1);
	}

	let lastScale = null;
	function fromMesh() {
		const m = videoMesh;
		if (tc.mode === 'scale' && q('[data-lock]').checked && lastScale) {
			const ratio = lastScale.y / lastScale.x;
			if (Math.abs(m.scale.x - lastScale.x) >= Math.abs(m.scale.y - lastScale.y)) m.scale.y = m.scale.x * ratio;
			else m.scale.x = m.scale.y / ratio;
		}
		m.scale.x = Math.max(0.01, m.scale.x);
		m.scale.y = Math.max(0.01, m.scale.y);
		m.scale.z = 1;
		lastScale = m.scale.clone();
		state.p = m.position.toArray().map((v) => round(v));
		state.r = [m.rotation.x, m.rotation.y, m.rotation.z].map((v) => round(v / deg, 2));
		state.s = [round(m.scale.x), round(m.scale.y)];
		save();
		fillFields();
	}

	function fillFields() {
		const set = (f, v) => {
			const el = q(`[data-f="${f}"]`);
			if (el && document.activeElement !== el) el.value = v;
		};
		set('px', round(state.p[0] * 100, 1));
		set('py', round(state.p[1] * 100, 1));
		set('pz', round(state.p[2] * 100, 1));
		set('rx', round(state.r[0], 1));
		set('ry', round(state.r[1], 1));
		set('rz', round(state.r[2], 1));
		set('sx', round(state.s[0] * 100, 1));
		set('sy', round(state.s[1] * 100, 1));
		set('fit', state.fit);
		q('[data-c="on"]').checked = !!chroma.on;
		q('[data-c="color"]').value = chroma.color;
		['tol', 'soft', 'spill'].forEach((k) => {
			q(`[data-c="${k}"]`).value = chroma[k];
			q(`[data-out="${k}"]`).textContent = chroma[k];
		});
	}

	function save() {
		sceneInput.value = JSON.stringify(state);
		chromaInput.value = JSON.stringify(chroma);
	}

	/* ---------- Späť ---------- */

	const undoStack = [];
	const undoBtn = q('[data-act="undo"]');
	function pushUndo() {
		const snap = JSON.stringify({ state, chroma });
		if (undoStack[undoStack.length - 1] !== snap) undoStack.push(snap);
		if (undoStack.length > 50) undoStack.shift();
		undoBtn.disabled = false;
	}
	function undo() {
		const snap = undoStack.pop();
		undoBtn.disabled = !undoStack.length;
		if (!snap) return;
		({ state, chroma } = JSON.parse(snap));
		setChroma(chroma);
		toMesh();
		lastScale = videoMesh.scale.clone();
		save();
		fillFields();
	}

	/* ---------- Polia v paneli ---------- */

	qa('[data-f]').forEach((el) => {
		el.addEventListener('focus', pushUndo);
		el.addEventListener('input', () => {
			const f = el.dataset.f;
			if (f === 'fit') {
				pushUndo();
				state.fit = el.value;
			} else {
				const v = parseFloat(el.value);
				if (!Number.isFinite(v)) return;
				if (f[0] === 'p') state.p['xyz'.indexOf(f[1])] = round(v / 100);
				if (f[0] === 'r') state.r['xyz'.indexOf(f[1])] = round(v, 2);
				if (f[0] === 's') {
					const i = f[1] === 'x' ? 0 : 1;
					const next = Math.max(0.01, v / 100);
					if (q('[data-lock]').checked) {
						const ratio = next / state.s[i];
						state.s = state.s.map((s) => round(s * ratio));
					}
					state.s[i] = round(next);
				}
			}
			toMesh();
			lastScale = videoMesh.scale.clone();
			save();
			fillFields();
		});
	});

	qa('[data-c]').forEach((el) => {
		el.addEventListener('pointerdown', pushUndo);
		el.addEventListener('input', () => {
			const k = el.dataset.c;
			chroma[k] = el.type === 'checkbox' ? el.checked : el.type === 'range' ? parseInt(el.value, 10) : el.value;
			if (k === 'color') chroma.on = true;
			setChroma(chroma);
			save();
			fillFields();
		});
	});

	q('[data-checker]').addEventListener('change', updateTargetMaterial);

	/* ---------- Tlačidlá ---------- */

	root.addEventListener('click', (e) => {
		const btn = e.target.closest('button');
		if (!btn || !root.contains(btn)) return;
		if (btn.dataset.view) setView(btn.dataset.view);
		if (btn.dataset.tool) setTool(btn.dataset.tool);
		const act = btn.dataset.act;
		if (act === 'undo') undo();
		if (act === 'fit') {
			pushUndo();
			let s = 1;
			if (state.fit === 'video' && state.va) s = Math.min(1, targetAspect / state.va);
			state = { ...state, p: [0, 0, 0], r: [0, 0, 0], s: [s, s] };
			toMesh();
			lastScale = videoMesh.scale.clone();
			save();
			fillFields();
			frameCamera();
		}
		if (act === 'pick') setPicking(!picking);
		if (act === 'play') {
			if (video.paused) video.play().catch(() => {});
			else video.pause();
		}
	});

	function setTool(tool) {
		tc.setMode(tool);
		qa('[data-tool]').forEach((b) => b.classList.toggle('is-active', b.dataset.tool === tool));
		lastScale = videoMesh.scale.clone();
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
		root.classList.toggle('is-preview', next === 'preview');
		camera = next === '2d' ? ortho : persp;
		tc.camera = camera;
		orbitO.enabled = camera === ortho;
		orbitP.enabled = camera === persp;
		grid.visible = next === '3d';
		frame.visible = next !== 'preview';
		const editable = next !== 'preview';
		tc.enabled = editable;
		tc.visible = editable && videoMesh.visible;
		if (next === 'preview') {
			video.currentTime = 0;
			video.play().catch(() => {});
		}
		applyAxes();
		frameCamera();
	}

	/* ---------- Kvapkadlo ---------- */

	const raycaster = new THREE.Raycaster();
	const pointer = new THREE.Vector2();
	let downAt = null;

	function setPicking(on) {
		picking = on && videoMesh.visible;
		root.classList.toggle('is-picking', picking);
		q('[data-pickhint]').hidden = !picking;
		q('[data-act="pick"]').classList.toggle('is-active', picking);
		tc.enabled = !picking && view !== 'preview';
	}

	renderer.domElement.addEventListener('pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
	renderer.domElement.addEventListener('pointerup', (e) => {
		if (!picking || !downAt) return;
		const moved = Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]);
		downAt = null;
		if (moved > 6) return;
		const rect = renderer.domElement.getBoundingClientRect();
		pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
		raycaster.setFromCamera(pointer, camera);
		const hit = raycaster.intersectObject(videoMesh)[0];
		if (!hit || !hit.uv) return;
		const color = sampleVideo(hit.uv);
		if (!color) return;
		pushUndo();
		chroma.color = color;
		chroma.on = true;
		setChroma(chroma);
		save();
		fillFields();
		setPicking(false);
	});

	const sampler = document.createElement('canvas');
	function sampleVideo(uv) {
		const w = video.videoWidth;
		const h = video.videoHeight;
		if (!w || !h) return null;
		const scale = Math.min(1, 960 / Math.max(w, h));
		sampler.width = Math.round(w * scale);
		sampler.height = Math.round(h * scale);
		const ctx = sampler.getContext('2d', { willReadFrequently: true });
		ctx.drawImage(video, 0, 0, sampler.width, sampler.height);
		const x = Math.min(sampler.width - 3, Math.max(0, Math.round(uv.x * sampler.width) - 1));
		const y = Math.min(sampler.height - 3, Math.max(0, Math.round((1 - uv.y) * sampler.height) - 1));
		try {
			const d = ctx.getImageData(x, y, 3, 3).data;
			let r = 0; let g = 0; let b = 0;
			for (let i = 0; i < d.length; i += 4) { r += d[i]; g += d[i + 1]; b += d[i + 2]; }
			return rgbToHex(r / 9, g / 9, b / 9);
		} catch (err) {
			message('Video je uložené na inom serveri, ktorý nedovolí čítať farby. Vyber farbu ručne vo farebnom poli.');
			return null;
		}
	}

	/* ---------- Médiá ---------- */

	function setTarget(url) {
		targetUrl = url || '';
		if (targetTex) { targetTex.dispose(); targetTex = null; }
		if (!targetUrl) {
			updateTargetMaterial();
			refresh();
			return;
		}
		loader.load(targetUrl, (tex) => {
			tex.encoding = THREE.sRGBEncoding;
			targetTex = tex;
			const img = tex.image;
			if (img && img.width) targetAspect = img.height / img.width;
			updateTargetMaterial();
			toMesh();
			refresh();
		}, undefined, () => message('Fotku diela sa nepodarilo načítať.'));
		refresh();
	}

	function updateTargetMaterial() {
		const checker = q('[data-checker]').checked;
		targetMat.map = checker ? checkerTex : targetTex;
		targetMat.color.set(targetMat.map ? 0xffffff : 0x3a3f44);
		if (checker) {
			checkerTex.repeat.set(8, 8 * targetAspect);
		}
		targetMat.needsUpdate = true;
		targetMesh.geometry.dispose();
		targetMesh.geometry = new THREE.PlaneGeometry(1, targetAspect);
		frame.geometry.dispose();
		frame.geometry = new THREE.EdgesGeometry(targetMesh.geometry);
		grid.position.y = -targetAspect / 2;
	}

	function setVideo(url) {
		if (!url) {
			video.removeAttribute('src');
			video.load();
			videoMesh.visible = false;
			tc.visible = false;
			refresh();
			return;
		}
		if (video.src === url) return;
		video.src = url;
		video.play().catch(() => {});
	}

	video.addEventListener('loadedmetadata', () => {
		if (video.videoWidth) {
			state.va = round(video.videoHeight / video.videoWidth, 5);
			toMesh();
			save();
		}
		videoMesh.visible = true;
		tc.visible = view !== 'preview';
		lastScale = videoMesh.scale.clone();
		message('');
		if (Math.max(video.videoWidth, video.videoHeight) > 1920) {
			message(`Video má ${video.videoWidth}×${video.videoHeight} px. Na mobile ho to zbytočne spomalí – stačí 1280×720, najviac 1920×1080.`);
		}
		refresh();
	});
	video.addEventListener('error', () => {
		if (!video.getAttribute('src')) return;
		message('Video sa nepodarilo načítať. Ak je na inom serveri, musí posielať hlavičku Access-Control-Allow-Origin.');
	});
	video.addEventListener('play', () => { q('[data-act="play"]').textContent = '❚❚'; });
	video.addEventListener('pause', () => { q('[data-act="play"]').textContent = '▶'; });

	const seek = q('[data-seek]');
	const fmt = (t) => `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
	video.addEventListener('timeupdate', () => {
		if (!video.duration) return;
		if (!seek.matches(':active')) seek.value = String(Math.round((video.currentTime / video.duration) * 1000));
		q('[data-timecode]').textContent = `${fmt(video.currentTime)} / ${fmt(video.duration)}`;
	});
	seek.addEventListener('input', () => {
		if (video.duration) video.currentTime = (seek.value / 1000) * video.duration;
	});

	// Výber v knižnici médií (metabox.js) a externá adresa videa
	document.addEventListener('ars-ar:media', (e) => {
		const { kind, url } = e.detail || {};
		if (kind === 'target') setTarget(url);
		if (kind === 'video') {
			libraryVideo = url || '';
			if (!externalUrl()) setVideo(libraryVideo);
		}
	});
	const external = document.querySelector('[name="ars_video_url"]');
	const externalUrl = () => (external && /^https?:\/\//.test(external.value.trim()) ? external.value.trim() : '');
	if (external) external.addEventListener('change', () => setVideo(externalUrl() || libraryVideo));

	/* ---------- Kamera, veľkosť, vykresľovanie ---------- */

	function frameCamera() {
		const w = stage.clientWidth || 1;
		const h = stage.clientHeight || 1;
		const aspect = w / h;
		const size = Math.max(1, targetAspect, ...state.s.map(Math.abs)) * 1.35;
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
		const has = !!targetUrl || videoMesh.visible;
		q('[data-empty]').hidden = has;
		renderer.domElement.style.visibility = has ? 'visible' : 'hidden';
	}

	let msgTimer = null;
	function message(text) {
		const el = q('[data-msg]');
		clearTimeout(msgTimer);
		el.textContent = text;
		el.hidden = !text;
		if (text) msgTimer = setTimeout(() => { el.hidden = true; }, 8000);
	}

	renderer.domElement.addEventListener('keydown', (e) => {
		if (e.key === 'w') setTool('translate');
		if (e.key === 'e') setTool('rotate');
		if (e.key === 'r') setTool('scale');
		if (e.key === 'Escape') setPicking(false);
	});
	document.addEventListener('keydown', (e) => {
		if ((e.ctrlKey || e.metaKey) && e.key === 'z' && !e.shiftKey && root.contains(document.activeElement) && document.activeElement.tagName !== 'INPUT') {
			e.preventDefault();
			undo();
		}
	});

	renderer.setAnimationLoop(() => {
		if (camera === persp) orbitP.update();
		renderer.render(scene, camera);
	});

	// Štart
	toMesh();
	updateTargetMaterial();
	fillFields();
	save();
	resize();
	frameCamera();
	setTarget(targetUrl);
	setVideo(externalUrl() || libraryVideo);
	refresh();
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
