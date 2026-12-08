<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_post_ars_ar_settings', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	check_admin_referer( 'ars_ar_settings' );
	$old  = ars_ar_settings();
	$slug = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
	$new  = array(
		'slug'        => $slug ? $slug : 'ar',
		'title'       => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
		'intro'       => sanitize_textarea_field( wp_unslash( $_POST['intro'] ?? '' ) ),
		'button'      => sanitize_text_field( wp_unslash( $_POST['button'] ?? '' ) ),
		'accent'      => sanitize_hex_color( wp_unslash( $_POST['accent'] ?? '' ) ) ?: '#ff5a36',
		'skip_admins' => empty( $_POST['skip_admins'] ) ? 0 : 1,
		'sound'       => empty( $_POST['sound'] ) ? 0 : 1,
		'tracking'    => in_array( $_POST['tracking'] ?? '', array( 'tight', 'balanced', 'smooth', 'custom' ), true ) ? sanitize_key( $_POST['tracking'] ) : 'balanced',
		'engine'      => isset( ars_ar_engines()[ sanitize_key( $_POST['engine'] ?? '' ) ] ) ? sanitize_key( $_POST['engine'] ) : '8thwall',
		'camera'      => in_array( $_POST['camera'] ?? '', array( 'sd', 'hd', 'fhd' ), true ) ? sanitize_key( $_POST['camera'] ) : 'hd',
		'track_cutoff' => max( 0.01, min( 10, (float) ( $_POST['track_cutoff'] ?? 1 ) ) ),
		'track_beta'   => max( 0, min( 50, (float) ( $_POST['track_beta'] ?? 2 ) ) ),
		'track_snap'   => max( 0, min( 1000, (float) ( $_POST['track_snap'] ?? 150 ) ) ),
		'zoom_ui'      => empty( $_POST['zoom_ui'] ) ? 0 : 1,
		'zoom'         => max( 1, min( 10, (float) ( $_POST['zoom'] ?? 1 ) ) ),
	);
	update_option( 'ars_ar_settings', $new );
	if ( $old['slug'] !== $new['slug'] ) {
		ars_ar_add_rewrite();
		flush_rewrite_rules();
	}
	wp_safe_redirect( ars_ar_back_url( 'ars-ar-settings', array( 'saved' => 1 ) ) );
	exit;
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'ars_ar_work_page_ars-ar-settings' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'ars-ar-qrcode', ARS_AR_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
	wp_enqueue_script( 'ars-ar-qr', ARS_AR_URL . 'assets/qr.js', array( 'ars-ar-qrcode' ), ARS_AR_VERSION, true );
} );

