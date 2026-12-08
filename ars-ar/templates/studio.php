<?php
/**
 * AR Štúdio – samostatná stránka na správu diel (tvojweb.sk/ar/studio/).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$s       = ars_ar_settings();
$can     = is_user_logged_in() && current_user_can( 'edit_posts' );
$edit_id = isset( $_GET['dielo'] ) ? sanitize_key( wp_unslash( $_GET['dielo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$editing = $can && '' !== $edit_id;
$page    = isset( $_GET['stranka'] ) ? sanitize_key( wp_unslash( $_GET['stranka'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
if ( 'nastavenia' === $page && ! current_user_can( 'manage_options' ) ) {
	$page = '';
}
if ( ! in_array( $page, array( 'statistiky', 'nastavenia' ), true ) || $editing ) {
	$page = '';
}
$post    = null;
if ( $editing && 'nove' !== $edit_id ) {
	$post = get_post( absint( $edit_id ) );
	if ( ! $post || ARS_AR_CPT !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		$editing = false;
		$post    = null;
	}
}
if ( $editing && ! $post ) {
	// Nové dielo: prázdny objekt, aby šablóny metaboxu a editora fungovali bez úprav.
	$post = (object) array( 'ID' => 0, 'post_title' => '' );
}
?><!doctype html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( 'Štúdio – ' . $s['title'] ); ?></title>
<?php wp_print_styles(); // len to, čo zaradil plugin a wp_enqueue_media (téma sa tu nenačítava) ?>
<style>:root{--accent:<?php echo esc_html( $s['accent'] ); ?>}</style>
</head>
<body class="ars-studio wp-core-ui<?php echo $editing ? ' is-editor' : ''; ?>">
<?php if ( ! $editing ) : ?>
<header class="st-top">
	<a class="st-brand" href="<?php echo esc_url( ars_ar_studio_url() ); ?>"><span class="st-dot"></span><?php echo esc_html( $s['title'] ); ?> <small>štúdio</small></a>
	<?php if ( is_user_logged_in() ) : ?>
		<nav class="st-nav">
			<a href="<?php echo esc_url( ars_ar_studio_url() ); ?>" class="<?php echo '' === $page ? 'is-active' : ''; ?>">Diela</a>
			<a href="<?php echo esc_url( ars_ar_studio_url( array( 'stranka' => 'statistiky' ) ) ); ?>" class="<?php echo 'statistiky' === $page ? 'is-active' : ''; ?>">Štatistiky</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( ars_ar_studio_url( array( 'stranka' => 'nastavenia' ) ) ); ?>" class="<?php echo 'nastavenia' === $page ? 'is-active' : ''; ?>">Nastavenia</a>
			<?php endif; ?>
			<span class="st-sep"></span>
			<span class="st-user"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
			<a href="<?php echo esc_url( wp_logout_url( ars_ar_studio_url() ) ); ?>">Odhlásiť</a>
		</nav>
	<?php endif; ?>
</header>
<?php endif; ?>

<main class="<?php echo $editing ? 'st-editor' : 'st-main'; ?>">
<?php if ( ! is_user_logged_in() ) : ?>
	<div class="st-login">
		<h1>Prihlásenie</h1>
		<p>Prihlás sa účtom z webu, ktorým upravuješ obsah.</p>
		<?php wp_login_form( array( 'redirect' => ars_ar_studio_url(), 'label_username' => 'Meno alebo e-mail', 'label_password' => 'Heslo', 'label_remember' => 'Zapamätať si ma', 'label_log_in' => 'Prihlásiť sa' ) ); ?>
		<p><a href="<?php echo esc_url( wp_lostpassword_url( ars_ar_studio_url() ) ); ?>">Zabudnuté heslo</a></p>
	</div>

<?php elseif ( ! $can ) : ?>
	<div class="st-login"><h1>Nemáš prístup</h1><p>Tvoj účet nemôže upravovať diela. Požiadaj správcu webu o rolu Autor alebo Editor.</p></div>

<?php elseif ( $editing ) : ?>
	<?php // phpcs:disable WordPress.Security.NonceVerification ?>
	<?php if ( isset( $_GET['ulozene'] ) ) : ?>
		<div class="st-toast" data-toast>Uložené. Zmeny sú hneď naživo v galérii.</div>
	<?php endif; ?>
	<?php include ARS_AR_DIR . 'templates/studio-editor.php'; ?>

<?php elseif ( 'statistiky' === $page ) : ?>
	<?php ars_ar_render_stats_page(); ?>

<?php elseif ( 'nastavenia' === $page ) : ?>
	<?php ars_ar_render_settings_page(); ?>

<?php else : ?>
	<?php $works = ars_ar_studio_works(); ?>
	<?php if ( isset( $_GET['zmazane'] ) ) : ?>
		<div class="st-notice">Dielo je v koši.</div>
	<?php endif; ?>
	<div class="st-head">
		<h1>Diela <span><?php echo count( $works ); ?></span></h1>
		<a class="button button-primary button-large" href="<?php echo esc_url( ars_ar_studio_url( array( 'dielo' => 'nove' ) ) ); ?>">+ Pridať dielo</a>
	</div>
	<?php if ( ! $works ) : ?>
		<p class="st-empty">Zatiaľ tu nie je žiadne dielo. Začni tlačidlom Pridať dielo: nahraj fotku diela a video, ktoré sa na ňom prehrá.</p>
	<?php else : ?>
		<div class="st-grid">
			<?php foreach ( $works as $w ) : ?>
				<?php
				$img    = $w['target_id'] ? ars_ar_target_image( $w['target_id'] ) : null;
				$nl     = count( ars_ar_viewer_layers( $w['id'] ) );
				$live   = $w['active'] && $nl && $img && get_post_status( $w['id'] ) === 'publish';
				$status = $live ? 'naživo' : ( ! $img ? 'chýba fotka' : ( ! $nl ? 'bez vrstiev' : 'vypnuté' ) );
				?>
				<?php
				$ars_main  = current( array_filter( ars_ar_viewer_layers( $w['id'] ), function ( $l ) { return $l['main']; } ) );
				$ars_edit  = ars_ar_studio_url( array( 'dielo' => $w['id'] ) );
				// Náhľad ako pozadie: pluginy na lazy-load (napr. LiteSpeed) prepisujú <img> a bez ich skriptov ostane prázdny.
				$ars_thumb = $w['target_id'] ? wp_get_attachment_image_url( $w['target_id'], 'medium_large' ) : '';
				$ars_thumb = $ars_thumb ? $ars_thumb : ( $img ? $img['url'] : '' );
				?>
				<div class="st-tile">
					<a class="st-thumb" href="<?php echo esc_url( $ars_edit ); ?>"<?php if ( $ars_thumb ) : ?> style="background-image:url('<?php echo esc_url( $ars_thumb ); ?>')"<?php endif; ?>>
					</a>
					<div class="st-tile__body">
						<div class="st-tile__text">
							<a href="<?php echo esc_url( $ars_edit ); ?>"><strong><span class="st-live<?php echo $live ? ' is-live' : ''; ?>" title="<?php echo esc_attr( $status ); ?>"></span><?php echo esc_html( $w['title'] ? $w['title'] : 'Bez názvu' ); ?></strong></a>
						</div>
						<?php if ( $ars_main && 'video' === $ars_main['type'] ) : ?>
							<button type="button" class="st-ibtn" data-play="<?php echo esc_url( $ars_main['url'] ); ?>" title="Prehrať video" aria-label="Prehrať video"><svg class="st-ic" viewBox="0 0 24 24"><polygon points="6 4 20 12 6 20 6 4"/></svg></button>
						<?php endif; ?>
						<details class="st-menu">
							<summary class="st-ibtn" title="Viac" aria-label="Viac"><svg class="st-ic" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></summary>
							<div class="st-menu__list">
								<a href="<?php echo esc_url( $ars_edit ); ?>">Upraviť</a>
								<a href="<?php echo esc_url( ars_ar_page_url() ); ?>" target="_blank" rel="noopener">Otvoriť AR (/ar/)</a>
								<a class="is-danger" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $w['id'] ), 'ars_ar_studio_delete_' . $w['id'] ) ); ?>" onclick="return confirm('Presunúť dielo do koša?')">Zmazať</a>
							</div>
						</details>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php // phpcs:enable ?>
<?php endif; ?>
</main>
<?php
if ( $can ) {
	wp_print_scripts();
	wp_print_media_templates();
}
?>
<script>
document.addEventListener('click', function (e) {
	var b = e.target.closest('[data-play]');
	document.querySelectorAll('.st-menu[open]').forEach(function (m) { if (!m.contains(e.target)) m.removeAttribute('open'); });
	if (!b) return;
	var thumb = b.closest('.st-tile').querySelector('.st-thumb');
	var v = thumb.querySelector('video');
	document.querySelectorAll('.st-thumb video').forEach(function (o) { if (o !== v) { o.remove(); } });
	if (v) { v.remove(); return; }
	v = document.createElement('video');
	v.src = b.dataset.play; v.playsInline = true; v.autoplay = true; v.loop = true; v.controls = false;
	v.addEventListener('click', function (ev) { ev.preventDefault(); v.remove(); });
	thumb.appendChild(v);
});
</script>
</body>
</html>
