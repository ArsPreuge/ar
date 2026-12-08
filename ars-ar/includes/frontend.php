<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_add_rewrite() {
	$slug = trim( ars_ar_setting( 'slug' ), '/' );
	add_rewrite_rule( '^' . preg_quote( $slug, '/' ) . '/?$', 'index.php?ars_ar=1', 'top' );
}
add_action( 'init', 'ars_ar_add_rewrite' );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'ars_ar';
	return $vars;
} );

add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'ars_ar' ) ) {
		return;
	}
	nocache_headers();
	// Bez cache (LiteSpeed a iné) – inak by po aktualizácii pluginu mohla ostať stará verzia prehrávača.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	do_action( 'litespeed_control_set_nocache', 'ars-ar viewer' );
	status_header( 200 );
	if ( isset( $_GET['kamery'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		include ARS_AR_DIR . 'templates/lenses.php'; // diagnostika objektívov
		exit;
	}
	include ARS_AR_DIR . 'templates/viewer.php';
	exit;
} );

/** Konfigurácia pre prehrávač: poradie diel musí sedieť s poradím v súbore rozpoznávania. */
/** Engine prehrávača: z Nastavení (predvolene 8th Wall), dočasne iný cez ?engine=. */
function ars_ar_engine() {
	$e = isset( $_GET['engine'] ) ? sanitize_key( wp_unslash( $_GET['engine'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( isset( ars_ar_engines()[ $e ] ) ) {
		return $e;
	}
	$d = (string) ars_ar_setting( 'engine' );
	return isset( ars_ar_engines()[ $d ] ) ? $d : '8thwall';
}

function ars_ar_viewer_config() {
	$works  = array();
	$engine = ars_ar_engine();
	// MindAR potrebuje poradie zo skompilovaného súboru, ostatné enginy berú všetky aktívne diela.
	$ids = 'mindar' === $engine ? ars_ar_compiled_ids() : wp_list_pluck( ars_ar_active_works(), 'id' );
	foreach ( $ids as $index => $id ) {
		$works[] = null;
		if ( get_post_status( $id ) !== 'publish' ) {
			continue;
		}
		$w = ars_ar_get_work( $id );
		$layers = ars_ar_viewer_layers( $id );
		if ( ! $w['active'] || ! $layers || ! $w['target_id'] ) {
			continue;
		}
		$img = ars_ar_target_image( $w['target_id'] );
		$works[ $index ] = array(
			'id'       => $w['id'],
			'title'    => $w['title'],
			'video'    => ( $ars_main = current( array_filter( $layers, function ( $l ) { return $l['main']; } ) ) ) ? $ars_main['url'] : '',
			'loop'     => $ars_main ? $ars_main['loop'] : false,
			'volume'   => $ars_main && isset( $ars_main['volume'] ) ? (int) $ars_main['volume'] : 100,
			'layers'   => $layers,
			'aspect'   => $img && $img['width'] ? $img['height'] / $img['width'] : 1,
			'link'     => $w['link'],
			'linkText' => $w['link_text'] ? $w['link_text'] : 'Viac o diele',
			'image'    => $img ? $img['url'] : '',
			'scene'    => $w['scene'],
			'chroma'   => $w['chroma'],
			'tag'      => ars_ar_tag_config( $w['id'] ),
		);
	}
	$s = ars_ar_settings();
	return array(
		'engine'  => $engine,
		'ready'   => 'mindar' === $engine ? (bool) ars_ar_targets_url() : (bool) array_filter( $works ),
		'targets' => ars_ar_targets_url(),
		'xr8'     => ARS_AR_URL . 'assets/vendor/8thwall/xr.js',
		'works'   => $works,
		'sound'   => (bool) $s['sound'],
		'zoomUi'  => ! empty( $s['zoom_ui'] ),
		'zoom'    => isset( $s['zoom'] ) ? (float) $s['zoom'] : 1,
		'tracking' => ars_ar_tracking_params(),
		'camera'   => $s['camera'],
		'track'   => ! ( $s['skip_admins'] && current_user_can( 'edit_posts' ) ),
		'api'     => esc_url_raw( rest_url( 'ars-ar/v1/e' ) ),
	);
}
