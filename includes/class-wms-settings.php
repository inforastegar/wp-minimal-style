<?php
/**
 * Plugin settings & 5 curated color palettes stored in a single WordPress option ('wms_settings').
 * Universal across all WordPress & WooCommerce websites.
 */

defined( 'ABSPATH' ) || exit;

class WMS_Settings {

	const OPTION = 'wms_settings';

	/**
	 * 5 curated color palettes optimized for both Light & Dark Mode.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function palettes() {
		return array(
			'blue'    => array(
				'label'  => 'آبی اقیانوسی',
				'desc'   => 'کلاسیک، رسمی و سازمانی',
				'50'     => '#eff6ff',
				'100'    => '#dbeafe',
				'200'    => '#bfdbfe',
				'300'    => '#93c5fd',
				'400'    => '#60a5fa',
				'500'    => '#3b82f6',
				'600'    => '#2563eb',
				'700'    => '#1d4ed8',
				'800'    => '#1e40af',
				'900'    => '#1e3a8a',
				'rgb500' => '59, 130, 246',
				'rgb600' => '37, 99, 235',
				'rgb900' => '30, 58, 138',
			),
			'orange'  => array(
				'label'  => 'نارنجی مدرن',
				'desc'   => 'گرم، پرانرژی و خوانا',
				'50'     => '#fff7ed',
				'100'    => '#ffedd5',
				'200'    => '#fed7aa',
				'300'    => '#fdba74',
				'400'    => '#fb923c',
				'500'    => '#f97316',
				'600'    => '#ea580c',
				'700'    => '#c2410c',
				'800'    => '#9a3412',
				'900'    => '#7c2d12',
				'rgb500' => '249, 115, 22',
				'rgb600' => '234, 88, 12',
				'rgb900' => '124, 45, 18',
			),
			'emerald' => array(
				'label'  => 'سبز زمردی',
				'desc'   => 'آرامش‌بخش، مدرن و شفاف',
				'50'     => '#ecfdf5',
				'100'    => '#d1fae5',
				'200'    => '#a7f3d0',
				'300'    => '#6ee7b7',
				'400'    => '#34d399',
				'500'    => '#10b981',
				'600'    => '#059669',
				'700'    => '#047857',
				'800'    => '#065f46',
				'900'    => '#064e3b',
				'rgb500' => '16, 185, 129',
				'rgb600' => '5, 150, 105',
				'rgb900' => '6, 78, 59',
			),
			'violet'  => array(
				'label'  => 'بنفش سلطنتی',
				'desc'   => 'خلاقانه، شیک و متمایز',
				'50'     => '#f5f3ff',
				'100'    => '#ede9fe',
				'200'    => '#ddd6fe',
				'300'    => '#c4b5fd',
				'400'    => '#a78bfa',
				'500'    => '#8b5cf6',
				'600'    => '#7c3aed',
				'700'    => '#6d28d9',
				'800'    => '#5b21b6',
				'900'    => '#4c1d95',
				'rgb500' => '139, 92, 246',
				'rgb600' => '124, 58, 237',
				'rgb900' => '76, 29, 149',
			),
			'rose'    => array(
				'label'  => 'رز قرمز',
				'desc'   => 'پرانرژی، گرم و فروشگاه‌محور',
				'50'     => '#fff1f2',
				'100'    => '#ffe4e6',
				'200'    => '#fecdd3',
				'300'    => '#fda4af',
				'400'    => '#fb7185',
				'500'    => '#f43f5e',
				'600'    => '#e11d48',
				'700'    => '#be123c',
				'800'    => '#9f1239',
				'900'    => '#881337',
				'rgb500' => '244, 63, 94',
				'rgb600' => '225, 29, 72',
				'rgb900' => '136, 19, 55',
			),
		);
	}

	/**
	 * Universal default settings suitable for ANY WordPress website.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'color_palette'              => 'blue',
			'show_admin_bar_menus'       => 1,
			'hide_wp_bar_defaults'       => 0,
			'header_clock'               => 1,
			'jalali_enabled'             => 1,
			'persian_digits'             => 1,
			'smooth_animations'          => 1,
			'frontend_font'              => 1,
			'hide_frontend_bar'          => 0,
			'redirect_enabled'           => 0,
			'redirect_path'              => 'index.php',
			'brand_title'                => '',
			'brand_subtitle'             => '',
			'sidebar_menus'              => array(),
			// Login & Registration Security Defaults.
			'sec_captcha_enabled'        => 1,
			'sec_captcha_login'          => 1,
			'sec_captcha_register'       => 1,
			'sec_captcha_lostpass'       => 1,
			'sec_limit_login_enabled'    => 1,
			'sec_max_retries'            => 5,
			'sec_lockout_minutes'        => 15,
			'sec_honeypot_enabled'       => 1,
			'sec_generic_errors'         => 1,
			'sec_block_user_enum'        => 1,
			'sec_strong_password'        => 1,
			'sec_min_password_len'       => 8,
			'sec_revoke_sessions'        => 1,
			'sec_security_headers'       => 1,
			'sec_disable_xmlrpc'         => 1,
			'sec_block_disposable_email' => 1,
			'sec_audit_log'              => 1,
		);
	}

	public static function activate() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
		update_option( 'wms_version', WMS_VERSION );
	}

	public static function maybe_upgrade() {
		$ver = (string) get_option( 'wms_version', '' );
		if ( version_compare( $ver, WMS_VERSION, '>=' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, false );
		if ( false === $saved || ! is_array( $saved ) ) {
			update_option( self::OPTION, self::defaults() );
		} else {
			$merged = wp_parse_args( $saved, self::defaults() );
			update_option( self::OPTION, $merged );
		}
		update_option( 'wms_version', WMS_VERSION );
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function palette_key() {
		$key      = (string) self::get( 'color_palette' );
		$palettes = self::palettes();
		return isset( $palettes[ $key ] ) ? $key : 'blue';
	}

	public static function active_palette() {
		$palettes = self::palettes();
		return $palettes[ self::palette_key() ];
	}

	public static function palette_css_vars( $p = null ) {
		$p = is_array( $p ) ? $p : self::active_palette();
		return sprintf(
			'--wms-p-50:%s;--wms-p-100:%s;--wms-p-200:%s;--wms-p-300:%s;--wms-p-400:%s;--wms-p-500:%s;--wms-p-600:%s;--wms-p-700:%s;--wms-p-800:%s;--wms-p-900:%s;--wms-p-500-rgb:%s;--wms-p-600-rgb:%s;--wms-p-900-rgb:%s;--wp-admin-theme-color:%s;--wp-admin-theme-color-darker-10:%s;--wp-admin-theme-color-darker-20:%s;--wp-admin-theme-color--rgb:%s;',
			$p['50'], $p['100'], $p['200'], $p['300'], $p['400'], $p['500'], $p['600'], $p['700'], $p['800'], $p['900'],
			$p['rgb500'], $p['rgb600'], $p['rgb900'],
			$p['600'], $p['700'], $p['800'], $p['rgb600']
		);
	}

	/**
	 * Dynamic site name: reads directly from WordPress get_bloginfo('name') unless explicitly overridden.
	 *
	 * @return string
	 */
	public static function site_title() {
		$custom = trim( (string) self::get( 'brand_title' ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$blog = trim( (string) get_bloginfo( 'name' ) );
		return '' !== $blog ? $blog : 'پیشخوان وردپرس';
	}

	/**
	 * Dynamic site subtitle: reads directly from WordPress get_bloginfo('description') unless explicitly overridden.
	 *
	 * @return string
	 */
	public static function site_subtitle() {
		$custom = trim( (string) self::get( 'brand_subtitle' ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		return trim( (string) get_bloginfo( 'description' ) );
	}

	/**
	 * Sanitize sidebar menu layout configuration (reorder, custom spacers, hidden toggles).
	 *
	 * @param mixed $raw JSON string or array of menu entries.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_sidebar_menus( $raw ) {
		if ( is_string( $raw ) ) {
			$decoded = json_decode( wp_unslash( $raw ), true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean      = array();
		$seen_slugs = array();
		$sep_count  = 0;

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$type = isset( $entry['type'] ) ? sanitize_key( $entry['type'] ) : '';
			if ( 'sep' === $type ) {
				$sep_count++;
				$label   = isset( $entry['label'] ) ? trim( sanitize_text_field( (string) $entry['label'] ) ) : '';
				$clean[] = array(
					'type'  => 'sep',
					'id'    => 'wms-sep-' . $sep_count,
					'label' => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 40, 'UTF-8' ) : substr( $label, 0, 40 ),
				);
				continue;
			}
			if ( 'item' === $type ) {
				$slug = isset( $entry['slug'] ) ? trim( (string) $entry['slug'] ) : '';
				$slug = wp_strip_all_tags( $slug );
				if ( '' === $slug || isset( $seen_slugs[ $slug ] ) ) {
					continue;
				}
				$seen_slugs[ $slug ] = true;
				$clean[]             = array(
					'type'   => 'item',
					'slug'   => $slug,
					'hidden' => empty( $entry['hidden'] ) ? 0 : 1,
				);
			}
		}

		return $clean;
	}

	/**
	 * Sanitize incoming settings array.
	 *
	 * @param mixed $in Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $in ) {
		$in       = is_array( $in ) ? $in : array();
		$d        = self::defaults();
		$palettes = self::palettes();

		$pal = isset( $in['color_palette'] ) ? sanitize_key( wp_unslash( (string) $in['color_palette'] ) ) : $d['color_palette'];
		if ( ! isset( $palettes[ $pal ] ) ) {
			$pal = $d['color_palette'];
		}

		$path = isset( $in['redirect_path'] ) ? trim( sanitize_text_field( wp_unslash( (string) $in['redirect_path'] ) ) ) : $d['redirect_path'];
		$path = ltrim( $path, '/' );
		if ( 0 === strpos( $path, 'wp-admin/' ) ) {
			$path = substr( $path, 9 );
		}
		if ( '' === $path || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $path ) || false !== strpos( $path, '..' ) ) {
			$path = $d['redirect_path'];
		}

		$title = isset( $in['brand_title'] ) ? trim( sanitize_text_field( wp_unslash( (string) $in['brand_title'] ) ) ) : '';
		$sub   = isset( $in['brand_subtitle'] ) ? trim( sanitize_text_field( wp_unslash( (string) $in['brand_subtitle'] ) ) ) : '';

		// Preserve existing sidebar menu layout if form didn't send sidebar_menus field (or reset if explicitly cleared).
		$sidebar_menus = array();
		if ( array_key_exists( 'sidebar_menus', $in ) ) {
			$sidebar_menus = self::sanitize_sidebar_menus( $in['sidebar_menus'] );
		} else {
			$existing = get_option( self::OPTION, array() );
			if ( is_array( $existing ) && ! empty( $existing['sidebar_menus'] ) && is_array( $existing['sidebar_menus'] ) ) {
				$sidebar_menus = $existing['sidebar_menus'];
			}
		}

		$max_retries  = isset( $in['sec_max_retries'] ) ? (int) $in['sec_max_retries'] : (int) $d['sec_max_retries'];
		$max_retries  = max( 3, min( 20, $max_retries ) );

		$lock_minutes = isset( $in['sec_lockout_minutes'] ) ? (int) $in['sec_lockout_minutes'] : (int) $d['sec_lockout_minutes'];
		$lock_minutes = max( 5, min( 1440, $lock_minutes ) );

		$min_pwd_len  = isset( $in['sec_min_password_len'] ) ? (int) $in['sec_min_password_len'] : (int) $d['sec_min_password_len'];
		$min_pwd_len  = max( 8, min( 32, $min_pwd_len ) );

		return array(
			'color_palette'              => $pal,
			'show_admin_bar_menus'       => empty( $in['show_admin_bar_menus'] ) ? 0 : 1,
			'hide_wp_bar_defaults'       => empty( $in['hide_wp_bar_defaults'] ) ? 0 : 1,
			'header_clock'               => empty( $in['header_clock'] ) ? 0 : 1,
			'jalali_enabled'             => empty( $in['jalali_enabled'] ) ? 0 : 1,
			'persian_digits'             => empty( $in['persian_digits'] ) ? 0 : 1,
			'smooth_animations'          => empty( $in['smooth_animations'] ) ? 0 : 1,
			'frontend_font'              => empty( $in['frontend_font'] ) ? 0 : 1,
			'hide_frontend_bar'          => empty( $in['hide_frontend_bar'] ) ? 0 : 1,
			'redirect_enabled'           => empty( $in['redirect_enabled'] ) ? 0 : 1,
			'redirect_path'              => $path,
			'brand_title'                => $title,
			'brand_subtitle'             => $sub,
			'sidebar_menus'              => $sidebar_menus,
			'sec_captcha_enabled'        => empty( $in['sec_captcha_enabled'] ) ? 0 : 1,
			'sec_captcha_login'          => empty( $in['sec_captcha_login'] ) ? 0 : 1,
			'sec_captcha_register'       => empty( $in['sec_captcha_register'] ) ? 0 : 1,
			'sec_captcha_lostpass'       => empty( $in['sec_captcha_lostpass'] ) ? 0 : 1,
			'sec_limit_login_enabled'    => empty( $in['sec_limit_login_enabled'] ) ? 0 : 1,
			'sec_max_retries'            => $max_retries,
			'sec_lockout_minutes'        => $lock_minutes,
			'sec_honeypot_enabled'       => empty( $in['sec_honeypot_enabled'] ) ? 0 : 1,
			'sec_generic_errors'         => empty( $in['sec_generic_errors'] ) ? 0 : 1,
			'sec_block_user_enum'        => empty( $in['sec_block_user_enum'] ) ? 0 : 1,
			'sec_strong_password'        => empty( $in['sec_strong_password'] ) ? 0 : 1,
			'sec_min_password_len'       => $min_pwd_len,
			'sec_revoke_sessions'        => empty( $in['sec_revoke_sessions'] ) ? 0 : 1,
			'sec_security_headers'       => empty( $in['sec_security_headers'] ) ? 0 : 1,
			'sec_disable_xmlrpc'         => empty( $in['sec_disable_xmlrpc'] ) ? 0 : 1,
			'sec_block_disposable_email' => empty( $in['sec_block_disposable_email'] ) ? 0 : 1,
			'sec_audit_log'              => empty( $in['sec_audit_log'] ) ? 0 : 1,
		);
	}

	public static function redirect_url() {
		$path = (string) self::get( 'redirect_path' );
		if ( '' === $path ) {
			$path = 'index.php';
		}
		return admin_url( $path );
	}
}
