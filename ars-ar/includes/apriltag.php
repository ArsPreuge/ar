<?php
/**
 * Skúšobný režim AprilTag (/ar/?engine=apriltag): vytlačená značka vedľa diela.
 * Každé dielo má vlastné číslo značky (rodina tag36h11), skutočnú šírku v cm,
 * veľkosť značky a jej umiestnenie pod dielom.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ARS_AR_TAG_GAP_CM = 2; // medzera medzi spodným okrajom diela a čiernym štvorcom značky

function ars_ar_tag_places() {
	return array(
		'left'   => 'pod dielom, zarovnaná vľavo',
		'center' => 'pod dielom, v strede',
		'right'  => 'pod dielom, zarovnaná vpravo',
	);
}

/** Údaje značky diela; číslo značky sa pridelí pri prvom uložení. */
function ars_ar_get_tag( $post_id ) {
	$place = (string) get_post_meta( $post_id, '_ars_tag_place', true );
	$size  = (float) get_post_meta( $post_id, '_ars_tag_size', true );
	$id    = get_post_meta( $post_id, '_ars_tag_id', true );
	return array(
		'id'    => ( '' === $id || false === $id || null === $id ) ? null : (int) $id,
		'width' => (float) get_post_meta( $post_id, '_ars_width_cm', true ),
		'size'  => $size > 0 ? $size : 10,
		'place' => isset( ars_ar_tag_places()[ $place ] ) ? $place : 'left',
	);
}

/** Pridelí dielu najbližšie voľné číslo značky (0–586). */
function ars_ar_assign_tag_id( $post_id ) {
	$existing = get_post_meta( $post_id, '_ars_tag_id', true );
	if ( '' !== $existing ) {
		return (int) $existing;
	}
	global $wpdb;
	$used = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_ars_tag_id' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	for ( $i = 0; $i < 587; $i++ ) {
		if ( ! in_array( $i, $used, true ) ) {
			update_post_meta( $post_id, '_ars_tag_id', $i );
			return $i;
		}
	}
	return null;
}

/** Konfigurácia pre prehrávač (v metroch); null, ak dielo nemá zadanú šírku. */
function ars_ar_tag_config( $post_id ) {
	$t = ars_ar_get_tag( $post_id );
	if ( null === $t['id'] || $t['width'] <= 0 ) {
		return null;
	}
	return array(
		'id'    => $t['id'],
		'width' => $t['width'] / 100,
		'size'  => $t['size'] / 100,
		'gap'   => ARS_AR_TAG_GAP_CM / 100,
		'place' => $t['place'],
	);
}

