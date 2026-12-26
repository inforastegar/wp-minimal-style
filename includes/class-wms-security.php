<?php
/**
 * Comprehensive WordPress Login & Registration Security Hardening Engine (استایل مینیمال وردپرس):
 * - Single-use numeric image CAPTCHA verification across WP & WooCommerce login, register, and lost-password
 * - Brute-Force Rate Limiting & Temporary IP/Account Lockout with HTTP 429 & one-click admin unlock
 * - Invisible Anti-Bot Honeypot + HMAC-signed Form Timestamp validation
 * - Generic Neutral Login Errors & Anti User-Enumeration (/?author=N & unauthenticated REST /users)
 * - Strong Password Policy enforcement across Registration, Password Reset, Profile & Header Password Modal
 * - Automatic Revocation of Other Sessions on Password Change / Reset
 * - Strict HTTP Security & No-Cache Headers on wp-login.php (Clickjacking, nosniff, noindex, no-store)
 * - XML-RPC Brute-Force & Pingback Amplification Protection
 * - Disposable Email Blocker on Registration
 * - Compact Security Audit Log (last 50 auth events, non-autoloaded)
 */

defined( 'ABSPATH' ) || exit;

class WMS_Security {

	const LOG_OPTION      = 'wms_security_log';
	const LOCKOUTS_OPTION = 'wms_sec_lockouts';
	const MAX_LOG_ENTRIES = 50;

	/**
	 * Prevents double-consuming a single-use CAPTCHA when WooCommerce calls wp_signon() during the same request.
	 *
	 * @var bool
	 */
	private static $captcha_passed_request = false;

	/**
	 * Tracks whether the current authenticate failure is a security block (lockout/CAPTCHA/honeypot)
	 * so generic error masking never hides actionable security notices.
	 *
	 * @var bool
	 */
	private static $is_security_error = false;

