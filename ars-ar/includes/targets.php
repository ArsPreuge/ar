<?php
/**
 * Súbor rozpoznávania (.mind): všetky aktívne diela sa skompilujú do jedného súboru,
 * aby jedna stránka vedela rozpoznať ktorékoľvek z nich.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_targets() {
	$t = get_option( 'ars_ar_targets', array() );
	return wp_parse_args( is_array( $t ) ? $t : array(), array(
		'file'     => '',
		'works'    => array(),
		'hash'     => '',
		'compiled' => 0,
	) );
}

function ars_ar_compiled_ids() {
	return array_map( 'intval', ars_ar_targets()['works'] );
}

function ars_ar_targets_url() {
	$t = ars_ar_targets();
	if ( ! $t['file'] ) {
		return '';
	}
	$up = ars_ar_upload_dir();
	return file_exists( $up['dir'] . $t['file'] ) ? $up['url'] . $t['file'] : '';
}

/** Odtlačok aktuálnej sady diel – ak sa líši od skompilovaného, treba prekompilovať. */
function ars_ar_current_hash() {
	$parts = array();
	foreach ( ars_ar_active_works() as $w ) {
		$file    = get_attached_file( $w['target_id'] );
		$parts[] = $w['id'] . ':' . $w['target_id'] . ':' . ( $file && file_exists( $file ) ? filemtime( $file ) : 0 );
	}
	return md5( implode( '|', $parts ) );
}

function ars_ar_needs_compile() {
	$works = ars_ar_active_works();
	if ( ! $works ) {
		return false;
	}
	return ars_ar_current_hash() !== ars_ar_targets()['hash'] || ! ars_ar_targets_url();
}

/* ---------- Menu ---------- */

add_action( 'admin_menu', function () {
	$parent = 'edit.php?post_type=' . ARS_AR_CPT;
	// Súbor rozpoznávania potrebuje len MindAR. Pri ostatných enginoch je stránka skrytá z menu (adresa funguje ďalej).
	// Stránka kompilácie pre MindAR je bez položky v menu (Tomáš ju nechce); dostupná len priamou adresou.
	add_submenu_page( '', 'Rozpoznávanie (len MindAR)', 'Rozpoznávanie (MindAR)', 'edit_posts', 'ars-ar-targets', 'ars_ar_render_targets_page' );
	add_submenu_page( $parent, 'Štatistiky', 'Štatistiky', 'edit_posts', 'ars-ar-stats', 'ars_ar_render_stats_page' );
	add_submenu_page( $parent, 'Nastavenia a QR kód', 'Nastavenia a QR', 'manage_options', 'ars-ar-settings', 'ars_ar_render_settings_page' );
} );

// Upozornenie „Aktualizovať rozpoznávanie“ už nie je potrebné: predvolený 8th Wall nič nekompiluje,
// súbor rozpoznávania slúži len záložnému MindAR (?engine=mindar).

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'ars_ar_work_page_ars-ar-targets' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'ars-ar-compiler', ARS_AR_URL . 'assets/compiler.js', array(), ARS_AR_VERSION, true );
	wp_localize_script( 'ars-ar-compiler', 'ARS_AR_COMPILE', array(
		'ajax'     => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'ars_ar_targets' ),
		'mindar'   => ARS_AR_URL . 'assets/vendor/mindar/mindar-image.prod.js',
		'hash'     => ars_ar_current_hash(),
		'works'    => array_map( function ( $w ) {
			$img = ars_ar_target_image( $w['target_id'] );
			return array( 'id' => $w['id'], 'title' => $w['title'], 'image' => $img['url'] );
		}, ars_ar_active_works() ),
		'autostart' => ! empty( $_GET['autostart'] ),
	) );
} );

add_filter( 'script_loader_tag', function ( $tag, $handle ) {
	if ( in_array( $handle, array( 'ars-ar-compiler' ), true ) ) {
		$tag = str_replace( '<script ', '<script type="module" ', $tag );
	}
	return $tag;
}, 10, 2 );

