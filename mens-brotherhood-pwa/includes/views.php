<?php
/** The screens the app adds: Bible & Wisdom, My Group, App & notifications, and the welcome screen. */
defined( 'ABSPATH' ) || exit;

function mbap_views() {
	return array( 'bible' => 'ព្រះគម្ពីរ និងប្រាជ្ញា', 'group' => 'ក្រុមរបស់ខ្ញុំ', 'app' => 'កម្មវិធី និងការជូនដំណឹង' );
}

/** Tab key => label, view it opens, views that belong to it, icon. */
function mbap_tabs() {
	return array(
		'room' => array( 'បន្ទប់អាន', '', array( '', 'read' ), 'read' ),
		'bible' => array( 'ព្រះគម្ពីរ និងប្រាជ្ញា', 'bible', array( 'bible' ), 'bible' ),
		'brotherhood' => array( 'បងប្អូន', 'home', array( 'home', 'community', 'notices', 'events', 'prayer', 'talk', 'members', 'committee', 'signup', 'approvals', 'register', 'alerts' ), 'members' ),
		'group' => array( 'ក្រុមខ្ញុំ', 'group', array( 'group' ), 'group' ),
		'profile' => array( 'ប្រវត្តិរូប', 'profile', array( 'profile', 'settings', 'app' ), 'profile' ),
	);
}

function mbap_icon( $name ) {
	$own = array(
		'bible' => '<path d="M5 4.500A1.500 1.500 0 0 1 6.500 3H19v18H6.500A1.500 1.500 0 0 1 5 19.500zM5 18h14M12 6.500v7M9.500 9h5"/>',
		'group' => '<circle cx="12" cy="7.500" r="3"/><circle cx="5" cy="10" r="2.200"/><circle cx="19" cy="10" r="2.200"/><path d="M6.500 20c0-3.500 2.300-6 5.500-6s5.500 2.500 5.500 6M1.500 18c0-2.500 1.300-4 3.500-4M22.500 18c0-2.500-1.300-4-3.500-4"/>',
		'app' => '<rect x="6.500" y="2.500" width="11" height="19" rx="2.500"/><path d="M12 7v6M9.500 10.800 12 13.300l2.500-2.500M10.500 18.500h3"/>',
		'mark' => '<path d="M6.500 3.500h11v17L12 16l-5.500 4.500z"/>',
	);
	return isset( $own[ $name ] ) ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $own[ $name ] . '</svg>' : MBP_Page::icon( $name );
}

/** Which page of the text book is today's reading: the book is read through, one page a day. */
function mbap_today( $count ) {
	if ( ! $count ) { return 0; }
	$day = (int) ( new DateTime( 'now', MBP_Store::tz() ) )->format( 'z' );
	return $day % $count + 1;
}

/** The Bible reference on a page, or its first words. */
function mbap_ref( $html ) {
	if ( preg_match( '~<cite>(.*?)</cite>~s', $html, $m ) ) {
		return trim( preg_replace( '/,\s*[^,]*(Bible|Version)\s*$/u', '', html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) ) );
	}
	return wp_trim_words( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES ), 7, '…' );
}

