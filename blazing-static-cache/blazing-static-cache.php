<?php
/**
 * Plugin Name: Blazing Static Cache for WooCommerce + CartFlows
 * Plugin URI: https://yourdomain.com/blazing-static-cache
 * Description: Convert WordPress site to blazing fast static files while maintaining full WooCommerce and CartFlows compatibility.
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourdomain.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: blazing-static-cache
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * WC requires at least: 4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('BLAZING_CACHE_VERSION', '1.0.0');
define('BLAZING_CACHE_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BLAZING_CACHE_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BLAZING_CACHE_CACHE_DIR', WP_CONTENT_DIR . '/blazing-cache/');
define('BLAZING_CACHE_LOGS_DIR', BLAZING_CACHE_PLUGIN_DIR . 'logs/');

// Include required files
require_once BLAZING_CACHE_PLUGIN_DIR . 'includes/class-cache-generator.php';
require_once BLAZING_CACHE_PLUGIN_DIR . 'includes/class-compatibility.php';
require_once BLAZING_CACHE_PLUGIN_DIR . 'includes/class-request-handler.php';
require_once BLAZING_CACHE_PLUGIN_DIR . 'includes/class-admin-settings.php';
require_once BLAZING_CACHE_PLUGIN_DIR . 'includes/class-cache-manager.php';

/**
 * Main plugin class
 */
