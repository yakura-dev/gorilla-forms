<?php
/**
 * PHPUnit Bootstrap — Dispatcher
 *
 * Routes to unit or integration bootstrap based on the active testsuite.
 * Determined by the PLUGIN_TESTSUITE env var or defaults to 'unit'.
 */

$testsuite = getenv('PLUGIN_TESTSUITE') ?: 'unit';

if ($testsuite === 'integration') {
    require_once __DIR__ . '/bootstrap-integration.php';
} else {
    require_once __DIR__ . '/bootstrap-unit.php';
}
