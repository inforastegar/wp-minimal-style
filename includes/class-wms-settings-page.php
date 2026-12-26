<?php
/**
 * Dashboard Settings screen under Settings -> تنظیمات پیشخوان (wp-minimal-style).
 * Accessible from WordPress Settings and directly from the Header Profile UserMenu («تنظیمات پیشخوان»).
 * Uses a dedicated admin-post.php handler so checkboxes, palettes, and sidebar menu layouts always save reliably.
 */

defined( 'ABSPATH' ) || exit;

class WMS_Settings_Page {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_wms_save_settings', array( __CLASS__, 'handle_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WMS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=wp-minimal-style' ) ) . '">تنظیمات پیشخوان</a>'
		);
		return $links;
	}

	public static function menu() {
		add_options_page(
			'تنظیمات پیشخوان',
			'تنظیمات پیشخوان',
			'manage_options',
			'wp-minimal-style',
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			'wms_settings_group',
			WMS_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WMS_Settings', 'sanitize' ),
				'default'           => WMS_Settings::defaults(),
			)
		);
	}

	/**
	 * Dedicated save handler via admin-post.php (guaranteed to work across all WordPress setups).
	 */
	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'wp-minimal-style' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wms_save_settings', 'wms_nonce' );

		$redirect = admin_url( 'options-general.php?page=wp-minimal-style' );

		// Handle one-click reset of sidebar menus back to WordPress defaults.
		if ( ! empty( $_POST['wms_reset_menus'] ) ) {
			$cur                  = WMS_Settings::all();
			$cur['sidebar_menus'] = array();
			update_option( WMS_Settings::OPTION, $cur );
			wp_safe_redirect( add_query_arg( 'wms_notice', 'menus_reset', $redirect ) );
			exit;
		}

		// Handle one-click release of all active brute-force lockouts.
		if ( ! empty( $_POST['wms_clear_lockouts'] ) ) {
			WMS_Security::clear_lockouts();
			wp_safe_redirect( add_query_arg( 'wms_notice', 'lockouts_cleared', $redirect ) );
			exit;
		}

		// Handle one-click clear of recent security audit log.
		if ( ! empty( $_POST['wms_clear_sec_logs'] ) ) {
			WMS_Security::clear_logs();
			wp_safe_redirect( add_query_arg( 'wms_notice', 'logs_cleared', $redirect ) );
			exit;
		}

		$raw   = isset( $_POST['wms_settings'] ) && is_array( $_POST['wms_settings'] ) ? $_POST['wms_settings'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$clean = WMS_Settings::sanitize( $raw );
		update_option( WMS_Settings::OPTION, $clean );

		wp_safe_redirect( add_query_arg( 'wms_notice', 'saved', $redirect ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'wp-minimal-style' ) );
		}
		$s           = WMS_Settings::all();
		$palettes    = WMS_Settings::palettes();
		$active_p    = WMS_Settings::palette_key();
		$active_pl   = $palettes[ $active_p ];
		$site_name   = trim( (string) get_bloginfo( 'name' ) );
		$site_desc   = trim( (string) get_bloginfo( 'description' ) );
		$menu_items   = WMS_Menu_Manager::get_editor_items();
		$menu_json    = wp_json_encode( $menu_items );
		$notice_code  = isset( $_GET['wms_notice'] ) ? sanitize_key( wp_unslash( $_GET['wms_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sec_logs     = WMS_Security::get_logs( 12 );
		$active_locks = WMS_Security::active_lockout_count();
		$sec_flags    = array(
			'sec_captcha_enabled', 'sec_limit_login_enabled', 'sec_honeypot_enabled',
			'sec_generic_errors', 'sec_block_user_enum', 'sec_strong_password',
			'sec_revoke_sessions', 'sec_security_headers', 'sec_disable_xmlrpc', 'sec_block_disposable_email',
		);
		$sec_active   = 0;
		foreach ( $sec_flags as $fk ) {
			if ( ! empty( $s[ $fk ] ) ) {
				$sec_active++;
			}
		}
		?>
		<div class="wrap wms-set-wrap" dir="rtl">
			<header class="wms-page-head">
				<div>
					<h1>تنظیمات پیشخوان</h1>
					<p class="wms-page-sub">شخصی‌سازی تم رنگی، حالت تاریک و روشن، امنیت ورود و ثبت‌نام (کپچا و محافظت پیشرفته)، چیدمان منوهای سایدبار، نوار ابزار وردپرس و تقویم شمسی</p>
				</div>
			</header>

			<?php if ( 'saved' === $notice_code ) : ?>
				<div class="notice notice-success is-dismissible wms-inline-notice">
					<p><strong>تنظیمات با موفقیت ذخیره شد.</strong> تغییرات بلافاصله در سراسر پیشخوان و صفحه ورود اعمال شده‌اند.</p>
				</div>
			<?php elseif ( 'menus_reset' === $notice_code ) : ?>
				<div class="notice notice-info is-dismissible wms-inline-notice">
					<p><strong>بازنشانی انجام شد.</strong> ترتیب، فاصله‌ها و نمایش منوهای سایدبار به حالت پیش‌فرض وردپرس برگشت.</p>
				</div>
			<?php elseif ( 'lockouts_cleared' === $notice_code ) : ?>
				<div class="notice notice-success is-dismissible wms-inline-notice">
					<p><strong>قفل‌های موقت آزاد شدند.</strong> تمام IPها و حساب‌های قفل‌شده در بخش ورود اکنون می‌توانند دوباره تلاش کنند.</p>
				</div>
			<?php elseif ( 'logs_cleared' === $notice_code ) : ?>
				<div class="notice notice-info is-dismissible wms-inline-notice">
					<p><strong>گزارش رویدادهای امنیتی پاک‌سازی شد.</strong></p>
				</div>
			<?php endif; ?>

			<div class="wms-set-stats wms-set-stats--four">
				<div class="wms-stat">
					<span class="wms-stat__ico">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
					</span>
					<div>
						<span class="wms-stat__lbl">تاریخ امروز (شمسی)</span>
						<b><?php echo esc_html( WMS_Jalali::today_human() ); ?></b>
					</div>
				</div>
				<div class="wms-stat wms-stat--emerald">
					<span class="wms-stat__ico">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2a10 10 0 0 0-1 19.95c1.5.14 2.5-1 2.5-2.25 0-.6-.2-1.15-.55-1.55-.35-.4-.15-1.15.45-1.15H16a6 6 0 0 0 6-6c0-5-4.5-9-10-9Z"/></svg>
					</span>
					<div>
						<span class="wms-stat__lbl">پالت رنگی فعال</span>
						<b id="wms-stat-palette-name"><?php echo esc_html( $active_pl['label'] ); ?></b>
					</div>
				</div>
				<div class="wms-stat wms-stat--sky">
					<span class="wms-stat__ico">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V4h16v3M9 20h6M12 4v16"/></svg>
					</span>
					<div>
						<span class="wms-stat__lbl">قالب پیشخوان و فونت</span>
						<b>مینیمال (روشن/تاریک) · وزیرمتن</b>
					</div>
				</div>
				<a href="#wms-security-section" class="wms-stat wms-stat--shield">
					<span class="wms-stat__ico">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
					</span>
					<div>
						<span class="wms-stat__lbl">امنیت ورود و ثبت‌نام</span>
						<b><?php echo esc_html( ( ! empty( $s['sec_captcha_enabled'] ) ? 'کپچا فعال' : 'کپچا غیرفعال' ) . ' · ' . WMS_Jalali::fa( $sec_active ) . ' از ' . WMS_Jalali::fa( count( $sec_flags ) ) . ' لایه' ); ?></b>
					</div>
				</a>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wms-set-form" id="wms-settings-form">
				<input type="hidden" name="action" value="wms_save_settings">
				<?php wp_nonce_field( 'wms_save_settings', 'wms_nonce' ); ?>

				<section class="wms-card">
					<div class="wms-card__head">
						<div>
							<h2>انتخاب تم رنگی پیشخوان</h2>
							<p class="wms-card__desc">پالت رنگی دلخواه خود را انتخاب کنید؛ تمام ۵ پالت برای هر دو حالت روشن و تاریک بهینه شده‌اند و با کلیک پیش‌نمایش زنده اعمال می‌شود.</p>
						</div>
					</div>
					<div class="wms-palettes" role="radiogroup" aria-label="انتخاب پالت رنگی پیشخوان">
						<?php foreach ( $palettes as $key => $pal ) : ?>
							<?php $checked = ( $key === $active_p ); ?>
							<label class="wms-pal-card<?php echo $checked ? ' is-selected' : ''; ?>" data-palette-card="<?php echo esc_attr( $key ); ?>">
								<input
									type="radio"
									name="wms_settings[color_palette]"
									value="<?php echo esc_attr( $key ); ?>"
									<?php checked( $key, $active_p ); ?>
									class="wms-pal-radio"
								>
								<span class="wms-pal-preview" aria-hidden="true">
									<span class="wms-pal-swatch wms-pal-swatch--main" style="background:<?php echo esc_attr( $pal['600'] ); ?>"></span>
									<span class="wms-pal-swatch wms-pal-swatch--mid" style="background:<?php echo esc_attr( $pal['400'] ); ?>"></span>
									<span class="wms-pal-swatch wms-pal-swatch--soft" style="background:<?php echo esc_attr( $pal['100'] ); ?>;border-color:<?php echo esc_attr( $pal['300'] ); ?>"></span>
									<span class="wms-pal-swatch wms-pal-swatch--dark" style="background:<?php echo esc_attr( $pal['900'] ); ?>;color:<?php echo esc_attr( $pal['200'] ); ?>">تاریک</span>
								</span>
								<span class="wms-pal-meta">
									<strong><?php echo esc_html( $pal['label'] ); ?></strong>
									<small><?php echo esc_html( $pal['desc'] ); ?></small>
								</span>
								<span class="wms-pal-check" aria-hidden="true">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="wms-card">
					<div class="wms-card__head wms-card__head--row">
						<div>
							<h2>مدیریت و چیدمان منوهای سایدبار پیشخوان</h2>
							<p class="wms-card__desc">منوهای سایدبار را با کشیدن (Drag &amp; Drop) یا دکمه‌های بالا/پایین جابه‌جا کنید، بین آن‌ها فاصله یا خط جداکننده قرار دهید و منوهای دلخواه را مخفی کنید.</p>
						</div>
						<div class="wms-menued__bar-actions">
							<button type="button" class="button" id="wms-add-sep-btn">+ افزودن فاصله / جداکننده</button>
							<button type="submit" name="wms_reset_menus" value="1" class="button wms-btn-reset" onclick="return confirm('ترتیب، فاصله‌ها و وضعیت نمایش تمام منوهای سایدبار به حالت پیش‌فرض وردپرس برگردد؟');">بازنشانی پیش‌فرض</button>
						</div>
					</div>

					<input type="hidden" id="wms-sidebar-menus-input" name="wms_settings[sidebar_menus]" value="<?php echo esc_attr( $menu_json ?: '[]' ); ?>">

					<ul id="wms-menu-editor-list" class="wms-menued" aria-label="فهرست منوهای سایدبار پیشخوان">
						<?php foreach ( $menu_items as $item ) : ?>
							<?php if ( 'sep' === $item['type'] ) : ?>
								<li class="wms-menued__row is-sep" draggable="true" data-type="sep">
									<span class="wms-menued__grip" title="برای جابه‌جایی بکشید" aria-hidden="true">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="6" r="1.2" fill="currentColor"/><circle cx="15" cy="6" r="1.2" fill="currentColor"/><circle cx="9" cy="12" r="1.2" fill="currentColor"/><circle cx="15" cy="12" r="1.2" fill="currentColor"/><circle cx="9" cy="18" r="1.2" fill="currentColor"/><circle cx="15" cy="18" r="1.2" fill="currentColor"/></svg>
									</span>
									<span class="wms-menued__sep-badge">فاصله / خط جداکننده</span>
									<input type="text" class="wms-menued__sep-input" value="<?php echo esc_attr( isset( $item['label'] ) ? $item['label'] : '' ); ?>" placeholder="عنوان اختیاری بخش (مثلاً فروشگاه) — یا خالی بگذارید" maxlength="40">
									<span class="wms-menued__acts">
										<button type="button" class="wms-ico-btn" data-act="up" title="انتقال به بالا" aria-label="انتقال به بالا">▲</button>
										<button type="button" class="wms-ico-btn" data-act="down" title="انتقال به پایین" aria-label="انتقال به پایین">▼</button>
										<button type="button" class="wms-ico-btn is-danger" data-act="del" title="حذف این فاصله" aria-label="حذف این فاصله">✕</button>
									</span>
								</li>
							<?php else : ?>
								<?php $is_hidden = ! empty( $item['hidden'] ); ?>
								<li class="wms-menued__row<?php echo $is_hidden ? ' is-hidden' : ''; ?>" draggable="true" data-type="item" data-slug="<?php echo esc_attr( $item['slug'] ); ?>" data-hidden="<?php echo $is_hidden ? '1' : '0'; ?>">
									<span class="wms-menued__grip" title="برای جابه‌جایی بکشید" aria-hidden="true">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="9" cy="6" r="1.2" fill="currentColor"/><circle cx="15" cy="6" r="1.2" fill="currentColor"/><circle cx="9" cy="12" r="1.2" fill="currentColor"/><circle cx="15" cy="12" r="1.2" fill="currentColor"/><circle cx="9" cy="18" r="1.2" fill="currentColor"/><circle cx="15" cy="18" r="1.2" fill="currentColor"/></svg>
									</span>
									<span class="wms-menued__icon dashicons <?php echo esc_attr( ! empty( $item['icon'] ) ? $item['icon'] : 'dashicons-admin-generic' ); ?>" aria-hidden="true"></span>
									<span class="wms-menued__info">
										<strong class="wms-menued__title"><?php echo esc_html( $item['label'] ); ?></strong>
										<code class="wms-menued__slug" dir="ltr"><?php echo esc_html( $item['slug'] ); ?></code>
									</span>
									<span class="wms-menued__state"><?php echo $is_hidden ? 'مخفی' : 'نمایش'; ?></span>
									<span class="wms-menued__acts">
										<button type="button" class="wms-ico-btn" data-act="up" title="انتقال به بالا" aria-label="انتقال به بالا">▲</button>
										<button type="button" class="wms-ico-btn" data-act="down" title="انتقال به پایین" aria-label="انتقال به پایین">▼</button>
										<button type="button" class="wms-ico-btn" data-act="sep-after" title="افزودن فاصله زیر این منو" aria-label="افزودن فاصله زیر این منو">＋ فاصله</button>
										<button type="button" class="wms-ico-btn wms-eye-btn" data-act="toggle-hide" title="<?php echo $is_hidden ? 'نمایش مجدد منو' : 'مخفی کردن منو'; ?>" aria-pressed="<?php echo $is_hidden ? 'true' : 'false'; ?>">
											<?php echo $is_hidden ? 'نمایش' : 'مخفی'; ?>
										</button>
									</span>
								</li>
							<?php endif; ?>
						<?php endforeach; ?>
					</ul>
					<p class="wms-hint" style="margin-top:10px;">منوهای مخفی‌شده تنها از سایدبار پنهان می‌شوند و دسترسی مستقیم به آن‌ها حفظ می‌شود؛ همچنین از منوی حساب کاربری هدر همیشه به «تنظیمات پیشخوان» دسترسی خواهید داشت.</p>
				</section>

				<section class="wms-card wms-sec-card" id="wms-security-section">
					<div class="wms-card__head wms-card__head--row">
						<div>
							<h2 class="wms-sec-heading">
								<span class="wms-sec-heading__ico" aria-hidden="true">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
								</span>
								<span>امنیت صفحه ورود، ثبت‌نام و بازیابی رمز عبور</span>
							</h2>
							<p class="wms-card__desc">مدیریت کپچای تصویری عددی تک‌بارمصرف، جلوگیری از حملات Brute-Force، تله ضد ربات، جلوگیری از شناسایی کاربران، سیاست رمز عبور قوی، بستن نشست‌ها و گزارش رویدادهای امنیتی.</p>
						</div>
						<div class="wms-sec-badges">
							<span class="wms-sec-pill <?php echo ! empty( $s['sec_captcha_enabled'] ) ? 'is-ok' : 'is-muted'; ?>">
								<?php echo ! empty( $s['sec_captcha_enabled'] ) ? 'کپچای تصویری فعال' : 'کپچای تصویری غیرفعال'; ?>
							</span>
							<?php if ( $active_locks > 0 ) : ?>
								<span class="wms-sec-pill is-warn">
									<?php echo esc_html( WMS_Jalali::fa( $active_locks ) . ' قفل فعال' ); ?>
								</span>
							<?php endif; ?>
						</div>
					</div>

					<div class="wms-sec-group">
						<h3 class="wms-sec-subhead">۱. کد امنیتی تصویر (کپچای عددی تک‌بارمصرف)</h3>
						<div class="wms-stack">
							<label class="wms-check wms-check--strong">
								<input type="checkbox" id="wms-sec-captcha-master" name="wms_settings[sec_captcha_enabled]" value="1" <?php checked( 1, (int) $s['sec_captcha_enabled'] ); ?>>
								<span>فعال‌سازی کپچای تصویری عددی (۵ رقمی، تک‌بارمصرف با رمزنگاری HMAC، محدودیت نرخ IP و اعتبار ۱۲۰ ثانیه‌ای)</span>
							</label>
							<div class="wms-sec-subchecks<?php echo empty( $s['sec_captcha_enabled'] ) ? ' is-dim' : ''; ?>" id="wms-sec-captcha-scopes">
								<label class="wms-check">
									<input type="checkbox" name="wms_settings[sec_captcha_login]" value="1" <?php checked( 1, (int) $s['sec_captcha_login'] ); ?>>
									<span>اعمال کپچا در فرم ورود (<code>wp-login.php</code> و فرم ورود ووکامرس)</span>
								</label>
								<label class="wms-check">
									<input type="checkbox" name="wms_settings[sec_captcha_register]" value="1" <?php checked( 1, (int) $s['sec_captcha_register'] ); ?>>
									<span>اعمال کپچا در فرم ثبت‌نام کاربران جدید (وردپرس و ووکامرس)</span>
								</label>
								<label class="wms-check">
									<input type="checkbox" name="wms_settings[sec_captcha_lostpass]" value="1" <?php checked( 1, (int) $s['sec_captcha_lostpass'] ); ?>>
									<span>اعمال کپچا در فرم فراموشی و بازیابی رمز عبور</span>
								</label>
							</div>
						</div>
					</div>

					<hr class="wms-sep">

					<div class="wms-sec-group">
						<div class="wms-sec-group__row">
							<h3 class="wms-sec-subhead">۲. محدودسازی تلاش‌های ناموفق ورود (ضد Brute-Force)</h3>
							<?php if ( $active_locks > 0 ) : ?>
								<button type="submit" name="wms_clear_lockouts" value="1" class="button wms-btn-unlock">آزادسازی <?php echo esc_html( WMS_Jalali::fa( $active_locks ) ); ?> قفل فعال</button>
							<?php endif; ?>
						</div>
						<div class="wms-stack">
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_limit_login_enabled]" value="1" <?php checked( 1, (int) $s['sec_limit_login_enabled'] ); ?>>
								<span>قفل موقت IP و حساب پس از تلاش‌های ناموفق متوالی (به همراه محدودیت نرخ ثبت‌نام و بازیابی رمز با پاسخ HTTP 429)</span>
							</label>
							<div class="wms-grid2 wms-sec-nums">
								<label class="wms-field">
									<span>حداکثر تلاش ناموفق مجاز (بین ۳ تا ۲۰)</span>
									<input type="number" class="wms-input" dir="ltr" min="3" max="20" name="wms_settings[sec_max_retries]" value="<?php echo (int) $s['sec_max_retries']; ?>">
								</label>
								<label class="wms-field">
									<span>مدت قفل موقت به دقیقه (بین ۵ تا ۱۴۴۰)</span>
									<input type="number" class="wms-input" dir="ltr" min="5" max="1440" name="wms_settings[sec_lockout_minutes]" value="<?php echo (int) $s['sec_lockout_minutes']; ?>">
								</label>
							</div>
						</div>
					</div>

					<hr class="wms-sep">

					<div class="wms-sec-group">
						<h3 class="wms-sec-subhead">۳. محافظت چندلایه صفحه ورود، ثبت‌نام، رمز عبور و نشست‌ها</h3>
						<div class="wms-stack">
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_honeypot_enabled]" value="1" <?php checked( 1, (int) $s['sec_honeypot_enabled'] ); ?>>
								<span>تله ضد ربات نامرئی (Honeypot) به همراه امضای زمانی HMAC برای مسدودسازی ربات‌های خودکار</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_generic_errors]" value="1" <?php checked( 1, (int) $s['sec_generic_errors'] ); ?>>
								<span>خنثی‌سازی خطاهای ورود (نمایش پیام یکسان «نام کاربری یا رمز عبور نادرست است» برای جلوگیری از افشای وجود حساب)</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_block_user_enum]" value="1" <?php checked( 1, (int) $s['sec_block_user_enum'] ); ?>>
								<span>جلوگیری از شناسایی نام کاربری مدیران از طریق <code>/?author=1</code> و مسدودسازی دسترسی ناشناس به <code>/wp-json/wp/v2/users</code></span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_strong_password]" value="1" <?php checked( 1, (int) $s['sec_strong_password'] ); ?>>
								<span>الزام به رمز عبور امن (ترکیب حروف انگلیسی و اعداد) در ثبت‌نام، بازیابی رمز، ویرایش پروفایل و پنجره تغییر رمز</span>
							</label>
							<div class="wms-sec-nums wms-sec-nums--single">
								<label class="wms-field">
									<span>حداقل طول مجاز رمز عبور (بین ۸ تا ۳۲ کاراکتر)</span>
									<input type="number" class="wms-input" dir="ltr" min="8" max="32" name="wms_settings[sec_min_password_len]" value="<?php echo (int) $s['sec_min_password_len']; ?>">
								</label>
							</div>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_revoke_sessions]" value="1" <?php checked( 1, (int) $s['sec_revoke_sessions'] ); ?>>
								<span>خروج خودکار سایر دستگاه‌ها (بستن نشست‌های دیگر) بلافاصله پس از تغییر یا بازیابی رمز عبور</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_security_headers]" value="1" <?php checked( 1, (int) $s['sec_security_headers'] ); ?>>
								<span>ارسال هدرهای امنیتی صفحه ورود (ضد Clickjacking، جلوگیری از کش مرورگر، <code>nosniff</code>، <code>noindex</code> و حذف نسخه وردپرس)</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_disable_xmlrpc]" value="1" <?php checked( 1, (int) $s['sec_disable_xmlrpc'] ); ?>>
								<span>غیرفعال‌سازی XML-RPC و مسدودسازی حملات <code>system.multicall</code> و Pingback</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_block_disposable_email]" value="1" <?php checked( 1, (int) $s['sec_block_disposable_email'] ); ?>>
								<span>جلوگیری از ثبت‌نام با ایمیل‌های موقت و یک‌بارمصرف (مانند Mailinator، TempMail، GuerrillaMail و…)</span>
							</label>
							<label class="wms-check">
								<input type="checkbox" name="wms_settings[sec_audit_log]" value="1" <?php checked( 1, (int) $s['sec_audit_log'] ); ?>>
								<span>ثبت گزارش رویدادهای امنیتی اخیر ورود و ثبت‌نام (حداکثر ۵۰ رویداد اخیر)</span>
							</label>
						</div>
					</div>

					<?php if ( ! empty( $s['sec_audit_log'] ) ) : ?>
						<hr class="wms-sep">
						<div class="wms-sec-group">
							<div class="wms-sec-group__row">
								<h3 class="wms-sec-subhead">۴. گزارش رویدادهای امنیتی اخیر</h3>
								<?php if ( ! empty( $sec_logs ) ) : ?>
									<button type="submit" name="wms_clear_sec_logs" value="1" class="button wms-btn-reset" onclick="return confirm('گزارش رویدادهای امنیتی پاک شود؟');">پاک‌سازی گزارش</button>
								<?php endif; ?>
							</div>
							<?php if ( empty( $sec_logs ) ) : ?>
								<p class="wms-sec-empty">هنوز رویداد امنیتی ثبت نشده است. تلاش‌های ورود ناموفق، قفل‌های موقت، خطاهای کپچا و ورودهای مدیر در این بخش نمایش داده می‌شوند.</p>
							<?php else : ?>
								<div class="wms-sec-log-wrap">
									<table class="wms-sec-log">
										<thead>
											<tr>
												<th>رویداد</th>
												<th>کاربر</th>
												<th>نشانی IP</th>
												<th>زمان (تهران)</th>
											</tr>
										</thead>
										<tbody>
											<?php
											$badge_map = array(
												'admin_login'      => array( 'ورود مدیر', 'is-ok' ),
												'register'         => array( 'ثبت‌نام', 'is-ok' ),
												'password_reset'   => array( 'بازیابی رمز', 'is-info' ),
												'password_change'  => array( 'تغییر رمز', 'is-info' ),
												'unlock_all'       => array( 'آزادسازی', 'is-info' ),
												'login_failed'     => array( 'ورود ناموفق', 'is-warn' ),
												'captcha_fail'     => array( 'خطای کپچا', 'is-warn' ),
												'lockout'          => array( 'قفل موقت', 'is-err' ),
												'honeypot'         => array( 'ربات مسدود', 'is-err' ),
												'rate_limit'       => array( 'محدودیت نرخ', 'is-err' ),
												'user_enum'        => array( 'اسکن کاربر', 'is-err' ),
												'disposable_email' => array( 'ایمیل موقت', 'is-warn' ),
											);
											$tz        = new DateTimeZone( 'Asia/Tehran' );
											foreach ( $sec_logs as $ev ) :
												$et   = isset( $ev['type'] ) ? (string) $ev['type'] : '';
												$meta = isset( $badge_map[ $et ] ) ? $badge_map[ $et ] : array( $et ?: 'رویداد', 'is-muted' );
												$when = ! empty( $ev['ts'] ) ? WMS_Jalali::format( 'Y/m/d H:i', (int) $ev['ts'], $tz ) : '—';
												?>
												<tr>
													<td>
														<span class="wms-sec-tag <?php echo esc_attr( $meta[1] ); ?>"><?php echo esc_html( $meta[0] ); ?></span>
														<span class="wms-sec-log__msg"><?php echo esc_html( isset( $ev['msg'] ) ? $ev['msg'] : '' ); ?></span>
													</td>
													<td><code><?php echo esc_html( ! empty( $ev['user'] ) ? $ev['user'] : '—' ); ?></code></td>
													<td dir="ltr"><code><?php echo esc_html( ! empty( $ev['ip'] ) ? $ev['ip'] : '—' ); ?></code></td>
													<td dir="ltr" class="wms-sec-log__time"><?php echo esc_html( $when ); ?></td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</section>

				<section class="wms-card">
					<h2>هدر و منوهای نوار ابزار وردپرس</h2>
					<div class="wms-stack">
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[show_admin_bar_menus]" value="1" <?php checked( 1, (int) $s['show_admin_bar_menus'] ); ?>>
							<span>نمایش منوهای نوار ابزار وردپرس و سایر افزونه‌ها در همان سطر هدر (در موبایل به‌صورت منوی دراپ‌داون)</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[hide_wp_bar_defaults]" value="1" <?php checked( 1, (int) $s['hide_wp_bar_defaults'] ); ?>>
							<span>مخفی‌سازی منوهای پیش‌فرض وردپرس در نوار ابزار (تنها منوهای افزوده‌شده توسط سایر افزونه‌ها نمایش داده شوند)</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[header_clock]" value="1" <?php checked( 1, (int) $s['header_clock'] ); ?>>
							<span>نمایش تاریخ و ساعت زنده به وقت تهران در هدر (سمت راست دکمه دارک/لایت)</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[hide_frontend_bar]" value="1" <?php checked( 1, (int) $s['hide_frontend_bar'] ); ?>>
							<span>مخفی‌سازی نوار ابزار بالای وردپرس در نمای کاربری سایت (فرانت‌اند)</span>
						</label>
					</div>
				</section>

				<section class="wms-card">
					<h2>تقویم شمسی، تایپوگرافی و انیمیشن</h2>
					<div class="wms-stack">
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[jalali_enabled]" value="1" <?php checked( 1, (int) $s['jalali_enabled'] ); ?>>
							<span>تبدیل خودکار تاریخ‌های نمایشی وردپرس به تقویم شمسی (جلالی)</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[persian_digits]" value="1" <?php checked( 1, (int) $s['persian_digits'] ); ?>>
							<span>نمایش ارقام فارسی (۰ تا ۹) در تاریخ‌ها و ساعت هدر</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[frontend_font]" value="1" <?php checked( 1, (int) $s['frontend_font'] ); ?>>
							<span>اعمال فونت محلی وزیرمتن در نمای کاربری سایت (فرانت‌اند) و ویرایشگر بلوک</span>
						</label>
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[smooth_animations]" value="1" <?php checked( 1, (int) $s['smooth_animations'] ); ?>>
							<span>فعال‌سازی انیمیشن نرم ورود، انتقال صفحات و نوار پیشرفت بالای پیشخوان</span>
						</label>
					</div>
				</section>

				<section class="wms-card">
					<h2>نام سایت و هدایت پس از ورود (اختیاری)</h2>
					<div class="wms-stack">
						<div class="wms-grid2">
							<label class="wms-field">
								<span>عنوان دلخواه هدر و صفحه ورود</span>
								<input type="text" class="wms-input" name="wms_settings[brand_title]" value="<?php echo esc_attr( $s['brand_title'] ); ?>" placeholder="<?php echo esc_attr( $site_name ?: 'نام سایت وردپرس' ); ?>">
								<span class="wms-hint">در صورت خالی بودن، به‌صورت خودکار از <strong>نام سایت</strong> در تنظیمات عمومی وردپرس فراخوانی می‌شود و تصویر <strong>فاوایکون سایت</strong> نیز به‌صورت خودکار در سمت راست آن نمایش داده می‌شود.</span>
							</label>
							<label class="wms-field">
								<span>زیرعنوان دلخواه صفحه ورود</span>
								<input type="text" class="wms-input" name="wms_settings[brand_subtitle]" value="<?php echo esc_attr( $s['brand_subtitle'] ); ?>" placeholder="<?php echo esc_attr( $site_desc ?: 'معرفی کوتاه سایت' ); ?>">
								<span class="wms-hint">در صورت خالی بودن، از معرفی کوتاه (Tagline) سایت فراخوانی می‌شود.</span>
							</label>
						</div>
						<hr class="wms-sep">
						<label class="wms-check">
							<input type="checkbox" name="wms_settings[redirect_enabled]" value="1" <?php checked( 1, (int) $s['redirect_enabled'] ); ?>>
							<span>هدایت خودکار کاربران پس از ورود به مسیر دلخواه داخل پیشخوان</span>
						</label>
						<label class="wms-field">
							<span>مسیر مقصد پس از ورود (نسبت به <code>wp-admin/</code>)</span>
							<input type="text" class="wms-input" dir="ltr" name="wms_settings[redirect_path]" value="<?php echo esc_attr( $s['redirect_path'] ); ?>" placeholder="index.php">
							<span class="wms-hint">مثال: <code>index.php</code> یا <code>edit.php?post_type=shop_order</code></span>
						</label>
					</div>
				</section>

				<p class="submit wms-submit-bar">
					<button type="submit" class="button button-primary" id="wms-save-btn">ذخیره تنظیمات پیشخوان</button>
				</p>
			</form>
		</div>
		<?php
	}
}