class Blazing_Static_Cache {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
        $this->check_requirements();
    }
    
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        add_action('init', array($this, 'init'));
        add_action('admin_init', array($this, 'admin_init'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        
        // Cache regeneration hooks
        add_action('save_post', array($this, 'regenerate_on_post_update'), 10, 2);
        add_action('woocommerce_product_set_stock', array($this, 'regenerate_on_product_update'), 10, 2);
        add_action('woocommerce_variation_set_stock', array($this, 'regenerate_on_product_update'), 10, 2);
    }
    
    public function check_requirements() {
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            add_action('admin_notices', array($this, 'php_version_notice'));
        }
        
        if (class_exists('WooCommerce') && version_compare(WC_VERSION, '4.0', '<')) {
            add_action('admin_notices', array($this, 'woocommerce_version_notice'));
        }
        
        if (class_exists('CartFlows_Loader') && defined('CARTFLOWS_VERSION') && version_compare(CARTFLOWS_VERSION, '1.6', '<')) {
            add_action('admin_notices', array($this, 'cartflows_version_notice'));
        }
    }
    
    public function activate() {
        // Create cache directory
        if (!file_exists(BLAZING_CACHE_CACHE_DIR)) {
            wp_mkdir_p(BLAZING_CACHE_CACHE_DIR);
        }
        
        // Create logs directory
        if (!file_exists(BLAZING_CACHE_LOGS_DIR)) {
            wp_mkdir_p(BLAZING_CACHE_LOGS_DIR);
        }
        
        // Set default options
        add_option('blazing_cache_enabled', true);
        add_option('blazing_cache_expiration', 3600); // 1 hour default
        add_option('blazing_cache_debug_mode', false);
        add_option('blazing_cache_auto_regenerate', true);
        add_option('blazing_cache_woo_products', true);
        add_option('blazing_cache_woo_shop', true);
        add_option('blazing_cache_woo_cart', false);
        add_option('blazing_cache_woo_exclude_on_cart_activity', true);
        add_option('blazing_cache_cartflows_exclude', true);
        add_option('blazing_cache_cartflows_upsell_downsell', true);
        add_option('blazing_cache_cartflows_preserve_session', true);
        
        // Schedule cache cleanup
        if (!wp_next_scheduled('blazing_cache_cleanup')) {
            wp_schedule_event(time(), 'daily', 'blazing_cache_cleanup');
        }
        
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        // Clear scheduled events
        wp_clear_scheduled_hook('blazing_cache_cleanup');
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    public function init() {
        load_plugin_textdomain('blazing-static-cache', false, dirname(plugin_basename(__FILE__)) . '/languages');
        
        // Initialize components
        Blazing_Cache_Generator::get_instance();
        Blazing_Compatibility::get_instance();
        Blazing_Request_Handler::get_instance();
        Blazing_Cache_Manager::get_instance();
    }
    
    public function admin_init() {
        Blazing_Admin_Settings::get_instance();
    }
    
    public function add_admin_menu() {
        add_menu_page(
            __('Blazing Cache', 'blazing-static-cache'),
            __('Blazing Cache', 'blazing-static-cache'),
            'manage_options',
            'blazing-cache',
            array($this, 'render_admin_page'),
            'dashicons-performance',
            100
        );
        
        add_submenu_page(
            'blazing-cache',
            __('Settings', 'blazing-static-cache'),
            __('Settings', 'blazing-static-cache'),
            'manage_options',
            'blazing-cache',
            array($this, 'render_admin_page')
        );
        
        add_submenu_page(
            'blazing-cache',
            __('Performance Dashboard', 'blazing-static-cache'),
            __('Performance Dashboard', 'blazing-static-cache'),
            'manage_options',
            'blazing-cache-dashboard',
            array($this, 'render_dashboard_page')
        );
    }
    
    public function render_admin_page() {
        include BLAZING_CACHE_PLUGIN_DIR . 'admin/admin-settings.php';
    }
    
    public function render_dashboard_page() {
        include BLAZING_CACHE_PLUGIN_DIR . 'admin/admin-dashboard.php';
    }
    
    public function enqueue_assets() {
        wp_enqueue_style('blazing-cache-frontend', BLAZING_CACHE_PLUGIN_URL . 'assets/css/frontend.css', array(), BLAZING_CACHE_VERSION);
    }
    
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'blazing-cache') === false) {
            return;
        }
        
        wp_enqueue_style('blazing-cache-admin', BLAZING_CACHE_PLUGIN_URL . 'assets/css/admin.css', array(), BLAZING_CACHE_VERSION);
        wp_enqueue_script('blazing-cache-admin', BLAZING_CACHE_PLUGIN_URL . 'assets/js/admin.js', array('jquery'), BLAZING_CACHE_VERSION, true);
        
        wp_localize_script('blazing-cache-admin', 'blazingCacheAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('blazing_cache_admin_nonce'),
            'strings' => array(
                'confirmClearCache' => __('Are you sure you want to clear all cache files?', 'blazing-static-cache'),
                'clearingCache' => __('Clearing cache...', 'blazing-static-cache'),
                'cacheCleared' => __('Cache cleared successfully!', 'blazing-static-cache'),
                'errorClearingCache' => __('Error clearing cache.', 'blazing-static-cache'),
            )
        ));
    }
    
    public function regenerate_on_post_update($post_id, $post) {
        if (!get_option('blazing_cache_auto_regenerate', true)) {
            return;
        }
        
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        Blazing_Cache_Manager::get_instance()->regenerate_related_cache($post_id);
    }
    
    public function regenerate_on_product_update($product, $quantity = null) {
        if (!get_option('blazing_cache_auto_regenerate', true)) {
            return;
        }
        
        if (is_numeric($product)) {
            $product_id = $product;
        } else {
            $product_id = $product->get_id();
        }
        
        Blazing_Cache_Manager::get_instance()->regenerate_related_cache($product_id);
    }
    
    public function php_version_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php _e('Blazing Static Cache requires PHP 7.4 or higher. Please upgrade your PHP version.', 'blazing-static-cache'); ?></p>
        </div>
        <?php
    }
    
    public function woocommerce_version_notice() {
        ?>
        <div class="notice notice-warning">
            <p><?php _e('Blazing Static Cache works best with WooCommerce 4.0 or higher. Some features may not work correctly.', 'blazing-static-cache'); ?></p>
        </div>
        <?php
    }
    
    public function cartflows_version_notice() {
        ?>
        <div class="notice notice-warning">
            <p><?php _e('Blazing Static Cache works best with CartFlows 1.6 or higher. Some features may not work correctly.', 'blazing-static-cache'); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
function blazing_static_cache_init() {
    return Blazing_Static_Cache::get_instance();
}
add_action('plugins_loaded', 'blazing_static_cache_init');
