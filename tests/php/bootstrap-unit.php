<?php
/**
 * Unit Test Bootstrap
 *
 * Defines WordPress function stubs and loads source files.
 * No database, no WordPress core — fast and isolated.
 *
 * WP function behavior is controlled via $GLOBALS arrays that tests
 * can set before exercising the code under test.
 */

// Strict error reporting — surfaces undefined properties, missing args, etc.
error_reporting(E_ALL);
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
    throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

// Composer autoloader (for PHPUnit polyfills and test dependencies)
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

// Stubs
require_once __DIR__ . '/stubs/class-wp-error.php';
require_once __DIR__ . '/stubs/class-wp-rest-request.php';
require_once __DIR__ . '/stubs/class-wp-rest-response.php';

// ── Constants ───────────────────────────────────────────────────

if (!defined('ABSPATH')) {
    define('ABSPATH', '/tmp/wordpress/');
}
if (!defined('GORILLA_FORMS_VERSION')) {
    define('GORILLA_FORMS_VERSION', '0.1.0');
}
if (!defined('GORILLA_FORMS_PLUGIN_DIR')) {
    define('GORILLA_FORMS_PLUGIN_DIR', dirname(__DIR__, 2) . '/');
}
if (!defined('GORILLA_FORMS_PLUGIN_URL')) {
    define('GORILLA_FORMS_PLUGIN_URL', 'http://localhost/wp-content/plugins/yakura-gorilla-forms/');
}
if (!defined('GORILLA_FORMS_DB_VERSION')) {
    define('GORILLA_FORMS_DB_VERSION', '1.0.0');
}
if (!defined('GORILLA_FORMS_PLUGIN_FILE')) {
    define('GORILLA_FORMS_PLUGIN_FILE', dirname(__DIR__, 2) . '/yakura-gorilla-forms.php');
}
if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

// ── WordPress Function Stubs ────────────────────────────────────

// Hooks — no-ops for file-load-time registrations
function add_action(...$args) {}
function add_filter(...$args) {}
function do_action(...$args) {}
function register_rest_route(...$args) {}
function remove_all_actions(...$args) {}

function apply_filters()
{
    $args = func_get_args();
    return $args[1] ?? null;
}

// Escaping
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_url($url) {
    $url = trim((string) $url);
    if ($url === '') return '';
    if (preg_match('/^(https?|mailto|tel):/', $url)) return $url;
    if (strpos($url, '//') === 0) return $url;
    return '';
}

// Sanitization
function sanitize_text_field($str) { return trim(strip_tags((string) $str)); }
function sanitize_textarea_field($str) { return trim(strip_tags((string) $str)); }
function absint($val) { return abs((int) $val); }
function wp_unslash($value) {
    if (is_array($value)) return array_map('stripslashes', $value);
    return stripslashes((string) $value);
}
function wp_slash($value) {
    if (is_array($value)) return $value;
    return addslashes((string) $value);
}

// i18n
function __($text, $domain = 'default') { return $text; }
function _e($text, $domain = 'default') { echo $text; }
function esc_html__($text, $domain = 'default') { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html_e($text, $domain = 'default') { echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }

// Options — controlled via $GLOBALS['_test_options']
function get_option($key, $default = false)
{
    if (isset($GLOBALS['_test_options'][$key])) {
        return $GLOBALS['_test_options'][$key];
    }
    return $default;
}

function update_option($key, $value)
{
    $GLOBALS['_test_options'][$key] = $value;
    return true;
}

function delete_option($key)
{
    unset($GLOBALS['_test_options'][$key]);
    return true;
}

// Transients — controlled via $GLOBALS['_test_transients']
function get_transient($key)
{
    if (isset($GLOBALS['_test_transients'][$key])) {
        return $GLOBALS['_test_transients'][$key];
    }
    return false;
}

function set_transient($key, $value, $expiration = 0)
{
    $GLOBALS['_test_transients'][$key] = $value;
    return true;
}

function delete_transient($key)
{
    unset($GLOBALS['_test_transients'][$key]);
    return true;
}

// User capabilities — controlled via $GLOBALS['_test_user']
function current_user_can($capability, ...$args)
{
    $caps = $GLOBALS['_test_user']['caps'] ?? [];
    return in_array($capability, $caps, true);
}

// WP info
function get_bloginfo($show)
{
    $map = [
        'name'    => 'Test Site',
        'url'     => 'http://localhost',
        'version' => '6.7',
    ];
    return $map[$show] ?? '';
}

function rest_url($path = '')
{
    return 'http://localhost/wp-json/' . ltrim((string) $path, '/');
}

function admin_url($path = '')
{
    return 'http://localhost/wp-admin/' . ltrim((string) $path, '/');
}

function wp_create_nonce($action = '')
{
    return 'test-nonce-' . $action;
}

function wp_die($message = '')
{
    throw new \RuntimeException((string) $message);
}

function add_options_page(...$args) {}
function add_menu_page(...$args) {}
function add_submenu_page(...$args) {}
function add_media_page(...$args) {}

function wp_enqueue_script(...$args) {}
function wp_enqueue_style(...$args) {}
function wp_localize_script(...$args) {}

function register_activation_hook(...$args) {}
function register_deactivation_hook(...$args) {}
function dbDelta(...$args) {}

// JSON
function wp_json_encode($data, $options = 0, $depth = 512) { return json_encode($data, $options, $depth); }

// Sanitization extras
function sanitize_key($key) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
function sanitize_title($title) { return preg_replace('/[^a-z0-9\-]/', '', str_replace(' ', '-', strtolower(trim(strip_tags((string) $title))))); }

// User
function get_current_user_id() { return $GLOBALS['_test_user']['id'] ?? 1; }

// Time
function current_time($type, $gmt = false) {
    if ($type === 'mysql') return gmdate('Y-m-d H:i:s');
    if ($type === 'timestamp') return time();
    return gmdate('Y-m-d H:i:s');
}

// WP Error check
function is_wp_error($thing) { return $thing instanceof WP_Error; }

// Misc
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'http://localhost/wp-content/plugins/' . basename(dirname($file)) . '/'; }

