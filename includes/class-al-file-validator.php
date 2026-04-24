<?php
/**
 * File Validator Class for Annuaire de liens
 *
 * Validates uploaded CSV files for security and integrity.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_File_Validator
 *
 * Handles file upload validation including MIME type, extension, and size checks.
 */
class AL_File_Validator {

	/**
	 * Maximum allowed file size (in bytes). Default: 10MB
	 *
	 * @var int
	 */
	private $max_file_size = 10485760; // 10MB

	/**
	 * Allowed MIME types for CSV files
	 *
	 * @var array
	 */
	private $allowed_mime_types = array(
		'text/csv',
		'text/plain',
		'application/vnd.ms-excel',
		'application/csv',
		'application/x-csv',
	);

	/**
	 * Allowed file extensions
	 *
	 * @var array
	 */
	private $allowed_extensions = array( 'csv' );

	/**
	 * Constructor
	 *
	 * @param int $max_size Optional. Maximum file size in bytes. Default 10MB.
	 */
	public function __construct( $max_size = null ) {
		if ( $max_size ) {
			$this->max_file_size = intval( $max_size );
		}
	}

	/**
	 * Validate uploaded CSV file
	 *
	 * @param array $file The $_FILES array for the uploaded file.
	 * @return array|WP_Error Array with 'path' and 'temp_name' keys on success, WP_Error on failure.
	 */
	public function validate_upload( $file ) {
		// Check if file array exists
		if ( empty( $file ) || !is_array( $file ) ) {
			return new WP_Error( 'missing_file', __( 'Aucun fichier fourni.', 'annuaire-liens' ) );
		}

		// Check for upload errors
		if ( isset( $file['error'] ) && $file['error'] !== UPLOAD_ERR_OK ) {
			return $this->get_upload_error_message( $file['error'] );
		}

		// Validate file exists
		if ( empty( $file['tmp_name'] ) || !is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'invalid_file', __( 'Le fichier uploadé est invalide.', 'annuaire-liens' ) );
		}

		// Validate file extension
		$extension_check = $this->validate_extension( $file['name'] );
		if ( is_wp_error( $extension_check ) ) {
			return $extension_check;
		}

		// Validate file size
		$size_check = $this->validate_size( $file['tmp_name'] );
		if ( is_wp_error( $size_check ) ) {
			return $size_check;
		}

		// Validate MIME type
		$mime_check = $this->validate_mime_type( $file['tmp_name'] );
		if ( is_wp_error( $mime_check ) ) {
			return $mime_check;
		}

		// Move file to temp directory with sanitized name
		$temp_path = $this->get_safe_temp_path( $file['name'] );
		if ( !copy( $file['tmp_name'], $temp_path ) ) {
			return new WP_Error( 'file_move_error', __( 'Impossible de déplacer le fichier.', 'annuaire-liens' ) );
		}

