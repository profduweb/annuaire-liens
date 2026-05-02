<?php
/**
 * Gutenberg Block Handler for Annuaire de liens
 *
 * Registers and renders the "Annuaire de liens" Gutenberg block
 * using block.json (WordPress standard since 5.8).
 *
 * @package Annuaire_Liens
 * @since 3.1
 */

if (!defined('ABSPATH')) {
	exit;
}

class AL_Gutenberg_Block {

	public function __construct() {
			add_action('init', array($this, 'register_block'));
			add_action('enqueue_block_editor_assets', array($this, 'localize_block_script'));
			add_action('wp_ajax_annuaire_get_categories', array($this, 'ajax_get_categories'));
		}

	/**
	 * Localize block script with nonce
	 */
	public function localize_block_script() {
		wp_localize_script('annuaire-liens-display-block-editor-script', 'annuaireLiensBlock', array(
			'nonce' => wp_create_nonce('annuaire_get_categories_nonce'),
		));
	}

	/**
	 * Register the block using block.json
	 */
	public function register_block() {
		register_block_type(
			plugin_dir_path(dirname(__FILE__)) . 'blocks',
			array(
				'render_callback' => array($this, 'render_block'),
			)
		);
	}

	/**
	 * AJAX handler to get categories
	 */
		public function ajax_get_categories() {
			check_ajax_referer('annuaire_get_categories_nonce', 'nonce');

			if ( ! current_user_can( 'edit_posts' ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission refusée.', 'annuaire-liens' ) ), 403 );
			}

		$categories = get_terms(array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		));

		if (is_wp_error($categories) || empty($categories)) {
			wp_send_json_success(array());
			return;
		}

		$result = array();
		foreach ($categories as $cat) {
			if ($cat->slug === 'uncategorized' || $cat->slug === 'non-classe') {
				continue;
			}
			$result[] = array(
				'id'     => $cat->term_id,
				'name'   => html_entity_decode($cat->name, ENT_QUOTES, 'UTF-8'),
				'slug'   => $cat->slug,
				'parent' => $cat->parent,
				'count'  => $cat->count,
			);
		}

		wp_send_json_success($result);
	}

