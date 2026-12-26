<?php
/**
 * Jalali (Shamsi) calendar & Persian localization engine for WordPress.
 * Safely converts human-readable WordPress dates while never corrupting ISO, SQL, RSS, REST, or cron dates.
 */

defined( 'ABSPATH' ) || exit;

class WMS_Jalali {

	const BREAKS = array( -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178 );

	const MONTHS = array(
		1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد',
		4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
		7 => 'مهر', 8 => 'آبان', 9 => 'آذر',
		10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
	);

	const MONTHS_SHORT = array(
		1 => 'فرو', 2 => 'ارد', 3 => 'خرد',
		4 => 'تیر', 5 => 'مرد', 6 => 'شهر',
		7 => 'مهر', 8 => 'آبا', 9 => 'آذر',
		10 => 'دی', 11 => 'بهم', 12 => 'اسف',
	);

	/** PHP date('w'): 0=Sunday .. 6=Saturday */
	const WEEKDAYS_PHP = array(
		0 => 'یکشنبه',
		1 => 'دوشنبه',
		2 => 'سه‌شنبه',
		3 => 'چهارشنبه',
		4 => 'پنجشنبه',
		5 => 'جمعه',
		6 => 'شنبه',
	);

	const WEEKDAYS_SHORT_PHP = array(
		0 => 'ی',
		1 => 'د',
		2 => 'س',
		3 => 'چ',
		4 => 'پ',
		5 => 'ج',
		6 => 'ش',
	);

	private static $in_filter = false;

	public static function init() {
		if ( ! WMS_Settings::get( 'jalali_enabled' ) ) {
			return;
		}
		add_filter( 'wp_date', array( __CLASS__, 'filter_wp_date' ), 20, 4 );
		add_filter( 'date_i18n', array( __CLASS__, 'filter_date_i18n' ), 20, 4 );
		add_filter( 'get_the_date', array( __CLASS__, 'filter_post_date' ), 20, 3 );
		add_filter( 'get_the_modified_date', array( __CLASS__, 'filter_post_modified_date' ), 20, 3 );
		add_filter( 'get_comment_date', array( __CLASS__, 'filter_comment_date' ), 20, 3 );
	}

	private static function idiv( $a, $b ) {
		return (int) ( $a / $b );
	}

	private static function imod( $a, $b ) {
		return $a - self::idiv( $a, $b ) * $b;
	}

	private static function jal_cal( $jy ) {
		$gy    = $jy + 621;
		$leapJ = -14;
		$jp    = self::BREAKS[0];
		$jump  = 0;
		$len   = count( self::BREAKS );
		for ( $i = 1; $i < $len; $i++ ) {
			$jm   = self::BREAKS[ $i ];
			$jump = $jm - $jp;
			if ( $jy < $jm ) {
				break;
			}
			$leapJ += self::idiv( $jump, 33 ) * 8 + self::idiv( self::imod( $jump, 33 ), 4 );
			$jp     = $jm;
		}
		$n      = $jy - $jp;
		$leapJ += self::idiv( $n, 33 ) * 8 + self::idiv( self::imod( $n, 33 ) + 3, 4 );
		if ( 4 === self::imod( $jump, 33 ) && 4 === ( $jump - $n ) ) {
			$leapJ++;
		}
		$leapG = self::idiv( $gy, 4 ) - self::idiv( ( self::idiv( $gy, 100 ) + 1 ) * 3, 4 ) - 150;
		$march = 20 + $leapJ - $leapG;
		if ( ( $jump - $n ) < 6 ) {
			$n = $n - $jump + self::idiv( $jump + 4, 33 ) * 33;
		}
		$leap = self::imod( self::imod( $n + 1, 33 ) - 1, 4 );
		if ( -1 === $leap ) {
			$leap = 4;
		}
		return array(
			'leap'  => $leap,
			'gy'    => $gy,
			'march' => $march,
		);
	}

	private static function g2d( $gy, $gm, $gd ) {
		$d = self::idiv( ( $gy + self::idiv( $gm - 8, 6 ) + 100100 ) * 1461, 4 )
			+ self::idiv( 153 * self::imod( $gm + 9, 12 ) + 2, 5 )
			+ $gd - 34840408;
		return $d - self::idiv( self::idiv( $gy + 100100 + self::idiv( $gm - 8, 6 ), 100 ) * 3, 4 ) + 752;
	}

	private static function d2g( $jdn ) {
		$j  = 4 * $jdn + 139361631;
		$j += self::idiv( self::idiv( 4 * $jdn + 183187720, 146097 ) * 3, 4 ) * 4 - 3908;
		$i  = self::idiv( self::imod( $j, 1461 ), 4 ) * 5 + 308;
		$gd = self::idiv( self::imod( $i, 153 ), 5 ) + 1;
		$gm = self::imod( self::idiv( $i, 153 ), 12 ) + 1;
		$gy = self::idiv( $j, 1461 ) - 100100 + self::idiv( 8 - $gm, 6 );
		return array( $gy, $gm, $gd );
	}

