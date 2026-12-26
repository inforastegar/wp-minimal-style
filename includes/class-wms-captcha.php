<?php
/**
 * Single-Use Numeric Image CAPTCHA Engine for Login, Registration & Password Reset.
 * - 5-digit CSPRNG numeric code rendered server-side as a distorted vector-path SVG (zero GD/TTF dependency, zero <text> tags)
 * - Codes are stored ONLY as salted HMAC-SHA256 digests in short-lived transients (TTL: 120s)
 * - Strictly single-use: consumed immediately on the first verification check (whether right or wrong)
 * - Per-IP issuance rate-limiting (30 challenges per 10 minutes) + Persian/Arabic digit normalization
 * - AJAX refresh endpoint with Cache-Control: no-store headers
 */

defined( 'ABSPATH' ) || exit;

class WMS_Captcha {

	const TTL            = 120;
	const LENGTH         = 5;
	const MAX_ISSUES     = 30;
	const ISSUE_WINDOW   = 600;
	const AJAX_ACTION    = 'wms_captcha_refresh';
	const TRANSIENT_PREF = 'wms_cap_';

	public static function init() {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_refresh' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_refresh' ) );
	}

	/**
	 * Whether CAPTCHA is active for a given auth surface ('login', 'register', 'lostpass').
	 *
	 * @param string $context Surface identifier.
	 * @return bool
	 */
	public static function is_enabled_for( $context = 'login' ) {
		if ( ! WMS_Settings::get( 'sec_captcha_enabled' ) ) {
			return false;
		}
		if ( 'register' === $context ) {
			return (bool) WMS_Settings::get( 'sec_captcha_register' );
		}
		if ( 'lostpass' === $context ) {
			return (bool) WMS_Settings::get( 'sec_captcha_lostpass' );
		}
		return (bool) WMS_Settings::get( 'sec_captcha_login' );
	}

	/**
	 * Normalize Persian (۰-۹) and Arabic-Indic (٠-٩) digits to ASCII Latin digits.
	 *
	 * @param string $str Input string.
	 * @return string
	 */
	public static function normalize_digits( $str ) {
		$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$ar = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$s  = str_replace( $fa, $en, (string) $str );
		$s  = str_replace( $ar, $en, $s );
		return preg_replace( '/\D/', '', $s );
	}

	/**
	 * Compute salted HMAC-SHA256 digest for a challenge code.
	 *
	 * @param string $id   Challenge ID.
	 * @param string $code Numeric code.
	 * @return string
	 */
	private static function digest( $id, $code ) {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'wms-cap-salt' );
		return hash_hmac( 'sha256', 'wms_captcha|' . $id . '|' . $code, $secret );
	}

	/**
	 * Compute salted digest of client IP for challenge binding & rate limiting.
	 *
	 * @param string $ip Client IP.
	 * @return string
	 */
	private static function ip_hash( $ip ) {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'wms-ip-salt';
		return substr( hash_hmac( 'sha256', 'ip|' . (string) $ip, $secret ), 0, 24 );
	}

	/**
	 * Enforce per-IP issuance rate limit (30 refreshes per 10 minutes).
	 *
	 * @param string $ip Client IP.
	 * @return bool|WP_Error True if allowed, WP_Error if rate-limited.
	 */
	private static function check_issue_rate( $ip ) {
		$key  = 'wms_cap_rl_' . self::ip_hash( $ip );
		$data = get_transient( $key );
		$now  = time();

		if ( ! is_array( $data ) || empty( $data['reset'] ) || $data['reset'] <= $now ) {
			set_transient(
				$key,
				array(
					'count' => 1,
					'reset' => $now + self::ISSUE_WINDOW,
				),
				self::ISSUE_WINDOW
			);
			return true;
		}

		if ( (int) $data['count'] >= self::MAX_ISSUES ) {
			return new WP_Error(
				'wms_captcha_rate_limited',
				'تعداد درخواست کد امنیتی بیش از حد مجاز است. چند دقیقه بعد تلاش کنید.'
			);
		}

		$data['count'] = (int) $data['count'] + 1;
		$remaining     = max( 1, (int) $data['reset'] - $now );
		set_transient( $key, $data, $remaining );
		return true;
	}

	/**
	 * Issue a new single-use 5-digit image CAPTCHA challenge.
	 *
	 * @param string $ip Optional client IP override.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function issue( $ip = '' ) {
		if ( '' === $ip ) {
			$ip = class_exists( 'WMS_Security' ) ? WMS_Security::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '127.0.0.1' );
		}

		$rate = self::check_issue_rate( $ip );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$code = '';
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$code .= (string) random_int( 0, 9 );
		}
		$id = bin2hex( random_bytes( 16 ) );

		$payload = array(
			'hash'    => self::digest( $id, $code ),
			'ip_hash' => self::ip_hash( $ip ),
			'exp'     => time() + self::TTL,
		);
		set_transient( self::TRANSIENT_PREF . $id, $payload, self::TTL + 5 );

		return array(
			'id'    => $id,
			'image' => self::render_data_uri( $code ),
			'ttl'   => self::TTL,
		);
	}

	/**
	 * Verify and atomically consume a CAPTCHA challenge (single-use: consumed on first check, right or wrong).
	 *
	 * @param string $id     32-char hex challenge ID.
	 * @param string $answer User-entered digits (Persian or Latin).
	 * @param string $ip     Optional client IP override.
	 * @return true|WP_Error
	 */
	public static function verify( $id, $answer, $ip = '' ) {
		$id     = trim( (string) $id );
		$answer = self::normalize_digits( $answer );

		if ( '' === $ip ) {
			$ip = class_exists( 'WMS_Security' ) ? WMS_Security::client_ip() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '127.0.0.1' );
		}

		if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
			return new WP_Error( 'wms_captcha_missing', 'کد امنیتی تصویر را وارد کنید.' );
		}

		if ( '' === $answer ) {
			// Consume even on empty submission to prevent probe reuse.
			delete_transient( self::TRANSIENT_PREF . $id );
			return new WP_Error( 'wms_captcha_empty', 'کد امنیتی تصویر را وارد کنید.' );
		}

		$tkey    = self::TRANSIENT_PREF . $id;
		$payload = get_transient( $tkey );

		// Single-use: immediately delete before evaluating so the challenge can never be replayed.
		delete_transient( $tkey );

		if ( ! is_array( $payload ) || empty( $payload['hash'] ) || empty( $payload['exp'] ) || time() > (int) $payload['exp'] ) {
			return new WP_Error( 'wms_captcha_expired', 'کد امنیتی منقضی شده است؛ لطفاً تصویر جدید دریافت کنید.' );
		}

		// Optional IP binding check (protects against challenge harvesting across different IPs).
		if ( ! empty( $payload['ip_hash'] ) && ! hash_equals( (string) $payload['ip_hash'], self::ip_hash( $ip ) ) ) {
			if ( class_exists( 'WMS_Security' ) ) {
				WMS_Security::log_event( 'captcha_fail', '', 'عدم تطابق IP در کد امنیتی' );
			}
			return new WP_Error( 'wms_captcha_expired', 'کد امنیتی منقضی شده است؛ لطفاً تصویر جدید دریافت کنید.' );
		}

		$expected = (string) $payload['hash'];
		$actual   = self::digest( $id, $answer );

		if ( ! hash_equals( $expected, $actual ) ) {
			if ( class_exists( 'WMS_Security' ) ) {
				WMS_Security::log_event( 'captcha_fail', '', 'کد امنیتی تصویر نادرست وارد شد' );
			}
			return new WP_Error( 'wms_captcha_invalid', 'کد امنیتی نادرست است.' );
		}

		return true;
	}

	/**
	 * AJAX handler for refreshing the CAPTCHA image cleanly with strict no-cache headers.
	 */
	public static function ajax_refresh() {
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		if ( ! WMS_Settings::get( 'sec_captcha_enabled' ) ) {
			wp_send_json_error( array( 'message' => 'کد امنیتی در تنظیمات غیرفعال است.' ), 400 );
		}

		$issued = self::issue();
		if ( is_wp_error( $issued ) ) {
			wp_send_json_error( array( 'message' => $issued->get_error_message() ), 429 );
		}

		wp_send_json_success( $issued );
	}

	/**
	 * Render the exact clean CAPTCHA widget markup inside login, register & lost-password forms.
	 * Matches the clean card layout: label + [150x48 image | 44x48 refresh button | numeric LTR input] + help text.
	 *
	 * @param string $context Surface identifier ('login', 'register', 'lostpass').
	 * @param string $error   Optional inline error text.
	 */
	public static function render_field( $context = 'login', $error = '' ) {
		if ( ! self::is_enabled_for( $context ) ) {
			return;
		}

		$issued    = self::issue();
		$cid       = '';
		$img       = '';
		$ttl       = self::TTL;
		$issue_err = $error;

		if ( is_wp_error( $issued ) ) {
			$issue_err = $issued->get_error_message();
		} else {
			$cid = (string) $issued['id'];
			$img = (string) $issued['image'];
			$ttl = (int) $issued['ttl'];
		}

		$uid = 'wms-captcha-input-' . sanitize_html_class( $context );
		?>
		<div class="wms-captcha-field<?php echo '' !== $issue_err ? ' is-error' : ''; ?>" data-wms-captcha data-context="<?php echo esc_attr( $context ); ?>" data-ttl="<?php echo (int) $ttl; ?>">
			<label class="wms-captcha__label" for="<?php echo esc_attr( $uid ); ?>">کد امنیتی تصویر</label>
			<div class="wms-captcha__row">
				<div class="wms-captcha__imgbox" data-wms-cap-box>
					<?php if ( '' !== $img ) : ?>
						<img src="<?php echo esc_attr( $img ); ?>" alt="کد امنیتی" class="wms-captcha__img" draggable="false" data-wms-cap-img>
					<?php else : ?>
						<span class="wms-captcha__spinner" aria-hidden="true"></span>
					<?php endif; ?>
				</div>
				<button type="button" class="wms-captcha__refresh" data-wms-cap-refresh aria-label="تصویر جدید" title="تصویر جدید">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/></svg>
				</button>
				<input
					type="text"
					id="<?php echo esc_attr( $uid ); ?>"
					name="wms_captcha_code"
					class="wms-captcha__input"
					dir="ltr"
					inputmode="numeric"
					autocomplete="off"
					autocapitalize="off"
					spellcheck="false"
					maxlength="6"
					required
					aria-label="کد امنیتی"
					aria-describedby="<?php echo esc_attr( $uid ); ?>-help"
					data-wms-cap-input
				>
			</div>
			<input type="hidden" name="wms_captcha_id" value="<?php echo esc_attr( $cid ); ?>" data-wms-cap-id>
			<div class="wms-captcha__err" data-wms-cap-err<?php echo '' === $issue_err ? ' hidden' : ''; ?> role="alert"><?php echo esc_html( $issue_err ); ?></div>
			<div class="wms-captcha__help" id="<?php echo esc_attr( $uid ); ?>-help">ارقام داخل تصویر را وارد کنید.</div>
		</div>
		<?php
	}

	/**
	 * Build a distorted, human-readable 200x64 vector-path SVG data URI (no <text> nodes, no GD/TTF required).
	 *
	 * @param string $code 5-digit numeric string.
	 * @return string
	 */
	public static function render_data_uri( $code ) {
		return 'data:image/svg+xml;base64,' . base64_encode( self::build_svg( (string) $code ) );
	}

	/**
	 * Generate crisp geometric vector <path> SVG with noise lines, interference arcs, dots, and jittered digit transforms.
	 *
	 * @param string $code Numeric string.
	 * @return string
	 */
	private static function build_svg( $code ) {
		$glyphs = array(
			'0' => 'M 10 2.5 C 15.8 2.5 18 7.6 18 15 C 18 22.4 15.8 27.5 10 27.5 C 4.2 27.5 2 22.4 2 15 C 2 7.6 4.2 2.5 10 2.5 Z',
			'1' => 'M 5 8.5 L 11 2.5 L 11 27.5 M 5.5 27.5 L 16.5 27.5',
			'2' => 'M 3.2 8.2 C 3.4 4.2 6.6 2.5 10.6 2.5 C 14.8 2.5 17.5 5 17.5 8.6 C 17.5 13 13 16.4 3 27.5 L 18 27.5',
			'3' => 'M 3.6 6.4 C 5 3.4 7.8 2.5 10.8 2.5 C 14.8 2.5 17.4 4.8 17.4 8.2 C 17.4 11.4 14.8 13.8 10 14.4 C 15 15 18 17.8 18 21.8 C 18 25.6 14.8 27.5 10.5 27.5 C 7 27.5 4.2 26 3 23.6',
			'4' => 'M 14.4 27.5 L 14.4 2.5 L 2.6 19.6 L 18.4 19.6',
			'5' => 'M 16.8 2.8 L 4.8 2.8 L 3.8 13.4 C 5.6 12 8 11.2 10.8 11.2 C 15.2 11.2 18 14.2 18 19.4 C 18 24.8 14.8 27.5 10 27.5 C 6.4 27.5 4 26 2.8 23.8',
			'6' => 'M 16 4.6 C 14.4 2.8 12.4 2.5 10.4 2.5 C 5.4 2.5 2.5 7.8 2.5 16 C 2.5 23.6 5.6 27.5 10.6 27.5 C 15.2 27.5 18 24.4 18 19.8 C 18 15.2 15 12.2 10.5 12.2 C 6.8 12.2 4.2 14.2 3 17.2',
			'7' => 'M 2.8 6.2 L 2.8 2.8 L 17.8 2.8 L 7.6 27.5',
			'8' => 'M 10 14.2 C 5.8 14.2 3.2 11.8 3.2 8.2 C 3.2 4.6 6 2.5 10 2.5 C 14 2.5 16.8 4.6 16.8 8.2 C 16.8 11.8 14.2 14.2 10 14.2 Z M 10 14.2 C 5.2 14.2 2.5 17.2 2.5 21.2 C 2.5 25.4 5.6 27.5 10 27.5 C 14.4 27.5 17.5 25.4 17.5 21.2 C 17.5 17.2 14.8 14.2 10 14.2 Z',
			'9' => 'M 17.2 12.6 C 15.8 15.2 13 16.8 9.8 16.8 C 5.2 16.8 2.5 13.8 2.5 9.2 C 2.5 4.8 5.6 2.5 10.2 2.5 C 15.2 2.5 17.8 6.4 17.8 14.2 C 17.8 22.8 14.8 27.5 9.6 27.5 C 7.2 27.5 5 26.6 3.6 24.8',
		);

		$ink_palette  = array( '#0f172a', '#1e293b', '#1e3a8a', '#1d4ed8', '#334155', '#0f3460' );
		$line_palette = array( '#94a3b8', '#cbd5e1', '#64748b', '#93c5fd', '#a5b4fc' );

		$bg_noise = '';
		// Subtle background grid wave / arcs.
		for ( $i = 0; $i < 4; $i++ ) {
			$x1  = random_int( 0, 50 );
			$y1  = random_int( 4, 60 );
			$cx  = random_int( 60, 140 );
			$cy  = random_int( -12, 76 );
			$x2  = random_int( 150, 200 );
			$y2  = random_int( 4, 60 );
			$col = $line_palette[ random_int( 0, count( $line_palette ) - 1 ) ];
			$sw  = number_format( random_int( 9, 17 ) / 10, 1, '.', '' );
			$op  = number_format( random_int( 30, 52 ) / 100, 2, '.', '' );
			$bg_noise .= sprintf( '<path d="M %d %d Q %d %d %d %d" fill="none" stroke="%s" stroke-width="%s" opacity="%s"/>', $x1, $y1, $cx, $cy, $x2, $y2, $col, $sw, $op );
		}
		// Straight behind lines.
		for ( $i = 0; $i < 4; $i++ ) {
			$col = $line_palette[ random_int( 0, count( $line_palette ) - 1 ) ];
			$sw  = number_format( random_int( 8, 15 ) / 10, 1, '.', '' );
			$bg_noise .= sprintf(
				'<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s" stroke-width="%s" opacity=".48"/>',
				random_int( 0, 200 ),
				random_int( 0, 64 ),
				random_int( 0, 200 ),
				random_int( 0, 64 ),
				$col,
				$sw
			);
		}
		// Scattered faint micro-dots.
		for ( $i = 0; $i < 22; $i++ ) {
			$col = $line_palette[ random_int( 0, count( $line_palette ) - 1 ) ];
			$r   = number_format( random_int( 9, 18 ) / 10, 1, '.', '' );
			$bg_noise .= sprintf(
				'<circle cx="%d" cy="%d" r="%s" fill="%s" opacity=".42"/>',
				random_int( 4, 196 ),
				random_int( 4, 60 ),
				$r,
				$col
			);
		}

		// Render each digit as a slightly jittered, rotated, skewed vector path.
		$chars_svg = '';
		$digits    = str_split( $code );
		$count     = count( $digits );
		$step      = $count > 0 ? (int) floor( 170 / $count ) : 34;

		foreach ( $digits as $idx => $ch ) {
			if ( ! isset( $glyphs[ $ch ] ) ) {
				continue;
			}
			// Add micro-perturbation to path numbers so raw path bytes vary on every challenge.
			$d = preg_replace_callback(
				'/-?\d+(?:\.\d+)?/',
				function ( $m ) {
					$v = (float) $m[0] + ( random_int( -5, 5 ) / 10 );
					return number_format( $v, 1, '.', '' );
				},
				$glyphs[ $ch ]
			);

			$tx  = 15 + ( $idx * $step ) + random_int( -3, 3 );
			$ty  = 16 + random_int( -5, 5 );
			$rot = random_int( -18, 18 );
			$skx = random_int( -7, 7 );
			$scl = number_format( random_int( 96, 114 ) / 100, 2, '.', '' );
			$sw  = number_format( random_int( 31, 37 ) / 10, 1, '.', '' );
			$col = $ink_palette[ random_int( 0, count( $ink_palette ) - 1 ) ];

			$chars_svg .= sprintf(
				'<g transform="translate(%d %d) rotate(%d 10 15) skewX(%d) scale(%s)"><path d="%s" fill="none" stroke="%s" stroke-width="%s" stroke-linecap="round" stroke-linejoin="round"/></g>',
				$tx,
				$ty,
				$rot,
				$skx,
				$scl,
				$d,
				$col,
				$sw
			);
		}

		// Light foreground interference lines (low opacity so humans read effortlessly).
		$fg_noise = '';
		for ( $i = 0; $i < 2; $i++ ) {
			$col = $line_palette[ random_int( 0, count( $line_palette ) - 1 ) ];
			$fg_noise .= sprintf(
				'<path d="M %d %d C %d %d %d %d %d %d" fill="none" stroke="%s" stroke-width="1.3" opacity=".36"/>',
				random_int( 0, 24 ),
				random_int( 10, 54 ),
				random_int( 55, 95 ),
				random_int( 0, 64 ),
				random_int( 105, 145 ),
				random_int( 0, 64 ),
				random_int( 176, 200 ),
				random_int( 10, 54 ),
				$col
			);
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="64" viewBox="0 0 200 64" role="img" aria-label="کد امنیتی">' .
			'<rect width="200" height="64" fill="#f8fafc"/>' .
			$bg_noise .
			$chars_svg .
			$fg_noise .
			'</svg>';
	}
}
