<?php
/**
 * Live reading: one man presents, everyone's book follows him. The voice is a Telegram voice chat.
 * The page number is written to one small file, so that a hundred phones can follow without starting WordPress each time.
 * That file holds numbers only: no names, no photos.
 */
defined( 'ABSPATH' ) || exit;

const MBAP_HERE = 80;   // Seconds after a man's last sign of life.
const MBAP_LOST = 900;  // The session ends by itself when the presenter is gone this long.

function mbap_live_dir() {
	$up = wp_upload_dir( null, false );
	return array( $up['basedir'] . '/mbap-live', $up['baseurl'] . '/mbap-live' );
}

/** Reads the session past every cache. */
function mbap_live_raw() {
	global $wpdb;
	$value = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'mbap_live'" );
	$live = $value ? maybe_unserialize( $value ) : null;
	return is_array( $live ) && ! empty( $live['id'] ) ? $live : null;
}

function mbap_live_here( $id ) {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'mbap_in'" ) as $row ) {
		$was = explode( '|', $row->meta_value );
		if ( $was[0] === $id ) { $out[ (int) $row->user_id ] = (int) ( $was[1] ?? 0 ); }
	}
	return $out;
}

/** The running session, or null. */
function mbap_live() {
	$live = mbap_live_raw();
	if ( ! $live ) { return null; }
	$here = mbap_live_here( $live['id'] );
	return max( $here[ $live['lead'] ] ?? 0, $live['since'] ) < time() - MBAP_LOST ? null : $live;
}

/** Changes the session, one change at a time, and writes the small file. $fn gets the session by reference; false = no change. */
function mbap_live_change( $fn ) {
	list( $dir ) = mbap_live_dir();
	if ( ! wp_mkdir_p( $dir ) ) { return null; }
	if ( ! is_file( $dir . '/index.html' ) ) { file_put_contents( $dir . '/index.html', '' ); }
	$lock = fopen( $dir . '/index.html', 'c' );
	if ( ! $lock || ! flock( $lock, LOCK_EX ) ) { return null; }
	$live = mbap_live_raw();
	$old = $live ? $live['id'] : '';
	if ( false !== $fn( $live ) ) {
		if ( $live ) {
			$live['n'] = (int) ( $live['n'] ?? 0 ) + 1;
			update_option( 'mbap_live', $live, false );
			$tmp = $dir . '/' . $live['id'] . '.tmp';
			file_put_contents( $tmp, wp_json_encode( array( 'n' => $live['n'], 'page' => $live['page'], 'who' => $live['who'], 'live' => true ) ) );
			rename( $tmp, $dir . '/' . $live['id'] . '.json' );
		} else {
			delete_option( 'mbap_live' );
		}
		if ( $old && ( ! $live || $live['id'] !== $old ) ) {
			foreach ( (array) glob( $dir . '/*.json' ) as $file ) { // Files of earlier sessions.
				if ( basename( $file, '.json' ) !== $old && ( ! $live || basename( $file, '.json' ) !== $live['id'] ) ) { wp_delete_file( $file ); }
			}
			if ( is_file( "$dir/$old.json" ) ) { file_put_contents( "$dir/$old.json", '{"n":999999999,"live":false}' ); }
			delete_metadata( 'user', 0, 'mbap_hand', '', true );
		}
	}
	flock( $lock, LOCK_UN );
	fclose( $lock );
	wp_cache_delete( 'mbap_live', 'options' );
	return $live;
}

