<?php
/**
 * Plugin Name: Annuaire de liens
 * Description: Un annuaire de liens web organisé par catégories, 100% natif WordPress.
 * Version:     5.0.1
 * Author:      Mat
 * Author URI:  https://profduweb.com
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: annuaire-liens
 * Domain Path: /languages
 * Requires:    5.0
 * Requires PHP: 7.4
 * Tested up to: 6.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AL_VERSION', '5.0.1' );

// Load helper classes
require_once dirname( __FILE__ ) . '/includes/class-al-file-validator.php';
require_once dirname( __FILE__ ) . '/includes/class-al-link-validator.php';
require_once dirname( __FILE__ ) . '/includes/class-al-csv-parser.php';
require_once dirname( __FILE__ ) . '/includes/class-al-rate-limiter.php';
require_once dirname( __FILE__ ) . '/includes/class-al-csv-importer.php';
require_once dirname( __FILE__ ) . '/includes/class-al-csv-exporter.php';
require_once dirname( __FILE__ ) . '/includes/class-al-import-logger.php';
require_once dirname( __FILE__ ) . '/includes/class-al-shortcode.php';
require_once dirname( __FILE__ ) . '/includes/class-al-shortcode-grouped.php';
require_once dirname( __FILE__ ) . '/includes/class-al-gutenberg-block.php';

if ( ! class_exists( 'Annuaire_Liens' ) ) {

	class Annuaire_Liens {

		public function __construct() {
			// Load textdomain
			add_action( 'init', array( $this, 'load_textdomain' ) );

			// CPT & taxonomy
			add_action( 'init', array( $this, 'register_cpt' ) );

			// Metabox
			add_action( 'add_meta_boxes', array( $this, 'add_url_metabox' ) );
			add_action( 'save_post', array( $this, 'save_url_metabox' ) );

			// Admin columns
			add_filter( 'manage_dynamic_link_posts_columns', array( $this, 'edit_admin_columns' ) );
			add_action( 'manage_dynamic_link_posts_custom_column', array( $this, 'render_admin_columns' ), 10, 2 );

			// Admin menus
			add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );

			// Classic import/export
			add_action( 'admin_post_al_import_csv', array( $this, 'handle_import_csv' ) );
			add_action( 'admin_post_al_export_csv', array( $this, 'handle_export_csv' ) );

			// AJAX: batch import
			add_action( 'wp_ajax_al_batch_upload', array( $this, 'ajax_batch_upload' ) );
			add_action( 'wp_ajax_al_batch_import_chunk', array( $this, 'ajax_batch_import_chunk' ) );

			// AJAX: delete all
			add_action( 'wp_ajax_al_delete_all_links', array( $this, 'ajax_delete_all_links' ) );

			// Shortcodes & Gutenberg (AJAX categories handled by AL_Gutenberg_Block)
			new AL_Shortcode();
			new AL_Shortcode_Grouped();
			new AL_Gutenberg_Block();
		}

		/* ========================================================
		 * Textdomain
		 * ====================================================== */

		public function load_textdomain() {
			load_plugin_textdomain( 'annuaire-liens', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		}

		/* ========================================================
		 * CPT Registration
		 * ====================================================== */

		public function register_cpt() {
			$labels = array(
				'name'               => _x( 'Liens', 'Post Type General Name', 'annuaire-liens' ),
				'singular_name'      => _x( 'Lien', 'Post Type Singular Name', 'annuaire-liens' ),
				'menu_name'          => __( 'Annuaire', 'annuaire-liens' ),
				'all_items'          => __( 'Tous les liens', 'annuaire-liens' ),
				'add_new_item'       => __( 'Ajouter un nouveau lien', 'annuaire-liens' ),
				'add_new'            => __( 'Ajouter', 'annuaire-liens' ),
				'edit_item'          => __( 'Modifier le lien', 'annuaire-liens' ),
				'update_item'        => __( 'Mettre à jour le lien', 'annuaire-liens' ),
				'search_items'       => __( 'Rechercher un lien', 'annuaire-liens' ),
				'not_found'          => __( 'Aucun lien trouvé', 'annuaire-liens' ),
				'not_found_in_trash' => __( 'Aucun lien trouvé dans la corbeille', 'annuaire-liens' ),
			);

			register_post_type( 'dynamic_link', array(
				'label'               => __( 'Lien', 'annuaire-liens' ),
				'description'         => __( 'Un annuaire de liens web', 'annuaire-liens' ),
				'labels'              => $labels,
				'supports'            => array( 'title', 'editor' ),
				'taxonomies'          => array( 'category' ),
				'hierarchical'        => false,
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'menu_position'       => 20,
				'menu_icon'           => 'dashicons-admin-links',
				'show_in_admin_bar'   => true,
				'can_export'          => true,
				'has_archive'         => true,
				'exclude_from_search' => true,
				'publicly_queryable'  => true,
				'capability_type'     => 'post',
				'show_in_rest'        => true,
			) );
		}

		/* ========================================================
		 * Metabox URL
		 * ====================================================== */

		public function add_url_metabox() {
			add_meta_box(
				'al_link_url_metabox',
				__( 'Détails du lien', 'annuaire-liens' ),
				array( $this, 'render_url_metabox' ),
				'dynamic_link',
				'normal',
				'high'
			);
		}

		public function render_url_metabox( $post ) {
			wp_nonce_field( 'al_save_url_metabox', 'al_url_nonce' );
			$url = get_post_meta( $post->ID, '_link_url', true );
			echo '<div class="al-metabox-field">';
			echo '<p><label for="al_link_url"><strong>' . esc_html__( 'URL cible :', 'annuaire-liens' ) . '</strong></label></p>';
			echo '<input type="url" id="al_link_url" name="al_link_url" value="' . esc_attr( $url ) . '" class="widefat" placeholder="https://..." />';
			echo '</div>';
		}

		public function save_url_metabox( $post_id ) {
			if ( ! isset( $_POST['al_url_nonce'] ) || ! wp_verify_nonce( $_POST['al_url_nonce'], 'al_save_url_metabox' ) ) {
				return;
			}
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}
			if ( 'dynamic_link' !== get_post_type( $post_id ) ) {
				return;
			}
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
			if ( isset( $_POST['al_link_url'] ) ) {
				$validator = new AL_Link_Validator();
				$url = $validator->validate( $_POST['al_link_url'] );
				if ( ! is_wp_error( $url ) ) {
					update_post_meta( $post_id, '_link_url', $url );
				}
			}
		}

		/* ========================================================
		 * Admin Columns
		 * ====================================================== */

		public function edit_admin_columns( $columns ) {
			$new = array();
			foreach ( (array) $columns as $key => $value ) {
				$new[ $key ] = $value;
				if ( 'title' === $key ) {
					$new['link_url'] = __( 'URL du lien', 'annuaire-liens' );
				}
			}
			return $new;
		}

		public function render_admin_columns( $column, $post_id ) {
			if ( 'link_url' === $column ) {
				$url = get_post_meta( $post_id, '_link_url', true );
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>';
				} else {
					echo '<span class="na">&mdash;</span>';
				}
			}
		}

		/* ========================================================
		 * Admin Menus
		 * ====================================================== */

		public function add_admin_menu() {
			add_submenu_page(
				'edit.php?post_type=dynamic_link',
				__( 'Import / Export', 'annuaire-liens' ),
				__( 'Import / Export', 'annuaire-liens' ),
				'manage_options',
				'al-import-export',
				array( $this, 'render_import_export_page' )
			);

			add_submenu_page(
				'edit.php?post_type=dynamic_link',
				__( 'Import avancé', 'annuaire-liens' ),
				__( 'Import avancé', 'annuaire-liens' ),
				'manage_options',
				'al-batch-import',
				array( $this, 'render_batch_import_page' )
			);
		}

		/* ========================================================
		 * Import / Export Page (classic)
		 * ====================================================== */

		public function render_import_export_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$delete_nonce = wp_create_nonce( 'al_delete_all_links_nonce' );
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Import / Export de liens', 'annuaire-liens' ); ?></h1>

				<?php if ( isset( $_GET['imported'] ) ) : ?>
					<div class="notice notice-success is-dismissible">
						<p><?php echo intval( $_GET['imported'] ) . ' ' . esc_html__( 'liens importés avec succès.', 'annuaire-liens' ); ?></p>
					</div>
				<?php endif; ?>

				<div style="display:flex; gap:20px; margin-top:20px; flex-wrap:wrap;">
					<!-- IMPORT -->
					<div class="card" style="max-width:400px; padding:20px; margin:0;">
						<h2><?php esc_html_e( 'Importer un fichier CSV', 'annuaire-liens' ); ?></h2>
						<p><?php esc_html_e( 'Le fichier doit contenir 4 colonnes (sans en-tête) :', 'annuaire-liens' ); ?><br>
						<code>Titre, Description, URL, Catégories</code></p>
						<p><strong><?php esc_html_e( 'Pour les gros fichiers, utilisez', 'annuaire-liens' ); ?>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=dynamic_link&page=al-batch-import' ) ); ?>"><?php esc_html_e( 'Import avancé', 'annuaire-liens' ); ?></a></strong></p>
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'al_import_csv_action', 'al_import_csv_nonce' ); ?>
							<input type="hidden" name="action" value="al_import_csv">
							<p><input type="file" name="al_csv_file" accept=".csv" required></p>
							<?php submit_button( __( 'Importer', 'annuaire-liens' ), 'primary' ); ?>
						</form>
					</div>

					<!-- EXPORT -->
					<div class="card" style="max-width:400px; padding:20px; margin:0;">
						<h2><?php esc_html_e( 'Exporter tous les liens', 'annuaire-liens' ); ?></h2>
						<p><?php esc_html_e( 'Téléchargez l\'intégralité des liens dans un fichier CSV.', 'annuaire-liens' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'al_export_csv_action', 'al_export_csv_nonce' ); ?>
							<input type="hidden" name="action" value="al_export_csv">
							<?php submit_button( __( 'Exporter en CSV', 'annuaire-liens' ), 'secondary' ); ?>
						</form>
					</div>
				</div>

				<!-- DANGER ZONE -->
				<div style="margin-top:40px; padding:20px; border:2px solid #dc3545; background:#fff5f5; border-radius:4px; max-width:820px;">
					<h2 style="color:#dc3545; margin-top:0;"><?php esc_html_e( 'Zone dangereuse', 'annuaire-liens' ); ?></h2>
					<p><?php esc_html_e( 'Cette action supprimera définitivement TOUS les liens.', 'annuaire-liens' ); ?></p>
					<button type="button" id="al-delete-all-btn" class="button" style="background:#dc3545; color:#fff; border-color:#c82333;">
						<?php esc_html_e( 'Vider tous les liens', 'annuaire-liens' ); ?>
					</button>
					<span id="al-delete-status" style="margin-left:10px;"></span>
				</div>
			</div>

			<script>
			(function(){
				var btn = document.getElementById('al-delete-all-btn');
				var status = document.getElementById('al-delete-status');
				var nonce = <?php echo wp_json_encode( $delete_nonce ); ?>;

				btn.addEventListener('click', function(){
					if (!confirm(<?php echo wp_json_encode( __( 'Supprimer TOUS les liens? Cette action est irréversible.', 'annuaire-liens' ) ); ?>)) return;
					if (!confirm(<?php echo wp_json_encode( __( 'Dernier avertissement. Continuer?', 'annuaire-liens' ) ); ?>)) return;

					btn.disabled = true;
					status.textContent = <?php echo wp_json_encode( __( 'Suppression en cours...', 'annuaire-liens' ) ); ?>;
					status.style.color = 'orange';

					var xhr = new XMLHttpRequest();
					xhr.open('POST', ajaxurl);
					xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
					xhr.onload = function(){
						try {
							var r = JSON.parse(xhr.responseText);
							if (r.success) {
								status.textContent = r.data.message;
								status.style.color = 'green';
								setTimeout(function(){ location.reload(); }, 1500);
							} else {
								status.textContent = r.data.message;
								status.style.color = 'red';
								btn.disabled = false;
							}
						} catch(e) {
							status.textContent = 'Erreur: ' + e.message;
							status.style.color = 'red';
							btn.disabled = false;
						}
					};
					xhr.send('action=al_delete_all_links&nonce=' + encodeURIComponent(nonce));
				});
			})();
			</script>
			<?php
		}

		/* ========================================================
		 * Batch Import Page (AJAX with progress)
		 * ====================================================== */

		public function render_batch_import_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$nonce = wp_create_nonce( 'al_batch_import_nonce' );
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'Import avancé (par lots)', 'annuaire-liens' ); ?></h1>
				<p><?php esc_html_e( 'Importez de gros fichiers CSV avec une barre de progression. Les lignes problématiques seront ignorées et l\'import continuera.', 'annuaire-liens' ); ?></p>

				<div class="card" style="max-width:700px; padding:20px; margin:0;">
					<h2><?php esc_html_e( 'Sélectionnez un fichier CSV', 'annuaire-liens' ); ?></h2>
					<p><code>Titre, Description, URL, Catégories</code><br>
					<small><?php esc_html_e( 'Les catégories hiérarchiques utilisent / (ex: apple/ipad)', 'annuaire-liens' ); ?></small></p>

					<input type="file" id="al-batch-file" accept=".csv" style="margin-bottom:15px;">
					<br>
					<button type="button" id="al-batch-start" class="button button-primary" disabled>
						<?php esc_html_e( 'Lancer l\'import', 'annuaire-liens' ); ?>
					</button>
					<button type="button" id="al-batch-cancel" class="button" style="display:none;">
						<?php esc_html_e( 'Annuler', 'annuaire-liens' ); ?>
					</button>
				</div>

				<!-- Progress -->
				<div id="al-batch-progress" style="display:none; max-width:700px; margin-top:20px;">
					<div class="card" style="padding:20px; margin:0;">
						<h3 id="al-batch-status"><?php esc_html_e( 'Préparation...', 'annuaire-liens' ); ?></h3>
						<div style="background:#e0e0e0; border-radius:4px; overflow:hidden; height:30px; margin-bottom:15px;">
							<div id="al-batch-bar" style="background:#0073aa; height:100%; width:0%; transition:width 0.3s; display:flex; align-items:center; justify-content:center; color:#fff; font-weight:bold; font-size:13px;">
								0%
							</div>
						</div>
						<p>
							<span style="color:green;" id="al-batch-imported">0</span> <?php esc_html_e( 'importés', 'annuaire-liens' ); ?> &bull;
							<span style="color:red;" id="al-batch-errors">0</span> <?php esc_html_e( 'erreurs', 'annuaire-liens' ); ?> &bull;
							<span id="al-batch-total">0</span> <?php esc_html_e( 'total', 'annuaire-liens' ); ?>
						</p>
					</div>

					<!-- Error log -->
					<div id="al-batch-error-log" style="margin-top:15px; display:none;">
						<div class="card" style="padding:20px; margin:0;">
							<h3><?php esc_html_e( 'Lignes en erreur', 'annuaire-liens' ); ?></h3>
							<div style="max-height:300px; overflow-y:auto; font-family:monospace; font-size:12px; background:#f9f9f9; padding:10px; border:1px solid #ddd;">
								<table class="widefat" style="margin:0;">
									<thead>
										<tr>
											<th>#</th>
											<th><?php esc_html_e( 'Titre', 'annuaire-liens' ); ?></th>
											<th><?php esc_html_e( 'Erreur', 'annuaire-liens' ); ?></th>
										</tr>
									</thead>
									<tbody id="al-batch-error-tbody"></tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
			</div>

			<script>
			(function(){
				var fileInput = document.getElementById('al-batch-file');
				var startBtn  = document.getElementById('al-batch-start');
				var cancelBtn = document.getElementById('al-batch-cancel');
				var progressDiv = document.getElementById('al-batch-progress');
				var bar       = document.getElementById('al-batch-bar');
				var statusEl  = document.getElementById('al-batch-status');
				var importedEl= document.getElementById('al-batch-imported');
				var errorsEl  = document.getElementById('al-batch-errors');
				var totalEl   = document.getElementById('al-batch-total');
				var errorLog  = document.getElementById('al-batch-error-log');
				var errorTbody= document.getElementById('al-batch-error-tbody');
				var nonce     = <?php echo wp_json_encode( $nonce ); ?>;
				var cancelled = false;
					var uploadToken = '';

				fileInput.addEventListener('change', function(){
					startBtn.disabled = !fileInput.files.length;
				});

				startBtn.addEventListener('click', function(){
					if (!fileInput.files.length) return;
					cancelled = false;
					startBtn.style.display = 'none';
					cancelBtn.style.display = 'inline-block';
					progressDiv.style.display = 'block';
					errorLog.style.display = 'none';
					errorTbody.innerHTML = '';
					statusEl.textContent = <?php echo wp_json_encode( __( 'Upload du fichier...', 'annuaire-liens' ) ); ?>;
					uploadFile(fileInput.files[0]);
				});

				cancelBtn.addEventListener('click', function(){
					cancelled = true;
					cancelBtn.disabled = true;
					statusEl.textContent = <?php echo wp_json_encode( __( 'Annulation...', 'annuaire-liens' ) ); ?>;
				});

				function uploadFile(file){
					var fd = new FormData();
					fd.append('action', 'al_batch_upload');
					fd.append('nonce', nonce);
					fd.append('csv_file', file);

					var xhr = new XMLHttpRequest();
					xhr.open('POST', ajaxurl);
					xhr.onload = function(){
						try {
								var r = JSON.parse(xhr.responseText);
								if (r.success) {
									uploadToken = r.data.token;
									totalEl.textContent = r.data.total_rows;
									statusEl.textContent = <?php echo wp_json_encode( __( 'Import en cours...', 'annuaire-liens' ) ); ?>;
								processChunk(0, r.data.total_rows, 0, 0);
							} else {
								statusEl.textContent = 'Erreur: ' + r.data.message;
								statusEl.style.color = 'red';
								resetUI();
							}
						} catch(e) {
							statusEl.textContent = 'Erreur: ' + e.message;
							statusEl.style.color = 'red';
							resetUI();
						}
					};
					xhr.onerror = function(){
						statusEl.textContent = <?php echo wp_json_encode( __( 'Erreur de connexion.', 'annuaire-liens' ) ); ?>;
						resetUI();
					};
					xhr.send(fd);
				}

				function processChunk(offset, total, totalImported, totalErrors){
					if (cancelled) {
						statusEl.textContent = <?php echo wp_json_encode( __( 'Import annulé.', 'annuaire-liens' ) ); ?>;
						statusEl.style.color = 'orange';
						resetUI();
						return;
					}

						var fd = new FormData();
						fd.append('action', 'al_batch_import_chunk');
						fd.append('nonce', nonce);
						fd.append('token', uploadToken);
						fd.append('offset', offset);
						fd.append('chunk_size', 50);

					var xhr = new XMLHttpRequest();
					xhr.open('POST', ajaxurl);
					xhr.onload = function(){
						try {
							var r = JSON.parse(xhr.responseText);
							if (!r.success) {
								statusEl.textContent = 'Erreur: ' + r.data.message;
								statusEl.style.color = 'red';
								resetUI();
								return;
							}

							var d = r.data;
							totalImported += d.imported;
							totalErrors += d.failed;

							importedEl.textContent = totalImported;
							errorsEl.textContent = totalErrors;

							// Update bar
							var pct = Math.min(100, Math.round((d.next_offset / total) * 100));
							bar.style.width = pct + '%';
							bar.textContent = pct + '%';

							// Show errors
							if (d.errors && d.errors.length) {
								errorLog.style.display = 'block';
								d.errors.forEach(function(err){
									var tr = document.createElement('tr');
									tr.innerHTML = '<td>' + err.row + '</td><td>' + escHtml(err.title) + '</td><td style="color:red;">' + escHtml(err.message) + '</td>';
									errorTbody.appendChild(tr);
								});
							}

							// Continue or finish
							if (d.done) {
								bar.style.width = '100%';
								bar.textContent = '100%';
								bar.style.background = '#46b450';
								statusEl.textContent = totalImported + <?php echo wp_json_encode( __( ' liens importés avec succès!', 'annuaire-liens' ) ); ?>;
								statusEl.style.color = 'green';
								resetUI();
							} else {
								processChunk(d.next_offset, total, totalImported, totalErrors);
							}
						} catch(e) {
							statusEl.textContent = 'Erreur: ' + e.message;
							statusEl.style.color = 'red';
							resetUI();
						}
					};
					xhr.onerror = function(){
						statusEl.textContent = <?php echo wp_json_encode( __( 'Erreur de connexion. Réessayez.', 'annuaire-liens' ) ); ?>;
						resetUI();
					};
					xhr.send(fd);
				}

				function resetUI(){
					startBtn.style.display = 'inline-block';
					startBtn.disabled = false;
					cancelBtn.style.display = 'none';
					cancelBtn.disabled = false;
				}

				function escHtml(s){
					var d = document.createElement('div');
					d.textContent = s || '';
					return d.innerHTML;
				}
			})();
			</script>
			<?php
		}

		/* ========================================================
		 * AJAX: Upload CSV for batch import
		 * ====================================================== */

		public function ajax_batch_upload() {
			check_ajax_referer( 'al_batch_import_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Permission denied.' ) );
			}

			if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
				wp_send_json_error( array( 'message' => 'No file uploaded.' ) );
			}

			// Validate the uploaded file
			$validator  = new AL_File_Validator();
			$validation = $validator->validate_upload( $_FILES['csv_file'] );
			if ( is_wp_error( $validation ) ) {
				wp_send_json_error( array( 'message' => $validation->get_error_message() ) );
			}

				$dest = $validation['path'];

				if ( ! file_exists( $dest ) ) {
					wp_send_json_error( array( 'message' => 'Failed to save file.' ) );
				}

			// Count rows
			$total = 0;
			$handle = fopen( $dest, 'r' );
			if ( $handle ) {
				while ( fgetcsv( $handle, 0, ',' ) !== false ) {
					$total++;
				}
					fclose( $handle );
				}

				$token = wp_generate_uuid4();
				set_transient(
					'al_batch_import_file_' . $token,
					array(
						'path'    => $dest,
						'user_id' => get_current_user_id(),
						'created' => time(),
					),
					HOUR_IN_SECONDS
				);

				wp_send_json_success( array(
					'token'      => $token,
					'total_rows' => $total,
				) );
			}

		/* ========================================================
		 * AJAX: Process one chunk of CSV rows
		 * ====================================================== */

		public function ajax_batch_import_chunk() {
			check_ajax_referer( 'al_batch_import_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => 'Permission denied.' ) );
			}

				$token      = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
				$offset     = isset( $_POST['offset'] ) ? intval( $_POST['offset'] ) : 0;
				$chunk_size = isset( $_POST['chunk_size'] ) ? intval( $_POST['chunk_size'] ) : 50;
				$chunk_size = max( 1, min( 100, $chunk_size ) );

				$file_data = get_transient( 'al_batch_import_file_' . $token );
				if ( empty( $file_data['path'] ) || (int) $file_data['user_id'] !== get_current_user_id() ) {
					wp_send_json_error( array( 'message' => 'Invalid or expired import token.' ) );
				}

				$file = $file_data['path'];

				if ( ! AL_File_Validator::is_safe_temp_file( $file ) || ! file_exists( $file ) ) {
					wp_send_json_error( array( 'message' => 'File not found.' ) );
				}

			// Optimise
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 120 );
			}
			wp_suspend_cache_addition( true );
			wp_defer_term_counting( true );

			$handle = fopen( $file, 'r' );
			if ( ! $handle ) {
				wp_send_json_error( array( 'message' => 'Cannot open file.' ) );
			}

			// Strip BOM
			$bom = fread( $handle, 3 );
			if ( $bom !== "\xEF\xBB\xBF" ) {
				rewind( $handle );
			}

			// Skip to offset
			$current_row = 0;
			while ( $current_row < $offset && fgetcsv( $handle, 0, ',' ) !== false ) {
				$current_row++;
			}

			// Process chunk
			$imported = 0;
			$failed   = 0;
			$errors   = array();
			$processed = 0;
			$link_validator = new AL_Link_Validator();

			while ( $processed < $chunk_size && ( $row = fgetcsv( $handle, 0, ',' ) ) !== false ) {
				$current_row++;
				$processed++;

				// Need at least 3 columns (title, desc, url)
				if ( count( $row ) < 3 || empty( trim( $row[0] ) ) ) {
					$failed++;
					$errors[] = array(
						'row'     => $current_row,
						'title'   => isset( $row[0] ) ? mb_substr( trim( $row[0] ), 0, 50 ) : '(vide)',
						'message' => __( 'Ligne invalide ou titre vide.', 'annuaire-liens' ),
					);
					continue;
				}

				$title   = sanitize_text_field( trim( $row[0] ) );
				$content = sanitize_textarea_field( trim( $row[1] ) );
				$url     = trim( $row[2] );
				$cats    = isset( $row[3] ) ? trim( $row[3] ) : '';

				// Validate URL
				$validated_url = $link_validator->validate( $url );
				if ( is_wp_error( $validated_url ) ) {
					$failed++;
					$errors[] = array(
						'row'     => $current_row,
						'title'   => mb_substr( $title, 0, 50 ),
						'message' => $validated_url->get_error_message(),
					);
					continue;
				}

				// Create post
				$post_id = wp_insert_post( array(
					'post_title'   => $title,
					'post_content' => $content,
					'post_status'  => 'publish',
					'post_type'    => 'dynamic_link',
				) );

				if ( is_wp_error( $post_id ) ) {
					$failed++;
					$errors[] = array(
						'row'     => $current_row,
						'title'   => mb_substr( $title, 0, 50 ),
						'message' => $post_id->get_error_message(),
					);
					continue;
				}

				// Save URL
				update_post_meta( $post_id, '_link_url', $validated_url );

				// Assign hierarchical categories
				if ( ! empty( $cats ) ) {
					$this->assign_hierarchical_categories( $post_id, $cats );
				}

				$imported++;
			}

			$done = fgetcsv( $handle, 0, ',' ) === false;
			fclose( $handle );

			wp_defer_term_counting( false );
			wp_suspend_cache_addition( false );

			// Cleanup temp file when done
				if ( $done && file_exists( $file ) ) {
					AL_File_Validator::cleanup_temp_file( $file );
					delete_transient( 'al_batch_import_file_' . $token );
				}

			wp_send_json_success( array(
				'imported'    => $imported,
				'failed'      => $failed,
				'errors'      => $errors,
				'next_offset' => $offset + $processed,
				'done'        => $done,
			) );
		}

		/* ========================================================
		 * Hierarchical Category Assignment (apple/ipad → parent/child)
		 * ====================================================== */

		private function assign_hierarchical_categories( $post_id, $categories_str ) {
			$cat_paths = array_map( 'trim', explode( ',', $categories_str ) );
			$term_ids  = array();

			foreach ( $cat_paths as $cat_path ) {
				if ( empty( $cat_path ) ) {
					continue;
				}

				$parts     = array_map( 'trim', explode( '/', $cat_path ) );
				$parent_id = 0;

				foreach ( $parts as $cat_name ) {
					$cat_name = html_entity_decode( trim( $cat_name ), ENT_QUOTES, 'UTF-8' );
					if ( empty( $cat_name ) ) {
						continue;
					}

					// Look for existing term with this parent
					$existing = get_term_by( 'name', $cat_name, 'category' );

					if ( $existing && (int) $existing->parent === $parent_id ) {
						$parent_id = (int) $existing->term_id;
					} else {
						// Check if term exists with correct parent specifically
						$found = get_terms( array(
							'taxonomy'   => 'category',
							'name'       => $cat_name,
							'parent'     => $parent_id,
							'hide_empty' => false,
							'number'     => 1,
						) );

						if ( ! empty( $found ) && ! is_wp_error( $found ) ) {
							$parent_id = (int) $found[0]->term_id;
						} else {
							// Create it
							$result = wp_insert_term( $cat_name, 'category', array( 'parent' => $parent_id ) );
							if ( ! is_wp_error( $result ) ) {
								$parent_id = (int) $result['term_id'];
							}
						}
					}
				}

				if ( $parent_id > 0 ) {
					$term_ids[] = $parent_id;
				}
			}

			if ( ! empty( $term_ids ) ) {
				wp_set_object_terms( $post_id, $term_ids, 'category' );
			}
		}

		/* ========================================================
		 * Classic CSV Import Handler
		 * ====================================================== */

		public function handle_import_csv() {
			if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['al_import_csv_nonce'] ) || ! wp_verify_nonce( $_POST['al_import_csv_nonce'], 'al_import_csv_action' ) ) {
				wp_die( __( 'Action non autorisée.', 'annuaire-liens' ) );
			}

			if ( empty( $_FILES['al_csv_file']['tmp_name'] ) ) {
				wp_redirect( admin_url( 'edit.php?post_type=dynamic_link&page=al-import-export&error=missing_file' ) );
				exit;
			}

			// Validate the uploaded file
			$validator  = new AL_File_Validator();
			$validation = $validator->validate_upload( $_FILES['al_csv_file'] );
			if ( is_wp_error( $validation ) ) {
				wp_die( $validation->get_error_message() );
			}

				$file = $validation['path'];

			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 0 );
			}
			wp_suspend_cache_addition( true );
			wp_defer_term_counting( true );
			wp_defer_comment_counting( true );

			$parser         = new AL_CSV_Parser( $file );
			$link_validator = new AL_Link_Validator();
			$importer       = new AL_CSV_Importer( $parser, $link_validator );
			$result         = $importer->import();

			wp_defer_term_counting( false );
			wp_defer_comment_counting( false );
			wp_suspend_cache_addition( false );

			if ( is_wp_error( $result ) ) {
				wp_die( $result->get_error_message() );
			}

			$imported = $result['imported'];
			$deleted  = $result['deleted'];

			if ( file_exists( $file ) ) {
				AL_File_Validator::cleanup_temp_file( $file );
			}

			wp_redirect( admin_url( 'edit.php?post_type=dynamic_link&page=al-import-export&imported=' . $imported . '&deleted=' . $deleted ) );
			exit;
		}

		/* ========================================================
		 * CSV Export Handler
		 * ====================================================== */

		public function handle_export_csv() {
			if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['al_export_csv_nonce'] ) || ! wp_verify_nonce( $_POST['al_export_csv_nonce'], 'al_export_csv_action' ) ) {
				wp_die( __( 'Action non autorisée.', 'annuaire-liens' ) );
			}

			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="annuaire-liens-export-' . date( 'Y-m-d' ) . '.csv"' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );

			$exporter = new AL_CSV_Exporter( 500 );
			$exporter->export();
			exit;
		}

		/* ========================================================
		 * AJAX: Delete All Links
		 * ====================================================== */

		public function ajax_delete_all_links() {
			if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'al_delete_all_links_nonce' ) ) {
				wp_send_json_error( array( 'message' => __( 'Vérification de sécurité échouée.', 'annuaire-liens' ) ) );
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Permission refusée.', 'annuaire-liens' ) ) );
			}

			$links = get_posts( array(
				'post_type'      => 'dynamic_link',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			) );

			if ( empty( $links ) ) {
				wp_send_json_error( array( 'message' => __( 'Aucun lien à supprimer.', 'annuaire-liens' ) ) );
			}

			$count = 0;
			foreach ( $links as $id ) {
				if ( wp_delete_post( $id, true ) ) {
					$count++;
				}
			}

			wp_send_json_success( array(
				'message' => sprintf( __( '%d liens supprimés.', 'annuaire-liens' ), $count ),
			) );
		}

	} // end class Annuaire_Liens

	new Annuaire_Liens();

} // end if class_exists
