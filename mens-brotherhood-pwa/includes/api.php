<?php
/** What the app asks the site. Every answer about a person needs his sign-in; every change also needs a nonce. */
defined( 'ABSPATH' ) || exit;

/** A short name for the account that says nothing about it. Keeps two men on one phone apart. */
function mbap_uid( $user_id ) { return substr( hash_hmac( 'sha256', 'mbap' . $user_id, wp_salt( 'nonce' ) ), 0, 16 ); }

/** Bookmarks: "book:page" => time, newest first. book is "text" or the id of a PDF book. */
function mbap_marks( $user_id ) {
	$marks = get_user_meta( $user_id, 'mbap_marks', true );
	$marks = is_array( $marks ) ? array_filter( $marks ) : array();
	arsort( $marks );
	return $marks;
}

function mbap_is_book( $book ) { return is_string( $book ) && preg_match( '/^(text|[a-f0-9]{32})$/D', $book ); }

function mbap_reading( $user_id ) {
	list( $title, $second, $pages ) = MBP_Room::book();
	$pdf = MBP_Book::open();
	return array(
		'uid' => mbap_uid( $user_id ),
		'nonce' => wp_create_nonce( 'mbap' ),
		'open' => $pdf ? $pdf['id'] : 'text',
		'text' => array( 'title' => $title, 'second' => $second, 'pages' => $pages, 'page' => min( count( $pages ), absint( get_user_meta( $user_id, 'mbp_book_page', true ) ) ) ),
		'pdf' => $pdf ? array( 'id' => $pdf['id'], 'title' => $pdf['title'], 'count' => $pdf['count'], 'ratio' => $pdf['ratio'], 'page' => MBP_Book::place( $pdf, $user_id ), 'url' => MBP_Book::page_url( $pdf['id'], 0 ) ) : null,
		'today' => mbap_today( count( $pages ) ),
		'marks' => array_keys( mbap_marks( $user_id ) ),
	);
}

/** Saves the place in the book and the bookmarks changed on the device. The newest change of a bookmark wins. */
function mbap_sync( $user_id, $in ) {
	$now = time();
	$place = isset( $in['place'] ) && is_array( $in['place'] ) ? $in['place'] : null;
	if ( $place && mbap_is_book( $place['book'] ?? null ) && is_numeric( $place['page'] ?? null ) ) {
		$page = min( 5000, max( 0, (int) $place['page'] ) );
		if ( 'text' === $place['book'] ) { update_user_meta( $user_id, 'mbp_book_page', $page ); } else { MBP_Book::keep_place( $place['book'], $page, $user_id ); }
	}
	$all = get_user_meta( $user_id, 'mbap_marks', true );
	$all = is_array( $all ) ? $all : array();
	$gone = get_user_meta( $user_id, 'mbap_unmarks', true );
	$gone = is_array( $gone ) ? $gone : array();
	foreach ( isset( $in['marks'] ) && is_array( $in['marks'] ) ? array_slice( $in['marks'], 0, 200 ) : array() as $op ) {
		if ( ! is_array( $op ) || ! mbap_is_book( $op['book'] ?? null ) || ! is_numeric( $op['page'] ?? null ) ) { continue; }
		$key = $op['book'] . ':' . min( 5000, max( 1, (int) $op['page'] ) );
		$t = min( $now, max( 1, (int) ( $op['t'] ?? $now ) ) );
		if ( $t < max( $all[ $key ] ?? 0, $gone[ $key ] ?? 0 ) ) { continue; }
		unset( $all[ $key ], $gone[ $key ] );
		if ( ! empty( $op['on'] ) ) { $all[ $key ] = $t; } else { $gone[ $key ] = $t; }
	}
	arsort( $all );
	arsort( $gone );
	update_user_meta( $user_id, 'mbap_marks', array_slice( $all, 0, 300, true ) );
	update_user_meta( $user_id, 'mbap_unmarks', array_slice( $gone, 0, 100, true ) );
	return array( 'ok' => true, 'marks' => array_keys( mbap_marks( $user_id ) ) );
}

function mbap_api( $what ) {
	$say = function ( $data, $status = 200 ) {
		status_header( $status );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store, private' );
		echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE );
		exit;
	};
	$member = mbap_member();
	$me = get_current_user_id();
	if ( 'ping' === $what ) { $say( array( 'ok' => true, 'member' => $member, 'build' => mbap_build(), 'stamp' => $member ? mbap_stamp() : '', 'live' => $member && mbap_live(), 'nonce' => $member ? wp_create_nonce( 'mbap' ) : '' ) ); }
	if ( ! $member ) { $say( array( 'ok' => false ), 403 ); }
	if ( 'reading' === $what ) { $say( mbap_reading( $me ) ); }
	if ( 'news' === $what ) { $say( mbap_push_news( $me ) ); }

	if ( 'live' === $what && 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { $say( mbap_live_view( $me ) ); }

	// From here on something is changed.
	$nonce = isset( $_SERVER['HTTP_X_MBAP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_MBAP'] ) ) : '';
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( $nonce, 'mbap' ) ) { $say( array( 'ok' => false ), 403 ); }
	$raw = (string) file_get_contents( 'php://input', false, null, 0, 65536 );
	$in = json_decode( $raw, true );
	$in = is_array( $in ) ? $in : array();
	if ( 'sync' === $what ) { $say( mbap_sync( $me, $in ) ); }
	if ( 'live' === $what ) { $say( mbap_live_do( $me, $in ) ); }
	if ( 'push' === $what ) { $say( mbap_push_save( $me, $in ) ); }
	if ( 'test' === $what ) { $say( mbap_push_test( $me ) ); }
	$say( array( 'ok' => false ), 404 );
}