/** Everything the screen shows. Only for members. */
function mbap_live_view( $me ) {
	$live = mbap_live();
	$voice = (string) get_option( 'mbap_voice', '' );
	if ( ! $live ) { return array( 'live' => false, 'can' => MBP_Roles::is_committee( $me ), 'voice' => MBP_Roles::is_committee( $me ) ? $voice : '' ); }
	$here = array_filter( mbap_live_here( $live['id'] ), function ( $t ) { return $t > time() - MBAP_HERE; } );
	$here[ $live['lead'] ] = $here[ $live['lead'] ] ?? 0;
	$ids = array_keys( $here );
	update_meta_cache( 'user', $ids );
	$people = array();
	foreach ( get_users( array( 'include' => $ids, 'number' => 500 ) ) as $user ) {
		if ( ! MBP_Roles::can( 'mbp_access', $user->ID ) ) { continue; }
		$photo = (string) get_user_meta( $user->ID, 'mbp_photo_v', true );
		$hand = explode( '|', (string) get_user_meta( $user->ID, 'mbap_hand', true ) );
		$people[] = array(
			'id' => (int) $user->ID,
			'name' => $user->display_name,
			'short' => MBP_Page::initials( $user->display_name ),
			'photo' => '' !== $photo ? MBP_Page::url( 'photo', array( 'u' => (string) $user->ID, 'v' => $photo ) ) : '',
			'avatar' => $user->ID === $live['lead'] ? MBP_Avatar::src( $user->ID ) : '',
			'hand' => $hand[0] === $live['id'] ? (int) ( $hand[1] ?? 0 ) : 0,
			'speaks' => in_array( $user->ID, $live['speak'], true ),
		);
	}
	usort( $people, function ( $a, $b ) {
		return array( ! $a['speaks'], $a['hand'] ? 0 : 1, $a['hand'], mb_strtolower( $a['name'] ) ) <=> array( ! $b['speaks'], $b['hand'] ? 0 : 1, $b['hand'], mb_strtolower( $b['name'] ) );
	} );
	list( , $url ) = mbap_live_dir();
	return array(
		'live' => true, 'id' => $live['id'], 'n' => $live['n'], 'who' => $live['who'], 'title' => $live['title'], 'lead' => $live['lead'], 'page' => $live['page'], 'since' => $live['since'],
		'voice' => $live['voice'], 'file' => set_url_scheme( $url . '/' . $live['id'] . '.json' ), 'people' => $people, 'me' => $me,
		'runs' => $me === $live['lead'] || MBP_Roles::is_committee( $me ), 'can' => MBP_Roles::is_committee( $me ),
	);
}

/** Only links that open Telegram. */
function mbap_voice_link( $link ) {
	$link = trim( (string) $link );
	if ( preg_match( '~^(t\.me|telegram\.me)/~i', $link ) ) { $link = 'https://' . $link; }
	return preg_match( '~^https://(t|telegram)\.me/[A-Za-z0-9_+/?=&%.\-]{2,200}$~D', $link ) ? $link : '';
}