function mbap_mark_button( $book, $page, $marks ) {
	$on = isset( $marks[ $book . ':' . $page ] );
	return '<button type="button" class="mb-btn mb-btn-small mb-btn-quiet mbap-mark" data-mark="' . esc_attr( $book . ':' . $page ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">' . mbap_icon( 'mark' ) . '<span>' . ( $on ? 'បានចំណាំ' : 'ចំណាំ' ) . '</span></button>';
}

function mbap_today_card( $pages, $marks, $link = '' ) {
	$n = mbap_today( count( $pages ) );
	if ( ! $n ) { return; }
	echo '<article class="mb-card mbap-today"><p class="mbap-kicker">ការអានថ្ងៃនេះ</p><div class="mbap-verse">' . $pages[ $n - 1 ][1] . '</div><div class="mb-actions">'; // Escaped by MBP_Room::book().
	if ( $link ) {
		echo '<a class="mb-btn mb-btn-small" href="' . esc_url( $link ) . '">ព្រះគម្ពីរ និងប្រាជ្ញា</a>';
	} elseif ( ! MBP_Book::open() ) {
		echo '<a class="mb-btn mb-btn-small" data-full href="' . esc_url( add_query_arg( 'read', $n, mbap_url() ) ) . '">បើកក្នុងសៀវភៅ</a>';
	}
	echo mbap_mark_button( 'text', $n, $marks ) . '</div></article>';
}

function mbap_view_bible() {
	list( $title, , $pages ) = MBP_Room::book();
	$marks = mbap_marks( get_current_user_id() );
	$pdf = MBP_Book::open();
	mbap_today_card( $pages, $marks );
	echo '<section><h2>ចំណាំរបស់ខ្ញុំ</h2>';
	$rows = '';
	foreach ( array_keys( $marks ) as $key ) {
		list( $book, $n ) = explode( ':', $key );
		$n = (int) $n;
		if ( 'text' === $book && isset( $pages[ $n - 1 ] ) ) {
			$rows .= '<li><a href="#mbap-p' . $n . '" data-open>' . mbap_icon( 'mark' ) . '<span>' . esc_html( mbap_ref( $pages[ $n - 1 ][1] ) ) . '</span></a></li>';
		} elseif ( $pdf && $pdf['id'] === $book && $n <= $pdf['count'] ) {
			$rows .= '<li><a data-full href="' . esc_url( add_query_arg( 'read', $n, mbap_url() ) ) . '">' . mbap_icon( 'mark' ) . '<span>' . esc_html( $pdf['title'] . ' ទំព័រ ' . $n ) . '</span></a></li>';
		}
	}
	echo $rows ? '<ul class="mbap-marks">' . $rows . '</ul>' : '<p class="mb-empty">មិនទាន់មានចំណាំទេ។ សូមចុច «ចំណាំ» លើការអាន ដើម្បីរក្សាទុកនៅទីនេះ។</p>'; // Escaped above.
	echo '</section><section><h2>' . esc_html( $title ) . '</h2><p class="mb-meta mbap-gap">បានរក្សាទុកក្នុងឧបករណ៍នេះ អាចអានបានដោយគ្មានអ៊ីនធឺណិត។</p>';
	$chapter = null;
	foreach ( $pages as $i => $page ) {
		if ( $page[0] !== $chapter ) {
			$chapter = $page[0];
			if ( '' !== $chapter ) { echo '<h3 class="mbap-chapter">' . esc_html( $chapter ) . '</h3>'; }
		}
		$n = $i + 1;
		echo '<details class="mb-card mbap-read" id="mbap-p' . (int) $n . '"><summary><span>' . esc_html( mbap_ref( $page[1] ) ) . '</span></summary><div class="mbap-verse">' . preg_replace( '~<h4>.*?</h4>~s', '', $page[1] ) . '</div><div class="mb-actions">';
		if ( ! $pdf ) { echo '<a class="mb-btn mb-btn-small" data-full href="' . esc_url( add_query_arg( 'read', $n, mbap_url() ) ) . '">បើកក្នុងសៀវភៅ</a>'; }
		echo mbap_mark_button( 'text', $n, $marks ) . '</div></details>';
	}
	echo '</section>';
}

/** Saves the man's own choice of group. Only his own account, and only a group from the committee's list. */
function mbap_choose_group() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['mbap_group'] ) || ! mbap_member() ) { return; }
	$nonce = isset( $_POST['mbap_nonce'] ) && is_string( $_POST['mbap_nonce'] ) ? $_POST['mbap_nonce'] : '';
	$group = is_string( $_POST['mbap_group'] ) ? sanitize_text_field( wp_unslash( $_POST['mbap_group'] ) ) : '';
	$ok = wp_verify_nonce( $nonce, 'mbap_group' ) && in_array( $group, MBP_Page::groups(), true );
	if ( $ok ) { update_user_meta( get_current_user_id(), 'mbp_group', wp_slash( $group ) ); }
	wp_safe_redirect( MBP_Page::url( 'group', $ok ? array( 'mbp_msg' => 'saved' ) : array() ) );
	exit;
}

