<?php
/**
 * Admin Settings Page
 */

if (!defined('ABSPATH')) {
    exit;
}

$settings_instance = Blazing_Admin_Settings::get_instance();
$sections = $settings_instance->get_settings_sections();

// Get cache stats
$cache_stats = Blazing_Cache_Manager::get_instance()->get_cache_stats();

// Show admin notices
$notice = get_transient('blazing_cache_admin_notice');
if ($notice) {
    $class = $notice['type'] === 'success' ? 'notice-success' : 'notice-error';
    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($notice['message']) . '</p></div>';
    delete_transient('blazing_cache_admin_notice');
}
?>

<div class="wrap">
    <h1><?php _e('Blazing Static Cache Settings', 'blazing-static-cache'); ?></h1>
    
    <div class="blazing-cache-dashboard">
        <!-- Quick Stats -->
        <div class="blazing-stats-grid">
            <div class="blazing-stat-card">
                <h3><?php _e('Cache Files', 'blazing-static-cache'); ?></h3>
                <div class="stat-value"><?php echo number_format($cache_stats['total_files']); ?></div>
            </div>
            <div class="blazing-stat-card">
                <h3><?php _e('Cache Size', 'blazing-static-cache'); ?></h3>
                <div class="stat-value"><?php echo esc_html($cache_stats['total_size_formatted']); ?></div>
            </div>
            <div class="blazing-stat-card">
                <h3><?php _e('Expired Files', 'blazing-static-cache'); ?></h3>
                <div class="stat-value"><?php echo number_format($cache_stats['expired_files']); ?></div>
            </div>
            <div class="blazing-stat-card">
                <h3><?php _e('Status', 'blazing-static-cache'); ?></h3>
                <div class="stat-value">
                    <?php if (get_option('blazing_cache_enabled', true)): ?>
                        <span class="status-active"><?php _e('Active', 'blazing-static-cache'); ?></span>
                    <?php else: ?>
                        <span class="status-inactive"><?php _e('Inactive', 'blazing-static-cache'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="blazing-quick-actions">
            <h2><?php _e('Quick Actions', 'blazing-static-cache'); ?></h2>
            
            <form method="post" style="display: inline-block;">
                <?php wp_nonce_field('blazing_cache_clear_nonce'); ?>
                <input type="hidden" name="blazing_cache_action" value="clear_cache">
                <button type="submit" class="button button-secondary" onclick="return confirm('<?php esc_attr_e('Are you sure you want to clear all cache files?', 'blazing-static-cache'); ?>')">
                    <?php _e('Clear All Cache', 'blazing-static-cache'); ?>
                </button>
            </form>
            
            <form method="post" style="display: inline-block; margin-left: 10px;">
                <?php wp_nonce_field('blazing_cache_regenerate_nonce'); ?>
                <input type="hidden" name="blazing_cache_action" value="regenerate_all">
                <button type="submit" class="button button-primary">
                    <?php _e('Regenerate All Cache', 'blazing-static-cache'); ?>
                </button>
            </form>
        </div>
        
        <!-- Settings Tabs -->
        <div class="blazing-settings-tabs">
            <?php foreach ($sections as $section_id => $section): ?>
                <div class="blazing-tab-content" id="tab-<?php echo esc_attr($section_id); ?>">
                    <h2><?php echo esc_html($section['title']); ?></h2>
                    
                    <form method="post" action="options.php">
                        <?php
                        if ($section_id === 'general') {
                            settings_fields('blazing_cache_general');
                        } elseif ($section_id === 'woocommerce') {
                            settings_fields('blazing_cache_woocommerce');
                        } elseif ($section_id === 'cartflows') {
                            settings_fields('blazing_cache_cartflows');
                        }
                        ?>
                        
                        <table class="form-table">
                            <?php foreach ($section['fields'] as $field): ?>
                                <tr>
                                    <th scope="row">
                                        <label for="<?php echo esc_attr($field['id']); ?>">
                                            <?php echo esc_html($field['title']); ?>
                                        </label>
                                    </th>
                                    <td>
                                        <?php
                                        $value = get_option($field['id']);
                                        
                                        if ($field['type'] === 'checkbox'):
                                            ?>
                                            <input type="checkbox" 
                                                   id="<?php echo esc_attr($field['id']); ?>" 
                                                   name="<?php echo esc_attr($field['id']); ?>" 
                                                   value="1" 
                                                <?php checked($value, 1); ?>>
                                            <label for="<?php echo esc_attr($field['id']); ?>">
                                                <?php echo esc_html($field['description']); ?>
                                            </label>
                                        <?php elseif ($field['type'] === 'select'): ?>
                                            <select id="<?php echo esc_attr($field['id']); ?>" 
                                                    name="<?php echo esc_attr($field['id']); ?>">
                                                <?php foreach ($field['options'] as $option_value => $option_label): ?>
                                                    <option value="<?php echo esc_attr($option_value); ?>"
                                                        <?php selected($value, $option_value); ?>>
                                                        <?php echo esc_html($option_label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <p class="description"><?php echo esc_html($field['description']); ?></p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                        
                        <?php submit_button(); ?>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Preload URLs Section -->
        <div class="blazing-preload-section">
            <h2><?php _e('Preload Cache', 'blazing-static-cache'); ?></h2>
            <p class="description"><?php _e('Enter URLs (one per line) to preload into the cache.', 'blazing-static-cache'); ?></p>
            
            <form method="post">
                <?php wp_nonce_field('blazing_cache_preload_nonce'); ?>
                <input type="hidden" name="blazing_cache_action" value="preload_urls">
                
                <textarea name="blazing_preload_urls" rows="5" cols="50" 
                          placeholder="https://example.com/page-1&#10;https://example.com/page-2&#10;https://example.com/product/sample"></textarea>
                
                <br><br>
                <button type="submit" class="button button-primary">
                    <?php _e('Preload URLs', 'blazing-static-cache'); ?>
                </button>
            </form>
        </div>
        
        <!-- System Info -->
        <div class="blazing-system-info">
            <h2><?php _e('System Information', 'blazing-static-cache'); ?></h2>
            
            <table class="widefat">
                <tbody>
                    <tr>
                        <th><?php _e('Plugin Version', 'blazing-static-cache'); ?></th>
                        <td><?php echo BLAZING_CACHE_VERSION; ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('PHP Version', 'blazing-static-cache'); ?></th>
                        <td><?php echo phpversion(); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('WordPress Version', 'blazing-static-cache'); ?></th>
                        <td><?php echo get_bloginfo('version'); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('WooCommerce', 'blazing-static-cache'); ?></th>
                        <td>
                            <?php if (class_exists('WooCommerce')): ?>
                                <?php echo WC_VERSION; ?>
                            <?php else: ?>
                                <?php _e('Not installed', 'blazing-static-cache'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php _e('CartFlows', 'blazing-static-cache'); ?></th>
                        <td>
                            <?php if (function_exists('cartflows_get_store')): ?>
                                <?php echo defined('CARTFLOWS_VERSION') ? CARTFLOWS_VERSION : __('Active', 'blazing-static-cache'); ?>
                            <?php else: ?>
                                <?php _e('Not installed', 'blazing-static-cache'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php _e('Cache Directory', 'blazing-static-cache'); ?></th>
                        <td>
                            <code><?php echo BLAZING_CACHE_CACHE_DIR; ?></code>
                            <?php if (is_writable(BLAZING_CACHE_CACHE_DIR)): ?>
                                <span class="dashicons dashicons-yes" style="color: green;"></span>
                            <?php else: ?>
                                <span class="dashicons dashicons-no" style="color: red;"></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
.blazing-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin: 20px 0;
}

.blazing-stat-card {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    box-shadow: 0 1px 1px rgba(0,0,0,.04);
}

.blazing-stat-card h3 {
    margin: 0 0 10px 0;
    color: #646970;
    font-size: 14px;
    font-weight: 600;
}

.stat-value {
    font-size: 32px;
    font-weight: bold;
    color: #2271b1;
}

.status-active {
    color: #00a32a;
}

.status-inactive {
    color: #d63638;
}

.blazing-quick-actions {
    margin: 30px 0;
    padding: 20px;
    background: #f0f0f1;
    border-radius: 4px;
}

.blazing-settings-tabs {
    margin-top: 30px;
}

.blazing-tab-content {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    margin-bottom: 20px;
}

.blazing-preload-section,
.blazing-system-info {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    margin-top: 20px;
}

textarea {
    width: 100%;
    max-width: 600px;
}
</style>
