<?php
/**
 * Tương thích với module cũ trong child theme (inc/pdl-form-notify.php).
 *
 * Child theme nạp module cũ trong khối `if ( ! function_exists( 'pdl_form_notify_send_all' ) )`.
 * Plugin nạp trước theme và khai báo hàm này → module cũ tự bỏ qua, không gửi trùng tin, không trùng trang cài đặt.
 * (Riêng lúc bấm "Kích hoạt", theme đã nạp module cũ trước → mọi hàm ở đây đều có guard để không lỗi trùng tên.)
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'pdl_form_notify_send_all' ) ) {
	/** Gửi một đoạn chữ sẵn tới mọi người nhận đang bật (API cũ). */
	function pdl_form_notify_send_all( $text, $context, $force_all = false ) {
		$settings = PDLFN_Store::settings();
		$results  = array();
		foreach ( PDLFN_Store::channels() as $channel => $meta ) {
			if ( ! $force_all && empty( $settings[ $channel . '_enabled' ] ) ) {
				continue;
			}
			if ( ! PDLFN_Store::has_token( $channel ) ) {
				continue;
			}
			$body   = is_array( $text ) ? ( $text[ $channel ] ?? reset( $text ) ) : $text;
			$all_ok = true;
			$notes  = array();
			foreach ( PDLFN_Store::active_recipients( $channel ) as $row ) {
				$result  = PDLFN_Sender::send_one( $channel, $row['id'], (string) $body, (string) $context );
				$all_ok  = $all_ok && $result['ok'];
				$notes[] = $result['recipient'] . ': ' . $result['note'];
			}
			$results[ $channel ] = array( $all_ok, implode( '; ', $notes ) );
		}
		return $results;
	}
}

if ( ! function_exists( 'pdl_form_notify_chat_ids' ) ) {
	/** Danh sách chat_id đang bật của kênh ('zalo_chat' / 'tg_chat'). */
	function pdl_form_notify_chat_ids( $key ) {
		$channel = str_replace( '_chat', '', (string) $key );
		return array_values( wp_list_pluck( PDLFN_Store::active_recipients( $channel ), 'id' ) );
	}
}

if ( ! function_exists( 'pdl_form_notify_mask' ) ) {
	function pdl_form_notify_mask( $value ) {
		return PDLFN_Store::mask( $value );
	}
}