function mbap_group_form( $now ) {
	echo '<form method="post" action="' . esc_url( MBP_Page::url( 'group' ) ) . '" class="mb-stack mbap-gap"><input type="hidden" name="mbap_nonce" value="' . esc_attr( wp_create_nonce( 'mbap_group' ) ) . '"><label>ក្រុម<select name="mbap_group">';
	foreach ( MBP_Page::groups() as $group ) { echo '<option value="' . esc_attr( $group ) . '"' . selected( $group, $now, false ) . '>' . esc_html( MBP_Page::group_name( $group ) ) . '</option>'; }
	echo '</select></label><div><button class="mb-btn mb-btn-small">រក្សាទុកក្រុម</button></div></form>';
}

function mbap_view_group() {
	$me = get_current_user_id();
	$group = (string) get_user_meta( $me, 'mbp_group', true );
	if ( '' === $group ) {
		echo '<section class="mb-card"><h2>ជ្រើសរើសក្រុមរបស់អ្នក</h2><p>អ្នកមិនទាន់នៅក្នុងក្រុមណាមួយទេ។ សូមជ្រើសរើសក្រុមដែលអ្នកចង់ចូលរួម។</p>';
		mbap_group_form( '' );
		echo '</section>';
	} else {
		// A man who hides his group in the reading room is not listed here either.
		$men = array_filter( MBP_Store::members(), function ( $user ) use ( $group, $me ) {
			return $group === (string) get_user_meta( $user->ID, 'mbp_group', true ) && ( $user->ID === $me || '1' !== get_user_meta( $user->ID, 'mbp_hide_group', true ) );
		} );
		$names = array_values( array_filter( array_map( 'trim', explode( '|', $group ) ) ) );
		echo '<section class="mb-card mbap-group"><p class="mbap-kicker">ក្រុមរបស់ខ្ញុំ</p><h2><span lang="km">' . esc_html( $names[0] ?? $group ) . '</span>' . ( isset( $names[1] ) ? ' <small>' . esc_html( $names[1] ) . '</small>' : '' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( _n( '%d brother', '%d brothers', count( $men ), 'mens-brotherhood' ), count( $men ) ) ) . '</p><div class="mb-actions"><a class="mb-btn mb-btn-small" href="' . esc_url( MBP_Page::url( 'talk' ) ) . '">ការពិភាក្សា</a><a class="mb-btn mb-btn-small mb-btn-quiet" href="' . esc_url( MBP_Page::url( 'prayer' ) ) . '">សំណូមពរអធិស្ឋាន</a></div>';
		echo '<details><summary>ប្តូរក្រុម</summary>';
		mbap_group_form( $group );
		echo '</details></section><section><h2>បងប្អូនក្នុងក្រុមនេះ</h2>';
		if ( $men ) {
			echo '<ul class="mb-people">';
			foreach ( $men as $user ) { MBP_Page::person( $user ); }
			echo '</ul>';
		} else {
			echo '<p class="mb-empty">មិនទាន់មាននរណាម្នាក់ក្នុងក្រុមនេះទេ។</p>';
		}
		echo '</section>';
	}
	echo '<section><h2>កម្មវិធីខាងមុខ</h2>';
	$events = MBP_Store::events( false, 3 );
	foreach ( $events as $event ) { MBP_Page::part( '_event', array( 'event' => $event, 'back' => 'events', 'past' => false ) ); }
	if ( ! $events ) { echo '<p class="mb-empty">មិនទាន់មានកម្មវិធីទេ។</p>'; }
	echo '</section>';
}

