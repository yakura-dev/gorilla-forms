<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import type { ConditionalLogicGroup, ConditionalLogicRule, FormField } from '../types';
  import VisualLogicBuilder from './VisualLogicBuilder.svelte';
  import Toggle from '../components/Toggle.svelte';

  interface Props {
    field: FormField;
  }

  let { field }: Props = $props();

  let viewMode = $state<'rules' | 'visual'>('rules');

  const hasLogic = $derived(!!field.conditionalLogic);
  const otherFields = $derived(
    editorStore.schema.fields.filter(
      (f) => f.id !== field.id && !['section', 'page_break', 'html', 'spacer'].includes(f.type),
    ),
  );

  const operators = [
    { value: 'is', label: 'is' },
    { value: 'is_not', label: 'is not' },
    { value: 'contains', label: 'contains' },
    { value: 'not_contains', label: 'does not contain' },
    { value: 'greater_than', label: 'greater than' },
    { value: 'less_than', label: 'less than' },
    { value: 'is_empty', label: 'is empty' },
    { value: 'is_not_empty', label: 'is not empty' },
    { value: 'starts_with', label: 'starts with' },
    { value: 'ends_with', label: 'ends with' },
  ];

  function enableLogic() {
    const logic: ConditionalLogicGroup = {
      type: 'all',
      rules: [{ field: otherFields[0]?.id ?? '', operator: 'is', value: '' }],
      actions: [{ type: 'show', target: field.id }],
    };
    editorStore.updateField(field.id, { conditionalLogic: logic });
  }

  function disableLogic() {
    editorStore.updateField(field.id, { conditionalLogic: null });
  }

  function updateLogicType(type: 'all' | 'any') {
    if (!field.conditionalLogic) return;
    editorStore.updateField(field.id, {
      conditionalLogic: { ...field.conditionalLogic, type },
    });
  }

  function updateActionType(actionType: 'show' | 'hide') {
    if (!field.conditionalLogic) return;
    editorStore.updateField(field.id, {
      conditionalLogic: {
        ...field.conditionalLogic,
        actions: [{ type: actionType, target: field.id }],
      },
    });
  }

  function updateRule(index: number, key: string, value: unknown) {
    if (!field.conditionalLogic) return;
    const rules = [...field.conditionalLogic.rules];
    rules[index] = { ...(rules[index] as ConditionalLogicRule), [key]: value };
    editorStore.updateField(field.id, {
      conditionalLogic: { ...field.conditionalLogic, rules },
    });
  }

  function addRule() {
    if (!field.conditionalLogic) return;
    const rules = [...field.conditionalLogic.rules];
    rules.push({ field: otherFields[0]?.id ?? '', operator: 'is', value: '' });
    editorStore.updateField(field.id, {
      conditionalLogic: { ...field.conditionalLogic, rules },
    });
  }

  function removeRule(index: number) {
    if (!field.conditionalLogic || field.conditionalLogic.rules.length <= 1) return;
    const rules = field.conditionalLogic.rules.filter((_, i) => i !== index);
    editorStore.updateField(field.id, {
      conditionalLogic: { ...field.conditionalLogic, rules },
    });
  }
</script>

<div class="gf-logic">
  <div class="gf-logic__toggle">
    <Toggle
      label="Enable Conditional Logic"
      checked={hasLogic}
      onchange={(v) => (v ? enableLogic() : disableLogic())}
    />
  </div>

  {#if hasLogic && field.conditionalLogic}
    <div class="gf-logic__view-toggle">
      <button
        type="button"
        class="gf-logic__view-btn {viewMode === 'rules' ? 'is-active' : ''}"
        onclick={() => (viewMode = 'rules')}>Rules</button
      >
      <button
        type="button"
        class="gf-logic__view-btn {viewMode === 'visual' ? 'is-active' : ''}"
        onclick={() => (viewMode = 'visual')}>Visual</button
      >
    </div>

    {#if viewMode === 'rules'}
      <div class="gf-logic__config">
        <!-- Action: Show/Hide -->
        <div class="gf-logic__sentence">
          <select
            class="gf-logic__inline-select"
            onchange={(e) =>
              updateActionType((e.target as HTMLSelectElement).value as 'show' | 'hide')}
          >
            <option value="show" selected={field.conditionalLogic.actions?.[0]?.type === 'show'}
              >Show</option
            >
            <option value="hide" selected={field.conditionalLogic.actions?.[0]?.type === 'hide'}
              >Hide</option
            >
          </select>
          <span>this field if</span>
          <select
            class="gf-logic__inline-select"
            onchange={(e) =>
              updateLogicType((e.target as HTMLSelectElement).value as 'all' | 'any')}
          >
            <option value="all" selected={field.conditionalLogic.type === 'all'}>all</option>
            <option value="any" selected={field.conditionalLogic.type === 'any'}>any</option>
          </select>
          <span>of these rules match:</span>
        </div>

        <!-- Rules -->
        <div class="gf-logic__rules">
          {#each field.conditionalLogic.rules as rule, index (index)}
            {@const r = rule as ConditionalLogicRule}
            <div class="gf-logic__rule">
              <select
                class="gf-logic__rule-select"
                value={r.field}
                onchange={(e) => updateRule(index, 'field', (e.target as HTMLSelectElement).value)}
              >
                {#each otherFields as f (f.id)}
                  <option value={f.id}>{f.label}</option>
                {/each}
              </select>
              <select
                class="gf-logic__rule-select gf-logic__rule-select--op"
                value={r.operator}
                onchange={(e) =>
                  updateRule(index, 'operator', (e.target as HTMLSelectElement).value)}
              >
                {#each operators as op (op.value)}
                  <option value={op.value}>{op.label}</option>
                {/each}
              </select>
              {#if r.operator !== 'is_empty' && r.operator !== 'is_not_empty'}
                <button
                  type="button"
                  class="gf-logic__value-toggle"
                  title={r.valueSource === 'field' ? 'Comparing to field' : 'Static value'}
                  onclick={() => {
                    updateRule(
                      index,
                      'valueSource',
                      r.valueSource === 'field' ? 'static' : 'field',
                    );
                    updateRule(index, 'value', '');
                  }}
                >
                  {r.valueSource === 'field' ? '⇆' : '='}
                </button>
                {#if r.valueSource === 'field'}
                  <select
                    class="gf-logic__rule-select"
                    value={r.value ?? ''}
                    onchange={(e) =>
                      updateRule(index, 'value', (e.target as HTMLSelectElement).value)}
                  >
                    <option value="" disabled>Select field...</option>
                    {#each otherFields.filter((f) => f.id !== r.field) as f (f.id)}
                      <option value={f.id}>{f.label}</option>
                    {/each}
                  </select>
                {:else}
                  <input
                    type="text"
                    class="gf-logic__rule-input"
                    value={r.value ?? ''}
                    oninput={(e) =>
                      updateRule(index, 'value', (e.target as HTMLInputElement).value)}
                    placeholder="Value"
                  />
                {/if}
              {/if}
              <button
                type="button"
                class="gf-logic__rule-remove"
                onclick={() => removeRule(index)}
                title="Remove rule"
                disabled={field.conditionalLogic.rules.length <= 1}>&times;</button
              >
            </div>
          {/each}
        </div>

        <button type="button" class="gf-logic__add-rule" onclick={addRule}>+ Add Rule</button>
      </div>
    {:else}
      <VisualLogicBuilder {field} />
    {/if}
  {/if}
</div>
