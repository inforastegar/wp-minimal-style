<?php
/**
 * Dynamic Sidebar Menu Manager:
 * - Captures all real top-level WordPress & plugin menus on every site
 * - Reorders top-level menus cleanly per user configuration
 * - Inserts custom visual dividers/spacers (with optional section title) anywhere between menus
 * - Hides selected menus cleanly via CSS class ('wms-menu-hidden') without ever breaking direct URL capability checks
 */

defined( 'ABSPATH' ) || exit;

class WMS_Menu_Manager {

	/**
	 * Snapshot of original top-level menus captured before applying custom order.
	 *
	 * @var array<int, array<string, string>>
	 */
	private static $captured = array();

	public static function init() {
		// Run very late so WooCommerce, Elementor, SEO & all custom post type menus are already registered.
		add_action( 'admin_menu', array( __CLASS__, 'capture_and_apply' ), 99999 );
	}

	/**
	 * Strip numeric update/notification counters (e.g. <span class="update-plugins">3</span>) from menu titles.
	 *
	 * @param string $raw Raw menu title HTML.
	 * @return string
	 */
	private static function clean_label( $raw ) {
		$txt = preg_replace( '#<span[^>]*class="[^"]*(?:update-plugins|awaiting-mod|pending-count|plugin-count|update-count|wc-processing-order-count)[^"]*"[^>]*>.*?</span>#is', '', (string) $raw );
		$txt = wp_strip_all_tags( (string) $txt );
		$txt = trim( preg_replace( '/\s+/u', ' ', $txt ) );
		return $txt;
	}

	/**
	 * Snapshot live global $menu and apply saved reordering, custom spacers, and visibility flags.
	 */
	public static function capture_and_apply() {
		global $menu;

		if ( ! is_array( $menu ) || empty( $menu ) ) {
			return;
		}

		// Sort by WordPress numeric slot order first.
		$ordered = $menu;
		ksort( $ordered, SORT_NUMERIC );

		self::$captured = array();
		$by_slug        = array();

		foreach ( $ordered as $slot => $item ) {
			if ( ! is_array( $item ) || empty( $item[2] ) ) {
				continue;
			}
			$classes = isset( $item[4] ) ? (string) $item[4] : '';
			$slug    = (string) $item[2];
			$is_sep  = ( false !== strpos( $classes, 'wp-menu-separator' ) || 0 === strpos( $slug, 'separator' ) );
			if ( $is_sep ) {
				continue;
			}
			$label = self::clean_label( isset( $item[0] ) ? $item[0] : '' );
			if ( '' === $label ) {
				$label = $slug;
			}
			$icon = isset( $item[6] ) ? (string) $item[6] : '';

			self::$captured[] = array(
				'slug'  => $slug,
				'label' => $label,
				'icon'  => ( 0 === strpos( $icon, 'dashicons-' ) ) ? $icon : '',
			);
			$by_slug[ $slug ] = $item;
		}

		$saved = WMS_Settings::get( 'sidebar_menus' );
		if ( ! is_array( $saved ) || empty( $saved ) ) {
			return;
		}

		$new_menu  = array();
		$used      = array();
		$pos       = 10;
		$sep_index = 0;

		foreach ( $saved as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
				continue;
			}
			if ( 'sep' === $entry['type'] ) {
				$sep_index++;
				$sep_label = isset( $entry['label'] ) ? trim( (string) $entry['label'] ) : '';
				$sep_cls   = 'wp-menu-separator wms-custom-sep' . ( '' !== $sep_label ? ' wms-custom-sep--labeled' : '' );
				// Use menu title slot [0] safely when labeled (WP core ignores [0] on standard separator unless rendered cleanly; we add a data-friendly class & keep [2] unique).
				$new_menu[ $pos ] = array(
					$sep_label,
					'read',
					'wms-separator-' . $sep_index,
					'',
					$sep_cls,
				);
				$pos += 10;
				continue;
			}

			if ( 'item' === $entry['type'] && ! empty( $entry['slug'] ) ) {
				$slug = (string) $entry['slug'];
				if ( ! isset( $by_slug[ $slug ] ) || isset( $used[ $slug ] ) ) {
					continue;
				}
				$wp_item = $by_slug[ $slug ];
				if ( ! empty( $entry['hidden'] ) ) {
					$wp_item[4] = trim( ( isset( $wp_item[4] ) ? (string) $wp_item[4] : '' ) . ' wms-menu-hidden' );
				}
				$new_menu[ $pos ] = $wp_item;
				$used[ $slug ]    = true;
				$pos             += 10;
			}
		}

		// Append any newly installed/unlisted plugin menus at the end so nothing ever disappears silently.
		foreach ( $by_slug as $slug => $wp_item ) {
			if ( isset( $used[ $slug ] ) ) {
				continue;
			}
			$new_menu[ $pos ] = $wp_item;
			$pos             += 10;
		}

		if ( ! empty( $new_menu ) ) {
			$menu = $new_menu; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	/**
	 * Return merged editor list (saved order + spacers + hidden flags + any new menus) for the Settings UI.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_editor_items() {
		$live_map = array();
		foreach ( self::$captured as $m ) {
			$live_map[ $m['slug'] ] = $m;
		}

		$saved = WMS_Settings::get( 'sidebar_menus' );
		if ( ! is_array( $saved ) || empty( $saved ) ) {
			$out = array();
			foreach ( self::$captured as $m ) {
				$out[] = array(
					'type'   => 'item',
					'slug'   => $m['slug'],
					'label'  => $m['label'],
					'icon'   => $m['icon'],
					'hidden' => 0,
				);
			}
			return $out;
		}

		$out  = array();
		$used = array();

		foreach ( $saved as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
				continue;
			}
			if ( 'sep' === $entry['type'] ) {
				$out[] = array(
					'type'  => 'sep',
					'id'    => isset( $entry['id'] ) ? (string) $entry['id'] : 'wms-sep',
					'label' => isset( $entry['label'] ) ? (string) $entry['label'] : '',
				);
				continue;
			}
			if ( 'item' === $entry['type'] && ! empty( $entry['slug'] ) ) {
				$slug = (string) $entry['slug'];
				if ( ! isset( $live_map[ $slug ] ) || isset( $used[ $slug ] ) ) {
					continue;
				}
				$m             = $live_map[ $slug ];
				$used[ $slug ] = true;
				$out[]         = array(
					'type'   => 'item',
					'slug'   => $m['slug'],
					'label'  => $m['label'],
					'icon'   => $m['icon'],
					'hidden' => empty( $entry['hidden'] ) ? 0 : 1,
				);
			}
		}

		foreach ( self::$captured as $m ) {
			if ( isset( $used[ $m['slug'] ] ) ) {
				continue;
			}
			$out[] = array(
				'type'   => 'item',
				'slug'   => $m['slug'],
				'label'  => $m['label'],
				'icon'   => $m['icon'],
				'hidden' => 0,
			);
		}

		return $out;
	}
}
