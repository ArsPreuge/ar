/* AR Galéria – detekcia značiek AprilTag (tag36h11) mimo hlavného vlákna.
 * Používa WASM build z arenaxr/apriltag-js-standalone (BSD-3-Clause). */
/* global AprilTagWasm */
importScripts('vendor/apriltag/apriltag_wasm.js');

let api = null;
const queue = [];

AprilTagWasm({
	locateFile: (p) => 'vendor/apriltag/' + p,
	print: () => {}, // knižnica vypisuje ladiace riadky pri každej detekcii
	printErr: () => {},
}).then((M) => {
	const fn = (name, ret, args) => M.cwrap(name, ret, args);
	api = {
		M,
		init: fn('atagjs_init', 'number', []),
		options: fn('atagjs_set_detector_options', 'number', ['number', 'number', 'number', 'number', 'number', 'number', 'number']),
		pose: fn('atagjs_set_pose_info', 'number', ['number', 'number', 'number', 'number']),
		buffer: fn('atagjs_set_img_buffer', 'number', ['number', 'number', 'number']),
		size: fn('atagjs_set_tag_size', null, ['number', 'number']),
		detect: fn('atagjs_detect', 'number', []),
	};
	api.init();
	postMessage({ type: 'ready' });
	queue.splice(0).forEach(handle);
});

function handle(msg) {
	if (!api) {
		queue.push(msg);
		return;
	}
	const { M } = api;
	if (msg.type === 'config') {
		// decimate, sigma, threads, refine_edges, max_detections, return_pose, return_solutions
		api.options(msg.decimate || 2, 0, 1, 1, 0, 1, 0);
		(msg.sizes || []).forEach(([id, size]) => api.size(id, size));
		return;
	}
	if (msg.type === 'frame') {
		const { width, height, fx, fy, cx, cy } = msg;
		const pixels = new Uint8Array(msg.pixels);
		api.pose(fx, fy, cx, cy);
		const ptr = api.buffer(width, height, width);
		M.HEAPU8.set(pixels, ptr);
		const res = api.detect();
		const len = M.getValue(res, 'i32');
		let list = [];
		if (len) {
			const str = M.getValue(res + 4, 'i32');
			try {
				list = JSON.parse(new TextDecoder().decode(M.HEAPU8.slice(str, str + len)));
			} catch (e) {
				list = [];
			}
		}
		postMessage({ type: 'result', t: msg.t, list: Array.isArray(list) ? list : [], pixels: msg.pixels }, [msg.pixels]);
	}
}

onmessage = (e) => handle(e.data);
