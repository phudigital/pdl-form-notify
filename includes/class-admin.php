<?php
/**
 * Trang Cài đặt → Thông báo form. Mọi thao tác qua một điểm AJAX (`pdlfn`, tham số `op`),
 * máy chủ trả HTML các khung cần vẽ lại → JS thay đúng khung đó.
 * Bảo mật: manage_options + nonce; token không bao giờ in ra; chat_id chỉ hiện 4 số cuối
 * (riêng kết quả "Tìm chat_id" trả về trình duyệt quản trị viên để chọn).
 *
 * Giao diện 2.2.0: web app phẳng — thanh điều hướng trái có icon, mọi nút có icon + chữ,
 * tab Tổng quan có "đường đi của tin" + các bước thiết lập, tab Hướng dẫn riêng.
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Admin {

	const SLUG = 'pdl-form-notify';

	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_pdlfn', array( __CLASS__, 'ajax' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PDLFN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function url() {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	public static function menu() {
		self::$hook = add_options_page( 'Thông báo form', 'Thông báo form', 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Cài đặt</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'pdlfn-admin', PDLFN_URL . 'assets/admin.css', array(), PDLFN_VERSION );
		wp_enqueue_script( 'pdlfn-admin', PDLFN_URL . 'assets/admin.js', array(), PDLFN_VERSION, true );
		wp_localize_script(
			'pdlfn-admin',
			'PDLFN',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'pdlfn' ),
				'icons' => array(
					'ok'    => self::icon( 'check-circle' ),
					'bad'   => self::icon( 'alert' ),
					'x'     => self::icon( 'x' ),
					'plus'  => self::icon( 'user-plus' ),
					'stop'  => self::icon( 'stop' ),
					'clock' => self::icon( 'clock' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Icon + nút                                                          */
	/* ------------------------------------------------------------------ */

	/** Icon SVG nét 24×24 (vẽ riêng cho plugin, dùng currentColor). */
	public static function icon( $name, $size = 18 ) {
		static $paths = array(
			'overview'     => '<path d="M4 14a8 8 0 0 1 16 0"/><path d="M12 14l3.5-3.5"/><circle cx="12" cy="14" r="1.3"/><path d="M4 19.5h16"/>',
			'antenna'      => '<circle cx="12" cy="10" r="2"/><path d="M12 12v9"/><path d="M8.2 6.6a5.2 5.2 0 0 0 0 6.8M15.8 6.6a5.2 5.2 0 0 1 0 6.8M5.2 3.8a9 9 0 0 0 0 12.4M18.8 3.8a9 9 0 0 1 0 12.4"/>',
			'form'         => '<rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M8 8h8M8 12h8M8 16h4.5"/>',
			'message'      => '<path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v9a1.5 1.5 0 0 1-1.5 1.5H9.5L4 20z"/><path d="M8 8.5h8M8 12h5"/>',
			'history'      => '<path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><path d="M12 8v4.2l2.8 1.8"/>',
			'book'         => '<path d="M3.5 5A1.5 1.5 0 0 1 5 3.5h5A2 2 0 0 1 12 5.5V20a1.8 1.8 0 0 0-1.8-1.8H3.5z"/><path d="M20.5 5A1.5 1.5 0 0 0 19 3.5h-5A2 2 0 0 0 12 5.5V20a1.8 1.8 0 0 1 1.8-1.8h6.7z"/>',
			'key'          => '<circle cx="8" cy="15.5" r="4"/><path d="M10.9 12.6L20 3.5M16.5 7l2.5 2.5M14 9.5l2 2"/>',
			'users'        => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M15.5 4.6a3.5 3.5 0 0 1 0 6.8M17.5 14a6.5 6.5 0 0 1 4 6"/>',
			'user-plus'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M19 8v6M16 11h6"/>',
			'radar'        => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4.5"/><path d="M12 12l6.4-6.4"/><circle cx="12" cy="12" r="1" fill="currentColor"/>',
			'hash'         => '<path d="M5 9h14M5 15h14M10.5 4L8.5 20M15.5 4l-2 16"/>',
			'send'         => '<path d="M21 3L10.5 13.5"/><path d="M21 3l-6.5 18-4-7.5L3 9.5z"/>',
			'pause'        => '<rect x="6.5" y="5" width="3.5" height="14" rx="1"/><rect x="14" y="5" width="3.5" height="14" rx="1"/>',
			'play'         => '<path d="M7.5 5.5v13l11-6.5z"/>',
			'trash'        => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
			'check'        => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.3l2.8 2.8L16.2 9.5"/>',
			'alert'        => '<path d="M10.3 4.2L2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0z"/><path d="M12 10v4M12 17.5h.01"/>',
			'x'            => '<path d="M6 6l12 12M18 6L6 18"/>',
			'refresh'      => '<path d="M20 11.5A8 8 0 0 0 5.6 7.2L4 9"/><path d="M4 4.5V9h4.5"/><path d="M4 12.5a8 8 0 0 0 14.4 4.3L20 15"/><path d="M20 19.5V15h-4.5"/>',
			'save'         => '<path d="M5 3.5h11l3.5 3.5v13.5H5z"/><path d="M8.5 3.5V8h6V3.5M8.5 20.5V14h7v6.5"/>',
			'undo'         => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
			'pencil'       => '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
			'eye'          => '<path d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7z"/><circle cx="12" cy="12" r="3"/>',
			'globe'        => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a13.5 13.5 0 0 1 0 18M12 3a13.5 13.5 0 0 0 0 18"/>',
			'info'         => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.8h.01"/>',
			'chevron'      => '<path d="M9.5 6l6 6-6 6"/>',
			'clock'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
			'inbox'        => '<path d="M3 13.5L6 5h12l3 8.5V19H3z"/><path d="M3 13.5h5l1.2 2.5h5.6l1.2-2.5h5"/>',
			'stop'         => '<rect x="6.5" y="6.5" width="11" height="11" rx="2"/>',
			'plus'         => '<path d="M12 5v14M5 12h14"/>',
			'power'        => '<path d="M12 3.5v8"/><path d="M6.6 6.8a7.5 7.5 0 1 0 10.8 0"/>',
			'zalo'         => '<rect x="2.5" y="2.5" width="19" height="19" rx="6" fill="currentColor" stroke="none"/><path d="M8.3 8.5h7.4l-7.4 7h7.4" stroke="#fff" stroke-width="2"/>',
			'tg'           => '<circle cx="12" cy="12" r="9.5" fill="currentColor" stroke="none"/><path d="M6.6 11.7l10-3.9-1.7 8.6-3.2-2.4-1.8 1.7.2-3.1 4.3-3.8-5.4 3.3z" fill="#fff" stroke="none"/>',
		);
		$size = (int) $size;
		return '<svg class="pdlfn-i" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/**
	 * Nút thống nhất. $kind: primary | secondary | ghost | danger. $attrs: thuộc tính thêm (đã escape ở đây).
	 * 'label_hidden' => true → chỉ hiện icon, chữ vẫn có cho trình đọc màn hình + title.
	 */
	private static function btn( $label, $icon, $kind = 'secondary', array $attrs = array(), $small = false ) {
		$hidden = ! empty( $attrs['label_hidden'] );
		unset( $attrs['label_hidden'] );
		$attrs = array_merge( array( 'type' => 'button' ), $attrs );
		$class = 'pdlfn-btn pdlfn-btn--' . $kind . ( $small ? ' pdlfn-btn--sm' : '' ) . ( $hidden ? ' pdlfn-btn--icon' : '' );
		if ( isset( $attrs['class'] ) ) {
			$class .= ' ' . $attrs['class'];
			unset( $attrs['class'] );
		}
		if ( $hidden && ! isset( $attrs['title'] ) ) {
			$attrs['title'] = $label;
		}
		$html = '<button class="' . esc_attr( $class ) . '"';
		foreach ( $attrs as $name => $value ) {
			if ( false === $value || null === $value ) {
				continue;
			}
			$html .= ' ' . esc_attr( $name ) . ( true === $value ? '' : '="' . esc_attr( $value ) . '"' );
		}
		$text = $hidden ? '<span class="screen-reader-text">' . esc_html( $label ) . '</span>' : '<span>' . esc_html( $label ) . '</span>';
		return $html . '>' . ( $icon ? self::icon( $icon, $small ? 16 : 18 ) : '' ) . $text . '</button>';
	}

	private static function pill( $kind, $text, $icon = '' ) {
		return '<span class="pdlfn-pill is-' . esc_attr( $kind ) . '">' . ( $icon ? self::icon( $icon, 14 ) : '<i aria-hidden="true"></i>' ) . esc_html( $text ) . '</span>';
	}

	/** Ô gợi ý có icon: dùng cho hướng dẫn ngắn ngay cạnh thao tác. */
	private static function tip( $html, $kind = 'info' ) {
		return '<p class="pdlfn-tip pdlfn-tip--' . esc_attr( $kind ) . '">' . self::icon( 'info' === $kind ? 'info' : 'alert', 16 ) . '<span>' . $html . '</span></p>';
	}

	/* ------------------------------------------------------------------ */
	/* Trang                                                               */
	/* ------------------------------------------------------------------ */

	private static function nav_items() {
		return array(
			'overview' => array( 'overview', 'Tổng quan' ),
			'channels' => array( 'antenna', 'Kênh & người nhận' ),
			'forms'    => array( 'form', 'Form áp dụng' ),
			'template' => array( 'message', 'Mẫu tin' ),
			'log'      => array( 'history', 'Nhật ký' ),
			'help'     => array( 'book', 'Hướng dẫn' ),
		);
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$errors = self::recent_errors();
		?>
		<div class="wrap pdlfn">
			<h1 class="screen-reader-text">Thông báo form</h1>
			<hr class="wp-header-end">
			<?php if ( ! defined( 'BRICKS_VERSION' ) ) : ?>
				<div class="notice notice-warning"><p>Chưa thấy theme Bricks đang chạy. Plugin chỉ gửi tin cho form Bricks.</p></div>
			<?php endif; ?>

			<div class="pdlfn-app">
				<aside class="pdlfn-rail">
					<div class="pdlfn-brand">
						<span class="pdlfn-brand__mark" aria-hidden="true"><?php echo self::icon( 'send', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
						<div>
							<strong>Thông báo form</strong>
							<small>PDL Form Notify <?php echo esc_html( PDLFN_VERSION ); ?></small>
						</div>
					</div>
					<nav class="pdlfn-nav" role="tablist" aria-label="Các mục cài đặt" aria-orientation="vertical">
						<?php foreach ( self::nav_items() as $tab => $item ) : ?>
							<button type="button" role="tab" id="pdlfn-tab-<?php echo esc_attr( $tab ); ?>" aria-controls="pdlfn-view-<?php echo esc_attr( $tab ); ?>" data-tab="<?php echo esc_attr( $tab ); ?>" class="<?php echo 'overview' === $tab ? 'is-active' : ''; ?>" aria-selected="<?php echo 'overview' === $tab ? 'true' : 'false'; ?>">
								<?php echo self::icon( $item[0], 20 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<span><?php echo esc_html( $item[1] ); ?></span>
								<?php if ( 'log' === $tab && $errors ) : ?>
									<b class="pdlfn-count" title="<?php echo esc_attr( $errors . ' lỗi trong 7 ngày qua' ); ?>"><?php echo (int) $errors; ?></b>
								<?php endif; ?>
							</button>
						<?php endforeach; ?>
					</nav>
					<p class="pdlfn-rail__note">Email của form vẫn gửi như cũ. Plugin chỉ gửi thêm tin tóm tắt tới Zalo / Telegram.</p>
				</aside>

				<main class="pdlfn-main">
					<?php
					$views = array(
						'overview' => array( 'Tổng quan', 'Tin từ form đi qua đâu, đã thiết lập tới bước nào.' ),
						'channels' => array( 'Kênh & người nhận', 'Kết nối bot Zalo / Telegram, chọn ai nhận tin.' ),
						'forms'    => array( 'Form áp dụng', 'Form nào gửi tin, và gửi cho ai.' ),
						'template' => array( 'Mẫu tin', 'Nội dung tin gửi đi, dùng chung cho mọi kênh.' ),
						'log'      => array( 'Nhật ký', 'Từng lần gửi, lỗi và tin đang chờ gửi lại.' ),
						'help'     => array( 'Hướng dẫn', 'Thiết lập từ đầu và cách xử lý lỗi thường gặp.' ),
					);
					foreach ( $views as $tab => $view ) :
						?>
						<section class="pdlfn-view pdlfn-view--<?php echo esc_attr( $tab ); ?>" id="pdlfn-view-<?php echo esc_attr( $tab ); ?>" role="tabpanel" aria-labelledby="pdlfn-tab-<?php echo esc_attr( $tab ); ?>" data-tabpanel="<?php echo esc_attr( $tab ); ?>" <?php echo 'overview' === $tab ? '' : 'hidden'; ?>>
							<header class="pdlfn-view__head">
								<h2><?php echo esc_html( $view[0] ); ?></h2>
								<p><?php echo esc_html( $view[1] ); ?></p>
							</header>
							<?php
							switch ( $tab ) {
								case 'overview':
									echo '<div data-panel="overview">';
									self::panel_overview();
									echo '</div>';
									break;
								case 'channels':
									echo '<div class="pdlfn-channels">';
									foreach ( array_keys( PDLFN_Store::channels() ) as $channel ) {
										echo '<section class="pdlfn-ch pdlfn-ch--' . esc_attr( $channel ) . '" data-panel="channel-' . esc_attr( $channel ) . '" data-channel="' . esc_attr( $channel ) . '">';
										self::panel_channel( $channel );
										echo '</section>';
									}
									echo '</div>';
									break;
								case 'forms':
									echo '<div data-panel="forms">';
									self::panel_forms();
									echo '</div>';
									break;
								case 'template':
									echo '<div data-panel="template">';
									self::panel_template();
									echo '</div>';
									break;
								case 'log':
									echo '<div data-panel="log">';
									self::panel_log();
									echo '</div>';
									break;
								case 'help':
									self::panel_help();
									break;
							}
							?>
						</section>
					<?php endforeach; ?>
				</main>
			</div>
			<div class="pdlfn-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}

	private static function recent_errors() {
		$count = 0;
		$since = time() - 7 * DAY_IN_SECONDS;
		foreach ( PDLFN_Store::log_rows() as $row ) {
			if ( (int) $row['time'] >= $since && empty( $row['ok'] ) && empty( $row['test'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	private static function date( $time, $format = 'H:i d/m' ) {
		return wp_date( $format, (int) $time, new DateTimeZone( 'Asia/Ho_Chi_Minh' ) );
	}

	/** Trạng thái kênh: [ class, chữ ]. */
	private static function channel_state( $channel ) {
		$settings = PDLFN_Store::settings();
		$active   = PDLFN_Store::active_recipients( $channel );
		$bad      = array_filter(
			$active,
			function ( $row ) {
				return in_array( $row['state'], array( 'invalid', 'error' ), true );
			}
		);
		if ( ! PDLFN_Store::has_token( $channel ) ) {
			return array( 'off', 'Chưa kết nối bot' );
		}
		if ( ! $active ) {
			return array( 'warn', 'Chưa có người nhận' );
		}
		if ( empty( $settings[ $channel . '_enabled' ] ) ) {
			return array( 'off', 'Đang tắt' );
		}
		if ( $bad ) {
			return array( 'warn', 'Đang gửi, ' . count( $bad ) . ' người nhận lỗi' );
		}
		return array( 'ok', 'Đang gửi' );
	}

	/* ------------------------------------------------------------------ */
	/* Khung: tổng quan                                                    */
	/* ------------------------------------------------------------------ */

	public static function panel_overview() {
		$since = time() - 7 * DAY_IN_SECONDS;
		$ok    = 0;
		$fail  = 0;
		$last  = 0;
		foreach ( PDLFN_Store::log_rows() as $row ) {
			if ( ! empty( $row['test'] ) || (int) $row['time'] < $since ) {
				continue;
			}
			$row['ok'] ? ++$ok : ++$fail;
			$last = max( $last, (int) $row['time'] );
		}
		$queue = count( PDLFN_Store::queue() );

		$forms   = PDLFN_Bricks::detect_forms();
		$applied = 0;
		foreach ( $forms as $id => $form ) {
			$applied += self::form_applies( $id, $form ) ? 1 : 0;
		}

		$any_token = false;
		$any_rcpt  = false;
		$any_ok    = false;
		$any_live  = false;
		foreach ( array_keys( PDLFN_Store::channels() ) as $channel ) {
			$token     = PDLFN_Store::has_token( $channel );
			$active    = PDLFN_Store::active_recipients( $channel );
			$any_token = $any_token || $token;
			$any_rcpt  = $any_rcpt || ( $token && $active );
			foreach ( $active as $row ) {
				$any_ok = $any_ok || 'ok' === $row['state'];
			}
			$any_live = $any_live || 0 === strpos( self::channel_state( $channel )[1], 'Đang gửi' );
		}

		$steps = array(
			array( $any_token, 'Kết nối bot', 'Dán token bot Zalo hoặc Telegram.', 'channels', 'Mở Kênh' ),
			array( $any_rcpt, 'Thêm người nhận', 'Người nhận nhắn bot một tin, bạn bấm Thêm.', 'channels', 'Thêm người nhận' ),
			array( $any_ok, 'Gửi thử thành công', 'Bấm Gửi thử để chắc tin tới được điện thoại.', 'channels', 'Gửi thử' ),
			array( $any_live, 'Bật kênh', 'Bật công tắc ở đầu khung kênh.', 'channels', 'Bật kênh' ),
			array( $applied > 0, 'Form có action Custom', 'Trong Bricks, thêm action Custom vào form.', 'forms', 'Xem form' ),
		);
		$done = count( array_filter( array_column( $steps, 0 ) ) );
		$next = null;
		foreach ( $steps as $i => $step ) {
			if ( ! $step[0] ) {
				$next = $i;
				break;
			}
		}
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		?>
		<div class="pdlfn-flow" aria-label="Đường đi của tin">
			<div class="pdlfn-flow__node is-<?php echo $applied ? 'ok' : 'warn'; ?>">
				<span class="pdlfn-flow__icon"><?php echo self::icon( 'form', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<strong><?php echo (int) $applied; ?> form</strong>
				<small><?php echo $applied ? 'đang gửi tin' : 'chưa form nào gửi tin'; ?></small>
			</div>
			<span class="pdlfn-flow__wire is-<?php echo $applied ? 'ok' : 'off'; ?>" aria-hidden="true"></span>
			<div class="pdlfn-flow__node is-ok">
				<span class="pdlfn-flow__icon"><?php echo self::icon( 'globe', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
				<strong><?php echo esc_html( $site ); ?></strong>
				<small>gửi ngay khi khách bấm Gửi</small>
			</div>
			<div class="pdlfn-flow__fork">
				<?php
				foreach ( PDLFN_Store::channels() as $channel => $meta ) :
					$state = self::channel_state( $channel );
					$count = count( PDLFN_Store::active_recipients( $channel ) );
					?>
					<div class="pdlfn-flow__branch">
						<span class="pdlfn-flow__wire is-<?php echo esc_attr( $state[0] ); ?>" aria-hidden="true"></span>
						<button type="button" class="pdlfn-flow__node pdlfn-flow__node--<?php echo esc_attr( $channel ); ?> is-<?php echo esc_attr( $state[0] ); ?>" data-goto="channels" title="Mở <?php echo esc_attr( $meta['name'] ); ?>">
							<span class="pdlfn-flow__icon pdlfn-mark--<?php echo esc_attr( $channel ); ?>"><?php echo self::icon( $channel, 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<strong><?php echo esc_html( $meta['name'] ); ?></strong>
							<small><?php echo esc_html( $state[1] ); ?><?php echo $count ? ', ' . (int) $count . ' người nhận' : ''; ?></small>
						</button>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="pdlfn-ov">
			<section class="pdlfn-setup<?php echo 5 === $done ? ' is-done' : ''; ?>">
				<div class="pdlfn-section__head">
					<h3>Các bước thiết lập</h3>
					<span class="pdlfn-progress" role="img" aria-label="<?php echo esc_attr( $done . ' trên 5 bước đã xong' ); ?>">
						<span style="--pf-done:<?php echo (int) $done; ?>"></span><b><?php echo (int) $done; ?>/5</b>
					</span>
				</div>
				<ol class="pdlfn-steps">
					<?php foreach ( $steps as $i => $step ) : ?>
						<li class="<?php echo $step[0] ? 'is-done' : ( $i === $next ? 'is-next' : '' ); ?>">
							<span class="pdlfn-steps__dot" aria-hidden="true"><?php echo $step[0] ? self::icon( 'check', 14 ) : (int) ( $i + 1 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
							<div>
								<strong><?php echo esc_html( $step[1] ); ?><?php echo $step[0] ? '<span class="screen-reader-text"> (đã xong)</span>' : ''; ?></strong>
								<?php if ( ! $step[0] ) : ?>
									<small><?php echo esc_html( $step[2] ); ?></small>
								<?php endif; ?>
							</div>
							<?php if ( $i === $next ) : ?>
								<?php echo self::btn( $step[4], 'chevron', 'primary', array( 'data-goto' => $step[3] ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php if ( 5 === $done ) : ?>
					<p class="pdlfn-setup__done"><?php echo self::icon( 'check-circle', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Đã thiết lập xong. Từ giờ mỗi form mới sẽ có tin báo.</p>
				<?php endif; ?>
			</section>

			<section class="pdlfn-ledger" aria-label="Số liệu 7 ngày qua">
				<div class="pdlfn-section__head"><h3>7 ngày qua</h3><span class="pdlfn-muted">không tính tin gửi thử</span></div>
				<dl>
					<div><dt>Tin đã gửi</dt><dd><?php echo (int) $ok; ?></dd></div>
					<div class="<?php echo $fail ? 'is-bad' : ''; ?>"><dt>Gửi lỗi</dt><dd><?php echo (int) $fail; ?></dd></div>
					<div class="<?php echo $queue ? 'is-warn' : ''; ?>"><dt>Chờ gửi lại</dt><dd><?php echo (int) $queue; ?></dd></div>
					<div><dt>Gần nhất</dt><dd class="pdlfn-ledger__time"><?php echo $last ? esc_html( self::date( $last ) ) : 'Chưa có'; ?></dd></div>
				</dl>
				<?php if ( $fail || $queue ) : ?>
					<?php echo self::btn( 'Xem nhật ký lỗi', 'history', 'secondary', array( 'data-goto' => 'log' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Khung: một kênh                                                     */
	/* ------------------------------------------------------------------ */

	public static function panel_channel( $channel ) {
		$meta     = PDLFN_Store::channels()[ $channel ];
		$settings = PDLFN_Store::settings();
		$token    = PDLFN_Store::has_token( $channel );
		$rows     = PDLFN_Store::recipients( $channel );
		$enabled  = ! empty( $settings[ $channel . '_enabled' ] );
		$state    = self::channel_state( $channel );
		$zalo     = 'zalo' === $channel;
		?>
		<header class="pdlfn-ch__head">
			<span class="pdlfn-mark pdlfn-mark--<?php echo esc_attr( $channel ); ?>"><?php echo self::icon( $channel, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
			<div class="pdlfn-ch__title">
				<h3><?php echo esc_html( $meta['name'] ); ?></h3>
				<?php echo self::pill( $state[0], $state[1] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<label class="pdlfn-toggle<?php echo $token ? '' : ' is-disabled'; ?>" title="<?php echo $token ? 'Bật / tắt gửi tin qua kênh này' : 'Kết nối bot trước rồi mới bật được'; ?>">
				<input type="checkbox" role="switch" data-op="toggle_channel" <?php checked( $enabled ); ?> <?php disabled( ! $token ); ?>>
				<span class="pdlfn-toggle__track" aria-hidden="true"></span>
				<span class="pdlfn-toggle__text"><?php echo $enabled ? 'Đang bật' : 'Đang tắt'; ?></span>
			</label>
		</header>

		<div class="pdlfn-ch__section">
			<div class="pdlfn-section__head">
				<h4><?php echo self::icon( 'key', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Bot</h4>
				<?php if ( $token ) : ?>
					<?php echo self::pill( 'ok', 'Đã kết nối', 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="pdlfn-spacer"></span>
					<?php echo self::btn( 'Đổi token', 'pencil', 'ghost', array( 'data-reveal' => '.pdlfn-token-form' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::btn( 'Xoá token', 'trash', 'danger', array( 'data-op' => 'clear_token', 'data-confirm' => 'Xoá token ' . $meta['name'] . '? Kênh sẽ ngừng gửi.', 'label_hidden' => true ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
			</div>
			<form class="pdlfn-token-form pdlfn-field-row" <?php echo $token ? 'hidden' : ''; ?> data-op="save_token" autocomplete="off">
				<label class="pdlfn-field">
					<span class="pdlfn-field__label">Bot token</span>
					<input type="password" name="token" autocomplete="new-password" placeholder="<?php echo $zalo ? 'Dán token Zalo Bot' : 'Dán token từ @BotFather'; ?>" required>
				</label>
				<?php echo self::btn( 'Lưu và kiểm tra', 'save', 'primary', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</form>
			<?php if ( ! $token ) : ?>
				<?php
				echo self::tip( // phpcs:ignore WordPress.Security.EscapeOutput
					$zalo
						? 'Lấy token: trên Zalo, mở OA <strong>Zalo Bot Manager</strong>, chọn <strong>Tạo bot</strong>. Token được gửi vào tin nhắn Zalo của bạn.'
						: 'Lấy token: trên Telegram, nhắn <strong>@BotFather</strong> lệnh <code>/newbot</code> (bot có sẵn thì <code>/mybots</code>, chọn API Token).'
				);
				?>
			<?php endif; ?>
		</div>

		<div class="pdlfn-ch__section">
			<div class="pdlfn-section__head">
				<h4><?php echo self::icon( 'users', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Người nhận</h4>
				<?php if ( $rows ) : ?>
					<span class="pdlfn-muted"><?php echo (int) count( PDLFN_Store::active_recipients( $channel ) ); ?> đang bật trên <?php echo (int) count( $rows ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $rows ) : ?>
				<ul class="pdlfn-people">
					<?php foreach ( $rows as $key => $row ) : ?>
						<?php self::recipient_row( $channel, $key, $row ); ?>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<div class="pdlfn-empty">
					<strong><?php echo $token ? 'Chưa có ai nhận tin' : 'Kết nối bot trước'; ?></strong>
					<ol>
						<?php if ( $zalo ) : ?>
							<li>Bấm <strong>Thêm người nhận tự động</strong>.</li>
							<li>Trong 60 giây, người cần nhận tin mở Zalo, nhắn bot một tin bất kỳ.</li>
							<li>Tên người đó hiện ra, bấm <strong>Thêm</strong>.</li>
						<?php else : ?>
							<li>Bấm <strong>Thêm người nhận tự động</strong>.</li>
							<li>Cá nhân: bấm Start trong bot. Nhóm: thêm bot vào nhóm rồi nhắn trong nhóm.</li>
							<li>Tên người hoặc nhóm hiện ra, bấm <strong>Thêm</strong>.</li>
						<?php endif; ?>
					</ol>
				</div>
			<?php endif; ?>

			<div class="pdlfn-actions">
				<?php echo self::btn( 'Thêm người nhận tự động', 'radar', 'primary', array( 'data-op' => 'find', 'disabled' => ! $token ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo self::btn( 'Nhập chat_id', 'hash', 'secondary', array( 'data-reveal' => '.pdlfn-manual' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php if ( $rows ) : ?>
					<?php echo self::btn( 'Gửi thử cho tất cả', 'send', 'secondary', array( 'data-op' => 'test_channel', 'disabled' => ! $token ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php endif; ?>
			</div>
			<form class="pdlfn-manual pdlfn-field-row" hidden data-op="add_recipient" autocomplete="off">
				<label class="pdlfn-field">
					<span class="pdlfn-field__label">chat_id</span>
					<input type="text" name="chat_id" placeholder="<?php echo $zalo ? 'vd. 6a1f…' : 'vd. 123456789 hoặc -100…'; ?>" required>
				</label>
				<label class="pdlfn-field">
					<span class="pdlfn-field__label">Tên gợi nhớ</span>
					<input type="text" name="name" placeholder="vd. Phú, Nhóm sale">
				</label>
				<?php echo self::btn( 'Thêm', 'plus', 'primary', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</form>
			<div class="pdlfn-find" hidden aria-live="polite"></div>
		</div>
		<?php
	}

	private static function recipient_row( $channel, $key, array $row ) {
		$states = array(
			'ok'      => array( 'ok', 'Gửi được', 'check' ),
			'invalid' => array( 'bad', 'chat_id hỏng', 'alert' ),
			'error'   => array( 'warn', 'Lỗi lần trước', 'alert' ),
			''        => array( 'off', 'Chưa gửi thử', '' ),
		);
		$state  = $states[ $row['state'] ] ?? $states[''];
		$active = ! empty( $row['active'] );
		$name   = (string) $row['name'];
		$letter = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
		?>
		<li class="pdlfn-person<?php echo $active ? '' : ' is-paused'; ?>" data-key="<?php echo esc_attr( $key ); ?>">
			<span class="pdlfn-avatar" aria-hidden="true"><?php echo esc_html( $letter ); ?></span>
			<div class="pdlfn-person__body">
				<form class="pdlfn-rename" data-op="rename">
					<input type="text" name="name" value="<?php echo esc_attr( $name ); ?>" aria-label="Tên người nhận (bấm để sửa)" title="Bấm để sửa tên" maxlength="60">
					<?php echo self::icon( 'pencil', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</form>
				<div class="pdlfn-person__meta">
					<code title="chat_id (chỉ hiện 4 số cuối)"><?php echo esc_html( PDLFN_Store::mask( $row['id'] ) ); ?></code>
					<?php echo $active ? self::pill( $state[0], $state[1], $state[2] ) : self::pill( 'off', 'Đang tạm tắt', 'pause' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo $row['last_time'] ? '<span class="pdlfn-muted">' . self::icon( 'clock', 13 ) . esc_html( self::date( $row['last_time'] ) ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
				<?php $receives = self::recipient_forms( $channel, $key ); ?>
				<?php if ( '' !== $receives ) : ?>
					<p class="pdlfn-person__forms"><?php echo self::icon( 'form', 13 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( $receives ); ?></p>
				<?php endif; ?>
				<?php if ( $active && in_array( $row['state'], array( 'invalid', 'error' ), true ) && $row['last_note'] ) : ?>
					<p class="pdlfn-person__err"><?php echo esc_html( $row['last_note'] ); ?></p>
				<?php endif; ?>
			</div>
			<div class="pdlfn-person__actions">
				<?php echo self::btn( 'Gửi thử', 'send', 'secondary', array( 'data-op' => 'test_recipient', 'title' => 'Gửi tin mẫu tới ' . $name ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo self::btn( $active ? 'Tạm tắt' : 'Bật lại', $active ? 'pause' : 'play', 'ghost', array( 'data-op' => 'toggle_recipient', 'label_hidden' => true, 'title' => $active ? 'Tạm tắt: ngừng gửi cho người này' : 'Bật lại người này' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo self::btn( 'Xoá người nhận', 'trash', 'danger', array( 'data-op' => 'remove_recipient', 'data-confirm' => 'Xoá người nhận "' . $name . '"?', 'label_hidden' => true ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
		</li>
		<?php
	}

	/** "Nhận: form A, form B" — chỉ hiện khi có form chọn người nhận riêng. */
	private static function recipient_forms( $channel, $key ) {
		$routes = (array) PDLFN_Store::settings()['routes'];
		if ( ! $routes ) {
			return '';
		}
		$names = array();
		$total = 0;
		foreach ( PDLFN_Bricks::detect_forms() as $id => $form ) {
			if ( ! self::form_applies( $id, $form ) ) {
				continue;
			}
			++$total;
			$route = PDLFN_Store::route( $id );
			if ( null === $route || in_array( (string) $key, array_map( 'strval', (array) ( $route[ $channel ] ?? array() ) ), true ) ) {
				$names[] = self::form_name( $id, $form );
			}
		}
		if ( ! $total ) {
			return '';
		}
		if ( ! $names ) {
			return 'Không nhận form nào (xem mục Form áp dụng)';
		}
		return count( $names ) === $total ? 'Nhận mọi form' : 'Chỉ nhận: ' . implode( ', ', $names );
	}

	private static function form_name( $id, array $form ) {
		return $form['name'] ? $form['name'] : ( $form['label'] ? $form['label'] : 'Form #' . $id );
	}

	/** Form đang được gửi tin theo phạm vi đã chọn (có action Custom; nếu "chỉ form được tick" thì phải được tick). */
	private static function form_applies( $id, array $form ) {
		$settings = PDLFN_Store::settings();
		if ( empty( $form['custom'] ) ) {
			return false;
		}
		return 'list' !== $settings['scope'] || in_array( (string) $id, array_map( 'strval', (array) $settings['forms'] ), true );
	}

	/* ------------------------------------------------------------------ */
	/* Khung: hướng dẫn (tĩnh)                                             */
	/* ------------------------------------------------------------------ */

	private static function panel_help() {
		?>
		<div class="pdlfn-help">
			<section class="pdlfn-help__start">
				<h3>Thiết lập lần đầu</h3>
				<ol class="pdlfn-guide">
					<li>
						<strong>Tạo bot và dán token</strong>
						<p>Zalo: mở OA <em>Zalo Bot Manager</em>, chọn Tạo bot, token gửi vào tin nhắn Zalo. Telegram: nhắn <em>@BotFather</em> lệnh <code>/newbot</code>. Dán token ở mục <button type="button" class="pdlfn-link" data-goto="channels">Kênh &amp; người nhận</button>, bấm <b>Lưu và kiểm tra</b>.</p>
					</li>
					<li>
						<strong>Thêm người nhận</strong>
						<p>Bấm <b>Thêm người nhận tự động</b>, rồi trong 60 giây người cần nhận tin nhắn bot một tin bất kỳ. Tên họ hiện ra, bấm <b>Thêm</b>. Nhiều người thì làm lần lượt từng người. Nhóm Telegram: thêm bot vào nhóm rồi nhắn trong nhóm.</p>
					</li>
					<li>
						<strong>Gửi thử</strong>
						<p>Bấm <b>Gửi thử</b> cạnh từng người. Trạng thái chuyển sang <em>Gửi được</em> là xong.</p>
					</li>
					<li>
						<strong>Bật kênh</strong>
						<p>Gạt công tắc ở đầu khung kênh sang <em>Đang bật</em>.</p>
					</li>
					<li>
						<strong>Gắn action Custom cho form</strong>
						<p>Trong Bricks, mở form, mục <em>Actions</em>, thêm <b>Custom</b> (đặt sau Email). Mục <button type="button" class="pdlfn-link" data-goto="forms">Form áp dụng</button> liệt kê form nào đã có.</p>
					</li>
				</ol>
			</section>

			<section class="pdlfn-help__more">
				<h3>Gửi mỗi form cho người khác nhau</h3>
				<p>Mặc định mỗi form gửi tới mọi người nhận đang bật. Ở mục Form áp dụng, chọn <b>Chọn người nhận</b> cho form đó rồi tick người cần nhận, bấm <b>Lưu</b>, rồi <b>Gửi thử form này</b>. Người thêm sau sẽ không tự có trong form đã chọn riêng.</p>

				<h3>Xử lý lỗi thường gặp</h3>
				<details>
					<summary><?php echo self::icon( 'alert', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>chat_id hỏng (Zalo mã 410, Telegram "chat not found")</summary>
					<p>chat_id thuộc bot khác (vừa đổi token), hoặc người nhận đã chặn hay xoá bot. Xoá người đó rồi thêm lại bằng nút tự động.</p>
				</details>
				<details>
					<summary><?php echo self::icon( 'key', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>Token sai hoặc bị thu hồi</summary>
					<p>Bấm Đổi token, dán token mới. chat_id gắn với từng bot, nên đổi bot thì phải thêm lại người nhận.</p>
				</details>
				<details>
					<summary><?php echo self::icon( 'refresh', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>Lỗi mạng hoặc máy chủ Zalo / Telegram bận</summary>
					<p>Plugin tự gửi lại sau 2, 10 và 30 phút. Tin đang chờ nằm ở mục Nhật ký, bấm Gửi lại ngay nếu muốn gửi luôn.</p>
				</details>
				<details>
					<summary><?php echo self::icon( 'radar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>Nút tự động báo lỗi webhook</summary>
					<p>Bot đang đặt webhook cho việc khác nên không đọc được tin. Lấy chat_id từ hệ thống webhook (<code>message.chat.id</code>) rồi bấm Nhập chat_id.</p>
				</details>
				<details>
					<summary><?php echo self::icon( 'form', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>Khách gửi form mà không có tin</summary>
					<p>Kiểm tra theo thứ tự: form có action Custom chưa, kênh có đang bật, người nhận có đang bật, form có chọn người nhận riêng mà chưa tick ai. Mục Nhật ký ghi lý do từng lần lỗi.</p>
				</details>

				<h3>Cần biết</h3>
				<ul>
					<li>Zalo tính mỗi tin tới mỗi người là một tin vào hạn mức tháng của bot.</li>
					<li>Dùng chung một bot cho nhiều site được, tin ghi rõ tên miền site gửi.</li>
					<li>Nhật ký không lưu nội dung khách điền, không lưu token.</li>
				</ul>
			</section>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Khung: mẫu tin                                                      */
	/* ------------------------------------------------------------------ */

	public static function panel_template() {
		$template = PDLFN_Store::template();
		$custom   = '' !== trim( (string) PDLFN_Store::settings()['template'] );
		?>
		<div class="pdlfn-tpl">
			<form class="pdlfn-tpl__edit" data-op="save_template">
				<div class="pdlfn-section__head">
					<h3><?php echo self::icon( 'pencil', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Soạn mẫu</h3>
					<?php echo self::pill( $custom ? 'ok' : 'off', $custom ? 'Mẫu riêng' : 'Mẫu mặc định' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
				<label class="screen-reader-text" for="pdlfn-template">Mẫu tin</label>
				<textarea id="pdlfn-template" name="template" rows="13" spellcheck="false"><?php echo esc_textarea( $template ); ?></textarea>
				<div class="pdlfn-vars">
					<p class="pdlfn-vars__label">Bấm để chèn vào chỗ con trỏ:</p>
					<?php foreach ( PDLFN_Message::var_help() as $var => $help ) : ?>
						<button type="button" class="pdlfn-var" data-insert="<?php echo esc_attr( $var ); ?>" title="<?php echo esc_attr( $help ); ?>"><code><?php echo esc_html( $var ); ?></code><span><?php echo esc_html( $help ); ?></span></button>
					<?php endforeach; ?>
				</div>
				<?php echo self::tip( 'Dòng có biến mà biến rỗng sẽ tự ẩn. Zalo nhận tối đa 2.000 ký tự, dài hơn sẽ tự cắt.' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<div class="pdlfn-actions pdlfn-actions--bar">
					<?php echo self::btn( 'Lưu mẫu', 'save', 'primary', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::btn( 'Về mẫu mặc định', 'undo', 'ghost', array( 'data-op' => 'reset_template', 'data-confirm' => 'Bỏ mẫu riêng, quay về mẫu mặc định?', 'disabled' => ! $custom ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
			</form>
			<div class="pdlfn-tpl__preview">
				<div class="pdlfn-section__head">
					<h3><?php echo self::icon( 'eye', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Xem trước</h3>
					<span class="pdlfn-muted">với dữ liệu mẫu</span>
				</div>
				<div class="pdlfn-phone">
					<div class="pdlfn-phone__bar"><span class="pdlfn-avatar pdlfn-avatar--bot" aria-hidden="true"><?php echo self::icon( 'send', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>Bot thông báo</div>
					<div class="pdlfn-bubble" data-preview><?php echo esc_html( PDLFN_Message::render( $template, PDLFN_Message::sample_data() ) ); ?></div>
				</div>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Khung: form áp dụng                                                 */
	/* ------------------------------------------------------------------ */

	public static function panel_forms( $refresh = false ) {
		$settings = PDLFN_Store::settings();
		$forms    = PDLFN_Bricks::detect_forms( $refresh );
		?>
		<form class="pdlfn-forms-form<?php echo 'all' === $settings['scope'] ? ' is-scope-all' : ''; ?>" data-op="save_forms">
			<div class="pdlfn-scope">
				<fieldset class="pdlfn-seg">
					<legend>Form nào gửi tin?</legend>
					<label><input type="radio" name="scope" value="all" <?php checked( 'all', $settings['scope'] ); ?>><span>Mọi form có action Custom</span></label>
					<label><input type="radio" name="scope" value="list" <?php checked( 'list', $settings['scope'] ); ?>><span>Chỉ form được tick</span></label>
				</fieldset>
				<?php echo self::btn( 'Dò lại form', 'refresh', 'ghost', array( 'data-op' => 'refresh_forms', 'title' => 'Quét lại các trang Bricks để tìm form mới' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<?php echo self::tip( 'Form phải có action <strong>Custom</strong> (Bricks, mở form, mục Actions, đặt sau Email). Form thiếu action này không gửi tin dù được tick.' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>

			<?php if ( ! $forms ) : ?>
				<div class="pdlfn-empty">
					<strong>Chưa thấy form Bricks nào</strong>
					<p>Thêm phần tử Form vào một trang Bricks rồi bấm <b>Dò lại form</b>.</p>
				</div>
			<?php else : ?>
				<ul class="pdlfn-forms">
					<?php foreach ( $forms as $id => $form ) : ?>
						<?php
						$route   = PDLFN_Store::route( $id );
						$pick    = null !== $route;
						$base    = 'route[' . $id . ']';
						$ticked  = in_array( (string) $id, array_map( 'strval', (array) $settings['forms'] ), true );
						$applies = self::form_applies( $id, $form );
						?>
						<li class="pdlfn-formrow<?php echo $applies ? ' is-on' : ''; ?>" data-custom="<?php echo $form['custom'] ? 1 : 0; ?>">
							<div class="pdlfn-formrow__head">
								<label class="pdlfn-check">
									<input type="checkbox" name="forms[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $ticked ); ?>>
									<span class="screen-reader-text">Tick form <?php echo esc_html( self::form_name( $id, $form ) ); ?></span>
								</label>
								<div class="pdlfn-formrow__title">
									<strong><?php echo esc_html( self::form_name( $id, $form ) ); ?></strong>
									<small><?php echo esc_html( $form['where'] ); ?>, form #<?php echo esc_html( $id ); ?></small>
								</div>
								<?php echo $form['custom'] ? self::pill( 'ok', 'Có action Custom', 'check' ) : self::pill( 'warn', 'Thiếu action Custom', 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</div>
							<div class="pdlfn-route">
								<div class="pdlfn-route__mode">
									<fieldset class="pdlfn-seg pdlfn-seg--sm">
										<legend>Gửi tới</legend>
										<label><input type="radio" name="<?php echo esc_attr( $base ); ?>[mode]" value="all" <?php checked( ! $pick ); ?>><span>Mọi người nhận</span></label>
										<label><input type="radio" name="<?php echo esc_attr( $base ); ?>[mode]" value="pick" <?php checked( $pick ); ?>><span>Chọn người nhận</span></label>
									</fieldset>
									<?php echo self::btn( 'Gửi thử form này', 'send', 'secondary', array( 'data-op' => 'test_form', 'data-form' => $id, 'title' => 'Gửi tin mẫu tới đúng người nhận đã lưu của form này' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								</div>
								<div class="pdlfn-route__pick" <?php echo $pick ? '' : 'hidden'; ?>>
									<?php echo self::route_picker( $base, $route ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								</div>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<div class="pdlfn-actions pdlfn-actions--bar pdlfn-actions--sticky">
				<?php echo self::btn( 'Lưu', 'save', 'primary', array( 'type' => 'submit' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<span class="pdlfn-muted">Lưu trước khi bấm Gửi thử form.</span>
			</div>
		</form>
		<?php
	}

	/** Ô tick người nhận theo kênh cho một form (HTML đã escape). */
	private static function route_picker( $base, $route ) {
		$html = '';
		$any  = false;
		foreach ( PDLFN_Store::channels() as $channel => $meta ) {
			$rows = PDLFN_Store::recipients( $channel );
			if ( ! $rows ) {
				continue;
			}
			$any     = true;
			$checked = array_map( 'strval', (array) ( $route[ $channel ] ?? array() ) );
			$html   .= '<fieldset class="pdlfn-pick"><legend><span class="pdlfn-mark pdlfn-mark--' . esc_attr( $channel ) . '">' . self::icon( $channel, 16 ) . '</span>' . esc_html( $meta['short'] ) . '</legend>';
			foreach ( $rows as $key => $row ) {
				$html .= '<label class="pdlfn-chip"><input type="checkbox" name="' . esc_attr( $base . '[' . $channel . '][]' ) . '" value="' . esc_attr( $key ) . '"' . checked( in_array( (string) $key, $checked, true ), true, false ) . '>'
					. '<span>' . self::icon( 'check', 14 ) . esc_html( $row['name'] ) . ' <code>' . esc_html( PDLFN_Store::mask( $row['id'] ) ) . '</code>'
					. ( empty( $row['active'] ) ? ' <em>tạm tắt</em>' : '' ) . '</span></label>';
			}
			$html .= '</fieldset>';
		}
		if ( ! $any ) {
			return '<div class="pdlfn-empty"><strong>Chưa có người nhận</strong><p>Thêm người nhận ở mục <button type="button" class="pdlfn-link" data-goto="channels">Kênh &amp; người nhận</button> trước.</p></div>';
		}
		return $html . '<p class="pdlfn-muted">Không tick ai ở một kênh thì form này không gửi qua kênh đó.</p>';
	}

	/* ------------------------------------------------------------------ */
	/* Khung: nhật ký + hàng đợi                                           */
	/* ------------------------------------------------------------------ */

	public static function panel_log() {
		$settings = PDLFN_Store::settings();
		$queue    = PDLFN_Store::queue();
		$log      = PDLFN_Store::log_rows();
		$retry    = ! empty( $settings['retry'] );
		?>
		<section class="pdlfn-retry">
			<div class="pdlfn-section__head">
				<h3><?php echo self::icon( 'refresh', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Tự gửi lại khi lỗi</h3>
				<span class="pdlfn-spacer"></span>
				<label class="pdlfn-toggle">
					<input type="checkbox" role="switch" data-op="toggle_retry" <?php checked( $retry ); ?>>
					<span class="pdlfn-toggle__track" aria-hidden="true"></span>
					<span class="pdlfn-toggle__text"><?php echo $retry ? 'Đang bật' : 'Đang tắt'; ?></span>
				</label>
			</div>
			<p class="pdlfn-muted">Lỗi mạng hoặc máy chủ bận: gửi lại sau 2, 10, 30 phút (tối đa 3 lần). Lỗi chat_id hay token thì không gửi lại, phải sửa cài đặt.</p>
			<?php if ( $queue ) : ?>
				<div class="pdlfn-scroll">
					<table class="pdlfn-table">
						<thead><tr><th>Kênh</th><th>Người nhận</th><th>Form</th><th>Đã thử</th><th>Lần tới</th></tr></thead>
						<tbody>
						<?php foreach ( $queue as $item ) : ?>
							<tr>
								<td data-label="Kênh"><?php echo esc_html( PDLFN_Store::channels()[ $item['channel'] ]['short'] ?? $item['channel'] ); ?></td>
								<td data-label="Người nhận"><?php echo esc_html( PDLFN_Store::recipient_name( $item['channel'], $item['chat'] ) ); ?></td>
								<td data-label="Form"><?php echo esc_html( $item['context'] ); ?></td>
								<td data-label="Đã thử"><?php echo (int) $item['attempts']; ?> lần</td>
								<td data-label="Lần tới"><?php echo esc_html( self::date( $item['next'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="pdlfn-actions">
					<?php echo self::btn( 'Gửi lại ngay', 'send', 'primary', array( 'data-op' => 'run_queue' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php echo self::btn( 'Bỏ hàng đợi', 'x', 'danger', array( 'data-op' => 'clear_queue', 'data-confirm' => 'Bỏ mọi tin đang chờ gửi lại? Các tin này sẽ không được gửi.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
			<?php else : ?>
				<p class="pdlfn-quiet"><?php echo self::icon( 'inbox', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Không có tin nào chờ gửi lại.</p>
			<?php endif; ?>
		</section>

		<section class="pdlfn-logbox">
			<div class="pdlfn-section__head">
				<h3><?php echo self::icon( 'history', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Lần gửi gần đây</h3>
				<span class="pdlfn-spacer"></span>
				<div class="pdlfn-filter" role="group" aria-label="Lọc nhật ký">
					<button type="button" class="is-active" data-filter="all" aria-pressed="true">Tất cả</button>
					<button type="button" data-filter="fail" aria-pressed="false">Lỗi</button>
					<button type="button" data-filter="zalo" aria-pressed="false">Zalo</button>
					<button type="button" data-filter="tg" aria-pressed="false">Telegram</button>
				</div>
			</div>
			<?php if ( ! $log ) : ?>
				<div class="pdlfn-empty">
					<strong>Chưa có lần gửi nào</strong>
					<p>Bấm Gửi thử ở mục Kênh &amp; người nhận để có dòng đầu tiên.</p>
				</div>
			<?php else : ?>
				<div class="pdlfn-scroll">
				<table class="pdlfn-table pdlfn-log">
					<thead><tr><th>Lúc</th><th>Kênh</th><th>Người nhận</th><th>Kết quả</th><th>Form</th></tr></thead>
					<tbody>
					<?php
					foreach ( $log as $row ) :
						$ch = $row['ch'] ?? ( 'Telegram' === ( $row['channel'] ?? '' ) ? 'tg' : strtolower( (string) ( $row['channel'] ?? '' ) ) );
						?>
						<tr data-ch="<?php echo esc_attr( $ch ); ?>" data-ok="<?php echo $row['ok'] ? 1 : 0; ?>" class="<?php echo $row['ok'] ? '' : 'is-bad'; ?>">
							<td data-label="Lúc" class="pdlfn-num"><?php echo esc_html( self::date( $row['time'] ) ); ?></td>
							<td data-label="Kênh"><span class="pdlfn-chan"><?php echo in_array( $ch, array( 'zalo', 'tg' ), true ) ? '<span class="pdlfn-mark pdlfn-mark--' . esc_attr( $ch ) . '">' . self::icon( $ch, 16 ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html( $row['channel'] ?? '' ); ?></span></td>
							<td data-label="Người nhận"><?php echo esc_html( ( $row['recipient'] ?? '' ) ? $row['recipient'] : 'Không có' ); ?></td>
							<td data-label="Kết quả">
								<div class="pdlfn-result">
									<?php echo $row['ok'] ? self::pill( 'ok', 'Đã gửi', 'check' ) : self::pill( 'bad', 'Lỗi', 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
									<?php echo ! empty( $row['test'] ) ? '<span class="pdlfn-tag">gửi thử</span>' : ''; ?>
									<?php echo (int) ( $row['attempt'] ?? 1 ) > 1 ? '<span class="pdlfn-tag">lần ' . (int) $row['attempt'] . '</span>' : ''; ?>
								</div>
								<?php echo $row['ok'] ? '' : '<small class="pdlfn-result__note">' . esc_html( $row['note'] ) . '</small>'; ?>
							</td>
							<td data-label="Form"><?php echo esc_html( $row['context'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<p class="pdlfn-filter-empty pdlfn-quiet" hidden><?php echo self::icon( 'inbox', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Không có dòng nào khớp bộ lọc.</p>
				<div class="pdlfn-actions pdlfn-actions--bar">
					<span class="pdlfn-muted">Giữ <?php echo (int) PDLFN_Store::LOG_MAX; ?> dòng gần nhất. Không lưu nội dung khách điền, không lưu token.</span>
					<span class="pdlfn-spacer"></span>
					<?php echo self::btn( 'Xoá nhật ký', 'trash', 'danger', array( 'data-op' => 'clear_log', 'data-confirm' => 'Xoá toàn bộ nhật ký? Không khôi phục được.' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	private static function capture( $callback, ...$args ) {
		ob_start();
		call_user_func_array( $callback, $args );
		return ob_get_clean();
	}

	private static function panels( array $names ) {
		$out = array();
		foreach ( $names as $name ) {
			if ( 0 === strpos( $name, 'channel-' ) ) {
				$out[ $name ] = self::capture( array( __CLASS__, 'panel_channel' ), substr( $name, 8 ) );
			} else {
				$out[ $name ] = self::capture( array( __CLASS__, 'panel_' . $name ) );
			}
		}
		return $out;
	}

	private static function results_message( array $results ) {
		if ( ! $results ) {
			return array( false, 'Không có người nhận nào để gửi.' );
		}
		$lines  = array();
		$all_ok = true;
		foreach ( $results as $row ) {
			$all_ok  = $all_ok && $row['ok'];
			$lines[] = ( $row['ok'] ? '✓ ' : '✕ ' ) . ( PDLFN_Store::channels()[ $row['channel'] ]['short'] ?? $row['channel'] ) . ' → ' . $row['recipient'] . ( $row['ok'] ? ': đã gửi' : ': ' . $row['note'] );
		}
		return array( $all_ok, implode( "\n", $lines ) );
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'pdlfn', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Không đủ quyền hoặc phiên đã hết hạn — tải lại trang.' ) );
		}
		$post    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
		$op      = sanitize_key( $post['op'] ?? '' );
		$channel = sanitize_key( $post['channel'] ?? '' );
		$key     = sanitize_key( $post['key'] ?? '' );
		$ch_ops  = array( 'toggle_channel', 'save_token', 'clear_token', 'find', 'add_recipient', 'rename', 'toggle_recipient', 'remove_recipient', 'test_recipient', 'test_channel' );
		if ( in_array( $op, $ch_ops, true ) && ! PDLFN_Store::channel_ok( $channel ) ) {
			wp_send_json_error( array( 'message' => 'Kênh không hợp lệ.' ) );
		}
		$channel_panels = array( 'overview', 'channel-' . $channel, 'forms' );

		switch ( $op ) {
			case 'toggle_channel':
				PDLFN_Store::update_settings( array( $channel . '_enabled' => empty( $post['value'] ) ? 0 : 1 ) );
				wp_send_json_success( array( 'message' => empty( $post['value'] ) ? 'Đã tắt kênh.' : 'Đã bật kênh.', 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'save_token':
				$token = trim( sanitize_text_field( $post['token'] ?? '' ) );
				if ( '' === $token || preg_match( '/\s/', $token ) ) {
					wp_send_json_error( array( 'message' => 'Token trống hoặc có khoảng trắng.' ) );
				}
				PDLFN_Store::set_token( $channel, $token );
				list( $ok, $note, $kind, $me ) = PDLFN_Api::call( $channel, 'getMe', array(), 8 );
				$bot = is_array( $me ) ? ( $me['account_name'] ?? ( $me['username'] ?? ( $me['display_name'] ?? ( $me['first_name'] ?? '' ) ) ) ) : '';
				$msg = $ok ? 'Đã lưu token' . ( $bot ? ' — bot: ' . PDLFN_Store::clean( $bot, 60 ) : '' ) . '. Nếu là bot mới, hãy thêm lại người nhận.' : 'Đã lưu token, nhưng kiểm tra bot báo: ' . $note;
				wp_send_json_success( array( 'message' => $msg, 'ok' => $ok, 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'clear_token':
				PDLFN_Store::set_token( $channel, '' );
				PDLFN_Store::update_settings( array( $channel . '_enabled' => 0 ) );
				wp_send_json_success( array( 'message' => 'Đã xoá token và tắt kênh.', 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'find':
				self::ajax_find( $channel );
				break;

			case 'add_recipient':
				$new = PDLFN_Store::add_recipient( $channel, $post['chat_id'] ?? '', PDLFN_Store::clean( $post['name'] ?? '', 60 ) );
				if ( '' === $new ) {
					wp_send_json_error( array( 'message' => 'chat_id không hợp lệ.' ) );
				}
				wp_send_json_success( array( 'message' => 'Đã thêm người nhận. Bấm "Gửi thử" để kiểm tra.', 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'rename':
				$name = PDLFN_Store::clean( $post['name'] ?? '', 60 );
				if ( '' === $name ) {
					wp_send_json_error( array( 'message' => 'Tên trống.' ) );
				}
				PDLFN_Store::update_recipient( $channel, $key, array( 'name' => $name ) );
				wp_send_json_success( array( 'message' => 'Đã đổi tên.' ) );
				break;

			case 'toggle_recipient':
				$rows = PDLFN_Store::recipients( $channel );
				if ( ! isset( $rows[ $key ] ) ) {
					wp_send_json_error( array( 'message' => 'Không thấy người nhận.' ) );
				}
				PDLFN_Store::update_recipient( $channel, $key, array( 'active' => empty( $rows[ $key ]['active'] ) ? 1 : 0 ) );
				wp_send_json_success( array( 'message' => empty( $rows[ $key ]['active'] ) ? 'Đã bật người nhận.' : 'Đã tắt người nhận.', 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'remove_recipient':
				PDLFN_Store::remove_recipient( $channel, $key );
				wp_send_json_success( array( 'message' => 'Đã xoá người nhận.', 'panels' => self::panels( $channel_panels ) ) );
				break;

			case 'test_recipient':
			case 'test_channel':
				$opts = array( 'force' => true, 'channel' => $channel, 'test' => true, 'all' => true, 'context' => 'Gửi thử' );
				if ( 'test_recipient' === $op ) {
					$opts['key'] = $key;
				}
				list( $ok, $msg ) = self::results_message( PDLFN_Sender::dispatch( PDLFN_Message::sample_data(), $opts ) );
				wp_send_json_success( array( 'message' => $msg, 'ok' => $ok, 'panels' => self::panels( array_merge( $channel_panels, array( 'log' ) ) ) ) );
				break;

			case 'preview_template':
				wp_send_json_success( array( 'preview' => PDLFN_Message::render( (string) ( $post['template'] ?? '' ), PDLFN_Message::sample_data() ) ) );
				break;

			case 'save_template':
				$template = str_replace( "\r\n", "\n", sanitize_textarea_field( $post['template'] ?? '' ) );
				$template = trim( $template ) === trim( PDLFN_Store::default_template() ) ? '' : $template;
				PDLFN_Store::update_settings( array( 'template' => $template ) );
				wp_send_json_success( array( 'message' => 'Đã lưu mẫu tin.', 'panels' => self::panels( array( 'template' ) ) ) );
				break;

			case 'reset_template':
				PDLFN_Store::update_settings( array( 'template' => '' ) );
				wp_send_json_success( array( 'message' => 'Đã quay về mẫu mặc định.', 'panels' => self::panels( array( 'template' ) ) ) );
				break;

			case 'save_forms':
				$detected = array_map( 'strval', array_keys( PDLFN_Bricks::detect_forms() ) );
				$forms    = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $post['forms'] ?? array() ) ), $detected ) );
				$routes   = array();
				foreach ( (array) ( $post['route'] ?? array() ) as $form_id => $route ) {
					$form_id = sanitize_key( $form_id );
					if ( ! in_array( $form_id, $detected, true ) || ! is_array( $route ) || 'pick' !== ( $route['mode'] ?? '' ) ) {
						continue;
					}
					$routes[ $form_id ] = array();
					foreach ( array_keys( PDLFN_Store::channels() ) as $ch ) {
						$keys                      = array_map( 'sanitize_key', (array) ( $route[ $ch ] ?? array() ) );
						$routes[ $form_id ][ $ch ] = array_values( array_intersect( $keys, array_map( 'strval', array_keys( PDLFN_Store::recipients( $ch ) ) ) ) );
					}
				}
				PDLFN_Store::update_settings(
					array(
						'scope'  => ( isset( $post['scope'] ) && 'list' === $post['scope'] ) ? 'list' : 'all',
						'forms'  => $forms,
						'routes' => $routes,
					)
				);
				wp_send_json_success( array( 'message' => 'Đã lưu form áp dụng và người nhận từng form.', 'panels' => self::panels( array( 'overview', 'forms', 'channel-zalo', 'channel-tg' ) ) ) );
				break;

			case 'test_form':
				$form_id = sanitize_key( $post['form'] ?? '' );
				$forms   = PDLFN_Bricks::detect_forms();
				if ( ! isset( $forms[ $form_id ] ) ) {
					wp_send_json_error( array( 'message' => 'Không thấy form.' ) );
				}
				$data              = PDLFN_Message::sample_data();
				$data['form_id']   = $form_id;
				$data['form_name'] = self::form_name( $form_id, $forms[ $form_id ] );
				$results           = PDLFN_Sender::dispatch( $data, array( 'test' => true, 'context' => 'Gửi thử: ' . $data['form_name'] ) );
				list( $ok, $msg )  = $results ? self::results_message( $results ) : array( false, 'Form này chưa gửi tới ai: kênh chưa bật, hoặc form chọn người nhận riêng mà chưa tick ai (nhớ bấm Lưu trước khi gửi thử).' );
				wp_send_json_success( array( 'message' => $msg, 'ok' => $ok, 'panels' => self::panels( array( 'overview', 'channel-zalo', 'channel-tg', 'log' ) ) ) );
				break;

			case 'refresh_forms':
				$found = self::capture( array( __CLASS__, 'panel_forms' ), true );
				wp_send_json_success( array( 'message' => 'Đã dò lại form: thấy ' . count( PDLFN_Bricks::detect_forms() ) . ' form.', 'panels' => array_merge( array( 'forms' => $found ), self::panels( array( 'overview' ) ) ) ) );
				break;

			case 'toggle_retry':
				PDLFN_Store::update_settings( array( 'retry' => empty( $post['value'] ) ? 0 : 1 ) );
				wp_send_json_success( array( 'message' => empty( $post['value'] ) ? 'Đã tắt tự gửi lại.' : 'Đã bật tự gửi lại.' ) );
				break;

			case 'run_queue':
				list( $ok, $msg ) = self::results_message( PDLFN_Sender::process_queue( true ) );
				wp_send_json_success( array( 'message' => $msg, 'ok' => $ok, 'panels' => self::panels( array( 'overview', 'log', 'channel-zalo', 'channel-tg' ) ) ) );
				break;

			case 'clear_queue':
				PDLFN_Sender::clear_queue();
				wp_send_json_success( array( 'message' => 'Đã bỏ hàng đợi.', 'panels' => self::panels( array( 'overview', 'log' ) ) ) );
				break;

			case 'clear_log':
				PDLFN_Store::clear_log();
				wp_send_json_success( array( 'message' => 'Đã xoá nhật ký.', 'panels' => self::panels( array( 'overview', 'log' ) ) ) );
				break;
		}
		wp_send_json_error( array( 'message' => 'Thao tác không hợp lệ.' ) );
	}

	/**
	 * "Thêm người nhận tự động": getUpdates long-poll ~20s. Zalo trả 408 khi không có tin mới; mỗi tin chỉ trả 1 lần
	 * → người dùng bấm nút rồi nhắn bot trong lúc chờ (JS gọi lặp tới 60 giây). Không lưu gì ở bước này.
	 */
	private static function ajax_find( $channel ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 45 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		list( $ok, $note, $kind, $data ) = PDLFN_Api::call( $channel, 'getUpdates', array( 'timeout' => 20 ), 28 );
		if ( ! $ok ) {
			if ( false !== strpos( $note, '408' ) ) {
				wp_send_json_success( array( 'chats' => array() ) );
			}
			$hint = ( false !== strpos( $note, '409' ) || false !== stripos( $note, 'webhook' ) ) ? ' — bot đang đặt webhook nên không đọc được tin; lấy chat_id từ hệ thống webhook rồi nhập tay.' : '';
			wp_send_json_error( array( 'message' => 'Lỗi: ' . $note . $hint ) );
		}
		$updates = ( is_array( $data ) && ( isset( $data[0] ) || array() === $data ) ) ? $data : array( $data );
		$known   = PDLFN_Store::recipients( $channel );
		$chats   = array();
		foreach ( $updates as $update ) {
			if ( ! is_array( $update ) ) {
				continue;
			}
			$message = $update['message'] ?? ( $update['channel_post'] ?? ( $update['my_chat_member'] ?? null ) );
			$chat    = is_array( $message ) ? ( $message['chat'] ?? null ) : null;
			if ( ! is_array( $chat ) || ! isset( $chat['id'] ) ) {
				continue;
			}
			$from         = (array) ( $message['from'] ?? array() );
			$name         = $chat['title'] ?? trim( ( $from['first_name'] ?? '' ) . ' ' . ( $from['last_name'] ?? '' ) );
			$name         = $name ? $name : ( $from['display_name'] ?? ( $from['username'] ?? '' ) );
			$id           = PDLFN_Store::clean_chat_id( (string) $chat['id'] );
			$chats[ $id ] = array(
				'id'    => $id,
				'name'  => PDLFN_Store::clean( $name ? $name : '(không tên)', 60 ),
				'type'  => PDLFN_Store::clean( strtolower( (string) ( $chat['type'] ?? ( $chat['chat_type'] ?? '' ) ) ), 20 ),
				'text'  => PDLFN_Store::clean( $message['text'] ?? '', 40 ),
				'known' => isset( $known[ PDLFN_Store::key( $id ) ] ),
			);
		}
		wp_send_json_success( array( 'chats' => array_values( $chats ) ) );
	}
}