	private static function j2d( $jy, $jm, $jd ) {
		$r = self::jal_cal( $jy );
		return self::g2d( $r['gy'], 3, $r['march'] ) + ( $jm - 1 ) * 31 - self::idiv( $jm, 7 ) * ( $jm - 7 ) + $jd - 1;
	}

	private static function d2j( $jdn ) {
		$g  = self::d2g( $jdn );
		$gy = $g[0];
		$jy = $gy - 621;
		$r  = self::jal_cal( $jy );
		$k  = $jdn - self::g2d( $gy, 3, $r['march'] );
		if ( $k >= 0 ) {
			if ( $k <= 185 ) {
				return array( $jy, 1 + self::idiv( $k, 31 ), self::imod( $k, 31 ) + 1 );
			}
			$k -= 186;
		} else {
			$jy--;
			$k += 179;
			if ( 1 === $r['leap'] ) {
				$k++;
			}
		}
		return array( $jy, 7 + self::idiv( $k, 30 ), self::imod( $k, 30 ) + 1 );
	}

	public static function g2j( $gy, $gm, $gd ) {
		return self::d2j( self::g2d( (int) $gy, (int) $gm, (int) $gd ) );
	}

	public static function j2g( $jy, $jm, $jd ) {
		return self::d2g( self::j2d( (int) $jy, (int) $jm, (int) $jd ) );
	}

	public static function is_leap( $jy ) {
		$r = self::jal_cal( (int) $jy );
		return 0 === $r['leap'];
	}

	public static function month_length( $jy, $jm ) {
		$jm = (int) $jm;
		if ( $jm <= 6 ) {
			return 31;
		}
		if ( $jm <= 11 ) {
			return 30;
		}
		return self::is_leap( $jy ) ? 30 : 29;
	}

	public static function fa( $str ) {
		if ( ! WMS_Settings::get( 'persian_digits' ) ) {
			return (string) $str;
		}
		return strtr( (string) $str, array(
			'0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
			'5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
		) );
	}

