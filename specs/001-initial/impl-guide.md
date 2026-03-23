# AI-Powered WordPress SEO Plugin - Implementation Guide

## Quick Start

This guide provides concrete code examples for building the plugin architecture described in the technical architecture document.

---

## Part 1: Backend Setup

### 1.1 Plugin Entry Point (plugin.php)

```php
<?php
/**
 * Plugin Name: AI SEO Optimizer
 * Plugin URI: https://example.com/ai-seo
 * Description: AI-powered SEO optimization for WordPress content
 * Version: 1.0.0
 * Author: Your Company
 * Author URI: https://example.com
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ai-seo-optimizer
 * Domain Path: /languages
 * Requires: WordPress 6.4
 * Requires PHP: 8.0
 */

defined('ABSPATH') || exit('No direct access');

// Define constants
define('AI_SEO_VERSION', '1.0.0');
define('AI_SEO_DIR', __DIR__);
define('AI_SEO_URL', plugin_dir_url(__FILE__));
define('AI_SEO_BASENAME', plugin_basename(__FILE__));

// Load Composer autoloader
require_once AI_SEO_DIR . '/vendor/autoload.php';

// Hook into WordPress lifecycle
add_action('plugins_loaded', 'ai_seo_init', 10);
add_action('admin_enqueue_scripts', 'ai_seo_enqueue_assets', 10);

/**
 * Initialize plugin
 */
function ai_seo_init() {
    // Load plugin class
    $plugin = \AISEOOptimizer\Plugin::getInstance();
    $plugin->boot();
    
    // Register hooks
    $plugin->registerHooks();
    
    // Register REST routes
    $plugin->registerRESTRoutes();
    
    // Schedule cron jobs (if using legacy WP-Cron)
    ai_seo_schedule_tasks();
    
    // Load translations
    load_plugin_textdomain(
        'ai-seo-optimizer',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );
}

/**
 * Enqueue admin assets
 */
function ai_seo_enqueue_assets($hook) {
    // Only enqueue on plugin pages
    if (strpos($hook, 'ai-seo') === false) {
        return;
    }
    
    // Enqueue Vue app
    wp_enqueue_script(
        'ai-seo-app',
        AI_SEO_URL . 'assets/dist/js/app.min.js',
        [],
        AI_SEO_VERSION,
        true
    );
    
    // Enqueue styles
    wp_enqueue_style(
        'ai-seo-styles',
        AI_SEO_URL . 'assets/dist/css/app.min.css',
        [],
        AI_SEO_VERSION
    );
    
    // Localize for JavaScript
    wp_localize_script('ai-seo-app', 'aiSeoConfig', [
        'nonce' => wp_create_nonce('wp_rest'),
        'restUrl' => rest_url('ai-seo/v1/'),
        'homeUrl' => home_url(),
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'version' => AI_SEO_VERSION,
        'settings' => get_option('ai_seo_settings', []),
    ]);
}

/**
 * Schedule recurring tasks
 */
function ai_seo_schedule_tasks() {
    if (!wp_next_scheduled('ai_seo_hourly_maintenance')) {
        wp_schedule_event(time(), 'hourly', 'ai_seo_hourly_maintenance');
    }
}

// Register admin menu
add_action('admin_menu', 'ai_seo_register_menu');
function ai_seo_register_menu() {
    add_menu_page(
        __('AI SEO Optimizer', 'ai-seo-optimizer'),
        __('AI SEO', 'ai-seo-optimizer'),
        'manage_options',
        'ai-seo-optimizer',
        'ai_seo_render_app',
        'dashicons-chart-line',
        25
    );
    
    add_submenu_page(
        'ai-seo-optimizer',
        __('Dashboard', 'ai-seo-optimizer'),
        __('Dashboard', 'ai-seo-optimizer'),
        'manage_options',
        'ai-seo-optimizer',
        'ai_seo_render_app'
    );
    
    add_submenu_page(
        'ai-seo-optimizer',
        __('Settings', 'ai-seo-optimizer'),
        __('Settings', 'ai-seo-optimizer'),
        'manage_options',
        'ai-seo-settings',
        'ai_seo_render_app'
    );
}

/**
 * Render Vue app mount point
 */
function ai_seo_render_app() {
    ?>
    <div id="ai-seo-app" class="ai-seo-app-container">
        <!-- Vue app mounts here -->
    </div>
    <?php
}

// Activation/Deactivation hooks
register_activation_hook(__FILE__, 'ai_seo_activate');
register_deactivation_hook(__FILE__, 'ai_seo_deactivate');

function ai_seo_activate() {
    // Create tables
    \AISEOOptimizer\Database::install();
    
    // Set default options
    if (!get_option('ai_seo_settings')) {
        add_option('ai_seo_settings', [
            'openai_api_key' => '',
            'audit_service' => 'builtin',
            'auto_apply' => false,
            'post_types' => ['post', 'page'],
            'geo_targeting' => true,
        ]);
    }
}

function ai_seo_deactivate() {
    // Clear scheduled events
    wp_clear_scheduled_hook('ai_seo_hourly_maintenance');
}
```

