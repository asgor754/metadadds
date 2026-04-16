<?php
/**
 * Cache Generator Class
 * Handles static file generation and management
 */

if (!defined('ABSPATH')) {
    exit;
}

class Blazing_Cache_Generator {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('blazing_cache_generate', array($this, 'generate_cache'), 10, 2);
        add_action('blazing_cache_cleanup', array($this, 'cleanup_expired_cache'));
    }
    
    /**
     * Generate static cache for a URL
     */
    public function generate_cache($url, $post_id = null) {
        if (!get_option('blazing_cache_enabled', true)) {
            return false;
        }
        
        // Validate URL
        $url = esc_url_raw($url);
        if (!$url) {
            $this->log('Invalid URL provided for cache generation');
            return false;
        }
        
        // Check if page should be cached
        if (!$this->should_cache_url($url, $post_id)) {
            $this->log('URL excluded from caching: ' . $url);
            return false;
        }
        
        // Get cache file path
        $cache_file = $this->get_cache_file_path($url);
        if (!$cache_file) {
            $this->log('Could not generate cache file path for: ' . $url);
            return false;
        }
        
        // Fetch page content
        $content = $this->fetch_page_content($url);
        if (!$content) {
            $this->log('Failed to fetch content for: ' . $url);
            return false;
        }
        
        // Optimize content
        $content = $this->optimize_content($content);
        
        // Write cache file
        if ($this->write_cache_file($cache_file, $content)) {
            $this->log('Cache generated successfully: ' . $cache_file);
            
            // Update cache metadata
            $this->update_cache_meta($cache_file, $post_id);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Check if URL should be cached
     */
    private function should_cache_url($url, $post_id = null) {
        // Don't cache admin URLs
        if (strpos($url, admin_url()) !== false) {
            return false;
        }
        
        // Don't cache login/register pages
        if (strpos($url, wp_login_url()) !== false || strpos($url, wp_registration_url()) !== false) {
            return false;
        }
        
        // Check WooCommerce specific exclusions
        if (class_exists('WooCommerce')) {
            // Don't cache cart/checkout/my-account by default
            $woo_pages = array(
                wc_get_page_permalink('cart'),
                wc_get_page_permalink('checkout'),
                wc_get_page_permalink('myaccount'),
            );
            
            foreach ($woo_pages as $woo_page) {
                if ($woo_page && strpos($url, $woo_page) !== false) {
                    if (!get_option('blazing_cache_woo_cart', false)) {
                        return false;
                    }
                }
            }
            
            // Check cart activity
            if (get_option('blazing_cache_woo_exclude_on_cart_activity', true)) {
                if (WC()->cart && WC()->cart->get_cart_contents_count() > 0) {
                    return false;
                }
            }
        }
        
        // Check CartFlows exclusions
        if (get_option('blazing_cache_cartflows_exclude', true) && function_exists('cartflows_get_store')) {
            if ($this->is_cartflows_page($url)) {
                return false;
            }
        }
        
        // Check if post exists and is published
        if ($post_id) {
            $post = get_post($post_id);
            if (!$post || $post->post_status !== 'publish') {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Check if URL is a CartFlows page
     */
    private function is_cartflows_page($url) {
        if (!function_exists('cartflows_get_store')) {
            return false;
        }
        
        // Get all CartFlows flows
        $flows = cartflows_get_store()->get_flows();
        
        foreach ($flows as $flow) {
            $steps = cartflows_get_store()->get_steps($flow->ID);
            
            foreach ($steps as $step) {
                $step_url = get_permalink($step->ID);
                if ($step_url && strpos($url, $step_url) !== false) {
                    // Check if upsell/downsell exclusion is enabled
                    if (in_array($step->step_type, array('upsell', 'downsell')) && 
                        get_option('blazing_cache_cartflows_upsell_downsell', true)) {
                        return true;
                    }
                    
                    if (get_option('blazing_cache_cartflows_exclude', true)) {
                        return true;
                    }
                }
            }
        }
        
        return false;
    }
    
    /**
     * Get cache file path for URL
     */
    private function get_cache_file_path($url) {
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
        
        // Create directory if needed
        $cache_dir = dirname($cache_file);
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
        }
        
        return $cache_file;
    }
    
    /**
     * Fetch page content via HTTP request
     */
    private function fetch_page_content($url) {
        $args = array(
            'timeout' => 30,
            'redirection' => 5,
            'user-agent' => 'BlazingStaticCache/' . BLAZING_CACHE_VERSION,
            'sslverify' => false,
        );
        
        $response = wp_remote_get($url, $args);
        
        if (is_wp_error($response)) {
            $this->log('Error fetching URL: ' . $response->get_error_message());
            return false;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            $this->log('Non-200 response code: ' . $status_code . ' for URL: ' . $url);
            return false;
        }
        
        return wp_remote_retrieve_body($response);
    }
    
    /**
     * Optimize HTML content
     */
    private function optimize_content($content) {
        // Remove comments (optional, can be disabled)
        if (apply_filters('blazing_cache_remove_comments', true)) {
            $content = preg_replace('/<!--.*?-->/s', '', $content);
        }
        
        // Minify HTML (basic)
        if (apply_filters('blazing_cache_minify_html', true)) {
            $content = $this->minify_html($content);
        }
        
        // Add cache generator meta tag
        $content = str_replace('</head>', '<meta name="generator" content="Blazing Static Cache ' . BLAZING_CACHE_VERSION . '" />' . "\n" . '</head>', $content);
        
        return $content;
    }
    
    /**
     * Basic HTML minification
     */
    private function minify_html($content) {
        // Remove extra whitespace
        $content = preg_replace('/\s+/', ' ', $content);
        
        // Remove spaces around tags
        $content = preg_replace('/>\s+</', '><', $content);
        
        return trim($content);
    }
    
    /**
     * Write cache file
     */
    private function write_cache_file($file_path, $content) {
        // Ensure directory exists
        $dir = dirname($file_path);
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
        
        // Write file
        $result = file_put_contents($file_path, $content, LOCK_EX);
        
        if ($result === false) {
            $this->log('Failed to write cache file: ' . $file_path);
            return false;
        }
        
        // Set proper permissions
        chmod($file_path, 0644);
        
        return true;
    }
    
    /**
     * Update cache metadata
     */
    private function update_cache_meta($cache_file, $post_id = null) {
        $meta_file = $cache_file . '.meta';
        
        $meta = array(
            'generated_at' => time(),
            'expires_at' => time() + get_option('blazing_cache_expiration', 3600),
            'post_id' => $post_id,
            'url' => $this->get_url_from_cache_file($cache_file),
        );
        
        file_put_contents($meta_file, json_encode($meta), LOCK_EX);
        chmod($meta_file, 0644);
    }
    
    /**
     * Get URL from cache file path
     */
    private function get_url_from_cache_file($cache_file) {
        $relative_path = str_replace(BLAZING_CACHE_CACHE_DIR, '', $cache_file);
        $parts = explode('/', trim($relative_path, '/'));
        
        if (count($parts) < 2) {
            return '';
        }
        
        $domain = $parts[0];
        $file_name = str_replace('.html', '', $parts[1]);
        
        $path = str_replace('-', '/', $file_name);
        if ($path === 'index') {
            $path = '';
        } else {
            $path = '/' . $path;
        }
        
        return 'https://' . $domain . $path;
    }
    
    /**
     * Cleanup expired cache files
     */
    public function cleanup_expired_cache() {
        $this->log('Starting cache cleanup');
        
        $files = glob(BLAZING_CACHE_CACHE_DIR . '**/*.html.meta');
        $current_time = time();
        $expired_count = 0;
        
        foreach ($files as $meta_file) {
            $meta_content = file_get_contents($meta_file);
            $meta = json_decode($meta_content, true);
            
            if (!$meta || !isset($meta['expires_at'])) {
                continue;
            }
            
            if ($current_time > $meta['expires_at']) {
                // Delete cache file and meta file
                $cache_file = str_replace('.meta', '', $meta_file);
                
                if (file_exists($cache_file)) {
                    unlink($cache_file);
                }
                
                unlink($meta_file);
                $expired_count++;
            }
        }
        
        $this->log('Cache cleanup completed. Removed ' . $expired_count . ' expired files.');
        
        return $expired_count;
    }
    
    /**
     * Clear all cache
     */
    public function clear_all_cache() {
        $this->log('Clearing all cache');
        
        $files = glob(BLAZING_CACHE_CACHE_DIR . '**/*');
        $count = 0;
        
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
                $count++;
            }
        }
        
        $this->log('All cache cleared. Removed ' . $count . ' files.');
        
        return $count;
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
        
        $log_file = BLAZING_CACHE_LOGS_DIR . 'cache-generator.log';
        file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }
}
