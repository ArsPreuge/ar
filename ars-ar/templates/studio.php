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
<body class="ars-studio wp-core-ui">
<header class="st-top">
	<a class="st-brand" href="<?php echo esc_url( ars_ar_studio_url() ); ?>"><span class="st-dot"></span><?php echo esc_html( $s['title'] ); ?> <small>štúdio</small></a>
	<?php if ( is_user_logged_in() ) : ?>
		<nav class="st-nav">
			<a href="<?php echo esc_url( ars_ar_page_url() ); ?>" target="_blank">Otvoriť galériu</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ARS_AR_CPT . '&page=ars-ar-settings' ) ); ?>">Nastavenia a QR</a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ARS_AR_CPT . '&page=ars-ar-stats' ) ); ?>">Štatistiky</a>
			<?php endif; ?>
			<span class="st-user"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
			<a href="<?php echo esc_url( wp_logout_url( ars_ar_studio_url() ) ); ?>">Odhlásiť</a>
		</nav>
	<?php endif; ?>
</header>

<main class="st-main">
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
	<p class="st-back"><a href="<?php echo esc_url( ars_ar_studio_url() ); ?>">← Všetky diela</a></p>
	<?php if ( isset( $_GET['ulozene'] ) ) : ?>
		<div class="st-notice">Uložené. Zmeny sú hneď naživo v galérii.</div>
	<?php endif; ?>
	<form class="st-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ars_ar_studio_save">
		<input type="hidden" name="post_ID" value="<?php echo esc_attr( $post->ID ); ?>">
		<div class="st-titlebar">
			<input type="text" name="post_title" class="st-title" value="<?php echo esc_attr( $post->post_title ); ?>" placeholder="Názov diela" required>
			<button type="submit" class="button button-primary button-large">Uložiť</button>
		</div>
		<section class="st-card">
			<?php ars_ar_render_metabox( $post ); ?>
		</section>
		<section class="st-card">
			<h2>Umiestnenie videa a odstránenie farby</h2>
			<?php ars_ar_render_editor( $post ); ?>
		</section>
		<div class="st-actions">
			<button type="submit" class="button button-primary button-large">Uložiť</button>
			<?php if ( $post->ID ) : ?>
				<a class="st-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $post->ID ), 'ars_ar_studio_delete_' . $post->ID ) ); ?>" onclick="return confirm('Presunúť dielo do koša?')">Zmazať dielo</a>
			<?php endif; ?>
		</div>
	</form>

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
				$live   = $w['active'] && $w['video'] && $img && get_post_status( $w['id'] ) === 'publish';
				$status = $live ? 'naživo' : ( ! $img ? 'chýba fotka' : ( ! $w['video'] ? 'chýba video' : 'vypnuté' ) );
				?>
				<a class="st-tile" href="<?php echo esc_url( ars_ar_studio_url( array( 'dielo' => $w['id'] ) ) ); ?>">
					<span class="st-thumb"><?php if ( $img ) : ?><img src="<?php echo esc_url( $img['url'] ); ?>" alt="" loading="lazy"><?php endif; ?></span>
					<span class="st-tile__body">
						<strong><?php echo esc_html( $w['title'] ? $w['title'] : 'Bez názvu' ); ?></strong>
						<span class="st-status<?php echo $live ? ' is-live' : ''; ?>"><?php echo esc_html( $status ); ?></span>
					</span>
				</a>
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
