<?php
/**
 * Plugin Name: SniffPress
 * Plugin URI: https://wpwebguru.com/sniffpress
 * Description: Sniff out code across your WordPress site. Powerful search for themes and plugins.
 * Version: 1.1
 * Author: WpWebGuru
 * Author URI: https://wpwebguru.com
 * Text Domain: sniffpress
 * Domain Path: /languages
 * License: GPLv2
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

defined('ABSPATH') or die('No script kiddies please!');

define( 'SNIFFP_VERSION', '1.1' );
define( 'SNIFFP_PLUGIN_FILE', __FILE__ );
define( 'SNIFFP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SNIFFP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Add action links to plugin list
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'sniffp_add_action_links');

/**
 * Add custom action links to plugin list
 * 
 * @param array $links Existing action links
 * @return array Modified action links
 */
function sniffp_add_action_links($links) {
    $additional_links = array(
        // Link to the search tool
        '<a href="' . admin_url('admin.php?page=sniffpress') . '">' . esc_html('Start Searching', 'sniffpress') . '</a>',
        
        // Link to plugin site
        // '<a href="https://wpwebguru.com/sniffpress" target="_blank" rel="noopener noreferrer">' . esc_html('Plugin Site', 'sniffpress') . '</a>',
    );
    
    return array_merge($links, $additional_links);
}

// Load the necessary files
require_once plugin_dir_path(__FILE__) . 'includes/class-sniffpress-search.php';
require_once plugin_dir_path(__FILE__) . 'admin/class-sniffpress-admin.php';

// Initialize the plugin
function sniffp_init() {
    // Initialize search functionality
    Sniffp_Search::init();
    
    // Initialize admin interface if in admin area
    if (is_admin()) {
        new Sniffp_Admin();
    }
}
add_action('plugins_loaded', 'sniffp_init');