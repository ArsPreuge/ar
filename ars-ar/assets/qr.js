/* global qrcode */
(function () {
	var box = document.getElementById('ars-ar-qr');
	if (!box || typeof qrcode === 'undefined') return;
	var url = box.dataset.url;
	var qr = qrcode(0, 'M');
	qr.addData(url);
	qr.make();
	var n = qr.getModuleCount();
	var margin = 4;
	var size = n + margin * 2;

	function svg() {
		var d = '';
		for (var r = 0; r < n; r++) {
			for (var c = 0; c < n; c++) {
				if (qr.isDark(r, c)) d += 'M' + (c + margin) + ' ' + (r + margin) + 'h1v1h-1z';
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size + '" shape-rendering="crispEdges">'
			+ '<rect width="100%" height="100%" fill="#fff"/><path d="' + d + '" fill="#000"/></svg>';
	}

	box.innerHTML = svg();

	function download(name, href) {
		var a = document.createElement('a');
		a.href = href;
		a.download = name;
		document.body.appendChild(a);
		a.click();
		a.remove();
	}

	document.querySelectorAll('[data-qr-download]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (btn.dataset.qrDownload === 'svg') {
				download('ar-qr.svg', URL.createObjectURL(new Blob([svg()], { type: 'image/svg+xml' })));
				return;
			}
			var scale = 32;
			var canvas = document.createElement('canvas');
			canvas.width = canvas.height = size * scale;
			var ctx = canvas.getContext('2d');
			ctx.fillStyle = '#fff';
			ctx.fillRect(0, 0, canvas.width, canvas.height);
			ctx.fillStyle = '#000';
			for (var r = 0; r < n; r++) {
				for (var c = 0; c < n; c++) {
					if (qr.isDark(r, c)) ctx.fillRect((c + margin) * scale, (r + margin) * scale, scale, scale);
				}
			}
			download('ar-qr.png', canvas.toDataURL('image/png'));
		});
	});
})();
