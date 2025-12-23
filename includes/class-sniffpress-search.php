<?php
if (!defined('ABSPATH')) {
    exit;
}

class Sniffp_Search {
    /**
     * Initialize the search functionality
     */
    public static function init() {
        add_action('wp_ajax_sniffp_search', [__CLASS__, 'handle_sniffp_search_request']);
    }

    /**
     * Handle the AJAX search request
     */
    public static function handle_sniffp_search_request() {
        // Verify this is an AJAX request
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            wp_send_json_error('Invalid request', 400);
            return;
        }

        // Verify nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_key($_POST['_wpnonce']), 'sniffp_nonce')) {
            wp_send_json_error(esc_html__('Security check failed. Please refresh the page and try again.', 'sniffpress'), 403);
            return;
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied', 'sniffpress'), 403);
            return;
        }

        // Validate inputs
        if (empty($_POST['search_string'])) {
            wp_send_json_error(esc_html__('Search string is required', 'sniffpress'), 400);
            return;
        }

        if (empty($_POST['search_locations'])) {
            wp_send_json_error(esc_html__('At least one search location is required', 'sniffpress'), 400);
            return;
        }

        // Sanitize inputs
        $search_string = sanitize_text_field(wp_unslash($_POST['search_string']));
        $search_locations = array_map('sanitize_text_field', wp_unslash((array)$_POST['search_locations']));
        $case_sensitive = isset($_POST['case_sensitive']) && rest_sanitize_boolean(wp_unslash($_POST['case_sensitive'])) == '1' ? true : false;
        $regex_search = isset($_POST['regex_search']) && rest_sanitize_boolean(wp_unslash($_POST['regex_search'])) == '1' ? true : false;
        $whole_word = isset($_POST['whole_word']) && rest_sanitize_boolean(wp_unslash($_POST['whole_word'])) ? true : false;
        $file_types = isset($_POST['file_types']) ? array_map('sanitize_text_field', wp_unslash((array)$_POST['file_types'])) : [];
        
        // New parameters with defaults
        $max_file_size = isset($_POST['max_file_size']) ? floatval(wp_unslash($_POST['max_file_size'])) : 2.0;
        $max_results = isset($_POST['max_results']) ? intval(wp_unslash($_POST['max_results'])) : 200;
        $exclude_patterns = isset($_POST['exclude_patterns']) ? array_map('sanitize_text_field', wp_unslash((array)$_POST['exclude_patterns'])) : [];

        // Validate new parameters
        if ($max_file_size < 0.1 || $max_file_size > 50) {
            wp_send_json_error(esc_html__('Max file size must be between 0.1 and 50 MB', 'sniffpress'), 400);
            return;
        }

        if ($max_results < 10 || $max_results > 1000) {
            wp_send_json_error(esc_html__('Max results must be between 10 and 1000', 'sniffpress'), 400);
            return;
        }

        // Convert MB to bytes for internal use
        $max_file_size_bytes = $max_file_size * 1024 * 1024;

        try {
            $results = self::search_files(
                $search_string, 
                $search_locations, 
                $case_sensitive, 
                $regex_search, 
                $whole_word, 
                $file_types,
                $max_file_size_bytes,
                $max_results,
                $exclude_patterns
            );
            
            if (empty($results)) {
                $message = sprintf(
                    '<div class="no-results">%s "<strong>%s</strong>".</div>',
                    esc_html__('No matches found for', 'sniffpress'),
                    esc_html($search_string)
                );
                wp_send_json_success($message);
                return;
            }

            $output = '';
            $results_count = count($results);
            
            // Check if we hit the max results limit
            $limit_reached = false;
            if ($results_count >= $max_results) {
                $limit_reached = true;
            }
            
            foreach ($results as $result) {
                // Trim whitespace and highlight matches
                $trimmed_content = trim($result['line_content']);

                $highlighted_content = preg_replace(
                    self::get_search_pattern($search_string, $regex_search, $whole_word, $case_sensitive),
                    '<span class="highlight">$0</span>',
                    esc_html($trimmed_content)
                );
                
                // Get full file path
                $full_path = ABSPATH . $result['path'];
                $file_url = self::get_file_edit_url($full_path, $result['line_number']);
                
                $output .= sprintf(
                    '<div class="result-item" data-line-number="%d">
                        <div class="result-path" title="%s">
                            <a href="%s" target="_blank" class="file-link">%s</a>
                            <span class="file-size">(%s)</span>
                        </div>
                        <div class="result-line">
                            <span class="result-line-number">%d</span> %s
                        </div>
                    </div>',
                    $result['line_number'],
                    esc_attr($result['path']),
                    esc_url($file_url),
                    esc_html($result['path']),
                    $result['file_size_formatted'],
                    $result['line_number'],
                    $highlighted_content
                );
            }

            wp_send_json_success($output);
        } catch (Exception $e) {
            wp_send_json_error(esc_html__('Search error: ', 'sniffpress') . $e->getMessage(), 500);
        }
    }

    /**
     * Generate the appropriate search pattern based on options
     */
    private static function get_search_pattern($search_string, $regex_search, $whole_word, $case_sensitive) {
        if ($regex_search) {
            // Use the search string directly as regex
            $pattern = $search_string;
        } else {
            // Escape regular expression characters
            $pattern = preg_quote($search_string, '/');
            
            // Add word boundaries if whole word is selected
            if ($whole_word) {
                $pattern = '\b' . $pattern . '\b';
            }
        }
        
        // Add pattern modifiers
        $modifiers = $case_sensitive ? '' : 'i';
        
        return '/' . $pattern . '/' . $modifiers;
    }

    /**
     * Search files in specified locations with new parameters
     */
    private static function search_files($search_string, $search_locations, $case_sensitive, $regex_search, $whole_word, $file_types, $max_file_size_bytes, $max_results, $exclude_patterns) {
        $results = [];
        $pattern = self::get_search_pattern($search_string, $regex_search, $whole_word, $case_sensitive);

        foreach ($search_locations as $location) {
            list($type, $identifier) = explode(':', $location, 2);
            
            if ($type === 'theme') {
                $theme = wp_get_theme($identifier);
                $results = array_merge($results, self::search_directory(
                    $theme->get_stylesheet_directory(), 
                    $pattern, 
                    $file_types,
                    $max_file_size_bytes,
                    $max_results,
                    $exclude_patterns,
                    count($results)
                ));
                
                // Check if we've reached max results
                if (count($results) >= $max_results) {
                    return $results;
                }
            } elseif ($type === 'plugin') {
                $plugin_path = wp_normalize_path(WP_PLUGIN_DIR) . '/' . dirname($identifier);
                $results = array_merge($results, self::search_directory(
                    $plugin_path, 
                    $pattern, 
                    $file_types,
                    $max_file_size_bytes,
                    $max_results,
                    $exclude_patterns,
                    count($results)
                ));
                
                // Check if we've reached max results
                if (count($results) >= $max_results) {
                    return $results;
                }
            }
        }

        return $results;
    }

    /**
     * Search a directory with all filtering options
     */
    private static function search_directory($directory, $pattern, $file_types, $max_file_size_bytes, $max_results, $exclude_patterns, $current_results_count) {
        $results = [];
        
        // Normalize directory path
        $directory = wp_normalize_path($directory);
        
        if (!file_exists($directory) || !is_dir($directory)) {
            return $results;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            // Stop if we've reached max results
            if ($current_results_count + count($results) >= $max_results) {
                break;
            }

            if ($file->isDir()) {
                // Skip excluded directories early
                $dir_path = wp_normalize_path($file->getPathname());
                $relative_dir_path = str_replace(wp_normalize_path(ABSPATH), '', $dir_path);
                
                if (self::should_exclude($relative_dir_path, $exclude_patterns)) {
                    $iterator->next();
                    continue;
                }
                continue;
            }

            $file_path = wp_normalize_path($file->getPathname());
            $relative_path = str_replace(wp_normalize_path(ABSPATH), '', $file_path);
            
            // Check if file should be excluded
            if (self::should_exclude($relative_path, $exclude_patterns)) {
                continue;
            }

            // Skip files not in the allowed types
            $extension = strtolower($file->getExtension());
            if (!empty($file_types) && !in_array($extension, $file_types)) {
                continue;
            }
            
            // Check file size
            $file_size = $file->getSize();
            if ($file_size > $max_file_size_bytes) {
                continue;
            }
            
            $file_results = self::search_single_file($file_path, $pattern, $file_size);
            
            // Check if adding these results would exceed max results
            $potential_total = $current_results_count + count($results) + count($file_results);
            if ($potential_total > $max_results) {
                // Take only what we need
                $needed = $max_results - ($current_results_count + count($results));
                $results = array_merge($results, array_slice($file_results, 0, $needed));
                break;
            } else {
                $results = array_merge($results, $file_results);
            }
        }

        return $results;
    }

    /**
     * Check if a path should be excluded based on patterns
     */
    private static function should_exclude($path, $exclude_patterns) {
        if (empty($exclude_patterns)) {
            return false;
        }

        $path = trim($path, '/');
        $filename = basename($path);
        $path_parts = explode('/', $path);
            
        foreach ($exclude_patterns as $pattern) {
            $pattern = trim($pattern);
            
            if (empty($pattern)) {
                continue;
            }
            
            // Remove leading/trailing slashes
            $pattern = trim($pattern, '/');
            
            // Test 1: Exact match with path or filename
            if ($pattern === $path || $pattern === $filename) {
                return true;
            }
            
            // Test 2: Directory contains pattern
            if (strpos($path, $pattern . '/') === 0) {
                // return true;
            }

            // Case 2: Directory prefix match (assets/css matches assets/css/style.css)
            if (strpos($path . '/', $pattern . '/') === 0) {
                return true;
            }
            
            // Case 3: Directory anywhere in path (assets matches wp-content/themes/theme/assets/css/style.css)
            if (strpos('/' . $path . '/', '/' . $pattern . '/') !== false) {
                return true;
            }
            
            // Test 4: Any path part matches pattern
            foreach ($path_parts as $part) {
                if ($part === $pattern) {
                    return true;
                }
            }
            
            // Test 5: Wildcard matching
            if (function_exists('fnmatch')) {
                if (fnmatch($pattern, $path) || fnmatch($pattern, $filename)) {
                    return true;
                }
                
                // Also check for directory wildcards
                if (fnmatch($pattern . '/*', $path)) {
                    return true;
                }
            } else {
                // Simple wildcard to regex conversion
                if (strpos($pattern, '*') !== false || strpos($pattern, '?') !== false) {
                    $regex = str_replace(
                        ['\*', '\?', '\.'],
                        ['.*', '.', '\.'],
                        preg_quote($pattern, '/')
                    );
                    
                    if (preg_match('/^' . $regex . '$/i', $path) ||
                        preg_match('/^' . $regex . '$/i', $filename)) {
                        return true;
                    }
                    
                    // Check directory pattern
                    if (preg_match('/^' . $regex . '\/.+/i', $path)) {
                        return true;
                    }
                }
            }
        }
        
        return false;
    }

    /**
     * Search a single file for matches
     */
    private static function search_single_file($file_path, $pattern, $file_size) {
        $results = [];
        $file_path = wp_normalize_path($file_path);
        $relative_path = str_replace(wp_normalize_path(ABSPATH), '', $file_path);

        try {
            if (!file_exists($file_path)) {
                return $results;
            }

            if (!is_readable($file_path)) {
                return $results;
            }

            $content = file_get_contents($file_path);
            
            if ($content === false) {    
                return $results;
            }

            // Format file size for display
            $file_size_formatted = self::format_file_size($file_size);
            
            // Convert to lines while preserving line numbers
            $lines = explode("\n", $content);
            foreach ($lines as $line_number => $line) {
                $line_number++; // Convert to 1-based index
                
                if (preg_match($pattern, $line)) {
                    $results[] = [
                        'path' => $relative_path,
                        'full_path' => $file_path,
                        'line_number' => $line_number,
                        'line_content' => trim($line),
                        'file_size' => $file_size,
                        'file_size_formatted' => $file_size_formatted
                    ];
                }
            }
        } catch (Exception $e) {
            // error_log("Error searching file {$file_path}: " . $e->getMessage());
        }

        return $results;
    }

    /**
     * Format file size for display
     */
    private static function format_file_size($bytes) {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        } elseif ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        } else {
            return $bytes . ' B';
        }
    }

    /**
     * Get the proper WordPress editor URL for a file
     */
    private static function get_file_edit_url($file_path, $line_number) {
        $file_path = wp_normalize_path($file_path);
        $relative_path = str_replace(wp_normalize_path(ABSPATH), '', $file_path);
        
        // Check if file is in a plugin
        if (strpos($file_path, wp_normalize_path(WP_PLUGIN_DIR)) !== false) {
            $plugin_path = str_replace(wp_normalize_path(WP_PLUGIN_DIR) . '/', '', $file_path);
            $plugin_main_file = self::find_plugin_main_file(dirname($file_path));
            
            $url = admin_url(sprintf(
                'plugin-editor.php?file=%s&plugin=%s',
                urlencode($plugin_path),
                urlencode($plugin_main_file)
            ));
            
            // Add line number if possible (some editors support it)
            if ($line_number) {
                $url .= '#L' . $line_number;
            }
            
            return $url;
        }
        
        // Check if file is in the active theme
        $theme = wp_get_theme();
        if (strpos($file_path, $theme->get_stylesheet_directory()) !== false) {
            $theme_path = str_replace($theme->get_stylesheet_directory() . '/', '', $file_path);
            $url = admin_url(sprintf(
                'theme-editor.php?file=%s&theme=%s',
                urlencode($theme_path),
                urlencode($theme->get_stylesheet())
            ));
            
            // Add line number if possible
            if ($line_number) {
                $url .= '#L' . $line_number;
            }
            
            return $url;
        }
        
        // Check if file is in a parent theme
        if ($theme->parent() && strpos($file_path, $theme->parent()->get_stylesheet_directory()) !== false) {
            $theme_path = str_replace($theme->parent()->get_stylesheet_directory() . '/', '', $file_path);
            $url = admin_url(sprintf(
                'theme-editor.php?file=%s&theme=%s',
                urlencode($theme_path),
                urlencode($theme->parent()->get_stylesheet())
            ));
            
            // Add line number if possible
            if ($line_number) {
                $url .= '#L' . $line_number;
            }
            
            return $url;
        }
    
        // Check if file is in a theme
        $themes_dir = wp_normalize_path(WP_CONTENT_DIR . '/themes/');
        if (strpos($file_path, $themes_dir) !== false) {
            // Extract theme slug from path (wp-content/themes/theme-slug/...)
            $theme_path = str_replace($themes_dir, '', $file_path);
            $theme_parts = explode('/', $theme_path);
            
            if (!empty($theme_parts[0])) {
                $theme_slug = $theme_parts[0];
                
                // Get relative path within theme
                $relative_theme_path = str_replace($themes_dir . $theme_slug . '/', '', $file_path);
                
                $url = admin_url(sprintf(
                    'theme-editor.php?file=%s&theme=%s',
                    urlencode($relative_theme_path),
                    urlencode($theme_slug)
                ));
                
                if ($line_number) {
                    $url .= '#L' . $line_number;
                }
                
                return $url;
            }
        }
        
        // Fallback for non-editable files
        return '#';
    }

    /**
     * Find the main plugin file in a directory
     */
    private static function find_plugin_main_file($plugin_dir) {
        // First, try to get the plugin slug from the directory path
        $plugin_slug = basename($plugin_dir);
        
        // Check if the plugin directory is directly in wp-content/plugins
        $relative_path = str_replace(wp_normalize_path(WP_PLUGIN_DIR) . '/', '', $plugin_dir);
        $path_parts = explode('/', $relative_path);
        
        // The first part is usually the main plugin directory/slug
        $main_plugin_slug = $path_parts[0];
        $main_plugin_dir = WP_PLUGIN_DIR . '/' . $main_plugin_slug;
        
        // Common main plugin file patterns to check
        $possible_main_files = [
            $main_plugin_slug . '.php',
            $plugin_slug . '.php',
            'index.php',
            'plugin.php',
            'main.php',
            'wp-' . $main_plugin_slug . '.php',
            $main_plugin_slug . '-plugin.php'
        ];
        
        // First, check for standard WordPress plugin header
        foreach ($possible_main_files as $file) {
            $file_path = $main_plugin_dir . '/' . $file;
            if (file_exists($file_path)) {
                $file_data = get_file_data($file_path, ['Plugin Name' => 'Plugin Name']);
                if (!empty($file_data['Plugin Name'])) {
                    return $main_plugin_slug . '/' . $file;
                }
            }
        }
        
        // If not found, scan all PHP files in the main plugin directory
        $php_files = glob($main_plugin_dir . '/*.php');
        if ($php_files) {
            foreach ($php_files as $file_path) {
                $file_data = get_file_data($file_path, ['Plugin Name' => 'Plugin Name']);
                if (!empty($file_data['Plugin Name'])) {
                    return plugin_basename($file_path);
                }
            }
            
            // Fallback: Use the first PHP file that's not a standard system file
            foreach ($php_files as $file_path) {
                $filename = basename($file_path);
                // Skip common non-main files
                if (!in_array($filename, ['index.php', 'composer.php', 'autoload.php', 'bootstrap.php'])) {
                    return plugin_basename($file_path);
                }
            }
            
            // Last resort: Use the first PHP file
            return plugin_basename($php_files[0]);
        }
        
        // If no PHP files found, check the current directory (subdirectory)
        $current_dir_files = glob($plugin_dir . '/*.php');
        if ($current_dir_files) {
            foreach ($current_dir_files as $file_path) {
                $file_data = get_file_data($file_path, ['Plugin Name' => 'Plugin Name']);
                if (!empty($file_data['Plugin Name'])) {
                    return plugin_basename($file_path);
                }
            }
            return plugin_basename($current_dir_files[0]);
        }
        
        return '';
    }
}