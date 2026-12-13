<?php
/**
 * Dựng nội dung tin từ dữ liệu form + mẫu tin.
 *
 * Biến dùng trong mẫu:
 *   {tieu_de}     🔔 KHÁCH CẦN TƯ VẤN (form có ô điện thoại) / 🔔 FORM MỚI: <tên form>
 *   {cac_truong}  khối mẫu A: 👤 tên · 📞 điện thoại · ✉️ email · 🎯 lựa chọn · 💬 lời nhắn · • ô khác
 *   {ten} {sdt} {email} {lua_chon} {loi_nhan} {truong_khac}
 *   {form} {trang} {trang_day_du} {site} {utm} {gio} {thu} {ngay} {nam}
 *   {truong:<tên ô hoặc nhãn>}  giá trị một ô bất kỳ (kể cả ô ẩn)
 * Dòng có biến mà mọi biến đều rỗng → bỏ cả dòng (vd. không có trang thì không in "🌐 ").
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Message {

	const SKIP_TYPES = array( 'html', 'file', 'password', 'rememberme', 'captcha', 'turnstile', 'hcaptcha', 'recaptcha' );

	/** Dữ liệu chuẩn hoá từ form Bricks. */
	public static function data_from_bricks( $form ) {
		$settings = (array) $form->get_settings();
		$values   = (array) $form->get_fields();
		$fields   = array();
		foreach ( (array) ( $settings['fields'] ?? array() ) as $field ) {
			$type = (string) ( $field['type'] ?? '' );
			if ( isset( $field['isHoneypot'] ) || in_array( $type, self::SKIP_TYPES, true ) ) {
				continue;
			}
			$name = ! empty( $field['name'] ) ? (string) $field['name'] : 'form-field-' . ( $field['id'] ?? '' );
			if ( ! isset( $values[ $name ] ) ) {
				continue;
			}
			$fields[] = array(
				'type'  => $type,
				'name'  => $name,
				'label' => trim( preg_replace( '/\s*\*+\s*$/', '', (string) ( $field['label'] ?? '' ) ) ),
				'value' => PDLFN_Store::clean( $values[ $name ] ),
			);
		}
		$referrer = isset( $_POST['referrer'] ) ? esc_url_raw( wp_unslash( $_POST['referrer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$name     = ! empty( $settings['submissionFormName'] ) ? (string) $settings['submissionFormName'] : '';
		if ( '' === $name ) {
			$post_id = (int) $form->get_post_id();
			$name    = $post_id ? get_the_title( $post_id ) : '';
		}
		return array(
			'form_name' => PDLFN_Store::clean( $name ? $name : 'Form', 80 ),
			'form_id'   => (string) $form->get_id(),
			'page'      => $referrer,
			'fields'    => $fields,
			'time'      => time(),
		);
	}

	/** Dữ liệu mẫu cho xem trước / gửi thử. */
	public static function sample_data() {
		return array(
			'form_name' => 'Báo giá & liên hệ',
			'form_id'   => 'mau',
			'page'      => home_url( '/lien-he/?utm_source=google&utm_campaign=mau' ),
			'time'      => time(),
			'test'      => true,
			'fields'    => array(
				array( 'type' => 'text', 'name' => 'ho_ten', 'label' => 'Họ và tên', 'value' => 'Khách mẫu (tin thử)' ),
				array( 'type' => 'tel', 'name' => 'dien_thoai', 'label' => 'Số điện thoại', 'value' => '0909 123 456' ),
				array( 'type' => 'email', 'name' => 'email', 'label' => 'Email', 'value' => 'khach@vidu.vn' ),
				array( 'type' => 'select', 'name' => 'nhu_cau', 'label' => 'Nhu cầu', 'value' => 'Báo giá' ),
				array( 'type' => 'textarea', 'name' => 'loi_nhan', 'label' => 'Lời nhắn', 'value' => 'Đây là tin thử — tin thật sẽ có thông tin khách điền.' ),
				array( 'type' => 'text', 'name' => 'don_vi', 'label' => 'Đơn vị', 'value' => 'Công ty mẫu' ),
			),
		);
	}

	/** Biến → giá trị. */
	public static function vars( array $data ) {
		$vars    = array_fill_keys( array( 'ten', 'sdt', 'email', 'lua_chon', 'loi_nhan' ), '' );
		$lines   = array();
		$others  = array();
		$by_key  = array();
		$utm     = array();
		foreach ( $data['fields'] as $field ) {
			$value = (string) $field['value'];
			$label = (string) $field['label'];
			$low   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label );
			if ( '' === $value ) {
				continue;
			}
			$by_key[ strtolower( $field['name'] ) ] = $value;
			if ( '' !== $label ) {
				$by_key[ $low ] = $value;
			}
			if ( 0 === strpos( strtolower( $field['name'] ), 'utm_' ) ) {
				$utm[ strtolower( $field['name'] ) ] = $value;
				continue;
			}
			if ( 'hidden' === $field['type'] ) {
				continue; // ô ẩn chỉ dùng qua {truong:...}.
			}
			if ( 'tel' === $field['type'] ) {
				$phone          = preg_replace( '/(?!^\+)[^0-9]/', '', $value ); // viết liền để Zalo bấm gọi.
				$vars['sdt']    = self::join( $vars['sdt'], $phone );
				$lines[]        = array( 1, '📞 ' . $phone );
			} elseif ( 'email' === $field['type'] ) {
				$vars['email']  = self::join( $vars['email'], $value );
				$lines[]        = array( 2, '✉️ ' . $value );
			} elseif ( in_array( $field['type'], array( 'radio', 'select', 'checkbox' ), true ) ) {
				$vars['lua_chon'] = self::join( $vars['lua_chon'], $value );
				$lines[]          = array( 3, '🎯 ' . $value );
			} elseif ( 'textarea' === $field['type'] ) {
				$vars['loi_nhan'] = self::join( $vars['loi_nhan'], $value, "\n" );
				$lines[]          = array( 4, '💬 ' . $value );
			} elseif ( 'text' === $field['type'] && '' === $vars['ten'] && ( false !== strpos( $low, 'tên' ) || preg_match( '/\bname\b/', $low ) ) ) {
				$vars['ten'] = $value;
				$lines[]     = array( 0, '👤 ' . $value );
			} else {
				$line     = '• ' . PDLFN_Store::clean( '' !== $label ? $label : $field['type'], 60 ) . ': ' . $value;
				$others[] = $line;
				$lines[]  = array( 5, $line );
			}
		}
		// Sắp xếp ổn định theo nhóm 👤 📞 ✉️ 🎯 💬 rồi ô khác.
		$order = array();
		foreach ( $lines as $index => $line ) {
			$order[] = array( $line[0], $index, $line[1] );
		}
		sort( $order );

		// UTM: từ ô ẩn utm_* hoặc query của trang gửi form.
		if ( ! $utm && ! empty( $data['page'] ) ) {
			$query = wp_parse_url( $data['page'], PHP_URL_QUERY );
			if ( $query ) {
				parse_str( $query, $params );
				foreach ( (array) $params as $key => $value ) {
					if ( 0 === strpos( strtolower( (string) $key ), 'utm_' ) && is_scalar( $value ) && '' !== $value ) {
						$utm[ strtolower( (string) $key ) ] = PDLFN_Store::clean( $value, 60 );
					}
				}
			}
		}
		$utm_text = array();
		foreach ( $utm as $key => $value ) {
			$utm_text[] = substr( $key, 4 ) . '=' . $value;
		}

		$timezone = new DateTimeZone( 'Asia/Ho_Chi_Minh' );
		$time     = (int) ( $data['time'] ?? time() );
		$weekday  = (int) wp_date( 'N', $time, $timezone );
		$page     = (string) ( $data['page'] ?? '' );
		$page_low = $page ? untrailingslashit( preg_replace( '#^https?://(www\.)?#i', '', strtok( $page, '?#' ) ) ) : '';
		$test     = ! empty( $data['test'] ) ? ' (tin thử)' : '';

		$vars['tieu_de']      = ( '' !== $vars['sdt'] ? '🔔 KHÁCH CẦN TƯ VẤN' : '🔔 FORM MỚI: ' . $data['form_name'] ) . $test;
		$vars['cac_truong']   = $order ? implode( "\n", array_column( $order, 2 ) ) : '(không có ô văn bản)';
		$vars['truong_khac']  = implode( "\n", $others );
		$vars['form']         = (string) $data['form_name'];
		$vars['trang']        = $page_low;
		$vars['trang_day_du'] = $page;
		$vars['site']         = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$vars['utm']          = implode( ' · ', $utm_text );
		$vars['gio']          = wp_date( 'H:i', $time, $timezone );
		$vars['thu']          = 7 === $weekday ? 'CN' : 'T' . ( $weekday + 1 );
		$vars['ngay']         = wp_date( 'd/m', $time, $timezone );
		$vars['nam']          = wp_date( 'Y', $time, $timezone );
		$vars['_fields']      = $by_key;
		return $vars;
	}

	public static function render( $template, array $data ) {
		$vars   = self::vars( $data );
		$fields = $vars['_fields'];
		unset( $vars['_fields'] );
		$out = array();
		foreach ( preg_split( "/\r\n|\n|\r/", (string) $template ) as $line ) {
			$found  = 0;
			$filled = 0;
			$line   = preg_replace_callback(
				'/\{(truong:[^}]+|[a-z_]+)\}/u',
				function ( $match ) use ( $vars, $fields, &$found, &$filled ) {
					$key = $match[1];
					if ( 0 === strpos( $key, 'truong:' ) ) {
						$name  = trim( substr( $key, 7 ) );
						$name  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
						$value = $fields[ $name ] ?? '';
					} elseif ( array_key_exists( $key, $vars ) ) {
						$value = (string) $vars[ $key ];
					} else {
						return $match[0]; // không phải biến → giữ nguyên chữ.
					}
					++$found;
					if ( '' !== $value ) {
						++$filled;
					}
					return $value;
				},
				$line
			);
			if ( $found && ! $filled ) {
				continue;
			}
			$out[] = rtrim( $line );
		}
		$text = trim( preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $out ) ) );
		return '' === $text ? $vars['tieu_de'] : $text;
	}

	public static function build( array $data ) {
		return self::render( PDLFN_Store::template(), $data );
	}

	public static function cut( $text, $max ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max ) {
			return mb_substr( $text, 0, $max - 12 ) . "\n…(đã cắt)";
		}
		return $text;
	}

	/** Danh sách biến cho trang cài đặt. */
	public static function var_help() {
		return array(
			'{tieu_de}'     => 'Tiêu đề tự động: 🔔 KHÁCH CẦN TƯ VẤN / 🔔 FORM MỚI: tên form',
			'{cac_truong}'  => 'Mọi ô khách điền theo mẫu A (👤 📞 ✉️ 🎯 💬 •)',
			'{ten}'         => 'Họ tên',
			'{sdt}'         => 'Số điện thoại (viết liền, bấm gọi được)',
			'{email}'       => 'Email',
			'{lua_chon}'    => 'Ô chọn (nhu cầu, dịch vụ…)',
			'{loi_nhan}'    => 'Ô nhiều dòng (lời nhắn)',
			'{truong_khac}' => 'Các ô còn lại dạng • Nhãn: giá trị',
			'{form}'        => 'Tên form',
			'{trang}'       => 'Trang khách gửi form (gọn)',
			'{trang_day_du}' => 'Link đầy đủ trang gửi form',
			'{utm}'         => 'Nguồn quảng cáo utm_* (nếu có)',
			'{site}'        => 'Tên miền site',
			'{gio}'         => 'Giờ gửi (14:32)',
			'{thu}'         => 'Thứ (T2…CN)',
			'{ngay}'        => 'Ngày (27/11)',
			'{truong:ten_o}' => 'Giá trị một ô bất kỳ theo tên ô hoặc nhãn (kể cả ô ẩn)',
		);
	}

	private static function join( $current, $value, $glue = ', ' ) {
		return '' === $current ? $value : $current . $glue . $value;
	}
}
