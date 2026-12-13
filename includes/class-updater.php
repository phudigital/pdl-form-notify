<?php
/**
 * Tự cập nhật từ GitHub Releases (repo công khai PDLFN_REPO).
 *  - Header "Update URI: https://github.com/…" → WordPress gọi filter update_plugins_github.com (WP ≥ 5.8)
 *    thay vì hỏi wordpress.org. Có bản mới → hiện ở Plugin / Bảng tin → Cập nhật như plugin thường, bật được tự cập nhật.
 *  - Gói cài: file đính kèm release tên pdl-form-notify.zip (GitHub Actions dựng khi đẩy tag vX.Y.Z).
 *    Không có file đính kèm → dùng zipball của tag và đổi tên thư mục khi giải nén.
 *  - Đệm kết quả 6 giờ; "Kiểm tra lại" ở Bảng tin → Cập nhật hoặc link "Kiểm tra cập nhật" ở dòng plugin xoá đệm.
 */

defined( 'ABSPATH' ) || exit;

class PDLFN_Updater {

	const CACHE = 'pdlfn_github_release';
	const SLUG  = 'pdl-form-notify';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_pdlfn_check_update', array( __CLASS__, 'force_check' ) );
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_clear' ) );
		add_action(
			'upgrader_process_complete',
			function () {
				delete_site_transient( self::CACHE );
			}
		);
	}

	private static function basename() {
		return plugin_basename( PDLFN_FILE );
	}

	/** Bản phát hành mới nhất: [ version, package, url, notes, published ] hoặc null. */
	public static function release( $force = false ) {
		$cached = $force ? false : get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return empty( $cached['version'] ) ? null : $cached;
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . PDLFN_REPO . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'pdl-form-notify-updater',
				),
			)
		);
		$data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
			set_site_transient( self::CACHE, array( 'version' => '' ), HOUR_IN_SECONDS ); // lỗi → thử lại sau 1 giờ.
			return null;
		}
		$package = '';
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			if ( self::SLUG . '.zip' === ( $asset['name'] ?? '' ) ) {
				$package = (string) $asset['browser_download_url'];
			}
		}
		$release = array(
			'version'   => ltrim( (string) $data['tag_name'], 'vV' ),
			'package'   => $package ? $package : (string) ( $data['zipball_url'] ?? '' ),
			'url'       => (string) ( $data['html_url'] ?? 'https://github.com/' . PDLFN_REPO ),
			'notes'     => (string) ( $data['body'] ?? '' ),
			'published' => (string) ( $data['published_at'] ?? '' ),
		);
		set_site_transient( self::CACHE, $release, 6 * HOUR_IN_SECONDS );
		return $release;
	}

	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$release = self::release();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'id'           => 'github.com/' . PDLFN_REPO,
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'url'          => 'https://github.com/' . PDLFN_REPO,
			'package'      => $release['package'],
			'requires_php' => '7.4',
		);
	}

	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::release();
		$notes   = $release ? $release['notes'] : '';
		return (object) array(
			'name'          => 'PDL Form Notify',
			'slug'          => self::SLUG,
			'version'       => $release ? $release['version'] : PDLFN_VERSION,
			'author'        => '<a href="https://pdl.vn">Phú Digital</a>',
			'homepage'      => 'https://github.com/' . PDLFN_REPO,
			'requires_php'  => '7.4',
			'last_updated'  => $release ? $release['published'] : '',
			'download_link' => $release ? $release['package'] : '',
			'sections'      => array(
				'description' => '<p>Form Bricks gửi thêm thông báo tới Telegram và Zalo Bot: nhiều người nhận, mẫu tin sửa được, tự gửi lại khi lỗi, nhật ký gửi.</p>',
				'changelog'   => $notes ? '<pre style="white-space:pre-wrap">' . esc_html( $notes ) . '</pre>' : '<p>Xem <a href="https://github.com/' . esc_attr( PDLFN_REPO ) . '/releases">GitHub Releases</a>.</p>',
			),
		);
	}

	/** Zipball GitHub giải nén ra thư mục "owner-repo-sha" → đổi về "pdl-form-notify". */
	public static function fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( empty( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$wanted = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) || ! $wp_filesystem ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $wanted, true ) ? $wanted : $source;
	}

	public static function row_meta( $links, $file ) {
		if ( self::basename() === $file && current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pdlfn_check_update' ), 'pdlfn_check_update' ) ) . '">Kiểm tra cập nhật</a>';
		}
		return $links;
	}

	public static function force_check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'Không đủ quyền.' );
		}
		check_admin_referer( 'pdlfn_check_update' );
		delete_site_transient( self::CACHE );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php?plugin_status=all' ) );
		exit;
	}

	public static function maybe_clear() {
		if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			delete_site_transient( self::CACHE );
		}
	}
}
