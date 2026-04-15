<?php
/**
 * Integration Test Bootstrap
 *
 * Loads the real WordPress test library (from wp-env container)
 * and activates the plugin so we can test with a real database.
 */

// Path to the WordPress test library (wp-env installs it here)
$_tests_dir = '/wordpress-phpunit/';

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
    echo "Could not find {$_tests_dir}/includes/functions.php\n";
    echo "Integration tests require wp-env to be running.\n";
    exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
    require dirname( __DIR__, 2 ) . '/yakura-gorilla-forms.php';
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// Start up the WP testing environment.
require $_tests_dir . '/includes/bootstrap.php';

/**
 * Base class for integration tests.
 * Extends WP_UnitTestCase which provides per-test DB transaction rollback.
 */
class Plugin_Integration_TestCase extends WP_UnitTestCase {

    /**
     * Ensure plugin tables exist before each test.
     */
    public function set_up(): void {
        parent::set_up();
        gorilla_forms_install_tables();
    }
}
