<?php
/**
 * Import Logger Class for Annuaire de liens
 *
 * Logs import operations for audit trail and debugging.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_Import_Logger
 *
 * Handles logging and audit trail of import operations.
 */
class AL_Import_Logger {

	/**
	 * Current import ID
	 *
	 * @var string
	 */
	private $import_id;

	/**
	 * Log file path
	 *
	 * @var string
	 */
	private $log_file;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->import_id = $this->generate_import_id();
		$this->setup_log_file();
	}

	/**
	 * Generate unique import ID
	 *
	 * @return string Unique import ID.
	 */
	private function generate_import_id() {
		return 'al_import_' . date('YmdHis') . '_' . wp_generate_password(8, false);
	}

	/**
	 * Setup log file in uploads directory
	 *
	 * @return void
	 */
	private function setup_log_file() {
			$upload_dir = wp_upload_dir();
			$log_dir = $upload_dir['basedir'] . '/annuaire-liens-logs';

		// Create log directory if doesn't exist
			if (!is_dir($log_dir)) {
				wp_mkdir_p($log_dir);
			}

			if ( is_dir( $log_dir ) ) {
				if ( ! file_exists( $log_dir . '/index.php' ) ) {
					file_put_contents( $log_dir . '/index.php', "<?php\n// Silence is golden.\n" );
				}
				if ( ! file_exists( $log_dir . '/.htaccess' ) ) {
					file_put_contents( $log_dir . '/.htaccess', "Require all denied\nDeny from all\n" );
				}
			}

		$this->log_file = $log_dir . '/' . $this->import_id . '.log';
	}

	/**
	 * Log import start
	 *
	 * @param string $filename Original filename.
	 * @param int    $file_size File size in bytes.
	 * @return void
	 */
	public function log_import_start($filename, $file_size) {
		$user = wp_get_current_user();
			$ip = $this->get_client_ip();

		$message = sprintf(
			"[%s] IMPORT START\nUser: %s (ID: %d)\nIP: %s\nFile: %s\nSize: %d bytes\n",
			current_time('mysql'),
			$user->user_login,
			$user->ID,
				$ip ? wp_privacy_anonymize_ip( $ip ) : '',
			sanitize_file_name($filename),
			intval($file_size)
		);

		$this->write_log($message);
	}

	/**
	 * Log import completion
	 *
	 * @param int $imported Number of imported rows.
	 * @param int $deleted Number of deleted duplicates.
	 * @param int $failed Number of failed rows.
	 * @return void
	 */
	public function log_import_complete($imported, $deleted, $failed) {
		$message = sprintf(
			"[%s] IMPORT COMPLETE\nImported: %d\nDeleted (duplicates): %d\nFailed: %d\n",
			current_time('mysql'),
			intval($imported),
			intval($deleted),
			intval($failed)
		);

		$this->write_log($message);

		// Also store in transient for quick access
		$log_data = array(
			'import_id'   => $this->import_id,
			'user_id'     => get_current_user_id(),
			'timestamp'   => time(),
			'imported'    => intval($imported),
			'deleted'     => intval($deleted),
			'failed'      => intval($failed),
				'ip_address'  => wp_privacy_anonymize_ip( $this->get_client_ip() ),
		);

		set_transient('al_import_log_' . $this->import_id, $log_data, DAY_IN_SECONDS * 30);
	}

	/**
	 * Log row error
	 *
	 * @param int    $row_number Row number.
	 * @param string $error_message Error description.
	 * @param string $row_data Optional. Row data for debugging.
	 * @return void
	 */
	public function log_row_error($row_number, $error_message, $row_data = '') {
		$message = sprintf(
			"[%s] ROW ERROR\nRow: %d\nError: %s\n%s\n",
			current_time('mysql'),
			intval($row_number),
			sanitize_text_field($error_message),
			!empty($row_data) ? 'Data: ' . esc_html($row_data) : ''
		);

		$this->write_log($message);
	}

	/**
	 * Log import error
	 *
	 * @param string $error_message Error description.
	 * @return void
	 */
	public function log_error($error_message) {
		$message = sprintf(
			"[%s] ERROR\n%s\n",
			current_time('mysql'),
			sanitize_text_field($error_message)
		);

		$this->write_log($message);
	}

	/**
	 * Write message to log file
	 *
	 * @param string $message Message to log.
	 * @return bool True on success, false on failure.
	 */
	private function write_log($message) {
		if (!$this->log_file) {
			return false;
		}

		$handle = @fopen($this->log_file, 'a');
		if (!$handle) {
			return false;
		}

		$result = fwrite($handle, $message . "\n");
		fclose($handle);

		return $result !== false;
	}

	/**
	 * Get client IP address
	 *
	 * @return string Client IP address.
	 */
		private function get_client_ip() {
			if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
				$ip = sanitize_text_field($_SERVER['HTTP_CLIENT_IP']);
			} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
				$ip = sanitize_text_field($_SERVER['HTTP_X_FORWARDED_FOR']);
			if (strpos($ip, ',') !== false) {
				$ip = explode(',', $ip)[0];
			}
		} else {
				$ip = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
			}

			return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		}

	/**
	 * Get import ID
	 *
	 * @return string Import ID.
	 */
	public function get_import_id() {
		return $this->import_id;
	}

	/**
	 * Get recent import logs
	 *
	 * @param int $limit Number of logs to retrieve. Default 50.
	 * @return array Array of import log data.
	 */
	public static function get_recent_logs($limit = 50) {
		global $wpdb;

		$logs = array();
		$limit = intval($limit);

		// Get all transient-based logs (last 30 days)
		$log_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_name DESC LIMIT %d",
				'_transient_al_import_log_%',
				$limit
			)
		);

		foreach ($log_keys as $key) {
			$transient_key = str_replace('_transient_', '', $key);
			$data = get_transient($transient_key);

			if ($data) {
				$logs[] = $data;
			}
		}

		return array_slice($logs, 0, $limit);
	}

	/**
	 * Get import log by ID
	 *
	 * @param string $import_id Import ID.
	 * @return array|null Log data or null if not found.
	 */
	public static function get_log($import_id) {
		return get_transient('al_import_log_' . sanitize_key($import_id));
	}

	/**
	 * Delete old logs (older than 30 days)
	 *
	 * @return int Number of logs deleted.
	 */
	public static function cleanup_old_logs() {
		global $wpdb;

		// Get the 100 most recent log keys to keep
		$keep_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_name DESC LIMIT 100",
				'_transient_al_import_log_%'
			)
		);

		if ( empty( $keep_keys ) ) {
			// Delete all import log transients
			$result = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM $wpdb->options WHERE option_name LIKE %s",
					'_transient_al_import_log_%'
				)
			);
		} else {
			$placeholders = implode( ',', array_fill( 0, count( $keep_keys ), '%s' ) );
			$query_args   = $keep_keys;
			array_unshift( $query_args, '_transient_al_import_log_%' );

			$result = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM $wpdb->options WHERE option_name LIKE %s AND option_name NOT IN ($placeholders)",
					$query_args
				)
			);
		}

		return intval( $result );
	}
}
