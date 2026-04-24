<?php
/**
 * Grouped Shortcode Handler for Annuaire de liens
 *
 * Displays links grouped by categories/tags.
 *
 * @package Annuaire_Liens
 * @since 2.1
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_Shortcode_Grouped
 *
 * Handles shortcodes for displaying links grouped by categories.
 */
class AL_Shortcode_Grouped {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_shortcode('annuaire-dossiers', array($this, 'display_grouped_links'));
	}

	/**
	 * Shortcode callback for grouped display
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function display_grouped_links($atts) {
		$this->enqueue_scripts();

		// Parse attributes
		$atts = shortcode_atts(array(
			'tags'           => '',      // Comma-separated tags/categories to display
			'exclude_tags'   => '',      // Comma-separated tags/categories to exclude
			'style'          => 'accordion', // accordion, tabs, folders, collapse
			'orderby'        => 'title', // Order links by: title, date
			'order'          => 'ASC',   // ASC or DESC
			'show_count'     => 'yes',   // Show number of links per category
			'show_desc'      => 'yes',   // Show link descriptions
			'collapse'       => 'no',    // Start collapsed (accordion only)
		), $atts, 'annuaire-dossiers');

		// Build category query
		$cat_args = array(
			'taxonomy'   => 'category',
			'hide_empty' => true,
		);

		// Get categories
		$categories = get_terms($cat_args);

		if (is_wp_error($categories) || empty($categories)) {
			return '<p>' . esc_html__('Aucune catégorie trouvée.', 'annuaire-liens') . '</p>';
		}

		// Filter categories by tags if specified
		if (!empty($atts['tags'])) {
			$allowed_tags = array_map('trim', explode(',', $atts['tags']));
			$categories = array_filter($categories, function($cat) use ($allowed_tags) {
				return in_array($cat->slug, $allowed_tags, true);
			});
		}

		// Exclude categories if specified
		if (!empty($atts['exclude_tags'])) {
			$excluded_tags = array_map('trim', explode(',', $atts['exclude_tags']));
			$categories = array_filter($categories, function($cat) use ($excluded_tags) {
				return !in_array($cat->slug, $excluded_tags, true);
			});
		}

		// Sort categories by name
		usort($categories, function($a, $b) {
			return strcasecmp($a->name, $b->name);
		});

		if (empty($categories)) {
			return '<p>' . esc_html__('Aucune catégorie correspondante trouvée.', 'annuaire-liens') . '</p>';
		}

		// Render output based on style
		$style = sanitize_text_field($atts['style']);
		$show_count = $atts['show_count'] === 'yes';
		$show_desc = $atts['show_desc'] === 'yes';
		$collapse = $atts['collapse'] === 'yes';

		ob_start();
		?>
		<div class="annuaire-dossiers annuaire-dossiers-<?php echo esc_attr($style); ?>">
			<?php
			switch ($style) {
				case 'tabs':
					$this->render_tabs($categories, $show_count, $show_desc, $atts);
					break;
				case 'folders':
					$this->render_folders($categories, $show_count, $show_desc, $atts);
					break;
				case 'collapse':
					$this->render_collapse($categories, $show_count, $show_desc, $atts);
					break;
				case 'accordion':
				default:
					$this->render_accordion($categories, $show_count, $show_desc, $collapse, $atts);
					break;
			}
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render accordion view
	 *
	 * @param array $categories Categories array.
	 * @param bool  $show_count Whether to show link count.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @param bool  $collapse Whether to start collapsed.
	 * @param array $atts Shortcode attributes.
	 * @return void
	 */
	private function render_accordion($categories, $show_count, $show_desc, $collapse, $atts) {
		?>
		<div class="al-accordion">
			<?php
			foreach ($categories as $category) {
				$posts = $this->get_category_posts($category, $atts);
				$post_count = count($posts);
				?>
				<div class="al-accordion-item">
					<button class="al-accordion-header" data-category="<?php echo esc_attr($category->slug); ?>">
						<span class="al-accordion-title">
							<?php echo esc_html($category->name); ?>
							<?php if ($show_count): ?>
								<span class="al-accordion-count"><?php echo absint($post_count); ?></span>
							<?php endif; ?>
						</span>
						<span class="al-accordion-icon">
							<svg width="20" height="20" viewBox="0 0 20 20" fill="none">
								<path d="M6 8L10 12L14 8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
							</svg>
						</span>
					</button>
					<div class="al-accordion-content" style="<?php echo $collapse ? 'display: none;' : ''; ?>">
						<div class="al-accordion-body">
							<?php
							if (empty($posts)) {
								echo '<p>' . esc_html__('Aucun lien dans cette catégorie.', 'annuaire-liens') . '</p>';
							} else {
								$this->render_links_list($posts, $show_desc);
							}
							?>
						</div>
					</div>
				</div>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render tabs view
	 *
	 * @param array $categories Categories array.
	 * @param bool  $show_count Whether to show link count.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @param array $atts Shortcode attributes.
	 * @return void
	 */
	private function render_tabs($categories, $show_count, $show_desc, $atts) {
		?>
		<div class="al-tabs">
			<div class="al-tabs-nav">
				<?php
				foreach ($categories as $index => $category) {
					$posts = $this->get_category_posts($category, $atts);
					$post_count = count($posts);
					?>
					<button class="al-tab-button <?php echo $index === 0 ? 'active' : ''; ?>" data-tab="<?php echo esc_attr($category->slug); ?>">
						<?php echo esc_html($category->name); ?>
						<?php if ($show_count): ?>
							<span class="al-tab-count"><?php echo absint($post_count); ?></span>
						<?php endif; ?>
					</button>
					<?php
				}
				?>
			</div>

			<div class="al-tabs-content">
				<?php
				foreach ($categories as $index => $category) {
					$posts = $this->get_category_posts($category, $atts);
					?>
					<div class="al-tab-pane <?php echo $index === 0 ? 'active' : ''; ?>" data-tab="<?php echo esc_attr($category->slug); ?>">
						<?php
						if (empty($posts)) {
							echo '<p>' . esc_html__('Aucun lien dans cette catégorie.', 'annuaire-liens') . '</p>';
						} else {
							$this->render_links_grid($posts, $show_desc);
						}
						?>
					</div>
					<?php
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render folders view
	 *
	 * @param array $categories Categories array.
	 * @param bool  $show_count Whether to show link count.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @param array $atts Shortcode attributes.
	 * @return void
	 */
	private function render_folders($categories, $show_count, $show_desc, $atts) {
		?>
		<div class="al-folders">
			<?php
			foreach ($categories as $category) {
				$posts = $this->get_category_posts($category, $atts);
				$post_count = count($posts);
				?>
				<div class="al-folder">
					<div class="al-folder-header">
						<div class="al-folder-icon">
							<svg width="24" height="24" viewBox="0 0 24 24" fill="none">
								<path d="M3 3H12L14 5H21C21.5523 5 22 5.44772 22 6V20C22 20.5523 21.5523 21 21 21H3C2.44772 21 2 20.5523 2 20V4C2 3.44772 2.44772 3 3 3Z" stroke="currentColor" stroke-width="2"/>
							</svg>
						</div>
						<h3 class="al-folder-name"><?php echo esc_html($category->name); ?></h3>
						<?php if ($show_count): ?>
							<span class="al-folder-count"><?php echo absint($post_count); ?></span>
						<?php endif; ?>
					</div>
					<div class="al-folder-content">
						<?php
						if (empty($posts)) {
							echo '<p class="al-folder-empty">' . esc_html__('Aucun lien.', 'annuaire-liens') . '</p>';
						} else {
							$this->render_links_list($posts, $show_desc);
						}
						?>
					</div>
				</div>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render collapse view
	 *
	 * @param array $categories Categories array.
	 * @param bool  $show_count Whether to show link count.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @param array $atts Shortcode attributes.
	 * @return void
	 */
	private function render_collapse($categories, $show_count, $show_desc, $atts) {
		?>
		<div class="al-collapse">
			<?php
			foreach ($categories as $category) {
				$posts = $this->get_category_posts($category, $atts);
				$post_count = count($posts);
				$cat_slug = sanitize_html_class($category->slug);
				?>
				<div class="al-collapse-group">
					<input type="checkbox" id="collapse-<?php echo esc_attr($cat_slug); ?>" class="al-collapse-input" checked>
					<label for="collapse-<?php echo esc_attr($cat_slug); ?>" class="al-collapse-header">
						<span class="al-collapse-title">
							<?php echo esc_html($category->name); ?>
							<?php if ($show_count): ?>
								<span class="al-collapse-count"><?php echo absint($post_count); ?></span>
							<?php endif; ?>
						</span>
						<span class="al-collapse-icon">
							<svg width="20" height="20" viewBox="0 0 20 20" fill="none">
								<path d="M6 8L10 12L14 8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
							</svg>
						</span>
					</label>
					<div class="al-collapse-content">
						<?php
						if (empty($posts)) {
							echo '<p>' . esc_html__('Aucun lien.', 'annuaire-liens') . '</p>';
						} else {
							$this->render_links_list($posts, $show_desc);
						}
						?>
					</div>
				</div>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render links as list
	 *
	 * @param array $posts Array of post objects.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @return void
	 */
	private function render_links_list($posts, $show_desc) {
		?>
		<ul class="al-links-list">
			<?php
			foreach ($posts as $post) {
				$url = get_post_meta($post->ID, '_link_url', true);
				?>
				<li class="al-link-item">
					<a href="<?php echo esc_url($url); ?>" class="al-link-title" target="_blank" rel="noopener nofollow">
						<?php echo esc_html($post->post_title); ?>
					</a>
					<?php if ($show_desc && !empty($post->post_content)): ?>
						<p class="al-link-desc">
							<?php echo wp_kses_post(wp_trim_words($post->post_content, 15, '...')); ?>
						</p>
					<?php endif; ?>
				</li>
				<?php
			}
			?>
		</ul>
		<?php
	}

	/**
	 * Render links as grid
	 *
	 * @param array $posts Array of post objects.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @return void
	 */
	private function render_links_grid($posts, $show_desc) {
		?>
		<div class="al-grid">
			<?php
			foreach ($posts as $post) {
				$url = get_post_meta($post->ID, '_link_url', true);
				?>
				<div class="al-grid-item">
					<div class="al-link-card">
						<h3 class="al-link-title">
							<a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener nofollow">
								<?php echo esc_html($post->post_title); ?>
							</a>
						</h3>
						<?php if ($show_desc && !empty($post->post_content)): ?>
							<p class="al-link-description">
								<?php echo wp_kses_post(wp_trim_words($post->post_content, 15, '...')); ?>
							</p>
						<?php endif; ?>
						<a href="<?php echo esc_url($url); ?>" class="al-link-button" target="_blank" rel="noopener nofollow">
							<?php esc_html_e('Visiter →', 'annuaire-liens'); ?>
						</a>
					</div>
				</div>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Get posts for a category
	 *
	 * @param object $category Category object.
	 * @param array  $atts Shortcode attributes.
	 * @return array Array of posts.
	 */
	private function get_category_posts($category, $atts) {
		$args = array(
			'post_type'      => 'dynamic_link',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => sanitize_text_field($atts['orderby']),
			'order'          => strtoupper(sanitize_text_field($atts['order'])),
			'tax_query'      => array(
				array(
					'taxonomy' => 'category',
					'field'    => 'term_id',
					'terms'    => $category->term_id,
				),
			),
		);

		return get_posts($args);
	}

	/**
	 * Enqueue styles and scripts
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_style(
			'annuaire-liens-grouped',
			dirname(plugin_dir_url(__FILE__)) . '/assets/css/grouped.css',
			array(),
			'5.0.0'
		);

		wp_enqueue_script(
			'annuaire-liens-grouped',
			dirname(plugin_dir_url(__FILE__)) . '/assets/js/grouped.js',
			array(),
			'5.0.0',
			true
		);
	}
}