function ars_ar_render_settings_page() {
	$s   = ars_ar_settings();
	$url = ars_ar_page_url();
	?>
	<div class="wrap ars-ar-wrap">
		<?php if ( empty( $GLOBALS['ars_ar_in_studio'] ) ) : ?><h1>Nastavenia a QR kód</h1><?php else : ?><div class="st-head"><h1>Nastavenia</h1></div><?php endif; ?>
		<?php if ( ! empty( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p>Uložené.</p></div>
		<?php endif; ?>
		<?php if ( ! is_ssl() && strpos( home_url(), 'https://' ) !== 0 ) : ?>
			<div class="notice notice-error"><p><strong>Web nebeží na HTTPS.</strong> Prehliadače v mobile bez HTTPS nepovolia kameru, takže AR nebude fungovať.</p></div>
		<?php endif; ?>

		<div class="ars-ar-panels">
			<section class="ars-ar-card">
				<h2>Adresa pre divákov</h2>
				<p><a href="<?php echo esc_url( $url ); ?>" target="_blank" class="ars-ar-url"><?php echo esc_html( $url ); ?></a></p>
				<div id="ars-ar-qr" data-url="<?php echo esc_attr( $url ); ?>"></div>
				<p>
					<button type="button" class="button" data-qr-download="svg">Stiahnuť SVG (na tlač)</button>
					<button type="button" class="button" data-qr-download="png">Stiahnuť PNG</button>
				</p>
				<p class="description">Jeden QR kód pre všetky diela. Môžeš ho dať na plagát, tabuľku pri diele aj do bulletinu.</p>
			</section>

			<section class="ars-ar-card">
				<h2>Úvodná obrazovka</h2>
				<form method="post" novalidate action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ars_ar_settings">
					<?php if ( ! empty( $GLOBALS['ars_ar_in_studio'] ) ) : ?><input type="hidden" name="studio" value="1"><?php endif; ?>
					<?php wp_nonce_field( 'ars_ar_settings' ); ?>
					<?php $ars_ro = ! current_user_can( 'manage_options' ); ?>
					<?php if ( $ars_ro ) : ?><p class="description">Nastavenia môže meniť len správca webu.</p><?php endif; ?>
					<fieldset <?php disabled( $ars_ro ); ?> style="border:0;margin:0;padding:0;min-width:0">
					<table class="form-table" role="presentation">
						<tr><th><label for="ars-slug">Adresa</label></th>
							<td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input id="ars-slug" name="slug" value="<?php echo esc_attr( $s['slug'] ); ?>" class="small-text" style="width:10em"></td></tr>
						<tr><th><label for="ars-title">Nadpis</label></th>
							<td><input id="ars-title" name="title" value="<?php echo esc_attr( $s['title'] ); ?>" class="regular-text"></td></tr>
						<tr><th><label for="ars-intro">Úvodný text</label></th>
							<td><textarea id="ars-intro" name="intro" rows="3" class="large-text"><?php echo esc_textarea( $s['intro'] ); ?></textarea></td></tr>
						<tr><th><label for="ars-button">Tlačidlo</label></th>
							<td><input id="ars-button" name="button" value="<?php echo esc_attr( $s['button'] ); ?>" class="regular-text"></td></tr>
						<tr><th><label for="ars-accent">Farba</label></th>
							<td><input id="ars-accent" type="color" name="accent" value="<?php echo esc_attr( $s['accent'] ); ?>"></td></tr>
						<tr><th>Zvuk</th>
							<td><label><input type="checkbox" name="sound" value="1" <?php checked( $s['sound'] ); ?>> Prehrávať videá so zvukom (divák ho vie vypnúť)</label></td></tr>
						<tr><th><label for="ars-tracking">Sledovanie diela</label></th>
							<td><select id="ars-tracking" name="tracking">
								<option value="tight" <?php selected( $s['tracking'], 'tight' ); ?>>Pevné – okamžitá reakcia, v pokoji sa môže mierne chvieť</option>
								<option value="balanced" <?php selected( $s['tracking'], 'balanced' ); ?>>Vyvážené (odporúčané)</option>
								<option value="smooth" <?php selected( $s['tracking'], 'smooth' ); ?>>Plynulé – bez chvenia, pri rýchlom pohybe mierne zaostáva</option>
								<option value="custom" <?php selected( $s['tracking'], 'custom' ); ?>>Vlastné</option>
							</select>
							<p>Vlastné: pokoj <input type="number" step="0.05" min="0.01" max="10" name="track_cutoff" value="<?php echo esc_attr( $s['track_cutoff'] ); ?>" class="small-text">
								reakcia <input type="number" step="0.1" min="0" max="50" name="track_beta" value="<?php echo esc_attr( $s['track_beta'] ); ?>" class="small-text">
								dorovnanie <input type="number" step="10" min="0" max="1000" name="track_snap" value="<?php echo esc_attr( $s['track_snap'] ); ?>" class="small-text"></p>
							<p class="description">Vyladiť sa to dá priamo pri diele: otvor <a href="<?php echo esc_url( add_query_arg( 'ladenie', '1', ars_ar_page_url() ) ); ?>" target="_blank"><?php echo esc_html( add_query_arg( 'ladenie', '1', ars_ar_page_url() ) ); ?></a> – zobrazia sa posuvníky, ktoré menia správanie naživo.</p></td></tr>
						<tr><th><label for="ars-engine">Engine</label></th>
							<td><select id="ars-engine" name="engine">
								<?php foreach ( ars_ar_engines() as $k => $label ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['engine'], $k ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">Čím sa rozpoznávajú diela na <code>/<?php echo esc_html( $s['slug'] ); ?>/</code>. Iný engine sa dá vyskúšať bez zmeny cez adresu, napr. <code>?engine=8thwall</code>.</p></td></tr>
						<tr><th><label for="ars-camera">Kvalita kamery</label></th>
							<td><select id="ars-camera" name="camera">
								<option value="sd" <?php selected( $s['camera'], 'sd' ); ?>>Základná 640×480 – najrýchlejšia, pre staršie mobily</option>
								<option value="hd" <?php selected( $s['camera'], 'hd' ); ?>>HD 1280×720 (odporúčané)</option>
								<option value="fhd" <?php selected( $s['camera'], 'fhd' ); ?>>Full HD 1920×1080 – najostrejší obraz, viac zaťaží mobil</option>
							</select>
							<p class="description">Vyššie rozlíšenie = ostrejší obraz aj presnejšie sledovanie, ale rozpoznávanie spracúva viac bodov. Ak v režime ladenia klesne pod 15 snímok/s, zvoľ nižšie.</p></td></tr>
						<tr><th>Kamera</th>
							<td><label><input type="checkbox" name="zoom_ui" value="1" <?php checked( $s['zoom_ui'] ); ?>> Diváci môžu približovať (tlačidlá 1× 2× 3× a dvoma prstami)</label>
							<p><label>Priblíženie na začiatku <input type="number" name="zoom" min="1" max="10" step="0.1" value="<?php echo esc_attr( $s['zoom'] ); ?>" style="width:5em">×</label></p>
							<p class="description">Ťuknutím do obrazu divák zaostrí na to miesto. Zoom ide len tam, kde ho telefón webu dovolí (iPhone so Safari, Chrome na Androide). Vyskúšať bez zmeny nastavení: <code>/ar/?zoom=1</code></p></td></tr>
						<tr><th>Štatistiky</th>
							<td><label><input type="checkbox" name="skip_admins" value="1" <?php checked( $s['skip_admins'] ); ?>> Nepočítať moje návštevy (prihlásení administrátori)</label></td></tr>
					</table>
					</fieldset>
					<?php if ( ! $ars_ro ) : ?><p class="submit"><button type="submit" class="button button-primary">Uložiť</button></p><?php endif; ?>
				</form>
			</section>
		</div>
	</div>
	<?php
}
