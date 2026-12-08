<?php
/**
 * Vrstvy diela (ako v Artivive Bridge): viac videí a obrázkov nad jedným dielom.
 *
 * Vrstva: id, name, type (video|image), media (ID prílohy), url, ma (pomer strán média v/š),
 * fit (target = roztiahnuť na dielo, media = vlastný pomer strán), crop [ľavo, hore, vpravo, dole] 0–0,95 (spolu protiľahlé max 0,95),
 * p/r/s ako v editore scény (šírka diela = 1), chroma, visible, locked, fade, sound, loop, start (s).
 * Poradie v poli = poradie vykresľovania (prvá je najspodnejšia).
 * Diela spred vrstiev (jedno video + scéna + chroma) sa načítajú ako jedna vrstva.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_sanitize_layer( $in, $i ) {
	$in    = is_array( $in ) ? $in : array();
	$type  = isset( $in['type'] ) && 'image' === $in['type'] ? 'image' : 'video';
	$media = isset( $in['media'] ) ? absint( $in['media'] ) : 0;
	$url   = $media ? wp_get_attachment_url( $media ) : '';
	if ( ! $url && ! empty( $in['url'] ) ) {
		$url = esc_url_raw( $in['url'] );
	}
	$scene = ars_ar_sanitize_scene( $in );
	$crop  = array();
	for ( $k = 0; $k < 4; $k++ ) {
		$v      = isset( $in['crop'][ $k ] ) && is_numeric( $in['crop'][ $k ] ) ? (float) $in['crop'][ $k ] : 0;
		$crop[] = max( 0, min( 0.95, $v ) );
	}
	foreach ( array( array( 0, 2 ), array( 1, 3 ) ) as $pair ) { // Z diela musí ostať aspoň 5 %.
		$sum = $crop[ $pair[0] ] + $crop[ $pair[1] ];
		if ( $sum > 0.95 ) {
			$crop[ $pair[0] ] *= 0.95 / $sum;
			$crop[ $pair[1] ] *= 0.95 / $sum;
		}
	}
	$crop = array_map( function ( $v ) { return round( $v, 4 ); }, $crop );
	$ma    = isset( $in['ma'] ) && is_numeric( $in['ma'] ) ? (float) $in['ma'] : 0;
	$start = isset( $in['start'] ) && is_numeric( $in['start'] ) ? (float) $in['start'] : 0;
	$id    = isset( $in['id'] ) ? preg_replace( '/[^a-z0-9]/i', '', (string) $in['id'] ) : '';
	return array(
		'id'      => $id ? substr( $id, 0, 16 ) : 'l' . $i,
		'name'    => isset( $in['name'] ) ? sanitize_text_field( $in['name'] ) : ( 'image' === $type ? 'Obrázok' : 'Video' ),
		'type'    => $type,
		'media'   => $media,
		'url'     => $url ? $url : '',
		'ma'      => $ma > 0.02 && $ma < 50 ? round( $ma, 5 ) : 0,
		'fit'     => isset( $in['fit'] ) && 'media' === $in['fit'] ? 'media' : 'target',
		'crop'    => $crop,
		'alpha'   => isset( $in['alpha'] ) && is_numeric( $in['alpha'] ) ? max( 0, min( 100, (int) round( $in['alpha'] ) ) ) : 100,
		'p'       => $scene['p'],
		'r'       => $scene['r'],
		's'       => $scene['s'],
		'chroma'  => ars_ar_sanitize_chroma( $in['chroma'] ?? array() ),
		'visible' => ! isset( $in['visible'] ) || ! empty( $in['visible'] ),
		'locked'  => ! empty( $in['locked'] ),
		'fade'    => ! isset( $in['fade'] ) || ! empty( $in['fade'] ),
		'sound'   => 'video' === $type && ! empty( $in['sound'] ),
		'loop'    => ! empty( $in['loop'] ),
		'volume'  => isset( $in['volume'] ) && is_numeric( $in['volume'] ) ? max( 0, min( 100, (int) round( $in['volume'] ) ) ) : 100,
		'start'   => round( max( 0, min( 600, $start ) ), 2 ),
	);
}

function ars_ar_sanitize_layers( $in ) {
	$out = array();
	if ( is_array( $in ) ) {
		foreach ( array_slice( array_values( $in ), 0, 20 ) as $i => $l ) {
			$out[] = ars_ar_sanitize_layer( $l, $i );
		}
	}
	// Zvuk môže mať len jedna vrstva.
	$sound = false;
	foreach ( $out as &$l ) {
		if ( $l['sound'] ) {
			$l['sound'] = ! $sound;
			$sound      = true;
		}
	}
	unset( $l );
	return $out;
}

/** Vrstvy diela; staré dielo (jedno video) sa prevedie na jednu vrstvu. */
function ars_ar_get_layers( $post_id ) {
	$raw = get_post_meta( $post_id, '_ars_layers', true );
	if ( '' !== $raw && false !== $raw ) {
		return ars_ar_sanitize_layers( json_decode( (string) $raw, true ) );
	}
	$w = ars_ar_get_work( $post_id );
	if ( ! $w['video'] ) {
		return array();
	}
	$sc = $w['scene'];
	return ars_ar_sanitize_layers( array( array(
		'id'     => 'l0',
		'name'   => 'Video',
		'type'   => 'video',
		'media'  => $w['external'] ? 0 : $w['video_id'],
		'url'    => $w['video'],
		'ma'     => $sc['va'],
		'fit'    => 'video' === $sc['fit'] ? 'media' : 'target',
		'p'      => $sc['p'],
		'r'      => $sc['r'],
		's'      => $sc['s'],
		'chroma' => $w['chroma'],
		'sound'  => true,
		'loop'   => $w['loop'],
		'fade'   => true,
	) ) );
}

