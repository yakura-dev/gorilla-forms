<?php
/**
 * PHPStan bootstrap — define constants that are set at runtime.
 */

define( 'GORILLA_FORMS_VERSION', '0.1.0' );
define( 'GORILLA_FORMS_PLUGIN_DIR', __DIR__ . '/' );
define( 'GORILLA_FORMS_PLUGIN_URL', 'https://example.com/wp-content/plugins/yakura-gorilla-forms/' );
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../../' );
}
