<?php
/**
 * Shortcode Handler Class for Annuaire de liens
 *
 * Displays links via shortcodes on pages and posts.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * AL_Shortcode
 *
 * Registers and handles shortcodes for displaying links.
 */
class AL_Shortcode {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_shortcode('annuaire-liens', array($this, 'display_links'));
	}

	/**
	 * Shortcode callback
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function display_links($atts) {
		$this->enqueue_styles();

		// Parse attributes
		$atts = shortcode_atts(array(
			'category'   => '',      // Filter by category
			'orderby'    => 'title', // Order by: title, date, rand
			'order'      => 'ASC',   // Order: ASC or DESC
			'limit'      => -1,      // Number of links (-1 = all)
			'columns'    => 3,       // Number of columns (1-4)
			'style'      => 'grid',  // Display style: grid, list, cards
			'show_desc'  => 'yes',   // Show descriptions: yes, no
		), $atts, 'annuaire-liens');

		// Build query arguments
		$args = array(
			'post_type'      => 'dynamic_link',
			'post_status'    => 'publish',
			'posts_per_page' => intval($atts['limit']),
			'orderby'        => sanitize_text_field($atts['orderby']),
			'order'          => strtoupper(sanitize_text_field($atts['order'])),
		);

		// Filter by category if specified
		if (!empty($atts['category'])) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'category',
					'field'    => 'slug',
					'terms'    => sanitize_text_field($atts['category']),
				),
			);
		}

		// Get links
		$posts = get_posts($args);

		if (empty($posts)) {
			return '<p>' . esc_html__('Aucun lien trouvé.', 'annuaire-liens') . '</p>';
		}

		// Render output based on style
		$output = '';
		$style = sanitize_text_field($atts['style']);
		$show_desc = $atts['show_desc'] === 'yes';
		$columns = intval($atts['columns']);
		$columns = max(1, min(4, $columns)); // Limit to 1-4

		ob_start();
		?>
		<div class="annuaire-liens-wrapper annuaire-liens-<?php echo esc_attr($style); ?> annuaire-liens-cols-<?php echo esc_attr($columns); ?>">
			<?php
			switch ($style) {
				case 'list':
					$this->render_list($posts, $show_desc);
					break;
				case 'cards':
					$this->render_cards($posts, $show_desc);
					break;
				case 'grid':
				default:
					$this->render_grid($posts, $show_desc);
					break;
			}
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render links as grid
	 *
	 * @param array $posts Array of post objects.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @return void
	 */
	private function render_grid($posts, $show_desc) {
		?>
		<div class="al-grid">
			<?php
			foreach ($posts as $post) {
				$url = get_post_meta($post->ID, '_link_url', true);
				$terms = get_the_terms($post->ID, 'category');
				$category_names = $terms && !is_wp_error($terms) ? wp_list_pluck($terms, 'name') : array();
				?>
				<div class="al-grid-item">
					<div class="al-link-card">
						<div class="al-link-heading">
							<?php $this->render_favicon($url, 'al-link-favicon'); ?>
							<h3 class="al-link-title">
								<a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener nofollow">
									<?php echo esc_html($post->post_title); ?>
								</a>
							</h3>
						</div>

						<?php if ($show_desc && !empty($post->post_content)): ?>
							<div class="al-link-description">
								<?php echo wp_kses_post(wp_trim_words($post->post_content, 12, '...')); ?>
							</div>
						<?php endif; ?>

						<?php if (!empty($category_names)): ?>
							<div class="al-link-categories">
								<?php
								foreach ($category_names as $cat_name) {
									echo '<span class="al-category-badge">' . esc_html($cat_name) . '</span>';
								}
								?>
							</div>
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
	 * Render links as list
	 *
	 * @param array $posts Array of post objects.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @return void
	 */
	private function render_list($posts, $show_desc) {
		?>
		<div class="al-list">
			<ul class="al-links-list">
				<?php
				foreach ($posts as $post) {
					$url = get_post_meta($post->ID, '_link_url', true);
					$terms = get_the_terms($post->ID, 'category');
					$category_names = $terms && !is_wp_error($terms) ? wp_list_pluck($terms, 'name') : array();
					?>
					<li class="al-list-item">
						<div class="al-list-header">
							<a href="<?php echo esc_url($url); ?>" class="al-list-title" target="_blank" rel="noopener nofollow">
								<?php echo esc_html($post->post_title); ?>
							</a>
							<?php if (!empty($category_names)): ?>
								<span class="al-list-categories">
									<?php echo esc_html(implode(', ', $category_names)); ?>
								</span>
							<?php endif; ?>
						</div>

						<?php if ($show_desc && !empty($post->post_content)): ?>
							<div class="al-list-description">
								<?php echo wp_kses_post(wp_trim_words($post->post_content, 25, '...')); ?>
							</div>
						<?php endif; ?>
					</li>
					<?php
				}
				?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Render links as cards
	 *
	 * @param array $posts Array of post objects.
	 * @param bool  $show_desc Whether to show descriptions.
	 * @return void
	 */
	private function render_cards($posts, $show_desc) {
		?>
		<div class="al-cards">
			<?php
			foreach ($posts as $post) {
				$url = get_post_meta($post->ID, '_link_url', true);
				$terms = get_the_terms($post->ID, 'category');
				$category_names = $terms && !is_wp_error($terms) ? wp_list_pluck($terms, 'name') : array();
				?>
				<div class="al-card">
					<div class="al-card-header">
						<div class="al-card-heading">
							<?php $this->render_favicon($url, 'al-card-favicon'); ?>
							<h3 class="al-card-title"><?php echo esc_html($post->post_title); ?></h3>
						</div>
					</div>

					<div class="al-card-body">
						<?php if ($show_desc && !empty($post->post_content)): ?>
							<p class="al-card-description">
								<?php echo wp_kses_post(wp_trim_words($post->post_content, 14, '...')); ?>
							</p>
						<?php endif; ?>

						<?php if (!empty($category_names)): ?>
							<div class="al-card-categories">
								<?php
								foreach ($category_names as $cat_name) {
									echo '<span class="al-category-tag">' . esc_html($cat_name) . '</span>';
								}
								?>
							</div>
						<?php endif; ?>
					</div>

					<div class="al-card-footer">
						<a href="<?php echo esc_url($url); ?>" class="al-card-button" target="_blank" rel="noopener nofollow">
							<?php esc_html_e('Accéder au lien', 'annuaire-liens'); ?>
						</a>
						<span class="al-card-url" title="<?php echo esc_attr($url); ?>">
							<?php echo esc_html(wp_parse_url($url, PHP_URL_HOST)); ?>
						</span>
					</div>
				</div>
				<?php
			}
			?>
		</div>
		<?php
	}

	/**
	 * Build the browser-loaded favicon URL for a link.
	 *
	 * @param string $url Link URL.
	 * @return string Favicon URL or empty string.
	 */
	private function get_favicon_url($url) {
		$host = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
		if (!$host) {
			return '';
		}

		return 'https://' . strtolower($host) . '/favicon.ico';
	}

	/**
	 * Render a favicon image that hides itself when the site has no favicon.
	 *
	 * @param string $url Link URL.
	 * @param string $class_name Extra class name.
	 * @return void
	 */
	private function render_favicon($url, $class_name) {
		$favicon_url = $this->get_favicon_url($url);
		if (!$favicon_url) {
			return;
		}
		?>
		<span class="<?php echo esc_attr($class_name); ?>" aria-hidden="true">
			<img
				src="<?php echo esc_url($favicon_url); ?>"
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

	/**
	 * Enqueue frontend styles
	 *
	 * @return void
	 */
	public function enqueue_styles() {
		wp_enqueue_style(
			'annuaire-liens-frontend',
			dirname(plugin_dir_url(__FILE__)) . '/assets/css/frontend.css',
			array(),
			defined('AL_VERSION') ? AL_VERSION : '5.0.1'
		);
	}
}
