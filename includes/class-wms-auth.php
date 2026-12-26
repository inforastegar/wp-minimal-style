<?php
/**
 * Minimal WordPress Auth Experience (wp-login.php: Login, Register, Lost Password, Reset Password)
 * + Automatic Site Name & Favicon + 5 Color Palettes + Dark/Light Mode + Optional Post-Login Redirect.
 */

defined( 'ABSPATH' ) || exit;

class WMS_Auth {

	public static function init() {
		add_action( 'login_head', array( 'WMS_Admin', 'render_theme_init_script' ), 0 );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_filter( 'login_body_class', array( __CLASS__, 'body_class' ), 20, 2 );
		add_filter( 'login_headerurl', array( __CLASS__, 'header_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'header_text' ) );
		add_filter( 'login_message', array( __CLASS__, 'auth_intro' ), 5 );
		add_action( 'login_footer', array( __CLASS__, 'footer_markup' ), 20 );
		add_filter( 'login_display_language_dropdown', '__return_false', 9999 );

		add_action( 'wp_login', array( __CLASS__, 'mark_just_logged_in' ), 10, 2 );
		add_filter( 'login_redirect', array( __CLASS__, 'redirect_after_login' ), 9999, 3 );
		add_filter( 'woocommerce_login_redirect', array( __CLASS__, 'redirect_after_wc_login' ), 9999, 2 );
	}

	public static function assets() {
		wp_enqueue_style( 'wms-fonts', WMS_URL . 'assets/css/fonts.css', array(), WMS_VERSION );
		wp_enqueue_style( 'wms-auth', WMS_URL . 'assets/css/auth.css', array( 'wms-fonts', 'login' ), WMS_VERSION );
		wp_enqueue_script( 'wms-jalali', WMS_URL . 'assets/js/jalali.js', array(), WMS_VERSION, true );
		wp_enqueue_script( 'wms-auth', WMS_URL . 'assets/js/auth.js', array( 'wms-jalali' ), WMS_VERSION, true );

		wp_localize_script( 'wms-auth', 'WMSAuth', array(
			'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
			'captchaAction'    => WMS_Captcha::AJAX_ACTION,
			'captchaEnabled'   => (bool) WMS_Settings::get( 'sec_captcha_enabled' ),
			'passwordRule'     => WMS_Settings::get( 'sec_strong_password' ) ? WMS_Security::password_rule_text() : '',
			'redirectEnabled'  => (bool) WMS_Settings::get( 'redirect_enabled' ),
			'redirectUrl'      => WMS_Settings::redirect_url(),
			'smoothAnimations' => (bool) WMS_Settings::get( 'smooth_animations' ),
			'brandTitle'       => WMS_Settings::site_title(),
			'brandSubtitle'    => WMS_Settings::site_subtitle(),
			'faviconUrl'       => WMS_Admin::favicon_url( 128 ),
			'faviconFallback'  => home_url( '/favicon.ico' ),
			'persianDigits'    => (bool) WMS_Settings::get( 'persian_digits' ),
			'serverEpochMs'    => time() * 1000,
			'todayHuman'       => WMS_Jalali::today_human(),
		) );
	}

	public static function body_class( $classes, $action ) {
		$classes[] = 'wms-auth';
		$classes[] = 'wms-auth--' . sanitize_html_class( $action ?: 'login' );
		$classes[] = 'wms-palette-' . sanitize_html_class( WMS_Settings::palette_key() );
		if ( WMS_Admin::is_dark_cookie() ) {
			$classes[] = 'wms-dark';
		}
		if ( WMS_Settings::get( 'smooth_animations' ) ) {
			$classes[] = 'wms-anim';
		}
		return $classes;
	}

	public static function header_url() {
		return home_url( '/' );
	}

	public static function header_text() {
		return WMS_Settings::site_title();
	}

	public static function auth_intro( $message ) {
		$action  = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$can_reg = (bool) get_option( 'users_can_register' );

		$pwd_hint = WMS_Settings::get( 'sec_strong_password' ) ? ' (' . WMS_Security::password_rule_text() . ')' : '';
		$copy     = array(
			'login'            => array( 'ورود به حساب کاربری', 'نام کاربری یا ایمیل و رمز عبور خود را وارد کنید تا وارد پیشخوان شوید.' ),
			'register'         => array( 'ایجاد حساب کاربری جدید', 'مشخصات خود را وارد کنید تا حساب کاربری شما در سایت ثبت شود.' ),
			'lostpassword'     => array( 'بازیابی رمز عبور', 'نام کاربری یا نشانی ایمیل حساب را وارد کنید تا لینک تعیین رمز جدید ارسال شود.' ),
			'retrievepassword' => array( 'بازیابی رمز عبور', 'نام کاربری یا نشانی ایمیل حساب را وارد کنید تا لینک تعیین رمز جدید ارسال شود.' ),
			'rp'               => array( 'تعیین رمز عبور جدید', 'رمز عبور جدید و امن برای حساب کاربری خود وارد کنید.' . $pwd_hint ),
			'resetpass'        => array( 'تعیین رمز عبور جدید', 'رمز عبور جدید و امن برای حساب کاربری خود وارد کنید.' . $pwd_hint ),
			'checkemail'       => array( 'ایمیل خود را بررسی کنید', 'پیام راهنمای ادامه فرآیند برای نشانی ایمیل شما ارسال شد.' ),
		);
		$meta = isset( $copy[ $action ] ) ? $copy[ $action ] : $copy['login'];

		$tabs = '';
		if ( in_array( $action, array( 'login', 'register', 'lostpassword', 'retrievepassword' ), true ) ) {
			$login_url = wp_login_url();
			$lost_url  = wp_lostpassword_url();
			$reg_url   = function_exists( 'wp_registration_url' ) ? wp_registration_url() : add_query_arg( 'action', 'register', $login_url );
			$is_login  = ( 'login' === $action );
			$is_reg    = ( 'register' === $action );
			$is_lost   = in_array( $action, array( 'lostpassword', 'retrievepassword' ), true );

			$tabs  = '<div class="wms-auth-tabs' . ( $can_reg ? ' is-three' : '' ) . '" role="tablist" aria-label="بخش‌های احراز هویت">';
			$tabs .= '<a class="wms-auth-tab' . ( $is_login ? ' is-active' : '' ) . '" href="' . esc_url( $login_url ) . '" role="tab" aria-selected="' . ( $is_login ? 'true' : 'false' ) . '">ورود</a>';
			if ( $can_reg ) {
				$tabs .= '<a class="wms-auth-tab' . ( $is_reg ? ' is-active' : '' ) . '" href="' . esc_url( $reg_url ) . '" role="tab" aria-selected="' . ( $is_reg ? 'true' : 'false' ) . '">ثبت‌نام</a>';
			}
			$tabs .= '<a class="wms-auth-tab' . ( $is_lost ? ' is-active' : '' ) . '" href="' . esc_url( $lost_url ) . '" role="tab" aria-selected="' . ( $is_lost ? 'true' : 'false' ) . '">فراموشی رمز</a>';
			$tabs .= '</div>';
		}

		$intro = '<div class="wms-auth-head">' . $tabs .
			'<h2 class="wms-auth-title">' . esc_html( $meta[0] ) . '</h2>' .
			'<p class="wms-auth-desc">' . esc_html( $meta[1] ) . '</p>' .
			'</div>';

		return $intro . (string) $message;
	}

	public static function footer_markup() {
		$brand   = WMS_Settings::site_title();
		$sub     = WMS_Settings::site_subtitle();
		$is_dark = WMS_Admin::is_dark_cookie();
		$initial = WMS_Admin::user_initial( $brand );
		?>
		<button
			type="button"
			id="wms-theme-toggle"
			class="wms-auth-theme-btn"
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
		<div class="wms-auth-bg" aria-hidden="true">
			<span class="wms-auth-glow"></span>
			<span class="wms-auth-glow wms-auth-glow--b"></span>
		</div>
		<div class="wms-auth-brand-tpl" hidden data-title="<?php echo esc_attr( $brand ); ?>" data-sub="<?php echo esc_attr( $sub ); ?>" data-favicon="<?php echo esc_url( WMS_Admin::favicon_url( 128 ) ); ?>" data-fallback="<?php echo esc_url( home_url( '/favicon.ico' ) ); ?>" data-initial="<?php echo esc_attr( $initial ); ?>"></div>
		<div class="wms-login-overlay" id="wms-login-overlay" hidden aria-live="polite" aria-busy="true">
			<div class="wms-login-overlay__card">
				<div class="wms-orb" aria-hidden="true">
					<span class="wms-orb__aura"></span>
					<svg class="wms-orb__rings" viewBox="0 0 64 64" fill="none">
						<circle class="wms-orb__bg" cx="32" cy="32" r="26" stroke-width="2.5"></circle>
						<circle class="wms-orb__a" cx="32" cy="32" r="26" stroke-width="3" stroke-linecap="round"></circle>
						<circle class="wms-orb__b" cx="32" cy="32" r="19" stroke-width="2" stroke-linecap="round"></circle>
					</svg>
					<span class="wms-orb__bars"><i></i><i></i><i></i></span>
				</div>
				<strong id="wms-overlay-title">در حال ورود به حساب کاربری…</strong>
				<span id="wms-overlay-sub">در حال بارگذاری پیشخوان مدیریت…</span>
				<div class="wms-orb__track" aria-hidden="true"><span></span></div>
			</div>
		</div>
		<?php
	}

	public static function mark_just_logged_in( $user_login, $user ) {
		if ( ! WMS_Settings::get( 'smooth_animations' ) ) {
			return;
		}
		if ( $user instanceof WP_User && ! empty( $user->ID ) ) {
			set_transient(
				'wms_welcome_' . (int) $user->ID,
				array(
					'name' => $user->display_name ?: $user_login,
					'ts'   => time(),
				),
				30
			);
		}
	}

	public static function redirect_after_login( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! WMS_Settings::get( 'redirect_enabled' ) ) {
			return $redirect_to;
		}
		if ( ! ( $user instanceof WP_User ) || empty( $user->ID ) ) {
			return $redirect_to;
		}
		if ( ! empty( $_REQUEST['interim-login'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return $redirect_to;
		}
		return WMS_Settings::redirect_url();
	}

	public static function redirect_after_wc_login( $redirect, $user ) {
		if ( ! WMS_Settings::get( 'redirect_enabled' ) ) {
			return $redirect;
		}
		if ( ! ( $user instanceof WP_User ) || empty( $user->ID ) ) {
			return $redirect;
		}
		return WMS_Settings::redirect_url();
	}
}