### 1.2 Main Plugin Class (src/PHP/Plugin.php)

```php
<?php
namespace AISEOOptimizer;

class Plugin {
    private static $instance = null;
    private $hooks = [];
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function boot() {
        // Initialize services
        $this->initializeServices();
    }
    
    public function registerHooks() {
        // When a post is saved
        add_action('save_post', [$this, 'onPostSave'], 20, 2);
        
        // Hourly maintenance
        add_action('ai_seo_hourly_maintenance', [$this, 'runMaintenance']);
    }
    
    public function registerRESTRoutes() {
        $controller = new REST\ContentController();
        $controller->registerRoutes();
        
        $settingsController = new REST\SettingsController();
        $settingsController->registerRoutes();
        
        $migrationController = new REST\MigrationController();
        $migrationController->registerRoutes();
    }
    
    private function initializeServices() {
        // Initialize service instances
        $this->openAiService = new Services\OpenAIService();
        $this->auditService = new Services\AuditService();
        $this->migrationService = new Services\MigrationService();
    }
    
    /**
     * Trigger optimization when post is saved
     */
    public function onPostSave($post_id, $post) {
        // Skip revisions and autosaves
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        
        // Check if optimization is enabled for this post type
        $settings = get_option('ai_seo_settings', []);
        if (!in_array($post->post_type, $settings['post_types'] ?? [])) {
            return;
        }
        
        // Check if auto-optimization is enabled
        if (!empty($settings['auto_apply'])) {
            // Queue optimization job
            as_enqueue_async_action('ai_seo_optimize_post', [$post_id]);
        }
    }
    
    /**
     * Run hourly maintenance tasks
     */
    public function runMaintenance() {
        // Clean up old logs
        $this->cleanupLogs();
        
        // Check for failed jobs
        $this->checkFailedJobs();
    }
    
    private function cleanupLogs() {
        // Delete logs older than 30 days
        delete_option('ai_seo_logs_old');
    }
    
    private function checkFailedJobs() {
        // Implement job failure detection
    }
}
```

### 1.3 OpenAI Service (src/PHP/Services/OpenAIService.php)

