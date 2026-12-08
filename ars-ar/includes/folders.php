<?php
/**
 * Priečinky diel v AR štúdiu (ako v Artivive Bridge). Dielo je najviac v jednom priečinku.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARS_AR_FOLDER', 'ars_ar_folder' );

add_action( 'init', function () {
	register_taxonomy( ARS_AR_FOLDER, ARS_AR_CPT, array(
		'labels'            => array( 'name' => 'Priečinky', 'singular_name' => 'Priečinok', 'add_new_item' => 'Pridať priečinok', 'menu_name' => 'Priečinky' ),
		'public'            => false,
		'show_ui'           => true,
		'show_in_menu'      => true,
		'show_admin_column' => true,
		'hierarchical'      => false,
		'rewrite'           => false,
		'capabilities'      => array( 'manage_terms' => 'edit_posts', 'edit_terms' => 'edit_posts', 'delete_terms' => 'edit_posts', 'assign_terms' => 'edit_posts' ),
	) );
} );

/** Všetky priečinky (aj prázdne), zoradené podľa názvu. */
function ars_ar_folders() {
	$terms = get_terms( array( 'taxonomy' => ARS_AR_FOLDER, 'hide_empty' => false, 'orderby' => 'name' ) );
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	return array_values( array_filter( $terms, function ( $t ) {
		return ars_ar_can_folder( $t->term_id );
	} ) );
}

/**
 * Môže používateľ vidieť a meniť priečinok? Každý vidí len svoje priečinky
 * (ktoré založil) alebo tie, v ktorých má svoje dielo.
 */
function ars_ar_can_folder( $term_id ) {
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return false;
	}
	$owner = (int) get_term_meta( $term_id, '_ars_owner', true );
	if ( $owner === $uid ) {
		return true;
	}
	// Staršie priečinky bez vlastníka patria správcovi webu.
	if ( ! $owner && current_user_can( 'manage_options' ) ) {
		return true;
	}
	$own = get_posts( array(
		'post_type'      => ARS_AR_CPT,
		'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
		'author'         => $uid,
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'tax_query'      => array( array( 'taxonomy' => ARS_AR_FOLDER, 'terms' => (int) $term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	return ! empty( $own );
}

/** ID priečinka diela (0 = bez priečinka). */
function ars_ar_work_folder( $post_id ) {
	$ids = wp_get_object_terms( $post_id, ARS_AR_FOLDER, array( 'fields' => 'ids' ) );
	return ( ! is_wp_error( $ids ) && $ids ) ? (int) $ids[0] : 0;
}

/** Zaradí dielo do priečinka (0 = vyradí). */
function ars_ar_set_work_folder( $post_id, $folder_id ) {
	$folder_id = absint( $folder_id );
	if ( $folder_id && ( ! term_exists( $folder_id, ARS_AR_FOLDER ) || ! ars_ar_can_folder( $folder_id ) ) ) {
		$folder_id = 0;
	}
	wp_set_object_terms( $post_id, $folder_id ? array( $folder_id ) : array(), ARS_AR_FOLDER );
}

function ars_ar_folder_guard() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	check_admin_referer( 'ars_ar_folders' );
}

add_action( 'admin_post_ars_ar_folder_add', function () {
	ars_ar_folder_guard();
	$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$args = array();
	if ( '' !== $name ) {
		$t = wp_insert_term( $name, ARS_AR_FOLDER );
		if ( is_wp_error( $t ) && 'term_exists' === $t->get_error_code() && ! ars_ar_can_folder( (int) $t->get_error_data() ) ) {
			// Rovnaký názov má priečinok iného autora – tento dostane meno autora v zátvorke.
			$t = wp_insert_term( $name . ' (' . wp_get_current_user()->display_name . ')', ARS_AR_FOLDER );
		}
		if ( is_wp_error( $t ) && 'term_exists' === $t->get_error_code() ) {
			$args['priecinok'] = (int) $t->get_error_data();
		} elseif ( ! is_wp_error( $t ) ) {
			$args['priecinok'] = (int) $t['term_id'];
			update_term_meta( (int) $t['term_id'], '_ars_owner', get_current_user_id() );
		}
	}
	wp_safe_redirect( ars_ar_studio_url( $args ) );
	exit;
} );

add_action( 'admin_post_ars_ar_folder_rename', function () {
	ars_ar_folder_guard();
	$id   = absint( $_POST['priecinok'] ?? 0 );
	$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	if ( $id && '' !== $name && ars_ar_can_folder( $id ) ) {
		wp_update_term( $id, ARS_AR_FOLDER, array( 'name' => $name, 'slug' => sanitize_title( $name ) ) );
	}
	wp_safe_redirect( ars_ar_studio_url( array( 'priecinok' => $id ) ) );
	exit;
} );

add_action( 'admin_post_ars_ar_folder_delete', function () {
	ars_ar_folder_guard();
	$id = absint( $_POST['priecinok'] ?? 0 );
	if ( $id && ars_ar_can_folder( $id ) ) {
		wp_delete_term( $id, ARS_AR_FOLDER ); // Diela ostanú, len bez priečinka.
	}
	wp_safe_redirect( ars_ar_studio_url() );
	exit;
} );

/** Presun diela do priečinka (ťahaním dlaždice). */
add_action( 'admin_post_ars_ar_folder_move', function () {
	ars_ar_folder_guard();
	$post_id = absint( $_POST['dielo'] ?? 0 );
	$folder  = absint( $_POST['priecinok'] ?? 0 );
	if ( $post_id && get_post_type( $post_id ) === ARS_AR_CPT && current_user_can( 'edit_post', $post_id ) ) {
		ars_ar_set_work_folder( $post_id, $folder );
	}
	$back = absint( $_POST['spat'] ?? 0 );
	wp_safe_redirect( ars_ar_studio_url( $back ? array( 'priecinok' => $back ) : array() ) );
	exit;
} );

/** Uloženie priečinka z editora diela. */
add_action( 'save_post_' . ARS_AR_CPT, function ( $post_id ) {
	if ( ! isset( $_POST['ars_folder'], $_POST['ars_ar_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ars_ar_nonce'] ) ), 'ars_ar_save_work' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	ars_ar_set_work_folder( $post_id, absint( $_POST['ars_folder'] ) );
}, 25 );
