/**
 * Conditional Logic Engine
 *
 * Evaluates conditional logic rules against form values
 * and returns a map of field visibility.
 */

import type { FormField, ConditionalLogicRule, ConditionalLogicGroup } from '../lib/types';

/**
 * Evaluate a single rule.
 */
export function evaluateRule(rule: ConditionalLogicRule, values: Record<string, unknown>): boolean {
  const fieldValue = values[rule.field];
  const ruleValue = rule.valueSource === 'field' ? values[rule.value as string] : rule.value;

  // Normalize values for comparison
  const a =
    fieldValue === null || fieldValue === undefined
      ? ''
      : Array.isArray(fieldValue)
        ? fieldValue.join(', ')
        : String(fieldValue);
  const b =
    ruleValue === null || ruleValue === undefined
      ? ''
      : Array.isArray(ruleValue)
        ? ruleValue.join(', ')
        : String(ruleValue);

  switch (rule.operator) {
    case 'is':
      return a === b;
    case 'is_not':
      return a !== b;
    case 'greater_than':
      return (
        a !== '' && b !== '' && !isNaN(Number(a)) && !isNaN(Number(b)) && Number(a) > Number(b)
      );
    case 'less_than':
      return (
        a !== '' && b !== '' && !isNaN(Number(a)) && !isNaN(Number(b)) && Number(a) < Number(b)
      );
    case 'contains':
      return a.toLowerCase().includes(b.toLowerCase());
    case 'not_contains':
      return !a.toLowerCase().includes(b.toLowerCase());
    case 'starts_with':
      return a.toLowerCase().startsWith(b.toLowerCase());
    case 'ends_with':
      return a.toLowerCase().endsWith(b.toLowerCase());
    case 'is_empty':
      return a === '' || (Array.isArray(fieldValue) && fieldValue.length === 0);
    case 'is_not_empty':
      return a !== '' && !(Array.isArray(fieldValue) && fieldValue.length === 0);
    default:
      return false;
  }
}

/**
 * Evaluate a logic group (supports nested AND/OR).
 */
export function evaluateGroup(
  group: ConditionalLogicGroup,
  values: Record<string, unknown>,
): boolean {
  if (!group.rules || group.rules.length === 0) return true;

  const results = group.rules.map((rule) => {
    if ('rules' in rule) {
      // Nested group
      return evaluateGroup(rule as ConditionalLogicGroup, values);
    }
    return evaluateRule(rule as ConditionalLogicRule, values);
  });

  if (group.type === 'all') {
    return results.every(Boolean);
  }
  return results.some(Boolean);
}

/**
 * Compute visibility for all fields with conditional logic.
 *
 * @returns Map of fieldId -> visible (true/false)
 */
export function computeFieldVisibility(
  fields: FormField[],
  values: Record<string, unknown>,
): Record<string, boolean> {
  const visibility: Record<string, boolean> = {};

  for (const field of fields) {
    if (!field.conditionalLogic) {
      visibility[field.id] = true;
      continue;
    }

    const logic = field.conditionalLogic;
    const result = evaluateGroup(logic, values);

    // If the logic has actions, check for show/hide
    if (logic.actions && logic.actions.length > 0) {
      const action = logic.actions[0];
      if (action.type === 'show') {
        visibility[field.id] = result;
      } else if (action.type === 'hide') {
        visibility[field.id] = !result;
      } else {
        visibility[field.id] = true;
      }
    } else {
      // Default: show when conditions are met
      visibility[field.id] = result;
    }
  }

  return visibility;
}