// ── Base Test Case ──────────────────────────────────────────────

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Base class for unit tests — resets all globals in set_up().
 */
class Plugin_Unit_TestCase extends TestCase
{
    protected function set_up()
    {
        parent::set_up();
        global $wpdb;
        // Restore the original $wpdb stub in case a previous test replaced it.
        // This prevents cross-test pollution from custom $wpdb stubs.
        if (isset($GLOBALS['_original_wpdb'])) {
            $wpdb = $GLOBALS['_original_wpdb'];
            $GLOBALS['wpdb'] = $wpdb;
        }
        $GLOBALS['_test_options']    = [];
        $GLOBALS['_test_transients'] = [];
        $GLOBALS['_test_user']       = ['caps' => ['manage_options']];
        $wpdb->insert_count         = 0;
    }

    protected function tear_down()
    {
        parent::tear_down();
    }
}

// ── Load source files ───────────────────────────────────────────

require_once dirname(__DIR__, 2) . '/includes/settings.php';
require_once dirname(__DIR__, 2) . '/includes/database.php';
require_once dirname(__DIR__, 2) . '/includes/custom-fields-api.php';
require_once dirname(__DIR__, 2) . '/includes/fields.php';
require_once dirname(__DIR__, 2) . '/includes/schema.php';
require_once dirname(__DIR__, 2) . '/includes/forms.php';
require_once dirname(__DIR__, 2) . '/includes/validation.php';
require_once dirname(__DIR__, 2) . '/includes/merge-tags.php';
require_once dirname(__DIR__, 2) . '/includes/conditional-logic-evaluator.php';
require_once dirname(__DIR__, 2) . '/includes/coupons.php';
require_once dirname(__DIR__, 2) . '/includes/export.php';
require_once dirname(__DIR__, 2) . '/includes/drafts.php';
require_once dirname(__DIR__, 2) . '/includes/frontend-editing.php';
require_once dirname(__DIR__, 2) . '/includes/spam.php';
require_once dirname(__DIR__, 2) . '/includes/submission.php';
require_once dirname(__DIR__, 2) . '/includes/calculation.php';
require_once dirname(__DIR__, 2) . '/includes/notifications.php';
require_once dirname(__DIR__, 2) . '/includes/inventory.php';
require_once dirname(__DIR__, 2) . '/includes/migration.php';
require_once dirname(__DIR__, 2) . '/includes/entries.php';
require_once dirname(__DIR__, 2) . '/includes/analytics.php';
require_once dirname(__DIR__, 2) . '/includes/rest-api.php';

// Stubs for notifications/merge-tags
function home_url($path = '') { return 'http://localhost' . $path; }
function wp_mail(...$args) { return true; }
function wp_schedule_single_event(...$args) {}
function wp_next_scheduled(...$args) { return false; }
function wp_schedule_event(...$args) {}

// Stubs for submission/entry/shortcode functions
function is_email($email) { return (bool) filter_var($email, FILTER_VALIDATE_EMAIL); }
function sanitize_email($email) { return filter_var($email, FILTER_SANITIZE_EMAIL); }
function esc_url_raw($url) { return filter_var($url, FILTER_SANITIZE_URL); }
function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
function wp_get_referer() { return false; }
function shortcode_atts($defaults, $atts, $shortcode = '') { return array_merge($defaults, (array) $atts); }
function add_shortcode(...$args) {}
function get_current_screen() { return null; }
if (!function_exists('mb_strlen')) { function mb_strlen($str) { return strlen($str); } }

