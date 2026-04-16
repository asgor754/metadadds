<?php
/**
 * Cache Manager Class
 * Manages cache regeneration and bulk operations
 */

if (!defined('ABSPATH')) {
    exit;
}

class Blazing_Cache_Manager {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private $regeneration_queue = array();
    
    private function __construct() {
        add_action('shutdown', array($this, 'process_regeneration_queue'));
        add_action('blazing_cache_bulk_regenerate', array($this, 'bulk_regenerate_cache'));
    }
    
    /**
     * Regenerate cache for related posts/pages
     */
    public function regenerate_related_cache($post_id) {
        if (!get_option('blazing_cache_enabled', true)) {
            return;
        }
        
        // Add to regeneration queue
        $this->regeneration_queue[] = $post_id;
        
        // Also regenerate related pages
        $this->add_related_pages_to_queue($post_id);
    }
    
    /**
     * Add related pages to regeneration queue
     */
    private function add_related_pages_to_queue($post_id) {
        $post_type = get_post_type($post_id);
        
        // For products, regenerate shop page
        if ($post_type === 'product' && get_option('blazing_cache_woo_shop', true)) {
            $shop_page_id = wc_get_page_id('shop');
            if ($shop_page_id && $shop_page_id > 0) {
                $this->regeneration_queue[] = $shop_page_id;
            }
            
            // Regenerate category pages
            $terms = get_the_terms($post_id, 'product_cat');
            if ($terms && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $term_link = get_term_link($term);
                    if ($term_link && !is_wp_error($term_link)) {
                        $this->add_url_to_queue($term_link);
                    }
                }
            }
        }
        
        // For posts, regenerate archive pages
        if ($post_type === 'post') {
            // Add blog page
            $blog_page_id = get_option('page_for_posts');
            if ($blog_page_id && $blog_page_id > 0) {
                $this->regeneration_queue[] = $blog_page_id;
            }
            
            // Add category pages
            $categories = get_the_category($post_id);
            if ($categories) {
                foreach ($categories as $category) {
                    $cat_link = get_category_link($category->term_id);
                    if ($cat_link && !is_wp_error($cat_link)) {
                        $this->add_url_to_queue($cat_link);
                    }
                }
            }
        }
        
