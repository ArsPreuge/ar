<?php
/**
 * Štatistiky. Neukladá IP adresy ani cookies – len náhodný identifikátor návštevy,
 * ktorý žije v prehliadači do zatvorenia karty, a typ zariadenia.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ars_ar_table() {
	global $wpdb;
	return $wpdb->prefix . 'ars_ar_events';
}

function ars_ar_install_db() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = ars_ar_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created_at datetime NOT NULL,
		session char(16) NOT NULL,
		event varchar(12) NOT NULL,
		work_id bigint(20) unsigned NOT NULL DEFAULT 0,
		seconds smallint(5) unsigned NOT NULL DEFAULT 0,
		completed tinyint(1) unsigned NOT NULL DEFAULT 0,
		device varchar(10) NOT NULL DEFAULT '',
		os varchar(10) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY created_at (created_at),
		KEY work_event (work_id, event),
		KEY session (session)
	) {$charset};" );
	update_option( 'ars_ar_db_version', ARS_AR_DB_VERSION );
}

function ars_ar_parse_ua( $ua ) {
	$ua     = strtolower( (string) $ua );
	$os     = 'iné';
	$device = 'počítač';
	if ( preg_match( '/iphone|ipad|ipod/', $ua ) || ( strpos( $ua, 'macintosh' ) !== false && strpos( $ua, 'mobile' ) !== false ) ) {
		$os = 'iOS';
	} elseif ( strpos( $ua, 'android' ) !== false ) {
		$os = 'Android';
	} elseif ( strpos( $ua, 'windows' ) !== false ) {
		$os = 'Windows';
	} elseif ( strpos( $ua, 'mac os' ) !== false ) {
		$os = 'macOS';
	}
	if ( preg_match( '/ipad|tablet/', $ua ) || ( 'Android' === $os && strpos( $ua, 'mobile' ) === false ) ) {
		$device = 'tablet';
	} elseif ( preg_match( '/mobile|iphone|ipod|android/', $ua ) ) {
		$device = 'mobil';
	}
	return array( $device, $os );
}

/* ---------- Zber udalostí ---------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'ars-ar/v1', '/e', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'ars_ar_rest_event',
	) );
} );

function ars_ar_rest_event( WP_REST_Request $req ) {
	global $wpdb;
	$body = json_decode( $req->get_body(), true );
	if ( ! is_array( $body ) ) {
		return new WP_REST_Response( null, 400 );
	}
	$events = isset( $body['events'] ) && is_array( $body['events'] ) ? array_slice( $body['events'], 0, 20 ) : array( $body );
	$sess   = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $body['s'] ?? '' ) ) );
	if ( strlen( $sess ) !== 16 ) {
		return new WP_REST_Response( null, 400 );
	}
	list( $device, $os ) = ars_ar_parse_ua( $req->get_header( 'user_agent' ) );
	// Platné sú všetky publikované diela (nielen tie skompilované pre MindAR – 8th Wall a ostatné enginy kompiláciu nepotrebujú).
	$valid_works = array_map( 'intval', get_posts( array( 'post_type' => ARS_AR_CPT, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );

	foreach ( $events as $e ) {
		$type = (string) ( $e['e'] ?? '' );
		if ( ! in_array( $type, array( 'visit', 'start', 'found', 'view' ), true ) ) {
			continue;
		}
		$work = (int) ( $e['w'] ?? 0 );
		if ( in_array( $type, array( 'found', 'view' ), true ) && ! in_array( $work, $valid_works, true ) ) {
			continue;
		}
		$wpdb->insert( ars_ar_table(), array(
			'created_at' => current_time( 'mysql', true ),
			'session'    => $sess,
			'event'      => $type,
			'work_id'    => $work,
			'seconds'    => min( 3600, max( 0, (int) round( (float) ( $e['sec'] ?? 0 ) ) ) ),
			'completed'  => empty( $e['done'] ) ? 0 : 1,
			'device'     => $device,
			'os'         => $os,
		) );
	}
	return new WP_REST_Response( null, 204 );
}

/* ---------- Dotazy ---------- */

function ars_ar_since_sql( $days ) {
	return $days > 0 ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : '1970-01-01 00:00:00';
}

function ars_ar_work_found_count( $work_id, $days ) {
	global $wpdb;
	$t = ars_ar_table();
	return (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM {$t} WHERE event = 'found' AND work_id = %d AND created_at >= %s",
		$work_id, ars_ar_since_sql( $days )
	) );
}