// WP utility stubs
function wp_kses_post($data) { return strip_tags((string) $data, '<b><i><em><strong><a><p><br><ul><ol><li><h1><h2><h3><h4><h5><h6><blockquote><pre><code><img><table><tr><td><th><thead><tbody><span><div>'); }
function wp_parse_args($args, $defaults = []) {
    if (is_string($args)) { parse_str($args, $args); }
    return array_merge($defaults, (array) $args);
}
function is_user_logged_in() { return ($GLOBALS['_test_user']['id'] ?? 0) > 0; }
function wp_generate_password($length = 24, $special = true) { return bin2hex(random_bytes((int) ceil($length / 2))); }
function wp_remote_post($url, $args = []) { return $GLOBALS['_test_remote_response'] ?? ['body' => '{}', 'response' => ['code' => 200]]; }
function wp_remote_get($url, $args = []) { return $GLOBALS['_test_remote_response'] ?? ['body' => '{}', 'response' => ['code' => 200]]; }
function wp_remote_request($url, $args = []) { return $GLOBALS['_test_remote_response'] ?? ['body' => '{}', 'response' => ['code' => 200]]; }
function wp_remote_retrieve_body($response) { return is_array($response) ? ($response['body'] ?? '') : ''; }
function wp_remote_retrieve_response_code($response) { return is_array($response) ? ($response['response']['code'] ?? 200) : 200; }
function sanitize_file_name($name) { return preg_replace('/[^a-z0-9_\-.]/', '', strtolower((string) $name)); }
function wp_hash($data) { return hash('sha256', $data . 'test-salt'); }
function add_query_arg(...$args) {
    if (count($args) === 3) { return $args[2] . '?' . urlencode($args[0]) . '=' . urlencode($args[1]); }
    if (count($args) === 2 && is_array($args[0])) { return $args[1] . '?' . http_build_query($args[0]); }
    if (count($args) === 1 && is_array($args[0])) { return '?' . http_build_query($args[0]); }
    return $args[0] ?? '';
}
function username_exists($username) { return $GLOBALS['_test_existing_users'][$username] ?? false; }
function email_exists($email) { return $GLOBALS['_test_existing_emails'][$email] ?? false; }

// Post / user / migration stubs
function get_post($id) { return $GLOBALS['_test_posts'][$id] ?? null; }
function get_posts($args = []) { return $GLOBALS['_test_posts_query'] ?? []; }
function get_users($args = []) { return $GLOBALS['_test_users_query'] ?? []; }
function wp_insert_user($userdata) { return $GLOBALS['_test_insert_user_result'] ?? 1; }
function wp_new_user_notification(...$args) {}
function wp_set_auth_cookie(...$args) {}
function sanitize_user($user) { return preg_replace('/[^a-z0-9_.\-@]/', '', strtolower($user)); }
function maybe_unserialize($data) {
    if (is_serialized($data)) { return @unserialize($data); }
    return $data;
}
function is_serialized($data) {
    if (!is_string($data)) return false;
    $data = trim($data);
    if ($data === 'N;') return true;
    if (preg_match('/^[aOsidb]:/', $data)) return true;
    return false;
}
function wp_set_object_terms(...$args) { return []; }
function wp_insert_post($postarr, $wp_error = false) { return $GLOBALS['_test_insert_post_result'] ?? 1; }

if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); }
if (!defined('ARRAY_A')) { define('ARRAY_A', 'ARRAY_A'); }
if (!defined('ARRAY_N')) { define('ARRAY_N', 'ARRAY_N'); }
if (!defined('OBJECT')) { define('OBJECT', 'OBJECT'); }

// Minimal $wpdb stub for functions that reference it at load time or in simple queries
global $wpdb;
$wpdb = new class {
    public $prefix = 'wp_';
    public $posts = 'wp_posts';
    public $last_error = '';
    public $insert_id = 0;
    /** @var int Counter for insert calls — used by tests to verify DB writes */
    public $insert_count = 0;
    public function prepare($query, ...$args) {
        if (empty($args)) return $query;
        $q = $query;
        foreach ($args as $arg) {
            $pos = strpos($q, '%s');
            if ($pos === false) $pos = strpos($q, '%d');
            if ($pos === false) $pos = strpos($q, '%f');
            if ($pos !== false) {
                $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
            }
        }
        return $q;
    }
    public function get_var($query = null) { return null; }
    public function get_row($query = null, $output = OBJECT) { return null; }
    public function get_results($query = null, $output = OBJECT) { return []; }
    public function get_col($query = null) { return []; }
    public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
    public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
    public function delete($table, $where, $where_format = null) { return 1; }
    public function query($query) { return 1; }
    public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
    public function esc_like($text) { return addcslashes($text, '_%\\'); }
};

// Save the original $wpdb stub so tests that replace it can be cleaned up.
$GLOBALS['_original_wpdb'] = $wpdb;
