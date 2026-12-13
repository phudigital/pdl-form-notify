<?php
/**
 * Gọi API bot. Telegram và Zalo Bot Platform cùng kiểu https://<host>/bot<token>/<method>.
 *  - Telegram: https://api.telegram.org/bot<token>/sendMessage (text ≤ 4096)
 *  - Zalo Bot: https://bot-api.zaloplatforms.com/bot<token>/sendMessage (text 1–2000, tính vào hạn mức tháng)
 * Token không bao giờ xuất hiện trong ghi chú trả về (thay bằng ***).
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Api {

	/**
	 * Kết quả: [ ok, note, kind, data ]
	 * kind: ok · retry (mạng/máy chủ bận — gửi lại được) · invalid (chat_id hỏng/bị chặn) · token (token sai) · error.
	 */
	public static function call( $channel, $method, $body = array(), $timeout = 6 ) {
		$token = PDLFN_Store::token( $channel );
		if ( '' === $token ) {
			return array( false, 'Chưa có token', 'token', null );
		}
		$base     = 'tg' === $channel ? 'https://api.telegram.org/bot' : 'https://bot-api.zaloplatforms.com/bot';
		$response = wp_remote_post(
			$base . $token . '/' . $method,
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( (object) $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( false, self::hide( 'Lỗi mạng: ' . $response->get_error_message(), $token ), 'retry', null );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && ! empty( $data['ok'] ) ) {
			return array( true, 'OK', 'ok', $data['result'] ?? null );
		}
		$desc  = is_array( $data ) ? (string) ( $data['description'] ?? '' ) : '';
		$error = is_array( $data ) && isset( $data['error_code'] ) ? (int) $data['error_code'] : $code;
		$kind  = self::classify( $channel, $code, $error, $desc );
		$note  = 'Mã ' . $error . ( $desc ? ': ' . $desc : '' ) . ( $code && $code !== $error ? ' (HTTP ' . $code . ')' : '' );
		return array( false, self::hide( self::explain( $kind, $note ), $token ), $kind, $data );
	}

	public static function send( $channel, $chat_id, $text ) {
		$max = PDLFN_Store::channels()[ $channel ]['max'] ?? 2000;
		return self::call(
			$channel,
			'sendMessage',
			array(
				'chat_id' => (string) $chat_id,
				'text'    => PDLFN_Message::cut( $text, $max ),
			)
		);
	}

	private static function classify( $channel, $http, $error, $desc ) {
		$desc_low = strtolower( $desc );
		if ( 429 === $error || 429 === $http || $http >= 500 || ( $error >= 500 && $error < 600 ) ) {
			return 'retry';
		}
		if ( 401 === $error || 401 === $http || 404 === $http || false !== strpos( $desc_low, 'unauthorized' ) || false !== strpos( $desc_low, 'token' ) ) {
			return 'token';
		}
		// Zalo: 410 "The chat_id is invalid" (chat_id của bot khác / người dùng đã chặn bot).
		// Telegram: 400 "chat not found", 403 "bot was blocked by the user" / "user is deactivated".
		if ( 410 === $error || 403 === $error || false !== strpos( $desc_low, 'chat_id' ) || false !== strpos( $desc_low, 'chat not found' ) || false !== strpos( $desc_low, 'blocked' ) || false !== strpos( $desc_low, 'deactivated' ) ) {
			return 'invalid';
		}
		return 'error';
	}

	private static function explain( $kind, $note ) {
		switch ( $kind ) {
			case 'invalid':
				return 'chat_id không hợp lệ với bot này (chat_id của bot khác, hoặc người nhận đã chặn/xoá bot) — ' . $note;
			case 'token':
				return 'Token sai hoặc đã bị thu hồi — ' . $note;
			case 'retry':
				return 'Máy chủ bận / quá giới hạn — ' . $note;
		}
		return $note;
	}

	private static function hide( $text, $token ) {
		return '' === $token ? $text : str_replace( $token, '***', $text );
	}
}