/** Hlavné video (so zvukom, inak prvé video): podľa neho sa počítajú štatistiky a prehrá zvuk. */
function ars_ar_main_layer( $layers ) {
	foreach ( $layers as $l ) {
		if ( $l['sound'] && $l['url'] ) {
			return $l;
		}
	}
	foreach ( $layers as $l ) {
		if ( 'video' === $l['type'] && $l['url'] && $l['visible'] ) {
			return $l;
		}
	}
	return null;
}

/** Uloženie vrstiev (štúdio posiela pole ars_layers). Staré polia sa doplnia z hlavného videa. */
add_action( 'save_post_' . ARS_AR_CPT, function ( $post_id ) {
	if ( ! isset( $_POST['ars_ar_nonce'], $_POST['ars_layers'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ars_ar_nonce'] ) ), 'ars_ar_save_work' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$layers = ars_ar_sanitize_layers( json_decode( wp_unslash( $_POST['ars_layers'] ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizované vyššie
	update_post_meta( $post_id, '_ars_layers', wp_slash( wp_json_encode( $layers ) ) );
	$main = ars_ar_main_layer( $layers );
	update_post_meta( $post_id, '_ars_video_id', $main ? $main['media'] : 0 );
	update_post_meta( $post_id, '_ars_video_url', $main && ! $main['media'] ? $main['url'] : '' );
	update_post_meta( $post_id, '_ars_loop', $main && $main['loop'] ? '1' : '0' );
	if ( $main ) {
		update_post_meta( $post_id, '_ars_scene', wp_slash( wp_json_encode( array(
			'fit' => 'media' === $main['fit'] ? 'video' : 'target',
			'va'  => $main['ma'],
			'p'   => $main['p'],
			'r'   => $main['r'],
			's'   => $main['s'],
		) ) ) );
		update_post_meta( $post_id, '_ars_chroma', wp_slash( wp_json_encode( $main['chroma'] ) ) );
	}
}, 30 );

/** Pre prehrávač: viditeľné vrstvy s médiom. */
function ars_ar_viewer_layers( $post_id ) {
	$out  = array();
	$main = ars_ar_main_layer( ars_ar_get_layers( $post_id ) );
	foreach ( ars_ar_get_layers( $post_id ) as $l ) {
		if ( ! $l['visible'] || ! $l['url'] ) {
			continue;
		}
		$l['main'] = $main && $main['id'] === $l['id'];
		unset( $l['media'], $l['locked'], $l['visible'], $l['name'] );
		$out[] = $l;
	}
	return $out;
}
