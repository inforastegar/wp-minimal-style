<?php
/**
 * Plugin Name:       استایل مینیمال وردپرس
 * Description:       بازطراحی کامل، مینیمال و یکپارچه پیشخوان وردپرس، ووکامرس و صفحه ورود؛ دارای ۵ پالت رنگی، حالت تاریک و روشن، کپچای تصویری عددی و مجموعه کامل امنیت ورود و ثبت‌نام، مدیریت منوهای سایدبار، هدر هوشمند با فاوایکون خودکار، نوار ابزار مینیمال فرانت‌اند، فونت محلی وزیرمتن و تقویم شمسی.
 * Version:           2.3.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            استایل مینیمال وردپرس
 * Text Domain:       wp-minimal-style
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 */

defined( 'ABSPATH' ) || exit;

define( 'WMS_VERSION', '2.3.0' );
define( 'WMS_FILE', __FILE__ );
define( 'WMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WMS_URL', plugin_dir_url( __FILE__ ) );

require_once WMS_DIR . 'includes/class-wms-settings.php';
require_once WMS_DIR . 'includes/class-wms-jalali.php';
require_once WMS_DIR . 'includes/class-wms-captcha.php';
require_once WMS_DIR . 'includes/class-wms-security.php';
require_once WMS_DIR . 'includes/class-wms-menu-manager.php';
require_once WMS_DIR . 'includes/class-wms-auth.php';
require_once WMS_DIR . 'includes/class-wms-admin.php';
require_once WMS_DIR . 'includes/class-wms-frontend.php';
require_once WMS_DIR . 'includes/class-wms-settings-page.php';

register_activation_hook( __FILE__, array( 'WMS_Settings', 'activate' ) );

add_action( 'plugins_loaded', function () {
	WMS_Settings::maybe_upgrade();
	WMS_Jalali::init();
	WMS_Security::init();
	WMS_Auth::init();
	WMS_Frontend::init();
	if ( is_admin() ) {
		WMS_Menu_Manager::init();
		WMS_Admin::init();
		WMS_Settings_Page::init();
	}
} );
