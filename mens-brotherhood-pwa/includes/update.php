<?php
/**
 * Updates from GitHub. WordPress asks about twice a day whether there is a newer version, and shows it on the Plugins
 * page like any other update. Nothing is installed until the administrator presses "Update now".
 */
defined( 'ABSPATH' ) || exit;

const MBAP_REPO = 'https://raw.githubusercontent.com/vatanak2011/mens-brotherhood/main/';
const MBAP_FILE = 'mens-brotherhood-pwa/mens-brotherhood-pwa.php';

/** What the repository offers, or null. Only files from this one repository are accepted. */
function mbap_offer() {
	static $offer = false;
	if ( false !== $offer ) { return $offer; }
	$offer = null;
	$r = wp_remote_get( MBAP_REPO . 'update.json', array( 'timeout' => 8, 'redirection' => 0 ) );
	$d = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
	if ( is_array( $d ) && preg_match( '/^\d+\.\d+\.\d+$/D', (string) ( $d['version'] ?? '' ) ) && preg_match( '/^[a-f0-9]{64}$/D', (string) ( $d['sha256'] ?? '' ) ) ) {
		$offer = array( 'version' => $d['version'], 'sha256' => $d['sha256'], 'package' => MBAP_REPO . 'dist/mens-brotherhood-pwa-' . $d['version'] . '.zip', 'news' => array_slice( array_filter( (array) ( $d['news'] ?? array() ), 'is_string' ), 0, 20 ) );
	}
	return $offer;
}

add_filter( 'update_plugins_github.com', function ( $update, $data, $file ) {
	$offer = MBAP_FILE === $file ? mbap_offer() : null;
	return ! $offer ? $update : array( 'slug' => 'mens-brotherhood-pwa', 'version' => $offer['version'], 'url' => 'https://github.com/vatanak2011/mens-brotherhood', 'package' => $offer['package'], 'requires_php' => '7.4' );
}, 10, 3 );

/** "View version details" on the Plugins page. */
add_filter( 'plugins_api', function ( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || 'mens-brotherhood-pwa' !== ( $args->slug ?? '' ) ) { return $result; }
	$offer = mbap_offer();
	if ( ! $offer ) { return $result; }
	return (object) array( 'name' => 'New Life Men app', 'slug' => 'mens-brotherhood-pwa', 'version' => $offer['version'], 'author' => 'VBridge Language', 'homepage' => 'https://github.com/vatanak2011/mens-brotherhood', 'download_link' => $offer['package'], 'external' => true,
		'sections' => array( 'changelog' => '<h4>' . esc_html( $offer['version'] ) . '</h4><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $offer['news'] ) ) . '</li></ul>' ) );
}, 10, 3 );

/** The downloaded file must be exactly the one that was announced. A damaged or swapped file is not installed. */
add_filter( 'upgrader_pre_download', function ( $reply, $package ) {
	if ( false !== $reply || 0 !== strpos( (string) $package, MBAP_REPO ) ) { return $reply; }
	$offer = mbap_offer();
	$file = $offer && $offer['package'] === $package ? download_url( $package, 60 ) : new WP_Error( 'mbap', 'The update could not be read from GitHub. Please try again in a few minutes.' );
	if ( is_wp_error( $file ) ) { return $file; }
	if ( ! hash_equals( $offer['sha256'], hash_file( 'sha256', $file ) ) ) {
		wp_delete_file( $file );
		return new WP_Error( 'mbap', 'The update file is not complete. Nothing was changed. Please try again in a few minutes.' );
	}
	return $file;
}, 10, 2 );
