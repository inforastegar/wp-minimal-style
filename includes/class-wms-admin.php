<?php
/**
 * Minimal WordPress Admin Shell (استایل مینیمال وردپرس):
 * - 5 customizable color palettes optimized for both Light & Dark Mode (zero-FOUC init)
 * - Clean single-row Topbar (56px):
 *     Start (Right): Mobile hamburger drawer toggle (<=782px) + Automatic Site Favicon image + Dynamic Site Name + Inline WP/Plugin Menus (left of Site Name; clean dropdown on mobile)
 *     End (Left):    Mobile Tools Dropdown trigger (<=782px) + Live Tehran Date & Time (right of Theme Toggle) + Dark/Light Theme Toggle (right of Profile) + Account UserMenu (with «تنظیمات پیشخوان» & new-tab «مشاهده وب‌سایت»)
 * - Permanently removes the duplicate 'site-name' (بازدید سایت) toolbar item while styling all remaining WP & 3rd-party plugin menus in Light & Dark modes.
 * - Custom sidebar separator labels & clean dashboard widget
 */

defined( 'ABSPATH' ) || exit;

class WMS_Admin {

	const COLOR_SCHEME = 'wms_minimal';
	const NONCE_ACTION = 'wms_account_nonce';

	private static $welcome = null;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'lock_color_scheme' ), 1 );
		add_filter( 'get_user_option_admin_color', array( __CLASS__, 'force_color_scheme' ), 9999 );
		add_filter( 'update_user_metadata', array( __CLASS__, 'block_color_scheme_update' ), 10, 3 );

		add_action( 'admin_init', array( __CLASS__, 'configure_admin_bar' ), 1 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'prune_admin_bar_nodes' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_dequeue_admin_bar' ), 9999 );

		add_action( 'admin_head', array( __CLASS__, 'render_theme_init_script' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'consume_welcome_flag' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 999 );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ), 99 );
		add_action( 'in_admin_header', array( __CLASS__, 'render_shared_header' ), 1 );
		add_action( 'wp_ajax_wms_change_password', array( __CLASS__, 'handle_change_password' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 99 );
		add_filter( 'update_footer', array( __CLASS__, 'footer_version' ), 99 );
	}

	public static function lock_color_scheme() {
		global $_wp_admin_css_colors;

		remove_action( 'admin_color_scheme_picker', 'admin_color_scheme_picker' );

		$p                    = WMS_Settings::active_palette();
		$_wp_admin_css_colors = array();
		if ( function_exists( 'wp_admin_css_color' ) ) {
			wp_admin_css_color(
				self::COLOR_SCHEME,
				'استایل مینیمال وردپرس',
				WMS_URL . 'assets/css/palette.css?ver=' . rawurlencode( WMS_VERSION ),
				array( '#ffffff', '#f8fafc', $p['600'], $p['700'] ),
				array(
					'base'    => '#64748b',
					'focus'   => $p['600'],
					'current' => $p['600'],
				)
			);
		}
	}

	public static function force_color_scheme() {
		return self::COLOR_SCHEME;
	}

	public static function block_color_scheme_update( $check, $object_id, $meta_key ) {
		if ( 'admin_color' === $meta_key ) {
			return false;
		}
		return $check;
	}

	public static function configure_admin_bar() {
		remove_action( 'admin_head', '_admin_bar_bump_cb' );

		if ( ! WMS_Settings::get( 'show_admin_bar_menus' ) ) {
			remove_action( 'in_admin_header', 'wp_admin_bar_render', 0 );
			remove_action( 'admin_footer', 'wp_admin_bar_render', 1000 );
		}
	}

	/**
	 * Remove duplicate Admin Bar items already rendered in #wms-topbar,
	 * and optionally hide remaining WP core default toolbar items while preserving 3rd-party plugin menus.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 */
	public static function prune_admin_bar_nodes( $wp_admin_bar ) {
		if ( ! is_admin() || ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'remove_node' ) ) {
			return;
		}
		if ( ! WMS_Settings::get( 'show_admin_bar_menus' ) ) {
			return;
		}

		$redundant = array(
			'menu-toggle',
			'wp-logo',
			'site-name',
			'view-site',
			'my-account',
			'user-actions',
			'user-info',
			'edit-profile',
			'logout',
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
				'search',
				'dashboard',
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

	public static function maybe_dequeue_admin_bar() {
		if ( WMS_Settings::get( 'show_admin_bar_menus' ) ) {
			return;
		}
		if ( function_exists( 'wp_dequeue_style' ) ) {
			wp_dequeue_style( 'admin-bar' );
		}
		if ( function_exists( 'wp_dequeue_script' ) ) {
			wp_dequeue_script( 'admin-bar' );
		}
	}

	public static function consume_welcome_flag() {
		if ( wp_doing_ajax() || ! WMS_Settings::get( 'smooth_animations' ) ) {
			return;
		}
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return;
		}
		$key  = 'wms_welcome_' . $uid;
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			delete_transient( $key );
			self::$welcome = $data;
		}
	}

	/**
	 * Extract a URL string from a mixed WordPress attachment ID, URL string, or theme-option array (e.g. ['url' => ..., 'id' => ...]).
	 *
	 * @param mixed $val Raw option value.
	 * @return string
	 */
	private static function extract_image_url( $val ) {
		if ( is_numeric( $val ) && (int) $val > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$u = (string) wp_get_attachment_image_url( (int) $val, 'thumbnail' );
			if ( '' !== $u ) {
				return $u;
			}
			if ( function_exists( 'wp_get_attachment_url' ) ) {
				return (string) wp_get_attachment_url( (int) $val );
			}
		}
		if ( is_string( $val ) && '' !== trim( $val ) && preg_match( '#^(?:https?:)?//#i', trim( $val ) ) ) {
			return trim( $val );
		}
		if ( is_array( $val ) ) {
			if ( ! empty( $val['url'] ) && is_string( $val['url'] ) ) {
				return trim( $val['url'] );
			}
			if ( ! empty( $val['id'] ) && is_numeric( $val['id'] ) ) {
				return self::extract_image_url( (int) $val['id'] );
			}
		}
		return '';
	}

	/**
	 * Automatically discover the website's real favicon image across WordPress Site Icon,
	 * attachment option, theme options/customizer mods, root /favicon.*, and active theme files.
	 *
	 * @param int $size Requested square pixel size.
	 * @return string
	 */
	public static function favicon_url( $size = 64 ) {
		// 1. WordPress core Site Icon (Customizer -> Site Identity -> Site Icon).
		if ( function_exists( 'get_site_icon_url' ) ) {
			foreach ( array( (int) $size, 64, 32, 0 ) as $sz ) {
				$url = (string) get_site_icon_url( $sz );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}

		// 2. Direct 'site_icon' attachment option (handles cases where cropped size wasn't generated).
		$icon_id = (int) get_option( 'site_icon', 0 );
		if ( $icon_id > 0 ) {
			$u = self::extract_image_url( $icon_id );
			if ( '' !== $u ) {
				return $u;
			}
		}

		// 3. Theme mods (favicon / site_favicon / custom_logo).
		if ( function_exists( 'get_theme_mod' ) ) {
			foreach ( array( 'site_favicon', 'favicon', 'favicon_url', 'custom_favicon', 'custom_logo' ) as $mod_key ) {
				$u = self::extract_image_url( get_theme_mod( $mod_key ) );
				if ( '' !== $u ) {
					return $u;
				}
			}
		}

		// 4. Popular theme option panels (WoodMart, Porto, Flatsome, Enfold, Redux/Codestar themes).
		$theme_opts = array(
			array( 'xts-woodmart-options', 'favicon' ),
			array( 'woodmart_options', 'favicon' ),
			array( 'porto_settings', 'favicon' ),
			array( 'theme_mods_flatsome', 'site_favicon' ),
			array( 'avia_options_enfold', 'favicon' ),
		);
		foreach ( $theme_opts as $pair ) {
			$opt = get_option( $pair[0] );
			if ( is_array( $opt ) && ! empty( $opt[ $pair[1] ] ) ) {
				$u = self::extract_image_url( $opt[ $pair[1] ] );
				if ( '' !== $u ) {
					return $u;
				}
			}
		}

		// 5. Physical favicon files in WordPress root directory (ABSPATH).
		$root_files = array( 'favicon.svg', 'favicon.png', 'favicon.webp', 'favicon.ico', 'apple-touch-icon.png' );
		foreach ( $root_files as $rf ) {
			if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . $rf ) ) {
				return home_url( '/' . $rf );
			}
		}

		// 6. Physical favicon files in active child or parent theme directories.
		$theme_dirs = array();
		if ( function_exists( 'get_stylesheet_directory' ) && function_exists( 'get_stylesheet_directory_uri' ) ) {
			$theme_dirs[ get_stylesheet_directory() ] = get_stylesheet_directory_uri();
		}
		if ( function_exists( 'get_template_directory' ) && function_exists( 'get_template_directory_uri' ) ) {
			$theme_dirs[ get_template_directory() ] = get_template_directory_uri();
		}
		$theme_rel_paths = array(
			'favicon.svg',
			'favicon.png',
			'favicon.ico',
			'images/favicon.png',
			'images/favicon.ico',
			'assets/images/favicon.png',
			'assets/img/favicon.png',
			'img/favicon.png',
		);
		foreach ( $theme_dirs as $dir => $uri ) {
			foreach ( $theme_rel_paths as $rel ) {
				if ( file_exists( trailingslashit( $dir ) . $rel ) ) {
					return trailingslashit( $uri ) . $rel;
				}
			}
		}

		return '';
	}

	/**
	 * Render the Site Favicon image cleanly to the right of Site Name.
	 * Uses automatic server discovery + client-side <link rel="icon"> & /favicon.ico probe,
	 * falling back to the site's first letter monogram ONLY if no favicon exists anywhere.
	 *
	 * @param int $size Display size in pixels.
	 * @return string
	 */
	public static function favicon_html( $size = 28 ) {
		$url      = self::favicon_url( max( 64, $size * 2 ) );
		$title    = WMS_Settings::site_title();
		$initial  = self::user_initial( $title );
		$fallback = home_url( '/favicon.ico' );

		if ( '' !== $url ) {
			return '<span class="wms-favicon is-img" id="wms-site-favicon" data-initial="' . esc_attr( $initial ) . '">' .
				'<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $title ) . '" width="' . (int) $size . '" height="' . (int) $size . '" decoding="async">' .
				'</span>';
		}

		// Even if no server file was detected, try home_url('/favicon.ico') and <link rel="icon"> via JS cleanly.
		return '<span class="wms-favicon is-monogram" id="wms-site-favicon" data-fallback-url="' . esc_url( $fallback ) . '" data-site-name="' . esc_attr( $title ) . '" data-initial="' . esc_attr( $initial ) . '">' .
			'<span class="wms-favicon__letter" aria-hidden="true">' . esc_html( $initial ) . '</span>' .
			'</span>';
	}

	public static function user_role_label( $user ) {
		if ( ! $user || empty( $user->roles ) || ! is_array( $user->roles ) ) {
			return 'کاربر';
		}
		$role = reset( $user->roles );
		$map  = array(
			'administrator' => 'مدیر کل',
			'editor'        => 'ویرایشگر',
			'author'        => 'نویسنده',
			'contributor'   => 'مشارکت‌کننده',
			'subscriber'    => 'مشترک',
			'shop_manager'  => 'مدیر فروشگاه',
			'customer'      => 'مشتری',
		);
		if ( isset( $map[ $role ] ) ) {
			return $map[ $role ];
		}
		if ( function_exists( 'wp_roles' ) && function_exists( 'translate_user_role' ) ) {
			$names = wp_roles()->get_names();
			if ( isset( $names[ $role ] ) ) {
				return translate_user_role( $names[ $role ] );
			}
		}
		return (string) $role;
	}

	public static function user_initial( $name ) {
		$n = trim( (string) $name );
		if ( '' === $n ) {
			return 'ک';
		}
		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $n, 0, 1, 'UTF-8' ), 'UTF-8' ) : strtoupper( substr( $n, 0, 1 ) );
	}

	public static function is_dark_cookie() {
		return isset( $_COOKIE['wms_color_mode'] ) && 'dark' === sanitize_key( wp_unslash( $_COOKIE['wms_color_mode'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Print critical palette variables, dark-mode paint guard, and zero-FOUC synchronous head script.
	 */
	public static function render_theme_init_script() {
		$pal_key  = WMS_Settings::palette_key();
		$pal_vars = WMS_Settings::palette_css_vars();
		$bar_on   = (bool) WMS_Settings::get( 'show_admin_bar_menus' );
		?>
		<style id="wms-theme-critical">
		:root{<?php echo $pal_vars; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>}
		html.wms-dark{background-color:#020617!important;color-scheme:dark;}
		html.wms-dark body{background-color:#020617!important;color:#f1f5f9;}
		</style>
		<script id="wms-theme-init">
		(function(){try{var d=document.documentElement;d.setAttribute('data-wms-palette','<?php echo esc_js( $pal_key ); ?>');var m=localStorage.getItem('wms_color_mode');if(m!=='dark'&&m!=='light'){var c=document.cookie.match(/(?:^|;\s*)wms_color_mode=(dark|light)/);if(c){m=c[1];}}if(m==='dark'){d.classList.add('dark','wms-dark');d.setAttribute('data-wms-theme','dark');d.style.colorScheme='dark';}else{d.classList.remove('dark','wms-dark');d.setAttribute('data-wms-theme','light');d.style.colorScheme='light';}<?php if ( ! $bar_on ) : ?>d.classList.add('wms-bar-off');<?php endif; ?>}catch(e){}})();
		</script>
		<?php
	}

	/**
	 * Collect custom sidebar separator labels (if user gave any spacer a section title).
	 *
	 * @return array<string, string>
	 */
	private static function separator_labels() {
		$saved  = WMS_Settings::get( 'sidebar_menus' );
		$labels = array();
		if ( ! is_array( $saved ) ) {
			return $labels;
		}
		$idx = 0;
		foreach ( $saved as $entry ) {
			if ( is_array( $entry ) && isset( $entry['type'] ) && 'sep' === $entry['type'] ) {
				$idx++;
				$lbl = isset( $entry['label'] ) ? trim( (string) $entry['label'] ) : '';
				if ( '' !== $lbl ) {
					$labels[ (string) $idx ] = $lbl;
				}
			}
		}
		return $labels;
	}

	public static function assets() {
		wp_enqueue_style( 'wms-fonts', WMS_URL . 'assets/css/fonts.css', array(), WMS_VERSION );
		wp_enqueue_style( 'wms-palette', WMS_URL . 'assets/css/palette.css', array( 'wms-fonts' ), WMS_VERSION );
		wp_enqueue_style( 'wms-admin', WMS_URL . 'assets/css/admin.css', array( 'wms-palette' ), WMS_VERSION );
		wp_enqueue_style( 'wms-dark-mode', WMS_URL . 'assets/css/dark-mode.css', array( 'wms-admin' ), WMS_VERSION );
		wp_enqueue_script( 'wms-jalali', WMS_URL . 'assets/js/jalali.js', array(), WMS_VERSION, true );
		wp_enqueue_script( 'wms-admin', WMS_URL . 'assets/js/admin.js', array( 'wms-jalali' ), WMS_VERSION, true );

		wp_localize_script( 'wms-admin', 'WMSAdmin', array(
			'ajax'              => admin_url( 'admin-ajax.php' ),
			'nonce'             => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '',
			'brandTitle'        => WMS_Settings::site_title(),
			'brandSubtitle'     => WMS_Settings::site_subtitle(),
			'jalaliEnabled'     => (bool) WMS_Settings::get( 'jalali_enabled' ),
			'persianDigits'     => (bool) WMS_Settings::get( 'persian_digits' ),
			'headerClock'       => (bool) WMS_Settings::get( 'header_clock' ),
			'smoothAnimations'  => (bool) WMS_Settings::get( 'smooth_animations' ),
			'showAdminBarMenus' => (bool) WMS_Settings::get( 'show_admin_bar_menus' ),
			'serverEpochMs'     => time() * 1000,
			'hasWelcome'        => null !== self::$welcome,
			'homeUrl'           => admin_url( 'index.php' ),
			'faviconUrl'        => self::favicon_url( 64 ),
			'initialTheme'      => self::is_dark_cookie() ? 'dark' : 'light',
			'activePalette'     => WMS_Settings::palette_key(),
			'palettes'          => WMS_Settings::palettes(),
			'sepLabels'         => self::separator_labels(),
		) );
	}

	public static function body_class( $classes ) {
		$classes  = preg_replace( '/\badmin-color-[a-z0-9_-]+\b/i', '', (string) $classes );
		$classes .= ' admin-color-wms_minimal wms-admin wms-palette-' . sanitize_html_class( WMS_Settings::palette_key() );
		if ( WMS_Settings::get( 'show_admin_bar_menus' ) ) {
			$classes .= ' wms-has-bar';
		} else {
			$classes .= ' wms-bar-off';
		}
		if ( self::is_dark_cookie() ) {
			$classes .= ' wms-dark';
		}
		if ( WMS_Settings::get( 'smooth_animations' ) ) {
			$classes .= ' wms-anim';
		}
		if ( null !== self::$welcome ) {
			$classes .= ' wms-just-logged-in';
		}
		return trim( $classes );
	}

	/**
	 * Render the unified single-row Topbar across ALL WordPress admin pages:
	 * - Start (Right in RTL): Mobile drawer toggle + Automatic Site Favicon + Dynamic Site Name + Inline WP/Plugin Admin Bar Menus
	 * - End (Left in RTL):    Mobile toolbar dropdown trigger + Live Tehran Clock (right of Dark/Light) + Dark/Light Toggle (right of Profile) + Account UserMenu
	 */
	public static function render_shared_header() {
		$brand      = WMS_Settings::site_title();
		$home       = admin_url( 'index.php' );
		$today      = WMS_Settings::get( 'jalali_enabled' ) ? WMS_Jalali::today_human() : gmdate( 'Y/m/d' );
		$user       = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$uname      = ( $user && ! empty( $user->ID ) ) ? ( $user->display_name ?: $user->user_login ) : 'کاربر';
		$login      = ( $user && ! empty( $user->user_login ) ) ? $user->user_login : '';
		$urole      = self::user_role_label( $user );
		$init       = self::user_initial( $uname );
		$logout_url = function_exists( 'wp_logout_url' ) ? wp_logout_url( wp_login_url() ) : wp_login_url();
		$is_dark    = self::is_dark_cookie();
		$bar_on     = (bool) WMS_Settings::get( 'show_admin_bar_menus' );
		$clock_on   = (bool) WMS_Settings::get( 'header_clock' );
		?>
		<div id="wms-nav-bar" class="wms-nav-bar" aria-hidden="true"></div>
		<header id="wms-topbar" class="wms-topbar" dir="rtl" role="banner">
			<div class="wms-topbar__start">
				<button type="button" id="wms-mob-menu" class="wms-topbar__menu" aria-label="باز و بسته کردن منوی پیشخوان" aria-expanded="false" aria-controls="adminmenuwrap">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
				</button>
				<a class="wms-topbar__brand" href="<?php echo esc_url( $home ); ?>" title="<?php echo esc_attr( $brand ); ?>">
					<?php echo self::favicon_html( 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="wms-topbar__name"><?php echo esc_html( $brand ); ?></span>
				</a>
				<?php if ( $bar_on ) : ?>
					<div class="wms-topbar__menus" id="wms-topbar-menus" role="navigation" aria-label="منوهای نوار ابزار وردپرس و افزونه‌ها">
						<div class="wms-topbar__menus-head">
							<span class="wms-topbar__menus-title">منوهای ابزار و افزونه‌ها</span>
							<button type="button" class="wms-topbar__menus-close" id="wms-bar-mob-close" aria-label="بستن">✕</button>
						</div>
						<div class="wms-topbar__menus-host" id="wms-topbar-menus-host"></div>
					</div>
				<?php endif; ?>
			</div>

			<div class="wms-topbar__end">
				<?php if ( $bar_on ) : ?>
					<button type="button" id="wms-bar-mob-btn" class="wms-mobbar-btn" aria-expanded="false" aria-controls="wms-topbar-menus" aria-label="منوهای نوار ابزار و افزونه‌ها" title="منوهای نوار ابزار و افزونه‌ها" hidden>
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="3" width="7" height="7" rx="1.8"/><rect x="14" y="14" width="7" height="7" rx="1.8"/><rect x="3" y="14" width="7" height="7" rx="1.8"/></svg>
						<span class="wms-mobbar-btn__badge" id="wms-bar-mob-badge" hidden></span>
					</button>
				<?php endif; ?>

				<?php if ( $clock_on ) : ?>
					<div class="wms-topbar__clock" id="wms-header-clock" role="timer" aria-live="off" title="تاریخ و ساعت زنده به وقت تهران">
						<?php echo esc_html( $today ); ?>
					</div>
				<?php endif; ?>

				<button
					type="button"
					id="wms-theme-toggle"
					class="wms-theme-btn"
					aria-pressed="<?php echo $is_dark ? 'true' : 'false'; ?>"
					aria-label="<?php echo esc_attr( $is_dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک' ); ?>"
					title="<?php echo esc_attr( $is_dark ? 'حالت تاریک فعال است — تغییر به حالت روشن' : 'حالت روشن فعال است — تغییر به حالت تاریک' ); ?>"
				>
					<span class="wms-theme-btn__ico wms-theme-btn__moon" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
					</span>
					<span class="wms-theme-btn__ico wms-theme-btn__sun" aria-hidden="true">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
					</span>
				</button>

				<div class="wms-userwrap" id="wms-userwrap">
					<button type="button" id="wms-user-btn" class="wms-userbtn" aria-haspopup="menu" aria-expanded="false" aria-controls="wms-user-menu">
						<span class="wms-avatar" aria-hidden="true"><?php echo esc_html( $init ); ?></span>
						<span class="wms-userbtn__meta">
							<strong class="wms-userbtn__name"><?php echo esc_html( $uname ); ?></strong>
							<small class="wms-userbtn__role"><?php echo esc_html( $urole ); ?></small>
						</span>
						<svg class="wms-userbtn__chev" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
					</button>

					<div id="wms-user-menu" class="wms-usermenu" role="menu" hidden>
						<div class="wms-usermenu__head">
							<span class="wms-avatar wms-avatar--lg" aria-hidden="true"><?php echo esc_html( $init ); ?></span>
							<div class="wms-usermenu__info">
								<strong><?php echo esc_html( $uname ); ?></strong>
								<span><?php echo esc_html( $urole ); ?><?php echo $login ? ' · ' . esc_html( $login ) : ''; ?></span>
							</div>
						</div>
						<div class="wms-usermenu__sep"></div>
						<a class="wms-usermenu__item" role="menuitem" href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
							<span>مشخصات حساب کاربری</span>
						</a>
						<button type="button" class="wms-usermenu__item" role="menuitem" id="wms-open-pwd">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
							<span>تغییر رمز عبور</span>
						</button>
						<a class="wms-usermenu__item" role="menuitem" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14 21 3"/></svg>
							<span>مشاهده وب‌سایت</span>
						</a>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a class="wms-usermenu__item" role="menuitem" href="<?php echo esc_url( admin_url( 'options-general.php?page=wp-minimal-style' ) ); ?>">
								<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
								<span>تنظیمات پیشخوان</span>
							</a>
						<?php endif; ?>
						<div class="wms-usermenu__sep"></div>
						<a class="wms-usermenu__item is-danger" role="menuitem" href="<?php echo esc_url( $logout_url ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
							<span>خروج از حساب</span>
						</a>
					</div>
				</div>
			</div>
		</header>
		<?php if ( $bar_on ) : ?>
		<script id="wms-bar-mount">(function(){try{var b=document.getElementById('wpadminbar'),h=document.getElementById('wms-topbar-menus-host');if(b&&h){h.appendChild(b);document.documentElement.classList.add('wms-bar-mounted');}}catch(e){}})();</script>
		<?php endif; ?>
		<div id="wms-mob-backdrop" class="wms-mob-backdrop" hidden aria-hidden="true"></div>

		<dialog id="wms-pwd-modal" class="wms-modal" dir="rtl" aria-labelledby="wms-pwd-title">
			<form id="wms-pwd-form" method="post" novalidate>
				<div class="wms-modal__h">
					<span id="wms-pwd-title">تغییر رمز عبور حساب کاربری</span>
					<button type="button" data-wms-close aria-label="بستن">✕</button>
				</div>
				<div class="wms-modal__b">
					<div class="wms-stack">
						<div id="wms-pwd-err" class="wms-alert-err" hidden></div>
						<label class="wms-field">
							<span>رمز عبور فعلی</span>
							<input type="password" name="current_password" class="wms-input" dir="ltr" autocomplete="current-password" required>
						</label>
						<label class="wms-field">
							<span>رمز عبور جدید</span>
							<input type="password" name="new_password" class="wms-input" dir="ltr" autocomplete="new-password" minlength="<?php echo max( 8, (int) WMS_Settings::get( 'sec_min_password_len' ) ); ?>" required>
							<span class="wms-hint"><?php echo esc_html( class_exists( 'WMS_Security' ) ? WMS_Security::password_rule_text() : 'حداقل ۸ کاراکتر، شامل حروف انگلیسی و عدد' ); ?>.</span>
						</label>
						<label class="wms-field">
							<span>تکرار رمز عبور جدید</span>
							<input type="password" name="confirm_password" class="wms-input" dir="ltr" autocomplete="new-password" minlength="8" required>
						</label>
					</div>
				</div>
				<div class="wms-modal__f">
					<button type="button" class="wms-btn wms-btn--ghost" data-wms-close>انصراف</button>
					<button type="submit" class="wms-btn wms-btn--primary" id="wms-pwd-submit">ذخیره رمز جدید</button>
				</div>
			</form>
		</dialog>
		<?php
		if ( null !== self::$welcome ) {
			$name = ! empty( self::$welcome['name'] ) ? (string) self::$welcome['name'] : '';
			$sub  = WMS_Settings::get( 'jalali_enabled' ) ? WMS_Jalali::today_human() : '';
			?>
			<div id="wms-welcome-veil" class="wms-welcome-veil" role="status" aria-live="polite">
				<div class="wms-welcome-veil__card">
					<span class="wms-welcome-veil__ico" aria-hidden="true">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
					</span>
					<div class="wms-welcome-veil__txt">
						<strong><?php echo esc_html( $name ? 'خوش آمدید، ' . $name : 'خوش آمدید!' ); ?></strong>
						<span><?php echo esc_html( $sub ? 'ورود موفق · ' . $sub : 'ورود با موفقیت انجام شد' ); ?></span>
					</div>
					<div class="wms-welcome-veil__bar" aria-hidden="true"><span></span></div>
				</div>
			</div>
			<?php
		}
	}

	public static function handle_change_password() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'نشست کاربری شما معتبر نیست. لطفاً دوباره وارد شوید.' ), 401 );
		}
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'نشست منقضی شده است؛ صفحه را بازآوری کنید.' ), 403 );
		}

		$user    = wp_get_current_user();
		$current = isset( $_POST['current_password'] ) ? (string) wp_unslash( $_POST['current_password'] ) : '';
		$new     = isset( $_POST['new_password'] ) ? (string) wp_unslash( $_POST['new_password'] ) : '';
		$confirm = isset( $_POST['confirm_password'] ) ? (string) wp_unslash( $_POST['confirm_password'] ) : '';

		if ( '' === $current || '' === $new || '' === $confirm ) {
			wp_send_json_error( array( 'message' => 'لطفاً تمام فیلدهای رمز عبور را تکمیل کنید.' ), 400 );
		}
		if ( ! wp_check_password( $current, $user->user_pass, $user->ID ) ) {
			wp_send_json_error( array( 'message' => 'رمز عبور فعلی نادرست است.' ), 400 );
		}
		if ( WMS_Settings::get( 'sec_strong_password' ) ) {
			$pwd_check = WMS_Security::check_password_strength( $new );
			if ( is_wp_error( $pwd_check ) ) {
				wp_send_json_error( array( 'message' => $pwd_check->get_error_message() ), 400 );
			}
		} elseif ( strlen( $new ) < 8 ) {
			wp_send_json_error( array( 'message' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.' ), 400 );
		}
		if ( $new !== $confirm ) {
			wp_send_json_error( array( 'message' => 'رمز عبور جدید و تکرار آن یکسان نیستند.' ), 400 );
		}
		if ( $new === $current ) {
			wp_send_json_error( array( 'message' => 'رمز عبور جدید باید با رمز فعلی متفاوت باشد.' ), 400 );
		}

		wp_set_password( $new, $user->ID );
		if ( WMS_Settings::get( 'sec_revoke_sessions' ) && class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();
		}
		if ( function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_auth_cookie( $user->ID, true );
		}
		WMS_Security::log_event( 'password_change', (string) $user->user_login, 'تغییر رمز عبور از منوی هدر پیشخوان' );
		wp_send_json_success( array( 'message' => 'رمز عبور حساب شما با موفقیت تغییر یافت.' ) );
	}

	public static function register_dashboard_widget() {
		wp_add_dashboard_widget(
			'wms_dashboard_jalali',
			'تقویم شمسی و دسترسی سریع',
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	public static function render_dashboard_widget() {
		$today = WMS_Jalali::today_human();
		$num_d = WMS_Jalali::format( 'Y/m/d', time(), new DateTimeZone( 'Asia/Tehran' ) );
		?>
		<div class="wms-dash-card">
			<div class="wms-dash-date">
				<span class="wms-dash-date__ico" aria-hidden="true">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
				</span>
				<div>
					<div class="wms-dash-date__lbl">امروز به وقت تهران</div>
					<strong class="wms-dash-date__val"><?php echo esc_html( $today ); ?></strong>
					<div class="wms-dash-date__sub" dir="ltr"><?php echo esc_html( $num_d ); ?></div>
				</div>
			</div>
			<div class="wms-dash-picker">
				<label class="wms-dash-picker__lbl" for="wms-dash-cal">مشاهده تقویم شمسی:</label>
				<input type="text" id="wms-dash-cal" class="wms-input" data-wms-datepicker value="<?php echo esc_attr( $num_d ); ?>" placeholder="۱۴۰۵/۰۱/۰۱" autocomplete="off">
			</div>
			<div class="wms-dash-acts">
				<a class="button button-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer">مشاهده وب‌سایت</a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=wp-minimal-style' ) ); ?>">تنظیمات پیشخوان</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function footer_text() {
		$brand = esc_html( WMS_Settings::site_title() );
		return '<span class="wms-footer-note">' . $brand . ' — استایل مینیمال وردپرس</span>';
	}

	public static function footer_version() {
		$y = WMS_Settings::get( 'jalali_enabled' ) ? WMS_Jalali::format( 'Y', time(), new DateTimeZone( 'Asia/Tehran' ) ) : gmdate( 'Y' );
		return '<span class="wms-footer-ver">' . esc_html( 'نسخه ' . WMS_Jalali::fa( WMS_VERSION ) . ' · ' . $y ) . '</span>';
	}
}
