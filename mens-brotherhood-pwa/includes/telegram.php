<?php
/**
 * Telegram: when a live reading starts, the Brotherhood's bot tells the group and every man who connected his own Telegram.
 * It uses the bot that the committee already connected under Sign Up. The portal's own approvals are not changed.
 */
defined( 'ABSPATH' ) || exit;

const MBAP_TG_BATCH = 25; // Telegram accepts about 30 messages a second.

function mbap_tg_bot() {
	return class_exists( 'MBP_Telegram' ) && '' !== (string) get_option( 'mbp_tg_token', '' ) ? (string) MBP_Telegram::bot() : '';
}

/** Calls the bot. Returns the status (200 = done, 0 = not reached) and Telegram's answer. */
function mbap_tg_api( $method, $params ) {
	$r = wp_remote_post( 'https://api.telegram.org/bot' . get_option( 'mbp_tg_token', '' ) . '/' . $method, array(
		'timeout' => 8, 'redirection' => 0, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $params ),
	) );
	if ( is_wp_error( $r ) ) { return array( 0, array() ); }
	$data = json_decode( wp_remote_retrieve_body( $r ), true );
	return array( (int) wp_remote_retrieve_response_code( $r ), is_array( $data ) ? $data : array() );
}

/** The connected group, or null. A group that belongs to an earlier bot does not count. */
function mbap_tg_group() {
	$group = get_option( 'mbap_tg_group' );
	return is_array( $group ) && ! empty( $group['id'] ) && mbap_tg_bot() && $group['bot'] === mbap_tg_bot() ? $group : null;
}

/** A man's own chat with the bot: connected here, or by the committee's approvals. */
function mbap_tg_chat( $user_id ) {
	$own = (string) get_user_meta( $user_id, 'mbap_tg', true );
	return '' !== $own ? $own : (string) get_user_meta( $user_id, 'mbp_tg', true );
}

function mbap_tg_query( $more ) {
	return $more + array( 'fields' => 'ID', 'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => array( 'relation' => 'OR', array( 'key' => 'mbap_tg', 'compare' => 'EXISTS' ), array( 'key' => 'mbp_tg', 'compare' => 'EXISTS' ) ) );
}

/* ---------- connecting ---------- */

/** Buttons on the "App and notifications" screen. */
function mbap_tg_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['mbap_tg'] ) || ! mbap_member() ) { return; }
	$nonce = isset( $_POST['mbap_nonce'] ) && is_string( $_POST['mbap_nonce'] ) ? $_POST['mbap_nonce'] : '';
	$do = is_string( $_POST['mbap_tg'] ) ? $_POST['mbap_tg'] : '';
	$me = get_current_user_id();
	$boss = MBP_Roles::can( 'mbp_roles' );
	if ( wp_verify_nonce( $nonce, 'mbap_tg' ) && mbap_tg_bot() ) {
		if ( 'link' === $do || ( 'group' === $do && $boss ) ) {
			$code = wp_generate_password( 24, false ); // Works once, for 15 minutes.
			set_transient( 'mbap_tgl_' . $code, array( $do, $me ), 15 * MINUTE_IN_SECONDS );
			wp_redirect( 'https://t.me/' . rawurlencode( mbap_tg_bot() ) . ( 'link' === $do ? '?start=' : '?startgroup=' ) . $code );
			exit;
		}
		if ( 'unlink' === $do ) { delete_user_meta( $me, 'mbap_tg' ); }
		if ( 'ungroup' === $do && $boss ) { delete_option( 'mbap_tg_group' ); }
	}
	wp_safe_redirect( MBP_Page::url( 'app' ) );
	exit;
}

/** The bot's messages arrive at the portal's address. Only our own codes and /stop are answered here; the rest goes on to the portal. */
add_filter( 'rest_dispatch_request', function ( $result, $request, $route ) { // Runs after the portal has checked Telegram's secret.
	if ( null !== $result || '/mbp/v1/telegram' !== $route || ! mbap_ready() || ! mbap_tg_bot() ) { return $result; }
	$update = $request->get_json_params();
	$message = is_array( $update ) ? ( $update['message'] ?? null ) : null;
	return is_array( $message ) && mbap_tg_message( $message ) ? array( 'ok' => true ) : $result;
}, 10, 3 );

