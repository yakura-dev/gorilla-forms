<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Server-side conditional logic evaluator.
 * Mirrors the frontend conditional-logic.ts evaluator.
 */

/**
 * @param array<string, mixed> $logic  Logic config.
 * @param array<string, mixed> $values Field values.
 */
function gorilla_forms_evaluate_conditional_logic(array $logic, array $values): bool {
    if (empty($logic['rules'])) {
        return true;
    }
    return gorilla_forms_evaluate_logic_group($logic, $values);
}

/**
 * @param array<string, mixed> $group  Logic group.
 * @param array<string, mixed> $values Field values.
 */
function gorilla_forms_evaluate_logic_group(array $group, array $values, int $depth = 0): bool {
    if (empty($group['rules'])) {
        return true;
    }

    // Prevent excessive recursion from deeply nested or circular logic rules
    if ($depth > 10) {
        return true;
    }

    $results = [];
    foreach ($group['rules'] as $rule) {
        if (isset($rule['rules'])) {
            // Nested group
            $results[] = gorilla_forms_evaluate_logic_group($rule, $values, $depth + 1);
        } else {
            $results[] = gorilla_forms_evaluate_logic_rule($rule, $values);
        }
    }

    $type = $group['type'] ?? 'all';
    if ($type === 'all') {
        return !in_array(false, $results, true);
    }
    return in_array(true, $results, true);
}

/**
 * @param array<string, mixed> $rule   Logic rule.
 * @param array<string, mixed> $values Field values.
 */
function gorilla_forms_evaluate_logic_rule(array $rule, array $values): bool {
    $field_value = $values[$rule['field'] ?? ''] ?? '';
    $rule_value  = isset($rule['valueSource']) && $rule['valueSource'] === 'field'
        ? ($values[$rule['value'] ?? ''] ?? '')
        : ($rule['value'] ?? '');

    $a = is_array($field_value) ? implode(', ', $field_value) : (string) $field_value;
    $b = is_array($rule_value) ? implode(', ', $rule_value) : (string) $rule_value;

    switch ($rule['operator'] ?? '') {
        case 'is':
            return $a === $b;
        case 'is_not':
            return $a !== $b;
        case 'greater_than':
            return is_numeric($a) && is_numeric($b) && (float) $a > (float) $b;
        case 'less_than':
            return is_numeric($a) && is_numeric($b) && (float) $a < (float) $b;
        case 'contains':
            return stripos($a, $b) !== false;
        case 'not_contains':
            return stripos($a, $b) === false;
        case 'starts_with':
            return stripos($a, $b) === 0;
        case 'ends_with':
            if ($b === '') {
                return true;
            }
            return substr(strtolower($a), -strlen($b)) === strtolower($b);
        case 'is_empty':
            return $a === '' || (is_array($field_value) && empty($field_value));
        case 'is_not_empty':
            return $a !== '' && !(is_array($field_value) && empty($field_value));
        default:
            return false;
    }
}
