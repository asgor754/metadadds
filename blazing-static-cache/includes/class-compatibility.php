<?php
/**
 * Compatibility Handler Class
 * Handles compatibility with WooCommerce, CartFlows, and other plugins
 */

if (!defined('ABSPATH')) {
    exit;
}

class Blazing_Compatibility {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('init', array($this, 'init_compatibility'), 1);
        
        // WooCommerce hooks
        add_action('woocommerce_init', array($this, 'init_woocommerce_compatibility'));
        
        // CartFlows hooks
        add_action('cartflows_load_funnel', array($this, 'init_cartflows_compatibility'));
    }
    
    public function init_compatibility() {
        // General compatibility checks
        $this->check_plugin_conflicts();
    }
    
    public function init_woocommerce_compatibility() {
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        // Exclude dynamic WooCommerce pages from caching
        add_filter('blazing_cache_should_cache', array($this, 'woocommerce_cache_exclusions'), 10, 2);
        
        // Handle cart fragments
        add_filter('woocommerce_add_to_cart_fragments', array($this, 'handle_cart_fragments'), 10, 1);
        
        // Preserve session data
        add_action('wp', array($this, 'preserve_woo_session'), 1);
    }
    
    public function init_cartflows_compatibility() {
        if (!function_exists('cartflows_get_store')) {
            return;
        }
        
        // Exclude CartFlows funnel pages
        add_filter('blazing_cache_should_cache', array($this, 'cartflows_cache_exclusions'), 10, 2);
        
        // Preserve CartFlows session data
        add_action('wp', array($this, 'preserve_cartflows_session'), 1);
    }
    
    /**
     * Check for plugin conflicts
     */
    private function check_plugin_conflicts() {
        $conflicting_plugins = array();
        
        // Check for known conflicting cache plugins
        $cache_plugins = array(
            'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
            'wp-super-cache/wp-cache.php' => 'WP Super Cache',
            'wp-rocket/wp-rocket.php' => 'WP Rocket',
            'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
        );
        
        foreach ($cache_plugins as $plugin_file => $plugin_name) {
            if (is_plugin_active($plugin_file)) {
                $conflicting_plugins[] = $plugin_name;
            }
        }
        
        if (!empty($conflicting_plugins) && is_admin()) {
            add_action('admin_notices', function() use ($conflicting_plugins) {
                ?>
                <div class="notice notice-warning">
                    <p><?php _e('Blazing Static Cache may conflict with the following active cache plugins:', 'blazing-static-cache'); ?></p>
                    <ul>
                        <?php foreach ($conflicting_plugins as $plugin): ?>
                            <li><?php echo esc_html($plugin); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p><?php _e('It\'s recommended to disable other page cache plugins while using Blazing Static Cache.', 'blazing-static-cache'); ?></p>
                </div>
                <?php
            });
        }
    }
    
    /**
     * WooCommerce cache exclusions
     */
    public function woocommerce_cache_exclusions($should_cache, $url) {
        if (!class_exists('WooCommerce')) {
            return $should_cache;
        }
        
        // Don't cache if user has items in cart (optional)
        if (get_option('blazing_cache_woo_exclude_on_cart_activity', true)) {
            if (WC()->cart && WC()->cart->get_cart_contents_count() > 0) {
                return false;
            }
        }
        
        // Exclude account pages
        $account_page_id = wc_get_page_id('myaccount');
        if ($account_page_id) {
            $account_url = get_permalink($account_page_id);
            if ($account_url && strpos($url, $account_url) !== false) {
                return false;
            }
        }
        
        // Exclude checkout page
        $checkout_page_id = wc_get_page_id('checkout');
        if ($checkout_page_id) {
            $checkout_url = get_permalink($checkout_page_id);
            if ($checkout_url && strpos($url, $checkout_url) !== false) {
                return false;
            }
        }
        
        // Exclude order received page
        if (strpos($url, 'order-received') !== false || strpos($url, 'order-pay') !== false) {
            return false;
        }
        
        // Exclude product pages with active variations or dynamic pricing
        if (get_option('blazing_cache_woo_products', true)) {
            if ($this->is_product_with_dynamic_content($url)) {
                return false;
            }
        } else {
            // If product caching is disabled, exclude all product pages
            if ($this->is_product_page($url)) {
                return false;
            }
        }
        
        return $should_cache;
    }
    
    /**
     * CartFlows cache exclusions
     */
    public function cartflows_cache_exclusions($should_cache, $url) {
        if (!function_exists('cartflows_get_store')) {
            return $should_cache;
        }
        
        if (!get_option('blazing_cache_cartflows_exclude', true)) {
            return $should_cache;
        }
        
        // Get all CartFlows steps
        $flows = cartflows_get_store()->get_flows();
        
        foreach ($flows as $flow) {
            $steps = cartflows_get_store()->get_steps($flow->ID);
            
            foreach ($steps as $step) {
                $step_url = get_permalink($step->ID);
                
                if ($step_url && strpos($url, $step_url) !== false) {
                    // Always exclude upsell/downsell if enabled
                    if (in_array($step->step_type, array('upsell', 'downsell'))) {
                        if (get_option('blazing_cache_cartflows_upsell_downsell', true)) {
                            return false;
                        }
                    }
                    
                    // Exclude based on step type
                    if (in_array($step->step_type, array('checkout', 'thankyou'))) {
                        return false;
                    }
                    
                    // Exclude all CartFlows pages if setting is enabled
                    return false;
                }
            }
        }
        
        return $should_cache;
    }
    
    /**
     * Check if URL is a product page
     */
    private function is_product_page($url) {
        if (!class_exists('WooCommerce')) {
            return false;
        }
        
        $product_id = wc_get_product_id_by_slug(trim(parse_url($url, PHP_URL_PATH), '/'));
        return $product_id > 0;
    }
    
    /**
     * Check if product has dynamic content
     */
    private function is_product_with_dynamic_content($url) {
        if (!class_exists('WooCommerce')) {
            return false;
        }
        
        $product_id = wc_get_product_id_by_slug(trim(parse_url($url, PHP_URL_PATH), '/'));
        
        if (!$product_id) {
            return false;
        }
        
        $product = wc_get_product($product_id);
        
        if (!$product) {
            return false;
        }
        
        // Check for variable products
        if ($product->is_type('variable')) {
            return true;
        }
        
        // Check for sale products with dynamic pricing
        if ($product->is_on_sale()) {
            return true;
        }
        
        // Check for low stock products
        if ($product->get_stock_quantity() !== null && $product->get_stock_quantity() < 10) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Handle WooCommerce cart fragments
     */
    public function handle_cart_fragments($fragments) {
        // Add nonce to cart fragments for proper cache handling
        $fragments['div.widget_shopping_cart_content'] = '<div class="widget_shopping_cart_content">' . 
            WC()->cart->get_cart_subtotal() . 
            '<input type="hidden" name="blazing_cache_nonce" value="' . wp_create_nonce('blazing_cache_cart') . '" />' .
            '</div>';
        
        return $fragments;
    }
    
    /**
     * Preserve WooCommerce session
     */
    public function preserve_woo_session() {
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        // Ensure session is started for logged-in users or users with cart items
        if (is_user_logged_in() || (WC()->cart && WC()->cart->get_cart_contents_count() > 0)) {
            if (!WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }
        }
    }
    
    /**
     * Preserve CartFlows session
     */
    public function preserve_cartflows_session() {
        if (!function_exists('cartflows_get_store')) {
            return;
        }
        
        if (!get_option('blazing_cache_cartflows_preserve_session', true)) {
            return;
        }
        
        // Check if user is in a funnel flow
        $current_url = home_url($_SERVER['REQUEST_URI']);
        
        if ($this->is_cartflows_page($current_url)) {
            // Preserve session data
            if (!session_id()) {
                session_start();
            }
            
            // Store funnel progress
            if (isset($_GET['flow_id'])) {
                $_SESSION['cartflows_flow_id'] = sanitize_text_field($_GET['flow_id']);
            }
        }
    }
    
    /**
     * Check if current page is a CartFlows page
     */
    private function is_cartflows_page($url) {
        if (!function_exists('cartflows_get_store')) {
            return false;
        }
        
        $flows = cartflows_get_store()->get_flows();
        
        foreach ($flows as $flow) {
            $steps = cartflows_get_store()->get_steps($flow->ID);
            
            foreach ($steps as $step) {
                $step_url = get_permalink($step->ID);
                if ($step_url && strpos($url, $step_url) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Get compatibility status
     */
    public function get_compatibility_status() {
        $status = array(
            'woocommerce' => array(
                'active' => class_exists('WooCommerce'),
                'version' => class_exists('WooCommerce') ? WC_VERSION : null,
                'compatible' => true,
            ),
            'cartflows' => array(
                'active' => function_exists('cartflows_get_store'),
                'version' => defined('CARTFLOWS_VERSION') ? CARTFLOWS_VERSION : null,
                'compatible' => true,
            ),
            'conflicting_plugins' => array(),
        );
        
        // Check for conflicting plugins
        $cache_plugins = array(
            'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
            'wp-super-cache/wp-cache.php' => 'WP Super Cache',
            'wp-rocket/wp-rocket.php' => 'WP Rocket',
        );
        
        foreach ($cache_plugins as $plugin_file => $plugin_name) {
            if (is_plugin_active($plugin_file)) {
                $status['conflicting_plugins'][] = $plugin_name;
            }
        }
        
        return $status;
    }
}
