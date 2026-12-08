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
		'scene'     => ars_ar_sanitize_scene( json_decode( (string) get_post_meta( $post_id, '_ars_scene', true ), true ) ),
		'chroma'    => ars_ar_sanitize_chroma( json_decode( (string) get_post_meta( $post_id, '_ars_chroma', true ), true ) ),
	);
}

/** Umiestnenie videa voči dielu. Jednotky: šírka diela = 1, stred diela = 0, uhly v stupňoch. */
function ars_ar_sanitize_scene( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$vec = function ( $v, $n, $def, $min, $max ) {
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$x     = is_array( $v ) && isset( $v[ $i ] ) && is_numeric( $v[ $i ] ) ? (float) $v[ $i ] : $def;
			$out[] = round( max( $min, min( $max, $x ) ), 4 );
		}
		return $out;
	};
	$va = isset( $in['va'] ) && is_numeric( $in['va'] ) ? (float) $in['va'] : 0;
	return array(
		'fit' => ( isset( $in['fit'] ) && 'video' === $in['fit'] ) ? 'video' : 'target',
		'va'  => $va > 0.05 && $va < 20 ? round( $va, 5 ) : 0,
		'p'   => $vec( $in['p'] ?? null, 3, 0, -20, 20 ),
		'r'   => $vec( $in['r'] ?? null, 3, 0, -360, 360 ),
		's'   => $vec( $in['s'] ?? null, 2, 1, 0.01, 50 ),
	);
}

/** Odstránenie farby z videa. Hodnoty 0–100 ako v posuvníkoch. */
function ars_ar_sanitize_chroma( $in ) {
	$in    = is_array( $in ) ? $in : array();
	$color = isset( $in['color'] ) ? sanitize_hex_color( $in['color'] ) : '';
	$num   = function ( $k, $def ) use ( $in ) {
		return isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ? max( 0, min( 100, (int) round( $in[ $k ] ) ) ) : $def;
	};
	$extra = array();
	foreach ( ( isset( $in['extra'] ) && is_array( $in['extra'] ) ? $in['extra'] : array() ) as $c ) {
		// Každá ďalšia farba má vlastné nastavenia; staršie uloženia mali len hex.
		$c  = is_array( $c ) ? $c : array( 'color' => (string) $c );
		$hx = isset( $c['color'] ) ? sanitize_hex_color( (string) $c['color'] ) : '';
		if ( ! $hx || count( $extra ) >= 3 ) {
			continue;
		}
		$n       = function ( $k ) use ( $c, $num ) {
			return isset( $c[ $k ] ) && is_numeric( $c[ $k ] ) ? max( 0, min( 100, (int) round( $c[ $k ] ) ) ) : $num( $k, array( 'tol' => 18, 'soft' => 10, 'spill' => 50 )[ $k ] );
		};
		$extra[] = array(
			'color' => $hx,
			'hide'  => ! empty( $c['hide'] ),
			'show'  => isset( $c['show'] ) && is_numeric( $c['show'] ) ? max( 0, min( 100, (int) round( $c['show'] ) ) ) : $num( 'show', 0 ),
			'tol'   => $n( 'tol' ),
			'soft'  => $n( 'soft' ),
			'spill' => $n( 'spill' ),
		);
	}
	return array(
		'on'    => ! empty( $in['on'] ),
		'removed' => ! empty( $in['removed'] ),
		'hide'    => ! empty( $in['hide'] ), // hlavná farba vypnutá okom // všetky farby zmazané košom
		'color' => $color ? $color : '#00b140',
		'extra' => $extra,
		'show'  => $num( 'show', 0 ), // 0 = farba zmizne, 100 = ostane viditeľná
		'tol'   => $num( 'tol', 18 ),
		'soft'  => $num( 'soft', 10 ),
		'spill' => $num( 'spill', 50 ),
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
			<?php $ars_q = get_post_meta( $post->ID, '_ars_quality', true ); if ( $ars_q ) : ?>
				<p><?php echo ars_ar_quality_badge( $ars_q ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
			<?php endif; ?>
			<p class="description">Odfoť dielo rovno spredu, bez okolia a odleskov. Funguje najlepšie dielo s množstvom detailov a kontrastu, hladké plochy a opakujúce sa vzory sa rozpoznávajú horšie.</p>
		</div>
		<?php if ( '' !== (string) get_post_meta( $post->ID, '_ars_layers', true ) ) : ?>
		<div class="ars-ar-meta__col">
			<h4>2. Vrstvy (videá a obrázky)</h4>
			<p>Toto dielo má vrstvy z AR štúdia (<?php echo count( ars_ar_get_layers( $post->ID ) ); ?>). Videá, obrázky a ich umiestnenie uprav v štúdiu.</p>
			<p><a class="button button-primary" href="<?php echo esc_url( ars_ar_studio_url( array( 'dielo' => $post->ID ) ) ); ?>">Otvoriť v AR štúdiu</a></p>
		</div>
		<?php else : ?>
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
		<?php endif; ?>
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
	if ( 'apriltag' === ars_ar_setting( 'engine' ) ) {
		ars_ar_render_tag_fields( $post );
	}
}

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'ars_ar_editor', 'Editor scény (2D / 3D)', 'ars_ar_render_editor', ARS_AR_CPT, 'normal', 'high' );
} );

function ars_ar_render_editor( $post ) {
	if ( '' !== (string) get_post_meta( $post->ID, '_ars_layers', true ) ) {
		echo '<p>Dielo má vrstvy – editor je v <a href="' . esc_url( ars_ar_studio_url( array( 'dielo' => $post->ID ) ) ) . '">AR štúdiu</a>.</p>';
		return;
	}
	$w      = ars_ar_get_work( $post->ID );
	$target = $w['target_id'] ? ars_ar_target_image( $w['target_id'] ) : null;
	include ARS_AR_DIR . 'templates/editor.php';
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
	if ( isset( $_POST['ars_scene'] ) ) {
		$scene = ars_ar_sanitize_scene( json_decode( wp_unslash( $_POST['ars_scene'] ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitizované vyššie
		update_post_meta( $post_id, '_ars_scene', wp_slash( wp_json_encode( $scene ) ) );
	}
	if ( isset( $_POST['ars_chroma'] ) ) {
		$chroma = ars_ar_sanitize_chroma( json_decode( wp_unslash( $_POST['ars_chroma'] ), true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_post_meta( $post_id, '_ars_chroma', wp_slash( wp_json_encode( $chroma ) ) );
	}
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
		} else { // 8th Wall: dielo je naživo hneď po uložení
			echo '<span class="ars-ar-badge ars-ar-badge--ok">naživo</span> ';
			echo ars_ar_quality_badge( get_post_meta( $post_id, '_ars_quality', true ) ); // phpcs:ignore WordPress.Security.EscapeOutput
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
		wp_enqueue_script( 'ars-ar-editor', ARS_AR_URL . 'assets/editor.js', array(), ARS_AR_VERSION, true );
	}
} );

/** Editor je ES modul (three.js). */
add_filter( 'script_loader_tag', function ( $tag, $handle ) {
	if ( in_array( $handle, array( 'ars-ar-editor', 'ars-ar-studio-editor' ), true ) && false === strpos( $tag, 'type="module"' ) ) {
		$tag = preg_replace( '/<script(?![^>]*type=)/', '<script type="module"', $tag, 1 );
		$tag = str_replace( array( "type='text/javascript'", 'type="text/javascript"' ), 'type="module"', $tag );
	}
	return $tag;
}, 10, 2 );
