<?php
/**
 * Gắn vào form Bricks: action "Custom" → do_action( 'bricks/form/custom_action', $form ).
 * Form cần action "custom" đặt SAU "email" / "save-submission" → email chạy trước; email lỗi thì Bricks dừng, không gửi.
 * Gửi ở shutdown (sau khi Bricks trả JSON cho khách, có fastcgi_finish_request) → Telegram/Zalo chậm không làm khách chờ.
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Bricks {

	const FORMS_CACHE = 'pdl_form_notify_forms_v2';

	public static function init() {
		add_action( 'bricks/form/custom_action', array( __CLASS__, 'on_submit' ) );
	}

	public static function applies( $form_id ) {
		$settings = PDLFN_Store::settings();
		if ( empty( $settings['tg_enabled'] ) && empty( $settings['zalo_enabled'] ) ) {
			return false;
		}
		if ( 'list' === $settings['scope'] ) {
			return in_array( (string) $form_id, array_map( 'strval', (array) $settings['forms'] ), true );
		}
		return true;
	}

	public static function on_submit( $form ) {
		try {
			if ( ! is_object( $form ) || ! method_exists( $form, 'get_fields' ) || ! self::applies( $form->get_id() ) ) {
				return;
			}
			$data = PDLFN_Message::data_from_bricks( $form );
			$data = (array) apply_filters( 'pdl_form_notify_data', $data, $form );
			register_shutdown_function(
				function () use ( $data ) {
					try {
						if ( function_exists( 'fastcgi_finish_request' ) ) {
							fastcgi_finish_request();
						}
						PDLFN_Sender::dispatch( $data );
					} catch ( \Throwable $e ) {
						PDLFN_Store::log( array( 'channel' => 'php', 'ok' => 0, 'note' => $e->getMessage(), 'context' => $data['form_name'] ?? 'Form' ) );
					}
				}
			);
		} catch ( \Throwable $e ) {
			// Không bao giờ làm form báo lỗi với khách.
			PDLFN_Store::log( array( 'channel' => 'php', 'ok' => 0, 'note' => $e->getMessage(), 'context' => 'build' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Dò form trên site                                                   */
	/* ------------------------------------------------------------------ */

	/** [ form_id => { where, title, label, name, custom, actions, post, edit } ] — đệm 1 giờ. */
	public static function detect_forms( $refresh = false ) {
		$cached = $refresh ? false : get_transient( self::FORMS_CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$forms = array();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_bricks_page_content_2','_bricks_page_header_2','_bricks_page_footer_2') AND meta_value LIKE '%s:4:\"form\"%'"
		);
		foreach ( (array) $rows as $row ) {
			$post = get_post( $row->post_id );
			if ( ! $post || 'revision' === $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			$elements = maybe_unserialize( $row->meta_value );
			foreach ( self::forms_in( $elements ) as $id => $form ) {
				$type         = get_post_type_object( $post->post_type );
				$forms[ $id ] = array_merge(
					$form,
					array(
						'where' => ( $type ? $type->labels->singular_name : $post->post_type ) . ': ' . $post->post_title . ( 'publish' !== $post->post_status ? ' (' . $post->post_status . ')' : '' ),
						'post'  => (int) $row->post_id,
						'edit'  => add_query_arg( 'bricks', 'run', get_permalink( $row->post_id ) ),
					)
				);
			}
		}
		// Component Bricks (form nằm trong component dùng ở nhiều trang, vd. popup báo giá).
		$components = get_option( 'bricks_components', array() );
		foreach ( (array) $components as $component ) {
			if ( ! is_array( $component ) ) {
				continue;
			}
			foreach ( self::forms_in( $component['elements'] ?? array() ) as $id => $form ) {
				$forms[ $id ] = array_merge(
					$form,
					array(
						'where' => 'Component: ' . ( $component['label'] ?? ( $component['id'] ?? '' ) ) . ' (dùng ở nhiều trang)',
						'post'  => 0,
						'edit'  => '',
					)
				);
			}
		}
		set_transient( self::FORMS_CACHE, $forms, HOUR_IN_SECONDS );
		return $forms;
	}

	private static function forms_in( $elements ) {
		$found = array();
		if ( ! is_array( $elements ) ) {
			return $found;
		}
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) || 'form' !== ( $element['name'] ?? '' ) || empty( $element['id'] ) ) {
				continue;
			}
			$settings                        = (array) ( $element['settings'] ?? array() );
			$actions                         = array_values( (array) ( $settings['actions'] ?? array() ) );
			$found[ (string) $element['id'] ] = array(
				'label'   => (string) ( $element['label'] ?? '' ),
				'name'    => (string) ( $settings['submissionFormName'] ?? '' ),
				'custom'  => in_array( 'custom', $actions, true ),
				'actions' => implode( ', ', $actions ),
			);
		}
		return $found;
	}
}
