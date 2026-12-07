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
		'tracking'     => 'tight',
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
