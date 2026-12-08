<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_defaults() {
	return array(
		'slug'         => 'ar',
		'title'        => 'AR Galéria',
		'intro'        => 'Namier kameru na dielo a sleduj, ako ožije.',
		'button'       => 'Spustiť kameru',
		'accent'       => '#ff5a36',
		'skip_admins'  => 1,
		'sound'        => 1,
		'tracking'     => 'balanced',
		'camera'       => 'hd',
		'engine'       => '8thwall',
		'track_cutoff' => 1,
		'track_beta'   => 2,
		'track_snap'   => 150,
		'zoom_ui'      => 0,
		'zoom'         => 1,
	);
}

/** Enginy prehrávača (kľúč pre ?engine= → popis v nastaveniach). */
function ars_ar_engines() {
	return array(
		'8thwall'  => '8th Wall (odporúčané)',
		'tracear'  => 'TraceAR',
		'encantar' => 'encantar.js (GPLv3, vodoznak vľavo dole)',
		'apriltag' => 'AprilTag (vytlačená značka pod dielom)',
		'mindar'   => 'MindAR (potrebuje Aktualizovať rozpoznávanie)',
	);
}

function ars_ar_settings() {
	$saved = get_option( 'ars_ar_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), ars_ar_defaults() );
}

function ars_ar_setting( $key ) {
	$s = ars_ar_settings();
	return isset( $s[ $key ] ) ? $s[ $key ] : null;
}

function ars_ar_page_url() {
	return home_url( '/' . trim( ars_ar_setting( 'slug' ), '/' ) . '/' );
}

/** Adresár v uploads pre súbor rozpoznávania. */
function ars_ar_upload_dir() {
	$up = wp_upload_dir();
	return array(
		'dir' => trailingslashit( $up['basedir'] ) . 'ars-ar/',
		'url' => trailingslashit( $up['baseurl'] ) . 'ars-ar/',
	);
}

/** Obrázok diela v rozlíšení vhodnom na rozpoznávanie (cca 1000 px). */
function ars_ar_target_image( $attachment_id ) {
	$src = wp_get_attachment_image_src( $attachment_id, 'large' );
	if ( ! $src ) {
		return null;
	}
	return array(
		'url'    => $src[0],
		'width'  => (int) $src[1],
		'height' => (int) $src[2],
	);
}

function ars_ar_format_duration( $seconds ) {
	$seconds = (int) round( $seconds );
	if ( $seconds < 60 ) {
		return $seconds . ' s';
	}
	$h = floor( $seconds / 3600 );
	$m = floor( ( $seconds % 3600 ) / 60 );
	$s = $seconds % 60;
	if ( $h > 0 ) {
		return sprintf( '%d h %02d min', $h, $m );
	}
	return sprintf( '%d min %02d s', $m, $s );
}

/** Parametre stabilizácie pre prehrávač. */
function ars_ar_tracking_params() {
	$s       = ars_ar_settings();
	$presets = array(
		'tight'    => array( 'minCutoff' => 3, 'beta' => 6, 'snap' => 300 ),
		'balanced' => array( 'minCutoff' => 1, 'beta' => 2, 'snap' => 150 ),
		'smooth'   => array( 'minCutoff' => 0.4, 'beta' => 1, 'snap' => 60 ),
	);
	if ( 'custom' === $s['tracking'] ) {
		return array( 'minCutoff' => (float) $s['track_cutoff'], 'beta' => (float) $s['track_beta'], 'snap' => (float) $s['track_snap'] );
	}
	return $presets[ $s['tracking'] ] ?? $presets['balanced'];
}

/** Kvalita fotky diela podľa počtu bodov, ktoré MindAR sleduje. */
function ars_ar_quality_badge( $points ) {
	$points = (int) $points;
	if ( ! $points ) {
		return '';
	}
	if ( $points < 35 ) {
		return '<span class="ars-ar-badge ars-ar-badge--warn" title="' . esc_attr( $points ) . ' sledovaných bodov">slabá fotka – video sa môže chvieť</span>';
	}
	if ( $points < 70 ) {
		return '<span class="ars-ar-badge" title="' . esc_attr( $points ) . ' sledovaných bodov">fotka: priemerná</span>';
	}
	return '<span class="ars-ar-badge ars-ar-badge--ok" title="' . esc_attr( $points ) . ' sledovaných bodov">fotka: výborná</span>';
}

/** Odkaz na Štatistiky / Nastavenia: v AR štúdiu ostane v štúdiu, inak vo wp-admine. */
function ars_ar_manage_url( $page, $args = array() ) {
	if ( ! empty( $GLOBALS['ars_ar_in_studio'] ) ) {
		$map = array( 'ars-ar-stats' => 'statistiky', 'ars-ar-settings' => 'nastavenia' );
		return ars_ar_studio_url( array_merge( array( 'stranka' => $map[ $page ] ), $args ) );
	}
	return add_query_arg( $args, admin_url( 'edit.php?post_type=' . ARS_AR_CPT . '&page=' . $page ) );
}

/** Kam sa vrátiť po uložení: do štúdia, ak formulár prišiel odtiaľ. */
function ars_ar_back_url( $page, $args = array() ) {
	if ( ! empty( $_REQUEST['studio'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$GLOBALS['ars_ar_in_studio'] = true;
	}
	return ars_ar_manage_url( $page, $args );
}
