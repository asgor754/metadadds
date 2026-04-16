<?php
/**
 * Admin Settings Class
 * Handles plugin settings and admin interface
 */

if (!defined('ABSPATH')) {
    exit;
}

class Blazing_Admin_Settings {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'handle_form_submissions'));
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        // General settings section
        register_setting('blazing_cache_general', 'blazing_cache_enabled', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        register_setting('blazing_cache_general', 'blazing_cache_expiration', array(
            'type' => 'integer',
            'sanitize_callback' => 'absint',
            'default' => 3600,
        ));
        
        register_setting('blazing_cache_general', 'blazing_cache_debug_mode', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => false,
        ));
        
        register_setting('blazing_cache_general', 'blazing_cache_auto_regenerate', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        // WooCommerce settings section
        register_setting('blazing_cache_woocommerce', 'blazing_cache_woo_products', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        register_setting('blazing_cache_woocommerce', 'blazing_cache_woo_shop', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        register_setting('blazing_cache_woocommerce', 'blazing_cache_woo_cart', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => false,
        ));
        
        register_setting('blazing_cache_woocommerce', 'blazing_cache_woo_exclude_on_cart_activity', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        // CartFlows settings section
        register_setting('blazing_cache_cartflows', 'blazing_cache_cartflows_exclude', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        register_setting('blazing_cache_cartflows', 'blazing_cache_cartflows_upsell_downsell', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
        
        register_setting('blazing_cache_cartflows', 'blazing_cache_cartflows_preserve_session', array(
            'type' => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'default' => true,
        ));
    }
    
    /**
     * Handle form submissions
     */
    public function handle_form_submissions() {
        // Handle cache clear
        if (isset($_POST['blazing_cache_action']) && $_POST['blazing_cache_action'] === 'clear_cache') {
            check_admin_referer('blazing_cache_clear_nonce');
            
            if (current_user_can('manage_options')) {
                $count = Blazing_Cache_Generator::get_instance()->clear_all_cache();
                
                set_transient('blazing_cache_admin_notice', array(
                    'type' => 'success',
                    'message' => sprintf(__('Cleared %d cache files successfully.', 'blazing-static-cache'), $count),
                ), 30);
                
                wp_redirect(admin_url('admin.php?page=blazing-cache'));
                exit;
            }
        }
        
        // Handle cache regeneration
        if (isset($_POST['blazing_cache_action']) && $_POST['blazing_cache_action'] === 'regenerate_all') {
            check_admin_referer('blazing_cache_regenerate_nonce');
            
            if (current_user_can('manage_options')) {
                $count = Blazing_Cache_Manager::get_instance()->regenerate_all_cache();
                
                set_transient('blazing_cache_admin_notice', array(
                    'type' => 'success',
                    'message' => sprintf(__('Regenerated cache for %d pages.', 'blazing-static-cache'), $count),
                ), 30);
                
                wp_redirect(admin_url('admin.php?page=blazing-cache'));
                exit;
            }
        }
        
        // Handle preload URLs
        if (isset($_POST['blazing_cache_action']) && $_POST['blazing_cache_action'] === 'preload_urls') {
            check_admin_referer('blazing_cache_preload_nonce');
            
            if (current_user_can('manage_options') && isset($_POST['blazing_preload_urls'])) {
                $urls = array_filter(array_map('trim', explode("\n", sanitize_textarea_field($_POST['blazing_preload_urls']))));
                
                if (!empty($urls)) {
                    $count = Blazing_Cache_Manager::get_instance()->preload_cache($urls);
                    
                    set_transient('blazing_cache_admin_notice', array(
                        'type' => 'success',
                        'message' => sprintf(__('Preloaded %d URLs successfully.', 'blazing-static-cache'), $count),
                    ), 30);
                } else {
                    set_transient('blazing_cache_admin_notice', array(
                        'type' => 'error',
                        'message' => __('No valid URLs provided.', 'blazing-static-cache'),
                    ), 30);
                }
                
                wp_redirect(admin_url('admin.php?page=blazing-cache'));
                exit;
            }
        }
    }
    
    /**
     * Get all settings grouped by section
     */
    public function get_settings_sections() {
        $sections = array(
            'general' => array(
                'title' => __('General Settings', 'blazing-static-cache'),
                'fields' => array(
                    array(
                        'id' => 'blazing_cache_enabled',
                        'title' => __('Enable Static Caching', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Enable or disable static file caching', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_expiration',
                        'title' => __('Cache Expiration', 'blazing-static-cache'),
                        'type' => 'select',
                        'options' => array(
                            1800 => __('30 minutes', 'blazing-static-cache'),
                            3600 => __('1 hour', 'blazing-static-cache'),
                            7200 => __('2 hours', 'blazing-static-cache'),
                            21600 => __('6 hours', 'blazing-static-cache'),
                            43200 => __('12 hours', 'blazing-static-cache'),
                            86400 => __('1 day', 'blazing-static-cache'),
                            604800 => __('7 days', 'blazing-static-cache'),
                        ),
                        'description' => __('How long to keep cached files before expiration', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_debug_mode',
                        'title' => __('Debug Mode', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Enable debug logging for troubleshooting', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_auto_regenerate',
                        'title' => __('Auto Regenerate', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Automatically regenerate cache when content is updated', 'blazing-static-cache'),
                    ),
                ),
            ),
            'woocommerce' => array(
                'title' => __('WooCommerce Settings', 'blazing-static-cache'),
                'fields' => array(
                    array(
                        'id' => 'blazing_cache_woo_products',
                        'title' => __('Cache Product Pages', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Cache individual product pages', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_woo_shop',
                        'title' => __('Cache Shop Pages', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Cache main shop and category pages', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_woo_cart',
                        'title' => __('Cache Cart Pages', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Cache cart overview pages (not recommended)', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_woo_exclude_on_cart_activity',
                        'title' => __('Exclude on Cart Activity', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Don\'t cache pages when user has items in cart', 'blazing-static-cache'),
                    ),
                ),
            ),
            'cartflows' => array(
                'title' => __('CartFlows Settings', 'blazing-static-cache'),
                'fields' => array(
                    array(
                        'id' => 'blazing_cache_cartflows_exclude',
                        'title' => __('Exclude Funnel Pages', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Never cache CartFlows funnel steps', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_cartflows_upsell_downsell',
                        'title' => __('Exclude Upsell/Downsell', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Don\'t cache upsell and downsell pages', 'blazing-static-cache'),
                    ),
                    array(
                        'id' => 'blazing_cache_cartflows_preserve_session',
                        'title' => __('Preserve Session Data', 'blazing-static-cache'),
                        'type' => 'checkbox',
                        'description' => __('Maintain user funnel session data', 'blazing-static-cache'),
                    ),
                ),
            ),
        );
        
        return $sections;
    }
}