/** True when the message was for us. */
function mbap_tg_message( $message ) {
	$chat = (string) ( $message['chat']['id'] ?? '' );
	$type = (string) ( $message['chat']['type'] ?? '' );
	$text = is_string( $message['text'] ?? null ) ? trim( $message['text'] ) : '';
	$private = 'private' === $type;
	if ( ! preg_match( '/^-?[0-9]+$/D', $chat ) ) { return false; }

	// Telegram gives a group a new number when it grows into a supergroup.
	$group = mbap_tg_group();
	if ( $group && $chat === $group['id'] && ! empty( $message['migrate_to_chat_id'] ) ) {
		update_option( 'mbap_tg_group', array( 'id' => (string) $message['migrate_to_chat_id'] ) + $group, false );
		return true;
	}

	if ( $private && '/stop' === $text ) {
		if ( ! delete_metadata( 'user', 0, 'mbap_tg', $chat, true ) ) { return false; }
		mbap_tg_api( 'sendMessage', array( 'chat_id' => $chat, 'text' => 'បានបិទ។ អ្នកនឹងមិនទទួលដំណឹងការអានផ្ទាល់នៅទីនេះទៀតទេ។' ) );
		return true;
	}

	if ( ! preg_match( '/^\/start(?:@([A-Za-z0-9_]+))? ([A-Za-z0-9]{24})$/D', $text, $m ) ) { return false; }
	if ( '' !== $m[1] && 0 !== strcasecmp( $m[1], mbap_tg_bot() ) ) { return false; }
	$code = get_transient( 'mbap_tgl_' . $m[2] );
	if ( ! is_array( $code ) ) { return false; }
	list( $do, $user_id ) = $code;

	if ( 'link' === $do && $private ) {
		delete_transient( 'mbap_tgl_' . $m[2] );
		if ( ! MBP_Roles::can( 'mbp_access', $user_id ) ) { return true; }
		delete_metadata( 'user', 0, 'mbap_tg', $chat, true ); // One Telegram belongs to one man.
		update_user_meta( $user_id, 'mbap_tg', $chat );
		mbap_tg_api( 'sendMessage', array( 'chat_id' => $chat, 'text' => "បានភ្ជាប់ហើយ ✅\nអ្នកនឹងទទួលដំណឹងនៅទីនេះ ពេលការអានផ្ទាល់ចាប់ផ្តើម។\n\nដើម្បីឈប់ទទួល សូមផ្ញើ /stop" ) );
		return true;
	}
	if ( 'group' === $do && in_array( $type, array( 'group', 'supergroup' ), true ) ) {
		delete_transient( 'mbap_tgl_' . $m[2] );
		if ( ! MBP_Roles::can( 'mbp_roles', $user_id ) ) { return true; }
		update_option( 'mbap_tg_group', array( 'id' => $chat, 'title' => sanitize_text_field( (string) ( $message['chat']['title'] ?? '' ) ), 'bot' => mbap_tg_bot() ), false );
		mbap_tg_api( 'sendMessage', array( 'chat_id' => $chat, 'text' => "បានភ្ជាប់ក្រុមនេះហើយ ✅\nដំណឹងនឹងមកដល់ទីនេះ ពេលការអានផ្ទាល់ចាប់ផ្តើម។" ) );
		return true;
	}
	return false;
}

/* ---------- telling the men ---------- */

add_action( 'mbap_tg_live', 'mbap_tg_live', 10, 2 );
function mbap_tg_live( $id, $from ) {
	if ( ! mbap_ready() || ! mbap_tg_bot() ) { return; }
	$live = mbap_live();
	if ( ! $live || $live['id'] !== $id ) { return; } // Already over.
	$lead = get_userdata( $live['lead'] );
	$text = "📖 ការអានផ្ទាល់ចាប់ផ្តើមហើយ\n" . ( '' !== $live['title'] ? "\n" . $live['title'] : '' ) . ( $lead ? "\nដឹកនាំដោយ៖ " . $lead->display_name : '' ) . "\n\nសូមចុចខាងក្រោម ដើម្បីចូលរួមជាមួយបងប្អូន។";
	$send = function ( $chat ) use ( $text ) {
		return mbap_tg_api( 'sendMessage', array( 'chat_id' => $chat, 'text' => $text, 'reply_markup' => array( 'inline_keyboard' => array( array( array( 'text' => 'ចូលរួមឥឡូវនេះ', 'url' => add_query_arg( 'live', '1', mbap_url() ) ) ) ) ) ) );
	};

	$group = 0 === (int) $from ? mbap_tg_group() : null;
	if ( $group ) {
		list( $code, $data ) = $send( $group['id'] );
		if ( ! empty( $data['parameters']['migrate_to_chat_id'] ) ) {
			$group['id'] = (string) $data['parameters']['migrate_to_chat_id'];
			update_option( 'mbap_tg_group', $group, false );
			$send( $group['id'] );
		} elseif ( 403 === $code ) {
			delete_option( 'mbap_tg_group' ); // The bot was taken out of the group.
		}
	}

	$users = get_users( mbap_tg_query( array( 'number' => MBAP_TG_BATCH, 'offset' => (int) $from ) ) );
	$lost = 0;
	$gone = 0;
	foreach ( $users as $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id === $live['lead'] || ! MBP_Roles::can( 'mbp_access', $user_id ) || ! in_array( 'live', mbap_push_prefs( $user_id ), true ) ) { continue; }
		list( $code ) = $send( mbap_tg_chat( $user_id ) );
		if ( 403 === $code && delete_user_meta( $user_id, 'mbap_tg' ) && '' === (string) get_user_meta( $user_id, 'mbp_tg', true ) ) { $gone++; } // He blocked the bot.
		if ( 0 === $code && ++$lost >= 3 ) { return; } // Telegram cannot be reached.
	}
	if ( MBAP_TG_BATCH === count( $users ) ) {
		wp_schedule_single_event( time(), 'mbap_tg_live', array( $id, (int) $from + MBAP_TG_BATCH - $gone ) );
	}
}

