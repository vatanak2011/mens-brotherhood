<?php
/**
 * Notifications. The site only sends a "wake up" with no content; the app then asks the site what is new,
 * with the man's own sign-in. So no text passes through Google's, Apple's or Mozilla's servers.
 */
defined( 'ABSPATH' ) || exit;

function mbap_push_types() {
	return array(
		'live' => 'ពេលការអានផ្ទាល់ចាប់ផ្តើម',
		'reading' => 'ការអានព្រះគម្ពីរប្រចាំថ្ងៃ',
		'notices' => 'សេចក្តីជូនដំណឹង',
		'events' => 'កម្មវិធីថ្មី',
		'reminder' => 'រំលឹកមួយថ្ងៃមុនការជួបជុំ',
		'talk' => 'ការពិភាក្សាថ្មី និងចម្លើយតបមកខ្ញុំ',
		'prayer' => 'សំណូមពរអធិស្ឋានថ្មី',
	);
}

function mbap_push_prefs( $user_id ) {
	$on = get_user_meta( $user_id, 'mbap_push', true );
	return is_array( $on ) ? $on : array_keys( mbap_push_types() );
}

/* ---------- the site's own key pair ---------- */

function mbap_b64( $bytes ) { return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); }

function mbap_push_keys() {
	$keys = get_option( 'mbap_vapid' );
	if ( is_array( $keys ) && ! empty( $keys['pem'] ) ) { return $keys; }
	if ( ! function_exists( 'openssl_pkey_new' ) ) { return null; }
	$key = openssl_pkey_new( array( 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ) );
	if ( ! $key || ! openssl_pkey_export( $key, $pem ) ) { return null; }
	$ec = openssl_pkey_get_details( $key )['ec'];
	add_option( 'mbap_vapid', array( 'pem' => $pem, 'pub' => mbap_b64( "\x04" . str_pad( $ec['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $ec['y'], 32, "\0", STR_PAD_LEFT ) ) ), '', false );
	return get_option( 'mbap_vapid' );
}

function mbap_push_public() {
	$keys = mbap_push_keys();
	return $keys ? $keys['pub'] : '';
}

/** Turns OpenSSL's signature into the 64 bytes that the standard asks for. */
function mbap_raw_signature( $der ) {
	$at = 2;
	$out = '';
	for ( $i = 0; $i < 2; $i++ ) {
		$len = ord( $der[ $at + 1 ] );
		$out .= str_pad( ltrim( substr( $der, $at + 2, $len ), "\0" ), 32, "\0", STR_PAD_LEFT );
		$at += 2 + $len;
	}
	return $out;
}

function mbap_push_header( $endpoint ) {
	$keys = mbap_push_keys();
	if ( ! $keys ) { return ''; }
	$u = wp_parse_url( $endpoint );
	$body = mbap_b64( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) ) . '.' . mbap_b64( wp_json_encode( array( 'aud' => 'https://' . $u['host'], 'exp' => time() + 6 * HOUR_IN_SECONDS, 'sub' => home_url( '/' ) ), JSON_UNESCAPED_SLASHES ) );
	return openssl_sign( $body, $der, $keys['pem'], OPENSSL_ALGO_SHA256 ) ? 'vapid t=' . $body . '.' . mbap_b64( mbap_raw_signature( $der ) ) . ', k=' . $keys['pub'] : '';
}

/* ---------- devices ---------- */

/** Only the real push services, so nobody can make this site call another address. */
function mbap_push_ok( $url ) {
	$u = is_string( $url ) && strlen( $url ) < 1000 ? wp_parse_url( $url ) : null;
	return $u && 'https' === ( $u['scheme'] ?? '' ) && empty( $u['port'] ) && empty( $u['user'] )
		&& preg_match( '/^(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)+notify\.windows\.com)$/D', strtolower( $u['host'] ?? '' ) );
}

function mbap_devices( $user_id ) {
	$list = get_user_meta( $user_id, 'mbap_subs', true );
	return is_array( $list ) ? $list : array();
}

function mbap_devices_save( $user_id, $list ) {
	if ( $list ) { update_user_meta( $user_id, 'mbap_subs', $list ); } else { delete_user_meta( $user_id, 'mbap_subs' ); }
}

function mbap_push_save( $user_id, $in ) {
	if ( isset( $in['prefs'] ) && is_array( $in['prefs'] ) ) {
		update_user_meta( $user_id, 'mbap_push', array_values( array_intersect( array_keys( mbap_push_types() ), array_filter( $in['prefs'], 'is_string' ) ) ) );
	}
	$list = mbap_devices( $user_id );
	if ( isset( $in['add'] ) ) {
		if ( ! mbap_push_ok( $in['add'] ) ) { return array( 'ok' => false ); }
		$key = md5( $in['add'] );
		// One device belongs to one man: the last who switched it on.
		foreach ( get_users( array( 'meta_key' => 'mbap_subs', 'meta_compare' => 'EXISTS', 'fields' => 'ID', 'number' => 1000, 'exclude' => array( $user_id ) ) ) as $other ) {
			$his = mbap_devices( $other );
			if ( isset( $his[ $key ] ) ) { unset( $his[ $key ] ); mbap_devices_save( $other, $his ); }
		}
		unset( $list[ $key ] );
		$list[ $key ] = $in['add'];
		mbap_devices_save( $user_id, array_slice( $list, -5, null, true ) );
	}
	if ( isset( $in['remove'] ) && is_string( $in['remove'] ) ) {
		unset( $list[ md5( $in['remove'] ) ] );
		mbap_devices_save( $user_id, $list );
	}
	return array( 'ok' => true );
}

/** Wakes a man's devices. Returns how many accepted. */
function mbap_push_wake( $user_id, $news ) {
	update_user_meta( $user_id, 'mbap_last', array_map( 'wp_slash', $news ) + array( 't' => time() ) );
	$list = mbap_devices( $user_id );
	$sent = 0;
	foreach ( $list as $key => $endpoint ) {
		$auth = mbap_push_ok( $endpoint ) ? mbap_push_header( $endpoint ) : '';
		if ( ! $auth ) { continue; }
		$r = wp_remote_post( $endpoint, array( 'timeout' => 6, 'redirection' => 0, 'headers' => array( 'Authorization' => $auth, 'TTL' => '86400', 'Urgency' => 'normal', 'Content-Length' => '0' ), 'body' => '' ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( 404 === $code || 410 === $code ) { unset( $list[ $key ] ); mbap_devices_save( $user_id, $list ); } // Uninstalled or switched off.
		if ( $code >= 200 && $code < 300 ) { $sent++; }
	}
	return $sent;
}

function mbap_push_news( $user_id ) {
	$news = get_user_meta( $user_id, 'mbap_last', true );
	if ( ! is_array( $news ) || $news['t'] < time() - 2 * DAY_IN_SECONDS ) { $news = array( 'title' => 'បុរសជីវិតថ្មី', 'body' => 'មានដំណឹងថ្មីសម្រាប់អ្នក។', 'view' => 'alerts', 'tag' => 'news' ); }
	return array( 'title' => $news['title'], 'body' => $news['body'], 'tag' => $news['tag'], 'url' => mbap_path() . ( 'live' === $news['view'] ? '?live=1' : ( $news['view'] ? '?mbp=' . $news['view'] : '' ) ) );
}

function mbap_push_test( $user_id ) {
	return array( 'ok' => true, 'sent' => mbap_push_wake( $user_id, array( 'title' => 'បុរសជីវិតថ្មី', 'body' => 'ការជូនដំណឹងដំណើរការលើឧបករណ៍នេះ។', 'view' => 'app', 'tag' => 'test' ) ) );
}

/* ---------- what is sent, and when ---------- */

/** New posts are sent in the background, so that the man who writes does not wait. */
add_action( 'transition_post_status', 'mbap_new_post', 10, 3 );
function mbap_new_post( $new, $old, $post ) {
	if ( 'publish' !== $new || 'publish' === $old || ! class_exists( 'MBP_Store' ) || ! in_array( $post->post_type, array( MBP_Store::NOTICE, MBP_Store::EVENT, MBP_Store::TALK, MBP_Store::PRAYER, MBP_Store::REPLY ), true ) ) { return; }
	wp_schedule_single_event( time(), 'mbap_notify', array( 'post', (string) $post->ID, 0 ) );
}

add_action( 'mbap_notify', 'mbap_notify', 10, 3 );
function mbap_notify( $kind, $id, $from ) {
	if ( ! mbap_ready() ) { return; }
	$only = 0;
	$not = 0;
	if ( 'reading' === $kind ) {
		list( , , $pages ) = MBP_Room::book();
		$n = mbap_today( count( $pages ) );
		if ( ! $n ) { return; }
		$type = 'reading';
		$news = array( 'title' => 'ការអានថ្ងៃនេះ', 'body' => mbap_ref( $pages[ $n - 1 ][1] ), 'view' => 'bible', 'tag' => 'reading' );
	} elseif ( 'live' === $kind ) {
		$live = mbap_live();
		if ( ! $live || $live['id'] !== $id ) { return; }
		$type = 'live';
		$not = $live['lead'];
		$news = array( 'title' => 'ការអានផ្ទាល់ចាប់ផ្តើមហើយ', 'body' => $live['title'] ? $live['title'] : 'សូមចូលរួមជាមួយបងប្អូនឥឡូវនេះ។', 'view' => 'live', 'tag' => 'live' );
	} else {
		$post = get_post( (int) $id );
		if ( ! $post || 'publish' !== $post->post_status ) { return; }
		$map = array(
			MBP_Store::NOTICE => array( 'notices', 'សេចក្តីជូនដំណឹងថ្មី', $post->post_title, 'notices' ),
			MBP_Store::EVENT => array( 'events', 'កម្មវិធីថ្មី', $post->post_title, 'events' ),
			MBP_Store::TALK => array( 'talk', 'ការពិភាក្សាថ្មី', 'បងប្អូនម្នាក់បានចាប់ផ្តើមការពិភាក្សា។', 'talk' ),
			MBP_Store::REPLY => array( 'talk', 'ចម្លើយថ្មី', 'បងប្អូនម្នាក់បានឆ្លើយតបការពិភាក្សារបស់អ្នក។', 'talk' ),
			MBP_Store::PRAYER => array( 'prayer', 'សំណូមពរអធិស្ឋាន', 'បងប្អូនម្នាក់សុំការអធិស្ឋានពីអ្នក។', 'prayer' ),
		);
		if ( ! isset( $map[ $post->post_type ] ) ) { return; }
		list( $type, $title, $body, $view ) = $map[ $post->post_type ];
		$not = (int) $post->post_author;
		if ( MBP_Store::REPLY === $post->post_type ) { $only = (int) get_post_field( 'post_author', $post->post_parent ); }
		if ( 'reminder' === $kind ) {
			$type = 'reminder';
			$title = 'កម្មវិធីខាងមុខ';
			$body = $post->post_title . ' · ' . mbap_km_date( MBP_Store::when( get_post_meta( $post->ID, '_mbp_start', true ) ) );
			$not = 0;
		}
		$news = array( 'title' => $title, 'body' => $body, 'view' => $view, 'tag' => $type . '-' . $post->ID );
	}
	$users = get_users( array( 'meta_key' => 'mbap_subs', 'meta_compare' => 'EXISTS', 'fields' => 'ID', 'orderby' => 'ID', 'number' => 40, 'offset' => (int) $from ) );
	foreach ( $users as $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id === $not || ( $only && $user_id !== $only ) || ! MBP_Roles::can( 'mbp_access', $user_id ) || ! in_array( $type, mbap_push_prefs( $user_id ), true ) ) { continue; }
		mbap_push_wake( $user_id, $news );
	}
	if ( 40 === count( $users ) ) { wp_schedule_single_event( time(), 'mbap_notify', array( $kind, (string) $id, (int) $from + 40 ) ); }
}

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'mbap_tick' ) ) { wp_schedule_event( time() + 300, 'hourly', 'mbap_tick' ); }
} );

/** Every hour: the reading after 6 in the morning, and gatherings that start within a day. */
add_action( 'mbap_tick', 'mbap_tick' );
function mbap_tick() {
	if ( ! mbap_ready() ) { return; }
	$now = new DateTime( 'now', MBP_Store::tz() );
	$hour = (int) $now->format( 'G' );
	if ( $hour >= 6 && $hour < 12 && get_option( 'mbap_read_day' ) !== $now->format( 'Y-m-d' ) ) {
		update_option( 'mbap_read_day', $now->format( 'Y-m-d' ), false );
		mbap_notify( 'reading', '0', 0 );
	}
	if ( $hour < 7 || $hour > 20 ) { return; } // No reminders at night.
	$limit = $now->modify( '+1 day' )->format( 'Y-m-d H:i' );
	foreach ( MBP_Store::events( false, 10 ) as $event ) {
		$start = (string) get_post_meta( $event->ID, '_mbp_start', true );
		if ( $start > $limit || get_post_meta( $event->ID, '_mbap_reminded', true ) === $start ) { continue; }
		update_post_meta( $event->ID, '_mbap_reminded', $start );
		mbap_notify( 'reminder', (string) $event->ID, 0 );
	}
}
