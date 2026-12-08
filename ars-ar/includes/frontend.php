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
	status_header( 200 );
	include ARS_AR_DIR . 'templates/viewer.php';
	exit;
} );

/** Konfigurácia pre prehrávač: poradie diel musí sedieť s poradím v súbore rozpoznávania. */
/**
 * Engine prehrávača: predvolený AprilTag, ak má aspoň jedno aktívne dielo nastavenú značku
 * (šírku v cm), inak 8th Wall. Ostatné cez ?engine= (8thwall, tracear, encantar, mindar).
 */
function ars_ar_engine() {
	static $engine = null;
	if ( null !== $engine ) {
		return $engine;
	}
	$e = isset( $_GET['engine'] ) ? sanitize_key( wp_unslash( $_GET['engine'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( in_array( $e, array( '8thwall', 'mindar', 'tracear', 'encantar', 'apriltag' ), true ) ) {
		$engine = $e;
		return $engine;
	}
	$engine = '8thwall';
	foreach ( ars_ar_active_works() as $w ) {
		if ( ars_ar_tag_config( $w['id'] ) ) {
			$engine = 'apriltag';
			break;
		}
	}
	return $engine;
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
		if ( ! $w['active'] || ! $w['video'] || ! $w['target_id'] ) {
			continue;
		}
		$img = ars_ar_target_image( $w['target_id'] );
		$works[ $index ] = array(
			'id'       => $w['id'],
			'title'    => $w['title'],
			'video'    => $w['video'],
			'loop'     => $w['loop'],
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
		'tracking' => ars_ar_tracking_params(),
		'camera'   => $s['camera'],
		'track'   => ! ( $s['skip_admins'] && current_user_can( 'edit_posts' ) ),
		'api'     => esc_url_raw( rest_url( 'ars-ar/v1/e' ) ),
	);
}
