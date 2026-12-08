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
<title>AR štúdio</title>
<?php wp_print_styles(); // len to, čo zaradil plugin a wp_enqueue_media (téma sa tu nenačítava) ?>
<style>:root{--accent:<?php echo esc_html( $s['accent'] ); ?>}</style>
</head>
<body class="ars-studio wp-core-ui<?php echo $editing ? ' is-editor' : ''; ?><?php echo is_user_logged_in() ? '' : ' is-login'; ?>">
<?php if ( ! $editing && is_user_logged_in() ) : ?>
<header class="st-top">
	<a class="st-brand" href="<?php echo esc_url( ars_ar_studio_url() ); ?>"><span class="st-logo" role="img" aria-label="Ars Preuge" style="background-image:url('<?php echo esc_url( ARS_AR_URL . 'assets/logo.png' ); ?>')"></span>AR <small>štúdio</small></a>
	<?php if ( is_user_logged_in() ) : ?>
		<nav class="st-nav">
			<a href="<?php echo esc_url( ars_ar_studio_url() ); ?>" class="<?php echo '' === $page ? 'is-active' : ''; ?>">Diela</a>
			<a href="<?php echo esc_url( ars_ar_studio_url( array( 'stranka' => 'statistiky' ) ) ); ?>" class="<?php echo 'statistiky' === $page ? 'is-active' : ''; ?>">Štatistiky</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a href="<?php echo esc_url( ars_ar_studio_url( array( 'stranka' => 'nastavenia' ) ) ); ?>" class="<?php echo 'nastavenia' === $page ? 'is-active' : ''; ?>">Nastavenia</a>
			<?php endif; ?>
			<span class="st-sep"></span>
			<a href="<?php echo esc_url( wp_logout_url( ars_ar_studio_url() ) ); ?>">Odhlásiť</a>
		</nav>
	<?php endif; ?>
</header>
<?php endif; ?>

<main class="<?php echo $editing ? 'st-editor' : 'st-main'; ?>">
<?php if ( ! is_user_logged_in() ) : ?>
	<?php
	// phpcs:disable WordPress.Security.NonceVerification
	$ars_lost  = isset( $_GET['heslo'] );
	$ars_err   = $GLOBALS['ars_ar_login_error'] ?? '';
	$ars_info  = $GLOBALS['ars_ar_login_info'] ?? '';
	$ars_login = isset( $_POST['log'] ) ? sanitize_user( wp_unslash( $_POST['log'] ) ) : '';
	// phpcs:enable
	?>
	<div class="st-login">
		<span class="st-login__logo" role="img" aria-label="Ars Preuge" style="background-image:url('<?php echo esc_url( ARS_AR_URL . 'assets/logo.png' ); ?>')"></span>
		<h1>AR štúdio</h1>
		<?php if ( $ars_lost ) : ?>
			<p class="st-login__sub">Zadaj meno alebo e-mail a pošleme ti odkaz na nové heslo.</p>
			<?php if ( $ars_info ) : ?><div class="st-login__msg is-ok"><?php echo esc_html( $ars_info ); ?></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( add_query_arg( 'heslo', '1', ars_ar_studio_url() ) ); ?>">
				<input type="hidden" name="ars_ar_auth" value="lost">
				<label for="ars-u">Meno alebo e-mail</label>
				<input id="ars-u" type="text" name="user_login" autocomplete="username" required autofocus>
				<button type="submit">Poslať odkaz</button>
			</form>
			<p class="st-login__alt"><a href="<?php echo esc_url( ars_ar_studio_url() ); ?>">Späť na prihlásenie</a></p>
		<?php else : ?>
			<p class="st-login__sub">Prihlás sa do správy AR diel.</p>
			<?php if ( $ars_err ) : ?><div class="st-login__msg is-err"><?php echo esc_html( $ars_err ); ?></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( ars_ar_studio_url() ); ?>">
				<input type="hidden" name="ars_ar_auth" value="login">
				<label for="ars-u">Meno alebo e-mail</label>
				<input id="ars-u" type="text" name="log" value="<?php echo esc_attr( $ars_login ); ?>" autocomplete="username" required <?php echo $ars_login ? '' : 'autofocus'; ?>>
				<label for="ars-p">Heslo</label>
				<input id="ars-p" type="password" name="pwd" autocomplete="current-password" required <?php echo $ars_login ? 'autofocus' : ''; ?>>
				<label class="st-login__rem"><input type="checkbox" name="rememberme" value="1"> Zapamätať si ma</label>
				<button type="submit">Prihlásiť sa</button>
			</form>
			<p class="st-login__alt"><a href="<?php echo esc_url( add_query_arg( 'heslo', '1', ars_ar_studio_url() ) ); ?>">Zabudnuté heslo?</a></p>
		<?php endif; ?>
	</div>

