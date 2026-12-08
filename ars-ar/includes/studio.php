<?php
/**
 * AR Štúdio: samostatná stránka na správu diel mimo wp-admin (tvojweb.sk/ar/studio/).
 * Prihlásenie je bežné prihlásenie WordPressu, smie každý, kto môže upravovať príspevky.
 * Ukladanie ide cez wp_insert_post / wp_update_post, takže sa použije rovnaké ukladanie
 * ako v administrácii (save_post), vrátane editora scény a značky AprilTag.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_studio_url( $args = array() ) {
	return add_query_arg( $args, home_url( '/' . trim( ars_ar_setting( 'slug' ), '/' ) . '/studio/' ) );
}

add_action( 'init', function () {
	$slug = trim( ars_ar_setting( 'slug' ), '/' );
	add_rewrite_rule( '^' . preg_quote( $slug, '/' ) . '/studio/?$', 'index.php?ars_ar_studio=1', 'top' );
	// Plugin sa aktualizuje cez GitHub bez aktivácie → pravidlá adries obnovíme po zmene verzie.
	if ( get_option( 'ars_ar_rewrite_ver' ) !== ARS_AR_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'ars_ar_rewrite_ver', ARS_AR_VERSION );
	}
}, 20 );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'ars_ar_studio';
	return $vars;
} );

add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'ars_ar_studio' ) ) {
		return;
	}
	nocache_headers();
	// Štúdio nikdy z cache (LiteSpeed a iné pluginy) – inak by štatistiky a názvy mohli byť staré.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	do_action( 'litespeed_control_set_nocache', 'ars-ar studio' );
	ars_ar_studio_handle_login();
	status_header( 200 );
	$can = is_user_logged_in() && current_user_can( 'edit_posts' );
	if ( $can ) {
		wp_enqueue_media();
		wp_enqueue_script( 'ars-ar-studio-editor', ARS_AR_URL . 'assets/studio-editor.js', array( 'media-editor' ), ARS_AR_VERSION, true );
	}
	$GLOBALS['ars_ar_in_studio'] = true;
	$page = isset( $_GET['stranka'] ) ? sanitize_key( wp_unslash( $_GET['stranka'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $can && in_array( $page, array( 'statistiky', 'nastavenia' ), true ) ) {
		wp_enqueue_style( 'ars-ar-admin', ARS_AR_URL . 'assets/admin.css', array(), ARS_AR_VERSION );
	}
	if ( $can && 'nastavenia' === $page && current_user_can( 'manage_options' ) ) {
		wp_enqueue_script( 'ars-ar-qrcode', ARS_AR_URL . 'assets/vendor/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'ars-ar-qr', ARS_AR_URL . 'assets/qr.js', array( 'ars-ar-qrcode' ), ARS_AR_VERSION, true );
	}
	wp_enqueue_style( 'ars-ar-studio', ARS_AR_URL . 'assets/studio.css', array( 'dashicons', 'buttons' ), ARS_AR_VERSION );
	include ARS_AR_DIR . 'templates/studio.php';
	exit;
} );

/** Uloženie diela zo štúdia (nové aj existujúce). */
add_action( 'admin_post_ars_ar_studio_save', function () {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	check_admin_referer( 'ars_ar_save_work', 'ars_ar_nonce' );
	$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
	$title   = sanitize_text_field( wp_unslash( $_POST['post_title'] ?? '' ) );
	if ( '' === $title ) {
		$title = 'Dielo bez názvu';
	}
	if ( $post_id ) {
		if ( get_post_type( $post_id ) !== ARS_AR_CPT || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( 'Nemáš oprávnenie.' );
		}
		$result = wp_update_post( array( 'ID' => $post_id, 'post_title' => $title, 'post_status' => 'publish' ), true );
	} else {
		$result = wp_insert_post( array( 'post_type' => ARS_AR_CPT, 'post_title' => $title, 'post_status' => 'publish' ), true );
	}
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ) );
	}
	// Správca môže dielo priradiť inému autorovi.
	$author = isset( $_POST['ars_author'] ) ? absint( $_POST['ars_author'] ) : 0;
	if ( $author && current_user_can( 'edit_others_posts' ) && user_can( $author, 'edit_posts' ) && (int) get_post_field( 'post_author', $result ) !== $author ) {
		wp_update_post( array( 'ID' => (int) $result, 'post_author' => $author ) );
	}
	wp_safe_redirect( ars_ar_studio_url( array( 'dielo' => (int) $result, 'ulozene' => 1 ) ) );
	exit;
} );