        // Add home page
        $home_url = home_url('/');
        $this->add_url_to_queue($home_url);
    }
    
    /**
     * Add URL to regeneration queue
     */
    private function add_url_to_queue($url) {
        // Convert URL to post ID if possible
        $post_id = url_to_postid($url);
        if ($post_id > 0) {
            $this->regeneration_queue[] = $post_id;
        }
    }
    
    /**
     * Process regeneration queue on shutdown
     */
    public function process_regeneration_queue() {
        if (empty($this->regeneration_queue)) {
            return;
        }
        
        // Remove duplicates
        $this->regeneration_queue = array_unique($this->regeneration_queue);
        
        $generator = Blazing_Cache_Generator::get_instance();
        
        foreach ($this->regeneration_queue as $post_id) {
            $url = get_permalink($post_id);
            
            if ($url && !is_wp_error($url)) {
                // Schedule for async generation
                wp_schedule_single_event(time() + 1, 'blazing_cache_generate', array($url, $post_id));
            }
        }
        
        $this->log('Scheduled ' . count($this->regeneration_queue) . ' pages for cache regeneration');
        
        $this->regeneration_queue = array();
    }
    
    /**
     * Bulk regenerate cache for multiple posts
     */
    public function bulk_regenerate_cache($post_ids) {
        if (!is_array($post_ids)) {
            $post_ids = array($post_ids);
        }
        
        $count = 0;
        $failed = 0;
        
        foreach ($post_ids as $post_id) {
            $url = get_permalink($post_id);
            
            if ($url && !is_wp_error($url)) {
                $result = Blazing_Cache_Generator::get_instance()->generate_cache($url, $post_id);
                
                if ($result) {
                    $count++;
                } else {
                    $failed++;
                }
            } else {
                $failed++;
            }
        }
        
        $this->log('Bulk regeneration completed: ' . $count . ' successful, ' . $failed . ' failed');
        
        return array(
            'success' => $count,
            'failed' => $failed,
        );
    }
    
    /**
     * Regenerate cache for all published posts
     */
    public function regenerate_all_cache() {
        $post_types = apply_filters('blazing_cache_post_types', array('post', 'page'));
        
        if (class_exists('WooCommerce') && get_option('blazing_cache_woo_products', true)) {
            $post_types[] = 'product';
        }
        
        $total = 0;
        
        foreach ($post_types as $post_type) {
            $args = array(
                'post_type' => $post_type,
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
            );
            
            $query = new WP_Query($args);
            
            if ($query->have_posts()) {
                $result = $this->bulk_regenerate_cache($query->posts);
                $total += $result['success'];
            }
        }
        
        return $total;
    }
    
    /**
     * Get cache statistics
     */
    public function get_cache_stats() {
        $stats = array(
            'total_files' => 0,
            'total_size' => 0,
            'oldest_file' => null,
            'newest_file' => null,
            'expired_files' => 0,
        );
        
        if (!file_exists(BLAZING_CACHE_CACHE_DIR)) {
            return $stats;
        }
        
        $files = glob(BLAZING_CACHE_CACHE_DIR . '**/*.html');
        $current_time = time();
        
        $stats['total_files'] = count($files);
        
        $oldest_time = PHP_INT_MAX;
        $newest_time = 0;
        
        foreach ($files as $file) {
            // Get file size
            $stats['total_size'] += filesize($file);
            
            // Get file modification time
            $mtime = filemtime($file);
            
            if ($mtime < $oldest_time) {
                $oldest_time = $mtime;
                $stats['oldest_file'] = $file;
            }
            
            if ($mtime > $newest_time) {
                $newest_time = $mtime;
                $stats['newest_file'] = $file;
            }
            
            // Check if expired
            $meta_file = $file . '.meta';
            if (file_exists($meta_file)) {
                $meta = json_decode(file_get_contents($meta_file), true);
                
                if ($meta && isset($meta['expires_at']) && $current_time > $meta['expires_at']) {
                    $stats['expired_files']++;
                }
            }
        }
        
        // Format dates
        if ($oldest_time !== PHP_INT_MAX) {
            $stats['oldest_file_date'] = date('Y-m-d H:i:s', $oldest_time);
        }
        
        if ($newest_time !== 0) {
            $stats['newest_file_date'] = date('Y-m-d H:i:s', $newest_time);
        }
        
        // Format size
        $stats['total_size_formatted'] = $this->format_bytes($stats['total_size']);
        
        return $stats;
    }
    
    /**
     * Get performance metrics
     */
    public function get_performance_metrics() {
        $metrics = array(
            'cache_hit_rate' => 0,
            'avg_generation_time' => 0,
            'requests_served' => 0,
            'bandwidth_saved' => 0,
        );
        
        // These would be tracked in a real implementation
        // For now, return placeholder values
        
        return $metrics;
    }
    
    /**
     * Clear cache for specific post
     */
    public function clear_post_cache($post_id) {
        $url = get_permalink($post_id);
        
        if (!$url || is_wp_error($url)) {
            return false;
        }
        
        $cache_file = Blazing_Cache_Generator::get_instance()->get_cache_file_path($url);
        
        if ($cache_file && file_exists($cache_file)) {
            unlink($cache_file);
            
            $meta_file = $cache_file . '.meta';
            if (file_exists($meta_file)) {
                unlink($meta_file);
            }
            
            $gz_file = $cache_file . '.gz';
            if (file_exists($gz_file)) {
                unlink($gz_file);
            }
            
            $this->log('Cache cleared for post ID: ' . $post_id);
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Preload cache for URLs
     */
    public function preload_cache($urls) {
        if (!is_array($urls)) {
            $urls = array($urls);
        }
        
        $count = 0;
        
        foreach ($urls as $url) {
            $url = esc_url_raw($url);
            
            if ($url) {
                $result = Blazing_Cache_Generator::get_instance()->generate_cache($url);
                
                if ($result) {
                    $count++;
                }
            }
        }
        
        $this->log('Preloaded ' . $count . ' URLs');
        
        return $count;
    }
    
    /**
     * Format bytes to human readable
     */
    private function format_bytes($bytes) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, 2) . ' ' . $units[$pow];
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
        
        $log_file = BLAZING_CACHE_LOGS_DIR . 'cache-manager.log';
        file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
    }
}
