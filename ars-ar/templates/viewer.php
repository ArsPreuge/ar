<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s      = ars_ar_settings();
$config = ars_ar_viewer_config();
$v      = ARS_AR_VERSION;
$vendor = ARS_AR_URL . 'assets/vendor/';
?><!doctype html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
<meta name="theme-color" content="#0d0d0f">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $s['title'] ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( ARS_AR_URL . 'assets/viewer.css?v=' . $v ); ?>">
<style>:root{--accent:<?php echo esc_html( $s['accent'] ); ?>}</style>
<script type="importmap">
<?php echo wp_json_encode( array( 'imports' => array(
	'three'                                    => $vendor . 'three/three.module.js',
	'three/addons/renderers/CSS3DRenderer.js' => $vendor . 'three/CSS3DRenderer.js',
	'mindar-image-three'                       => $vendor . 'mindar/mindar-image-three.prod.js',
) ), JSON_UNESCAPED_SLASHES ); ?>

</script>
<script>window.ARS_AR = <?php echo wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); ?>;</script>
</head>
<body>
<div id="ar" class="ar-stage"></div>

<section class="screen screen--intro is-visible" data-screen="intro">
	<div class="intro">
		<div class="intro__mark" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
		<h1><?php echo esc_html( $s['title'] ); ?></h1>
		<p><?php echo nl2br( esc_html( $s['intro'] ) ); ?></p>
		<?php if ( ! $config['targets'] ) : ?>
			<p class="intro__note">Galéria sa práve pripravuje. Skús to o chvíľu znova.</p>
		<?php else : ?>
			<button type="button" class="btn" data-action="start"><?php echo esc_html( $s['button'] ); ?></button>
			<p class="intro__note">Prehliadač ťa požiada o povolenie kamery. Nič sa nenahráva ani neukladá.</p>
		<?php endif; ?>
	</div>
</section>

<section class="screen screen--loading" data-screen="loading">
	<div class="spinner" aria-hidden="true"></div>
	<p>Zapínam kameru…</p>
</section>

<section class="screen screen--scan" data-screen="scan" aria-live="polite">
	<div class="frame" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
	<p class="hint">Namier kameru na dielo</p>
</section>

<section class="screen screen--error" data-screen="error">
	<div class="intro">
		<h2>Kamera sa nespustila</h2>
		<p class="error__text"></p>
		<button type="button" class="btn" data-action="reload">Skúsiť znova</button>
	</div>
</section>

<div class="hud" data-hud hidden>
	<div class="hud__info">
		<span class="hud__title" data-title></span>
		<a class="hud__link" data-link target="_blank" rel="noopener" hidden></a>
	</div>
	<button type="button" class="hud__sound" data-action="sound" aria-label="Zvuk">
		<svg viewBox="0 0 24 24" class="icon-on"><path d="M4 9v6h4l5 4V5L8 9H4z"/><path d="M16 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
		<svg viewBox="0 0 24 24" class="icon-off"><path d="M4 9v6h4l5 4V5L8 9H4z"/><path d="M16.5 9.5l5 5m0-5l-5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
	</button>
</div>
<div class="buffering" data-buffering hidden><div class="spinner"></div></div>

<script type="module" src="<?php echo esc_url( ARS_AR_URL . 'assets/viewer.js?v=' . $v ); ?>"></script>
</body>
</html>
