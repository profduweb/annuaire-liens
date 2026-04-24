<?php
/**
 * CSV Exporter Class for Annuaire de liens
 *
 * Handles optimized CSV export with streaming and pagination.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_CSV_Exporter
 *
 * Orchestrates CSV export with memory optimization via streaming.
 */
class AL_CSV_Exporter {

	/**
	 * Output handle (php://output stream)
	 *
	 * @var resource
	 */
	private $output_handle;

	/**
	 * Rows per page for pagination
	 *
	 * @var int
	 */
	private $rows_per_page = 500;

	/**
	 * Total rows exported
	 *
	 * @var int
	 */
	private $total_exported = 0;

	/**
	 * Constructor
	 *
	 * @param int $rows_per_page Optional. Rows to process per iteration. Default 500.
	 */
	public function __construct( $rows_per_page = 500 ) {
		$this->rows_per_page = intval( $rows_per_page );
	}

	/**
	 * Export posts to CSV stream
	 *
	 * @return int Total rows exported.
	 */
	public function export() {
		// Open output stream
		$this->output_handle = fopen( 'php://output', 'w' );
		if ( !$this->output_handle ) {
			wp_die( __( 'Impossible d\'ouvrir le flux de sortie.', 'annuaire-liens' ) );
		}

		// Get total posts count
		$post_counts = wp_count_posts( 'dynamic_link' );
		$total_posts = isset( $post_counts->publish ) ? $post_counts->publish : 0;

		if ( $total_posts === 0 ) {
			fclose( $this->output_handle );
			return 0;
		}

		// Calculate total pages
		$total_pages = ceil( $total_posts / $this->rows_per_page );

		// Process each page
		for ( $page = 1; $page <= $total_pages; $page++ ) {
			$this->export_page( $page );
		}

		// Close stream
		fclose( $this->output_handle );

		return $this->total_exported;
	}

	/**
	 * Export single page of posts
	 *
	 * @param int $page Page number (1-based).
	 * @return void
	 */
	private function export_page( $page ) {
		// Calculate offset
		$offset = ( $page - 1 ) * $this->rows_per_page;

		// Query posts for this page
		$posts = get_posts( array(
			'post_type'      => 'dynamic_link',
			'post_status'    => 'publish',
			'posts_per_page' => $this->rows_per_page,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		) );

		if ( empty( $posts ) ) {
			return;
		}

		// Process each post
		foreach ( $posts as $post ) {
			$this->export_post( $post );
		}
	}

	/**
	 * Export single post to CSV
	 *
	 * @param WP_Post $post Post object.
	 * @return void
	 */
	private function export_post( WP_Post $post ) {
		// Get URL
		$url = get_post_meta( $post->ID, '_link_url', true );

		// Get categories
		$categories_str = '';
		$terms = get_the_terms( $post->ID, 'category' );
		if ( !empty( $terms ) && !is_wp_error( $terms ) ) {
			$names = wp_list_pluck( $terms, 'name' );
			$categories_str = implode( ',', $names );
		}

			// Write CSV row
			fputcsv( $this->output_handle, array(
				$this->sanitize_csv_cell( $post->post_title ),
				$this->sanitize_csv_cell( $post->post_content ),
				$this->sanitize_csv_cell( $url ),
				$this->sanitize_csv_cell( $categories_str ),
			) );

		$this->total_exported++;
	}

	/**
	 * Get total rows exported
	 *
	 * @return int Total rows.
	 */
	public function get_total() {
		return $this->total_exported;
	}

	/**
	 * Neutralize spreadsheet formulas to prevent CSV injection.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private function sanitize_csv_cell( $value ) {
		$value = (string) $value;

		if ( preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * Export to file instead of stream
	 *
	 * @param string $file_path File path to export to.
	 * @return int|WP_Error Total rows exported or WP_Error on failure.
	 */
	public function export_to_file( $file_path ) {
		// Verify directory exists and is writable
		$dir = dirname( $file_path );
		if ( !is_dir( $dir ) || !is_writable( $dir ) ) {
			return new WP_Error( 'invalid_directory', __( 'Répertoire de destination invalide ou non accessible.', 'annuaire-liens' ) );
		}

		// Open file for writing
		$this->output_handle = fopen( $file_path, 'w' );
		if ( !$this->output_handle ) {
			return new WP_Error( 'cannot_open_file', __( 'Impossible d\'ouvrir le fichier pour écriture.', 'annuaire-liens' ) );
		}

		// Get total posts count
		$post_counts = wp_count_posts( 'dynamic_link' );
		$total_posts = isset( $post_counts->publish ) ? $post_counts->publish : 0;

		if ( $total_posts === 0 ) {
			fclose( $this->output_handle );
			return 0;
		}

		// Calculate total pages
		$total_pages = ceil( $total_posts / $this->rows_per_page );

		// Process each page
		for ( $page = 1; $page <= $total_pages; $page++ ) {
			$this->export_page( $page );
		}

		// Close file
		fclose( $this->output_handle );

		return $this->total_exported;
	}

	/**
	 * Set output headers for file download
	 *
	 * @param string $filename Optional. Filename for download. Default auto-generated.
	 * @return void
	 */
	public static function set_download_headers( $filename = '' ) {
		if ( empty( $filename ) ) {
			$filename = 'annuaire-liens-export-' . date( 'Y-m-d' ) . '.csv';
		}

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . basename( $filename ) . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
	}
}