	public static function init() {
		WMS_Captcha::init();

		// 1. Auth HTTP Security Headers & WP Version Removal.
		if ( WMS_Settings::get( 'sec_security_headers' ) ) {
			add_action( 'login_init', array( __CLASS__, 'send_auth_headers' ), 1 );
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string', 9999 );
		}

		// 2. XML-RPC Brute-Force & Pingback Protection.
		if ( WMS_Settings::get( 'sec_disable_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false', 9999 );
			add_filter( 'xmlrpc_methods', array( __CLASS__, 'filter_xmlrpc_methods' ), 9999 );
			add_filter( 'wp_headers', array( __CLASS__, 'strip_pingback_header' ), 9999 );
		}

		// 3. Anti User-Enumeration (/?author=N & unauthenticated REST /wp/v2/users).
		if ( WMS_Settings::get( 'sec_block_user_enum' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'block_author_enum' ), 1 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'block_rest_users_enum' ), 999 );
		}

		// 4. Render Honeypot + CAPTCHA inside WordPress & WooCommerce Auth Forms.
		add_action( 'login_form', array( __CLASS__, 'render_login_security_fields' ), 20 );
		add_action( 'register_form', array( __CLASS__, 'render_register_security_fields' ), 20 );
		add_action( 'lostpassword_form', array( __CLASS__, 'render_lostpass_security_fields' ), 20 );
		add_action( 'woocommerce_login_form', array( __CLASS__, 'render_login_security_fields' ), 20 );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_register_security_fields' ), 20 );

		// 5. Authentication Verification Pipeline (Lockout -> Honeypot -> CAPTCHA, all BEFORE password check!).
		add_filter( 'authenticate', array( __CLASS__, 'guard_authenticate' ), 15, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'handle_login_failed' ), 10, 2 );
		add_action( 'wp_login', array( __CLASS__, 'handle_login_success' ), 10, 2 );

		// 6. WooCommerce Login Guard (before wp_signon).
		add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'guard_wc_login' ), 10, 3 );

		// 7. Registration & Lost-Password Guards (Rate Limit + Honeypot + CAPTCHA + Disposable Email + Password Policy).
		add_filter( 'registration_errors', array( __CLASS__, 'guard_registration' ), 10, 3 );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'guard_wc_registration' ), 10, 3 );
		add_action( 'lostpassword_post', array( __CLASS__, 'guard_lostpassword' ), 10, 2 );

		// 8. Generic Neutral Login Errors (Anti User-Enumeration on login form).
		if ( WMS_Settings::get( 'sec_generic_errors' ) ) {
			add_filter( 'login_errors', array( __CLASS__, 'neutralize_login_errors' ), 999 );
		}

		// 9. Strong Password Policy on Reset & Profile Update.
		if ( WMS_Settings::get( 'sec_strong_password' ) ) {
			add_action( 'validate_password_reset', array( __CLASS__, 'validate_reset_password' ), 10, 2 );
			add_action( 'user_profile_update_errors', array( __CLASS__, 'validate_profile_password' ), 10, 3 );
		}

		// 10. Revoke Other Sessions on Password Reset / Profile Password Change.
		if ( WMS_Settings::get( 'sec_revoke_sessions' ) ) {
			add_action( 'after_password_reset', array( __CLASS__, 'revoke_on_password_reset' ), 10, 2 );
			add_action( 'profile_update', array( __CLASS__, 'revoke_on_profile_password_change' ), 10, 2 );
		}
	}

	/**
	 * Safely obtain the client IP address without trusting spoofable headers by default.
	 * Reverse-proxy setups may explicitly customize via the 'wms_client_ip' filter.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = '0.0.0.0';
		}
		$filtered = apply_filters( 'wms_client_ip', $ip );
		return ( is_string( $filtered ) && filter_var( $filtered, FILTER_VALIDATE_IP ) ) ? $filtered : $ip;
	}

	private static function key_hash( $raw ) {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'wms-sec-salt';
		return substr( hash_hmac( 'sha256', (string) $raw, $secret ), 0, 24 );
	}

	/**
	 * Strict HTTP Security & No-Cache headers on wp-login.php.
	 */
	public static function send_auth_headers() {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( "Content-Security-Policy: frame-ancestors 'self'" );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
	}

	public static function filter_xmlrpc_methods( $methods ) {
		unset( $methods['system.multicall'], $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}

	public static function strip_pingback_header( $headers ) {
		unset( $headers['X-Pingback'], $headers['x-pingback'] );
		return $headers;
	}

	/**
	 * Block unauthenticated /?author=N user-enumeration scans on the front-end.
	 */
	public static function block_author_enum() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		if ( isset( $_GET['author'] ) && is_numeric( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::log_event( 'user_enum', '', 'تلاش برای کشف نام کاربری از طریق ?author مسدود شد' );
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Block unauthenticated REST API /wp/v2/users enumeration.
	 *
	 * @param array<string, mixed> $endpoints Registered REST endpoints.
	 * @return array<string, mixed>
	 */
	public static function block_rest_users_enum( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}

	/* ================= Honeypot + HMAC Form Timestamp + CAPTCHA Form Fields ================= */

	private static function form_sig( $ts, $context ) {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'wms-hp-salt';
		return substr( hash_hmac( 'sha256', 'wms_hp|' . (int) $ts . '|' . $context, $secret ), 0, 24 );
	}

	public static function render_honeypot_fields( $context = 'login' ) {
		if ( ! WMS_Settings::get( 'sec_honeypot_enabled' ) ) {
			return;
		}
		$ts  = time();
		$sig = self::form_sig( $ts, $context );
		?>
		<div class="wms-hp-trap" aria-hidden="true" style="position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip:rect(0 0 0 0)!important;clip-path:inset(50%)!important;white-space:nowrap!important;opacity:0!important;pointer-events:none!important;">
			<label for="wms_hp_website_<?php echo esc_attr( $context ); ?>">وب‌سایت (خالی بگذارید)</label>
			<input type="text" id="wms_hp_website_<?php echo esc_attr( $context ); ?>" name="wms_hp_website" value="" tabindex="-1" autocomplete="off">
			<input type="hidden" name="wms_form_ts" value="<?php echo (int) $ts; ?>">
			<input type="hidden" name="wms_form_sig" value="<?php echo esc_attr( $sig ); ?>">
		</div>
		<?php
	}

	public static function verify_honeypot( $context = 'login' ) {
		if ( ! WMS_Settings::get( 'sec_honeypot_enabled' ) ) {
			return true;
		}
		$trap = isset( $_POST['wms_hp_website'] ) ? trim( (string) wp_unslash( $_POST['wms_hp_website'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $trap ) {
			self::log_event( 'honeypot', '', 'درخواست ربات توسط تله نامرئی مسدود شد (' . $context . ')' );
			return new WP_Error( 'wms_honeypot_blocked', 'درخواست شما توسط سامانه ضد ربات مسدود شد. لطفاً صفحه را بازآوری کرده و دوباره تلاش کنید.' );
		}

		// Validate signed form timestamp if submitted from our form (protects against forged/stale replay > 2 hours).
		if ( isset( $_POST['wms_form_ts'] ) || isset( $_POST['wms_form_sig'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$ts  = isset( $_POST['wms_form_ts'] ) ? (int) $_POST['wms_form_ts'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$sig = isset( $_POST['wms_form_sig'] ) ? trim( (string) wp_unslash( $_POST['wms_form_sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$exp = self::form_sig( $ts, $context );
			$age = time() - $ts;
			if ( $ts <= 0 || ! hash_equals( $exp, $sig ) || $age < -30 || $age > 7200 ) {
				self::log_event( 'honeypot', '', 'توکن زمانی فرم نامعتبر یا منقضی است (' . $context . ')' );
				return new WP_Error( 'wms_form_expired', 'اعتبار نشست فرم به پایان رسیده است؛ لطفاً صفحه را بازآوری کرده و دوباره تلاش کنید.' );
			}
		}

		return true;
	}

	public static function render_login_security_fields() {
		self::render_honeypot_fields( 'login' );
		WMS_Captcha::render_field( 'login' );
	}

	public static function render_register_security_fields() {
		self::render_honeypot_fields( 'register' );
		WMS_Captcha::render_field( 'register' );
	}

	public static function render_lostpass_security_fields() {
		self::render_honeypot_fields( 'lostpass' );
		WMS_Captcha::render_field( 'lostpass' );
	}

	/* ================= Brute-Force Lockout & Rate Limiting ================= */

	public static function lockout_remaining( $ip = '', $username = '' ) {
		if ( ! WMS_Settings::get( 'sec_limit_login_enabled' ) ) {
			return 0;
		}
		if ( '' === $ip ) {
			$ip = self::client_ip();
		}
		$now  = time();
		$keys = array( 'wms_bf_lock_' . self::key_hash( 'ip|' . $ip ) );
		$u    = strtolower( trim( (string) $username ) );
		if ( '' !== $u ) {
			$keys[] = 'wms_bf_lock_' . self::key_hash( 'ipu|' . $ip . '|' . $u );
		}
		$max_rem = 0;
		foreach ( $keys as $k ) {
			$until = (int) get_transient( $k );
			if ( $until > $now ) {
				$max_rem = max( $max_rem, $until - $now );
			}
		}
		return $max_rem;
	}

	private static function lockout_error( $remaining_sec ) {
		$mins = max( 1, (int) ceil( $remaining_sec / 60 ) );
		$fa_m = class_exists( 'WMS_Jalali' ) ? WMS_Jalali::fa( $mins ) : (string) $mins;
		if ( ! headers_sent() && function_exists( 'status_header' ) ) {
			status_header( 429 );
		}
		self::$is_security_error = true;
		return new WP_Error(
			'wms_locked_out',
			sprintf( 'به دلیل تلاش‌های ناموفق بیش از حد، ورود موقتاً قفل شده است. لطفاً پس از %s دقیقه دوباره تلاش کنید.', $fa_m )
		);
	}

	private static function register_lockout_key( $transient_key, $until, $ip, $username ) {
		$list = get_option( self::LOCKOUTS_OPTION, array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		$now = time();
		foreach ( $list as $k => $item ) {
			if ( empty( $item['until'] ) || (int) $item['until'] <= $now ) {
				unset( $list[ $k ] );
			}
		}
		$list[ $transient_key ] = array(
			'until' => (int) $until,
			'ip'    => (string) $ip,
			'user'  => (string) $username,
		);
		update_option( self::LOCKOUTS_OPTION, $list, false );
	}

	public static function active_lockout_count() {
		$list = get_option( self::LOCKOUTS_OPTION, array() );
		if ( ! is_array( $list ) || empty( $list ) ) {
			return 0;
		}
		$now = time();
		$cnt = 0;
		foreach ( $list as $item ) {
			if ( ! empty( $item['until'] ) && (int) $item['until'] > $now ) {
				$cnt++;
			}
		}
		return $cnt;
	}

	public static function clear_lockouts() {
		$list = get_option( self::LOCKOUTS_OPTION, array() );
		if ( is_array( $list ) ) {
			foreach ( array_keys( $list ) as $tkey ) {
				delete_transient( $tkey );
				delete_transient( str_replace( 'wms_bf_lock_', 'wms_bf_cnt_', $tkey ) );
			}
		}
		delete_option( self::LOCKOUTS_OPTION );
		self::log_event( 'unlock_all', '', 'تمام قفل‌های موقت ورود توسط مدیر آزاد شدند' );
	}

	private static function is_interactive_login_post() {
		if ( empty( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
			return false;
		}
		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		return isset( $_POST['log'] ) || isset( $_POST['wp-submit'] ) || isset( $_POST['woocommerce-login-nonce'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Primary authentication guard: Lockout -> Honeypot -> Single-Use CAPTCHA (all BEFORE password verification!).
	 *
	 * @param WP_User|WP_Error|null $user     Current auth state.
	 * @param string                $username Submitted username.
	 * @param string                $password Submitted password.
	 * @return WP_User|WP_Error|null
	 */
	public static function guard_authenticate( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}

		$ip = self::client_ip();

		// 1. Brute-force lockout check (always runs even for non-interactive attempts).
		$rem = self::lockout_remaining( $ip, $username );
		if ( $rem > 0 ) {
			return self::lockout_error( $rem );
		}

		if ( ! self::is_interactive_login_post() ) {
			return $user;
		}

		// 2. Invisible Honeypot + signed timestamp check.
		$hp = self::verify_honeypot( 'login' );
		if ( is_wp_error( $hp ) ) {
			self::$is_security_error = true;
			return $hp;
		}

		// 3. Single-use numeric image CAPTCHA check (only once per request).
		if ( WMS_Captcha::is_enabled_for( 'login' ) && ! self::$captcha_passed_request ) {
			$cid  = isset( $_POST['wms_captcha_id'] ) ? (string) wp_unslash( $_POST['wms_captcha_id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$code = isset( $_POST['wms_captcha_code'] ) ? (string) wp_unslash( $_POST['wms_captcha_code'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$res  = WMS_Captcha::verify( $cid, $code, $ip );
			if ( is_wp_error( $res ) ) {
				self::$is_security_error = true;
				return $res;
			}
			self::$captcha_passed_request = true;
		}

		return $user;
	}

	/**
	 * WooCommerce My-Account login guard.
	 */
	public static function guard_wc_login( $validation_error, $username, $password ) {
		if ( is_wp_error( $validation_error ) && $validation_error->has_errors() ) {
			return $validation_error;
		}
		$ip  = self::client_ip();
		$rem = self::lockout_remaining( $ip, $username );
		if ( $rem > 0 ) {
			return self::lockout_error( $rem );
		}
		$hp = self::verify_honeypot( 'login' );
		if ( is_wp_error( $hp ) ) {
			return $hp;
		}
		if ( WMS_Captcha::is_enabled_for( 'login' ) && ! self::$captcha_passed_request ) {
			$cid  = isset( $_POST['wms_captcha_id'] ) ? (string) wp_unslash( $_POST['wms_captcha_id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$code = isset( $_POST['wms_captcha_code'] ) ? (string) wp_unslash( $_POST['wms_captcha_code'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$res  = WMS_Captcha::verify( $cid, $code, $ip );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			self::$captcha_passed_request = true;
		}
		return $validation_error;
	}

	/**
	 * Record failed login attempt and apply temporary lockout once max retries are reached.
	 *
	 * @param string        $username Attempted username.
	 * @param WP_Error|null $error    Optional WP_Error (WP 5.4+).
	 */
	public static function handle_login_failed( $username, $error = null ) {
		if ( is_wp_error( $error ) ) {
			$code = $error->get_error_code();
			// Do not count already-locked requests or benign expired-tab CAPTCHAs against lockout retries.
			if ( in_array( $code, array( 'wms_locked_out', 'wms_captcha_expired' ), true ) ) {
				return;
			}
		}

		$ip = self::client_ip();
		$u  = sanitize_user( (string) $username, true );

		self::log_event( 'login_failed', $u, 'تلاش ناموفق برای ورود به حساب' );

		if ( ! WMS_Settings::get( 'sec_limit_login_enabled' ) ) {
			return;
		}

		$max_retries = max( 3, (int) WMS_Settings::get( 'sec_max_retries' ) );
		$lock_mins   = max( 5, (int) WMS_Settings::get( 'sec_lockout_minutes' ) );
		$lock_secs   = $lock_mins * 60;
		$window_secs = max( 900, $lock_secs );

		$targets = array( 'ip|' . $ip );
		if ( '' !== $u ) {
			$targets[] = 'ipu|' . $ip . '|' . strtolower( $u );
		}

		foreach ( $targets as $raw_key ) {
			$h        = self::key_hash( $raw_key );
			$cnt_key  = 'wms_bf_cnt_' . $h;
			$lock_key = 'wms_bf_lock_' . $h;

			$fails = (int) get_transient( $cnt_key ) + 1;
			if ( $fails >= $max_retries ) {
				$until = time() + $lock_secs;
				set_transient( $lock_key, $until, $lock_secs );
				delete_transient( $cnt_key );
				self::register_lockout_key( $lock_key, $until, $ip, $u );
				if ( 0 === strpos( $raw_key, 'ip|' ) ) {
					self::log_event( 'lockout', $u, sprintf( 'قفل موقت ورود به مدت %d دقیقه فعال شد', $lock_mins ) );
				}
			} else {
				set_transient( $cnt_key, $fails, $window_secs );
			}
		}
	}

	/**
	 * Reset failure counters on successful login and log admin sign-ins.
	 */
	public static function handle_login_success( $user_login, $user ) {
		$ip = self::client_ip();
		$u  = strtolower( trim( (string) $user_login ) );

		delete_transient( 'wms_bf_cnt_' . self::key_hash( 'ip|' . $ip ) );
		if ( '' !== $u ) {
			delete_transient( 'wms_bf_cnt_' . self::key_hash( 'ipu|' . $ip . '|' . $u ) );
		}

		if ( $user instanceof WP_User && user_can( $user, 'manage_options' ) ) {
			self::log_event( 'admin_login', (string) $user_login, 'ورود موفق مدیر به پیشخوان' );
		}
	}

	/* ================= Registration & Lost-Password Protection ================= */

	/**
	 * Per-IP rate limiter for registration and password reset (10 requests per 15 minutes).
	 */
	private static function check_action_rate( $bucket, $max = 10, $window = 900 ) {
		if ( ! WMS_Settings::get( 'sec_limit_login_enabled' ) ) {
			return true;
		}
		$ip   = self::client_ip();
		$key  = 'wms_act_rl_' . self::key_hash( $bucket . '|' . $ip );
		$data = get_transient( $key );
		$now  = time();

		if ( ! is_array( $data ) || empty( $data['reset'] ) || $data['reset'] <= $now ) {
			set_transient(
				$key,
				array(
					'count' => 1,
					'reset' => $now + $window,
				),
				$window
			);
			return true;
		}

		if ( (int) $data['count'] >= $max ) {
			self::log_event( 'rate_limit', '', 'محدودیت نرخ درخواست در بخش ' . $bucket );
			return new WP_Error( 'wms_rate_limited', 'تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً چند دقیقه بعد دوباره تلاش کنید.' );
		}

		$data['count'] = (int) $data['count'] + 1;
		set_transient( $key, $data, max( 1, (int) $data['reset'] - $now ) );
		return true;
	}

	/**
	 * Built-in curated list of throwaway / disposable email domains (filterable via 'wms_disposable_email_domains').
	 *
	 * @return array<int, string>
	 */
	public static function disposable_domains() {
		$domains = array(
			'10minutemail.com', '10minutemail.net', '20minutemail.com', 'burnermail.io',
			'discard.email', 'dispostable.com', 'dropmail.me', 'emailondeck.com',
			'fakeinbox.com', 'fakemail.net', 'getairmail.com', 'getnada.com',
			'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info',
			'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'harakirimail.com',
			'inboxkitten.com', 'mailcatch.com', 'maildrop.cc', 'mailinator.com',
			'mailinator.net', 'mailnesia.com', 'mailsac.com', 'mintemail.com',
			'mohmal.com', 'moakt.com', 'mytemp.email', 'sharklasers.com',
			'spam4.me', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org',
			'tempail.com', 'tempinbox.com', 'tempmail.com', 'tempmail.net',
			'tempmailo.com', 'throwawaymail.com', 'trashmail.com', 'trashmail.net',
			'yopmail.com', 'yopmail.fr', 'yopmail.net',
		);
		return (array) apply_filters( 'wms_disposable_email_domains', $domains );
	}

	public static function is_disposable_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return false;
		}
		$domain = substr( $email, $at + 1 );
		return in_array( $domain, self::disposable_domains(), true );
	}

	public static function guard_registration( $errors, $sanitized_user_login, $user_email ) {
		if ( ! ( $errors instanceof WP_Error ) ) {
			$errors = new WP_Error();
		}

		$rate = self::check_action_rate( 'register', 10, 900 );
		if ( is_wp_error( $rate ) ) {
			$errors->add( $rate->get_error_code(), $rate->get_error_message() );
			return $errors;
		}

		$hp = self::verify_honeypot( 'register' );
		if ( is_wp_error( $hp ) ) {
			$errors->add( $hp->get_error_code(), $hp->get_error_message() );
			return $errors;
		}

		if ( WMS_Captcha::is_enabled_for( 'register' ) ) {
			$cid  = isset( $_POST['wms_captcha_id'] ) ? (string) wp_unslash( $_POST['wms_captcha_id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$code = isset( $_POST['wms_captcha_code'] ) ? (string) wp_unslash( $_POST['wms_captcha_code'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$res  = WMS_Captcha::verify( $cid, $code );
			if ( is_wp_error( $res ) ) {
				$errors->add( $res->get_error_code(), $res->get_error_message() );
				return $errors;
			}
		}

		if ( WMS_Settings::get( 'sec_block_disposable_email' ) && self::is_disposable_email( $user_email ) ) {
			self::log_event( 'disposable_email', (string) $sanitized_user_login, 'ثبت‌نام با ایمیل یک‌بارمصرف مسدود شد' );
			$errors->add( 'wms_disposable_email', 'ثبت‌نام با نشانی‌های ایمیل موقت و یک‌بارمصرف مجاز نیست. لطفاً از یک ایمیل معتبر استفاده کنید.' );
		}

		if ( ! $errors->has_errors() ) {
			self::log_event( 'register', (string) $sanitized_user_login, 'ثبت‌نام کاربر جدید انجام شد' );
		}

		return $errors;
	}

	public static function guard_wc_registration( $errors, $username, $email ) {
		if ( ! ( $errors instanceof WP_Error ) ) {
			$errors = new WP_Error();
		}
		$errors = self::guard_registration( $errors, $username, $email );

		if ( WMS_Settings::get( 'sec_strong_password' ) && isset( $_POST['password'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$pwd = (string) wp_unslash( $_POST['password'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$chk = self::check_password_strength( $pwd );
			if ( is_wp_error( $chk ) ) {
				$errors->add( $chk->get_error_code(), $chk->get_error_message() );
			}
		}
		return $errors;
	}

	public static function guard_lostpassword( $errors, $user_data = null ) {
		if ( ! ( $errors instanceof WP_Error ) ) {
			return;
		}
		$rate = self::check_action_rate( 'lostpass', 10, 900 );
		if ( is_wp_error( $rate ) ) {
			$errors->add( $rate->get_error_code(), $rate->get_error_message() );
			return;
		}
		$hp = self::verify_honeypot( 'lostpass' );
		if ( is_wp_error( $hp ) ) {
			$errors->add( $hp->get_error_code(), $hp->get_error_message() );
			return;
		}
		if ( WMS_Captcha::is_enabled_for( 'lostpass' ) ) {
			$cid  = isset( $_POST['wms_captcha_id'] ) ? (string) wp_unslash( $_POST['wms_captcha_id'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$code = isset( $_POST['wms_captcha_code'] ) ? (string) wp_unslash( $_POST['wms_captcha_code'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			$res  = WMS_Captcha::verify( $cid, $code );
			if ( is_wp_error( $res ) ) {
				$errors->add( $res->get_error_code(), $res->get_error_message() );
			}
		}
	}

	/**
	 * Mask leaky WordPress core credential errors so attackers cannot determine whether a username exists.
	 *
	 * @param string $error Raw error HTML.
	 * @return string
	 */
	public static function neutralize_login_errors( $error ) {
		if ( self::$is_security_error ) {
			return $error;
		}
		global $errors;
		if ( $errors instanceof WP_Error ) {
			$codes = $errors->get_error_codes();
			$leaky = array( 'invalid_username', 'incorrect_password', 'invalid_email', 'invalidcombo' );
			foreach ( $codes as $c ) {
				if ( in_array( $c, $leaky, true ) ) {
					return '<strong>خطا:</strong> نام کاربری یا رمز عبور نادرست است.';
				}
			}
		}
		return $error;
	}

	/* ================= Strong Password Policy & Session Revocation ================= */

	/**
	 * Validate a password against the active security policy (min length + letter + digit).
	 *
	 * @param string $password Plaintext candidate password.
	 * @return true|WP_Error
	 */
	public static function check_password_strength( $password ) {
		$password = (string) $password;
		$min_len  = max( 8, (int) WMS_Settings::get( 'sec_min_password_len' ) );
		$len      = function_exists( 'mb_strlen' ) ? mb_strlen( $password, 'UTF-8' ) : strlen( $password );
		$fa_min   = class_exists( 'WMS_Jalali' ) ? WMS_Jalali::fa( $min_len ) : (string) $min_len;

		if ( $len < $min_len ) {
			return new WP_Error(
				'wms_weak_password_len',
				sprintf( 'رمز عبور باید حداقل %s کاراکتر باشد.', $fa_min )
			);
		}
		if ( ! preg_match( '/[A-Za-z]/', $password ) || ! preg_match( '/[0-9]/', $password ) ) {
			return new WP_Error(
				'wms_weak_password_chars',
				sprintf( 'رمز عبور باید حداقل %s کاراکتر و شامل ترکیبی از حروف انگلیسی و اعداد باشد.', $fa_min )
			);
		}
		return true;
	}

	public static function password_rule_text() {
		$min_len = max( 8, (int) WMS_Settings::get( 'sec_min_password_len' ) );
		$fa_min  = class_exists( 'WMS_Jalali' ) ? WMS_Jalali::fa( $min_len ) : (string) $min_len;
		return sprintf( 'حداقل %s کاراکتر، شامل حروف انگلیسی و عدد', $fa_min );
	}

	public static function validate_reset_password( $errors, $user ) {
		if ( isset( $_POST['pass1'] ) && '' !== $_POST['pass1'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$chk = self::check_password_strength( (string) wp_unslash( $_POST['pass1'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput
			if ( is_wp_error( $chk ) ) {
				$errors->add( $chk->get_error_code(), $chk->get_error_message() );
			}
		}
	}

	public static function validate_profile_password( $errors, $update, $user ) {
		if ( ! empty( $user->user_pass ) ) {
			$chk = self::check_password_strength( (string) $user->user_pass );
			if ( is_wp_error( $chk ) ) {
				$errors->add( $chk->get_error_code(), $chk->get_error_message() );
			}
		}
	}

	public static function revoke_on_password_reset( $user, $new_pass ) {
		if ( $user instanceof WP_User && ! empty( $user->ID ) && class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();
			self::log_event( 'password_reset', (string) $user->user_login, 'بازیابی رمز عبور — تمام نشست‌های قبلی بسته شدند' );
		}
	}

	public static function revoke_on_profile_password_change( $user_id, $old_user_data ) {
		$new_user = function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		if ( $new_user && $old_user_data && isset( $new_user->user_pass, $old_user_data->user_pass ) && $new_user->user_pass !== $old_user_data->user_pass ) {
			if ( class_exists( 'WP_Session_Tokens' ) && function_exists( 'wp_get_session_token' ) ) {
				$sessions = WP_Session_Tokens::get_instance( (int) $user_id );
				$token    = wp_get_session_token();
				if ( $token && (int) get_current_user_id() === (int) $user_id ) {
					$sessions->destroy_others( $token );
				} else {
					$sessions->destroy_all();
				}
			}
			self::log_event( 'password_change', (string) $new_user->user_login, 'تغییر رمز عبور — نشست‌های سایر دستگاه‌ها بسته شدند' );
		}
	}

	/* ================= Compact Security Audit Log ================= */

	public static function log_event( $type, $username = '', $message = '' ) {
		if ( ! WMS_Settings::get( 'sec_audit_log' ) ) {
			return;
		}
		$logs = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}
		array_unshift(
			$logs,
			array(
				'ts'   => time(),
				'type' => sanitize_key( (string) $type ),
				'ip'   => self::client_ip(),
				'user' => sanitize_text_field( (string) $username ),
				'msg'  => sanitize_text_field( (string) $message ),
			)
		);
		if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
			$logs = array_slice( $logs, 0, self::MAX_LOG_ENTRIES );
		}
		update_option( self::LOG_OPTION, $logs, false );
	}

	public static function get_logs( $limit = 15 ) {
		$logs = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $logs ) ) {
			return array();
		}
		return array_slice( $logs, 0, max( 1, (int) $limit ) );
	}

	public static function clear_logs() {
		delete_option( self::LOG_OPTION );
	}
}