function ars_ar_render_tag_fields( $post ) {
	$t = ars_ar_get_tag( $post->ID );
	?>
	<hr>
	<h4>Značka AprilTag (len skúšobný režim <code>/ar/?engine=apriltag</code>)</h4>
	<p class="ars-ar-row">
		<label>Skutočná šírka diela (cm)<br>
			<input type="number" name="ars_width_cm" min="1" step="0.5" value="<?php echo $t['width'] ? esc_attr( $t['width'] ) : ''; ?>" placeholder="napr. 120"></label>
		<label>Veľkosť značky (cm, čierny štvorec)<br>
			<input type="number" name="ars_tag_size" min="3" step="0.5" value="<?php echo esc_attr( $t['size'] ); ?>"></label>
		<label>Umiestnenie<br>
			<select name="ars_tag_place">
				<?php foreach ( ars_ar_tag_places() as $k => $label ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $t['place'], $k ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></label>
	</p>
	<p>
		<?php if ( null !== $t['id'] ) : ?>
			Značka č. <strong><?php echo esc_html( $t['id'] ); ?></strong> ·
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_tag&post=' . $post->ID ), 'ars_ar_tag' ) ); ?>" target="_blank">Otvoriť značku na tlač</a>
		<?php else : ?>
			Číslo značky sa pridelí po uložení diela.
		<?php endif; ?>
	</p>
	<p class="description">Vytlač značku v mierke 100 % (bez „prispôsobiť stránke“) a nalep ju <?php echo esc_html( ARS_AR_TAG_GAP_CM ); ?> cm pod spodný okraj diela podľa zvoleného umiestnenia. Väčšie dielo na stene potrebuje väčšiu značku: približne 1 cm značky na každých 25 cm vzdialenosti, z ktorej sa ľudia pozerajú.</p>
	<?php
}

add_action( 'save_post_' . ARS_AR_CPT, function ( $post_id ) {
	if ( ! isset( $_POST['ars_ar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ars_ar_nonce'] ) ), 'ars_ar_save_work' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	if ( ! isset( $_POST['ars_tag_size'] ) ) { // Polia značky sú skryté (engine nie je AprilTag): nič neprepisuj.
		ars_ar_assign_tag_id( $post_id );
		return;
	}
	$width = isset( $_POST['ars_width_cm'] ) ? (float) $_POST['ars_width_cm'] : 0;
	$size  = isset( $_POST['ars_tag_size'] ) ? (float) $_POST['ars_tag_size'] : 10;
	$place = isset( $_POST['ars_tag_place'] ) ? sanitize_key( wp_unslash( $_POST['ars_tag_place'] ) ) : 'left';
	update_post_meta( $post_id, '_ars_width_cm', $width > 0 ? min( $width, 10000 ) : '' );
	update_post_meta( $post_id, '_ars_tag_size', max( 3, min( $size > 0 ? $size : 10, 500 ) ) );
	update_post_meta( $post_id, '_ars_tag_place', isset( ars_ar_tag_places()[ $place ] ) ? $place : 'left' );
	ars_ar_assign_tag_id( $post_id );
}, 20 );

/** Matica 10×10 značky tag36h11: true = čierne políčko (prepis render() z apriltag-js, MIT). */
function ars_ar_tag_matrix( $id ) {
	$codes  = include ARS_AR_DIR . 'includes/tag36h11.php';
	$code   = (int) $codes[ $id ];
	$layout = 'wwwwwwwwwwwbbbbbbbbwwbddddddbwwbddddddbwwbddddddbwwbddddddbwwbddddddbwwbddddddbwwbbbbbbbbwwwwwwwwwww';
	$n      = 10;
	$im     = array_fill( 0, $n, array_fill( 0, $n, 'w' ) );
	$rotate = function ( $im ) use ( $n ) {
		for ( $y = 0; $y < $n / 2; $y++ ) {
			for ( $x = $y; $x < $n - $y - 1; $x++ ) {
				$t                              = $im[ $y ][ $x ];
				$im[ $y ][ $x ]                 = $im[ $x ][ $n - 1 - $y ];
				$im[ $x ][ $n - 1 - $y ]        = $im[ $n - 1 - $y ][ $n - 1 - $x ];
				$im[ $n - 1 - $y ][ $n - 1 - $x ] = $im[ $n - 1 - $x ][ $y ];
				$im[ $n - 1 - $x ][ $y ]        = $t;
			}
		}
		return $im;
	};
	for ( $i = 0; $i < 4; $i++ ) {
		$im = $rotate( $im );
		for ( $y = 0; $y <= $n / 2; $y++ ) {
			for ( $x = $y; $x < $n - 1 - $y; $x++ ) {
				$c = $layout[ $y * $n + $x ];
				if ( 'd' === $c ) {
					$im[ $y ][ $x ] = ( $code >> 35 ) & 1 ? 'w' : 'b';
					$code         <<= 1;
				} else {
					$im[ $y ][ $x ] = $c;
				}
			}
		}
	}
	$im  = $rotate( $im );
	$out = array();
	foreach ( $im as $row ) {
		foreach ( $row as $c ) {
			$out[] = 'b' === $c;
		}
	}
	return $out;
}

/** SVG značky; čierny štvorec (8 políčok) má presne $size_cm. */
function ars_ar_tag_svg( $id, $size_cm ) {
	$m    = ars_ar_tag_matrix( $id );
	$cell = $size_cm * 10 / 8; // mm
	$full = $cell * 10;
	$svg  = sprintf( '<svg xmlns="http://www.w3.org/2000/svg" width="%1$smm" height="%1$smm" viewBox="0 0 10 10" shape-rendering="crispEdges"><rect width="10" height="10" fill="#fff"/>', round( $full, 2 ) );
	foreach ( $m as $i => $black ) {
		if ( $black ) {
			$svg .= sprintf( '<rect x="%d" y="%d" width="1.02" height="1.02" fill="#000"/>', $i % 10, intdiv( $i, 10 ) );
		}
	}
	return $svg . '</svg>';
}

add_action( 'admin_post_ars_ar_tag', function () {
	check_admin_referer( 'ars_ar_tag' );
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	$t = ars_ar_get_tag( $post_id );
	if ( null === $t['id'] ) {
		wp_die( 'Dielo zatiaľ nemá pridelenú značku. Ulož ho.' );
	}
	$places = ars_ar_tag_places();
	header( 'Content-Type: text/html; charset=utf-8' );
	?>
<!DOCTYPE html>
<html lang="sk"><head><meta charset="utf-8"><title>Značka č. <?php echo esc_html( $t['id'] ); ?> – <?php echo esc_html( get_the_title( $post_id ) ); ?></title>
<style>
@page { margin: 10mm; }
body { font: 14px/1.4 system-ui, sans-serif; margin: 0; padding: 10mm; color: #222; }
.tag svg { display: block; }
.info { margin-top: 8mm; max-width: 170mm; }
@media print { .noprint { display: none; } }
</style></head>
<body>
<div class="tag"><?php echo ars_ar_tag_svg( $t['id'], $t['size'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
<div class="info">
	<p><strong><?php echo esc_html( get_the_title( $post_id ) ); ?></strong> · značka č. <?php echo esc_html( $t['id'] ); ?> (AprilTag tag36h11)</p>
	<p>Čierny štvorec musí po vytlačení merať <strong><?php echo esc_html( $t['size'] ); ?> cm</strong>. Tlač v mierke 100 % a po vytlačení to premeraj pravítkom. Ak nesedí, zapíš do diela skutočnú nameranú veľkosť.</p>
	<p>Nalepenie: <?php echo esc_html( $places[ $t['place'] ] ); ?>, horný okraj čierneho štvorca <?php echo esc_html( ARS_AR_TAG_GAP_CM ); ?> cm pod spodným okrajom diela, značka rovno (nie natočená). Biely okraj okolo čierneho štvorca nechaj, je súčasťou značky.</p>
	<?php if ( $t['width'] <= 0 ) : ?>
		<p><strong>Pozor:</strong> dielo nemá zadanú skutočnú šírku v cm, bez nej sa video nezobrazí.</p>
	<?php endif; ?>
	<p class="noprint"><button onclick="window.print()">Tlačiť</button></p>
</div>
</body></html>
	<?php
	exit;
} );
