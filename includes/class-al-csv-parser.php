<?php
/**
 * CSV Parser Class for Annuaire de liens
 *
 * Parses, validates, and normalizes CSV files with UTF-8 BOM handling.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_CSV_Parser
 *
 * Handles CSV file parsing with encoding normalization and BOM stripping.
 */
class AL_CSV_Parser {

	/**
	 * File handle resource
	 *
	 * @var resource|null
	 */
	private $file_handle = null;

	/**
	 * File path
	 *
	 * @var string
	 */
	private $file_path = '';

	/**
	 * Whether BOM has been stripped
	 *
	 * @var bool
	 */
	private $bom_stripped = false;

	/**
	 * CSV cell size limit (0 = unlimited)
	 *
	 * @var int
	 */
	private $cell_size_limit = 0;

	/**
	 * Maximum allowed cell size (in bytes)
	 *
	 * @var int
	 */
	private $max_cell_size = 102400; // 100KB

	/**
	 * Constructor
	 *
	 * @param string $file_path The path to the CSV file.
	 * @param int    $cell_size_limit Optional. CSV cell size limit. Default 0 (unlimited).
	 */
	public function __construct( $file_path, $cell_size_limit = 0 ) {
		$this->file_path = $file_path;
		$this->cell_size_limit = intval( $cell_size_limit );

		if ( $this->cell_size_limit === 0 ) {
			$this->cell_size_limit = 0; // Use WordPress default
		}
	}

	/**
	 * Open CSV file for reading
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function open() {
		if ( !file_exists( $this->file_path ) ) {
			return new WP_Error( 'file_not_found', __( 'Fichier non trouvé.', 'annuaire-liens' ) );
		}

		$this->file_handle = fopen( $this->file_path, 'r' );

		if ( !$this->file_handle ) {
			return new WP_Error( 'cannot_open_file', __( 'Impossible d\'ouvrir le fichier.', 'annuaire-liens' ) );
		}

		// Strip BOM if present
		$this->strip_bom();

		return true;
	}

	/**
	 * Read next line from CSV
	 *
	 * @return array|false Array of CSV cells or false if EOF.
	 */
	public function get_next_row() {
		if ( !$this->file_handle ) {
			return false;
		}

		$row = fgetcsv( $this->file_handle, $this->cell_size_limit, ',' );

		if ( $row === false ) {
			return false;
		}

		// Validate cell sizes
		foreach ( $row as $cell ) {
			if ( strlen( $cell ) > $this->max_cell_size ) {
				return new WP_Error(
					'cell_too_large',
					sprintf(
						__( 'Cellule trop volumineuse (%d bytes). Maximum: %d bytes.', 'annuaire-liens' ),
						strlen( $cell ),
						$this->max_cell_size
					)
				);
			}
		}

		return $row;
	}

	/**
	 * Reset file pointer to beginning
	 *
	 * @return bool True if successful, false otherwise.
	 */
	public function rewind() {
		if ( !$this->file_handle ) {
			return false;
		}

		if ( rewind( $this->file_handle ) === false ) {
			return false;
		}

		// Strip BOM again if we rewound
		if ( !$this->bom_stripped ) {
			$this->strip_bom();
		}

		return true;
	}

	/**
	 * Close file handle
	 *
	 * @return bool True if successful, false otherwise.
	 */
	public function close() {
		if ( $this->file_handle ) {
			return fclose( $this->file_handle );
		}
		return true;
	}

	/**
	 * Strip UTF-8 BOM from file if present
	 *
	 * Byte Order Mark (BOM) is a special character at the start of some files
	 * that can corrupt the first column of CSV data.
	 *
	 * @return void
	 */
	private function strip_bom() {
		if ( !$this->file_handle || $this->bom_stripped ) {
			return;
		}

		// Read first 3 bytes to check for BOM
		$bom = fread( $this->file_handle, 3 );

		if ( $bom === false ) {
			return;
		}

		// UTF-8 BOM is EF BB BF
		if ( $bom !== "\xEF\xBB\xBF" ) {
			// Not a BOM, seek back to start
			rewind( $this->file_handle );
		}

		$this->bom_stripped = true;
	}

	/**
	 * Get total number of rows in CSV
	 *
	 * @return int Number of rows.
	 */
	public function get_row_count() {
		if ( !file_exists( $this->file_path ) ) {
			return 0;
		}

		$count = 0;
		$handle = fopen( $this->file_path, 'r' );

		if ( !$handle ) {
			return 0;
		}

		// Skip BOM if present
		$bom = fread( $handle, 3 );
		if ( $bom !== "\xEF\xBB\xBF" ) {
			rewind( $handle );
		}

		while ( fgetcsv( $handle, $this->cell_size_limit, ',' ) !== false ) {
			$count++;
		}

		fclose( $handle );

		return $count;
	}

	/**
	 * Get file encoding
	 *
	 * @return string Detected encoding (e.g., 'UTF-8', 'ISO-8859-1').
	 */
	public function detect_encoding() {
		if ( !function_exists( 'mb_detect_encoding' ) ) {
			return 'UTF-8'; // Default
		}

		$sample = file_get_contents( $this->file_path, false, null, 0, 1024 );

		if ( !$sample ) {
			return 'UTF-8';
		}

		return mb_detect_encoding( $sample, array( 'UTF-8', 'ISO-8859-1', 'Windows-1252' ), true ) ?: 'UTF-8';
	}

	/**
	 * Normalize encoding to UTF-8
	 *
	 * @param string $text Text to normalize.
	 * @return string UTF-8 normalized text.
	 */
	public static function normalize_encoding( $text ) {
		if ( !function_exists( 'mb_convert_encoding' ) ) {
			return $text;
		}

		// If already UTF-8, return as-is
		if ( mb_check_encoding( $text, 'UTF-8' ) ) {
			return $text;
		}

		// Try to convert from detected encoding to UTF-8
		$detected = mb_detect_encoding( $text );
		if ( $detected && $detected !== 'UTF-8' ) {
			return mb_convert_encoding( $text, 'UTF-8', $detected );
		}

		return $text;
	}

	/**
	 * Validate CSV row data
	 *
	 * @param array $row CSV row data.
	 * @return bool|WP_Error True if valid, WP_Error if validation fails.
	 */
	public function validate_row( $row ) {
		if ( !is_array( $row ) ) {
			return new WP_Error( 'invalid_row_format', __( 'Format de ligne CSV invalide.', 'annuaire-liens' ) );
		}

		// Need at least 3 columns: title, description, URL
		if ( count( $row ) < 3 ) {
			return new WP_Error( 'insufficient_columns', __( 'Nombre de colonnes insuffisant (minimum 3).', 'annuaire-liens' ) );
		}

		return true;
	}

	/**
	 * Get file size
	 *
	 * @return int File size in bytes.
	 */
	public function get_file_size() {
		if ( file_exists( $this->file_path ) ) {
			return filesize( $this->file_path );
		}
		return 0;
	}

	/**
	 * Destructor - ensure file is closed
	 */
	public function __destruct() {
		$this->close();
	}
}
