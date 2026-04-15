<?php
/**
 * REST API — settings and form endpoints.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register all REST routes.
 *
 * @return void
 */
function gorilla_forms_register_rest_routes(): void {
    $namespace = 'yakura-gorilla-forms/v1';

    // --- Settings ---
    register_rest_route($namespace, '/settings', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_settings',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_update_settings',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    // --- Forms ---
    register_rest_route($namespace, '/forms', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_forms',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_create_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<id>\d+)', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'PUT',
            'callback'            => 'gorilla_forms_rest_update_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'DELETE',
            'callback'            => 'gorilla_forms_rest_delete_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<id>\d+)/duplicate', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_duplicate_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/fields', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_fields',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    // --- Submissions (public) ---
    register_rest_route($namespace, '/forms/(?P<id>\d+)/submissions', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_submit_form',
            'permission_callback' => 'gorilla_forms_rest_can_access_public_form',
        ],
    ]);

    // --- Entries ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_entries',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/(?P<entry_id>\d+)', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_entry',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'PUT',
            'callback'            => 'gorilla_forms_rest_update_entry',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
        [
            'methods'             => 'DELETE',
            'callback'            => 'gorilla_forms_rest_delete_entry',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/templates', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_templates',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<id>\d+)/export', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_export_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/import', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_import_form',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/export', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_export_entries',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/counts', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_form_counts',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    // --- Drafts (public) ---
    register_rest_route($namespace, '/forms/(?P<id>\d+)/drafts', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_save_draft',
            'permission_callback' => 'gorilla_forms_rest_can_access_public_form',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<id>\d+)/drafts/(?P<token>[a-zA-Z0-9]+)', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_draft',
            'permission_callback' => 'gorilla_forms_rest_can_access_public_form',
        ],
        [
            'methods'             => 'DELETE',
            'callback'            => 'gorilla_forms_rest_delete_draft',
            'permission_callback' => 'gorilla_forms_rest_can_access_public_form',
        ],
    ]);

    // --- Coupon validation (public) ---
    register_rest_route($namespace, '/forms/(?P<id>\d+)/coupons/validate', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_validate_coupon',
            'permission_callback' => 'gorilla_forms_rest_can_access_public_form',
        ],
    ]);

    // --- Analytics ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/analytics', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_analytics', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/analytics/fields', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_field_analytics', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/analytics/funnel', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_funnel_analytics', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/analytics/track', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_track_analytics', 'permission_callback' => 'gorilla_forms_rest_can_track_analytics'],
    ]);

    // --- Integrations ---
    register_rest_route($namespace, '/integrations', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_integrations', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    // --- Feeds ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/feeds', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_feeds', 'permission_callback' => 'gorilla_forms_can_manage'],
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_create_feed', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    register_rest_route($namespace, '/feeds/(?P<id>\d+)', [
        ['methods' => 'PUT', 'callback' => 'gorilla_forms_rest_update_feed', 'permission_callback' => 'gorilla_forms_can_manage'],
        ['methods' => 'DELETE', 'callback' => 'gorilla_forms_rest_delete_feed', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    // --- SMTP Test ---
    register_rest_route($namespace, '/settings/smtp/test', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_test_smtp', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    // --- Revisions ---
    register_rest_route($namespace, '/forms/(?P<id>\d+)/revisions', [
        [
            'methods'             => 'GET',
            'callback'            => 'gorilla_forms_rest_get_revisions',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    register_rest_route($namespace, '/forms/(?P<id>\d+)/revisions/(?P<revision_id>\d+)/restore', [
        [
            'methods'             => 'POST',
            'callback'            => 'gorilla_forms_rest_restore_revision',
            'permission_callback' => 'gorilla_forms_can_manage',
        ],
    ]);

    // --- Stripe webhook ---
    register_rest_route($namespace, '/webhooks/stripe', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_stripe_webhook', 'permission_callback' => 'gorilla_forms_rest_can_receive_stripe_webhook'],
    ]);

    // --- PayPal endpoints ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/paypal/create-order', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_paypal_create_order', 'permission_callback' => 'gorilla_forms_rest_can_use_paypal_for_form'],
    ]);
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/paypal/capture-order', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_paypal_capture_order', 'permission_callback' => 'gorilla_forms_rest_can_use_paypal_for_form'],
    ]);

    // --- Refunds ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/(?P<entry_id>\d+)/refund', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_process_refund', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    // --- PDF ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/(?P<entry_id>\d+)/pdf', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_entry_pdf', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);

    // --- Workflows ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/workflow', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_workflow', 'permission_callback' => 'gorilla_forms_can_manage'],
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_save_workflow', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/(?P<entry_id>\d+)/workflow', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_workflow_state', 'permission_callback' => 'gorilla_forms_can_manage_or_workflow_assignee'],
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_workflow_action', 'permission_callback' => 'gorilla_forms_can_manage_or_workflow_assignee'],
    ]);
    register_rest_route($namespace, '/workflow/queue', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_approval_queue', 'permission_callback' => 'gorilla_forms_can_manage_or_workflow_assignee'],
    ]);

    // --- Public Entries ---
    register_rest_route($namespace, '/forms/(?P<form_id>\d+)/entries/public', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_get_public_entries', 'permission_callback' => 'gorilla_forms_rest_can_view_public_entries'],
    ]);

    // --- Migration ---
    register_rest_route($namespace, '/migration/sources', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_migration_sources', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/migration/sources/(?P<source>[a-z_]+)/forms', [
        ['methods' => 'GET', 'callback' => 'gorilla_forms_rest_migration_source_forms', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
    register_rest_route($namespace, '/migration/import', [
        ['methods' => 'POST', 'callback' => 'gorilla_forms_rest_migration_import', 'permission_callback' => 'gorilla_forms_can_manage'],
    ]);
}
add_action('rest_api_init', 'gorilla_forms_register_rest_routes');

/**
 * Permission callback: can the user manage forms?
 *
 * @return bool
 */
function gorilla_forms_can_manage(): bool {
    return current_user_can('manage_options');
}

/**
 * Permission callback: can the user manage forms OR is a logged-in workflow assignee?
 *
 * Allows non-admin users who are assigned as workflow approvers to access
 * workflow action routes. The per-entry authorization check in workflows.php
 * verifies the specific user is the assignee for the current step.
 *
 * @return bool
 */
function gorilla_forms_can_manage_or_workflow_assignee(): bool {
    return current_user_can('manage_options') || current_user_can('read');
}

/**
 * Get the public form referenced by the request, if it exists and is published.
 *
 * @param WP_REST_Request $request REST request.
 * @return array<string, mixed>|null
 */
function gorilla_forms_rest_get_public_form($request): ?array {
    $form_id = gorilla_forms_rest_get_request_form_id($request);
    if (!$form_id) {
        return null;
    }

    $form = gorilla_forms_get_form($form_id);
    if (!is_array($form) || ($form['status'] ?? '') !== 'published') {
        return null;
    }

    return $form;
}

/**
 * Get the form ID from common public REST route params.
 *
 * @param WP_REST_Request $request REST request.
 * @return int
 */
function gorilla_forms_rest_get_request_form_id($request): int {
    $form_id = absint($request->get_param('form_id'));
    if ($form_id > 0) {
        return $form_id;
    }

    return absint($request->get_param('id'));
}

/**
 * Get a normalized client IP for rate-limiting keys.
 *
 * @return string
 */
function gorilla_forms_rest_get_rate_limit_ip(): string {
    $ip = gorilla_forms_get_client_ip();
    return $ip !== '' ? $ip : '0.0.0.0';
}

/**
 * Permission callback for public form routes.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool
 */
function gorilla_forms_rest_can_access_public_form($request): bool {
    return gorilla_forms_rest_get_public_form($request) !== null;
}

/**
 * Permission callback for public entry listing.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool
 */
function gorilla_forms_rest_can_view_public_entries($request): bool {
    $form = gorilla_forms_rest_get_public_form($request);
    return is_array($form) && !empty($form['settings']['enable_public_entries']);
}

/**
 * Permission callback for analytics tracking.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool
 */
function gorilla_forms_rest_can_track_analytics($request): bool {
    if (!gorilla_forms_get_setting('enable_frontend_analytics', false)) {
        return false;
    }

    $params = $request->get_json_params();
    if (!is_array($params)) {
        return false;
    }

    $form_id = absint($params['form_id'] ?? 0);
    if ($form_id <= 0) {
        return false;
    }

    $form = gorilla_forms_get_form($form_id);
    return is_array($form) && ($form['status'] ?? '') === 'published';
}

/**
 * Permission callback for Stripe webhooks.
 *
 * @return bool
 */
function gorilla_forms_rest_can_receive_stripe_webhook(): bool {
    if (!class_exists('GorillaForms_Integration_Registry') || !class_exists('GorillaForms_Stripe_Integration')) {
        return false;
    }

    $registry = GorillaForms_Integration_Registry::instance();
    $stripe   = $registry->get('stripe');

    return $stripe instanceof GorillaForms_Stripe_Integration
        && $stripe->is_configured()
        && (string) $stripe->get_setting('webhook_secret') !== '';
}

/**
 * Get the active PayPal feed row for a form.
 *
 * @param int $form_id Form ID.
 * @return array<string, mixed>|null
 */
function gorilla_forms_rest_get_active_paypal_feed_row(int $form_id): ?array {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $feed_row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_feeds WHERE form_id = %d AND integration = 'paypal' AND is_active = 1 LIMIT 1", $form_id),
        ARRAY_A
    );

    return is_array($feed_row) ? $feed_row : null;
}

/**
 * Permission callback for PayPal checkout endpoints.
 *
 * @param WP_REST_Request $request REST request.
 * @return bool
 */
function gorilla_forms_rest_can_use_paypal_for_form($request): bool {
    if (!class_exists('GorillaForms_Integration_Registry') || !class_exists('GorillaForms_PayPal_Integration')) {
        return false;
    }

    $form = gorilla_forms_rest_get_public_form($request);
    if (!is_array($form)) {
        return false;
    }

    $registry = GorillaForms_Integration_Registry::instance();
    $paypal   = $registry->get('paypal');
    if (!$paypal instanceof GorillaForms_PayPal_Integration || !$paypal->is_configured()) {
        return false;
    }

    return gorilla_forms_rest_get_active_paypal_feed_row((int) $form['id']) !== null;
}

// ─── Settings Endpoints ─────────────────────────────────────────────────────

/**
 * GET /settings
 *
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_settings() {
    return new WP_REST_Response(gorilla_forms_get_settings(), 200);
}

/**
 * POST /settings
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_update_settings($request) {
    $params = $request->get_json_params();

    if (!is_array($params)) {
        return new WP_Error(
            'invalid_params',
            __('Invalid request body.', 'yakura-gorilla-forms'),
            ['status' => 400]
        );
    }

    $success = gorilla_forms_update_settings($params);

    if (!$success) {
        return new WP_Error(
            'update_failed',
            __('Failed to update settings.', 'yakura-gorilla-forms'),
            ['status' => 500]
        );
    }

    return new WP_REST_Response([
        'success'  => true,
        'message'  => __('Settings saved.', 'yakura-gorilla-forms'),
        'settings' => gorilla_forms_get_settings(),
    ], 200);
}

// ─── Forms Endpoints ────────────────────────────────────────────────────────

/**
 * GET /forms
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_forms($request) {
    $args = [
        'status'   => $request->get_param('status') ?? '',
        'search'   => $request->get_param('search') ?? '',
        'per_page' => $request->get_param('per_page') ?? 20,
        'page'     => $request->get_param('page') ?? 1,
        'orderby'  => $request->get_param('orderby') ?? 'created_at',
        'order'    => $request->get_param('order') ?? 'DESC',
    ];

    $result = gorilla_forms_get_forms($args);

    $response = new WP_REST_Response($result, 200);
    $response->header('X-WP-Total', (string) $result['total']);
    $response->header('X-WP-TotalPages', (string) $result['total_pages']);

    return $response;
}

/**
 * GET /forms/{id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_get_form($request) {
    $id   = (int) $request->get_param('id');
    $form = gorilla_forms_get_form($id);

    if ($form === null) {
        return new WP_Error(
            'form_not_found',
            __('Form not found.', 'yakura-gorilla-forms'),
            ['status' => 404]
        );
    }

    return new WP_REST_Response($form, 200);
}

/**
 * POST /forms
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_create_form($request) {
    $params = $request->get_json_params();

    if (!is_array($params)) {
        $params = [];
    }

    if (isset($params['schema'])) {
        if (!is_array($params['schema'])) {
            return new WP_Error('invalid_schema', __('Schema must be an object.', 'yakura-gorilla-forms'), ['status' => 400]);
        }
        $validation = gorilla_forms_validate_schema($params['schema']);
        if (is_wp_error($validation)) {
            return $validation;
        }
        $params['schema'] = gorilla_forms_sanitize_schema($params['schema']);
    }

    $result = gorilla_forms_create_form($params);

    if (is_wp_error($result)) {
        return $result;
    }

    $form = gorilla_forms_get_form($result);

    return new WP_REST_Response($form, 201);
}

/**
 * PUT /forms/{id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_update_form($request) {
    $id     = (int) $request->get_param('id');
    $params = $request->get_json_params();

    if (!is_array($params)) {
        return new WP_Error(
            'invalid_params',
            __('Invalid request body.', 'yakura-gorilla-forms'),
            ['status' => 400]
        );
    }

    if (isset($params['schema'])) {
        if (!is_array($params['schema'])) {
            return new WP_Error('invalid_schema', __('Schema must be an object.', 'yakura-gorilla-forms'), ['status' => 400]);
        }
        $validation = gorilla_forms_validate_schema($params['schema']);
        if (is_wp_error($validation)) {
            return $validation;
        }
        $params['schema'] = gorilla_forms_sanitize_schema($params['schema']);
    }

    $result = gorilla_forms_update_form($id, $params);

    if (is_wp_error($result)) {
        return $result;
    }

    $form = gorilla_forms_get_form($id);

    return new WP_REST_Response($form, 200);
}

/**
 * DELETE /forms/{id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_delete_form($request) {
    $id    = (int) $request->get_param('id');
    $force = (bool) $request->get_param('force');

    $success = gorilla_forms_delete_form($id, $force);

    if (!$success) {
        return new WP_Error(
            'delete_failed',
            __('Failed to delete form.', 'yakura-gorilla-forms'),
            ['status' => 500]
        );
    }

    return new WP_REST_Response(['deleted' => true, 'id' => $id], 200);
}

/**
 * POST /forms/{id}/duplicate
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_duplicate_form($request) {
    $id = (int) $request->get_param('id');

    $result = gorilla_forms_duplicate_form($id);

    if (is_wp_error($result)) {
        return $result;
    }

    $form = gorilla_forms_get_form($result);

    return new WP_REST_Response($form, 201);
}

/**
 * GET /fields
 *
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_fields() {
    return new WP_REST_Response([
        'types'      => gorilla_forms_get_field_types(),
        'categories' => gorilla_forms_get_field_categories(),
        'grouped'    => gorilla_forms_get_field_types_by_category(),
    ], 200);
}

/**
 * GET /templates
 */
/**
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_templates() {
    return new WP_REST_Response(gorilla_forms_get_templates(), 200);
}

/**
 * GET /forms/{id}/export
 */
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_export_form($request) {
    $id   = (int) $request->get_param('id');
    $data = gorilla_forms_export_form_json($id);

    if (empty($data)) {
        return new WP_Error('form_not_found', __('Form not found.', 'yakura-gorilla-forms'), ['status' => 404]);
    }

    return new WP_REST_Response($data, 200);
}

/**
 * POST /forms/import
 */
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_import_form($request) {
    $params = $request->get_json_params();

    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    $result = gorilla_forms_import_form_json($params);

    if (is_wp_error($result)) {
        return $result;
    }

    $form = gorilla_forms_get_form($result);
    return new WP_REST_Response($form, 201);
}

/**
 * GET /forms/{form_id}/entries/export — triggers CSV download
 */
/**
 * @param WP_REST_Request $request Request.
 * @return never
 */
function gorilla_forms_rest_export_entries($request) {
    $form_id = (int) $request->get_param('form_id');
    $status  = $request->get_param('status') ?? '';

    gorilla_forms_export_entries_csv($form_id, ['status' => $status]);
    exit; // exit() is called in export function, but just in case
}

/**
 * GET /forms/counts
 *
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_form_counts() {
    return new WP_REST_Response(gorilla_forms_get_form_counts(), 200);
}

// ─── Submission Endpoint ────────────────────────────────────────

/**
 * POST /forms/{id}/submissions (public)
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_submit_form($request) {
    $form_id = (int) $request->get_param('id');

    // Support both JSON and FormData (multipart) submissions
    $content_type = $request->get_content_type();
    $is_multipart = $content_type && strpos($content_type['value'] ?? '', 'multipart/form-data') !== false;

    if ($is_multipart) {
        // FormData submission (has file uploads)
        $values      = [];
        $body_params = $request->get_body_params();

        // Build a set of field types that send structured (array/object) data.
        // Only these fields should have their multipart string values JSON-decoded.
        // All other field types must be treated as literal strings to avoid corrupting
        // user input like '{"a":1}' or '[1,2]' typed into a text field.
        $structured_field_types = [];
        $form                   = gorilla_forms_get_form($form_id);
        if ($form && isset($form['schema']['fields'])) {
            $array_types = ['checkbox', 'name', 'address', 'repeater', 'product', 'coupon', 'likert', 'matrix', 'user_registration'];
            foreach ($form['schema']['fields'] as $field) {
                if (isset($field['id'], $field['type']) && in_array($field['type'], $array_types, true)) {
                    $structured_field_types[$field['id']] = true;
                }
            }
        }

        // values[field_id] comes as individual form fields
        if (isset($body_params['values']) && is_array($body_params['values'])) {
            foreach ($body_params['values'] as $key => $val) {
                // Only JSON-decode values for field types that actually produce arrays.
                if (is_string($val) && isset($structured_field_types[$key])) {
                    $decoded = json_decode($val, true);
                    if (is_array($decoded)) {
                        $values[$key] = $decoded;
                        continue;
                    }
                }
                $values[$key] = $val;
            }
        }
        $params      = [
            'values'              => $values,
            '_ff_hp'              => $body_params['_ff_hp'] ?? '',
            '_ff_t'               => $body_params['_ff_t'] ?? '',
            '_ff_turnstile_token' => $body_params['_ff_turnstile_token'] ?? '',
            '_ff_recaptcha_token' => $body_params['_ff_recaptcha_token'] ?? '',
        ];
        $file_params = $request->get_file_params();
    } else {
        $params      = $request->get_json_params();
        $file_params = [];
    }

    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    $result = gorilla_forms_process_submission($form_id, $params, $file_params);

    if (is_wp_error($result)) {
        $data   = $result->get_error_data();
        $status = isset($data['status']) ? $data['status'] : 400;

        $response = [
            'code'    => $result->get_error_code(),
            'message' => $result->get_error_message(),
        ];

        // Include validation errors
        if (isset($data['validation_errors'])) {
            $response['validation_errors'] = $data['validation_errors'];
        }

        return new WP_REST_Response($response, $status);
    }

    return new WP_REST_Response($result, 200);
}

// ─── Entry Endpoints ────────────────────────────────────────────

/**
 * GET /forms/{form_id}/entries
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_entries($request) {
    $form_id = (int) $request->get_param('form_id');

    $args = [
        'status'   => $request->get_param('status') ?? '',
        'per_page' => $request->get_param('per_page') ?? 20,
        'page'     => $request->get_param('page') ?? 1,
        'orderby'  => $request->get_param('orderby') ?? 'created_at',
        'order'    => $request->get_param('order') ?? 'DESC',
    ];

    $result = gorilla_forms_get_entries($form_id, $args);

    $response = new WP_REST_Response($result, 200);
    $response->header('X-WP-Total', (string) $result['total']);
    $response->header('X-WP-TotalPages', (string) $result['total_pages']);

    return $response;
}

/**
 * GET /forms/{form_id}/entries/{entry_id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_get_entry($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');

    $entry = gorilla_forms_get_entry($form_id, $entry_id);

    if ($entry === null) {
        return new WP_Error('entry_not_found', __('Entry not found.', 'yakura-gorilla-forms'), ['status' => 404]);
    }

    // Mark as read
    gorilla_forms_mark_entry_read($form_id, $entry_id);

    return new WP_REST_Response($entry, 200);
}

/**
 * PUT /forms/{form_id}/entries/{entry_id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_update_entry($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    $params   = $request->get_json_params();

    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Block modification of sensitive system columns via REST API
    $blocked_cols = [
        'id',
        'ip_address',
        'user_agent',
        'user_id',
        'source_url',
        'payment_status',
        'payment_amount',
        'payment_currency',
        'transaction_id',
        'created_at',
        'updated_at',
    ];
    $params       = array_diff_key($params, array_flip($blocked_cols));

    $result = gorilla_forms_update_entry($form_id, $entry_id, $params);

    if (is_wp_error($result)) {
        return $result;
    }

    $entry = gorilla_forms_get_entry($form_id, $entry_id);
    return new WP_REST_Response($entry, 200);
}

/**
 * DELETE /forms/{form_id}/entries/{entry_id}
 *
 * @param WP_REST_Request $request The incoming request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_delete_entry($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    $force    = (bool) $request->get_param('force');

    $success = gorilla_forms_delete_entry($form_id, $entry_id, $force);

    if (!$success) {
        return new WP_Error('delete_failed', __('Failed to delete entry.', 'yakura-gorilla-forms'), ['status' => 500]);
    }

    return new WP_REST_Response(['deleted' => true], 200);
}

// ─── SMTP Test Endpoint ─────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_test_smtp($request) {
    $params = $request->get_json_params();
    $to     = sanitize_email($params['to'] ?? '');
    if (empty($to)) {
        return new WP_Error('missing_email', 'Email address is required.', ['status' => 400]);
    }
    $result = GorillaForms_SMTP_Manager::instance()->send_test_email($to);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response(['success' => true, 'message' => 'Test email sent.'], 200);
}

// ─── Revision Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_revisions($request) {
    $form_id   = (int) $request->get_param('id');
    $revisions = gorilla_forms_get_revisions($form_id);
    return new WP_REST_Response($revisions, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_restore_revision($request) {
    $form_id     = (int) $request->get_param('id');
    $revision_id = (int) $request->get_param('revision_id');
    $result      = gorilla_forms_restore_revision($form_id, $revision_id);
    if (is_wp_error($result)) {
        return $result;
    }
    $form = gorilla_forms_get_form($form_id);
    return new WP_REST_Response($form, 200);
}

// ─── Draft Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_save_draft($request) {
    $form_id = (int) $request->get_param('id');
    $params  = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Rate limiting: max 10 draft saves per IP per minute
    $ip            = gorilla_forms_rest_get_rate_limit_ip();
    $transient_key = 'gf_draft_' . md5($ip);
    $hit_count     = (int) get_transient($transient_key);
    if ($hit_count >= 10) {
        return new WP_Error('rate_limit', __('Too many draft save requests. Please slow down.', 'yakura-gorilla-forms'), ['status' => 429]);
    }
    set_transient($transient_key, $hit_count + 1, 60);

    $result = gorilla_forms_save_draft($form_id, $params);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response($result, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_get_draft($request) {
    $form_id = (int) $request->get_param('id');
    $token   = sanitize_text_field($request->get_param('token'));
    $draft   = gorilla_forms_get_draft($form_id, $token);
    if (!$draft) {
        return new WP_Error('draft_not_found', __('Draft not found or expired.', 'yakura-gorilla-forms'), ['status' => 404]);
    }
    return new WP_REST_Response($draft, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_delete_draft($request) {
    $form_id = (int) $request->get_param('id');
    $token   = sanitize_text_field($request->get_param('token'));
    $success = gorilla_forms_delete_draft($form_id, $token);
    return new WP_REST_Response(['deleted' => $success], 200);
}

// ─── Coupon Endpoint ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_validate_coupon($request) {
    $form_id = (int) $request->get_param('id');
    $params  = $request->get_json_params();
    $code    = sanitize_text_field($params['code'] ?? '');
    if (empty($code)) {
        return new WP_Error('missing_code', __('Please enter a coupon code.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Rate limiting: max 10 coupon validation attempts per IP per minute
    $ip            = gorilla_forms_rest_get_rate_limit_ip();
    $transient_key = 'gf_coupon_' . md5($ip);
    $hit_count     = (int) get_transient($transient_key);
    if ($hit_count >= 10) {
        return new WP_Error('rate_limit', __('Too many coupon validation requests. Please slow down.', 'yakura-gorilla-forms'), ['status' => 429]);
    }
    set_transient($transient_key, $hit_count + 1, 60);

    $result = gorilla_forms_validate_coupon($code, $form_id);
    if (is_wp_error($result)) {
        // Return a generic error to prevent coupon enumeration (don't reveal whether
        // the code exists, is expired, or has exceeded its usage limit).
        return new WP_Error('invalid_coupon', __('Invalid or expired coupon.', 'yakura-gorilla-forms'), ['status' => 400]);
    }
    return new WP_REST_Response($result, 200);
}

// ─── Integration Endpoints ──────────────────────────────────────

/**
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_integrations() {
    $registry = GorillaForms_Integration_Registry::instance();
    return new WP_REST_Response($registry->to_array(), 200);
}

// ─── Feed Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_feeds($request) {
    global $wpdb;
    $form_id = (int) $request->get_param('form_id');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows  = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_feeds WHERE form_id = %d ORDER BY feed_order ASC", $form_id),
        ARRAY_A
    );
    $feeds = array_map(function ($row) {
        return [
            'id'                => (int) $row['id'],
            'form_id'           => (int) $row['form_id'],
            'integration'       => $row['integration'],
            'feed_name'         => $row['feed_name'],
            'config'            => json_decode($row['config_data'], true) ?: [],
            'conditional_logic' => json_decode($row['conditional_logic'], true),
            'is_active'         => (bool) $row['is_active'],
            'feed_order'        => (int) $row['feed_order'],
        ];
    }, $rows ?: []);
    return new WP_REST_Response($feeds, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_create_feed($request) {
    global $wpdb;
    $form_id = (int) $request->get_param('form_id');
    $params  = $request->get_json_params();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(gorilla_forms_table('feeds'), [
        'form_id'           => $form_id,
        'integration'       => sanitize_key($params['integration'] ?? ''),
        'feed_name'         => sanitize_text_field($params['feed_name'] ?? ''),
        'config_data'       => wp_json_encode($params['config'] ?? []),
        'conditional_logic' => !empty($params['conditional_logic']) ? wp_json_encode($params['conditional_logic']) : null,
        'is_active'         => 1,
        'feed_order'        => (int) ($params['feed_order'] ?? 0),
    ], ['%d', '%s', '%s', '%s', '%s', '%d', '%d']);
    if (!$result) {
        return new WP_Error('create_failed', 'Failed to create feed.', ['status' => 500]);
    }
    return new WP_REST_Response(['id' => (int) $wpdb->insert_id, 'form_id' => $form_id], 201);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_update_feed($request) {
    global $wpdb;
    $id     = (int) $request->get_param('id');
    $params = $request->get_json_params();
    $update = [];
    $format = [];
    if (isset($params['feed_name'])) {
        $update['feed_name'] = sanitize_text_field($params['feed_name']);
        $format[]            = '%s'; }
    if (isset($params['config'])) {
        $update['config_data'] = wp_json_encode($params['config']);
        $format[]              = '%s'; }
    if (isset($params['conditional_logic'])) {
        $update['conditional_logic'] = wp_json_encode($params['conditional_logic']);
        $format[]                    = '%s'; }
    if (isset($params['is_active'])) {
        $update['is_active'] = (int) $params['is_active'];
        $format[]            = '%d'; }
    if (isset($params['feed_order'])) {
        $update['feed_order'] = (int) $params['feed_order'];
        $format[]             = '%d'; }
    if (empty($update)) {
        return new WP_REST_Response(['updated' => false], 200);
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update(gorilla_forms_table('feeds'), $update, ['id' => $id], $format, ['%d']);
    return new WP_REST_Response(['updated' => true, 'id' => $id], 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_delete_feed($request) {
    global $wpdb;
    $id = (int) $request->get_param('id');
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->delete(gorilla_forms_table('feeds'), ['id' => $id], ['%d']);
    return new WP_REST_Response(['deleted' => true], 200);
}

// ─── Analytics Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_analytics($request) {
    $form_id    = (int) $request->get_param('form_id');
    $args       = ['start_date' => $request->get_param('start_date'), 'end_date' => $request->get_param('end_date')];
    $summary    = gorilla_forms_get_analytics_summary($form_id, array_filter($args));
    $timeseries = gorilla_forms_get_analytics_timeseries($form_id, array_filter($args));
    return new WP_REST_Response(['summary' => $summary, 'timeseries' => $timeseries], 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_field_analytics($request) {
    $form_id = (int) $request->get_param('form_id');
    $args    = ['start_date' => $request->get_param('start_date'), 'end_date' => $request->get_param('end_date')];
    return new WP_REST_Response(gorilla_forms_get_field_analytics($form_id, array_filter($args)), 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_funnel_analytics($request) {
    $form_id = (int) $request->get_param('form_id');
    $args    = ['start_date' => $request->get_param('start_date'), 'end_date' => $request->get_param('end_date')];
    return new WP_REST_Response(gorilla_forms_get_funnel_analytics($form_id, array_filter($args)), 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_track_analytics($request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_params', 'Invalid request body.', ['status' => 400]);
    }

    $form_id = (int) ($params['form_id'] ?? 0);
    if (!$form_id) {
        return new WP_Error('missing_form', 'Form ID required.', ['status' => 400]);
    }

    // Verify the form actually exists to prevent phantom form_id pollution
    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        return new WP_Error('form_not_found', 'Form not found.', ['status' => 404]);
    }

    // Rate limiting: max 30 tracking events per IP per form per minute
    $ip            = gorilla_forms_rest_get_rate_limit_ip();
    $transient_key = 'gf_track_' . md5($ip . '_' . $form_id);
    $hit_count     = (int) get_transient($transient_key);
    if ($hit_count >= 30) {
        return new WP_Error('rate_limit', 'Too many tracking requests. Please slow down.', ['status' => 429]);
    }

    $events = array_key_exists('events', $params) ? $params['events'] : null;
    if (!is_array($events)) {
        $events = [$params];
    }

    // Cap the number of events per request to prevent batch abuse
    $max_events_per_request = 30;
    $events                 = array_slice($events, 0, $max_events_per_request);

    // Count events against the rate limit (not just requests)
    $event_count = count($events);
    if ($hit_count + $event_count > 30) {
        // Allow only the remaining events within the limit
        $allowed     = max(0, 30 - $hit_count);
        $events      = array_slice($events, 0, $allowed);
        $event_count = count($events);
    }
    set_transient($transient_key, $hit_count + $event_count, 60);

    foreach ($events as $event) {
        $event['session_id'] = $event['session_id'] ?? ($params['session_id'] ?? '');
        gorilla_forms_record_analytics($form_id, $event);
    }
    return new WP_REST_Response(['recorded' => $event_count], 200);
}

// ─── Payment Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_stripe_webhook($request) {
    $registry = GorillaForms_Integration_Registry::instance();
    $stripe   = $registry->get('stripe');
    if (!$stripe || !($stripe instanceof GorillaForms_Stripe_Integration)) {
        return new WP_Error('not_configured', 'Stripe not configured.', ['status' => 400]);
    }
    return $stripe->handle_webhook($request);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_paypal_create_order($request) {
    $form_id  = (int) $request->get_param('form_id');
    $params   = $request->get_json_params();
    $registry = GorillaForms_Integration_Registry::instance();
    $paypal   = $registry->get('paypal');
    if (!$paypal || !($paypal instanceof GorillaForms_PayPal_Integration)) {
        return new WP_Error('not_configured', 'PayPal not configured.', ['status' => 400]);
    }
    $form = gorilla_forms_get_form($form_id);
    if (!$form) {
        return new WP_Error('form_not_found', 'Form not found.', ['status' => 404]);
    }
    $feed_row = gorilla_forms_rest_get_active_paypal_feed_row($form_id);
    if (!$feed_row) {
        return new WP_Error('no_feed', 'No PayPal feed configured.', ['status' => 400]);
    }
    $feed = ['config' => json_decode($feed_row['config_data'], true) ?: []];

    // Determine amount server-side from feed config, NOT from client
    $config       = $feed['config'];
    $amount_field = $config['amount_field'] ?? '';
    $entry_id     = (int) ($params['entry_id'] ?? 0);
    $amount       = 0;

    if (is_numeric($amount_field)) {
        // Fixed amount in feed config
        $amount = (float) $amount_field;
    } elseif ($entry_id > 0 && !empty($amount_field)) {
        // Amount from a field in the entry
        $entry = gorilla_forms_get_entry($form_id, $entry_id);
        if ($entry && isset($entry['fields'][$amount_field])) {
            $amount = (float) $entry['fields'][$amount_field];
        }
    }

    if ($amount <= 0) {
        return new WP_Error('invalid_amount', 'Could not determine payment amount from form configuration.', ['status' => 400]);
    }

    $result = $paypal->create_order($feed, $form, $amount, $entry_id);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response($result, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_paypal_capture_order($request) {
    $form_id  = (int) $request->get_param('form_id');
    $params   = $request->get_json_params();
    $order_id = sanitize_text_field($params['order_id'] ?? '');
    $entry_id = (int) ($params['entry_id'] ?? 0);
    if (empty($order_id)) {
        return new WP_Error('missing_order', 'Order ID required.', ['status' => 400]);
    }

    // Verify entry exists and belongs to this form
    if ($entry_id > 0) {
        $entry = gorilla_forms_get_entry($form_id, $entry_id);
        if (!$entry) {
            return new WP_Error('invalid_entry', 'Entry not found for this form.', ['status' => 400]);
        }
        // Prevent capturing against an entry that already has a completed payment
        if (!empty($entry['payment_status']) && $entry['payment_status'] === 'completed') {
            return new WP_Error('already_paid', 'This entry already has a completed payment.', ['status' => 400]);
        }
    }

    $registry = GorillaForms_Integration_Registry::instance();
    $paypal   = $registry->get('paypal');
    if (!$paypal || !($paypal instanceof GorillaForms_PayPal_Integration)) {
        return new WP_Error('not_configured', 'PayPal not configured.', ['status' => 400]);
    }
    $result = $paypal->capture_order($order_id, $form_id, $entry_id);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response($result, 200);
}

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_process_refund($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    $params   = $request->get_json_params();
    $amount   = (float) ($params['amount'] ?? 0);
    $reason   = sanitize_text_field($params['reason'] ?? '');
    $result   = gorilla_forms_process_refund($form_id, $entry_id, $amount, $reason);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response($result, 200);
}

// ─── PDF Endpoint ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return never
 */
function gorilla_forms_rest_entry_pdf($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    gorilla_forms_stream_entry_pdf($form_id, $entry_id);
    exit;
}

// ─── Workflow Endpoints ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_workflow($request) {
    $form_id  = (int) $request->get_param('form_id');
    $workflow = gorilla_forms_get_workflow($form_id);
    return new WP_REST_Response($workflow ?: ['steps' => []], 200);
}
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_save_workflow($request) {
    $form_id = (int) $request->get_param('form_id');
    $params  = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }
    $result = gorilla_forms_save_workflow($form_id, $params);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response(['id' => $result], 201);
}
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_get_workflow_state($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    $state    = gorilla_forms_get_workflow_state($form_id, $entry_id);

    // Non-admins can only view workflow state for entries assigned to them
    if (!current_user_can('manage_options') && $state && isset($state['assigned_to'])) {
        $assigned_to = (int) $state['assigned_to'];
        if ($assigned_to === 0) {
            // Unassigned — only admins can view
            return new WP_Error('not_authorized', 'Only administrators can view unassigned workflow items.', ['status' => 403]);
        }
        if ($assigned_to !== get_current_user_id()) {
            return new WP_Error('not_authorized', 'You are not authorized to view this workflow state.', ['status' => 403]);
        }
    }

    return new WP_REST_Response($state ?: ['status' => 'none'], 200);
}
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_workflow_action($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');
    $params   = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_params', __('Invalid request body.', 'yakura-gorilla-forms'), ['status' => 400]);
    }
    $action = sanitize_key($params['action'] ?? '');
    if (!$action) {
        return new WP_Error('missing_action', 'Action required.', ['status' => 400]);
    }
    $result = gorilla_forms_workflow_action($form_id, $entry_id, $action, $params);
    if (is_wp_error($result)) {
        return $result;
    }
    return new WP_REST_Response(['success' => true], 200);
}
/**
 * @return WP_REST_Response
 */
