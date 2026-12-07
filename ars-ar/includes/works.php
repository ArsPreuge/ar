<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'ars_ar_register_cpt' );

function ars_ar_register_cpt() {
	register_post_type( ARS_AR_CPT, array(
		'labels'          => array(
			'name'               => 'AR diela',
			'singular_name'      => 'AR dielo',
			'menu_name'          => 'AR Galéria',
			'all_items'          => 'Všetky diela',
			'add_new'            => 'Pridať dielo',
			'add_new_item'       => 'Pridať nové dielo',
			'edit_item'          => 'Upraviť dielo',
			'new_item'           => 'Nové dielo',
			'search_items'       => 'Hľadať diela',
			'not_found'          => 'Zatiaľ žiadne diela',
			'not_found_in_trash' => 'Kôš je prázdny',
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'menu_icon'       => 'dashicons-camera',
		'menu_position'   => 26,
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'map_meta_cap'    => true,
	) );
}

/** Údaje diela v jednom poli. */
function ars_ar_get_work( $post_id ) {
	$video_id  = (int) get_post_meta( $post_id, '_ars_video_id', true );
	$video_url = $video_id ? wp_get_attachment_url( $video_id ) : '';
	$external  = (string) get_post_meta( $post_id, '_ars_video_url', true );
	return array(
		'id'        => (int) $post_id,
		'title'     => get_the_title( $post_id ),
		'target_id' => (int) get_post_meta( $post_id, '_ars_target_id', true ),
		'video_id'  => $video_id,
		'video'     => $external ? $external : $video_url,
		'external'  => $external,
		'active'    => get_post_meta( $post_id, '_ars_active', true ) !== '0',
		'loop'      => get_post_meta( $post_id, '_ars_loop', true ) === '1',
		'link'      => (string) get_post_meta( $post_id, '_ars_link', true ),
		'link_text' => (string) get_post_meta( $post_id, '_ars_link_text', true ),
	);
}

/** Publikované, aktívne diela s obrázkom (to sú tie, ktoré sa kompilujú). */
function ars_ar_active_works() {
	$ids = get_posts( array(
		'post_type'      => ARS_AR_CPT,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'fields'         => 'ids',
	) );
	$out = array();
	foreach ( $ids as $id ) {
		$w = ars_ar_get_work( $id );
		if ( $w['active'] && $w['target_id'] && ars_ar_target_image( $w['target_id'] ) ) {
			$out[] = $w;
		}
	}
	return $out;
}

/* ---------- Metabox ---------- */

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'ars_ar_work', 'Dielo a video', 'ars_ar_render_metabox', ARS_AR_CPT, 'normal', 'high' );
} );

function ars_ar_render_metabox( $post ) {
	$w      = ars_ar_get_work( $post->ID );
	$target = $w['target_id'] ? ars_ar_target_image( $w['target_id'] ) : null;
	$video  = $w['video_id'] ? wp_get_attachment_url( $w['video_id'] ) : '';
	wp_nonce_field( 'ars_ar_save_work', 'ars_ar_nonce' );
	?>
	<div class="ars-ar-meta">
		<div class="ars-ar-meta__col">
			<h4>1. Fotka diela (čo kamera rozpoznáva)</h4>
			<div class="ars-ar-preview" data-preview="target">
				<?php if ( $target ) : ?>
					<img src="<?php echo esc_url( $target['url'] ); ?>" alt="">
				<?php else : ?>
					<span>Zatiaľ bez fotky</span>
				<?php endif; ?>
			</div>
			<input type="hidden" name="ars_target_id" value="<?php echo esc_attr( $w['target_id'] ); ?>">
			<button type="button" class="button" data-pick="target">Vybrať fotku</button>
			<button type="button" class="button-link ars-ar-clear" data-clear="target">Odstrániť</button>
			<p class="description">Odfoť dielo rovno spredu, bez okolia a odleskov. Funguje najlepšie dielo s množstvom detailov a kontrastu, hladké plochy a opakujúce sa vzory sa rozpoznávajú horšie.</p>
		</div>
		<div class="ars-ar-meta__col">
			<h4>2. Video, ktoré sa prehrá na diele</h4>
			<div class="ars-ar-preview" data-preview="video">
				<?php if ( $video ) : ?>
					<video src="<?php echo esc_url( $video ); ?>" muted playsinline controls preload="metadata"></video>
				<?php else : ?>
					<span>Zatiaľ bez videa</span>
				<?php endif; ?>
			</div>
			<input type="hidden" name="ars_video_id" value="<?php echo esc_attr( $w['video_id'] ); ?>">
			<button type="button" class="button" data-pick="video">Vybrať video</button>
			<button type="button" class="button-link ars-ar-clear" data-clear="video">Odstrániť</button>
			<p><label>alebo adresa videa (MP4 na inom úložisku)<br>
				<input type="url" class="widefat" name="ars_video_url" value="<?php echo esc_attr( $w['external'] ); ?>" placeholder="https://…/video.mp4"></label></p>
			<p class="description">Video by malo mať rovnaký pomer strán ako dielo, inak sa roztiahne. Odporúčané MP4 (H.264), 720p, do 20 MB.</p>
		</div>
	</div>
	<hr>
	<p>
		<label><input type="checkbox" name="ars_active" value="1" <?php checked( $w['active'] ); ?>> Dielo je aktívne (kamera ho rozpoznáva)</label><br>
		<label><input type="checkbox" name="ars_loop" value="1" <?php checked( $w['loop'] ); ?>> Prehrávať video dokola</label>
	</p>
	<p class="ars-ar-row">
		<label>Odkaz „viac o diele“ (nepovinné)<br>
			<input type="url" class="regular-text" name="ars_link" value="<?php echo esc_attr( $w['link'] ); ?>" placeholder="https://"></label>
		<label>Text tlačidla<br>
			<input type="text" class="regular-text" name="ars_link_text" value="<?php echo esc_attr( $w['link_text'] ); ?>" placeholder="Viac o diele"></label>
	</p>
	<?php
}

