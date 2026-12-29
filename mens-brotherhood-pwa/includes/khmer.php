<?php
/**
 * The app speaks Khmer. The portal's own English texts are translated here, inside the app only; the web page does not change.
 * To change a word, change the text on the right.
 */
defined( 'ABSPATH' ) || exit;

function mbap_words() {
	static $words = null;
	if ( null === $words ) { $words = require MBAP_DIR . 'includes/khmer-words.php'; }
	return $words;
}

add_filter( 'gettext_mens-brotherhood', function ( $out, $text ) {
	return null === mbap_route() ? $out : ( mbap_words()[ $text ] ?? $out );
}, 10, 2 );
add_filter( 'ngettext_mens-brotherhood', function ( $out, $one ) {
	return null === mbap_route() ? $out : ( mbap_words()[ $one ] ?? $out );
}, 10, 2 );

/** Month and day names. */
function mbap_km_date( $text ) {
	return strtr( $text, array(
		'Jan' => 'មករា', 'Feb' => 'កុម្ភៈ', 'Mar' => 'មីនា', 'Apr' => 'មេសា', 'May' => 'ឧសភា', 'Jun' => 'មិថុនា', 'Jul' => 'កក្កដា', 'Aug' => 'សីហា', 'Sep' => 'កញ្ញា', 'Oct' => 'តុលា', 'Nov' => 'វិច្ឆិកា', 'Dec' => 'ធ្នូ',
		'Mon' => 'ចន្ទ', 'Tue' => 'អង្គារ', 'Wed' => 'ពុធ', 'Thu' => 'ព្រហស្បតិ៍', 'Fri' => 'សុក្រ', 'Sat' => 'សៅរ៍', 'Sun' => 'អាទិត្យ',
	) );
}
add_filter( 'wp_date', function ( $date, $format ) {
	return null === mbap_route() || ! in_array( $format, array( 'M', 'M Y', 'j M Y', 'j M Y, H:i', 'D j M Y, H:i' ), true ) ? $date : mbap_km_date( $date );
}, 10, 2 );

/** Places where the portal writes Khmer and English side by side: the English half is left out. */
function mbap_km( $html ) {
	$html = strtr( $html, array(
		' <small>Brotherhood Reading Room</small>' => '',
		'<p>We are not alone. We are brothers, learning together, growing together, and strengthening one another in God’s wisdom.</p>' => '',
		'<span lang="km">បន្ទប់អាន</span> បន្ទប់អាន' => '<span lang="km">បន្ទប់អាន</span>',
		'បន្ទប់អាន បន្ទប់អាន' => 'បន្ទប់អាន',
		' <small>គណៈកម្មាការ</small>' => '',
		'</span> Open camera' => '</span>', '</span> Take photo' => '</span>', '</span> Retake' => '</span>', '</span> Choose photo' => '</span>',
		' <small>Your face photo</small>' => '', '</span> Only the committee and members can see it.' => '</span>',
		'<small>I am signing up as</small>' => '', '<small>Member</small>' => '', '<small>Committee</small>' => '',
		'<small>Full name</small>' => '', '<small>Age</small>' => '', '<small>Profession</small>' => '', '<small>Place</small>' => '', '<small>Interest</small>' => '', '<small>Which group?</small>' => '',
		'<small>Phone number or email</small>' => '', '<small>New password, 8 or more characters</small>' => '<small>យ៉ាងតិច ៨ តួ</small>',
		'</span> Sign Up</button>' => '</span></button>', '</span> Enter</button>' => '</span></button>',
		' I am 18 or older and agree that my photo is sent to OpenAI to make a cartoon of me. I can take this back at any time in Profile.' => ' ខ្ញុំអាចដកការយល់ព្រមនេះវិញបានគ្រប់ពេល ក្នុងប្រវត្តិរូប។',
		'<p>Join the brotherhood. It takes one minute.</p>' => '<p>ចំណាយពេលតែមួយនាទីប៉ុណ្ណោះ។</p>',
		'<br>Sign-up is closed at the moment.' => '',
		'</span> Already a member? ' => '</span> ', '">Sign in</a>' => '">ចូលគណនី</a>',
		"<p>Your site account is not part of the Men's Brotherhood yet. Fill in this form to join.</p>" => '<p>គណនីរបស់អ្នកមិនទាន់ជាសមាជិកនៅឡើយទេ។ សូមបំពេញទម្រង់នេះដើម្បីចូលរួម។</p>',
		"Your site account is not part of the Men's Brotherhood, and sign-up is closed at the moment." => 'គណនីរបស់អ្នកមិនទាន់ជាសមាជិកទេ ហើយការចុះឈ្មោះត្រូវបានបិទជាបណ្តោះអាសន្ន។',
		'<br>Thank you. The committee has your sign-up and will review it.' => '', '<br><strong>Keep this private link.</strong> After approval, open it to get in.' => '',
		'<p>You are approved. Choose how you will sign in.</p>' => '<p>អ្នកត្រូវបានអនុម័តហើយ។ សូមជ្រើសរើសរបៀបចូលគណនី។</p>',
		'<br>This link is no longer active. If you already chose a password, sign in.' => ' ប្រសិនបើអ្នកមានពាក្យសម្ងាត់រួចហើយ សូមចូលគណនី។',
		'ចម្លង Copy' => 'ចម្លង', 'aria-label="Link"' => 'aria-label="តំណ"', 'ស្វែងរក · Search' => 'ស្វែងរក',
		'<dt>Applying as</dt>' => '<dt>ស្នើសុំជា</dt>', '<dt>Age</dt>' => '<dt>អាយុ</dt>', '<dt>Profession</dt>' => '<dt>មុខរបរ</dt>', '<dt>Place</dt>' => '<dt>ទីកន្លែង</dt>', '<dt>Interest</dt>' => '<dt>ចំណាប់អារម្មណ៍</dt>', '<dt>Group</dt>' => '<dt>ក្រុម</dt>', '<dt>Phone</dt>' => '<dt>ទូរសព្ទ</dt>', '<dt>Reason</dt>' => '<dt>មូលហេតុ</dt>',
		'គណៈកម្មាការ · Committee' => 'គណៈកម្មាការ',
	) );
	// Under "My character": the Khmer line is followed by the same line in English.
	return preg_replace( '~(<p role="status"><strong lang="km">[^<]*</strong>)<br>[^<]*~', '$1', $html );
}