function mbap_view_app() {
	$on = mbap_push_prefs( get_current_user_id() );
	echo '<section class="mb-card mbap-only-web" data-install-box><h2>ដំឡើងកម្មវិធី</h2><p>ដាក់កម្មវិធីលើអេក្រង់ទូរសព្ទ ហើយរក្សាទំនាក់ទំនងជាមួយបងប្អូនគ្រប់ទីកន្លែង។</p><div class="mb-actions"><button type="button" class="mb-btn mb-btn-small" data-install>ដំឡើងកម្មវិធី</button></div></section>';
	echo '<section class="mb-card" data-push><h2>ការជូនដំណឹង</h2><p>យើងអាចជូនដំណឹងអ្នកលើឧបករណ៍នេះ ពេលមានអ្វីថ្មី។ អ្នកជ្រើសរើសប្រភេទដំណឹងដោយខ្លួនឯង ហើយអាចបិទវិញបានគ្រប់ពេល។ អេក្រង់ចាក់សោមិនបង្ហាញខ្លឹមសារសំណូមពរអធិស្ឋាន ឬការពិភាក្សាឡើយ។</p>';
	echo '<div class="mb-actions"><button type="button" class="mb-btn mb-btn-small" data-push-on hidden>បើកការជូនដំណឹង</button><button type="button" class="mb-btn mb-btn-small mb-btn-quiet" data-push-test hidden>ផ្ញើសារសាកល្បង</button><button type="button" class="mb-link" data-push-off hidden>បិទលើឧបករណ៍នេះ</button></div><p class="mbap-say" role="status" data-push-say></p>';
	echo '<fieldset class="mbap-prefs"><legend>ជូនដំណឹងខ្ញុំអំពី</legend>';
	foreach ( mbap_push_types() as $key => $label ) {
		echo '<label class="mb-check"><input type="checkbox" data-pref value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $on, true ), true, false ) . '> <span>' . esc_html( $label ) . '</span></label>';
	}
	echo '</fieldset></section>';
	mbap_tg_card();
	echo '<section class="mb-card"><h2>អានដោយគ្មានអ៊ីនធឺណិត</h2><p>សៀវភៅ និងទំព័រដែលអ្នកបានបើក ត្រូវបានរក្សាទុកក្នុងឧបករណ៍នេះ។ ទំព័រដែលអ្នកអានដល់ និងចំណាំនឹងផ្ញើពេលមានអ៊ីនធឺណិតវិញ។ ប្រវត្តិរូប សំណូមពរអធិស្ឋាន និងការពិភាក្សាមិនត្រូវបានរក្សាទុកទេ។ ពេលចាកចេញ អ្វីៗទាំងនេះនឹងត្រូវលុប។</p><div class="mb-actions"><button type="button" class="mb-btn mb-btn-small mb-btn-quiet" data-forget>លុបការអានដែលបានរក្សាទុក</button></div><p class="mbap-say" role="status" data-forget-say></p></section>';
	echo '<p class="mb-meta">កំណែ ' . esc_html( MBAP_VERSION ) . '</p>';
}

