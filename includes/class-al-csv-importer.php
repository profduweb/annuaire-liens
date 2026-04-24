<?php
/**
 * CSV Importer Class for Annuaire de liens
 *
 * Handles optimized CSV import with deduplication and category caching.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_CSV_Importer
 *
 * Orchestrates CSV import with performance optimizations.
 */
class AL_CSV_Importer {

	/**
	 * CSV Parser instance
	 *
	 * @var AL_CSV_Parser
	 */
	private $parser;

	/**
	 * Link Validator instance
	 *
	 * @var AL_Link_Validator
	 */
	private $link_validator;

	/**
	 * Existing URLs map for deduplication
	 *
	 * @var array
	 */
	private $existing_urls = array();

	/**
	 * Cached categories
	 *
	 * @var array
	 */
	private $cached_terms = array();

	/**
	 * Import statistics
	 *
	 * @var array
	 */
	private $stats = array(
		'imported' => 0,
		'deleted'  => 0,
		'failed'   => 0,
	);

	/**
	 * Constructor
	 *
	 * @param AL_CSV_Parser      $parser Parser instance.
	 * @param AL_Link_Validator  $link_validator Validator instance.
	 */
	public function __construct( AL_CSV_Parser $parser, AL_Link_Validator $link_validator = null ) {
		$this->parser = $parser;
		$this->link_validator = $link_validator ?: new AL_Link_Validator();
	}

	/**
	 * Import CSV file
	 *
	 * @return array|WP_Error Statistics array or WP_Error on failure.
	 */
	public function import() {
		// Open file
		$open_result = $this->parser->open();
		if ( is_wp_error( $open_result ) ) {
			return $open_result;
		}

		// Optimize for bulk operations
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_suspend_cache_addition( true );
		wp_defer_term_counting( true );
		wp_defer_comment_counting( true );

		// Pre-load existing URLs and categories
		$this->load_existing_urls();
		$this->load_cached_categories();

		// Import rows
		$row_number = 0;
		while ( ( $row = $this->parser->get_next_row() ) !== false ) {
			$row_number++;

			// Skip invalid rows
			if ( is_wp_error( $row ) ) {
				$this->stats['failed']++;
				continue;
			}

			// Validate row
			$validation = $this->parser->validate_row( $row );
			if ( is_wp_error( $validation ) ) {
				$this->stats['failed']++;
				continue;
			}

			// Process row
			$this->import_row( $row );
		}

		// Cleanup
		$this->parser->close();
		wp_defer_term_counting( false );
		wp_defer_comment_counting( false );
		wp_suspend_cache_addition( false );

		return $this->stats;
	}

	/**
	 * Import single row
	 *
	 * @param array $row CSV row data.
	 * @return void
	 */
	private function import_row( $row ) {
		// Extract data
		$title = sanitize_text_field( $row[0] );
		$content = wp_kses_post( $row[1] );
		$url = isset( $row[2] ) ? $row[2] : '';
		$categories_str = isset( $row[3] ) ? sanitize_text_field( $row[3] ) : '';

		// Validate required fields
		if ( empty( $title ) || empty( $url ) ) {
			$this->stats['failed']++;
			return;
		}

		// Validate URL
		$validated_url = $this->link_validator->validate( $url );
		if ( is_wp_error( $validated_url ) ) {
			$this->stats['failed']++;
			return;
		}

		// Handle duplicates
		if ( isset( $this->existing_urls[ $validated_url ] ) ) {
			foreach ( $this->existing_urls[ $validated_url ] as $post_id ) {
				wp_delete_post( $post_id, true );
				$this->stats['deleted']++;
			}
			unset( $this->existing_urls[ $validated_url ] );
		}

		// Create post
		$post_id = wp_insert_post( array(
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'dynamic_link',
		) );

		if ( is_wp_error( $post_id ) ) {
			$this->stats['failed']++;
			return;
		}

		// Save URL
		update_post_meta( $post_id, '_link_url', $validated_url );

		// Assign categories (with caching)
		if ( !empty( $categories_str ) ) {
			$this->assign_categories( $post_id, $categories_str );
		}

		$this->stats['imported']++;
	}

	/**
	 * Assign categories to post with caching
	 *
	 * @param int    $post_id Post ID.
	 * @param string $categories_str Comma-separated category names.
	 * @return void
	 */
	private function assign_categories( $post_id, $categories_str ) {
		$cat_names = array_map( 'trim', explode( ',', $categories_str ) );
		$term_ids = array();

		// Collect new categories to create
		$new_categories = array();

		foreach ( $cat_names as $cat_name ) {
			if ( empty( $cat_name ) ) {
				continue;
			}

			$cat_name = html_entity_decode( $cat_name );

			// Check cache first
			$cached_id = $this->get_cached_term_id( $cat_name );
			if ( $cached_id ) {
				$term_ids[] = $cached_id;
				continue;
			}

			// Check database
			$term = term_exists( $cat_name, 'category' );
			if ( $term ) {
				$term_id = is_array( $term ) ? $term['term_id'] : $term;
				$this->cached_terms[ $cat_name ] = $term_id;
				$term_ids[] = (int) $term_id;
				continue;
			}

			// Mark for creation
			$new_categories[] = $cat_name;
		}

		// Bulk create new categories
		foreach ( $new_categories as $cat_name ) {
			$term = wp_insert_term( $cat_name, 'category' );
			if ( !is_wp_error( $term ) ) {
				$term_id = is_array( $term ) ? $term['term_id'] : $term;
				$this->cached_terms[ $cat_name ] = $term_id;
				$term_ids[] = (int) $term_id;
			}
		}

		// Assign all terms at once
		if ( !empty( $term_ids ) ) {
			wp_set_object_terms( $post_id, $term_ids, 'category' );
		}
	}

	/**
	 * Get term ID from cache
	 *
	 * @param string $term_name Term name.
	 * @return int|false Term ID or false if not found.
	 */
	private function get_cached_term_id( $term_name ) {
		return isset( $this->cached_terms[ $term_name ] ) ? $this->cached_terms[ $term_name ] : false;
	}

	/**
	 * Load existing URLs into memory for deduplication
	 *
	 * @return void
	 */
	private function load_existing_urls() {
		global $wpdb;

		$query = $wpdb->get_results( "
			SELECT post_id, meta_value
			FROM {$wpdb->postmeta}
			INNER JOIN {$wpdb->posts} ON {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID
			WHERE meta_key = '_link_url' AND post_type = 'dynamic_link'
		" );

		if ( empty( $query ) ) {
			return;
		}

		foreach ( $query as $row ) {
			if ( !isset( $this->existing_urls[ $row->meta_value ] ) ) {
				$this->existing_urls[ $row->meta_value ] = array();
			}
			$this->existing_urls[ $row->meta_value ][] = $row->post_id;
		}
	}

	/**
	 * Pre-load all categories into cache
	 *
	 * @return void
	 */
	private function load_cached_categories() {
		$terms = get_terms( array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
		) );

		if ( !$terms || is_wp_error( $terms ) ) {
			return;
		}

		foreach ( $terms as $term ) {
			$this->cached_terms[ $term->name ] = $term->term_id;
		}
	}

	/**
	 * Get import statistics
	 *
	 * @return array Statistics.
	 */
	public function get_stats() {
		return $this->stats;
	}
}
