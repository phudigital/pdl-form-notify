<?php
/**
 * Plugin Name:       PDL Form Notify
 * Plugin URI:        https://github.com/phudigital/pdl-form-notify
 * Description:       Form Bricks gửi thêm thông báo tới Telegram và Zalo Bot: nhiều người nhận, mẫu tin sửa được, tự gửi lại khi lỗi, nhật ký. Tự cập nhật từ GitHub.
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Phú Digital
 * Author URI:        https://pdl.vn
 * License:           GPL-2.0-or-later
 * Text Domain:       pdl-form-notify
 * Update URI:        https://github.com/phudigital/pdl-form-notify
 *
 * Thay cho module child theme `inc/pdl-form-notify.php` (pdl.vn T148, 360vr T118, bookingreal T026).
 * Dùng lại đúng các option cũ (token, chat_id, cài đặt, nhật ký) → cài là chạy, không phải dán lại token.
 */

defined( 'ABSPATH' ) || exit;

define( 'PDLFN_VERSION', '2.0.0' );
define( 'PDLFN_FILE', __FILE__ );
define( 'PDLFN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PDLFN_URL', plugin_dir_url( __FILE__ ) );
define( 'PDLFN_REPO', 'phudigital/pdl-form-notify' );

require_once PDLFN_DIR . 'includes/class-store.php';
require_once PDLFN_DIR . 'includes/class-api.php';
require_once PDLFN_DIR . 'includes/class-message.php';
require_once PDLFN_DIR . 'includes/class-sender.php';
require_once PDLFN_DIR . 'includes/class-bricks.php';
require_once PDLFN_DIR . 'includes/class-admin.php';
require_once PDLFN_DIR . 'includes/class-updater.php';
require_once PDLFN_DIR . 'includes/compat.php';

PDLFN_Sender::init();
PDLFN_Bricks::init();
PDLFN_Updater::init();
if ( is_admin() ) {
	PDLFN_Admin::init();
}

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( PDLFN_Sender::CRON );
	}
);