function mbap_live_do( $me, $in ) {
	$do = is_string( $in['do'] ?? null ) ? $in['do'] : '';
	$committee = MBP_Roles::is_committee( $me );
	$no = array( 'ok' => false );

	if ( 'start' === $do ) {
		if ( ! $committee ) { return $no; }
		if ( mbap_live() ) { return array( 'ok' => true ) + mbap_live_view( $me ); } // Someone was faster: join him.
		$raw = trim( (string) ( is_string( $in['voice'] ?? null ) ? $in['voice'] : '' ) );
		$voice = mbap_voice_link( $raw );
		if ( '' !== $raw && '' === $voice ) { return array( 'ok' => false, 'why' => 'link' ); }
		$title = is_string( $in['title'] ?? null ) ? mb_substr( sanitize_text_field( $in['title'] ), 0, 80 ) : '';
		$read = mbap_reading( $me );
		$page = 'text' === $read['open'] ? $read['text']['page'] : $read['pdf']['page'];
		update_option( 'mbap_voice', $voice, false );
		$id = bin2hex( random_bytes( 16 ) );
		update_user_meta( $me, 'mbap_in', $id . '|' . time() );
		$made = mbap_live_change( function ( &$live ) use ( $id, $me, $title, $voice, $page ) {
			$live = array( 'id' => $id, 'n' => 0, 'who' => 1, 'lead' => $me, 'title' => $title, 'voice' => $voice, 'page' => (int) $page, 'speak' => array(), 'since' => time() );
		} );
		if ( ! $made ) { return $no; }
		wp_schedule_single_event( time(), 'mbap_notify', array( 'live', $id, 0 ) );
		if ( false !== ( $in['tg'] ?? true ) ) { wp_schedule_single_event( time(), 'mbap_tg_live', array( $id, 0 ) ); }
		spawn_cron(); // Now, not at the next visit to the site.
		return array( 'ok' => true ) + mbap_live_view( $me );
	}

	$live = mbap_live();
	if ( ! $live ) { return array( 'ok' => true, 'live' => false ); }
	$runs = $committee || $me === $live['lead'];
	$user = isset( $in['user'] ) && is_numeric( $in['user'] ) ? (int) $in['user'] : 0;
	$bump = function () { mbap_live_change( function ( &$l ) { if ( ! $l ) { return false; } $l['who']++; } ); };

	switch ( $do ) {
		case 'join':
		case 'beat':
			$was = explode( '|', (string) get_user_meta( $me, 'mbap_in', true ) );
			update_user_meta( $me, 'mbap_in', $live['id'] . '|' . time() );
			if ( $was[0] !== $live['id'] || (int) ( $was[1] ?? 0 ) < time() - MBAP_HERE ) { $bump(); }
			break;
		case 'leave':
			delete_user_meta( $me, 'mbap_in' );
			delete_user_meta( $me, 'mbap_hand' );
			$bump();
			return array( 'ok' => true );
		case 'page':
			if ( $me !== $live['lead'] || ! is_numeric( $in['page'] ?? null ) ) { return $no; }
			$page = min( 5000, max( 0, (int) $in['page'] ) );
			$now = mbap_live_change( function ( &$l ) use ( $page, $me ) {
				if ( ! $l || $l['lead'] !== $me || $l['page'] === $page ) { return false; }
				$l['page'] = $page;
			} );
			return array( 'ok' => true, 'n' => $now['n'] ?? 0 );
		case 'hand':
			if ( ! empty( $in['on'] ) ) { update_user_meta( $me, 'mbap_hand', $live['id'] . '|' . time() ); } else { delete_user_meta( $me, 'mbap_hand' ); }
			mbap_live_change( function ( &$l ) use ( $me, $in ) {
				if ( ! $l ) { return false; }
				if ( empty( $in['on'] ) ) { $l['speak'] = array_values( array_diff( $l['speak'], array( $me ) ) ); } // Finished speaking.
				$l['who']++;
			} );
			break;
		case 'allow':
			if ( ! $runs || ! $user || ! MBP_Roles::can( 'mbp_access', $user ) ) { return $no; }
			delete_user_meta( $user, 'mbap_hand' );
			mbap_live_change( function ( &$l ) use ( $user, $in ) {
				if ( ! $l ) { return false; }
				$l['speak'] = array_values( array_diff( $l['speak'], array( $user ) ) );
				if ( ! empty( $in['on'] ) ) { $l['speak'][] = $user; }
				$l['who']++;
			} );
			break;
		case 'lead':
			// The presenter hands over, or the committee takes the seat back.
			if ( ! $runs || ! $user || ! MBP_Roles::can( 'mbp_access', $user ) || ! isset( mbap_live_here( $live['id'] )[ $user ] ) ) { return $no; }
			delete_user_meta( $user, 'mbap_hand' );
			mbap_live_change( function ( &$l ) use ( $user ) {
				if ( ! $l ) { return false; }
				$l['lead'] = $user;
				$l['speak'] = array_values( array_diff( $l['speak'], array( $user ) ) );
				$l['who']++;
			} );
			break;
		case 'end':
			if ( ! $runs ) { return $no; }
			mbap_live_change( function ( &$l ) { $l = null; } );
			delete_metadata( 'user', 0, 'mbap_in', '', true );
			return array( 'ok' => true, 'live' => false );
		default:
			return $no;
	}
	return array( 'ok' => true ) + mbap_live_view( $me );
}
