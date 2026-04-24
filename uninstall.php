<?php
/**
 * Uninstall handler for Annuaire de liens
 *
 * Cleanup when plugin is deleted from WordPress.
 *
 * @package Annuaire_Liens
 * @since 2.0
 */

// If uninstall not called from WordPress, die
if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

// Safety check: ensure we're being called from WordPress
if (!function_exists('wp_delete_post')) {
	return;
}

// Check if user wants to delete data on uninstall
$delete_data_option = get_option('al_delete_data_on_uninstall');
$should_delete = $delete_data_option === 'yes';

if ($should_delete) {
	global $wpdb;

	// 1. Delete all posts of type 'dynamic_link'
	$posts = get_posts(array(
		'post_type'      => 'dynamic_link',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	));

	foreach ($posts as $post_id) {
		wp_delete_post($post_id, true); // Force delete (skip trash)
	}

	// 2. Delete all post meta for deleted posts (if any lingering)
	$wpdb->query(
		"DELETE FROM {$wpdb->postmeta} WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})"
	);

	// 3. Delete log files
	$upload_dir = wp_upload_dir();
	$log_dir = $upload_dir['basedir'] . '/annuaire-liens-logs';

	if (is_dir($log_dir)) {
		$files = glob($log_dir . '/*');
		foreach ($files as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		rmdir($log_dir);
	}

	// 4. Delete all plugin options
	delete_option('al_delete_data_on_uninstall');
}

// Cleanup transients regardless
global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_al_import_%' OR option_name LIKE '_transient_timeout_al_import_%' OR option_name LIKE '_transient_al_import_attempts_%' OR option_name LIKE '_transient_timeout_al_import_attempts_%'"
);