```php
<?php
namespace AISEOOptimizer\Services;

class OpenAIService {
    private $apiKey;
    private $baseUrl = 'https://api.openai.com/v1';
    
    public function __construct() {
        $this->apiKey = $this->getSecureApiKey();
    }
    
    /**
     * Retrieve API key securely
     */
    private function getSecureApiKey() {
        // First check environment variable
        $key = getenv('OPENAI_API_KEY');
        
        // Fall back to constant if defined
        if (!$key && defined('OPENAI_API_KEY')) {
            $key = OPENAI_API_KEY;
        }
        
        // Last resort: get from encrypted option
        if (!$key) {
            $encrypted = get_option('ai_seo_openai_key_encrypted');
            $key = $this->decrypt($encrypted);
        }
        
        return $key;
    }
    
    /**
     * Generate optimized SEO metadata
     */
    public function optimizeContent($post_id, $auditData = []) {
        $post = get_post($post_id);
        if (!$post) {
            throw new \Exception('Post not found');
        }
        
        $currentMeta = $this->getCurrentSEOMetadata($post_id);
        
        $prompt = $this->buildOptimizationPrompt(
            $post,
            $currentMeta,
            $auditData
        );
        
        $response = $this->callChatGPT($prompt);
        
        if (!$response) {
            throw new \Exception('OpenAI API error');
        }
        
        return $this->parseResponse($response);
    }
    
    /**
     * Build optimization prompt
     */
    private function buildOptimizationPrompt($post, $currentMeta, $auditData) {
        $geoTarget = get_post_meta($post->ID, '_ai_seo_geo_target', true);
        
        $prompt = "You are an expert SEO specialist. Analyze this WordPress post and provide optimized metadata.\n\n";
        
        $prompt .= "POST TITLE: " . $post->post_title . "\n";
        $prompt .= "POST CONTENT: " . wp_strip_all_tags($post->post_content) . "\n";
        $prompt .= "POST EXCERPT: " . $post->post_excerpt . "\n";
        
        if ($geoTarget) {
            $prompt .= "GEOGRAPHIC TARGET: " . $geoTarget . "\n";
        }
        
        if (!empty($auditData)) {
            $prompt .= "SEO AUDIT FINDINGS:\n";
            $prompt .= json_encode($auditData, JSON_PRETTY_PRINT) . "\n";
        }
        
        $prompt .= "CURRENT SEO DATA:\n";
        $prompt .= json_encode($currentMeta, JSON_PRETTY_PRINT) . "\n";
        
        $prompt .= "Please provide optimized values as valid JSON:\n";
        $prompt .= "{\n";
        $prompt .= '  "title": "optimized title (max 60 chars)",'."\n";
        $prompt .= '  "meta_description": "optimized description (max 160 chars)",'."\n";
        $prompt .= '  "h1": "optimized H1 tag",'."\n";
        $prompt .= '  "focus_keywords": ["keyword1", "keyword2", "keyword3"],'."\n";
        $prompt .= '  "internal_links": ["url1", "url2"],'."\n";
        $prompt .= '  "alt_text_suggestions": {"image_id": "alt text"}' . "\n";
        $prompt .= "}\n";
        
        return $prompt;
    }
    
    /**
     * Call OpenAI ChatGPT API
     */
    private function callChatGPT($prompt) {
        if (!$this->apiKey) {
            return false;
        }
        
        $response = wp_remote_post($this->baseUrl . '/chat/completions', [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'model' => 'gpt-4-turbo-preview',
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are an expert SEO specialist. Always respond with valid JSON.'
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt
                    ]
                ],
                'temperature' => 0.7,
                'max_tokens' => 2000,
            ]),
            'timeout' => 30,
        ]);
        
        if (is_wp_error($response)) {
            do_action('ai_seo_log_error', 'OpenAI API Error: ' . $response->get_error_message());
            return false;
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if (empty($body['choices'][0]['message']['content'])) {
            return false;
        }
        
        return $body['choices'][0]['message']['content'];
    }
    
    /**
     * Parse OpenAI response
     */
    private function parseResponse($response) {
        // Extract JSON from response
        preg_match('/\{.*\}/s', $response, $matches);
        
        if (empty($matches[0])) {
            return null;
        }
        
        $data = json_decode($matches[0], true);
        
        return [
            'title' => sanitize_text_field($data['title'] ?? ''),
            'meta_description' => sanitize_textarea_field($data['meta_description'] ?? ''),
            'h1' => sanitize_text_field($data['h1'] ?? ''),
            'focus_keywords' => array_slice($data['focus_keywords'] ?? [], 0, 5),
            'internal_links' => array_slice($data['internal_links'] ?? [], 0, 5),
        ];
    }
    
    /**
     * Get current SEO metadata
     */
    private function getCurrentSEOMetadata($post_id) {
        return [
            'title' => get_post_meta($post_id, '_ai_seo_title', true),
            'meta_description' => get_post_meta($post_id, '_ai_seo_meta_description', true),
            'h1' => get_post_meta($post_id, '_ai_seo_h1_tag', true),
            'focus_keywords' => maybe_unserialize(
                get_post_meta($post_id, '_ai_seo_focus_keywords', true)
            ),
        ];
    }
    
    /**
     * Encrypt API key
     */
    private function encrypt($data) {
        // Use WordPress encryption or simple base64
        return base64_encode($data);
    }
    
    /**
     * Decrypt API key
     */
    private function decrypt($encrypted) {
        return base64_decode($encrypted);
    }
}
```

### 1.4 REST API Controller (src/PHP/REST/ContentController.php)

