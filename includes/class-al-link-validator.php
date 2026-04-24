<?php
/**
 * Link Validator Class for Annuaire de liens
 *
 * Validates and sanitizes URLs before storage.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_Link_Validator
 *
 * Validates URLs for proper format, scheme, and security concerns.
 */
class AL_Link_Validator {

	/**
	 * Allowed URL schemes
	 *
	 * @var array
	 */
	private $allowed_schemes = array( 'http', 'https' );

	/**
	 * Forbidden schemes (security risk)
	 *
	 * @var array
	 */
	private $forbidden_schemes = array( 'javascript', 'data', 'vbscript', 'file' );

	/**
	 * Validate and sanitize a URL
	 *
	 * @param string $url The URL to validate.
	 * @return string|WP_Error Sanitized URL on success, WP_Error on failure.
	 */
	public function validate( $url ) {
		if ( empty( $url ) ) {
			return new WP_Error( 'empty_url', __( 'L\'URL est vide.', 'annuaire-liens' ) );
		}

		// First check: Basic URL format validation
		if ( !$this->is_valid_format( $url ) ) {
			return new WP_Error( 'invalid_url_format', __( 'Format d\'URL invalide.', 'annuaire-liens' ) );
		}

		// Second check: Scheme validation
		$scheme_check = $this->validate_scheme( $url );
		if ( is_wp_error( $scheme_check ) ) {
			return $scheme_check;
		}

		// Sanitize URL for database storage
		$sanitized_url = esc_url_raw( $url );

		// Verify sanitization didn't break the URL
		if ( empty( $sanitized_url ) ) {
			return new WP_Error( 'sanitization_failed', __( 'Impossible de nettoyer l\'URL.', 'annuaire-liens' ) );
		}

		return $sanitized_url;
	}

	/**
	 * Validate URL format using filter_var
	 *
	 * @param string $url The URL to validate.
	 * @return bool True if URL format is valid, false otherwise.
	 */
	private function is_valid_format( $url ) {
		return filter_var( $url, FILTER_VALIDATE_URL ) !== false;
	}

	/**
	 * Validate URL scheme
	 *
	 * @param string $url The URL to validate.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_scheme( $url ) {
		$parsed_url = wp_parse_url( $url );

		if ( !isset( $parsed_url['scheme'] ) ) {
			// No scheme - assume http
			return true;
		}

		$scheme = strtolower( $parsed_url['scheme'] );

		// Check for forbidden schemes
		if ( in_array( $scheme, $this->forbidden_schemes, true ) ) {
			return new WP_Error(
				'forbidden_scheme',
				sprintf(
					__( 'Schéma d\'URL non autorisé: %s', 'annuaire-liens' ),
					esc_html( $scheme )
				)
			);
		}

		// Check for allowed schemes
		if ( !in_array( $scheme, $this->allowed_schemes, true ) ) {
			return new WP_Error(
				'disallowed_scheme',
				sprintf(
					__( 'Schéma d\'URL non supporté: %s. Autorisés: %s', 'annuaire-liens' ),
					esc_html( $scheme ),
					implode( ', ', $this->allowed_schemes )
				)
			);
		}

		return true;
	}

	/**
	 * Validate URL is reachable (optional, for data integrity)
	 *
	 * @param string $url The URL to check.
	 * @param bool $check_ssl Whether to check SSL certificate validity.
	 * @return bool True if reachable, false otherwise.
	 */
	public function is_reachable( $url, $check_ssl = true ) {
		if ( !function_exists( 'wp_remote_head' ) ) {
			return true; // Can't check without HTTP library
		}

		$args = array(
			'timeout'    => 5,
			'sslverify'  => $check_ssl,
		);

		$response = wp_remote_head( $url, $args );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		return $status_code >= 200 && $status_code < 400;
	}

	/**
	 * Extract domain from URL
	 *
	 * @param string $url The URL to parse.
	 * @return string|false Domain name or false if invalid.
	 */
	public function get_domain( $url ) {
		$parsed = wp_parse_url( $url );

		if ( !isset( $parsed['host'] ) ) {
			return false;
		}

		return $parsed['host'];
	}

	/**
	 * Check if URL is internal to current site
	 *
	 * @param string $url The URL to check.
	 * @return bool True if URL is internal, false if external.
	 */
	public function is_internal( $url ) {
		$home_url = home_url();
		return strpos( $url, $home_url ) === 0;
	}
}