/** Presun diela do koša. */
add_action( 'admin_post_ars_ar_studio_delete', function () {
	$post_id = isset( $_GET['dielo'] ) ? absint( $_GET['dielo'] ) : 0;
	check_admin_referer( 'ars_ar_studio_delete_' . $post_id );
	if ( ! $post_id || get_post_type( $post_id ) !== ARS_AR_CPT || ! current_user_can( 'delete_post', $post_id ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	wp_trash_post( $post_id );
	wp_safe_redirect( ars_ar_studio_url( array_filter( array( 'zmazane' => 1, 'priecinok' => absint( $_GET['priecinok'] ?? 0 ) ) ) ) );
	exit;
} );

/** Diela pre zoznam v štúdiu (aj neaktívne a bez fotky). */
function ars_ar_studio_works() {
	$ids = get_posts( array(
		'post_type'      => ARS_AR_CPT,
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'posts_per_page' => -1,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'fields'         => 'ids',
	) );
	$ids = array_filter( $ids, function ( $id ) {
		return current_user_can( 'edit_post', $id );
	} );
	// Správca si môže prefiltrovať diela jedného autora (?autor=ID).
	$autor = absint( $_GET['autor'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $autor && current_user_can( 'edit_others_posts' ) ) {
		$ids = array_filter( $ids, function ( $id ) use ( $autor ) {
			return (int) get_post_field( 'post_author', $id ) === $autor;
		} );
	}
	return array_map( 'ars_ar_get_work', array_values( $ids ) );
}

/** Odkaz na štúdio v hornej lište WordPressu. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( current_user_can( 'edit_posts' ) ) {
		$bar->add_node( array( 'id' => 'ars-ar-studio', 'title' => 'AR štúdio', 'href' => ars_ar_studio_url() ) );
	}
}, 80 );


/**
 * Vlastné prihlásenie a zabudnuté heslo priamo na /ar/studio/ (bez wp-login.php).
 * Chyby sa ukážu v okne štúdia.
 */
function ars_ar_studio_handle_login() {
	$GLOBALS['ars_ar_login_error'] = '';
	$GLOBALS['ars_ar_login_info']  = '';
	if ( is_user_logged_in() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification
	$action = isset( $_POST['ars_ar_auth'] ) ? sanitize_key( wp_unslash( $_POST['ars_ar_auth'] ) ) : '';
	if ( 'login' === $action ) {
		$login = sanitize_user( wp_unslash( $_POST['log'] ?? '' ) );
		$pass  = (string) wp_unslash( $_POST['pwd'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $login || '' === $pass ) {
			$GLOBALS['ars_ar_login_error'] = 'Vyplň meno aj heslo.';
			return;
		}
		$user = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $pass,
				'remember'      => ! empty( $_POST['rememberme'] ),
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			$GLOBALS['ars_ar_login_error'] = 'Nesprávne meno alebo heslo.';
			return;
		}
		wp_safe_redirect( ars_ar_studio_url() );
		exit;
	}
	if ( 'lost' === $action ) {
		$login = sanitize_text_field( wp_unslash( $_POST['user_login'] ?? '' ) );
		if ( '' !== $login && function_exists( 'retrieve_password' ) ) {
			retrieve_password( $login );
		}
		// Rovnaká odpoveď vždy, aby sa nedalo zisťovať, ktoré účty existujú.
		$GLOBALS['ars_ar_login_info'] = 'Ak taký účet existuje, poslali sme naň e-mail s odkazom na nové heslo.';
	}
	// phpcs:enable
}

/** Používatelia, ktorým môže správca priradiť dielo (každý, kto smie upravovať diela). */
function ars_ar_studio_authors() {
	return get_users( array( 'capability' => 'edit_posts', 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) );
}
