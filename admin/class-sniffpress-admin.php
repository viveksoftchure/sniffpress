<?php
if (!defined('ABSPATH')) {
    exit;
}

class Sniffp_Admin {
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'sniffp_scripts'));
    }

    public function add_admin_menu() {
        add_menu_page(
            esc_html__('SniffPress', 'sniffpress'), // Page title
            esc_html__('SniffPress', 'sniffpress'), // Menu title
            'manage_options', // Capability
            'sniffpress', // Menu slug
            array($this, 'render_sniffp_admin_page'), // Callback function
            'dashicons-search', // Icon
            65 // Position - 65 places it right after Plugins (which is at 65)
        );
    }

    public function sniffp_scripts($hook) {
        if ($hook !== 'toplevel_page_sniffpress') {
            return;
        }

        wp_enqueue_style(
            'sniffpress-css',
            plugins_url('assets/css/style.css', SNIFFP_PLUGIN_FILE ),
            array(),
            SNIFFP_VERSION
        );

        wp_enqueue_script(
            'sniffp-script',
            plugins_url('assets/js/script.js', SNIFFP_PLUGIN_FILE ),
            array('jquery'),
            SNIFFP_VERSION,
            true
        );

        wp_localize_script('sniffp-script', 'sniffpWpVars', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('sniffp_nonce'),
            'string_1'   => esc_html('Please enter a search string', 'sniffpress'),
            'string_2'   => esc_html('Please select at least one theme or plugin', 'sniffpress'),
            'string_3'   => esc_html('Searching files...', 'sniffpress'),
            'string_4'   => esc_html('Found', 'sniffpress'),
            'string_5'   => esc_html('An error occurred during the search.', 'sniffpress'),
            // New strings for 1.1
            'string_6' => __('Please enter a valid file size between 0.1 and 50 MB.', 'sniffpress'),
            'string_7' => __('Please enter a valid max results between 10 and 1000.', 'sniffpress'),
            'string_8' => __('Limits applied: Max file size:', 'sniffpress'),
            'string_9' => __('Excluding:', 'sniffpress'),
            'string_10' => __('Search completed in', 'sniffpress'),
            'string_11' => __('Maximum results limit reached. Try narrowing your search.', 'sniffpress'),
            'string_12' => __('Request timed out. Try reducing max file size or using more specific exclude patterns.', 'sniffpress'),
            'string_13' => __('Welcome to SniffPress!', 'sniffpress'),
            'string_14' => __('Enter your search criteria above to find text strings in your theme and plugin files.', 'sniffpress'),
            'string_15' => __('Quick Tips:', 'sniffpress'),
            'string_16' => __('Select specific themes or plugins to narrow your search', 'sniffpress'),
            'string_17' => __('Use regular expressions for advanced pattern matching', 'sniffpress'),
            'string_18' => __('Filter by file type to focus on specific file formats', 'sniffpress'),
            'string_19' => __('Set file size limits for faster searches on large codebases', 'sniffpress'),
            'string_20' => __('Use exclusion patterns to skip vendor folders and cache directories', 'sniffpress'),
        ));
    }

    public function render_sniffp_admin_page() {
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo esc_html('SniffPress', 'sniffpress') ?></h1>
            <hr class="wp-header-end">
            
            <div class="sniffpress-container">
                <form id="sniffpress-form" class="card" method="post">
                    <!-- Search String Field -->
                    <div class="form-group">
                        <label for="search-string" class="form-label"><?php echo esc_html('Search for:', 'sniffpress'); ?></label>
                        <div class="search-string-container">
                            <input type="text" id="search-string" name="search_string" class="regular-text" required placeholder="<?php echo esc_html('Enter text to search...', 'sniffpress'); ?>">
                            <button type="button" class="button button-secondary button-small clear-search" 
                                    title="<?php echo esc_html('Clear search', 'sniffpress'); ?>">
                                <span class="dashicons dashicons-no"></span>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Search Location Field -->
                    <div class="form-group">
                        <label for="search-location" class="form-label"><?php echo esc_html('Search in:', 'sniffpress'); ?></label>
                        <div class="location-select-container">
                            <select id="search-location" name="search_location[]" multiple="multiple" size="8" class="sniffpress-multiselect">
                                <optgroup label="<?php echo esc_html('Themes', 'sniffpress'); ?>">
                                    <?php $this->render_sniffp_themes_options(); ?>
                                </optgroup>
                                <optgroup label="<?php echo esc_html('Plugins', 'sniffpress'); ?>">
                                    <?php $this->render_sniffp_plugins_options(); ?>
                                </optgroup>
                            </select>
                            <div class="location-actions">
                                <button type="button" class="button-link select-all"><?php echo esc_html('Select All', 'sniffpress'); ?></button>
                                <span class="action-separator">|</span>
                                <button type="button" class="button-link select-none"><?php echo esc_html('Select None', 'sniffpress'); ?></button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Options Row -->
                    <div class="form-group options-group">
                        <label class="form-label"><?php echo esc_html('Options:', 'sniffpress'); ?></label>
                        <div class="options-container">
                            <label for="case-sensitive" class="option-checkbox">
                                <input type="checkbox" id="case-sensitive" name="case_sensitive">
                                <?php echo esc_html('Case sensitive', 'sniffpress'); ?>
                            </label>
                            
                            <label for="regex-search" class="option-checkbox">
                                <input type="checkbox" id="regex-search" name="regex_search">
                                <?php echo esc_html('Regular expression', 'sniffpress'); ?>
                            </label>
                            
                            <label for="whole-word" class="option-checkbox">
                                <input type="checkbox" id="whole-word" name="whole_word">
                                <?php echo esc_html('Whole word only', 'sniffpress'); ?>
                            </label>
                        </div>
                    </div>
                    
                    <!-- File Type Filters -->
                    <div class="form-group">
                        <label class="form-label"><?php echo esc_html('File types:', 'sniffpress'); ?></label>
                        <div class="file-types-container">
                            <?php 
                            $file_types = [
                                'php' => 'PHP',
                                'js' => 'JavaScript',
                                'css' => 'CSS',
                                'txt' => 'Text',
                                'md' => 'Markdown',
                                'json' => 'JSON',
                                'xml' => 'XML',
                                'html' => 'HTML'
                            ];
                            
                            foreach ($file_types as $ext => $label) : ?>
                                <label class="file-type-checkbox">
                                    <input type="checkbox" name="file_types[]" value="<?php echo esc_attr($ext); ?>" checked>
                                    <?php echo esc_html($label); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- === NEW: Search Limits === -->
                    <div class="form-group">
                        <label class="form-label"><?php echo esc_html('Search limits:', 'sniffpress'); ?></label>
                        <div class="search-limits-container">
                            <label for="max-file-size" class="limit-option">
                                <span class="limit-label"><?php echo esc_html('Max file size (MB):', 'sniffpress'); ?></span>
                                <input type="number" id="max-file-size" name="max_file_size" min="0.1" max="50" step="0.1" value="2" class="small-text">
                                <span class="limit-description"><?php echo esc_html('Skip larger files', 'sniffpress'); ?></span>
                            </label>
                            
                            <label for="max-results" class="limit-option">
                                <span class="limit-label"><?php echo esc_html('Max results:', 'sniffpress'); ?></span>
                                <input type="number" id="max-results" name="max_results" min="10" max="1000" step="10" value="200" class="small-text">
                                <span class="limit-description"><?php echo esc_html('Stop after reaching limit', 'sniffpress'); ?></span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- === NEW: Exclusion Patterns (Pending) === -->
                    <div class="form-group">
                        <label for="exclude-patterns" class="form-label">
                            <?php echo esc_html('Exclude patterns:', 'sniffpress'); ?>
                            <span class="field-description"><?php echo esc_html('Comma-separated folders/files to exclude', 'sniffpress'); ?></span>
                        </label>
                        <div class="exclude-patterns-container">
                            <input type="text" id="exclude-patterns" name="exclude_patterns" class="regular-text exclude-input" 
                                   placeholder="node_modules, vendor, .git, cache" 
                                   value="node_modules, vendor, .git, cache">
                            <div class="exclude-tags" id="exclude-tags-container"></div>
                            <div class="exclude-examples">
                                <small><?php echo esc_html('Examples: *.log, temp*, /uploads/, readme.txt, assets/css'); ?></small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Submit Buttons -->
                    <div class="submit-group">
                        <button type="submit" class="button button-primary button-large">
                            <span class="dashicons dashicons-search"></span>
                            <?php echo esc_html('Search', 'sniffpress'); ?>
                        </button>
                        <button type="button" class="button button-secondary button-large reset-form">
                            <?php echo esc_html('Reset', 'sniffpress'); ?>
                        </button>
                    </div>
                </form>
                
                <div id="search-results" class="results-container">
                    <div class="welcome-message">
                        <h3><?php echo esc_html__('Welcome to SniffPress!', 'sniffpress'); ?></h3>
                        <p><?php echo esc_html__('Enter your search criteria above to find text strings in your theme and plugin files.', 'sniffpress'); ?></p>
                        <div class="welcome-tips">
                            <h4><?php echo esc_html__('Quick Tips:', 'sniffpress'); ?></h4>
                            <ul>
                                <li><?php echo esc_html__('Select specific themes or plugins to narrow your search', 'sniffpress'); ?></li>
                                <li><?php echo esc_html__('Use regular expressions for advanced pattern matching', 'sniffpress'); ?></li>
                                <li><?php echo esc_html__('Filter by file type to focus on specific file formats', 'sniffpress'); ?></li>
                                <li><?php echo esc_html__('Set file size limits for faster searches on large codebases', 'sniffpress'); ?></li>
                                <li><?php echo esc_html__('Use exclusion patterns to skip vendor folders and cache directories', 'sniffpress'); ?></li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_sniffp_themes_options() {
        $themes = wp_get_themes();
        foreach ($themes as $theme) {
            echo '<option value="theme:' . esc_attr($theme->get_stylesheet()) . '">' . esc_html($theme->get('Name')) . '</option>';
        }
    }

    private function render_sniffp_plugins_options() {
        $plugins = get_plugins();
        foreach ($plugins as $plugin_path => $plugin_data) {
            echo '<option value="plugin:' . esc_attr($plugin_path) . '">' . esc_html($plugin_data['Name']) . '</option>';
        }
    }
}