/** The inside of the workspace, for a portal view or one of ours. */
function mbap_workspace( $module, $view, $tpl, $mine ) {
	ob_start();
	if ( $mine ) {
		echo '<div class="mbx-shell has-side">';
		MBP_Page::part( '_brand', array( 'view' => $mine ) );
		echo '<div class="mbx-main"><header class="mbx-head"><button type="button" class="mbs-icon mbs-burger" data-side="menu" aria-label="បើកម៉ឺនុយ" aria-controls="mbs" aria-expanded="false">' . MBP_Page::icon( 'menu' ) . '</button><h2 id="mbx-title" tabindex="-1">' . esc_html( mbap_views()[ $mine ] ) . '</h2><a class="mbx-close" href="' . esc_url( MBP_Page::url() ) . '" aria-label="បិទ">' . MBP_Page::icon( 'close' ) . '</a></header><div class="mbx-body">';
		MBP_Page::part( '_message' );
		call_user_func( 'mbap_view_' . $mine );
		echo '</div></div></div>';
	} else {
		MBP_Page::part( 'dashboard', array( 'module' => $module, 'view' => $view, 'tpl' => $tpl ) );
	}
	$html = ob_get_clean();
	if ( ! mbap_member() ) { return 'login' === $view && ! is_user_logged_in() ? preg_replace( '~(<h2 id="mbx-title"[^>]*>)[^<]*~', '$1ចូលគណនី', $html, 1 ) : $html; }
	$link = function ( $key ) use ( $mine ) {
		return '<a class="mbs-link" data-v="' . $key . '" title="' . esc_attr( mbap_views()[ $key ] ) . '" href="' . esc_url( MBP_Page::url( $key ) ) . '"' . ( $key === $mine ? ' aria-current="page"' : '' ) . '>' . mbap_icon( $key ) . '<span>' . esc_html( mbap_views()[ $key ] ) . '</span></a>';
	};
	$put = function ( $html, $before, $new ) {
		$at = strpos( $html, $before );
		return false === $at ? $html : substr_replace( $html, $new, $at, 0 );
	};
	$html = $put( $html, '<div class="mbs-group', $link( 'bible' ) . $link( 'group' ) );
	$html = str_replace( '<div class="mbs-end">', '<div class="mbs-end">' . $link( 'app' ), $html );
	if ( in_array( $view, array( 'profile', 'settings' ), true ) ) {
		$html = str_replace( '<div class="mbx-body">', '<div class="mbx-body"><a class="mb-card mbap-go" href="' . esc_url( MBP_Page::url( 'app' ) ) . '">' . mbap_icon( 'app' ) . '<span><strong>កម្មវិធី និងការជូនដំណឹង</strong><small>ដំឡើង ជ្រើសរើសការជូនដំណឹង អានដោយគ្មានអ៊ីនធឺណិត</small></span></a>', $html );
	}
	return $html;
}

/** First screen for someone who is not signed in, or not approved yet. */
function mbap_welcome() {
	$room = MBP_URL . 'assets/room/';
	$v = '?v=' . MBP_VERSION;
	$in = is_user_logged_in();
	$waiting = $in && MBP_Roles::PENDING === MBP_Roles::of( get_current_user_id() );
	?>
<section class="mbap-hello">
	<img class="mbap-hello-bg" src="<?php echo esc_url( $room . 'library.webp' . $v ); ?>" width="1920" height="1200" alt="" fetchpriority="high">
	<div class="mbap-hello-in">
		<h1><img class="mbap-hello-logo" src="<?php echo esc_url( mbap_asset( 'icons/logo.png' ) ); ?>" width="1005" height="303" alt="បុរសជីវិតថ្មី New Life Men"></h1>
		<p class="mbap-hello-text">លូតលាស់ជាមួយគ្នា តាមរយៈព្រះបន្ទូល ប្រាជ្ញា និងការប្រកបគ្នាជាបងប្អូន។</p>
		<div class="mbap-hello-do">
		<?php if ( $in ) : ?>
			<a class="mb-btn" href="<?php echo esc_url( MBP_Page::url( 'signup' ) ); ?>"><?php echo $waiting ? 'មើលសំណើរបស់ខ្ញុំ' : 'ចូលរួមជាមួយបងប្អូន'; ?></a>
			<a class="mb-btn mb-btn-quiet" href="<?php echo esc_url( wp_logout_url( MBP_Page::url() ) ); ?>">ចាកចេញ</a>
		<?php else : ?>
			<a class="mb-btn" href="<?php echo esc_url( MBP_Page::url( 'login' ) ); ?>">ចូលគណនី</a>
			<a class="mb-btn mb-btn-quiet" href="<?php echo esc_url( MBP_Page::url( 'signup' ) ); ?>">ចុះឈ្មោះ</a>
		<?php endif; ?>
		</div>
		<button type="button" class="mb-link mbap-only-web" data-install>ដំឡើងកម្មវិធី</button>
	</div>
	<div class="mbap-hello-men" aria-hidden="true"><img src="<?php echo esc_url( $room . 'man0.webp' . $v ); ?>" width="640" height="960" alt=""><img src="<?php echo esc_url( $room . 'man3.webp' . $v ); ?>" width="640" height="960" alt=""></div>
</section>
	<?php
}