	public static function to_latin( $str ) {
		return strtr( (string) $str, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		) );
	}

	public static function timezone( $tz = null ) {
		if ( $tz instanceof DateTimeZone ) {
			return $tz;
		}
		if ( function_exists( 'wp_timezone' ) ) {
			$wp_tz = wp_timezone();
			if ( $wp_tz instanceof DateTimeZone ) {
				return $wp_tz;
			}
		}
		return new DateTimeZone( 'Asia/Tehran' );
	}

	public static function format( $format, $timestamp = null, $timezone = null, $persian = null ) {
		$ts = ( null === $timestamp ) ? time() : (int) $timestamp;
		$tz = self::timezone( $timezone );
		$dt = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );

		$gy = (int) $dt->format( 'Y' );
		$gm = (int) $dt->format( 'n' );
		$gd = (int) $dt->format( 'j' );
		$w  = (int) $dt->format( 'w' );

		list( $jy, $jm, $jd ) = self::g2j( $gy, $gm, $gd );

		$day_of_year = ( $jm <= 6 )
			? ( $jm - 1 ) * 31 + $jd - 1
			: 186 + ( $jm - 7 ) * 30 + $jd - 1;

		$out = '';
		$len = strlen( $format );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $format[ $i ];
			if ( '\\' === $ch ) {
				if ( $i + 1 < $len ) {
					$out .= $format[ ++$i ];
				}
				continue;
			}
			switch ( $ch ) {
				case 'Y':
					$out .= sprintf( '%04d', $jy );
					break;
				case 'y':
					$out .= sprintf( '%02d', $jy % 100 );
					break;
				case 'm':
					$out .= sprintf( '%02d', $jm );
					break;
				case 'n':
					$out .= (string) $jm;
					break;
				case 'F':
					$out .= self::MONTHS[ $jm ];
					break;
				case 'M':
					$out .= self::MONTHS_SHORT[ $jm ];
					break;
				case 'd':
					$out .= sprintf( '%02d', $jd );
					break;
				case 'j':
					$out .= (string) $jd;
					break;
				case 'l':
					$out .= self::WEEKDAYS_PHP[ $w ];
					break;
				case 'D':
					$out .= self::WEEKDAYS_SHORT_PHP[ $w ];
					break;
				case 't':
					$out .= (string) self::month_length( $jy, $jm );
					break;
				case 'L':
					$out .= self::is_leap( $jy ) ? '1' : '0';
					break;
				case 'z':
					$out .= (string) $day_of_year;
					break;
				case 'a':
					$out .= ( 'am' === $dt->format( 'a' ) ) ? 'ق.ظ' : 'ب.ظ';
					break;
				case 'A':
					$out .= ( 'AM' === $dt->format( 'A' ) ) ? 'قبل از ظهر' : 'بعد از ظهر';
					break;
				case 'S':
					$out .= 'م';
					break;
				case 'H':
				case 'G':
				case 'h':
				case 'g':
				case 'i':
				case 's':
				case 'w':
				case 'U':
				case 'O':
				case 'P':
				case 'T':
					$out .= $dt->format( $ch );
					break;
				default:
					$out .= $ch;
					break;
			}
		}

		$use_fa = ( null === $persian ) ? (bool) WMS_Settings::get( 'persian_digits' ) : (bool) $persian;
		return $use_fa ? strtr( $out, array(
			'0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
			'5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
		) ) : $out;
	}

	public static function today_human() {
		return self::format( 'l j F Y', time(), new DateTimeZone( 'Asia/Tehran' ) );
	}

	public static function should_convert_format( $format ) {
		if ( ! is_string( $format ) || '' === trim( $format ) ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			return false;
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return false;
		}
		if ( function_exists( 'is_feed' ) && is_feed() ) {
			return false;
		}

		$clean         = preg_replace( '/\\\\./', '', $format );
		$machine_exact = array(
			'c', 'r', 'U', 'Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s',
			'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:sO', 'Y-m-d\TH:i:s\Z', 'Ymd', 'Ym',
			'D, d M Y H:i:s +0000', 'D, d M Y H:i:s O', 'D, d M Y H:i:s T',
			'H:i:s', 'G', 'i', 's', 'Y', 'm', 'd', 'n', 'j', 'w', 'W', 'I', 'O', 'P', 'Z', 'e',
		);
		if ( in_array( $format, $machine_exact, true ) || in_array( $clean, $machine_exact, true ) ) {
			return false;
		}
		if ( preg_match( '/Y-m-d|[crUOPTZe]/', $clean ) ) {
			return false;
		}
		return (bool) preg_match( '/[YymnFMdjlD]/', $clean );
	}

	public static function filter_wp_date( $date, $format, $timestamp, $timezone ) {
		if ( self::$in_filter || ! self::should_convert_format( $format ) ) {
			return $date;
		}
		self::$in_filter = true;
		$res             = self::format( $format, $timestamp, $timezone );
		self::$in_filter = false;
		return $res;
	}

	public static function filter_date_i18n( $date, $format, $timestamp, $gmt ) {
		if ( self::$in_filter || ! self::should_convert_format( $format ) ) {
			return $date;
		}
		if ( is_string( $date ) && preg_match( '/[۰-۹]|فروردین|اردیبهشت|خرداد|تیر|مرداد|شهریور|مهر|آبان|آذر|بهمن|اسفند|شنبه/u', $date ) ) {
			return $date;
		}
		$tz              = new DateTimeZone( 'UTC' );
		self::$in_filter = true;
		$res             = self::format( $format, $timestamp, $tz );
		self::$in_filter = false;
		return $res;
	}

	public static function filter_post_date( $the_date, $format, $post ) {
		if ( self::$in_filter ) {
			return $the_date;
		}
		$fmt = '' !== (string) $format ? (string) $format : (string) get_option( 'date_format', 'j F Y' );
		if ( ! self::should_convert_format( $fmt ) ) {
			return $the_date;
		}
		$p = get_post( $post );
		if ( ! $p || empty( $p->post_date_gmt ) || '0000-00-00 00:00:00' === $p->post_date_gmt ) {
			return $the_date;
		}
		$ts = strtotime( $p->post_date_gmt . ' UTC' );
		if ( false === $ts ) {
			return $the_date;
		}
		self::$in_filter = true;
		$res             = self::format( $fmt, $ts );
		self::$in_filter = false;
		return $res;
	}

	public static function filter_post_modified_date( $the_time, $format, $post ) {
		if ( self::$in_filter ) {
			return $the_time;
		}
		$fmt = '' !== (string) $format ? (string) $format : (string) get_option( 'date_format', 'j F Y' );
		if ( ! self::should_convert_format( $fmt ) ) {
			return $the_time;
		}
		$p = get_post( $post );
		if ( ! $p || empty( $p->post_modified_gmt ) || '0000-00-00 00:00:00' === $p->post_modified_gmt ) {
			return $the_time;
		}
		$ts = strtotime( $p->post_modified_gmt . ' UTC' );
		if ( false === $ts ) {
			return $the_time;
		}
		self::$in_filter = true;
		$res             = self::format( $fmt, $ts );
		self::$in_filter = false;
		return $res;
	}

	public static function filter_comment_date( $date, $format, $comment ) {
		if ( self::$in_filter ) {
			return $date;
		}
		$fmt = '' !== (string) $format ? (string) $format : (string) get_option( 'date_format', 'j F Y' );
		if ( ! self::should_convert_format( $fmt ) ) {
			return $date;
		}
		if ( ! is_object( $comment ) || empty( $comment->comment_date_gmt ) ) {
			return $date;
		}
		$ts = strtotime( $comment->comment_date_gmt . ' UTC' );
		if ( false === $ts ) {
			return $date;
		}
		self::$in_filter = true;
		$res             = self::format( $fmt, $ts );
		self::$in_filter = false;
		return $res;
	}
}