		return array(
			'path'      => $temp_path,
			'original'  => basename( $file['name'] ),
		);
	}

	/**
	 * Validate file extension
	 *
	 * @param string $filename The filename to validate.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_extension( $filename ) {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		if ( !in_array( $ext, $this->allowed_extensions, true ) ) {
			return new WP_Error(
				'invalid_extension',
				sprintf(
					__( 'Extension de fichier non autorisée. Autorisées: %s', 'annuaire-liens' ),
					implode( ', ', $this->allowed_extensions )
				)
			);
		}

		return true;
	}

	/**
	 * Validate file size
	 *
	 * @param string $file_path The file path to validate.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_size( $file_path ) {
		$file_size = filesize( $file_path );

		if ( $file_size === false ) {
			return new WP_Error( 'size_check_error', __( 'Impossible de vérifier la taille du fichier.', 'annuaire-liens' ) );
		}

		if ( $file_size > $this->max_file_size ) {
			return new WP_Error(
				'file_too_large',
				sprintf(
					__( 'Le fichier est trop volumineux. Taille maximale: %s MB', 'annuaire-liens' ),
					round( $this->max_file_size / 1024 / 1024, 1 )
				)
			);
		}

		if ( $file_size === 0 ) {
			return new WP_Error( 'empty_file', __( 'Le fichier est vide.', 'annuaire-liens' ) );
		}

		return true;
	}

	/**
	 * Validate MIME type
	 *
	 * @param string $file_path The file path to validate.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_mime_type( $file_path ) {
		$mime_type = mime_content_type( $file_path );

		// Fallback for mime_content_type if not available
		if ( !$mime_type && function_exists( 'finfo_file' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime_type = finfo_file( $finfo, $file_path );
			finfo_close( $finfo );
		}

		// If we can't determine MIME type, warn but allow
		if ( !$mime_type ) {
			return true;
		}

		// Check MIME type
		if ( !in_array( $mime_type, $this->allowed_mime_types, true ) ) {
			return new WP_Error(
				'invalid_mime_type',
				sprintf(
					__( 'Type MIME non autorisé: %s. Types autorisés: %s', 'annuaire-liens' ),
					esc_html( $mime_type ),
					implode( ', ', $this->allowed_mime_types )
				)
			);
		}

		return true;
	}

	/**
	 * Get safe temporary file path
	 *
	 * @param string $original_filename The original filename.
	 * @return string Safe file path in temp directory.
	 */
	private function get_safe_temp_path( $original_filename ) {
		$temp_dir = trailingslashit( get_temp_dir() ) . 'annuaire-liens/';
		if ( ! is_dir( $temp_dir ) ) {
			wp_mkdir_p( $temp_dir );
		}

		$random_suffix = wp_generate_password( 12, false );
		$safe_filename = 'al_import_' . $random_suffix . '.csv';
		return $temp_dir . $safe_filename;
	}

	/**
	 * Get WordPress upload error message
	 *
	 * @param int $error_code The upload error code.
	 * @return WP_Error
	 */
	private function get_upload_error_message( $error_code ) {
		$messages = array(
			UPLOAD_ERR_INI_SIZE   => __( 'Le fichier dépasse la limite du serveur.', 'annuaire-liens' ),
			UPLOAD_ERR_FORM_SIZE  => __( 'Le fichier dépasse la taille maximale du formulaire.', 'annuaire-liens' ),
			UPLOAD_ERR_PARTIAL    => __( 'Le fichier n\'a été partiellement uploadé.', 'annuaire-liens' ),
			UPLOAD_ERR_NO_FILE    => __( 'Aucun fichier n\'a été uploadé.', 'annuaire-liens' ),
			UPLOAD_ERR_NO_TMP_DIR => __( 'Dossier temporaire manquant.', 'annuaire-liens' ),
			UPLOAD_ERR_CANT_WRITE => __( 'Impossible d\'écrire le fichier sur le disque.', 'annuaire-liens' ),
			UPLOAD_ERR_EXTENSION  => __( 'Une extension PHP a arrêté l\'upload du fichier.', 'annuaire-liens' ),
		);

		$message = isset( $messages[ $error_code ] ) ? $messages[ $error_code ] : __( 'Erreur d\'upload inconnue.', 'annuaire-liens' );
		return new WP_Error( 'upload_error', $message );
	}

	/**
	 * Clean up temporary file
	 *
	 * @param string $file_path The file path to delete.
	 * @return bool True if deleted, false otherwise.
	 */
	public static function cleanup_temp_file( $file_path ) {
		if ( self::is_safe_temp_file( $file_path ) && file_exists( $file_path ) ) {
			return unlink( $file_path );
		}
		return false;
	}

	/**
	 * Check whether a path belongs to the plugin-owned temp directory.
	 *
	 * @param string $file_path File path to validate.
	 * @return bool
	 */
	public static function is_safe_temp_file( $file_path ) {
		$real_file = realpath( $file_path );
		$temp_dir  = trailingslashit( get_temp_dir() ) . 'annuaire-liens/';

		if ( ! $real_file || ! is_dir( $temp_dir ) ) {
			return false;
		}

		$real_dir = realpath( $temp_dir );
		if ( ! $real_dir ) {
			return false;
		}

		return strpos( $real_file, trailingslashit( $real_dir ) ) === 0
			&& substr( $real_file, -4 ) === '.csv'
			&& basename( $real_file ) === sanitize_file_name( basename( $real_file ) );
	}
}