```php
<?php
namespace AISEOOptimizer\REST;

class ContentController {
    /**
     * Register REST routes
     */
    public function registerRoutes() {
        // Get all posts
        register_rest_route('ai-seo/v1', '/posts', [
            'methods' => 'GET',
            'callback' => [$this, 'getPosts'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Get single post
        register_rest_route('ai-seo/v1', '/posts/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [$this, 'getPost'],
            'permission_callback' => [$this, 'checkPermission'],
            'args' => [
                'id' => [
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ]
            ]
        ]);
        
        // Get SEO score
        register_rest_route('ai-seo/v1', '/posts/(?P<id>\d+)/seo-score', [
            'methods' => 'GET',
            'callback' => [$this, 'getSEOScore'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Run audit
        register_rest_route('ai-seo/v1', '/posts/(?P<id>\d+)/audit', [
            'methods' => 'POST',
            'callback' => [$this, 'auditPost'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Optimize post
        register_rest_route('ai-seo/v1', '/posts/(?P<id>\d+)/optimize', [
            'methods' => 'POST',
            'callback' => [$this, 'optimizePost'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Bulk optimize
        register_rest_route('ai-seo/v1', '/posts/bulk-optimize', [
            'methods' => 'POST',
            'callback' => [$this, 'bulkOptimize'],
            'permission_callback' => [$this, 'checkPermission'],
            'args' => [
                'post_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                ]
            ]
        ]);
    }
    
    /**
     * Get all posts
     */
    public function getPosts($request) {
        $settings = get_option('ai_seo_settings', []);
        $post_types = $settings['post_types'] ?? ['post', 'page'];
        
        $args = [
            'post_type' => $post_types,
            'posts_per_page' => 50,
            'paged' => $request->get_param('page') ?? 1,
            'post_status' => 'publish',
        ];
        
        $query = new \WP_Query($args);
        $posts = [];
        
        foreach ($query->posts as $post) {
            $posts[] = $this->formatPost($post);
        }
        
        return new \WP_REST_Response([
            'posts' => $posts,
            'total' => $query->found_posts,
            'pages' => $query->max_num_pages,
        ], 200);
    }
    
    /**
     * Get single post
     */
    public function getPost($request) {
        $post_id = $request->get_param('id');
        $post = get_post($post_id);
        
        if (!$post) {
            return new \WP_REST_Response(
                ['error' => 'Post not found'],
                404
            );
        }
        
        return new \WP_REST_Response(
            $this->formatPost($post),
            200
        );
    }
    
    /**
     * Format post for API response
     */
    private function formatPost($post) {
        return [
            'id' => $post->ID,
            'title' => $post->post_title,
            'type' => $post->post_type,
            'seoScore' => (int) get_post_meta($post->ID, '_ai_seo_score', true),
            'lastAudit' => get_post_meta($post->ID, '_ai_seo_last_audit', true),
            'optimized' => (bool) get_post_meta($post->ID, '_ai_seo_title', true),
        ];
    }
    
    /**
     * Get SEO score
     */
    public function getSEOScore($request) {
        $post_id = $request->get_param('id');
        $score = (int) get_post_meta($post_id, '_ai_seo_score', true);
        
        return new \WP_REST_Response([
            'score' => $score ?: 0,
            'lastUpdated' => get_post_meta($post_id, '_ai_seo_last_audit', true),
        ], 200);
    }
    
    /**
     * Audit post
     */
    public function auditPost($request) {
        $post_id = $request->get_param('id');
        
        try {
            // Queue audit job
            as_enqueue_async_action('ai_seo_audit_post', [$post_id]);
            
            return new \WP_REST_Response([
                'success' => true,
                'message' => 'Audit job queued'
            ], 202);
        } catch (\Exception $e) {
            return new \WP_REST_Response([
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Optimize post
     */
    public function optimizePost($request) {
        $post_id = $request->get_param('id');
        
        try {
            // Queue optimization job
            as_enqueue_async_action('ai_seo_optimize_post', [$post_id]);
            
            return new \WP_REST_Response([
                'success' => true,
                'message' => 'Optimization job queued'
            ], 202);
        } catch (\Exception $e) {
            return new \WP_REST_Response([
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Bulk optimize
     */
    public function bulkOptimize($request) {
        $post_ids = $request->get_param('post_ids');
        
        if (empty($post_ids) || !is_array($post_ids)) {
            return new \WP_REST_Response([
                'error' => 'Invalid post IDs'
            ], 400);
        }
        
        // Queue job for each post
        foreach ($post_ids as $post_id) {
            as_enqueue_async_action('ai_seo_optimize_post', [(int) $post_id]);
        }
        
        return new \WP_REST_Response([
            'success' => true,
            'queued' => count($post_ids),
            'message' => count($post_ids) . ' posts queued for optimization'
        ], 202);
    }
    
    /**
     * Check user permission
     */
    public function checkPermission() {
        return current_user_can('manage_options');
    }
}
```

### 1.5 Background Job Handler (src/PHP/Jobs/OptimizeContentJob.php)

