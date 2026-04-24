<?php
/**
 * Rate Limiter Class for Annuaire de liens
 *
 * Prevents abuse by limiting import frequency.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_Rate_Limiter
 *
 * Handles rate limiting for import operations.
 */
class AL_Rate_Limiter {

	/**
	 * Maximum number of imports allowed per hour
	 *
	 * @var int
	 */
	private $max_imports_per_hour = 5;

	/**
	 * Time window in seconds
	 *
	 * @var int
	 */
	private $time_window = 3600; // 1 hour

	/**
	 * Constructor
	 *
	 * @param int $max_imports Optional. Max imports per hour. Default 5.
	 */
	public function __construct( $max_imports = 5 ) {
		$this->max_imports_per_hour = intval( $max_imports );
	}

	/**
	 * Check if user can perform import
	 *
	 * @param int $user_id Optional. User ID. Defaults to current user.
	 * @return true|WP_Error True if allowed, WP_Error if rate limited.
	 */
	public function can_import( $user_id = null ) {
		if ( !$user_id ) {
			$user_id = get_current_user_id();
		}

		if ( !$user_id ) {
			return new WP_Error( 'not_logged_in', __( 'Vous devez être connecté.', 'annuaire-liens' ) );
		}

		// Get transient storing import attempts
		$attempts = get_transient( $this->get_transient_key( $user_id ) );

		if ( !$attempts ) {
			$attempts = array();
		}

		// Remove attempts older than time window
		$attempts = $this->filter_old_attempts( $attempts );

		if ( count( $attempts ) >= $this->max_imports_per_hour ) {
			return new WP_Error(
				'rate_limit_exceeded',
				sprintf(
					__( 'Trop d\'imports. Limite: %d par heure. Attendez et réessayez.', 'annuaire-liens' ),
					$this->max_imports_per_hour
				)
			);
		}

		return true;
	}

	/**
	 * Record an import attempt
	 *
	 * @param int    $user_id Optional. User ID. Defaults to current user.
	 * @param string $ip_address Optional. Client IP address.
	 * @return void
	 */
	public function record_attempt( $user_id = null, $ip_address = '' ) {
		if ( !$user_id ) {
			$user_id = get_current_user_id();
		}

		if ( !$user_id ) {
			return;
		}

		// Get current attempts
		$attempts = get_transient( $this->get_transient_key( $user_id ) );

		if ( !$attempts ) {
			$attempts = array();
		}

		// Remove old attempts
		$attempts = $this->filter_old_attempts( $attempts );

		// Add new attempt
		$attempts[] = array(
			'timestamp'  => time(),
			'ip_address' => $ip_address ?: $this->get_client_ip(),
		);

		// Store attempts for 1 hour
		set_transient( $this->get_transient_key( $user_id ), $attempts, $this->time_window );
	}

	/**
	 * Get remaining imports for user
	 *
	 * @param int $user_id Optional. User ID. Defaults to current user.
	 * @return int Number of remaining imports allowed.
	 */
	public function get_remaining_imports( $user_id = null ) {
		if ( !$user_id ) {
			$user_id = get_current_user_id();
		}

		if ( !$user_id ) {
			return 0;
		}

		$attempts = get_transient( $this->get_transient_key( $user_id ) );

		if ( !$attempts ) {
			return $this->max_imports_per_hour;
		}

		$attempts = $this->filter_old_attempts( $attempts );

		return max( 0, $this->max_imports_per_hour - count( $attempts ) );
	}

	/**
	 * Filter out attempts older than time window
	 *
	 * @param array $attempts Array of attempt records.
	 * @return array Filtered attempts.
	 */
	private function filter_old_attempts( $attempts ) {
		$current_time = time();
		$cutoff_time = $current_time - $this->time_window;

		return array_filter(
			$attempts,
			function( $attempt ) use ( $cutoff_time ) {
				return $attempt['timestamp'] >= $cutoff_time;
			}
		);
	}

	/**
	 * Get transient key for user
	 *
	 * @param int $user_id User ID.
	 * @return string Transient key.
	 */
	private function get_transient_key( $user_id ) {
		return 'al_import_attempts_' . intval( $user_id );
	}

	/**
	 * Get client IP address
	 *
	 * @return string Client IP address.
	 */
	private function get_client_ip() {
		// Check for IP from shared internet
		if ( !empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
			$ip = sanitize_text_field( $_SERVER['HTTP_CLIENT_IP'] );
		}
		// Check for IP passed from proxy
		elseif ( !empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip = sanitize_text_field( $_SERVER['HTTP_X_FORWARDED_FOR'] );
			// Sometimes there are multiple IPs, take the first
			if ( strpos( $ip, ',' ) !== false ) {
				$ip = explode( ',', $ip )[0];
			}
		}
		// Check for remote address
		else {
			$ip = sanitize_text_field( $_SERVER['REMOTE_ADDR'] ?? '' );
		}

		return $ip;
	}

	/**
	 * Reset rate limit for user (admin only)
	 *
	 * @param int $user_id User ID.
	 * @return bool True if reset, false otherwise.
	 */
	public static function reset_limit( $user_id ) {
		if ( !current_user_can( 'manage_options' ) ) {
			return false;
		}

		return delete_transient( 'al_import_attempts_' . intval( $user_id ) );
	}
}
