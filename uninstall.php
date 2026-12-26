<?php
/**
 * Uninstall cleanup for wp-minimal-style (استایل مینیمال وردپرس).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wms_settings' );
delete_option( 'wms_version' );
delete_option( 'wms_security_log' );
delete_option( 'wms_sec_lockouts' );
