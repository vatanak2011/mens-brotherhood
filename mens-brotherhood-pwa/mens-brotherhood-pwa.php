<?php
/**
 * Plugin Name: Men's Brotherhood - Installable App (PWA)
 * Description: Makes the Men's Community installable on phones, tablets and computers at /brotherhood/. Uses the existing Men's Brotherhood pages, accounts and permissions, and changes none of its files.
 * Version: 1.4.0
 * Update URI: https://github.com/vatanak2011/mens-brotherhood
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */
defined( 'ABSPATH' ) || exit;

define( 'MBAP_VERSION', '1.4.0' );
define( 'MBAP_SLUG', 'brotherhood' );
define( 'MBAP_DIR', plugin_dir_path( __FILE__ ) );

require_once MBAP_DIR . 'includes/views.php';
require_once MBAP_DIR . 'includes/api.php';
require_once MBAP_DIR . 'includes/push.php';
require_once MBAP_DIR . 'includes/khmer.php';
require_once MBAP_DIR . 'includes/live.php';
require_once MBAP_DIR . 'includes/telegram.php';
require_once MBAP_DIR . 'includes/update.php';
require_once MBAP_DIR . 'includes/delete.php';

/* ---------- Addresses ---------- */

function mbap_url( $sub = '' ) { return home_url( '/' . MBAP_SLUG . '/' . $sub ); }
function mbap_path( $sub = '' ) { return (string) wp_parse_url( mbap_url( $sub ), PHP_URL_PATH ); }
function mbap_asset( $file ) { return add_query_arg( 'v', MBAP_VERSION, plugins_url( $file, __FILE__ ) ); }

/** Is the Men's Brotherhood plugin there? Without it this plugin does nothing at all. */
function mbap_ready() { return class_exists( 'MBP_Page' ) && class_exists( 'MBP_Room' ) && MBP_Page::page_id() && 'publish' === get_post_status( MBP_Page::page_id() ); }
function mbap_member() { return is_user_logged_in() && MBP_Roles::can( 'mbp_access' ); }

/** '' = the app, or 'sw', 'manifest', 'offline', 'api/...'. Null = an address that is not ours. */
function mbap_route() {
	static $route = false;
	if ( false !== $route ) { return $route; }
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$base = rtrim( mbap_path(), '/' );
	$route = null;
	if ( $path === $base ) { $route = ''; }
	elseif ( 0 === strpos( $path, $base . '/' ) ) {
		$sub = trim( substr( $path, strlen( $base ) + 1 ), '/' );
		if ( in_array( $sub, array( '', 'sw', 'manifest', 'offline', 'api/ping', 'api/reading', 'api/sync', 'api/push', 'api/news', 'api/test', 'api/live' ), true ) ) { $route = $sub; }
	}
	return $route;
}

/** Changes whenever a file of the app or of the portal changes, so installed apps notice updates. */
function mbap_build() {
	static $build = '';
	if ( $build ) { return $build; }
	$seed = MBAP_VERSION . '|' . ( defined( 'MBP_VERSION' ) ? MBP_VERSION : '' );
	foreach ( array( '*.*', '{assets,includes,templates}/*.*', 'assets/{room,img}/*.*' ) as $glob ) {
		foreach ( (array) glob( WP_PLUGIN_DIR . '/mens-brotherhood*/' . $glob, GLOB_BRACE ) as $file ) { $seed .= '|' . basename( $file ) . filesize( $file ) . '.' . filemtime( $file ); }
	}
	$build = substr( md5( $seed ), 0, 12 );
	return $build;
}

/** Changes when something is posted, edited or deleted (first part), or when the book changes (second part). */
function mbap_stamp() {
	global $wpdb;
	$row = $wpdb->get_row( "SELECT COUNT(*) AS n, MAX(post_modified_gmt) AS t FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('mbp_notice','mbp_event','mbp_talk','mbp_prayer','mbp_reply')" );
	$open = MBP_Book::open();
	return substr( md5( $row->n . '|' . $row->t ), 0, 8 ) . '.' . substr( md5( MBP_Room::book_text() . '|' . ( $open ? $open['id'] . $open['title'] : '' ) ), 0, 8 );
}

/* ---------- Small addresses: service worker, manifest, offline page, api ---------- */

