<?php
/**
 * Trang Cài đặt → Thông báo form. Mọi thao tác qua một điểm AJAX (`pdlfn`, tham số `op`),
 * máy chủ trả HTML các khung cần vẽ lại → JS thay đúng khung đó.
 * Bảo mật: manage_options + nonce; token không bao giờ in ra; chat_id chỉ hiện 4 số cuối
 * (riêng kết quả "Tìm chat_id" trả về trình duyệt quản trị viên để chọn).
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
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Trang                                                               */
	/* ------------------------------------------------------------------ */

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$errors = self::recent_errors();
		?>
		<div class="wrap pdlfn">
			<header class="pdlfn-head">
				<div>
					<h1>Thông báo form</h1>
					<p>Khách gửi form Bricks → email vẫn gửi như cũ, site gửi thêm tin tóm tắt tới Zalo Bot / Telegram của bạn.</p>
				</div>
				<span class="pdlfn-ver">v<?php echo esc_html( PDLFN_VERSION ); ?></span>
			</header>
			<hr class="wp-header-end">
			<?php if ( ! defined( 'BRICKS_VERSION' ) ) : ?>
				<div class="notice notice-warning"><p>Chưa thấy theme Bricks đang chạy — plugin chỉ gửi tin cho form Bricks.</p></div>
			<?php endif; ?>
			<div class="pdlfn-toast" role="status" aria-live="polite"></div>

			<section data-panel="overview"><?php self::panel_overview(); ?></section>

			<nav class="pdlfn-tabs" role="tablist">
				<button type="button" role="tab" data-tab="channels" class="is-active">Kênh &amp; người nhận</button>
				<button type="button" role="tab" data-tab="template">Mẫu tin</button>
				<button type="button" role="tab" data-tab="forms">Form áp dụng</button>
				<button type="button" role="tab" data-tab="log">Nhật ký<?php echo $errors ? ' <b class="pdlfn-count">' . (int) $errors . '</b>' : ''; ?></button>
			</nav>

			<div class="pdlfn-tab is-active" data-tabpanel="channels">
				<div class="pdlfn-grid">
					<?php foreach ( array_keys( PDLFN_Store::channels() ) as $channel ) : ?>
						<section class="pdlfn-card pdlfn-ch pdlfn-ch--<?php echo esc_attr( $channel ); ?>" data-panel="channel-<?php echo esc_attr( $channel ); ?>" data-channel="<?php echo esc_attr( $channel ); ?>">
							<?php self::panel_channel( $channel ); ?>
						</section>
					<?php endforeach; ?>
				</div>
				<?php self::help_box(); ?>
			</div>
			<div class="pdlfn-tab" data-tabpanel="template" hidden>
				<section data-panel="template"><?php self::panel_template(); ?></section>
			</div>
			<div class="pdlfn-tab" data-tabpanel="forms" hidden>
				<section class="pdlfn-card" data-panel="forms"><?php self::panel_forms(); ?></section>
			</div>
			<div class="pdlfn-tab" data-tabpanel="log" hidden>
				<section data-panel="log"><?php self::panel_log(); ?></section>
			</div>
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
			return array( 'off', 'Chưa có token' );
		}
		if ( ! $active ) {
			return array( 'warn', 'Chưa có người nhận' );
		}
		if ( empty( $settings[ $channel . '_enabled' ] ) ) {
			return array( 'off', 'Đang tắt' );
		}
		if ( $bad ) {
			return array( 'warn', 'Đang gửi · ' . count( $bad ) . ' người nhận lỗi' );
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
		?>
		<div class="pdlfn-stats">
			<?php
			foreach ( PDLFN_Store::channels() as $channel => $meta ) :
				$state = self::channel_state( $channel );
				?>
				<div class="pdlfn-stat pdlfn-stat--<?php echo esc_attr( $channel ); ?>">
					<span class="pdlfn-stat__label"><?php echo esc_html( $meta['name'] ); ?></span>
					<span class="pdlfn-pill is-<?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
				</div>
			<?php endforeach; ?>
			<div class="pdlfn-stat">
				<span class="pdlfn-stat__label">7 ngày qua</span>
				<strong><?php echo (int) $ok; ?> tin OK</strong><?php echo $fail ? '<span class="pdlfn-red">' . (int) $fail . ' lỗi</span>' : ''; ?>
				<?php echo $last ? '<small>Gần nhất ' . esc_html( self::date( $last ) ) . '</small>' : ''; ?>
			</div>
			<div class="pdlfn-stat">
				<span class="pdlfn-stat__label">Chờ gửi lại</span>
				<strong><?php echo (int) $queue; ?></strong>
				<small><?php echo $queue ? 'Xem tab Nhật ký' : 'Không có'; ?></small>
			</div>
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
		?>
		<header class="pdlfn-ch__head">
			<span class="pdlfn-ch__logo" aria-hidden="true"><?php echo 'zalo' === $channel ? 'Z' : '✈'; ?></span>
			<div class="pdlfn-ch__title">
				<h2><?php echo esc_html( $meta['name'] ); ?></h2>
				<span class="pdlfn-pill is-<?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
			</div>
			<label class="pdlfn-switch" title="Bật / tắt gửi tin qua kênh này">
				<input type="checkbox" data-op="toggle_channel" <?php checked( $enabled ); ?> <?php disabled( ! $token ); ?>>
				<span>Bật</span>
			</label>
		</header>

		<div class="pdlfn-block">
			<div class="pdlfn-block__row">
				<strong>Bot token</strong>
				<?php if ( $token ) : ?>
					<span class="pdlfn-pill is-ok">✓ Đã lưu</span>
					<button type="button" class="button-link" data-reveal=".pdlfn-token-form">Đổi token</button>
					<button type="button" class="button-link pdlfn-danger" data-op="clear_token" data-confirm="Xoá token <?php echo esc_attr( $meta['name'] ); ?>? Kênh sẽ ngừng gửi.">Xoá</button>
				<?php else : ?>
					<span class="pdlfn-pill is-off">Chưa có</span>
				<?php endif; ?>
			</div>
			<form class="pdlfn-token-form pdlfn-inline" <?php echo $token ? 'hidden' : ''; ?> data-op="save_token" autocomplete="off">
				<input type="password" name="token" autocomplete="new-password" placeholder="<?php echo 'zalo' === $channel ? 'Dán Bot Token Zalo' : 'Dán token từ @BotFather'; ?>" required>
				<button class="button button-primary">Lưu token</button>
			</form>
			<p class="pdlfn-hint">
				<?php
				echo 'zalo' === $channel
					? 'Token do Zalo Bot Creator gửi vào tin nhắn Zalo khi tạo bot (OA "Zalo Bot Manager" → Tạo bot). Đổi sang bot khác thì phải lấy lại chat_id: chat_id của bot cũ không dùng được.'
					: 'Mở @BotFather → /newbot (hoặc /mybots → API Token) → chép token.';
				?>
			</p>
		</div>

		<div class="pdlfn-block">
			<div class="pdlfn-block__row">
				<strong>Người nhận</strong>
				<span class="pdlfn-muted"><?php echo (int) count( PDLFN_Store::active_recipients( $channel ) ); ?> đang bật / <?php echo (int) count( $rows ); ?></span>
			</div>
			<?php if ( $rows ) : ?>
				<ul class="pdlfn-people">
					<?php foreach ( $rows as $key => $row ) : ?>
						<?php self::recipient_row( $channel, $key, $row ); ?>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="pdlfn-empty">Chưa có người nhận. Mỗi lần có form mới, tin sẽ gửi tới <em>tất cả</em> người nhận đang bật.</p>
			<?php endif; ?>

			<div class="pdlfn-add">
				<button type="button" class="button button-primary" data-op="find" <?php disabled( ! $token ); ?>>🔍 Thêm người nhận tự động</button>
				<button type="button" class="button" data-reveal=".pdlfn-manual">+ Nhập chat_id</button>
				<?php if ( $rows ) : ?>
					<button type="button" class="button" data-op="test_channel" <?php disabled( ! $token ); ?>>Gửi thử tất cả</button>
				<?php endif; ?>
			</div>
			<form class="pdlfn-manual pdlfn-inline" hidden data-op="add_recipient" autocomplete="off">
				<input type="text" name="chat_id" placeholder="chat_id" required>
				<input type="text" name="name" placeholder="Tên gợi nhớ (vd. Phú, Nhóm sale)">
				<button class="button button-primary">Thêm</button>
			</form>
			<div class="pdlfn-find" hidden aria-live="polite"></div>
			<p class="pdlfn-hint">
				<?php
				echo 'zalo' === $channel
					? 'Bấm "Thêm người nhận tự động" rồi để người đó nhắn 1 tin bất kỳ cho bot trong 60 giây. Thêm được nhiều người: mỗi người làm một lần.'
					: 'Cá nhân: bấm Start / nhắn bot. Nhóm: thêm bot vào nhóm rồi nhắn trong nhóm (chat_id nhóm bắt đầu bằng -). Rồi bấm nút tự động.';
				?>
			</p>
		</div>
		<?php
	}

	private static function recipient_row( $channel, $key, array $row ) {
		$states = array(
			'ok'      => array( 'ok', '✓ Gửi được' ),
			'invalid' => array( 'bad', '⚠ chat_id hỏng' ),
			'error'   => array( 'warn', '✕ Lỗi lần trước' ),
			''        => array( 'off', 'Chưa gửi' ),
		);
		$state  = $states[ $row['state'] ] ?? $states[''];
		$active = ! empty( $row['active'] );
		?>
		<li class="pdlfn-person<?php echo $active ? '' : ' is-paused'; ?>" data-key="<?php echo esc_attr( $key ); ?>">
			<div class="pdlfn-person__main">
				<span class="pdlfn-avatar" aria-hidden="true"><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $row['name'], 0, 1 ) ) : strtoupper( substr( $row['name'], 0, 1 ) ) ); ?></span>
				<div>
					<form class="pdlfn-rename" data-op="rename">
						<input type="text" name="name" value="<?php echo esc_attr( $row['name'] ); ?>" aria-label="Tên người nhận" maxlength="60">
					</form>
					<small><code><?php echo esc_html( PDLFN_Store::mask( $row['id'] ) ); ?></code>
						<span class="pdlfn-pill is-<?php echo esc_attr( $active ? $state[0] : 'off' ); ?>"><?php echo esc_html( $active ? $state[1] : 'Đang tắt' ); ?></span>
						<?php echo $row['last_time'] ? '<span class="pdlfn-muted">' . esc_html( self::date( $row['last_time'] ) ) . '</span>' : ''; ?>
					</small>
					<?php $receives = self::recipient_forms( $channel, $key ); ?>
					<?php if ( '' !== $receives ) : ?>
						<p class="pdlfn-person__forms"><?php echo esc_html( $receives ); ?></p>
					<?php endif; ?>
					<?php if ( $active && in_array( $row['state'], array( 'invalid', 'error' ), true ) && $row['last_note'] ) : ?>
						<p class="pdlfn-person__err"><?php echo esc_html( $row['last_note'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="pdlfn-person__actions">
				<button type="button" class="button button-small" data-op="test_recipient">Gửi thử</button>
				<button type="button" class="button button-small" data-op="toggle_recipient"><?php echo $active ? 'Tắt' : 'Bật'; ?></button>
				<button type="button" class="button button-small pdlfn-danger" data-op="remove_recipient" data-confirm="Xoá người nhận &quot;<?php echo esc_attr( $row['name'] ); ?>&quot;?">Xoá</button>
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
			return 'Không nhận form nào (xem tab Form áp dụng)';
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

	private static function help_box() {
		?>
		<details class="pdlfn-card pdlfn-help">
			<summary>Hướng dẫn nhanh &amp; xử lý lỗi thường gặp</summary>
			<ul>
				<li><strong>Nhiều người cùng nhận:</strong> thêm từng người vào danh sách. Mặc định mỗi form gửi tới mọi người nhận đang bật; muốn form nào gửi người khác thì vào tab <em>Form áp dụng</em> → "Chọn người nhận". Zalo: mỗi tin tới mỗi người tính 1 tin vào hạn mức tháng của bot.</li>
				<li><strong>⚠ chat_id hỏng</strong> (Zalo mã 410, Telegram "chat not found"/"blocked"): chat_id thuộc bot khác (vừa đổi token) hoặc người nhận đã chặn/xoá bot. Xoá người đó rồi thêm lại bằng nút tự động.</li>
				<li><strong>Token sai / bị thu hồi:</strong> đổi token mới, rồi thêm lại người nhận (chat_id gắn với từng bot).</li>
				<li><strong>Lỗi mạng / máy chủ bận:</strong> plugin tự gửi lại sau 2, 10, 30 phút (xem tab Nhật ký).</li>
				<li><strong>Nút tự động báo lỗi webhook:</strong> bot đang đặt webhook cho việc khác → lấy chat_id từ hệ thống webhook (<code>message.chat.id</code>) rồi nhập tay.</li>
				<li>Dùng chung bot với site khác được; tin phân biệt bằng dòng 🌐 tên miền.</li>
			</ul>
		</details>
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
			<form class="pdlfn-card pdlfn-tpl__edit" data-op="save_template">
				<div class="pdlfn-block__row">
					<h2>Mẫu tin</h2>
					<span class="pdlfn-pill is-<?php echo $custom ? 'ok' : 'off'; ?>"><?php echo $custom ? 'Mẫu riêng' : 'Mẫu mặc định (mẫu A)'; ?></span>
				</div>
				<textarea name="template" rows="12" spellcheck="false"><?php echo esc_textarea( $template ); ?></textarea>
				<p class="pdlfn-hint">Bấm một biến để chèn vào chỗ con trỏ. Dòng có biến mà biến rỗng sẽ tự ẩn. Dùng chung cho Zalo và Telegram (Zalo tối đa 2.000 ký tự, tự cắt).</p>
				<div class="pdlfn-vars">
					<?php foreach ( PDLFN_Message::var_help() as $var => $help ) : ?>
						<button type="button" class="pdlfn-var" data-insert="<?php echo esc_attr( $var ); ?>" title="<?php echo esc_attr( $help ); ?>"><?php echo esc_html( $var ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="pdlfn-add">
					<button class="button button-primary">Lưu mẫu</button>
					<button type="button" class="button" data-op="reset_template" data-confirm="Quay về mẫu mặc định?">Mẫu mặc định</button>
				</div>
			</form>
			<div class="pdlfn-card pdlfn-tpl__preview">
				<div class="pdlfn-block__row"><h2>Xem trước</h2><span class="pdlfn-muted">dữ liệu mẫu</span></div>
				<div class="pdlfn-phone">
					<div class="pdlfn-phone__bar">Bot thông báo</div>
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
		<form data-op="save_forms">
			<div class="pdlfn-block__row">
				<h2>Form áp dụng</h2>
				<button type="button" class="button-link" data-op="refresh_forms">↻ Dò lại form</button>
			</div>
			<p class="pdlfn-hint">Form Bricks phải có action <strong>Custom</strong> (Bricks → Form → Actions, đặt sau Email). Form chưa có action này sẽ không gửi tin.</p>
			<div class="pdlfn-seg">
				<label><input type="radio" name="scope" value="all" <?php checked( 'all', $settings['scope'] ); ?>> Mọi form có action Custom</label>
				<label><input type="radio" name="scope" value="list" <?php checked( 'list', $settings['scope'] ); ?>> Chỉ form được tick</label>
			</div>
			<?php if ( ! $forms ) : ?>
				<p class="pdlfn-empty">Không tìm thấy form Bricks nào.</p>
			<?php else : ?>
				<ul class="pdlfn-forms">
					<?php foreach ( $forms as $id => $form ) : ?>
						<?php
						$route = PDLFN_Store::route( $id );
						$pick  = null !== $route;
						$base  = 'route[' . $id . ']';
						?>
						<li>
							<label>
								<input type="checkbox" name="forms[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( (string) $id, array_map( 'strval', (array) $settings['forms'] ), true ) ); ?>>
								<span>
									<strong><?php echo esc_html( self::form_name( $id, $form ) ); ?></strong>
									<?php echo $form['custom'] ? '<span class="pdlfn-pill is-ok">✓ có action Custom</span>' : '<span class="pdlfn-pill is-warn">chưa có action Custom</span>'; ?>
									<small><?php echo esc_html( $form['where'] ); ?> · form #<?php echo esc_html( $id ); ?> · actions: <?php echo esc_html( $form['actions'] ? $form['actions'] : '—' ); ?></small>
								</span>
							</label>
							<div class="pdlfn-route">
								<div class="pdlfn-route__mode">
									<span>Gửi tới:</span>
									<label><input type="radio" name="<?php echo esc_attr( $base ); ?>[mode]" value="all" <?php checked( ! $pick ); ?>> Mọi người nhận</label>
									<label><input type="radio" name="<?php echo esc_attr( $base ); ?>[mode]" value="pick" <?php checked( $pick ); ?>> Chọn người nhận</label>
									<button type="button" class="button button-small" data-op="test_form" data-form="<?php echo esc_attr( $id ); ?>" title="Gửi tin mẫu tới đúng người nhận của form này (đã lưu)">Gửi thử form này</button>
								</div>
								<div class="pdlfn-route__pick" <?php echo $pick ? '' : 'hidden'; ?>>
									<?php echo self::route_picker( $base, $route ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								</div>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<div class="pdlfn-add"><button class="button button-primary">Lưu</button></div>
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
			$html   .= '<fieldset><legend>' . esc_html( $meta['short'] ) . '</legend>';
			foreach ( $rows as $key => $row ) {
				$html .= '<label><input type="checkbox" name="' . esc_attr( $base . '[' . $channel . '][]' ) . '" value="' . esc_attr( $key ) . '"' . checked( in_array( (string) $key, $checked, true ), true, false ) . '> '
					. esc_html( $row['name'] ) . ' <code>' . esc_html( PDLFN_Store::mask( $row['id'] ) ) . '</code>'
					. ( empty( $row['active'] ) ? ' <span class="pdlfn-pill is-off">đang tắt</span>' : '' ) . '</label>';
			}
			$html .= '</fieldset>';
		}
		if ( ! $any ) {
			return '<p class="pdlfn-empty">Chưa có người nhận nào — thêm ở tab Kênh &amp; người nhận.</p>';
		}
		return $html . '<p class="pdlfn-hint">Không tick ai ở một kênh = form này không gửi kênh đó. Người nhận thêm sau sẽ không tự có trong form chọn riêng.</p>';
	}

	/* ------------------------------------------------------------------ */
	/* Khung: nhật ký + hàng đợi                                           */
	/* ------------------------------------------------------------------ */

	public static function panel_log() {
		$settings = PDLFN_Store::settings();
		$queue    = PDLFN_Store::queue();
		$log      = PDLFN_Store::log_rows();
		?>
		<div class="pdlfn-card">
			<div class="pdlfn-block__row">
				<h2>Tự gửi lại khi lỗi</h2>
				<label class="pdlfn-switch"><input type="checkbox" data-op="toggle_retry" <?php checked( ! empty( $settings['retry'] ) ); ?>><span>Bật</span></label>
			</div>
			<p class="pdlfn-hint">Lỗi mạng, máy chủ Zalo/Telegram bận hoặc quá giới hạn → tự gửi lại sau 2, 10, 30 phút (tối đa 3 lần). Lỗi chat_id / token thì không gửi lại (phải sửa cài đặt).</p>
			<?php if ( $queue ) : ?>
				<table class="pdlfn-table">
					<thead><tr><th>Kênh</th><th>Người nhận</th><th>Form</th><th>Đã thử</th><th>Lần tới</th></tr></thead>
					<tbody>
					<?php foreach ( $queue as $item ) : ?>
						<tr>
							<td><?php echo esc_html( PDLFN_Store::channels()[ $item['channel'] ]['short'] ?? $item['channel'] ); ?></td>
							<td><?php echo esc_html( PDLFN_Store::recipient_name( $item['channel'], $item['chat'] ) ); ?></td>
							<td><?php echo esc_html( $item['context'] ); ?></td>
							<td><?php echo (int) $item['attempts']; ?></td>
							<td><?php echo esc_html( self::date( $item['next'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<div class="pdlfn-add">
					<button type="button" class="button button-primary" data-op="run_queue">Gửi lại ngay</button>
					<button type="button" class="button pdlfn-danger" data-op="clear_queue" data-confirm="Bỏ mọi tin đang chờ gửi lại?">Bỏ hàng đợi</button>
				</div>
			<?php else : ?>
				<p class="pdlfn-empty">Không có tin nào chờ gửi lại.</p>
			<?php endif; ?>
		</div>

		<div class="pdlfn-card">
			<div class="pdlfn-block__row">
				<h2>Nhật ký gửi</h2>
				<div class="pdlfn-filter" role="group" aria-label="Lọc nhật ký">
					<button type="button" class="is-active" data-filter="all">Tất cả</button>
					<button type="button" data-filter="fail">Lỗi</button>
					<button type="button" data-filter="zalo">Zalo</button>
					<button type="button" data-filter="tg">Telegram</button>
				</div>
			</div>
			<?php if ( ! $log ) : ?>
				<p class="pdlfn-empty">Chưa có lần gửi nào.</p>
			<?php else : ?>
				<div class="pdlfn-scroll">
				<table class="pdlfn-table pdlfn-log">
					<thead><tr><th>Lúc</th><th>Kênh</th><th>Người nhận</th><th>Kết quả</th><th>Form</th></tr></thead>
					<tbody>
					<?php
					foreach ( $log as $row ) :
						$ch = $row['ch'] ?? ( 'Telegram' === ( $row['channel'] ?? '' ) ? 'tg' : strtolower( (string) ( $row['channel'] ?? '' ) ) );
						?>
						<tr data-ch="<?php echo esc_attr( $ch ); ?>" data-ok="<?php echo $row['ok'] ? 1 : 0; ?>">
							<td data-label="Lúc"><?php echo esc_html( self::date( $row['time'] ) ); ?></td>
							<td data-label="Kênh"><?php echo esc_html( $row['channel'] ?? '' ); ?></td>
							<td data-label="Người nhận"><?php echo esc_html( ( $row['recipient'] ?? '' ) ? $row['recipient'] : '—' ); ?></td>
							<td data-label="Kết quả">
								<?php echo $row['ok'] ? '<span class="pdlfn-pill is-ok">OK</span>' : '<span class="pdlfn-pill is-bad">Lỗi</span>'; ?>
								<?php echo ! empty( $row['test'] ) ? '<span class="pdlfn-pill is-off">thử</span>' : ''; ?>
								<?php echo (int) ( $row['attempt'] ?? 1 ) > 1 ? '<span class="pdlfn-pill is-off">lần ' . (int) $row['attempt'] . '</span>' : ''; ?>
								<?php echo $row['ok'] ? '' : '<small>' . esc_html( $row['note'] ) . '</small>'; ?>
							</td>
							<td data-label="Form"><?php echo esc_html( $row['context'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<div class="pdlfn-add">
					<span class="pdlfn-muted">Giữ <?php echo (int) PDLFN_Store::LOG_MAX; ?> dòng gần nhất. Không ghi nội dung khách điền, không ghi token.</span>
					<button type="button" class="button-link pdlfn-danger" data-op="clear_log" data-confirm="Xoá toàn bộ nhật ký?">Xoá nhật ký</button>
				</div>
			<?php endif; ?>
		</div>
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
				wp_send_json_success( array( 'message' => 'Đã lưu form áp dụng và người nhận từng form.', 'panels' => self::panels( array( 'forms', 'channel-zalo', 'channel-tg' ) ) ) );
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
				wp_send_json_success( array( 'message' => 'Đã dò lại form.', 'panels' => array( 'forms' => self::capture( array( __CLASS__, 'panel_forms' ), true ) ) ) );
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
