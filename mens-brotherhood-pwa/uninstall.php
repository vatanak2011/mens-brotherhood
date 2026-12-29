<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
foreach ( array( 'mbap_vapid', 'mbap_read_day', 'mbap_live', 'mbap_voice' ) as $mbap_option ) { delete_option( $mbap_option ); }
foreach ( array( 'mbap_subs', 'mbap_push', 'mbap_last', 'mbap_marks', 'mbap_unmarks', 'mbap_in', 'mbap_hand' ) as $mbap_meta ) { delete_metadata( 'user', 0, $mbap_meta, '', true ); }
delete_metadata( 'post', 0, '_mbap_reminded', '', true );
