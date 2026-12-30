<?php
/**
 * "Delete account" beside "Remove" on the Brothers page, for site administrators only.
 * Remove (from the portal) takes a man off the list and keeps his account. This deletes the account itself, for good.
 */
defined( 'ABSPATH' ) || exit;

function mbap_can_delete() { return is_user_logged_in() && current_user_can( 'manage_options' ) && current_user_can( 'delete_users' ); }

/** '' when this account may be deleted here, otherwise the reason why not. */
function mbap_delete_block( $id ) {
	$user = $id > 0 ? get_userdata( $id ) : false;
	if ( ! $user ) { return 'gone'; }
	if ( (int) $user->ID === get_current_user_id() || user_can( $user, 'manage_options' ) || ! current_user_can( 'delete_user', $user->ID ) ) { return 'admin'; }
	$roles = array_values( (array) $user->roles );
	if ( ! $roles ) { return 'other'; }
	// The other systems on the site use the same accounts: a teacher or a staff member is never deleted from here.
	foreach ( $roles as $role ) { if ( 0 !== strpos( $role, 'mbp_' ) ) { return 'other'; } }
	return '';
}

add_action( 'template_redirect', 'mbap_delete_member', 0 );
function mbap_delete_member() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['mbap_delete'] ) || ! mbap_ready() ) { return; }
	$nonce = isset( $_POST['mbap_nonce'] ) && is_string( $_POST['mbap_nonce'] ) ? $_POST['mbap_nonce'] : '';
	if ( ! mbap_can_delete() || ! wp_verify_nonce( $nonce, 'mbap_delete' ) ) {
		$say = 'denied';
	} else {
		$id = is_scalar( $_POST['mbap_delete'] ) ? absint( $_POST['mbap_delete'] ) : 0;
		$say = mbap_delete_block( $id );
		if ( ! $say ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			$say = wp_delete_user( $id ) ? 'done' : 'failed';
		}
	}
	wp_safe_redirect( add_query_arg( 'mbap_said', $say, MBP_Page::url( 'members' ) ) );
	exit;
}

/** Adds the button to every card that has the portal's own Remove button, also when the list is loaded later. */
function mbap_delete_script() {
	if ( ! mbap_ready() || ! mbap_can_delete() || ( null === mbap_route() && ! MBP_Page::is_page() ) ) { return; }
	$km = null !== mbap_route();
	$words = $km ? array(
		'button' => 'លុបគណនី',
		'ask' => 'លុបគណនីរបស់ %s ជារៀងរហូត? អ្វីដែលគាត់បានបង្ហោះក៏អាចត្រូវលុបដែរ។ មិនអាចយកមកវិញបានទេ។',
		'done' => 'គណនីត្រូវបានលុប។',
		'gone' => 'រកគណនីនេះមិនឃើញទេ។ ប្រហែលជាបានលុបរួចហើយ។',
		'admin' => 'គណនីអ្នកគ្រប់គ្រង ឬគណនីរបស់អ្នកផ្ទាល់ មិនអាចលុបនៅទីនេះបានទេ។',
		'other' => 'មិនបានលុបទេ៖ គណនីនេះប្រើក្នុងប្រព័ន្ធផ្សេងទៀតរបស់គេហទំព័រ។ សូមប្រើ «ដកចេញ» ជំនួសវិញ។',
		'denied' => 'មិនបានលុបទេ។ សូមបើកទំព័រនេះម្តងទៀត រួចសាកល្បងឡើងវិញ។',
		'failed' => 'មិនអាចលុបគណនីនេះបានទេ។',
	) : array(
		'button' => 'Delete account',
		'ask' => 'Delete the account of %s for good? What he posted may be deleted too. This cannot be undone.',
		'done' => 'The account was deleted.',
		'gone' => 'That account was not found. It may already be deleted.',
		'admin' => 'An administrator, or your own account, cannot be deleted here.',
		'other' => 'Not deleted: this account is also used by another system on the site. Use Remove instead.',
		'denied' => 'Not deleted. Open this page again and retry.',
		'failed' => 'This account could not be deleted.',
	);
	$said = isset( $_GET['mbap_said'] ) && is_string( $_GET['mbap_said'] ) ? sanitize_key( $_GET['mbap_said'] ) : '';
	$data = array( 'url' => MBP_Page::url( 'members' ), 'nonce' => wp_create_nonce( 'mbap_delete' ), 'words' => $words, 'said' => in_array( $said, array( 'button', 'ask' ), true ) ? '' : ( $words[ $said ] ?? '' ) );
	?>
<style>#mbp .mbap-delete button{color:#ff9d9d}</style>
<script>(function(){var D=<?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?>,box=document.getElementById('mbp');if(!box)return;
function field(f,n,v){var i=document.createElement('input');i.type='hidden';i.name=n;i.value=v;f.appendChild(i)}
function add(){
box.querySelectorAll('input[name="mbp_action"][value="remove"]').forEach(function(i){
var from=i.form,id=from&&from.querySelector('[name="mbp_id"]');if(!id||from.dataset.mbapDelete)return;from.dataset.mbapDelete='1';
var pick=(from.closest('.mbq')||from.parentNode).querySelector('select[aria-label]'),title=(from.closest('.mbq')||from).querySelector('h2,h3,h4,strong');
var name=title?title.textContent.trim():pick?pick.getAttribute('aria-label').replace(/^Position for /,''):'';
var f=document.createElement('form'),b=document.createElement('button');f.method='post';f.action=D.url;f.className='mbap-delete';
field(f,'mbap_delete',id.value);field(f,'mbap_nonce',D.nonce);b.className='mb-link';b.textContent=D.words.button;f.appendChild(b);
f.addEventListener('submit',function(e){e.stopPropagation();if(!confirm(D.words.ask.replace('%s',function(){return name})))e.preventDefault()});
from.after(f)});
var body=D.said&&box.querySelector('.mbx-body');if(body){var p=document.createElement('p');p.className='mb-card';p.setAttribute('role','status');p.textContent=D.said;D.said='';body.prepend(p);
try{var u=new URL(location.href);u.searchParams.delete('mbap_said');history.replaceState(history.state,'',u)}catch(e){}}}
add();new MutationObserver(add).observe(box,{childList:true,subtree:true})})();</script>
	<?php
}
add_action( 'wp_footer', 'mbap_delete_script', 99 );