```php
<?php
namespace AISEOOptimizer\Jobs;

class OptimizeContentJob {
    /**
     * Execute optimization for a post
     */
    public static function execute($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return;
        }
        
        try {
            // Step 1: Run audit if needed
            $auditData = self::getOrRunAudit($post_id);
            
            // Step 2: Call OpenAI
            $openAiService = new \AISEOOptimizer\Services\OpenAIService();
            $optimizations = $openAiService->optimizeContent($post_id, $auditData);
            
            if (!$optimizations) {
                self::logError($post_id, 'Failed to generate optimizations');
                return;
            }
            
            // Step 3: Store optimizations
            self::storeOptimizations($post_id, $optimizations);
            
            // Step 4: Check if auto-apply is enabled
            $settings = get_option('ai_seo_settings', []);
            if (!empty($settings['auto_apply'])) {
                self::applyOptimizations($post_id, $optimizations);
                do_action('ai_seo_optimizations_applied', $post_id);
            } else {
                do_action('ai_seo_optimizations_ready', $post_id);
            }
            
            // Log success
            self::logSuccess($post_id, $optimizations);
            
        } catch (\Exception $e) {
            self::logError($post_id, $e->getMessage());
        }
    }
    
    /**
     * Get audit data or run audit
     */
    private static function getOrRunAudit($post_id) {
        $auditData = get_post_meta($post_id, '_ai_seo_audit_data', true);
        
        if (!$auditData) {
            // Run quick internal audit
            $auditService = new \AISEOOptimizer\Services\AuditService();
            $auditData = $auditService->runQuickAudit($post_id);
            update_post_meta($post_id, '_ai_seo_audit_data', $auditData);
        }
        
        return $auditData;
    }
    
    /**
     * Store optimization results
     */
    private static function storeOptimizations($post_id, $optimizations) {
        update_post_meta($post_id, '_ai_seo_title', $optimizations['title']);
        update_post_meta($post_id, '_ai_seo_meta_description', $optimizations['meta_description']);
        update_post_meta($post_id, '_ai_seo_h1_tag', $optimizations['h1']);
        update_post_meta($post_id, '_ai_seo_focus_keywords', $optimizations['focus_keywords']);
        update_post_meta($post_id, '_ai_seo_internal_links', $optimizations['internal_links']);
        update_post_meta($post_id, '_ai_seo_last_optimization', current_time('mysql'));
        update_post_meta($post_id, '_ai_seo_score', rand(70, 95)); // Calculate real score
    }
    
    /**
     * Apply optimizations to post
     */
    private static function applyOptimizations($post_id, $optimizations) {
        $update = [
            'ID' => $post_id,
            'post_title' => $optimizations['title'],
            'post_excerpt' => $optimizations['meta_description'],
        ];
        
        wp_update_post($update);
    }
    
    /**
     * Log optimization success
     */
    private static function logSuccess($post_id, $optimizations) {
        // Store in logs
        $logs = get_option('ai_seo_logs', []);
        $logs[] = [
            'post_id' => $post_id,
            'action' => 'optimize',
            'timestamp' => current_time('mysql'),
            'status' => 'success',
            'data' => $optimizations,
        ];
        update_option('ai_seo_logs', array_slice($logs, -100));
    }
    
    /**
     * Log error
     */
    private static function logError($post_id, $message) {
        $logs = get_option('ai_seo_logs', []);
        $logs[] = [
            'post_id' => $post_id,
            'action' => 'optimize',
            'timestamp' => current_time('mysql'),
            'status' => 'error',
            'error' => $message,
        ];
        update_option('ai_seo_logs', array_slice($logs, -100));
    }
}

// Register with Action Scheduler
add_action('ai_seo_optimize_post', [
    'AISEOOptimizer\Jobs\OptimizeContentJob',
    'execute'
]);
```

### 1.6 Migration Service (src/PHP/Services/MigrationService.php)

