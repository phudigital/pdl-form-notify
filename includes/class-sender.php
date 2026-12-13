<?php
/**
 * Gửi tin tới từng người nhận + hàng đợi gửi lại (WP-Cron).
 *
 * Hook cho site mở rộng (vd. bookingreal chia nhóm nhận theo dự án):
 *   apply_filters( 'pdl_form_notify_chat_ids', array $chat_ids, string $channel, array $data )  — đổi danh sách người nhận
 *   apply_filters( 'pdl_form_notify_message', string $text, string $channel, array $data )        — sửa nội dung trước khi gửi
 *   do_action( 'pdl_form_notify_sent', array $results, array $data )                              — sau mỗi lần gửi
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Sender {

	const CRON         = 'pdl_form_notify_retry';
	const MAX_ATTEMPTS = 4; // lần đầu + 3 lần gửi lại.

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'process_queue' ) );
	}

	/** Phút chờ trước lần gửi lại thứ n (n = số lần đã thử). */
	private static function delay( $attempts ) {
		$minutes = array( 1 => 2, 2 => 10, 3 => 30 );
		return ( $minutes[ $attempts ] ?? 60 ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Gửi một tin form.
	 * $opts: force (bool) gửi cả kênh chưa bật · channel (string) chỉ một kênh · key (string) chỉ một người nhận ·
	 *        all (bool) bỏ qua người nhận riêng của form (nút "Gửi thử tất cả") ·
	 *        test (bool) đánh dấu tin thử · context (string) tên form trong nhật ký.
	 * Trả danh sách kết quả từng người nhận.
	 */
	public static function dispatch( array $data, array $opts = array() ) {
		$settings = PDLFN_Store::settings();
		$context  = (string) ( $opts['context'] ?? ( $data['form_name'] ?? 'Form' ) . ( ! empty( $data['form_id'] ) ? ' (#' . $data['form_id'] . ')' : '' ) );
		$results  = array();
		foreach ( PDLFN_Store::channels() as $channel => $meta ) {
			if ( ! empty( $opts['channel'] ) && $opts['channel'] !== $channel ) {
				continue;
			}
			if ( empty( $opts['force'] ) && empty( $settings[ $channel . '_enabled' ] ) ) {
				continue;
			}
			if ( ! PDLFN_Store::has_token( $channel ) ) {
				$results[] = array( 'channel' => $channel, 'recipient' => '—', 'ok' => false, 'note' => 'Chưa có token', 'kind' => 'token' );
				continue;
			}
			if ( ! empty( $opts['key'] ) ) {
				$rows     = PDLFN_Store::recipients( $channel );
				$chat_ids = isset( $rows[ $opts['key'] ] ) ? array( $rows[ $opts['key'] ]['id'] ) : array();
			} else {
				$form_id = (string) ( $data['form_id'] ?? '' );
				if ( empty( $opts['all'] ) && PDLFN_Store::route_skips( $channel, $form_id ) ) {
					continue; // form này không gửi kênh này.
				}
				$rows     = empty( $opts['all'] ) ? PDLFN_Store::recipients_for( $channel, $form_id ) : PDLFN_Store::active_recipients( $channel );
				$chat_ids = array_values( wp_list_pluck( $rows, 'id' ) );
				$chat_ids = (array) apply_filters( 'pdl_form_notify_chat_ids', $chat_ids, $channel, $data );
			}
			$chat_ids = array_values( array_unique( array_filter( array_map( array( 'PDLFN_Store', 'clean_chat_id' ), $chat_ids ) ) ) );
			if ( ! $chat_ids ) {
				$why       = ( empty( $opts['key'] ) && empty( $opts['all'] ) && null !== PDLFN_Store::route( $data['form_id'] ?? '' ) ) ? 'Người nhận chọn riêng cho form này đang tắt hoặc đã xoá' : 'Chưa có người nhận đang bật';
				$results[] = array( 'channel' => $channel, 'recipient' => '—', 'ok' => false, 'note' => $why, 'kind' => 'error' );
				PDLFN_Store::log( array( 'channel' => $channel, 'ok' => 0, 'note' => $why, 'context' => $context, 'test' => ! empty( $opts['test'] ) ) );
				continue;
			}
			$text = (string) apply_filters( 'pdl_form_notify_message', PDLFN_Message::build( $data ), $channel, $data );
			foreach ( $chat_ids as $chat_id ) {
				$results[] = self::send_one( $channel, $chat_id, $text, $context, 1, ! empty( $opts['test'] ), ! empty( $settings['retry'] ) && empty( $opts['test'] ) );
			}
		}
		do_action( 'pdl_form_notify_sent', $results, $data );
		return $results;
	}

	/** Gửi tới một người nhận, ghi nhật ký + trạng thái người nhận, đưa vào hàng đợi nếu lỗi tạm thời. */
	public static function send_one( $channel, $chat_id, $text, $context, $attempt = 1, $test = false, $allow_retry = true ) {
		list( $ok, $note, $kind ) = PDLFN_Api::send( $channel, $chat_id, $text );
		$name  = PDLFN_Store::recipient_name( $channel, $chat_id );
		$queue = ! $ok && 'retry' === $kind && $allow_retry && $attempt < self::MAX_ATTEMPTS;
		if ( $queue ) {
			self::enqueue( $channel, $chat_id, $text, $context, $attempt );
			$note .= ' → sẽ gửi lại sau ' . (int) ( self::delay( $attempt ) / MINUTE_IN_SECONDS ) . ' phút';
		}
		PDLFN_Store::mark_recipient( $channel, $chat_id, $ok ? 'ok' : ( 'invalid' === $kind ? 'invalid' : 'error' ), $note );
		PDLFN_Store::log(
			array(
				'channel'   => $channel,
				'ok'        => $ok,
				'note'      => $note,
				'context'   => $context,
				'recipient' => $name,
				'attempt'   => $attempt,
				'retry'     => $queue,
				'test'      => $test,
			)
		);
		return array(
			'channel'   => $channel,
			'recipient' => $name,
			'masked'    => PDLFN_Store::mask( $chat_id ),
			'ok'        => $ok,
			'note'      => $note,
			'kind'      => $kind,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Hàng đợi                                                            */
	/* ------------------------------------------------------------------ */

	private static function enqueue( $channel, $chat_id, $text, $context, $attempts ) {
		$queue   = PDLFN_Store::queue();
		$queue[] = array(
			'id'       => wp_generate_password( 10, false ),
			'channel'  => $channel,
			'chat'     => (string) $chat_id,
			'text'     => (string) $text,
			'context'  => (string) $context,
			'attempts' => (int) $attempts,
			'next'     => time() + self::delay( $attempts ),
			'created'  => time(),
		);
		PDLFN_Store::save_queue( $queue );
		self::schedule();
	}

	public static function schedule() {
		$queue = PDLFN_Store::queue();
		if ( ! $queue ) {
			wp_clear_scheduled_hook( self::CRON );
			return;
		}
		$next = min( array_column( $queue, 'next' ) );
		$at   = wp_next_scheduled( self::CRON );
		if ( $at && $at <= $next ) {
			return;
		}
		wp_clear_scheduled_hook( self::CRON );
		wp_schedule_single_event( max( time() + 30, (int) $next ), self::CRON );
	}

	/** Chạy hàng đợi. $now = true: gửi lại ngay mọi mục (nút "Gửi lại ngay"). */
	public static function process_queue( $now = false ) {
		$queue = PDLFN_Store::queue();
		if ( ! $queue ) {
			return array();
		}
		// Lấy ra trước khi gửi để hai tiến trình cron chạy trùng không gửi 2 lần.
		$due  = array();
		$keep = array();
		foreach ( $queue as $item ) {
			if ( true === $now || (int) $item['next'] <= time() ) {
				$due[] = $item;
			} else {
				$keep[] = $item;
			}
		}
		PDLFN_Store::save_queue( $keep );
		$results = array();
		foreach ( $due as $item ) {
			$results[] = self::send_one( $item['channel'], $item['chat'], $item['text'], $item['context'], (int) $item['attempts'] + 1, false, true );
		}
		self::schedule();
		return $results;
	}

	public static function clear_queue() {
		PDLFN_Store::save_queue( array() );
		wp_clear_scheduled_hook( self::CRON );
	}
}
