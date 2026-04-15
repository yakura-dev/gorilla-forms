<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get the workflow configuration for a form.
 *
 * @return array<string, mixed>|null
 */
function gorilla_forms_get_workflow(int $form_id): ?array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$wpdb->prefix}gf_workflows"));
    if (!$table_exists) {
        return null;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_workflows WHERE form_id = %d AND is_active = 1 ORDER BY id DESC LIMIT 1", $form_id),
        ARRAY_A
    );
    if (!$row) {
        return null;
    }

    return [
        'id'    => (int) $row['id'],
        'name'  => $row['name'],
        'steps' => json_decode($row['steps_data'], true) ?: [],
    ];
}

/**
 * Save a workflow for a form.
 *
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $data    Workflow data.
 * @return int|WP_Error
 */
function gorilla_forms_save_workflow(int $form_id, array $data): int|WP_Error {
    global $wpdb;

    // Deactivate existing workflows for this form
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update(gorilla_forms_table('workflows'), ['is_active' => 0], ['form_id' => $form_id]);

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(gorilla_forms_table('workflows'), [
        'form_id'    => $form_id,
        'name'       => sanitize_text_field($data['name'] ?? 'Approval Workflow'),
        'steps_data' => wp_json_encode($data['steps'] ?? []),
        'is_active'  => 1,
        'created_at' => current_time('mysql', true),
        'updated_at' => current_time('mysql', true),
    ]);

    return $result ? (int) $wpdb->insert_id : new WP_Error('save_failed', 'Failed to save workflow.');
}

/**
 * Start a workflow for an entry.
 */
function gorilla_forms_start_workflow(int $form_id, int $entry_id): void {
    $workflow = gorilla_forms_get_workflow($form_id);
    if (!$workflow || empty($workflow['steps'])) {
        return;
    }

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$wpdb->prefix}gf_workflow_instances"));
    if (!$table_exists) {
        return;
    }

    $first_step = $workflow['steps'][0] ?? [];
    $assignee   = gorilla_forms_resolve_workflow_assignee($first_step);
    $due_date   = !empty($first_step['dueDays'])
        ? gmdate('Y-m-d H:i:s', time() + ((int) $first_step['dueDays'] * DAY_IN_SECONDS))
        : null;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(gorilla_forms_table('workflow_instances'), [
        'workflow_id'  => $workflow['id'],
        'form_id'      => $form_id,
        'entry_id'     => $entry_id,
        'current_step' => 0,
        'status'       => 'pending',
        'assigned_to'  => $assignee,
        'due_date'     => $due_date,
        'created_at'   => current_time('mysql', true),
        'updated_at'   => current_time('mysql', true),
    ]);

    // Update entry status
    gorilla_forms_update_entry($form_id, $entry_id, ['status' => 'pending_approval']);
    gorilla_forms_log_entry_event($form_id, $entry_id, 'workflow_started', ['workflow_id' => $workflow['id']]);
}

/**
 * Take a workflow action (approve, reject, request_changes).
 *
 * @param int                  $form_id  Form ID.
 * @param int                  $entry_id Entry ID.
 * @param string               $action   Action.
 * @param array<string, mixed> $data     Extra data.
 * @return true|WP_Error
 */
function gorilla_forms_workflow_action(int $form_id, int $entry_id, string $action, array $data = []): true|WP_Error {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $instance = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_workflow_instances WHERE form_id = %d AND entry_id = %d AND status = 'pending' ORDER BY id DESC LIMIT 1", $form_id, $entry_id),
        ARRAY_A
    );

    if (!$instance) {
        return new WP_Error('no_workflow', 'No pending workflow found.');
    }

    $workflow = gorilla_forms_get_workflow($form_id);
    if (!$workflow) {
        return new WP_Error('no_workflow', 'Workflow not found.');
    }

    $steps              = $workflow['steps'] ?? [];
    $current_step_index = (int) $instance['current_step'];
    $current_step       = $steps[$current_step_index] ?? [];

    // Verify action is allowed
    $allowed_actions = $current_step['actions'] ?? ['approve', 'reject'];
    if (!in_array($action, $allowed_actions, true)) {
        return new WP_Error('invalid_action', 'This action is not allowed at the current step.');
    }

    $user_id = get_current_user_id();

    // Verify the current user is the assigned approver (or has manage_options as fallback)
    $assigned_to = (int) ($instance['assigned_to'] ?? 0);
    if ($assigned_to === 0 && !current_user_can('manage_options')) {
        return new WP_Error('not_authorized', 'No approver is assigned for this step. Only administrators can act on unassigned items.', ['status' => 403]);
    }
    if ($assigned_to > 0 && $assigned_to !== $user_id && !current_user_can('manage_options')) {
        return new WP_Error('not_authorized', 'You are not the assigned approver for this step.', ['status' => 403]);
    }
    $notes = sanitize_textarea_field($data['notes'] ?? '');

    switch ($action) {
        case 'approve':
            $next_step_index = $current_step_index + 1;
            if ($next_step_index < count($steps)) {
                // Advance to next step
                $next_step = $steps[$next_step_index];
                $assignee  = gorilla_forms_resolve_workflow_assignee($next_step);
                $due_date  = !empty($next_step['dueDays'])
                    ? gmdate('Y-m-d H:i:s', time() + ((int) $next_step['dueDays'] * DAY_IN_SECONDS))
                    : null;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(gorilla_forms_table('workflow_instances'), [
                    'current_step' => $next_step_index,
                    'assigned_to'  => $assignee,
                    'due_date'     => $due_date,
                    'updated_at'   => current_time('mysql', true),
                ], ['id' => $instance['id']]);
            } else {
                // Final approval
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->update(gorilla_forms_table('workflow_instances'), [
                    'status'     => 'approved',
                    'updated_at' => current_time('mysql', true),
                ], ['id' => $instance['id']]);
                gorilla_forms_update_entry($form_id, $entry_id, ['status' => 'approved']);
            }
            break;

        case 'reject':
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(gorilla_forms_table('workflow_instances'), [
                'status'     => 'rejected',
                'updated_at' => current_time('mysql', true),
            ], ['id' => $instance['id']]);
            gorilla_forms_update_entry($form_id, $entry_id, ['status' => 'rejected']);
            break;

        case 'request_changes':
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update(gorilla_forms_table('workflow_instances'), [
                'status'     => 'changes_requested',
                'updated_at' => current_time('mysql', true),
            ], ['id' => $instance['id']]);
            gorilla_forms_update_entry($form_id, $entry_id, ['status' => 'changes_requested']);
            break;
    }

    gorilla_forms_log_entry_event($form_id, $entry_id, 'workflow_action', [
        'action'  => $action,
        'user_id' => $user_id,
        'notes'   => $notes,
        'step'    => $current_step_index,
    ]);

    return true;
}