function ars_ar_render_targets_page() {
	$works = ars_ar_active_works();
	$t     = ars_ar_targets();
	?>
	<div class="wrap ars-ar-wrap">
		<h1>Rozpoznávanie diel (len MindAR)</h1>
		<?php if ( 'mindar' !== ars_ar_setting( 'engine' ) ) : ?>
			<div class="notice notice-info inline"><p>Aktuálny engine je <strong><?php echo esc_html( ars_ar_engines()[ ars_ar_setting( 'engine' ) ] ?? ars_ar_setting( 'engine' ) ); ?></strong>. Ten rozpoznáva diela priamo z fotky a táto stránka sa ho netýka. Súbor nižšie potrebuje len MindAR (<code>?engine=mindar</code>).</p></div>
		<?php endif; ?>
		<p class="ars-ar-lead">Všetky aktívne diela sa spoja do jedného súboru, podľa ktorého kamera na stránke <a href="<?php echo esc_url( ars_ar_page_url() ); ?>" target="_blank"><?php echo esc_html( ars_ar_page_url() ); ?></a> rozpozná, ktoré dielo má pred sebou. Po pridaní diela alebo zmene fotky treba rozpoznávanie aktualizovať. Výmena videa aktualizáciu nepotrebuje.</p>

		<div class="ars-ar-card">
			<div class="ars-ar-status">
				<?php if ( ! $works ) : ?>
					<p>Zatiaľ nie je žiadne aktívne dielo s fotkou. <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . ARS_AR_CPT ) ); ?>">Pridaj prvé dielo.</a></p>
				<?php elseif ( ars_ar_needs_compile() ) : ?>
					<p><span class="ars-ar-badge ars-ar-badge--warn">treba aktualizovať</span> Sada diel sa od poslednej aktualizácie zmenila.</p>
				<?php else : ?>
					<p><span class="ars-ar-badge ars-ar-badge--ok">aktuálne</span> Naposledy aktualizované <?php echo esc_html( wp_date( 'j. n. Y H:i', $t['compiled'] ) ); ?>, <?php echo count( $t['works'] ); ?> diel.</p>
				<?php endif; ?>
			</div>
			<?php if ( $works ) : ?>
				<button type="button" class="button button-primary button-hero" id="ars-ar-compile">Aktualizovať rozpoznávanie (<?php echo count( $works ); ?> diel)</button>
				<div class="ars-ar-progress" hidden><div class="ars-ar-progress__bar"></div></div>
				<p class="ars-ar-progress__label" aria-live="polite"></p>
				<p class="description">Prebieha priamo v tvojom prehliadači, trvá cca 5–15 sekúnd na dielo. Nezatváraj stránku, kým to neskončí.</p>
			<?php endif; ?>
		</div>

		<?php if ( $works ) : ?>
			<div class="ars-ar-grid">
				<?php foreach ( $works as $w ) :
					$img = wp_get_attachment_image_src( $w['target_id'], 'medium' ); ?>
					<a class="ars-ar-tile" href="<?php echo esc_url( get_edit_post_link( $w['id'] ) ); ?>">
						<img src="<?php echo esc_url( $img[0] ); ?>" alt="">
						<span><?php echo esc_html( $w['title'] ); ?></span>
						<?php if ( ! $w['video'] ) : ?><em>chýba video</em><?php endif; ?>
						<?php echo ars_ar_quality_badge( get_post_meta( $w['id'], '_ars_quality', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'wp_ajax_ars_ar_save_targets', function () {
	check_ajax_referer( 'ars_ar_targets', 'nonce' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( 'Nemáš oprávnenie.', 403 );
	}
	if ( empty( $_FILES['mind']['tmp_name'] ) || ! is_uploaded_file( $_FILES['mind']['tmp_name'] ) ) {
		wp_send_json_error( 'Súbor sa nepodarilo nahrať. Skontroluj limit veľkosti nahrávania na hostingu.' );
	}
	$ids = json_decode( wp_unslash( $_POST['works'] ?? '[]' ), true );
	$ids = is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	foreach ( $ids as $id ) {
		if ( get_post_type( $id ) !== ARS_AR_CPT ) {
			wp_send_json_error( 'Neplatné dielo.' );
		}
	}
	$up = ars_ar_upload_dir();
	if ( ! wp_mkdir_p( $up['dir'] ) ) {
		wp_send_json_error( 'Nedá sa vytvoriť priečinok v uploads.' );
	}
	if ( ! file_exists( $up['dir'] . 'index.php' ) ) {
		file_put_contents( $up['dir'] . 'index.php', "<?php // Silence.\n" );
	}
	$name = 'targets-' . time() . '-' . wp_generate_password( 6, false ) . '.mind';
	if ( ! move_uploaded_file( $_FILES['mind']['tmp_name'], $up['dir'] . $name ) ) {
		wp_send_json_error( 'Súbor sa nepodarilo uložiť.' );
	}
	$old = ars_ar_targets();
	if ( $old['file'] && file_exists( $up['dir'] . $old['file'] ) ) {
		wp_delete_file( $up['dir'] . $old['file'] );
	}
	$quality = json_decode( wp_unslash( $_POST['quality'] ?? '[]' ), true );
	foreach ( $ids as $i => $id ) {
		if ( is_array( $quality ) && isset( $quality[ $i ] ) ) {
			update_post_meta( $id, '_ars_quality', absint( $quality[ $i ] ) );
		}
	}
	update_option( 'ars_ar_targets', array(
		'file'     => $name,
		'works'    => $ids,
		'hash'     => sanitize_key( wp_unslash( $_POST['hash'] ?? '' ) ),
		'compiled' => time(),
	), false );
	wp_send_json_success( array( 'count' => count( $ids ) ) );
} );