	/**
	 * Render the block on the frontend
	 */
	public function render_block($attributes) {
		$categories        = isset($attributes['categories']) ? $attributes['categories'] : array();
		$posts_per_page    = isset($attributes['postsPerPage']) ? intval($attributes['postsPerPage']) : 12;
		$order_by          = isset($attributes['orderBy']) ? sanitize_text_field($attributes['orderBy']) : 'title';
		$display_style     = isset($attributes['displayStyle']) ? sanitize_text_field($attributes['displayStyle']) : 'simple';
		$enable_pagination = isset($attributes['enablePagination']) ? (bool) $attributes['enablePagination'] : true;
		$select_all        = isset($attributes['selectAllCategories']) ? (bool) $attributes['selectAllCategories'] : true;

		// Detect category filter from URL
		$filtered_cat_slug = isset($_GET['al-cat']) ? sanitize_text_field($_GET['al-cat']) : '';
		$is_filtered       = ! empty($filtered_cat_slug);

		$paged = max(1, get_query_var('paged') ? intval(get_query_var('paged')) : 1);
		if (isset($_GET['al-page'])) {
			$paged = max(1, intval($_GET['al-page']));
		}

		$args = array(
			'post_type'      => 'dynamic_link',
			'post_status'    => 'publish',
			'posts_per_page' => $posts_per_page,
			'paged'          => $enable_pagination ? $paged : 1,
			'orderby'        => $order_by,
			'order'          => 'ASC',
		);

		// If user clicked a category tag, filter by that category
		if ($is_filtered) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'category',
					'field'    => 'slug',
					'terms'    => array($filtered_cat_slug),
					'operator' => 'IN',
				),
			);
		} elseif (!$select_all && !empty($categories)) {
			$category_slugs = array_map('sanitize_text_field', $categories);
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'category',
					'field'    => 'slug',
					'terms'    => $category_slugs,
					'operator' => 'IN',
				),
			);
		}

		$query = new WP_Query($args);

		if (empty($query->posts)) {
			return '<p class="annuaire-block-no-links">' . esc_html__('Aucun lien trouvé.', 'annuaire-liens') . '</p>';
		}

		$block_id = 'annuaire-block-' . wp_rand(100000, 999999);

		// Build base URL (current page without al-cat and al-page params)
		$base_url = remove_query_arg(array('al-cat', 'al-page'));

		ob_start();
		?>
		<div class="annuaire-block" id="<?php echo esc_attr($block_id); ?>">

			<?php if ($is_filtered):
				$filtered_term = get_term_by('slug', $filtered_cat_slug, 'category');
				$filtered_name = $filtered_term ? $filtered_term->name : $filtered_cat_slug;
				?>
				<div class="annuaire-filter-header">
					<a href="<?php echo esc_url($base_url); ?>" class="annuaire-back-link">← <?php esc_html_e('Tous les liens', 'annuaire-liens'); ?></a>
					<?php
					if ($display_style === 'grid') {
						$this->render_quick_navigation($categories, $select_all, $base_url, $filtered_cat_slug, $block_id);
					}
					?>
				</div>
			<?php endif; ?>

			<?php
			if (!$is_filtered && $display_style === 'grid') {
				$this->render_quick_navigation($categories, $select_all, $base_url, $filtered_cat_slug, $block_id);
			}
			?>

			<div class="annuaire-links-container <?php echo esc_attr('display-' . ($is_filtered ? 'simple' : $display_style)); ?>">
				<?php
				// When filtered by category, always show simple list
				if ($is_filtered || $display_style === 'simple') {
					$this->render_simple_list($query->posts);
				} elseif ($display_style === 'grid') {
					$this->render_grid($query->posts);
				} else {
					$this->render_list_with_description($query->posts);
				}
				?>
			</div>

			<?php if ($enable_pagination && $query->max_num_pages > 1):
				// Preserve al-cat in pagination links if filtering
				$pagination_base = $is_filtered
					? add_query_arg('al-cat', $filtered_cat_slug, $base_url)
					: $base_url;
			?>
				<nav class="annuaire-pagination" role="navigation" aria-label="<?php esc_attr_e('Pagination', 'annuaire-liens'); ?>">
					<?php
					echo paginate_links(array(
						'base'      => add_query_arg('al-page', '%#%', $pagination_base),
						'format'    => '',
						'prev_text' => esc_html__('← Précédent', 'annuaire-liens'),
						'next_text' => esc_html__('Suivant →', 'annuaire-liens'),
						'total'     => $query->max_num_pages,
						'current'   => $paged,
						'type'      => 'plain',
					));
					?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
		wp_reset_postdata();
		return ob_get_clean();
	}

	/**
	 * Filter terms: remove uncategorized/non-classe
	 */
	private function get_filtered_terms($post_id) {
		$terms = get_the_terms($post_id, 'category');
		if (!$terms || is_wp_error($terms)) {
			return array();
		}
		return array_filter($terms, function($term) {
			return !in_array($term->slug, array('uncategorized', 'non-classe'), true);
		});
	}

	/**
	 * Get the categories used by the Gutenberg block quick navigation.
	 */
	private function get_quick_navigation_terms($categories, $select_all) {
		if (!$select_all && empty($categories)) {
			return array();
		}

		$args = array(
			'taxonomy'   => 'category',
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if (!$select_all && !empty($categories)) {
			$args['slug'] = array_map('sanitize_text_field', $categories);
		}

		$terms = get_terms($args);
		if (is_wp_error($terms) || empty($terms)) {
			return array();
		}

		return array_values(array_filter($terms, function($term) {
			if (in_array($term->slug, array('uncategorized', 'non-classe'), true)) {
				return false;
			}

			return $this->get_term_published_link_count($term->slug) > 0;
		}));
	}

	/**
	 * Count published directory links in a category.
	 */
	private function get_term_published_link_count($term_slug) {
		$link_ids = get_posts(array(
			'post_type'              => 'dynamic_link',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => array(
				array(
					'taxonomy' => 'category',
					'field'    => 'slug',
					'terms'    => array($term_slug),
					'operator' => 'IN',
				),
			),
		));

		return count($link_ids);
	}

	/**
	 * Render a quick category navigation select above the grid.
	 */
	private function render_quick_navigation($categories, $select_all, $base_url, $filtered_cat_slug, $block_id) {
		$terms = $this->get_quick_navigation_terms($categories, $select_all);
		if (empty($terms)) {
			return;
		}

		$select_id = $block_id . '-quick-nav';
		?>
		<div class="annuaire-quick-nav<?php echo $filtered_cat_slug ? ' is-filtered' : ''; ?>">
			<label class="annuaire-quick-nav-label" for="<?php echo esc_attr($select_id); ?>">
				<?php esc_html_e('Navigation rapide', 'annuaire-liens'); ?>
			</label>
			<select
				id="<?php echo esc_attr($select_id); ?>"
				class="annuaire-quick-nav-select"
				onchange="if (this.value) { window.location.href = this.value; }"
			>
				<option value="<?php echo esc_url($base_url); ?>" <?php selected('', $filtered_cat_slug); ?>>
					<?php esc_html_e('Toutes les catégories', 'annuaire-liens'); ?>
				</option>
				<?php foreach ($terms as $term): ?>
					<option value="<?php echo esc_url(add_query_arg('al-cat', $term->slug, $base_url)); ?>" <?php selected($term->slug, $filtered_cat_slug); ?>>
						<?php echo esc_html(sprintf('%s (%d)', $term->name, $this->get_term_published_link_count($term->slug))); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Render admin edit pencil icon
	 */
	private function render_edit_link($post_id) {
		if (!current_user_can('edit_post', $post_id)) {
			return;
		}
		$edit_url = get_edit_post_link($post_id);
		if ($edit_url) {
			printf(
				'<a href="%s" class="annuaire-edit-link" title="%s" aria-label="%s">&#9998;</a>',
				esc_url($edit_url),
				esc_attr__('Modifier ce lien', 'annuaire-liens'),
				esc_attr__('Modifier ce lien', 'annuaire-liens')
			);
		}
	}

	/**
	 * Render category tags as clickable links
	 */
	private function render_category_tags($terms) {
		if (empty($terms)) {
			return;
		}
		?>
		<div class="annuaire-item-categories">
			<?php foreach ($terms as $term): ?>
				<a href="<?php echo esc_url(add_query_arg('al-cat', $term->slug)); ?>" class="annuaire-category-tag">
					<?php echo esc_html($term->name); ?>
				</a>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Build the browser-loaded favicon URL for a link.
	 */
	private function get_favicon_url($url) {
		$host = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
		if (!$host) {
			return '';
		}

		return 'https://' . strtolower($host) . '/favicon.ico';
	}

	private function render_favicon($url) {
		$favicon_url = $this->get_favicon_url($url);
		if (!$favicon_url) {
			return;
		}
		?>
		<span class="annuaire-favicon-wrap" aria-hidden="true">
			<img
				src="<?php echo esc_url($favicon_url); ?>"
				class="annuaire-favicon"
				alt=""
				width="24"
				height="24"
				loading="lazy"
				decoding="async"
				referrerpolicy="no-referrer"
				onerror="this.parentNode.style.display='none';"
			>
		</span>
		<?php
	}

	private function render_simple_list($posts) {
		?>
		<ul class="annuaire-simple-list">
			<?php foreach ($posts as $post):
				$url   = get_post_meta($post->ID, '_link_url', true);
				$terms = $this->get_filtered_terms($post->ID);
			?>
				<li class="annuaire-simple-item">
					<div class="annuaire-item-header">
						<?php $this->render_favicon($url); ?>
						<div class="annuaire-simple-main">
							<a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener nofollow" class="annuaire-link-title">
								<?php echo esc_html($post->post_title); ?>
							</a>
							<?php if (!empty($post->post_content)): ?>
								<p class="annuaire-simple-description">
									<?php echo wp_kses_post(wp_trim_words($post->post_content, 12, '...')); ?>
								</p>
							<?php endif; ?>
						</div>
						<?php $this->render_edit_link($post->ID); ?>
					</div>
					<?php $this->render_category_tags($terms); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function render_list_with_description($posts) {
		?>
		<div class="annuaire-description-list">
			<?php foreach ($posts as $post):
				$url   = get_post_meta($post->ID, '_link_url', true);
				$terms = $this->get_filtered_terms($post->ID);
			?>
				<div class="annuaire-description-item">
					<div class="annuaire-item-header">
						<h3 class="annuaire-item-title">
							<a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener nofollow">
								<?php echo esc_html($post->post_title); ?>
							</a>
						</h3>
						<?php $this->render_edit_link($post->ID); ?>
					</div>

					<?php if (!empty($post->post_content)): ?>
						<p class="annuaire-item-description">
							<?php echo wp_kses_post(wp_trim_words($post->post_content, 14, '...')); ?>
						</p>
					<?php endif; ?>

					<?php $this->render_category_tags($terms); ?>

					<a href="<?php echo esc_url($url); ?>" class="annuaire-item-link" target="_blank" rel="noopener nofollow">
						<?php esc_html_e('Visiter →', 'annuaire-liens'); ?>
					</a>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function render_grid($posts) {
		?>
		<div class="annuaire-grid-list">
			<?php foreach ($posts as $post):
				$url    = get_post_meta($post->ID, '_link_url', true);
				$terms  = $this->get_filtered_terms($post->ID);
				$domain = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
			?>
					<div class="annuaire-grid-item">
						<div class="annuaire-grid-item-content">
							<div class="annuaire-item-header">
								<?php $this->render_favicon($url); ?>
								<h3 class="annuaire-item-title">
									<a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener nofollow">
										<?php echo esc_html($post->post_title); ?>
								</a>
							</h3>
							<?php $this->render_edit_link($post->ID); ?>
						</div>

						<?php if (!empty($post->post_content)): ?>
							<p class="annuaire-item-description">
								<?php echo wp_kses_post(wp_trim_words($post->post_content, 10, '...')); ?>
							</p>
						<?php endif; ?>

						<?php $this->render_category_tags($terms); ?>
					</div>

					<div class="annuaire-grid-item-footer">
						<a href="<?php echo esc_url($url); ?>" class="annuaire-item-link" target="_blank" rel="noopener nofollow">
							<?php esc_html_e('Visiter →', 'annuaire-liens'); ?>
						</a>
						<?php if ($domain): ?>
							<span class="annuaire-item-domain"><?php echo esc_html($domain); ?></span>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
