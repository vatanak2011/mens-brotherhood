<?php
/** The app window. Runs inside mbap_app(). */
defined( 'ABSPATH' ) || exit;

$member = mbap_member();
$asked = sanitize_key( (string) get_query_var( 'mbp' ) );
$mine = isset( mbap_views()[ $asked ] ) ? $asked : '';
if ( $mine && ! $member ) {
	set_query_var( 'mbp', 'login' ); // Our screens are for members: everyone else gets the portal's own gate.
	$mine = '';
}
list( $module, $view, $tpl ) = MBP_Page::resolve();
$open = $module || $mine;
$user = get_current_user_id();
$config = array(
	'member' => $member,
	'uid' => $member ? mbap_uid( $user ) : '',
	'build' => mbap_build(),
	'stamp' => $member ? mbap_stamp() : '',
	'live' => $member && (bool) mbap_live(),
	'lead' => $member && MBP_Roles::is_committee(),
	'room' => MBP_URL . 'assets/room/',
	'v' => MBP_VERSION,
	'base' => mbap_path(),
	'nonce' => $member ? wp_create_nonce( 'mbap' ) : '',
	'marks' => $member ? array_keys( mbap_marks( $user ) ) : array(),
	'book' => $member && MBP_Book::open() ? MBP_Book::open()['id'] : 'text',
	'icon' => mbap_asset( 'icons/icon-192.png' ),
	'vapid' => $member && 'app' === $mine ? mbap_push_public() : '',
);
$calm = '1' === get_user_meta( $user, 'mbp_calm', true );
?><!doctype html>
<html lang="km"><head><meta charset="utf-8">
<title>New Life Men · បុរសជីវិតថ្មី</title>
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="description" content="A Christian brotherhood where men grow together through God's Word, wisdom, fellowship, mentorship, and personal development.">
<meta name="theme-color" content="#070b24">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="New Life Men">
<meta name="apple-mobile-web-app-status-bar-style" content="black">
<meta name="format-detection" content="telephone=no">
<link rel="manifest" href="<?php echo esc_url( mbap_path( 'manifest' ) ); ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url( mbap_asset( 'icons/favicon-32.png' ) ); ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?php echo esc_url( mbap_asset( 'icons/apple-touch-icon.png' ) ); ?>">
<?php foreach ( require MBAP_DIR . 'splash-list.php' as $s ) : list( $w, $h, $r ) = $s; ?>
<link rel="apple-touch-startup-image" media="screen and (device-width:<?php echo (int) $w; ?>px) and (device-height:<?php echo (int) $h; ?>px) and (-webkit-device-pixel-ratio:<?php echo (int) $r; ?>) and (orientation:portrait)" href="<?php echo esc_url( mbap_asset( 'splash/' . $w * $r . 'x' . $h * $r . '.png' ) ); ?>">
<?php endforeach; ?>
<style>html{background:#050716}#mbap-boot{position:fixed;inset:0;z-index:200;display:grid;place-content:center;justify-items:center;gap:18px;background:#0a1238;color:#dfe8ff;font:600 17px/1.5 system-ui,sans-serif;transition:opacity .3s;animation:mbap-boot 0s 5s forwards}@keyframes mbap-boot{to{visibility:hidden}}#mbap-boot img{width:min(66vw,280px);height:auto}#mbap-boot.is-done{opacity:0;pointer-events:none}</style>
<noscript><style>#mbap-boot{display:none}</style></noscript>
<?php mbap_print( wp_styles() ); ?>
<link rel="stylesheet" href="<?php echo esc_url( mbap_fresh( mbap_asset( 'app.css' ) ) ); ?>">
<?php if ( $member ) : ?><link rel="stylesheet" href="<?php echo esc_url( mbap_fresh( mbap_asset( 'live.css' ) ) ); ?>"><link rel="stylesheet" href="<?php echo esc_url( mbap_fresh( mbap_asset( 'book.css' ) ) ); ?>"><?php endif; ?>
</head><body class="mbap-body mbp-page<?php echo $member ? ' is-member' : ''; ?>">
<?php if ( ! $asked && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) : ?><div id="mbap-boot" aria-hidden="true"><img src="<?php echo esc_url( mbap_asset( 'icons/logo.png' ) ); ?>" width="1005" height="303" alt=""></div><?php endif; ?>
<?php ob_start( 'mbap_km' ); ?><div id="mbp" class="mbp-with-hero mbx mbap<?php echo $calm ? ' is-calm' : ''; ?>">
<?php
if ( $member ) {
	MBP_Room::render();
	list( , , $pages ) = MBP_Room::book();
	echo '<div class="mbap-front">';
	if ( ! $open && ( MBP_Page::message() || MBP_Actions::$error ) ) { echo '<div class="mbap-toast">'; MBP_Page::part( '_message' ); echo '</div>'; }
	mbap_today_card( $pages, mbap_marks( $user ), MBP_Page::url( 'bible' ) );
	echo '</div><nav class="mbap-tabs" aria-label="ម៉ឺនុយមេ"><a class="mbap-brand" data-tab="room" href="' . esc_url( mbap_url() ) . '" tabindex="-1" aria-hidden="true"><img src="' . esc_url( mbap_asset( 'icons/logo.png' ) ) . '" width="1005" height="303" alt=""></a>';
	$now = $mine ? $mine : $view;
	$known = array_merge( ...array_values( array_column( mbap_tabs(), 2 ) ) );
	if ( $open && ! in_array( $now, $known, true ) ) { $now = 'home'; } // A section added to the portal later.
	foreach ( mbap_tabs() as $key => $tab ) {
		echo '<a class="mbap-tab" data-tab="' . esc_attr( $key ) . '" data-views="' . esc_attr( implode( ' ', $tab[2] ) ) . '" href="' . esc_url( $tab[1] ? MBP_Page::url( $tab[1] ) : mbap_url() ) . '"' . ( in_array( $now, $tab[2], true ) ? ' aria-current="page"' : '' ) . '>' . mbap_icon( $tab[3] ) . '<span><i>' . str_replace( ' ', '</i> <i>', esc_html( $tab[0] ) ) . '</i></span></a>';
	}
	echo '</nav>';
} else {
	mbap_welcome();
}
?>
<dialog class="mbx-drawer<?php echo $member ? ' is-still is-wide' : ( empty( $_POST ) ? ' is-holo' : ' is-still is-holo' ); ?>"<?php echo $open ? ' open' : ''; ?> aria-labelledby="mbx-title" data-home="<?php echo esc_url( MBP_Page::url() ); ?>"><div class="mbx-in"><?php
if ( $open || $member ) { echo mbap_workspace( $module, $view, $tpl, $mine ); } // Markup of the portal and of views.php.
?></div></dialog>
</div><?php ob_end_flush(); ?>
<script>window.MBAP=<?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;</script>
<script src="<?php echo esc_url( mbap_fresh( mbap_asset( 'app.js' ) ) ); ?>"></script>
<?php mbap_print( wp_scripts() ); ?>
<?php if ( $member ) : ?><script src="<?php echo esc_url( mbap_fresh( mbap_asset( 'live.js' ) ) ); ?>"></script><?php endif; ?>
<?php mbap_delete_script(); ?>
</body></html>
