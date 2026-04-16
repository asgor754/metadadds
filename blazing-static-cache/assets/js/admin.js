/**
 * Blazing Static Cache - Admin JavaScript
 */

(function($) {
    'use strict';

    var BlazingCacheAdmin = {
        
        init: function() {
            this.bindEvents();
            this.initTooltips();
        },
        
        bindEvents: function() {
            // Clear cache button
            $(document).on('click', '.blazing-clear-cache-btn', this.handleClearCache);
            
            // Regenerate cache button
            $(document).on('click', '.blazing-regenerate-cache-btn', this.handleRegenerateCache);
            
            // Preload URLs form submission
            $(document).on('submit', '.blazing-preload-form', this.handlePreloadSubmit);
            
            // Settings change detection
            $(document).on('change', '.blazing-settings input, .blazing-settings select', this.handleSettingsChange);
        },
        
        initTooltips: function() {
            if ($.fn.tooltip) {
                $('[data-tooltip]').tooltip({
                    items: '[data-tooltip]',
                    content: function() {
                        return $(this).attr('data-tooltip');
                    }
                });
            }
        },
        
        handleClearCache: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            
            if (!confirm(blazingCacheAdmin.strings.confirmClearCache)) {
                return;
            }
            
            $button.addClass('blazing-loading').prop('disabled', true);
            
            $.ajax({
                url: blazingCacheAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'blazing_cache_clear',
                    nonce: blazingCacheAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        BlazingCacheAdmin.showNotice('success', response.data.message);
                        BlazingCacheAdmin.updateStats();
                    } else {
                        BlazingCacheAdmin.showNotice('error', blazingCacheAdmin.strings.errorClearingCache);
                    }
                },
                error: function() {
                    BlazingCacheAdmin.showNotice('error', blazingCacheAdmin.strings.errorClearingCache);
                },
                complete: function() {
                    $button.removeClass('blazing-loading').prop('disabled', false);
                }
            });
        },
        
        handleRegenerateCache: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var postId = $button.data('post-id');
            
            $button.addClass('blazing-loading').prop('disabled', true);
            
            $.ajax({
                url: blazingCacheAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'blazing_cache_regenerate',
                    nonce: blazingCacheAdmin.nonce,
                    post_id: postId
                },
                success: function(response) {
                    if (response.success) {
                        BlazingCacheAdmin.showNotice('success', response.data.message);
                    } else {
                        BlazingCacheAdmin.showNotice('error', response.data.message || 'Error regenerating cache');
                    }
                },
                error: function() {
                    BlazingCacheAdmin.showNotice('error', 'Error regenerating cache');
                },
                complete: function() {
                    $button.removeClass('blazing-loading').prop('disabled', false);
                }
            });
        },
        
        handlePreloadSubmit: function(e) {
            var $form = $(this);
            var $submitButton = $form.find('button[type="submit"]');
            var urls = $form.find('textarea').val().trim();
            
            if (!urls) {
                e.preventDefault();
                BlazingCacheAdmin.showNotice('error', 'Please enter at least one URL');
                return false;
            }
            
            $submitButton.addClass('blazing-loading').prop('disabled', true);
            
            // Show loading message
            BlazingCacheAdmin.showNotice('info', blazingCacheAdmin.strings.clearingCache.replace('cache', 'URLs'));
        },
        
        handleSettingsChange: function() {
            var $input = $(this);
            var settingId = $input.attr('id');
            var value = $input.val();
            
            // Auto-save settings (optional feature)
            // This could be implemented for real-time settings updates
            console.log('Setting changed:', settingId, value);
        },
        
        showNotice: function(type, message) {
            var noticeClass = 'notice-' + type;
            var noticeHtml = '<div class="notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p></div>';
            
            var $notice = $(noticeHtml);
            
            // Remove existing notices
            $('.wrap .notice').not('.persistent').remove();
            
            // Add new notice after h1
            $('.wrap h1').after($notice);
            
            // Scroll to notice
            $('html, body').animate({
                scrollTop: $notice.offset().top - 100
            }, 300);
            
            // Auto-dismiss after 5 seconds for success messages
            if (type === 'success') {
                setTimeout(function() {
                    $notice.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 5000);
            }
        },
        
        updateStats: function() {
            // Refresh cache stats without page reload
            $.ajax({
                url: blazingCacheAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'blazing_cache_get_stats',
                    nonce: blazingCacheAdmin.nonce
                },
                success: function(response) {
                    if (response.success) {
                        var stats = response.data;
                        
                        // Update stat cards
                        $('.blazing-stat-card').each(function() {
                            var $card = $(this);
                            var statType = $card.data('stat-type');
                            
                            if (stats[statType] !== undefined) {
                                $card.find('.stat-value').text(stats[statType]);
                            }
                        });
                    }
                }
            });
        },
        
        // Utility function to format numbers
        formatNumber: function(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        },
        
        // Utility function to format bytes
        formatBytes: function(bytes) {
            if (bytes === 0) return '0 B';
            
            var k = 1024;
            var sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
            var i = Math.floor(Math.log(bytes) / Math.log(k));
            
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        BlazingCacheAdmin.init();
    });
    
})(jQuery);