/**
 * Autor, ktorého diel sa štatistiky týkajú (0 = všetky).
 * Kto nesmie upravovať cudzie diela (AR autor, Autor), vidí vždy len svoje.
 * Správca si môže vybrať autora cez ?autor=ID.
 */
function ars_ar_stats_author() {
	if ( ! current_user_can( 'edit_others_posts' ) ) {
		return get_current_user_id();
	}
	return absint( $_GET['autor'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
}

function ars_ar_stats( $days, $author = null ) {
	global $wpdb;
	$t      = ars_ar_table();
	$since  = ars_ar_since_sql( $days );
	$author = null === $author ? ars_ar_stats_author() : (int) $author;

	$own_ids = null;
	$scope   = '';
	if ( $author ) {
		$own_ids = array_map( 'intval', get_posts( array( 'post_type' => ARS_AR_CPT, 'author' => $author, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => -1, 'fields' => 'ids' ) ) );
		$scope   = ' AND work_id IN (' . ( $own_ids ? implode( ',', $own_ids ) : '0' ) . ')';
	}

	if ( $author ) {
		// Návštevy galérie nepatria žiadnemu dielu – autor vidí len divákov svojich diel.
		$totals = $wpdb->get_row( $wpdb->prepare(
			"SELECT 0 AS visits, 0 AS starts,
				COUNT(DISTINCT CASE WHEN event = 'found' THEN session END) AS viewers,
				SUM(event = 'found') AS found,
				SUM(CASE WHEN event = 'view' THEN seconds ELSE 0 END) AS seconds,
				SUM(event = 'view' AND completed = 1) AS completed
			FROM {$t} WHERE created_at >= %s{$scope}", $since
		), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		$totals = $wpdb->get_row( $wpdb->prepare(
			"SELECT
				COUNT(DISTINCT CASE WHEN event = 'visit' THEN session END) AS visits,
				COUNT(DISTINCT CASE WHEN event = 'start' THEN session END) AS starts,
				COUNT(DISTINCT CASE WHEN event = 'found' THEN session END) AS viewers,
				SUM(event = 'found') AS found,
				SUM(CASE WHEN event = 'view' THEN seconds ELSE 0 END) AS seconds,
				SUM(event = 'view' AND completed = 1) AS completed
			FROM {$t} WHERE created_at >= %s", $since
		), ARRAY_A );
	}

	$works = $wpdb->get_results( $wpdb->prepare(
		"SELECT work_id,
			SUM(event = 'found') AS found,
			COUNT(DISTINCT CASE WHEN event = 'found' THEN session END) AS viewers,
			SUM(CASE WHEN event = 'view' THEN seconds ELSE 0 END) AS seconds,
			SUM(event = 'view') AS views,
			SUM(event = 'view' AND completed = 1) AS completed
		FROM {$t} WHERE created_at >= %s AND work_id > 0{$scope}
		GROUP BY work_id ORDER BY found DESC", $since
	), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// Len existujúce diela – zmazané (aj v koši) sa v štatistikách diel nezobrazujú.
	$works = array_values( array_filter( (array) $works, function ( $r ) {
		return ARS_AR_CPT === get_post_type( (int) $r['work_id'] ) && 'trash' !== get_post_status( (int) $r['work_id'] ) && current_user_can( 'edit_post', (int) $r['work_id'] );
	} ) );
	// Doplniť aj diela bez rozpoznaní v tomto období (s nulami), aby bol zoznam úplný.
	$seen = array_map( 'intval', wp_list_pluck( $works, 'work_id' ) );
	$all  = get_posts( array_filter( array( 'post_type' => ARS_AR_CPT, 'author' => $author, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) ) );
	foreach ( $all as $id ) {
		if ( ! in_array( (int) $id, $seen, true ) && current_user_can( 'edit_post', (int) $id ) ) {
			$works[] = array( 'work_id' => $id, 'found' => 0, 'viewers' => 0, 'seconds' => 0, 'views' => 0, 'completed' => 0 );
		}
	}

	$tz_offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	if ( $author ) {
		$daily = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d,
				COUNT(DISTINCT CASE WHEN event = 'found' THEN session END) AS visits,
				SUM(event = 'found') AS found
			FROM {$t} WHERE created_at >= %s{$scope} GROUP BY d ORDER BY d", $tz_offset, $since
		), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$devices = $wpdb->get_results( $wpdb->prepare(
			"SELECT os, COUNT(DISTINCT session) AS n FROM {$t}
			WHERE created_at >= %s AND event = 'found'{$scope} GROUP BY os ORDER BY n DESC", $since
		), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	} else {
		$daily = $wpdb->get_results( $wpdb->prepare(
			"SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d,
				COUNT(DISTINCT CASE WHEN event = 'visit' THEN session END) AS visits,
				SUM(event = 'found') AS found
			FROM {$t} WHERE created_at >= %s GROUP BY d ORDER BY d", $tz_offset, $since
		), ARRAY_A );
		$devices = $wpdb->get_results( $wpdb->prepare(
			"SELECT os, COUNT(DISTINCT session) AS n FROM {$t}
			WHERE created_at >= %s AND event = 'visit' GROUP BY os ORDER BY n DESC", $since
		), ARRAY_A );
	}

	$hours = $wpdb->get_results( $wpdb->prepare(
		"SELECT HOUR(DATE_ADD(created_at, INTERVAL %d SECOND)) AS h, COUNT(*) AS n
		FROM {$t} WHERE created_at >= %s AND event = 'found'{$scope} GROUP BY h", $tz_offset, $since
	), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	return compact( 'totals', 'works', 'daily', 'hours', 'devices', 'author' );
}

/* ---------- Export a vymazanie ---------- */

add_action( 'admin_post_ars_ar_export', function () {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	check_admin_referer( 'ars_ar_export' );
	$days = absint( $_GET['days'] ?? 30 );
	$s    = ars_ar_stats( $days );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=ar-statistiky-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, array( 'Dielo', 'Rozpoznania', 'Unikátni diváci', 'Prehratia', 'Dopozerané', 'Čas sledovania (s)', 'Priemer na prehratie (s)' ), ';' );
	foreach ( $s['works'] as $r ) {
		fputcsv( $out, array(
			get_the_title( $r['work_id'] ) ?: ( '#' . $r['work_id'] ),
			$r['found'], $r['viewers'], $r['views'], $r['completed'], $r['seconds'],
			$r['views'] ? round( $r['seconds'] / $r['views'], 1 ) : 0,
		), ';' );
	}
	fclose( $out );
	exit;
} );

add_action( 'admin_post_ars_ar_reset', function () {
	global $wpdb;
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Nemáš oprávnenie.' );
	}
	check_admin_referer( 'ars_ar_reset' );
	$wpdb->query( 'TRUNCATE TABLE ' . ars_ar_table() );
	wp_safe_redirect( ars_ar_back_url( 'ars-ar-stats', array( 'reset' => 1 ) ) );
	exit;
} );

/* ---------- Stránka štatistík ---------- */

function ars_ar_render_stats_page() {
	$ranges = array( 7 => '7 dní', 30 => '30 dní', 90 => '90 dní', 365 => 'rok', 0 => 'celé obdobie' );
	$days   = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
	if ( ! isset( $ranges[ $days ] ) ) {
		$days = 30;
	}
	$s    = ars_ar_stats( $days );
	$t    = array_map( 'intval', (array) $s['totals'] );
	$aut  = current_user_can( 'edit_others_posts' ) ? absint( $_GET['autor'] ?? 0 ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$base = ars_ar_manage_url( 'ars-ar-stats' );
	$st   = empty( $GLOBALS['ars_ar_in_studio'] ) ? '' : '&studio=1';

	$conv = $t['visits'] ? round( $t['viewers'] / $t['visits'] * 100 ) : 0;
	?>
	<div class="wrap ars-ar-wrap">
		<?php if ( empty( $GLOBALS['ars_ar_in_studio'] ) ) : ?><h1>Štatistiky</h1><?php else : ?><div class="st-head"><h1>Štatistiky</h1></div><?php endif; ?>
		<?php if ( ! empty( $_GET['reset'] ) ) : ?>
			<div class="notice notice-success"><p>Štatistiky boli vymazané.</p></div>
		<?php endif; ?>

		<nav class="ars-ar-range">
			<?php foreach ( $ranges as $d => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( array_filter( array( 'days' => $d, 'autor' => $aut ), 'strlen' ), $base ) ); ?>" class="<?php echo $d === $days ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
			<?php if ( current_user_can( 'edit_others_posts' ) && function_exists( 'ars_ar_studio_authors' ) && count( ars_ar_studio_authors() ) > 1 ) : ?>
			<select class="st-authorfilter" onchange="location.href=this.value" aria-label="Autor">
				<option value="<?php echo esc_url( add_query_arg( 'days', $days, $base ) ); ?>">Všetci autori</option>
				<?php foreach ( ars_ar_studio_authors() as $ars_u ) : ?>
					<option value="<?php echo esc_url( add_query_arg( array( 'days' => $days, 'autor' => $ars_u->ID ), $base ) ); ?>" <?php selected( $aut, (int) $ars_u->ID ); ?>><?php echo esc_html( $ars_u->display_name ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>

		<div class="ars-ar-kpis">
			<?php if ( ! $s['author'] ) : ?>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['visits'] ) ); ?></strong><span>návštev stránky</span></div>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['starts'] ) ); ?></strong><span>spustilo kameru</span></div>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['viewers'] ) ); ?></strong><span>videlo aspoň jedno dielo <em><?php echo esc_html( $conv ); ?> % návštev</em></span></div>
			<?php else : ?>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['viewers'] ) ); ?></strong><span>divákov diel</span></div>
			<?php endif; ?>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['found'] ) ); ?></strong><span>rozpoznaní diel</span></div>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( ars_ar_format_duration( $t['seconds'] ) ); ?></strong><span>celkový čas sledovania</span></div>
			<div class="ars-ar-kpi"><strong><?php echo esc_html( number_format_i18n( $t['completed'] ) ); ?></strong><span>dopozeraných videí</span></div>
		</div>

		<div class="ars-ar-panels">
			<section class="ars-ar-card ars-ar-card--wide">
				<h2>Po dňoch</h2>
				<?php ars_ar_render_daily_chart( $s['daily'], $days, (bool) $s['author'] ); ?>
			</section>

			<section class="ars-ar-card ars-ar-card--wide">
				<h2>Diela</h2>
				<?php if ( ! $s['works'] ) : ?>
					<p class="ars-ar-empty">Zatiaľ žiadne rozpoznania v tomto období.</p>
				<?php else :
					$max = max( 1, max( array_map( 'intval', wp_list_pluck( $s['works'], 'found' ) ) ) ); ?>
					<table class="widefat striped ars-ar-table">
						<thead><tr><th>Dielo</th><th>Rozpoznania</th><th>Unikátni diváci</th><th>Dopozerané</th><th>Priemerne sledované</th><th>Spolu</th></tr></thead>
						<tbody>
						<?php foreach ( $s['works'] as $r ) :
							$thumb = wp_get_attachment_image_src( (int) get_post_meta( $r['work_id'], '_ars_target_id', true ), 'thumbnail' );
							$title = get_the_title( $r['work_id'] ) ?: ( 'Zmazané dielo #' . $r['work_id'] );
							$rate  = $r['views'] ? round( $r['completed'] / $r['views'] * 100 ) : 0; ?>
							<tr>
								<td class="ars-ar-table__work">
									<?php if ( $thumb ) : ?><i class="ars-ar-thumb" style="background-image:url('<?php echo esc_url( $thumb[0] ); ?>')"></i><?php endif; ?>
									<span><?php echo esc_html( $title ); ?>
									<i class="ars-ar-bar" style="--w:<?php echo esc_attr( round( $r['found'] / $max * 100 ) ); ?>%"></i></span>
								</td>
								<td><?php echo esc_html( number_format_i18n( $r['found'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $r['viewers'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $r['completed'] ) ); ?> <small>(<?php echo esc_html( $rate ); ?> %)</small></td>
								<td><?php echo esc_html( ars_ar_format_duration( $r['views'] ? $r['seconds'] / $r['views'] : 0 ) ); ?></td>
								<td><?php echo esc_html( ars_ar_format_duration( $r['seconds'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</section>

			<section class="ars-ar-card">
				<h2>Kedy ľudia pozerajú</h2>
				<?php ars_ar_render_hours_chart( $s['hours'] ); ?>
			</section>

			<section class="ars-ar-card">
				<h2>Zariadenia</h2>
				<?php if ( ! $s['devices'] ) : ?>
					<p class="ars-ar-empty">Zatiaľ bez údajov.</p>
				<?php else :
					$sum = max( 1, array_sum( array_map( 'intval', wp_list_pluck( $s['devices'], 'n' ) ) ) ); ?>
					<ul class="ars-ar-devices">
						<?php foreach ( $s['devices'] as $d ) : $p = round( $d['n'] / $sum * 100 ); ?>
							<li><span><?php echo esc_html( $d['os'] ); ?></span><i class="ars-ar-bar" style="--w:<?php echo esc_attr( $p ); ?>%"></i><b><?php echo esc_html( $p ); ?> %</b></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		</div>

		<p class="ars-ar-actions">
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_export&days=' . $days . ( $aut ? '&autor=' . $aut : '' ) ), 'ars_ar_export' ) ); ?>">Stiahnuť CSV</a>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<a class="button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ars_ar_reset' . $st ), 'ars_ar_reset' ) ); ?>" onclick="return confirm('Naozaj vymazať všetky štatistiky? Nedá sa to vrátiť.');">Vymazať štatistiky</a>
			<?php endif; ?>
		</p>
		<p class="description">Štatistiky neukladajú IP adresy ani cookies. Návšteva sa počíta podľa náhodného identifikátora, ktorý zanikne zatvorením karty prehliadača.<?php echo ars_ar_setting( 'skip_admins' ) ? ' Návštevy prihlásených administrátorov sa nepočítajú.' : ''; ?></p>
	</div>
	<?php
}

function ars_ar_render_daily_chart( $rows, $days, $viewers = false ) {
	$vl = $viewers ? 'diváci' : 'návštevy';
	$span = $days > 0 ? min( $days, 90 ) : 90;
	$map  = array();
	foreach ( $rows as $r ) {
		$map[ $r['d'] ] = $r;
	}
	if ( 0 === $days && $rows ) {
		$first = strtotime( $rows[0]['d'] );
		$span  = min( 365, max( 7, (int) ceil( ( current_time( 'timestamp' ) - $first ) / DAY_IN_SECONDS ) + 1 ) );
	}
	$series = array();
	$max    = 1;
	for ( $i = $span - 1; $i >= 0; $i-- ) {
		$d        = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
		$v        = isset( $map[ $d ] ) ? (int) $map[ $d ]['visits'] : 0;
		$f        = isset( $map[ $d ] ) ? (int) $map[ $d ]['found'] : 0;
		$series[] = array( $d, $v, $f );
		$max      = max( $max, $v, $f );
	}
	if ( ! $rows ) {
		echo '<p class="ars-ar-empty">Zatiaľ bez údajov. Štatistiky sa začnú zbierať pri prvej návšteve stránky.</p>';
		return;
	}
	echo '<div class="ars-ar-legend"><span class="is-visits">' . esc_html( $vl ) . '</span><span class="is-found">rozpoznania</span></div>';
	echo '<div class="ars-ar-chart" style="--n:' . count( $series ) . '">';
	foreach ( $series as $p ) {
		$label = wp_date( 'j. n.', strtotime( $p[0] ) );
		printf(
			'<div class="ars-ar-chart__col" title="%1$s: %2$d %6$s, %3$d rozpoznaní"><i class="is-visits" style="--h:%4$s%%"></i><i class="is-found" style="--h:%5$s%%"></i></div>',
			esc_attr( $label ), $p[1], $p[2], esc_attr( round( $p[1] / $max * 100, 1 ) ), esc_attr( round( $p[2] / $max * 100, 1 ) ), $viewers ? 'divákov' : 'návštev'
		);
	}
	echo '</div>';
	echo '<div class="ars-ar-chart__axis"><span>' . esc_html( wp_date( 'j. n.', strtotime( $series[0][0] ) ) ) . '</span><span>maximum ' . esc_html( $max ) . '</span><span>dnes</span></div>';
}

function ars_ar_render_hours_chart( $rows ) {
	$h = array_fill( 0, 24, 0 );
	foreach ( $rows as $r ) {
		$h[ (int) $r['h'] ] = (int) $r['n'];
	}
	if ( ! array_sum( $h ) ) {
		echo '<p class="ars-ar-empty">Zatiaľ bez údajov.</p>';
		return;
	}
	$max = max( $h );
	echo '<div class="ars-ar-chart ars-ar-chart--hours" style="--n:24">';
	foreach ( $h as $hour => $n ) {
		printf( '<div class="ars-ar-chart__col" title="%1$d:00 – %2$d rozpoznaní"><i class="is-found" style="--h:%3$s%%"></i></div>', $hour, $n, esc_attr( round( $n / $max * 100, 1 ) ) );
	}
	echo '</div><div class="ars-ar-chart__axis"><span>0:00</span><span>12:00</span><span>23:00</span></div>';
}