add_action( 'init', 'mbap_small_routes', 20 );
function mbap_small_routes() {
	$route = mbap_route();
	if ( null === $route || '' === $route || ! mbap_ready() ) { return; }
	if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
	nocache_headers();
	status_header( 200 );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex' );
	if ( 'sw' === $route ) {
		header( 'Content-Type: application/javascript; charset=utf-8' );
		$room = MBP_URL . 'assets/room/';
		$v = '?v=' . MBP_VERSION;
		$own = array( mbap_asset( 'icons/icon-192.png' ), $room . 'library.webp' . $v, $room . 'man0.webp' . $v, $room . 'man1.webp' . $v, MBP_URL . 'assets/fonts/kantumruy-pro-khmer-wght-normal.woff2' );
		echo 'const BUILD=' . wp_json_encode( mbap_build() ) . ',BASE=' . wp_json_encode( mbap_path(), JSON_UNESCAPED_SLASHES ) . ',CORE=' . wp_json_encode( $own, JSON_UNESCAPED_SLASHES )
			. ',ICON=' . wp_json_encode( mbap_asset( 'icons/icon-192.png' ), JSON_UNESCAPED_SLASHES ) . ',BADGE=' . wp_json_encode( mbap_asset( 'icons/badge-96.png' ), JSON_UNESCAPED_SLASHES ) . ";\n";
		readfile( MBAP_DIR . 'sw-body.js' );
	} elseif ( 'manifest' === $route ) {
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( mbap_manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	} elseif ( 'offline' === $route ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		$room = MBP_URL . 'assets/room/';
		echo strtr( file_get_contents( MBAP_DIR . 'offline.html' ), array( '{{BASE}}' => esc_attr( mbap_path() ), '{{ROOM}}' => esc_url( $room ), '{{FONT}}' => esc_url( MBP_URL . 'assets/fonts/kantumruy-pro-khmer-wght-normal.woff2' ), '{{V}}' => esc_attr( MBP_VERSION ) ) );
	} else {
		mbap_api( substr( $route, 4 ) );
	}
	exit;
}

function mbap_manifest() {
	$icon = function ( $file, $size, $purpose = 'any' ) {
		return array( 'src' => mbap_asset( 'icons/' . $file ), 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => $purpose );
	};
	$short = function ( $name, $query, $file ) use ( $icon ) {
		return array( 'name' => $name, 'url' => mbap_path() . $query, 'icons' => array( $icon( $file, 96 ) ) );
	};
	return array(
		'id' => mbap_path(),
		'name' => 'New Life Men',
		'short_name' => 'New Life Men',
		'description' => 'សហគមន៍បងប្អូនបុរសគ្រីស្ទាន ដែលលូតលាស់ជាមួយគ្នាតាមរយៈព្រះបន្ទូល ប្រាជ្ញា ការប្រកបគ្នា ការណែនាំ និងការអភិវឌ្ឍខ្លួន។',
		'lang' => 'km',
		'dir' => 'ltr',
		'start_url' => mbap_path(),
		'scope' => mbap_path(), // Only this path, so no other system on the site is touched.
		'display' => 'standalone',
		'theme_color' => '#070b24',
		'background_color' => '#050716',
		'categories' => array( 'lifestyle', 'books', 'social' ),
		'icons' => array( $icon( 'icon-192.png', 192 ), $icon( 'icon-512.png', 512 ), $icon( 'maskable-192.png', 192, 'maskable' ), $icon( 'maskable-512.png', 512, 'maskable' ) ),
		'shortcuts' => array(
			$short( 'បន្ទប់អាន', '', 'shortcut-read.png' ),
			$short( 'ព្រះគម្ពីរ និងប្រាជ្ញា', '?mbp=bible', 'shortcut-bible.png' ),
			$short( 'កម្មវិធី', '?mbp=events', 'shortcut-events.png' ),
		),
	);
}

/* ---------- The app itself: the portal's own page, shown at /brotherhood/ ---------- */

/** Inside the app every portal link and form stays in the app. Everywhere else links are unchanged. */
add_filter( 'page_link', 'mbap_page_link', 10, 2 );
function mbap_page_link( $link, $id ) {
	return null !== mbap_route() && class_exists( 'MBP_Page' ) && (int) $id === MBP_Page::page_id() ? mbap_url() : $link;
}

/** Tells WordPress that /brotherhood/ is the Men's Brotherhood page, so its own forms and checks run as usual. */
add_filter( 'request', 'mbap_request', 1 );
function mbap_request( $vars ) {
	if ( '' !== mbap_route() || ! mbap_ready() ) { return $vars; }
	$new = array( 'page_id' => MBP_Page::page_id() );
	if ( isset( $_GET['mbp'] ) && is_string( $_GET['mbp'] ) ) { $new['mbp'] = sanitize_key( $_GET['mbp'] ); }
	return $new;
}
add_filter( 'redirect_canonical', function ( $to ) { return null === mbap_route() ? $to : false; } );

add_action( 'template_redirect', 'mbap_app', 2 ); // The portal handles its forms at 1.
function mbap_app() {
	if ( '' !== mbap_route() || ! mbap_ready() || ! MBP_Page::is_page() ) { return; }
	mbap_choose_group();
	mbap_tg_post();
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: same-origin' );
	do_action( 'wp_enqueue_scripts' );
	require MBAP_DIR . 'includes/shell.php';
	exit;
}

/** Adds the build to the address of a file: a changed file has a new address, so it is never taken from an old copy. */
function mbap_fresh( $url ) { return add_query_arg( 'b', mbap_build(), $url ); }

/** Prints the portal's own files only, not the public theme. New Brotherhood add-ons are included by themselves. */
function mbap_print( $items ) {
	$ours = array_values( array_filter( $items->queue, function ( $handle ) use ( $items ) {
		return isset( $items->registered[ $handle ] ) && false !== strpos( (string) $items->registered[ $handle ]->src, '/plugins/mens-brotherhood' );
	} ) );
	if ( ! $ours ) { return; }
	add_filter( 'style_loader_src', 'mbap_fresh' );
	add_filter( 'script_loader_src', 'mbap_fresh' );
	$items->do_items( $ours );
	remove_filter( 'style_loader_src', 'mbap_fresh' );
	remove_filter( 'script_loader_src', 'mbap_fresh' );
}

/* ---------- Invitation on the normal web page ---------- */

/* The normal web page gets every brother's name and the larger book too. */
add_action( 'wp_head', 'mbap_names', 99 );
function mbap_names() {
	if ( ! mbap_ready() || ! is_page( MBP_Page::page_id() ) || null !== mbap_route() || ! mbap_member() ) { return; }
	echo '<style id="mbap-names">#mbp#mbp .mbr-seats .mbr-seat[data-id] .mbr-name{opacity:1;max-width:min(15em,17cqw)}'
		. '#mbp#mbp .mbr-seats .is-off .mbr-name{color:#d3dcf7;background:rgba(8,12,40,.78);border-color:rgba(160,195,255,.32)}'
		. '@media(min-width:761px) and (max-width:1100px){#mbp#mbp .mbr-seats .mbr-seat[data-id] .mbr-name{max-width:12cqw;padding:.2em .6em;gap:.35em;font-size:12px}}'
		. '@media(max-width:760px){#mbp#mbp .mbr-seats .mbr-seat[data-id] .mbr-name{max-width:23cqw;padding:.15em .6em;gap:.35em;font-size:11.5px}'
		. '#mbp#mbp .mbr-seats .mbr-seat:nth-child(n+3) .mbr-name{top:12%}'
		. '#mbp#mbp .mbr-seats .mbr-seat:nth-child(3) .mbr-name{left:62%}'
		. '#mbp#mbp .mbr-seats .mbr-seat:nth-child(4) .mbr-name{left:38%}}'
		. wp_strip_all_tags( (string) file_get_contents( __DIR__ . '/book.css' ) ) . '</style>' . "\n";
}

add_action( 'wp_footer', 'mbap_invite' );
function mbap_invite() {
	if ( null !== mbap_route() || ! mbap_ready() || ! MBP_Page::is_page() ) { return; }
	?>
<div id="mbap-invite" hidden style="position:fixed;left:12px;bottom:12px;z-index:9990;align-items:center;gap:10px;width:max-content;max-width:calc(100vw - 24px);box-sizing:border-box;padding:8px 8px 8px 12px;border-radius:16px;background:#0b1236;border:1px solid #6fd6ff;color:#fff;font:15px/1.4 'MBP Text',system-ui,sans-serif;box-shadow:0 12px 34px #000a">
<img src="<?php echo esc_url( mbap_asset( 'icons/icon-192.png' ) ); ?>" alt="" width="36" height="36" style="border-radius:9px">
<a href="<?php echo esc_url( add_query_arg( 'install', '1', mbap_url() ) ); ?>" style="color:#fff;text-decoration:none;font-weight:600;padding:10px 4px">ដំឡើងកម្មវិធី New Life Men</a>
<button type="button" aria-label="Close" style="width:44px;height:44px;padding:0;border:0;border-radius:10px;background:transparent;color:#fff;font-size:22px;cursor:pointer">&times;</button></div>
<script>(function(){var b=document.getElementById('mbap-invite'),k='mbap-invite-off',t=0;try{t=+localStorage.getItem(k)||0}catch(e){}
if(Date.now()-t<12096e5)return;b.hidden=false;b.style.display='flex';
b.querySelector('button').onclick=function(){b.remove();try{localStorage.setItem(k,Date.now())}catch(e){}}})();</script>
	<?php
}

register_deactivation_hook( __FILE__, function () {
	foreach ( array( 'mbap_tick', 'mbap_notify', 'mbap_tg_live' ) as $hook ) { wp_unschedule_hook( $hook ); }
} );