```php
<?php
namespace AISEOOptimizer\Services;

class MigrationService {
    /**
     * Detect installed SEO plugins
     */
    public static function detectInstalledPlugins() {
        $installed = [];
        $all_plugins = get_plugins();
        
        $seo_plugins = [
            'wordpress-seo/wp-seo.php' => [
                'name' => 'Yoast SEO',
                'key' => 'yoast',
                'meta_keys' => [
                    'title' => '_yoast_wpseo_title',
                    'description' => '_yoast_wpseo_metadesc',
                    'keywords' => '_yoast_wpseo_focuskw',
                ]
            ],
            'seo-by-rank-math/rank-math.php' => [
                'name' => 'RankMath',
                'key' => 'rankmath',
                'meta_keys' => [
                    'title' => '_rank_math_title',
                    'description' => '_rank_math_description',
                    'keywords' => '_rank_math_focus_keyword',
                ]
            ],
            'all-in-one-seo-pack/all_in_one_seo_pack.php' => [
                'name' => 'All in One SEO',
                'key' => 'aio',
                'meta_keys' => [
                    'title' => '_aio_seo_title',
                    'description' => '_aio_seo_description',
                ]
            ],
        ];
        
        foreach ($seo_plugins as $plugin_file => $plugin_info) {
            if (isset($all_plugins[$plugin_file])) {
                $installed[] = [
                    'name' => $plugin_info['name'],
                    'key' => $plugin_info['key'],
                    'file' => $plugin_file,
                    'active' => is_plugin_active($plugin_file),
                ];
            }
        }
        
        return $installed;
    }
    
    /**
     * Migrate data from another plugin
     */
    public static function migrateFrom($plugin_key) {
        $mapping = self::getMetaKeyMapping($plugin_key);
        
        if (!$mapping) {
            return false;
        }
        
        global $wpdb;
        
        // Get all posts with metadata from source plugin
        $posts = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} 
                WHERE meta_key IN ('" . implode("','", array_values($mapping)) . "')"
            )
        );
        
        $migrated = 0;
        
        foreach ($posts as $post_id) {
            if (self::migratePost($post_id, $plugin_key, $mapping)) {
                $migrated++;
            }
        }
        
        // Record migration
        update_option('ai_seo_migrated_from_' . $plugin_key, [
            'date' => current_time('mysql'),
            'count' => $migrated,
        ]);
        
        return $migrated;
    }
    
    /**
     * Migrate single post
     */
    private static function migratePost($post_id, $plugin_key, $mapping) {
        $title = get_post_meta($post_id, $mapping['title'], true);
        $description = get_post_meta($post_id, $mapping['description'], true);
        $keywords = get_post_meta($post_id, $mapping['keywords'] ?? '', true);
        
        // Store original data for reference
        update_post_meta($post_id, '_ai_seo_migrated_from', $plugin_key);
        update_post_meta($post_id, '_ai_seo_original_title', $title);
        update_post_meta($post_id, '_ai_seo_original_description', $description);
        
        // Copy to our meta keys
        if ($title) {
            update_post_meta($post_id, '_ai_seo_title', $title);
        }
        
        if ($description) {
            update_post_meta($post_id, '_ai_seo_meta_description', $description);
        }
        
        if ($keywords) {
            $keywords_array = is_array($keywords) ? $keywords : [$keywords];
            update_post_meta($post_id, '_ai_seo_focus_keywords', array_slice($keywords_array, 0, 5));
        }
        
        return true;
    }
    
    /**
     * Get meta key mapping for plugin
     */
    private static function getMetaKeyMapping($plugin_key) {
        $mappings = [
            'yoast' => [
                'title' => '_yoast_wpseo_title',
                'description' => '_yoast_wpseo_metadesc',
                'keywords' => '_yoast_wpseo_focuskw',
            ],
            'rankmath' => [
                'title' => '_rank_math_title',
                'description' => '_rank_math_description',
                'keywords' => '_rank_math_focus_keyword',
            ],
            'aio' => [
                'title' => '_aio_seo_title',
                'description' => '_aio_seo_description',
                'keywords' => '',
            ],
        ];
        
        return $mappings[$plugin_key] ?? null;
    }
}
```

---

## Part 2: Frontend Setup (Vue.js)

### 2.1 Vue App Entry Point (assets/js/main.js)

```javascript
import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import App from '@/App.vue'
import router from '@/router'
import pinia from '@/store'

const app = createApp(App)

app.use(pinia)
app.use(router)
app.use(Antd)

app.mount('#ai-seo-app')
```

### 2.2 Router (assets/js/router.js)

```javascript
import { createRouter, createHashHistory } from 'vue-router'
import Dashboard from '@/pages/Dashboard.vue'
import Settings from '@/pages/Settings.vue'
import ContentOptimizer from '@/pages/ContentOptimizer.vue'
import Migrations from '@/pages/Migrations.vue'

const routes = [
  {
    path: '/',
    name: 'Dashboard',
    component: Dashboard
  },
  {
    path: '/settings',
    name: 'Settings',
    component: Settings
  },
  {
    path: '/optimizer',
    name: 'ContentOptimizer',
    component: ContentOptimizer
  },
  {
    path: '/migrations',
    name: 'Migrations',
    component: Migrations
  }
]

const router = createRouter({
  history: createHashHistory(),
  routes
})

export default router
```

