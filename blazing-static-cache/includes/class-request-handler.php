<?php
/**
 * Request Handler Class
 * Intercepts requests and serves static cache files
 */

if (!defined('ABSPATH')) {
    exit;
}

class Blazing_Request_Handler {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Hook early to intercept requests
        add_action('init', array($this, 'handle_request'), 1);
        
        // Handle AJAX requests for cache operations
        add_action('wp_ajax_blazing_cache_clear', array($this, 'ajax_clear_cache'));
        add_action('wp_ajax_blazing_cache_regenerate', array($this, 'ajax_regenerate_cache'));
        add_action('wp_ajax_nopriv_blazing_cache_serve', array($this, 'serve_cache'));
    }
    
    /**
     * Main request handler - serve static cache if available
     */
    public function handle_request() {
        // Don't cache admin requests
        if (is_admin()) {
            return;
        }
        
        // Don't cache if caching is disabled
        if (!get_option('blazing_cache_enabled', true)) {
            return;
        }
        
        // Don't cache logged-in users (optional, can be configured)
        if (is_user_logged_in() && apply_filters('blazing_cache_skip_logged_in', true)) {
            return;
        }
        
        // Don't cache certain request types
        if ($this->should_skip_cache()) {
            return;
        }
        
        // Try to serve cached file
        $this->serve_cache();
    }
    
    /**
     * Check if current request should skip cache
     */
    private function should_skip_cache() {
        // Skip for POST requests
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return true;
        }
        
        // Skip for preview requests
        if (isset($_GET['preview']) || isset($_GET['preview_id'])) {
            return true;
        }
        
        // Skip for feed requests
        if (is_feed()) {
            return true;
        }
        
        // Skip for search results
        if (is_search()) {
            return true;
        }
        
        // Skip for pagination (optional)
        if (apply_filters('blazing_cache_skip_pagination', false) && 
            (get_query_var('paged') && get_query_var('paged') > 1)) {
            return true;
        }
        
        // Skip if cache bypass parameter is present
        if (isset($_GET['bypass-cache']) || isset($_GET['no-cache'])) {
            return true;
        }
        
        // Skip WooCommerce dynamic pages
        if (class_exists('WooCommerce')) {
            // Skip cart/checkout/my-account
            if (is_cart() || is_checkout() || is_account_page()) {
                return true;
            }
            
            // Skip if user has items in cart
            if (get_option('blazing_cache_woo_exclude_on_cart_activity', true)) {
                if (WC()->cart && WC()->cart->get_cart_contents_count() > 0) {
                    return true;
                }
            }
        }
        
        // Skip CartFlows pages
        if (get_option('blazing_cache_cartflows_exclude', true) && 
            function_exists('cartflows_get_store')) {
            if ($this->is_cartflows_page()) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Serve static cache file if available
     */
    public function serve_cache() {
        $cache_file = $this->get_cache_file_for_current_request();
        
        if (!$cache_file) {
            return;
        }
        
        if (!file_exists($cache_file)) {
            return;
        }
        
        // Check if cache is expired
        $meta_file = $cache_file . '.meta';
        if (file_exists($meta_file)) {
            $meta = json_decode(file_get_contents($meta_file), true);
            
            if ($meta && isset($meta['expires_at']) && time() > $meta['expires_at']) {
                // Cache expired, don't serve
                $this->log('Cache expired for: ' . $cache_file);
                return;
            }
        }
        
        // Serve the cached file
        $this->output_cached_file($cache_file);
    }
    
    /**
     * Get cache file path for current request
     */
    private function get_cache_file_for_current_request() {
        $url = $this->get_current_url();
        
        $parsed = parse_url($url);
        
        if (!isset($parsed['host']) || !isset($parsed['path'])) {
            return false;
        }
        
        $base_dir = BLAZING_CACHE_CACHE_DIR . sanitize_file_name($parsed['host']);
        
        // Handle path
        $path = rtrim($parsed['path'], '/');
        if (empty($path)) {
            $path = 'index';
        } else {
            $path = trim($path, '/');
            $path = str_replace('/', '-', $path);
        }
        
        // Handle query parameters
        $cache_key = $path;
        if (isset($parsed['query']) && !empty($parsed['query'])) {
            $cache_key .= '--' . md5($parsed['query']);
        }
        
        $cache_file = $base_dir . '/' . sanitize_file_name($cache_key) . '.html';
        
        if (file_exists($cache_file)) {
            return $cache_file;
        }
        
        return false;
    }
    
    /**
     * Output cached file with proper headers
     */
    private function output_cached_file($cache_file) {
        // Get file modification time
        $file_mtime = filemtime($cache_file);
        
        // Set headers
        header('Content-Type: text/html; charset=utf-8');
        header('X-Cache: HIT');
        header('X-Cache-Generator: BlazingStaticCache/' . BLAZING_CACHE_VERSION);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $file_mtime) . ' GMT');
        
        // Enable gzip compression if supported
        if (strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false) {
            header('Content-Encoding: gzip');
            
            // Check if gzipped version exists or create it
            $gz_file = $cache_file . '.gz';
            
            if (!file_exists($gz_file)) {
                // Create gzipped version
                $content = file_get_contents($cache_file);
                $gz_content = gzencode($content, 9);
                
                if ($gz_content !== false) {
                    file_put_contents($gz_file, $gz_content, LOCK_EX);
                    chmod($gz_file, 0644);
                }
                
                echo $content;
            } else {
                readfile($gz_file);
            }
        } else {
            readfile($cache_file);
        }
        
        // Stop WordPress from loading
        exit;
    }
    
    /**
     * Get current URL
     */
    private function get_current_url() {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || 
                    (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
        
        $host = $_SERVER['HTTP_HOST'];
        $uri = $_SERVER['REQUEST_URI'];
        
        return $protocol . $host . $uri;
    }
    
    /**
     * Check if current page is a CartFlows page
     */
    private function is_cartflows_page() {
        if (!function_exists('cartflows_get_store')) {
            return false;
        }
        
        $current_url = $this->get_current_url();
        $flows = cartflows_get_store()->get_flows();
        
        foreach ($flows as $flow) {
            $steps = cartflows_get_store()->get_steps($flow->ID);
            
            foreach ($steps as $step) {
                $step_url = get_permalink($step->ID);
                if ($step_url && strpos($current_url, $step_url) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * AJAX handler for clearing cache
     */
    public function ajax_clear_cache() {
        // Verify nonce
        check_ajax_referer('blazing_cache_admin_nonce', 'nonce');
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'blazing-static-cache')));
        }
        
        // Clear cache
        $count = Blazing_Cache_Generator::get_instance()->clear_all_cache();
        
        wp_send_json_success(array(
            'message' => sprintf(__('Cleared %d cache files', 'blazing-static-cache'), $count),
            'count' => $count,
        ));
    }
    
    /**
     * AJAX handler for regenerating cache
     */
    public function ajax_regenerate_cache() {
        // Verify nonce
        check_ajax_referer('blazing_cache_admin_nonce', 'nonce');
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'blazing-static-cache')));
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(array('message' => __('Invalid post ID', 'blazing-static-cache')));
        }
        
        $url = get_permalink($post_id);
        
        if (!$url) {
            wp_send_json_error(array('message' => __('Could not get URL for post', 'blazing-static-cache')));
        }
        
        // Regenerate cache
        $result = Blazing_Cache_Generator::get_instance()->generate_cache($url, $post_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Cache regenerated successfully', 'blazing-static-cache')));
        } else {
            wp_send_json_error(array('message' => __('Failed to regenerate cache', 'blazing-static-cache')));
        }
    }
    
    /**
     * Log message
     */
    private function log($message) {
        if (!get_option('blazing_cache_debug_mode', false)) {
            return;
        }
        
        $timestamp = current_time('mysql');
        $log_entry = "[$timestamp] $message\n";
        
        $log_file = BLAZING_CACHE_LOGS_DIR . 'request-handler.log';
        file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }
}
