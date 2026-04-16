<?php
/**
 * Admin Dashboard Page
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get cache stats
$cache_stats = Blazing_Cache_Manager::get_instance()->get_cache_stats();
$performance_metrics = Blazing_Cache_Manager::get_instance()->get_performance_metrics();
$compatibility_status = Blazing_Compatibility::get_instance()->get_compatibility_status();

// Calculate some derived metrics
$total_pages_cached = $cache_stats['total_files'];
$cache_efficiency = $total_pages_cached > 0 ? round(($total_pages_cached - $cache_stats['expired_files']) / $total_pages_cached * 100, 2) : 0;

?>

<div class="wrap">
    <h1><?php _e('Blazing Cache Performance Dashboard', 'blazing-static-cache'); ?></h1>
    
    <div class="blazing-dashboard-grid">
        <!-- Performance Overview -->
        <div class="blazing-dashboard-card blazing-card-large">
            <h2><?php _e('Performance Overview', 'blazing-static-cache'); ?></h2>
            
            <div class="blazing-metrics-grid">
                <div class="blazing-metric">
                    <div class="metric-label"><?php _e('Cache Hit Rate', 'blazing-static-cache'); ?></div>
                    <div class="metric-value">
                        <?php echo $cache_efficiency; ?>%
                    </div>
                    <div class="metric-bar">
                        <div class="metric-bar-fill" style="width: <?php echo $cache_efficiency; ?>%;"></div>
                    </div>
                </div>
                
                <div class="blazing-metric">
                    <div class="metric-label"><?php _e('Total Files Cached', 'blazing-static-cache'); ?></div>
                    <div class="metric-value">
                        <?php echo number_format($total_pages_cached); ?>
                    </div>
                </div>
                
                <div class="blazing-metric">
                    <div class="metric-label"><?php _e('Cache Size', 'blazing-static-cache'); ?></div>
                    <div class="metric-value">
                        <?php echo esc_html($cache_stats['total_size_formatted']); ?>
                    </div>
                </div>
                
                <div class="blazing-metric">
                    <div class="metric-label"><?php _e('Expired Files', 'blazing-static-cache'); ?></div>
                    <div class="metric-value">
                        <?php echo number_format($cache_stats['expired_files']); ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Compatibility Status -->
        <div class="blazing-dashboard-card">
            <h2><?php _e('Compatibility Status', 'blazing-static-cache'); ?></h2>
            
            <div class="blazing-compatibility-list">
                <div class="blazing-compat-item">
                    <span class="dashicons <?php echo $compatibility_status['woocommerce']['active'] ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>" 
                          style="color: <?php echo $compatibility_status['woocommerce']['active'] ? '#00a32a' : '#646970'; ?>;"></span>
                    <span class="compat-name">WooCommerce</span>
                    <?php if ($compatibility_status['woocommerce']['version']): ?>
                        <span class="compat-version">v<?php echo esc_html($compatibility_status['woocommerce']['version']); ?></span>
                    <?php endif; ?>
                </div>
                
                <div class="blazing-compat-item">
                    <span class="dashicons <?php echo $compatibility_status['cartflows']['active'] ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>" 
                          style="color: <?php echo $compatibility_status['cartflows']['active'] ? '#00a32a' : '#646970'; ?>;"></span>
                    <span class="compat-name">CartFlows</span>
                    <?php if ($compatibility_status['cartflows']['version']): ?>
                        <span class="compat-version">v<?php echo esc_html($compatibility_status['cartflows']['version']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (!empty($compatibility_status['conflicting_plugins'])): ?>
                <div class="blazing-warning-box">
                    <strong><?php _e('Warning:', 'blazing-static-cache'); ?></strong>
                    <?php _e('The following potentially conflicting plugins are active:', 'blazing-static-cache'); ?>
                    <ul>
                        <?php foreach ($compatibility_status['conflicting_plugins'] as $plugin): ?>
                            <li><?php echo esc_html($plugin); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Recent Activity -->
        <div class="blazing-dashboard-card">
            <h2><?php _e('Recent Activity', 'blazing-static-cache'); ?></h2>
            
            <?php
            $log_file = BLAZING_CACHE_LOGS_DIR . 'cache-generator.log';
            if (file_exists($log_file)):
                $log_lines = array_slice(file($log_file), -10); // Last 10 lines
                ?>
                <div class="blazing-log-viewer">
                    <?php foreach ($log_lines as $line): ?>
                        <div class="log-entry"><?php echo esc_html(trim($line)); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="no-activity"><?php _e('No recent activity logged.', 'blazing-static-cache'); ?></p>
            <?php endif; ?>
        </div>
        
        <!-- Cache Health -->
        <div class="blazing-dashboard-card">
            <h2><?php _e('Cache Health', 'blazing-static-cache'); ?></h2>
            
            <div class="blazing-health-indicators">
                <div class="health-item">
                    <div class="health-icon">
                        <?php if ($cache_stats['total_files'] > 0): ?>
                            <span class="dashicons dashicons-database-add" style="color: #00a32a;"></span>
                        <?php else: ?>
                            <span class="dashicons dashicons-database" style="color: #f0b849;"></span>
                        <?php endif; ?>
                    </div>
                    <div class="health-info">
                        <div class="health-label"><?php _e('Cache Status', 'blazing-static-cache'); ?></div>
                        <div class="health-value">
                            <?php if ($cache_stats['total_files'] > 0): ?>
                                <?php _e('Active & Running', 'blazing-static-cache'); ?>
                            <?php else: ?>
                                <?php _e('No Cache Generated', 'blazing-static-cache'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="health-item">
                    <div class="health-icon">
                        <?php if ($cache_stats['expired_files'] === 0): ?>
                            <span class="dashicons dashicons-clock" style="color: #00a32a;"></span>
                        <?php else: ?>
                            <span class="dashicons dashicons-update" style="color: #f0b849;"></span>
                        <?php endif; ?>
                    </div>
                    <div class="health-info">
                        <div class="health-label"><?php _e('Expiration Status', 'blazing-static-cache'); ?></div>
                        <div class="health-value">
                            <?php if ($cache_stats['expired_files'] === 0): ?>
                                <?php _e('All files current', 'blazing-static-cache'); ?>
                            <?php else: ?>
                                <?php printf(__('%d files expired', 'blazing-static-cache'), $cache_stats['expired_files']); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="health-item">
                    <div class="health-icon">
                        <?php if (is_writable(BLAZING_CACHE_CACHE_DIR)): ?>
                            <span class="dashicons dashicons-upload" style="color: #00a32a;"></span>
                        <?php else: ?>
                            <span class="dashicons dashicons-warning" style="color: #d63638;"></span>
                        <?php endif; ?>
                    </div>
                    <div class="health-info">
                        <div class="health-label"><?php _e('Directory Permissions', 'blazing-static-cache'); ?></div>
                        <div class="health-value">
                            <?php if (is_writable(BLAZING_CACHE_CACHE_DIR)): ?>
                                <?php _e('Writable', 'blazing-static-cache'); ?>
                            <?php else: ?>
                                <?php _e('Not Writable', 'blazing-static-cache'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Quick Tips -->
        <div class="blazing-dashboard-card blazing-card-wide">
            <h2><?php _e('Performance Tips', 'blazing-static-cache'); ?></h2>
            
            <div class="blazing-tips-list">
                <div class="tip-item">
                    <span class="dashicons dashicons-lightbulb"></span>
                    <div class="tip-content">
                        <strong><?php _e('Start Conservative:', 'blazing-static-cache'); ?></strong>
                        <?php _e('Enable caching gradually, starting with blog posts and static pages.', 'blazing-static-cache'); ?>
                    </div>
                </div>
                
                <div class="tip-item">
                    <span class="dashicons dashicons-chart-line"></span>
                    <div class="tip-content">
                        <strong><?php _e('Monitor Performance:', 'blazing-static-cache'); ?></strong>
                        <?php _e('Use tools like GTmetrix or Google PageSpeed Insights to track improvements.', 'blazing-static-cache'); ?>
                    </div>
                </div>
                
                <div class="tip-item">
                    <span class="dashicons dashicons-admin-network"></span>
                    <div class="tip-content">
                        <strong><?php _e('Use CDN:', 'blazing-static-cache'); ?></strong>
                        <?php _e('Combine with a CDN for maximum performance gains.', 'blazing-static-cache'); ?>
                    </div>
                </div>
                
                <div class="tip-item">
                    <span class="dashicons dashicons-update"></span>
                    <div class="tip-content">
                        <strong><?php _e('Regular Cleanup:', 'blazing-static-cache'); ?></strong>
                        <?php _e('Expired cache files are automatically cleaned up daily.', 'blazing-static-cache'); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.blazing-dashboard-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.blazing-dashboard-card {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    box-shadow: 0 1px 1px rgba(0,0,0,.04);
}

.blazing-card-large {
    grid-column: span 2;
}

.blazing-card-wide {
    grid-column: span 2;
}

.blazing-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.blazing-metric {
    background: #f6f7f7;
    padding: 15px;
    border-radius: 4px;
}

.metric-label {
    font-size: 12px;
    color: #646970;
    margin-bottom: 5px;
}

.metric-value {
    font-size: 24px;
    font-weight: bold;
    color: #2271b1;
    margin-bottom: 10px;
}

.metric-bar {
    height: 8px;
    background: #dcdcde;
    border-radius: 4px;
    overflow: hidden;
}

.metric-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #2271b1, #3582c4);
    transition: width 0.3s ease;
}

.blazing-compatibility-list {
    margin-top: 15px;
}

.blazing-compat-item {
    display: flex;
    align-items: center;
    padding: 10px 0;
    border-bottom: 1px solid #f0f0f1;
}

.blazing-compat-item:last-child {
    border-bottom: none;
}

.compat-name {
    margin-left: 10px;
    font-weight: 600;
}

.compat-version {
    margin-left: auto;
    color: #646970;
    font-size: 12px;
}

.blazing-warning-box {
    margin-top: 15px;
    padding: 15px;
    background: #fff3cd;
    border-left: 4px solid #f0b849;
    border-radius: 4px;
}

.blazing-warning-box ul {
    margin: 10px 0 0 20px;
}

.blazing-log-viewer {
    max-height: 200px;
    overflow-y: auto;
    background: #f6f7f7;
    padding: 10px;
    border-radius: 4px;
    font-family: monospace;
    font-size: 11px;
}

.log-entry {
    padding: 5px 0;
    border-bottom: 1px solid #e0e0e0;
}

.log-entry:last-child {
    border-bottom: none;
}

.no-activity {
    color: #646970;
    font-style: italic;
}

.blazing-health-indicators {
    margin-top: 15px;
}

.health-item {
    display: flex;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #f0f0f1;
}

.health-item:last-child {
    border-bottom: none;
}

.health-icon {
    margin-right: 15px;
}

.health-icon .dashicons {
    font-size: 28px;
    width: 28px;
    height: 28px;
}

.health-info {
    flex: 1;
}

.health-label {
    font-size: 12px;
    color: #646970;
}

.health-value {
    font-weight: 600;
    color: #1d2327;
}

.blazing-tips-list {
    margin-top: 15px;
}

.tip-item {
    display: flex;
    align-items: flex-start;
    padding: 15px 0;
    border-bottom: 1px solid #f0f0f1;
}

.tip-item:last-child {
    border-bottom: none;
}

.tip-item .dashicons {
    margin-right: 15px;
    color: #f0b849;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

.tip-content {
    flex: 1;
}

@media (max-width: 782px) {
    .blazing-dashboard-grid {
        grid-template-columns: 1fr;
    }
    
    .blazing-card-large,
    .blazing-card-wide {
        grid-column: span 1;
    }
}
</style>