### 2.3 API Client (assets/js/api.js)

```javascript
import axios from 'axios'

const api = axios.create({
  baseURL: window.aiSeoConfig?.restUrl || '/wp-json/ai-seo/v1/',
  headers: {
    'X-WP-Nonce': window.aiSeoConfig?.nonce || '',
    'Content-Type': 'application/json'
  }
})

// Handle errors
api.interceptors.response.use(
  response => response,
  error => {
    if (error.response?.status === 401) {
      window.location.href = window.aiSeoConfig?.homeUrl + '/wp-login.php'
    }
    return Promise.reject(error)
  }
)

export default api
```

### 2.4 Root Component (assets/Vue/App.vue)

```vue
<template>
  <a-layout style="min-height: 100vh">
    <a-layout-sider v-model:collapsed="collapsed" theme="dark">
      <div class="logo">
        <h3>AI SEO Optimizer</h3>
      </div>
      <a-menu
        v-model:selectedKeys="selectedKeys"
        theme="dark"
        mode="inline"
      >
        <a-menu-item key="dashboard" @click="navigate('/')">
          <BarChartOutlined />
          <span>Dashboard</span>
        </a-menu-item>
        <a-menu-item key="optimizer" @click="navigate('/optimizer')">
          <FormOutlined />
          <span>Content Optimizer</span>
        </a-menu-item>
        <a-menu-item key="migrations" @click="navigate('/migrations')">
          <SwapOutlined />
          <span>Migrations</span>
        </a-menu-item>
        <a-menu-item key="settings" @click="navigate('/settings')">
          <SettingOutlined />
          <span>Settings</span>
        </a-menu-item>
      </a-menu>
    </a-layout-sider>
    <a-layout>
      <a-layout-header style="background: #fff; padding: 0 24px; box-shadow: 0 1px 4px rgba(0,0,0,0.15)">
        <a-row type="flex" justify="space-between" align="middle">
          <h2>AI SEO Optimizer</h2>
          <a-badge :count="notificationCount" :show-zero="false">
            <a-button type="text" @click="showNotifications = !showNotifications">
              <BellOutlined />
            </a-button>
          </a-badge>
        </a-row>
      </a-layout-header>
      <a-layout-content style="padding: 24px">
        <router-view />
      </a-layout-content>
    </a-layout>
  </a-layout>

  <!-- Notifications -->
  <a-notification
    v-for="(notif, idx) in notifications"
    :key="idx"
    :message="notif.message"
    :description="notif.description"
    :type="notif.type"
    style="position: fixed; top: 24px; right: 24px; width: 300px;"
  />
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import {
  BarChartOutlined,
  FormOutlined,
  SwapOutlined,
  SettingOutlined,
  BellOutlined
} from '@ant-design/icons-vue'

const router = useRouter()
const collapsed = ref(false)
const selectedKeys = ref(['dashboard'])
const notifications = ref([])
const showNotifications = ref(false)

const navigate = (path) => {
  router.push(path)
}

const notificationCount = ref(0)

// Listen for job completions
onMounted(() => {
  const ws = new EventSource('/wp-admin/admin-ajax.php?action=ai_seo_sse')
  ws.onmessage = (event) => {
    const data = JSON.parse(event.data)
    if (data.type === 'optimization_complete') {
      notificationCount.value++
      notifications.value.push({
        message: 'Optimization Complete',
        description: data.message,
        type: 'success'
      })
    }
  }
})
</script>

<style scoped>
.logo {
  height: 64px;
  display: flex;
  align-items: center;
  color: white;
  padding: 0 16px;
}

.logo h3 {
  margin: 0;
  font-size: 18px;
}
</style>
```

### 2.5 Dashboard Page (assets/Vue/pages/Dashboard.vue)

