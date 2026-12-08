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
				$ars_edit  = ars_ar_studio_url( array( 'dielo' => $w['id'] ) );
				$ars_views = function_exists( 'ars_ar_work_found_count' ) ? ars_ar_work_found_count( $w['id'], 30 ) : 0;
				// Náhľad ako pozadie: pluginy na lazy-load (napr. LiteSpeed) prepisujú <img> a bez ich skriptov ostane prázdny.
				$ars_thumb = $w['target_id'] ? wp_get_attachment_image_url( $w['target_id'], 'medium_large' ) : '';
				$ars_thumb = $ars_thumb ? $ars_thumb : ( $img ? $img['url'] : '' );
				?>
				<div class="st-tile">
					<a class="st-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $w['id'] ), 'ars_ar_studio_delete_' . $w['id'] ) ); ?>" title="Zmazať dielo" aria-label="Zmazať dielo" onclick="return confirm('Presunúť dielo „<?php echo esc_js( $w['title'] ); ?>“ do koša?')"><svg class="st-ic" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/></svg></a>
					<a class="st-thumb" href="<?php echo esc_url( $ars_edit ); ?>"<?php if ( $ars_thumb ) : ?> style="background-image:url('<?php echo esc_url( $ars_thumb ); ?>')"<?php endif; ?>>
					</a>
					<div class="st-tile__body">
						<div class="st-tile__text">
							<a href="<?php echo esc_url( $ars_edit ); ?>"><strong><span class="st-live<?php echo $live ? ' is-live' : ''; ?>" title="<?php echo esc_attr( $status ); ?>"></span><?php echo esc_html( $w['title'] ? $w['title'] : 'Bez názvu' ); ?></strong></a>
						</div>
						<span class="st-views" title="Zobrazenia za posledných 30 dní"><svg class="st-ic" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><?php echo esc_html( number_format_i18n( $ars_views ) ); ?></span>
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
</body>
</html>