/**
 * Get the workflow state for an entry.
 *
 * @return array<string, mixed>|null
 */
function gorilla_forms_get_workflow_state(int $form_id, int $entry_id): ?array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$wpdb->prefix}gf_workflow_instances"));
    if (!$table_exists) {
        return null;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_workflow_instances WHERE form_id = %d AND entry_id = %d ORDER BY id DESC LIMIT 1", $form_id, $entry_id),
        ARRAY_A
    );
    if (!$row) {
        return null;
    }

    return [
        'id'           => (int) $row['id'],
        'status'       => $row['status'],
        'current_step' => (int) $row['current_step'],
        'assigned_to'  => (int) $row['assigned_to'],
        'due_date'     => $row['due_date'],
        'created_at'   => $row['created_at'],
        'updated_at'   => $row['updated_at'],
    ];
}

/**
 * Get pending approvals for a user.
 *
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_pending_approvals(int $user_id): array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$wpdb->prefix}gf_workflow_instances"));
    if (!$table_exists) {
        return [];
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_workflow_instances WHERE assigned_to = %d AND status = 'pending' ORDER BY created_at DESC", $user_id),
        ARRAY_A
    );

    return is_array($rows) ? array_map(function ($row) {
        return [
            'id'           => (int) $row['id'],
            'form_id'      => (int) $row['form_id'],
            'entry_id'     => (int) $row['entry_id'],
            'current_step' => (int) $row['current_step'],
            'due_date'     => $row['due_date'],
            'created_at'   => $row['created_at'],
        ];
    }, $rows) : [];
}

/**
 * Get all pending approvals (admin view).
 *
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_all_pending_approvals(): array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$wpdb->prefix}gf_workflow_instances"));
    if (!$table_exists) {
        return [];
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        "SELECT * FROM {$wpdb->prefix}gf_workflow_instances WHERE status = 'pending' ORDER BY created_at DESC",
        ARRAY_A
    );

    return is_array($rows) ? array_map(function ($row) {
        return [
            'id'           => (int) $row['id'],
            'form_id'      => (int) $row['form_id'],
            'entry_id'     => (int) $row['entry_id'],
            'current_step' => (int) $row['current_step'],
            'assigned_to'  => (int) $row['assigned_to'],
            'due_date'     => $row['due_date'],
            'created_at'   => $row['created_at'],
        ];
    }, $rows) : [];
}

/**
 * @param array<string, mixed> $step Workflow step.
 */
function gorilla_forms_resolve_workflow_assignee(array $step): int {
    $type  = $step['assigneeType'] ?? 'user';
    $value = $step['assigneeValue'] ?? '';

    if ($type === 'user') {
        $user_id = (int) $value;
        if ($user_id === 0) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('[Yakura Gorilla Forms] Workflow assignee resolution failed: assignee type is "user" but no valid user ID was provided.');
        }
        return $user_id;
    }
    if ($type === 'role') {
        // Get the first user with this role
        $users = get_users(['role' => (string) $value, 'number' => 1]);
        if (empty($users)) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log(sprintf('[Yakura Gorilla Forms] Workflow assignee resolution failed: no users found with role "%s".', sanitize_text_field((string) $value)));
            return 0;
        }
        return $users[0]->ID;
    }

    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    error_log(sprintf('[Yakura Gorilla Forms] Workflow assignee resolution failed: unknown assignee type "%s".', sanitize_text_field($type)));
    return 0;
}

// Hook into submission to start workflows
add_action('gorilla_forms/entry/after_save', function ($form_id, $entry_id) {
    gorilla_forms_start_workflow($form_id, $entry_id);
}, 20, 2);