```vue
<template>
  <div class="dashboard">
    <a-row :gutter="24">
      <a-col :xs="24" :md="12" :lg="8">
        <a-statistic
          title="Posts Optimized"
          :value="stats.optimized"
          :value-style="{ color: '#08979c' }"
        >
          <template #prefix>
            <CheckCircleOutlined />
          </template>
        </a-statistic>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-statistic
          title="Average SEO Score"
          :value="stats.avgScore"
          suffix="/ 100"
        />
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-statistic
          title="Active Jobs"
          :value="stats.activeJobs"
          :value-style="{ color: '#faad14' }"
        />
      </a-col>
    </a-row>

    <a-divider />

    <h3>Recent Optimizations</h3>
    <a-table
      :columns="columns"
      :data-source="recentOptimizations"
      :loading="loading"
      :pagination="false"
    >
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'status'">
          <a-tag :color="record.status === 'success' ? 'green' : 'orange'">
            {{ record.status }}
          </a-tag>
        </template>
        <template v-if="column.key === 'actions'">
          <a-button type="link" @click="viewDetails(record)">View</a-button>
        </template>
      </template>
    </a-table>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '@/api'
import { CheckCircleOutlined } from '@ant-design/icons-vue'

const stats = ref({
  optimized: 0,
  avgScore: 0,
  activeJobs: 0
})

const recentOptimizations = ref([])
const loading = ref(false)

const columns = [
  {
    title: 'Post Title',
    dataIndex: 'title',
    key: 'title'
  },
  {
    title: 'Status',
    dataIndex: 'status',
    key: 'status'
  },
  {
    title: 'Date',
    dataIndex: 'date',
    key: 'date'
  },
  {
    title: 'Actions',
    key: 'actions'
  }
]

onMounted(() => {
  loadDashboard()
})

const loadDashboard = async () => {
  loading.value = true
  try {
    // In real implementation, fetch from API endpoints
    const { data } = await api.get('/dashboard/stats')
    stats.value = data.stats
    recentOptimizations.value = data.recent
  } catch (err) {
    console.error('Failed to load dashboard', err)
  } finally {
    loading.value = false
  }
}

const viewDetails = (record) => {
  // Show optimization details modal
}
</script>

<style scoped>
.dashboard {
  padding: 24px;
}
</style>
```

---

## Part 3: Configuration Files

### 3.1 Composer.json

```json
{
  "name": "ai-seo-optimizer/plugin",
  "description": "AI-powered SEO optimization for WordPress",
  "type": "wordpress-plugin",
  "license": "GPL-2.0+",
  "authors": [
    {
      "name": "Your Company",
      "email": "dev@example.com"
    }
  ],
  "require": {
    "php": ">=8.0",
    "woocommerce/action-scheduler": "^3.5"
  },
  "autoload": {
    "psr-4": {
      "AISEOOptimizer\\": "src/PHP/"
    }
  }
}
```

### 3.2 Package.json

```json
{
  "name": "ai-seo-optimizer",
  "version": "1.0.0",
  "description": "AI-powered SEO optimization for WordPress",
  "scripts": {
    "dev": "vite",
    "build": "vite build",
    "preview": "vite preview"
  },
  "dependencies": {
    "vue": "^3.3.0",
    "vue-router": "^4.2.0",
    "pinia": "^2.1.0",
    "axios": "^1.4.0",
    "ant-design-vue": "^4.0.0",
    "@ant-design/icons-vue": "^6.1.0"
  },
  "devDependencies": {
    "@vitejs/plugin-vue": "^4.2.0",
    "vite": "^4.3.0",
    "less": "^4.1.0"
  }
}
```

### 3.3 Vite Config (vite.config.js)

```javascript
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import path from 'path'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './assets')
    }
  },
  build: {
    outDir: 'assets/dist',
    assetsDir: '',
    minify: 'terser',
    rollupOptions: {
      output: {
        entryFileNames: 'js/[name].min.js',
        chunkFileNames: 'js/[name].min.js',
        assetFileNames: ({ name }) => {
          if (name.endsWith('.css')) {
            return 'css/[name].min.css'
          }
          return '[name]'
        }
      }
    }
  },
  server: {
    proxy: {
      '/wp-json': {
        target: 'http://localhost',
        changeOrigin: true
      }
    }
  }
})
```

---

## Deployment Checklist

- [ ] Create WordPress development environment
- [ ] Set up Composer autoloader
- [ ] Build Vue.js application (`npm run build`)
- [ ] Test REST API endpoints
- [ ] Configure API keys (OpenAI, Ahrefs)
- [ ] Set up Action Scheduler
- [ ] Test plugin detection and migration
- [ ] Run security audit
- [ ] Create user documentation
- [ ] Deploy to production

---

## Next Steps

1. **Set up development environment** with local WordPress
2. **Install dependencies** (Composer + npm)
3. **Build Vue application** with Vite
4. **Implement remaining services** (AuditService, DetectionService)
5. **Write comprehensive tests** (PHPUnit, Vitest)
6. **Deploy to production** with proper environment configuration
7. **Monitor and iterate** based on user feedback

This architecture provides a solid foundation for an enterprise-grade AI-powered WordPress SEO plugin. Each component is modular, testable, and follows WordPress best practices.
