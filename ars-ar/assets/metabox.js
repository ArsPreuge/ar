/* global wp, jQuery */
jQuery(function ($) {
	var frames = {};

	function setPreview(kind, url) {
		// Editor scény (editor.js) počúva na zmeny médií.
		document.dispatchEvent(new CustomEvent('ars-ar:media', { detail: { kind: kind, url: url || '' } }));
		var $p = $('[data-preview="' + kind + '"]').empty();
		if (!url) {
			$p.append($('<span>').text(kind === 'target' ? 'Zatiaľ bez fotky' : 'Zatiaľ bez videa'));
			return;
		}
		if (kind === 'target') {
			$p.append($('<img alt="">').attr('src', url));
		} else {
			$p.append($('<video muted playsinline controls preload="metadata">').attr('src', url));
		}
	}

	$('[data-pick]').on('click', function () {
		var kind = $(this).data('pick');
		if (!frames[kind]) {
			frames[kind] = wp.media({
				title: kind === 'target' ? 'Fotka diela' : 'Video k dielu',
				button: { text: 'Použiť' },
				library: { type: kind === 'target' ? 'image' : 'video' },
				multiple: false
			});
			frames[kind].on('select', function () {
				var a = frames[kind].state().get('selection').first().toJSON();
				$('[name="ars_' + kind + '_id"]').val(a.id);
				var url = a.url;
				if (kind === 'target' && a.sizes) {
					url = (a.sizes.large || a.sizes.medium || a.sizes.full).url;
				}
				setPreview(kind, url);
				if (kind === 'video' && a.filesizeInBytes > 25 * 1024 * 1024) {
					window.alert('Video má ' + Math.round(a.filesizeInBytes / 1048576) + ' MB. Na mobilných dátach sa bude dlho načítavať – odporúčame do 20 MB.');
				}
			});
		}
		frames[kind].open();
	});

	$('[data-clear]').on('click', function () {
		var kind = $(this).data('clear');
		$('[name="ars_' + kind + '_id"]').val('');
		setPreview(kind, '');
	});
});
