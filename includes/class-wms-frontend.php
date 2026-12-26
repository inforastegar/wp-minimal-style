<?php
/**
 * Front-End Integration:
 * - Local self-hosted Vazirmatn font for front-end & Block Editor
 * - Optional hiding of front-end WP admin bar
 * - When front-end WP admin bar is visible, replaces its legacy dark look with a sleek,
 *   compact (42px desktop / 40px mobile), fully responsive, theme-isolated Minimal Bar
 *   at the highest z-index layer (2147483640), sharing the exact same design system,
 *   5 color palettes, Dark/Light mode, live Tehran Jalali clock, Profile menu & WP/plugin menus.
 */

defined( 'ABSPATH' ) || exit;

class WMS_Frontend {

	private static $bar_rendered = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ), 20 );

		if ( WMS_Settings::get( 'hide_frontend_bar' ) ) {
			add_filter( 'show_admin_bar', '__return_false', 9999 );
			return;
		}

		// Minimal Front-End Admin Bar hooks (only run when user is logged in and admin bar is showing on front-end).
		add_action( 'after_setup_theme', array( __CLASS__, 'override_bar_bump' ), 999 );
		add_action( 'wp_head', array( __CLASS__, 'render_head_styles' ), 1 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'prune_frontend_bar_nodes' ), 9999 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_minimal_bar' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'render_minimal_bar' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'render_mount_script' ), 1001 );
	}

	private static function should_render_bar() {
		return ! is_admin()
			&& function_exists( 'is_admin_bar_showing' )
			&& is_admin_bar_showing()
			&& ! WMS_Settings::get( 'hide_frontend_bar' );
	}

	public static function override_bar_bump() {
		if ( ! is_admin() ) {
			add_theme_support( 'admin-bar', array( 'callback' => '__return_false' ) );
		}
	}

	public static function render_head_styles() {
		if ( ! self::should_render_bar() ) {
			return;
		}
		remove_action( 'wp_head', '_admin_bar_bump_cb' );

		$pal_key  = WMS_Settings::palette_key();
		$pal_vars = WMS_Settings::palette_css_vars();
		?>
		<style id="wms-fe-critical">
		:root{<?php echo $pal_vars; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>--wms-fe-bar-h:42px;--wp-admin--admin-bar--height:42px;}
		html{margin-top:42px !important;}
		@media screen and (max-width:782px){:root{--wms-fe-bar-h:40px;--wp-admin--admin-bar--height:40px;}html{margin-top:40px !important;}}
		html:not(.wms-fe-mounted) #wpadminbar{opacity:0 !important;pointer-events:none !important;height:42px !important;}
		</style>
		<script id="wms-fe-init">
		(function(){try{var d=document.documentElement;d.setAttribute('data-wms-palette','<?php echo esc_js( $pal_key ); ?>');var m=localStorage.getItem('wms_color_mode');if(m!=='dark'&&m!=='light'){var c=document.cookie.match(/(?:^|;\s*)wms_color_mode=(dark|light)/);if(c){m=c[1];}}d.setAttribute('data-wms-fe-theme',m==='dark'?'dark':'light');}catch(e){}})();
		</script>
		<?php
	}

	public static function prune_frontend_bar_nodes( $wp_admin_bar ) {
		if ( ! self::should_render_bar() || ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'remove_node' ) ) {
			return;
		}

		// Strip nodes superseded by our minimal front-end bar (logo, duplicate site-name/visit-site, legacy profile, search).
		$redundant = array(
			'menu-toggle',
			'wp-logo',
			'site-name',
			'view-site',
			'dashboard',
			'my-account',
			'user-actions',
			'user-info',
			'edit-profile',
			'logout',
			'search',
		);
		foreach ( $redundant as $id ) {
			$wp_admin_bar->remove_node( $id );
		}

		if ( WMS_Settings::get( 'hide_wp_bar_defaults' ) ) {
			$wp_defaults = array(
				'updates',
				'comments',
				'new-content',
				'customize',
				'edit',
				'archive',
				'view',
				'appearance',
				'themes',
				'widgets',
				'menus',
			);
			foreach ( $wp_defaults as $id ) {
				$wp_admin_bar->remove_node( $id );
			}
		}
	}

	public static function frontend_assets() {
		if ( WMS_Settings::get( 'frontend_font' ) ) {
			wp_enqueue_style( 'wms-fonts', WMS_URL . 'assets/css/fonts.css', array(), WMS_VERSION );
			wp_add_inline_style(
				'wms-fonts',
				'html, body, button, input, select, textarea, h1, h2, h3, h4, h5, h6 { font-family: "Vazirmatn", Tahoma, sans-serif; font-feature-settings: "ss01"; }'
			);
		}

		if ( self::should_render_bar() ) {
			if ( ! wp_style_is( 'wms-fonts', 'enqueued' ) ) {
				wp_enqueue_style( 'wms-fonts', WMS_URL . 'assets/css/fonts.css', array(), WMS_VERSION );
			}
			wp_enqueue_style( 'wms-frontend-bar', WMS_URL . 'assets/css/frontend-bar.css', array( 'wms-fonts' ), WMS_VERSION );
			wp_enqueue_script( 'wms-jalali', WMS_URL . 'assets/js/jalali.js', array(), WMS_VERSION, true );
			wp_enqueue_script( 'wms-frontend-bar', WMS_URL . 'assets/js/frontend-bar.js', array( 'wms-jalali' ), WMS_VERSION, true );

			wp_localize_script( 'wms-frontend-bar', 'WMSFrontBar', array(
				'brandTitle'    => WMS_Settings::site_title(),
				'jalaliEnabled' => (bool) WMS_Settings::get( 'jalali_enabled' ),
				'persianDigits' => (bool) WMS_Settings::get( 'persian_digits' ),
				'headerClock'   => (bool) WMS_Settings::get( 'header_clock' ),
				'serverEpochMs' => time() * 1000,
				'initialTheme'  => WMS_Admin::is_dark_cookie() ? 'dark' : 'light',
			) );
		}

		// Enqueue lightweight CAPTCHA styles & controller on WooCommerce My Account guest page when CAPTCHA is active.
		if ( ! is_user_logged_in() && WMS_Settings::get( 'sec_captcha_enabled' ) && function_exists( 'is_account_page' ) && is_account_page() ) {
			wp_enqueue_style( 'wms-auth-captcha', WMS_URL . 'assets/css/auth.css', array(), WMS_VERSION );
			wp_enqueue_script( 'wms-auth-captcha', WMS_URL . 'assets/js/auth.js', array(), WMS_VERSION, true );
			wp_localize_script( 'wms-auth-captcha', 'WMSAuth', array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'captchaAction'  => WMS_Captcha::AJAX_ACTION,
				'captchaEnabled' => true,
			) );
		}
	}

	public static function editor_assets() {
		if ( WMS_Settings::get( 'frontend_font' ) ) {
			wp_enqueue_style( 'wms-fonts', WMS_URL . 'assets/css/fonts.css', array(), WMS_VERSION );
			wp_add_inline_style(
				'wms-fonts',
				'.editor-styles-wrapper, .edit-post-visual-editor, .block-editor-page { font-family: "Vazirmatn", Tahoma, sans-serif; font-feature-settings: "ss01"; }'
			);
		}
	}

	/**
	 * Render the ultra-clean, compact, theme-isolated Minimal Front-End Admin Bar.
	 * Uses wp_body_open (primary) with wp_footer fallback so every theme is supported.
	 */
	public static function render_minimal_bar() {
		if ( self::$bar_rendered || ! self::should_render_bar() ) {
			return;
		}
		self::$bar_rendered = true;

		$brand      = WMS_Settings::site_title();
		$dash_url   = admin_url( 'index.php' );
		$today      = WMS_Settings::get( 'jalali_enabled' ) ? WMS_Jalali::today_human() : gmdate( 'Y/m/d' );
		$user       = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$uname      = ( $user && ! empty( $user->ID ) ) ? ( $user->display_name ?: $user->user_login ) : 'کاربر';
		$login      = ( $user && ! empty( $user->user_login ) ) ? $user->user_login : '';
		$urole      = WMS_Admin::user_role_label( $user );
		$init       = WMS_Admin::user_initial( $uname );
		$logout_url = function_exists( 'wp_logout_url' ) ? wp_logout_url( home_url( '/' ) ) : wp_login_url();
		$is_dark    = WMS_Admin::is_dark_cookie();
		$clock_on   = (bool) WMS_Settings::get( 'header_clock' );
		?>
		<header id="wms-fe-bar" class="wms-fe-bar" dir="rtl" role="banner" aria-label="نوار ابزار مدیریت وردپرس">
			<div class="wms-fe-bar__start">
				<a class="wms-fe-brand" href="<?php echo esc_url( $dash_url ); ?>" title="ورود به پیشخوان مدیریت">
					<?php echo WMS_Admin::favicon_html( 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="wms-fe-brand__name"><?php echo esc_html( $brand ); ?></span>
					<span class="wms-fe-brand__pill">پیشخوان</span>
				</a>

				<div class="wms-fe-menus" id="wms-fe-menus" role="navigation" aria-label="منوهای ابزار وردپرس">
					<div class="wms-fe-menus__head">
						<span class="wms-fe-menus__title">منوهای ابزار و افزونه‌ها</span>
						<button type="button" class="wms-fe-menus__close" id="wms-fe-mob-close" aria-label="بستن">✕</button>
					</div>
					<div class="wms-fe-menus__host" id="wms-fe-menus-host"></div>
				</div>
			</div>

			<div class="wms-fe-bar__end">
				<button type="button" id="wms-fe-mob-btn" class="wms-fe-ico-btn wms-fe-mob-btn" aria-expanded="false" aria-controls="wms-fe-menus" aria-label="منوهای ابزار و افزونه‌ها" title="منوهای ابزار و افزونه‌ها" hidden>
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.8"/></svg>
					<span class="wms-fe-mob-btn__badge" id="wms-fe-mob-badge" hidden></span>
				</button>

				<?php if ( $clock_on ) : ?>
					<div class="wms-fe-clock" id="wms-fe-clock" role="timer" aria-live="off" title="تاریخ و ساعت زنده به وقت تهران">
						<?php echo esc_html( $today ); ?>
					</div>
				<?php endif; ?>

				<button
					type="button"
					id="wms-fe-theme-toggle"
					class="wms-fe-ico-btn wms-fe-theme-btn"
					aria-pressed="<?php echo $is_dark ? 'true' : 'false'; ?>"
					aria-label="<?php echo esc_attr( $is_dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک' ); ?>"
					title="<?php echo esc_attr( $is_dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک' ); ?>"
				>
					<span class="wms-fe-theme__ico wms-fe-theme__moon" aria-hidden="true">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
					</span>
					<span class="wms-fe-theme__ico wms-fe-theme__sun" aria-hidden="true">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
					</span>
				</button>

				<div class="wms-fe-userwrap" id="wms-fe-userwrap">
					<button type="button" id="wms-fe-user-btn" class="wms-fe-userbtn" aria-haspopup="menu" aria-expanded="false" aria-controls="wms-fe-user-menu">
						<span class="wms-fe-avatar" aria-hidden="true"><?php echo esc_html( $init ); ?></span>
						<span class="wms-fe-userbtn__name"><?php echo esc_html( $uname ); ?></span>
						<svg class="wms-fe-userbtn__chev" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
					</button>

					<div id="wms-fe-user-menu" class="wms-fe-usermenu" role="menu" hidden>
						<div class="wms-fe-usermenu__head">
							<span class="wms-fe-avatar wms-fe-avatar--lg" aria-hidden="true"><?php echo esc_html( $init ); ?></span>
							<div class="wms-fe-usermenu__info">
								<strong><?php echo esc_html( $uname ); ?></strong>
								<span><?php echo esc_html( $urole ); ?><?php echo $login ? ' · ' . esc_html( $login ) : ''; ?></span>
							</div>
						</div>
						<div class="wms-fe-usermenu__sep"></div>
						<a class="wms-fe-usermenu__item" role="menuitem" href="<?php echo esc_url( $dash_url ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
							<span>پیشخوان مدیریت</span>
						</a>
						<a class="wms-fe-usermenu__item" role="menuitem" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
							<span>مشخصات حساب کاربری</span>
						</a>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a class="wms-fe-usermenu__item" role="menuitem" href="<?php echo esc_url( admin_url( 'options-general.php?page=wp-minimal-style' ) ); ?>">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
								<span>تنظیمات پیشخوان</span>
							</a>
						<?php endif; ?>
						<div class="wms-fe-usermenu__sep"></div>
						<a class="wms-fe-usermenu__item is-danger" role="menuitem" href="<?php echo esc_url( $logout_url ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
							<span>خروج از حساب</span>
						</a>
					</div>
				</div>
			</div>
		</header>
		<?php
	}

	/**
	 * Immediately mount #wpadminbar inside #wms-fe-menus-host right after wp_admin_bar_render()
	 * prints it at wp_footer priority 1000, preventing any flash even under deferred JS plugins.
	 */
	public static function render_mount_script() {
		if ( ! self::$bar_rendered || ! self::should_render_bar() ) {
			return;
		}
		?>
		<script id="wms-fe-mount">(function(){try{var b=document.getElementById('wpadminbar'),h=document.getElementById('wms-fe-menus-host');if(b&&h){h.appendChild(b);document.documentElement.classList.add('wms-fe-mounted');}}catch(e){}})();</script>
		<?php
	}
}