<?php elseif ( ! $can ) : ?>
	<div class="st-login"><h1>Nemáš prístup</h1><p>Tvoj účet nemôže upravovať diela. Požiadaj správcu webu o rolu AR autor.</p><p class="st-login__alt"><a href="<?php echo esc_url( wp_logout_url( ars_ar_studio_url() ) ); ?>">Odhlásiť</a></p></div>

<?php elseif ( $editing ) : ?>
	<?php // phpcs:disable WordPress.Security.NonceVerification ?>
	<?php if ( isset( $_GET['ulozene'] ) ) : ?>
		<div class="st-toast" data-toast>Publikované. Zmeny sú hneď naživo v galérii.</div>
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
	<?php
	$ars_folders = ars_ar_folders();
	$ars_autor   = current_user_can( 'edit_others_posts' ) ? absint( $_GET['autor'] ?? 0 ) : 0;
	$ars_authors = current_user_can( 'edit_others_posts' ) ? ars_ar_studio_authors() : array();
	$ars_fid     = absint( $_GET['priecinok'] ?? 0 );
	$ars_cur     = $ars_fid ? get_term( $ars_fid, ARS_AR_FOLDER ) : null;
	if ( ! $ars_cur || is_wp_error( $ars_cur ) ) {
		$ars_fid = 0;
		$ars_cur = null;
	}
	$ars_counts = array();
	$ars_shown  = array();
	foreach ( $works as $w ) {
		$f                = ars_ar_work_folder( $w['id'] );
		$ars_counts[ $f ] = ( $ars_counts[ $f ] ?? 0 ) + 1;
		if ( $f === $ars_fid ) {
			$ars_shown[] = $w;
		}
	}
	$ars_folder_svg = '<svg class="st-ic" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>';
	$ars_plus_svg   = '<svg class="st-ic" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
	?>
	<form id="st-ff" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
		<?php wp_nonce_field( 'ars_ar_folders' ); ?>
		<input type="hidden" name="action"><input type="hidden" name="name"><input type="hidden" name="priecinok"><input type="hidden" name="dielo"><input type="hidden" name="spat" value="<?php echo (int) $ars_fid; ?>">
	</form>

	<?php if ( ! $ars_cur ) : ?>
		<div class="st-head"><h2 class="st-sub">Priečinky</h2></div>
		<div class="st-grid st-grid--folders">
			<?php foreach ( $ars_folders as $f ) : ?>
				<a class="st-folder" href="<?php echo esc_url( ars_ar_studio_url( array_filter( array( 'priecinok' => $f->term_id, 'autor' => $ars_autor ) ) ) ); ?>" data-drop="<?php echo (int) $f->term_id; ?>">
					<?php echo $ars_folder_svg; // phpcs:ignore ?>
					<span class="st-folder__name"><?php echo esc_html( $f->name ); ?></span>
					<span class="st-folder__n"><?php echo (int) ( $ars_counts[ $f->term_id ] ?? 0 ); ?></span>
				</a>
			<?php endforeach; ?>
			<button type="button" class="st-add st-add--row" data-folder-add><?php echo $ars_plus_svg; // phpcs:ignore ?> Pridať priečinok</button>
		</div>
		<div class="st-head"><h1 class="st-sub">Diela <span><?php echo count( $ars_shown ); ?></span></h1>
			<?php if ( count( $ars_authors ) > 1 ) : ?>
				<select class="st-authorfilter" onchange="location.href=this.value" aria-label="Autor">
					<option value="<?php echo esc_url( ars_ar_studio_url() ); ?>">Všetci autori</option>
					<?php foreach ( $ars_authors as $ars_u ) : ?>
						<option value="<?php echo esc_url( ars_ar_studio_url( array( 'autor' => $ars_u->ID ) ) ); ?>" <?php selected( $ars_autor, (int) $ars_u->ID ); ?>><?php echo esc_html( $ars_u->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="st-head">
			<h1 class="st-crumbs"><a href="<?php echo esc_url( ars_ar_studio_url( array_filter( array( 'autor' => $ars_autor ) ) ) ); ?>" data-drop="0">Diela</a> <span class="st-crumbs__sep">›</span> <span class="st-crumbs__cur"><?php echo esc_html( $ars_cur->name ); ?></span> <span><?php echo count( $ars_shown ); ?></span></h1>
			<div class="st-head__actions">
				<button type="button" class="st-link" data-folder-rename="<?php echo (int) $ars_fid; ?>" data-name="<?php echo esc_attr( $ars_cur->name ); ?>">Premenovať</button>
				<button type="button" class="st-link st-link--danger" data-folder-delete="<?php echo (int) $ars_fid; ?>">Zmazať priečinok</button>
			</div>
		</div>
	<?php endif; ?>

	<div class="st-grid">
		<?php foreach ( $ars_shown as $w ) : ?>
			<?php
			$img       = $w['target_id'] ? ars_ar_target_image( $w['target_id'] ) : null;
			$nl        = count( ars_ar_viewer_layers( $w['id'] ) );
			$live      = $w['active'] && $nl && $img && get_post_status( $w['id'] ) === 'publish';
			$status    = $live ? 'naživo' : ( ! $img ? 'chýba fotka' : ( ! $nl ? 'bez vrstiev' : 'vypnuté' ) );
			$ars_edit  = ars_ar_studio_url( array( 'dielo' => $w['id'] ) );
			$ars_views = function_exists( 'ars_ar_work_found_count' ) ? ars_ar_work_found_count( $w['id'], 30 ) : 0;
			// Náhľad ako pozadie: pluginy na lazy-load (napr. LiteSpeed) prepisujú <img> a bez ich skriptov ostane prázdny.
			$ars_thumb = $w['target_id'] ? wp_get_attachment_image_url( $w['target_id'], 'medium_large' ) : '';
			$ars_thumb = $ars_thumb ? $ars_thumb : ( $img ? $img['url'] : '' );
			?>
			<div class="st-tile" draggable="true" data-work="<?php echo (int) $w['id']; ?>">
				<a class="st-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_studio_delete&dielo=' . $w['id'] . ( $ars_fid ? '&priecinok=' . $ars_fid : '' ) ), 'ars_ar_studio_delete_' . $w['id'] ) ); ?>" title="Zmazať dielo" aria-label="Zmazať dielo" onclick="return confirm('Presunúť dielo „<?php echo esc_js( $w['title'] ); ?>“ do koša?')"><svg class="st-ic" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6m3 0V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/></svg></a>
				<a class="st-thumb" draggable="false" href="<?php echo esc_url( $ars_edit ); ?>"<?php if ( $ars_thumb ) : ?> style="background-image:url('<?php echo esc_url( $ars_thumb ); ?>')"<?php endif; ?>></a>
				<div class="st-tile__body">
					<div class="st-tile__text">
						<a draggable="false" href="<?php echo esc_url( $ars_edit ); ?>"><strong><span class="st-live<?php echo $live ? ' is-live' : ''; ?>" title="<?php echo esc_attr( $status ); ?>"></span><?php echo esc_html( $w['title'] ? $w['title'] : 'Bez názvu' ); ?></strong></a>
						<small class="st-date" title="Naposledy upravené"><?php echo esc_html( get_the_modified_date( 'j. n. Y · H:i', $w['id'] ) ); ?></small>
					</div>
					<span class="st-views" title="Zobrazenia za posledných 30 dní"><svg class="st-ic" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><?php echo esc_html( number_format_i18n( $ars_views ) ); ?></span>
				</div>
			</div>
		<?php endforeach; ?>
		<a class="st-add" href="<?php echo esc_url( ars_ar_studio_url( array_filter( array( 'dielo' => 'nove', 'priecinok' => $ars_fid ) ) ) ); ?>"><?php echo $ars_plus_svg; // phpcs:ignore ?><span>Pridať dielo</span></a>
	</div>
	<script>
	(function () {
		var f = document.getElementById('st-ff');
		function send(action, data) {
			f.action.value = action;
			Object.keys(data).forEach(function (k) { f.elements[k].value = data[k]; });
			f.submit();
		}
		document.addEventListener('click', function (e) {
			var b = e.target.closest('[data-folder-add],[data-folder-rename],[data-folder-delete]');
			if (!b) return;
			if (b.hasAttribute('data-folder-add')) {
				var n = prompt('Názov priečinka');
				if (n && n.trim()) send('ars_ar_folder_add', { name: n.trim() });
			} else if (b.hasAttribute('data-folder-rename')) {
				var r = prompt('Nový názov priečinka', b.dataset.name);
				if (r && r.trim()) send('ars_ar_folder_rename', { name: r.trim(), priecinok: b.dataset.folderRename });
			} else if (confirm('Zmazať priečinok? Diela v ňom ostanú, len budú bez priečinka.')) {
				send('ars_ar_folder_delete', { priecinok: b.dataset.folderDelete });
			}
		});
		var dragged = null;
		document.addEventListener('dragstart', function (e) {
			var t = e.target.closest && e.target.closest('[data-work]');
			if (!t) return;
			dragged = t.dataset.work;
			e.dataTransfer.setData('text/plain', dragged);
			e.dataTransfer.effectAllowed = 'move';
			document.body.classList.add('is-dragging');
		});
		document.addEventListener('dragend', function () { document.body.classList.remove('is-dragging'); dragged = null; });
		document.querySelectorAll('[data-drop]').forEach(function (z) {
			z.addEventListener('dragover', function (e) { if (dragged) { e.preventDefault(); z.classList.add('is-over'); } });
			z.addEventListener('dragleave', function () { z.classList.remove('is-over'); });
			z.addEventListener('drop', function (e) {
				e.preventDefault();
				z.classList.remove('is-over');
				if (dragged) send('ars_ar_folder_move', { dielo: dragged, priecinok: z.dataset.drop });
			});
		});
	})();
	</script>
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