add_action( 'save_post_' . ARS_AR_CPT, function ( $post_id ) {
	if ( ! isset( $_POST['ars_ar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ars_ar_nonce'] ) ), 'ars_ar_save_work' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	update_post_meta( $post_id, '_ars_target_id', absint( $_POST['ars_target_id'] ?? 0 ) );
	update_post_meta( $post_id, '_ars_video_id', absint( $_POST['ars_video_id'] ?? 0 ) );
	update_post_meta( $post_id, '_ars_video_url', esc_url_raw( wp_unslash( $_POST['ars_video_url'] ?? '' ) ) );
	update_post_meta( $post_id, '_ars_active', empty( $_POST['ars_active'] ) ? '0' : '1' );
	update_post_meta( $post_id, '_ars_loop', empty( $_POST['ars_loop'] ) ? '0' : '1' );
	update_post_meta( $post_id, '_ars_link', esc_url_raw( wp_unslash( $_POST['ars_link'] ?? '' ) ) );
	update_post_meta( $post_id, '_ars_link_text', sanitize_text_field( wp_unslash( $_POST['ars_link_text'] ?? '' ) ) );
} );

/* ---------- Zoznam diel ---------- */

add_filter( 'manage_' . ARS_AR_CPT . '_posts_columns', function ( $cols ) {
	$new = array();
	foreach ( $cols as $k => $v ) {
		if ( 'title' === $k ) {
			$new['ars_thumb'] = '';
		}
		$new[ $k ] = $v;
		if ( 'title' === $k ) {
			$new['ars_status'] = 'Stav';
			$new['ars_found']  = 'Rozpoznania (30 dní)';
		}
	}
	unset( $new['date'] );
	return $new;
} );

add_action( 'manage_' . ARS_AR_CPT . '_posts_custom_column', function ( $col, $post_id ) {
	$w = ars_ar_get_work( $post_id );
	if ( 'ars_thumb' === $col ) {
		$img = $w['target_id'] ? wp_get_attachment_image_src( $w['target_id'], 'thumbnail' ) : null;
		echo $img ? '<img src="' . esc_url( $img[0] ) . '" class="ars-ar-thumb" alt="">' : '<span class="ars-ar-thumb ars-ar-thumb--empty"></span>';
	}
	if ( 'ars_status' === $col ) {
		$compiled = in_array( (int) $post_id, ars_ar_compiled_ids(), true );
		$problems = array();
		if ( ! $w['target_id'] ) {
			$problems[] = 'chýba fotka';
		}
		if ( ! $w['video'] ) {
			$problems[] = 'chýba video';
		}
		if ( ! $w['active'] ) {
			echo '<span class="ars-ar-badge">vypnuté</span>';
		} elseif ( $problems ) {
			echo '<span class="ars-ar-badge ars-ar-badge--warn">' . esc_html( implode( ', ', $problems ) ) . '</span>';
		} elseif ( $compiled ) {
			echo '<span class="ars-ar-badge ars-ar-badge--ok">naživo</span>';
		} else {
			echo '<span class="ars-ar-badge ars-ar-badge--warn">čaká na aktualizáciu rozpoznávania</span>';
		}
	}
	if ( 'ars_found' === $col ) {
		echo esc_html( number_format_i18n( ars_ar_work_found_count( $post_id, 30 ) ) );
	}
}, 10, 2 );

/* ---------- Admin assets ---------- */

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || ARS_AR_CPT !== $screen->post_type ) {
		return;
	}
	wp_enqueue_style( 'ars-ar-admin', ARS_AR_URL . 'assets/admin.css', array(), ARS_AR_VERSION );
	if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		wp_enqueue_media();
		wp_enqueue_script( 'ars-ar-metabox', ARS_AR_URL . 'assets/metabox.js', array( 'jquery' ), ARS_AR_VERSION, true );
	}
} );