function gorilla_forms_rest_get_approval_queue() {
    // Admins see all pending approvals; non-admin assignees see only their own.
    if (current_user_can('manage_options')) {
        $approvals = gorilla_forms_get_all_pending_approvals();
    } else {
        $user_id   = get_current_user_id();
        $approvals = gorilla_forms_get_pending_approvals($user_id);
    }
    return new WP_REST_Response($approvals, 200);
}

// ─── Public Entries Endpoint ──────────────────────────────────────

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_get_public_entries($request) {
    $form_id = (int) $request->get_param('form_id');

    // Verify the form exists and has public entries enabled
    $form = gorilla_forms_get_form($form_id);
    if (!$form) {
        return new WP_Error('form_not_found', 'Form not found.', ['status' => 404]);
    }
    $form_settings = $form['settings'] ?? [];
    if (empty($form_settings['enable_public_entries'])) {
        return new WP_Error('not_allowed', 'Public entry viewing is not enabled for this form.', ['status' => 403]);
    }

    $args = [
        'status'   => 'active', // Only active entries, ignore client param
        'per_page' => min(50, max(1, (int) ($request->get_param('per_page') ?? 10))),
        'page'     => max(1, (int) ($request->get_param('page') ?? 1)),
        'orderby'  => 'created_at', // Fixed orderby, don't accept from client
        'order'    => $request->get_param('order') === 'ASC' ? 'ASC' : 'DESC',
    ];
    // Filter by user if own_only (only for logged-in users to prevent matching all anonymous entries)
    $own_only = (bool) $request->get_param('own_only');
    if ($own_only && is_user_logged_in()) {
        $args['user_id'] = get_current_user_id();
    } elseif ($own_only) {
        // Non-logged-in user requesting own entries → return empty
        return new WP_REST_Response(['items' => [], 'total' => 0, 'total_pages' => 0, 'page' => 1, 'per_page' => $args['per_page']], 200);
    }
    $result = gorilla_forms_get_entries($form_id, $args);

    // Strip sensitive data from public response
    $public_fields = $form_settings['public_entry_fields'] ?? [];
    if (!empty($result['items'])) {
        $result['items'] = array_map(function ($entry) use ($public_fields) {
            $safe = [
                'id'         => $entry['id'],
                'created_at' => $entry['created_at'],
                'fields'     => [],
            ];
            // Only include whitelisted fields
            if (!empty($public_fields) && !empty($entry['fields'])) {
                foreach ($public_fields as $fid) {
                    if (isset($entry['fields'][$fid])) {
                        $safe['fields'][$fid] = $entry['fields'][$fid];
                    }
                }
            } elseif (empty($public_fields)) {
                // No fields whitelisted — deny by default for security
                $safe['fields'] = [];
            }
            return $safe;
        }, $result['items']);
    }

    return new WP_REST_Response($result, 200);
}

// ─── Migration Endpoints ──────────────────────────────────────

/**
 * @return WP_REST_Response
 */
function gorilla_forms_rest_migration_sources() {
    return new WP_REST_Response(gorilla_forms_get_migration_sources(), 200);
}
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function gorilla_forms_rest_migration_source_forms($request) {
    $source = sanitize_key($request->get_param('source'));
    return new WP_REST_Response(gorilla_forms_get_source_forms($source), 200);
}
/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_migration_import($request) {
    $params    = $request->get_json_params();
    $source    = sanitize_key($params['source'] ?? '');
    $source_id = (int) ($params['source_form_id'] ?? 0);
    if (!$source || !$source_id) {
        return new WP_Error('missing_params', 'Source and form ID required.', ['status' => 400]);
    }
    $result = gorilla_forms_migrate_form($source, $source_id);
    if (is_wp_error($result)) {
        return $result;
    }
    $form = gorilla_forms_get_form($result);
    return new WP_REST_Response(['success' => true, 'form' => $form], 201);
}
