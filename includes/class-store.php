<?php
/**
 * Lưu trữ: cài đặt, token, người nhận, nhật ký, hàng đợi gửi lại.
 *
 * Option dùng lại từ bản child theme (không đổi tên để cài plugin là chạy ngay):
 *   pdl_form_notify_settings              cài đặt chung (thêm khoá mới, giữ khoá cũ)
 *   pdl_form_notify_{tg,zalo}_token       token bot (autoload no) — không bao giờ in ra HTML
 *   pdl_form_notify_{tg,zalo}_chat        danh sách chat_id dạng "a,b" — plugin vẫn ghi đồng bộ để quay lại bản cũ được
 *   pdl_form_notify_log                   nhật ký (bản cũ đọc được: time/channel/ok/note/context)
 * Option mới:
 *   pdl_form_notify_recipients            [ channel => [ key => {id,name,active,state,last_time,last_note} ] ]
 *   pdl_form_notify_queue                 hàng đợi gửi lại
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Store {

	const LOG_MAX   = 200;
	const QUEUE_MAX = 100;

	/** Kênh hỗ trợ: tên hiển thị, giới hạn ký tự, tên trong nhật ký cũ. */
	public static function channels() {
		return array(
			'zalo' => array(
				'name'  => 'Zalo Bot',
				'short' => 'Zalo',
				'max'   => 2000,
			),
			'tg'   => array(
				'name'  => 'Telegram',
				'short' => 'Telegram',
				'max'   => 4000,
			),
		);
	}

	public static function channel_ok( $channel ) {
		return isset( self::channels()[ $channel ] );
	}

	/* ------------------------------------------------------------------ */
	/* Cài đặt                                                             */
	/* ------------------------------------------------------------------ */

	public static function default_template() {
		return "{tieu_de}\n\n{cac_truong}\n\n🕒 {gio} · {thu} {ngay}\n🌐 {trang}";
	}

	public static function settings() {
		$settings = get_option( 'pdl_form_notify_settings', array() );
		return wp_parse_args(
			is_array( $settings ) ? $settings : array(),
			array(
				'tg_enabled'   => 0,
				'zalo_enabled' => 0,
				'scope'        => 'all', // all = mọi form có action Custom; list = chỉ form đã chọn.
				'forms'        => array(),
				'routes'       => array(), // form_id => [ kênh => [key người nhận] ]; form không có ở đây = gửi mọi người nhận.
				'template'     => '',    // trống = mẫu mặc định (mẫu A).
				'retry'        => 1,     // tự gửi lại khi lỗi mạng / máy chủ bận.
				'skip_utm'     => 1,     // bỏ trường ẩn utm_* khỏi tin.
			)
		);
	}

	public static function update_settings( array $changes ) {
		$settings = array_merge( self::settings(), $changes );
		update_option( 'pdl_form_notify_settings', $settings );
		return $settings;
	}

	public static function template() {
		$template = (string) self::settings()['template'];
		return '' === trim( $template ) ? self::default_template() : $template;
	}

	/* ------------------------------------------------------------------ */
	/* Token                                                               */
	/* ------------------------------------------------------------------ */

	public static function token( $channel ) {
		return self::channel_ok( $channel ) ? trim( (string) get_option( 'pdl_form_notify_' . $channel . '_token', '' ) ) : '';
	}

	public static function has_token( $channel ) {
		return '' !== self::token( $channel );
	}

	public static function set_token( $channel, $token ) {
		$token = trim( (string) $token );
		if ( '' === $token ) {
			delete_option( 'pdl_form_notify_' . $channel . '_token' );
		} else {
			update_option( 'pdl_form_notify_' . $channel . '_token', $token, false );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Người nhận                                                          */
	/* ------------------------------------------------------------------ */

	public static function key( $chat_id ) {
		return substr( md5( 'pdlfn|' . $chat_id ), 0, 12 );
	}

	public static function clean_chat_id( $chat_id ) {
		return preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $chat_id );
	}

	public static function mask( $chat_id ) {
		$chat_id = (string) $chat_id;
		return '••••' . ( strlen( $chat_id ) > 4 ? substr( $chat_id, -4 ) : '' );
	}

	/** Mọi người nhận, đã chuyển danh sách chat_id cũ vào lần đầu. */
	public static function all_recipients() {
		$all = get_option( 'pdl_form_notify_recipients', false );
		if ( ! is_array( $all ) ) {
			$all = array();
			foreach ( array_keys( self::channels() ) as $channel ) {
				$all[ $channel ] = array();
				$raw             = (string) get_option( 'pdl_form_notify_' . $channel . '_chat', '' );
				$number          = 0;
				foreach ( preg_split( '/[\s,;]+/', $raw ) as $chat_id ) {
					$chat_id = self::clean_chat_id( trim( $chat_id ) );
					if ( '' === $chat_id ) {
						continue;
					}
					++$number;
					$all[ $channel ][ self::key( $chat_id ) ] = self::new_recipient( $chat_id, 'Người nhận ' . $number );
				}
			}
			update_option( 'pdl_form_notify_recipients', $all, false );
		}
		foreach ( array_keys( self::channels() ) as $channel ) {
			if ( ! isset( $all[ $channel ] ) || ! is_array( $all[ $channel ] ) ) {
				$all[ $channel ] = array();
			}
		}
		return $all;
	}

	public static function recipients( $channel ) {
		$all = self::all_recipients();
		return $all[ $channel ] ?? array();
	}

	public static function active_recipients( $channel ) {
		return array_filter(
			self::recipients( $channel ),
			function ( $row ) {
				return ! empty( $row['active'] );
			}
		);
	}

	/**
	 * Người nhận riêng của một form: null = form gửi mọi người nhận đang bật;
	 * mảng [ kênh => [key] ] = chỉ những người được chọn (kênh rỗng = không gửi kênh đó).
	 */
	public static function route( $form_id ) {
		$routes  = (array) self::settings()['routes'];
		$form_id = (string) $form_id;
		if ( '' === $form_id || ! isset( $routes[ $form_id ] ) || ! is_array( $routes[ $form_id ] ) ) {
			return null;
		}
		return $routes[ $form_id ];
	}

	/** Người nhận đang bật sẽ nhận tin của form này ở một kênh. */
	public static function recipients_for( $channel, $form_id ) {
		$rows  = self::active_recipients( $channel );
		$route = self::route( $form_id );
		if ( null === $route ) {
			return $rows;
		}
		$keys = array_map( 'strval', (array) ( $route[ $channel ] ?? array() ) );
		return array_intersect_key( $rows, array_flip( $keys ) );
	}

	/** Form có chọn người nhận riêng và không chọn ai ở kênh này → bỏ qua kênh (không phải lỗi). */
	public static function route_skips( $channel, $form_id ) {
		$route = self::route( $form_id );
		return null !== $route && empty( $route[ $channel ] );
	}

	public static function new_recipient( $chat_id, $name ) {
		return array(
			'id'        => (string) $chat_id,
			'name'      => sanitize_text_field( (string) $name ),
			'active'    => 1,
			'state'     => '',  // '' chưa gửi · ok · invalid (chat_id hỏng) · error (lỗi khác).
			'last_time' => 0,
			'last_note' => '',
		);
	}

	public static function save_recipients( $channel, array $rows ) {
		$all             = self::all_recipients();
		$all[ $channel ] = $rows;
		update_option( 'pdl_form_notify_recipients', $all, false );
		// Đồng bộ ra option cũ (chỉ người nhận đang bật) để quay về bản child theme vẫn đúng người.
		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['active'] ) ) {
				$ids[] = $row['id'];
			}
		}
		if ( $ids ) {
			update_option( 'pdl_form_notify_' . $channel . '_chat', implode( ',', $ids ), false );
		} else {
			delete_option( 'pdl_form_notify_' . $channel . '_chat' );
		}
	}

	/** Thêm người nhận; đã có thì cập nhật tên (nếu truyền). Trả key. */
	public static function add_recipient( $channel, $chat_id, $name = '' ) {
		$chat_id = self::clean_chat_id( $chat_id );
		if ( '' === $chat_id || ! self::channel_ok( $channel ) ) {
			return '';
		}
		$rows = self::recipients( $channel );
		$key  = self::key( $chat_id );
		if ( isset( $rows[ $key ] ) ) {
			if ( '' !== trim( (string) $name ) ) {
				$rows[ $key ]['name'] = sanitize_text_field( $name );
			}
			$rows[ $key ]['active'] = 1;
		} else {
			$rows[ $key ] = self::new_recipient( $chat_id, '' !== trim( (string) $name ) ? $name : 'Người nhận ' . ( count( $rows ) + 1 ) );
		}
		self::save_recipients( $channel, $rows );
		return $key;
	}

	public static function update_recipient( $channel, $key, array $changes ) {
		$rows = self::recipients( $channel );
		if ( ! isset( $rows[ $key ] ) ) {
			return false;
		}
		$rows[ $key ] = array_merge( $rows[ $key ], $changes );
		self::save_recipients( $channel, $rows );
		return true;
	}

	public static function remove_recipient( $channel, $key ) {
		$rows = self::recipients( $channel );
		if ( ! isset( $rows[ $key ] ) ) {
			return false;
		}
		unset( $rows[ $key ] );
		self::save_recipients( $channel, $rows );
		return true;
	}

	/** Ghi kết quả lần gửi gần nhất vào người nhận (theo chat_id). */
	public static function mark_recipient( $channel, $chat_id, $state, $note ) {
		$key  = self::key( $chat_id );
		$rows = self::recipients( $channel );
		if ( ! isset( $rows[ $key ] ) ) {
			return;
		}
		$rows[ $key ]['state']     = $state;
		$rows[ $key ]['last_time'] = time();
		$rows[ $key ]['last_note'] = self::clean( $note, 160 );
		$all                       = self::all_recipients();
		$all[ $channel ]           = $rows;
		update_option( 'pdl_form_notify_recipients', $all, false );
	}

	public static function recipient_name( $channel, $chat_id ) {
		$rows = self::recipients( $channel );
		$key  = self::key( $chat_id );
		return isset( $rows[ $key ] ) ? $rows[ $key ]['name'] : self::mask( $chat_id );
	}

	/* ------------------------------------------------------------------ */
	/* Nhật ký                                                             */
	/* ------------------------------------------------------------------ */

	public static function clean( $value, $max = 600 ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}
		$value = wp_strip_all_tags( (string) $value );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		$value = trim( (string) $value );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max - 1 ) . '…';
		}
		return $value;
	}

	/**
	 * Một dòng nhật ký = một lần gửi tới MỘT người nhận.
	 * Khoá cũ (time/channel/ok/note/context) giữ nguyên để bản child theme cũ vẫn đọc được.
	 */
	public static function log( array $row ) {
		$log = get_option( 'pdl_form_notify_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'      => time(),
				'channel'   => self::channels()[ $row['channel'] ]['short'] ?? (string) $row['channel'],
				'ch'        => (string) $row['channel'],
				'ok'        => empty( $row['ok'] ) ? 0 : 1,
				'note'      => self::clean( $row['note'] ?? '', 200 ),
				'context'   => self::clean( $row['context'] ?? '', 80 ),
				'recipient' => self::clean( $row['recipient'] ?? '', 60 ),
				'attempt'   => (int) ( $row['attempt'] ?? 1 ),
				'retry'     => empty( $row['retry'] ) ? 0 : 1, // 1 = đã đưa vào hàng đợi gửi lại.
				'test'      => empty( $row['test'] ) ? 0 : 1,
			)
		);
		update_option( 'pdl_form_notify_log', array_slice( $log, 0, self::LOG_MAX ), false );
	}

	public static function log_rows() {
		$log = get_option( 'pdl_form_notify_log', array() );
		return is_array( $log ) ? $log : array();
	}

	public static function clear_log() {
		update_option( 'pdl_form_notify_log', array(), false );
	}

	/* ------------------------------------------------------------------ */
	/* Hàng đợi gửi lại                                                    */
	/* ------------------------------------------------------------------ */

	public static function queue() {
		$queue = get_option( 'pdl_form_notify_queue', array() );
		return is_array( $queue ) ? $queue : array();
	}

	public static function save_queue( array $queue ) {
		update_option( 'pdl_form_notify_queue', array_slice( array_values( $queue ), 0, self::QUEUE_MAX ), false );
	}
}
