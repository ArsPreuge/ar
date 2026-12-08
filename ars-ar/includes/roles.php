<?php
/**
 * Rola „AR autor“: používateľ sa dostane iba do AR štúdia (/ar/studio/).
 * Môže pridávať a upravovať vlastné diela a nahrávať médiá, do wp-admina ho to nepustí.
 */

defined( 'ABSPATH' ) || exit;

const ARS_AR_ROLE = 'ars_ar_author';

/** Rola sa vytvorí pri prvom načítaní (plugin sa aktualizuje cez Git, aktivačný hook by nebežal). */
add_action( 'init', function () {
	if ( get_role( ARS_AR_ROLE ) ) {
		return;
	}
	add_role( ARS_AR_ROLE, 'AR autor (len AR štúdio)', array(
		'read'                   => true,
		'upload_files'           => true,
		'edit_posts'             => true,
		'publish_posts'          => true,
		'edit_published_posts'   => true,
		'delete_posts'           => true,
		'delete_published_posts' => true,
	) );
} );

/** Má používateľ len rolu AR autor (a nič vyššie)? */
function ars_ar_is_studio_only( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return in_array( ARS_AR_ROLE, (array) $user->roles, true ) && ! user_can( $user, 'edit_others_posts' );
}

/** Do wp-admina nie – okrem technických adries, ktoré štúdio potrebuje (nahrávanie médií, ukladanie, AJAX). */
add_action( 'admin_init', function () {
	if ( ! ars_ar_is_studio_only() || wp_doing_ajax() ) {
		return;
	}
	$script = basename( $_SERVER['SCRIPT_NAME'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( in_array( $script, array( 'admin-post.php', 'async-upload.php', 'media-upload.php' ), true ) ) {
		return;
	}
	wp_safe_redirect( ars_ar_studio_url() );
	exit;
} );

/** Po prihlásení rovno do štúdia. */
add_filter( 'login_redirect', function ( $to, $requested, $user ) {
	return ( $user instanceof WP_User && ars_ar_is_studio_only( $user ) ) ? ars_ar_studio_url() : $to;
}, 10, 3 );

/** Bez hornej lišty WordPressu. */
add_filter( 'show_admin_bar', function ( $show ) {
	return ars_ar_is_studio_only() ? false : $show;
} );

/** V knižnici médií vidí len svoje súbory. */
add_filter( 'ajax_query_attachments_args', function ( $args ) {
	if ( ars_ar_is_studio_only() ) {
		$args['author'] = get_current_user_id();
	}
	return $args;
} );