/* ---------- the card on the "App and notifications" screen ---------- */

function mbap_tg_button( $do, $label, $class, $new = false ) {
	return '<form method="post" action="' . esc_url( MBP_Page::url( 'app' ) ) . '"' . ( $new ? ' target="_blank"' : '' ) . '><input type="hidden" name="mbap_nonce" value="' . esc_attr( wp_create_nonce( 'mbap_tg' ) ) . '"><button name="mbap_tg" value="' . esc_attr( $do ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
}

function mbap_tg_card() {
	$bot = mbap_tg_bot();
	if ( ! $bot ) { return; }
	$me = get_current_user_id();
	$own = '' !== (string) get_user_meta( $me, 'mbap_tg', true );
	echo '<section class="mb-card"><h2>ដំណឹងតាម Telegram</h2>';
	if ( mbap_tg_chat( $me ) ) {
		echo '<p>បានភ្ជាប់ហើយ។ @' . esc_html( $bot ) . ' នឹងផ្ញើដំណឹងទៅ Telegram របស់អ្នក ពេលការអានផ្ទាល់ចាប់ផ្តើម។</p>';
		echo $own ? '<div class="mb-actions">' . mbap_tg_button( 'unlink', 'ឈប់ទទួលតាម Telegram', 'mb-link' ) . '</div>' : '<p class="mb-meta">ដើម្បីបិទ សូមដោះសញ្ញាធីក «ពេលការអានផ្ទាល់ចាប់ផ្តើម» ខាងលើ។</p>'; // Escaped in mbap_tg_button().
	} else {
		echo '<p>ទទួលដំណឹងក្នុង Telegram ពេលការអានផ្ទាល់ចាប់ផ្តើម។ សូមចុចប៊ូតុង រួចចុច Start ពេល @' . esc_html( $bot ) . ' បើក។</p><div class="mb-actions">' . mbap_tg_button( 'link', 'ភ្ជាប់ Telegram របស់ខ្ញុំ', 'mb-btn mb-btn-small', true ) . '</div>';
	}
	if ( MBP_Roles::can( 'mbp_roles' ) ) {
		$group = mbap_tg_group();
		echo '<h3>ក្រុម Telegram</h3>';
		if ( $group ) {
			echo '<p>ដំណឹងក៏ផ្ញើទៅក្រុម «' . esc_html( $group['title'] ) . '» ដែរ។</p><div class="mb-actions">' . mbap_tg_button( 'ungroup', 'ឈប់ផ្ញើទៅក្រុម', 'mb-link' ) . '</div>';
		} else {
			echo '<p>ផ្ញើដំណឹងទៅក្រុមបុរសទាំងមូល។ សូមចុចប៊ូតុង រួចជ្រើសរើសក្រុមរបស់អ្នក។</p><div class="mb-actions">' . mbap_tg_button( 'group', 'ភ្ជាប់ក្រុម Telegram', 'mb-btn mb-btn-small mb-btn-quiet', true ) . '</div>';
		}
		echo '<p class="mb-meta">' . esc_html( 'បងប្អូនដែលបានភ្ជាប់ Telegram៖ ' . count( get_users( mbap_tg_query( array( 'number' => 1000 ) ) ) ) . ' នាក់' ) . '</p>';
	}
	echo '</section>';
}
