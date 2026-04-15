<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import { getFieldDefinition } from '../field-definitions';
  import ConditionalLogicBuilder from './ConditionalLogicBuilder.svelte';
  import SidePanel from './SidePanel.svelte';
  import SettingsField from '../components/SettingsField.svelte';
  import Toggle from '../components/Toggle.svelte';
  import {
    Type,
    AlignLeft,
    ChevronDown,
    Hash,
    CheckSquare,
    Circle,
    EyeOff,
    Mail,
    Phone,
    Link,
    ToggleLeft,
    User,
    MapPin,
    Calendar,
    Clock,
    Upload,
    Star,
    Gauge,
    SlidersHorizontal,
    PenTool,
    FileText,
    Grid3x3,
    ListOrdered,
    CopyPlus,
    ShoppingBag,
    Plus,
    Ticket,
    Calculator,
    Minus,
    FileStack,
    Code,
    MoveVertical,
  } from '@lucide/svelte';
  import type { Component } from 'svelte';

  const ICON_MAP: Record<string, Component> = {
    Type,
    AlignLeft,
    ChevronDown,
    Hash,
    CheckSquare,
    Circle,
    EyeOff,
    Mail,
    Phone,
    Link,
    ToggleLeft,
    User,
    MapPin,
    Calendar,
    Clock,
    Upload,
    Star,
    Gauge,
    SlidersHorizontal,
    PenTool,
    FileText,
    Grid3x3,
    ListOrdered,
    CopyPlus,
    ShoppingBag,
    Plus,
    Ticket,
    Calculator,
    Minus,
    FileStack,
    Code,
    MoveVertical,
  };

  let showLogicPanel = $state(false);

  const field = $derived(editorStore.selectedField);
  const fieldDef = $derived(field ? getFieldDefinition(field.type) : null);

  function update(key: string, value: unknown) {
    if (!field) return;
    editorStore.updateField(field.id, { [key]: value });
  }

  function updateOption(index: number, key: string, value: string) {
    if (!field || !field.options) return;
    const options = [...(field.options as Array<{ label: string; value: string }>)];
    options[index] = { ...options[index], [key]: value };
    editorStore.updateField(field.id, { options });
  }

  function addOption() {
    if (!field) return;
    const options = [...((field.options as Array<{ label: string; value: string }>) ?? [])];
    const num = options.length + 1;
    options.push({ label: `Option ${num}`, value: `option-${num}` });
    editorStore.updateField(field.id, { options });
  }

  function removeOption(index: number) {
    if (!field) return;
    const options = [...((field.options as Array<{ label: string; value: string }>) ?? [])];
    options.splice(index, 1);
    editorStore.updateField(field.id, { options });
  }

  const hasOptions = $derived(field && ['select', 'radio', 'checkbox'].includes(field.type));
  const isDataField = $derived(
    field && !['section', 'page_break', 'html', 'spacer'].includes(field.type),
  );
</script>

{#if field && fieldDef}
  <div class="gf-settings-panel">
    <!-- Field type header -->
    <div class="gf-settings-panel__header">
      <div class="gf-settings-panel__type-info">
        <span class="gf-settings-panel__type-icon">
          {#if ICON_MAP[fieldDef.icon]}
            {@const IconComponent = ICON_MAP[fieldDef.icon]}
            <IconComponent size={18} />
          {/if}
        </span>
        <div>
          <div class="gf-settings-panel__type-name">{fieldDef.label}</div>
          <div class="gf-settings-panel__field-id">ID: {field.id}</div>
        </div>
      </div>
    </div>

    <!-- General settings -->
    <div class="gf-settings-section">
      <h3 class="gf-settings-section__title">General</h3>

      <SettingsField label="Field Label" value={field.label} oninput={(v) => update('label', v)} />

      {#if field.type !== 'hidden' && field.type !== 'section' && field.type !== 'page_break' && field.type !== 'spacer'}
        <SettingsField
          label="Description"
          type="textarea"
          value={field.description ?? ''}
          oninput={(v) => update('description', v)}
        />
      {/if}

      {#if ['text', 'textarea', 'email', 'phone', 'url', 'number', 'select'].includes(field.type)}
        <SettingsField
          label="Placeholder"
          value={field.placeholder ?? ''}
          oninput={(v) => update('placeholder', v)}
        />
      {/if}

      {#if field.type === 'html'}
        <div class="gf-settings-field">
          <label class="gf-settings-label" for="gf-field-content">HTML Content</label>
          <textarea
            id="gf-field-content"
            class="gf-settings-textarea gf-settings-textarea--code"
            value={(field.content as string) ?? ''}
            oninput={(e) => update('content', (e.target as HTMLTextAreaElement).value)}
            rows="6"
          ></textarea>
        </div>
      {/if}

      {#if field.type === 'spacer'}
        <SettingsField
          label="Height (px)"
          type="number"
          value={(field.height as number) ?? 20}
          oninput={(v) => update('height', Number(v))}
        />
      {/if}
    </div>

    <!-- Options (for select, radio, checkbox) -->
    {#if hasOptions}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Choices</h3>
        <div class="gf-settings-options">
          {#each (field.options as Array<{ label: string; value: string }>) ?? [] as option, index (index)}
            <div class="gf-settings-option">
              <input
                type="text"
                class="gf-settings-input gf-settings-option__label"
                value={option.label}
                oninput={(e) => updateOption(index, 'label', (e.target as HTMLInputElement).value)}
                placeholder="Label"
              />
              <input
                type="text"
                class="gf-settings-input gf-settings-option__value"
                value={option.value}
                oninput={(e) => updateOption(index, 'value', (e.target as HTMLInputElement).value)}
                placeholder="Value"
              />
              <button
                type="button"
                class="gf-settings-option__remove"
                onclick={() => removeOption(index)}
                title="Remove">&times;</button
              >
            </div>
          {/each}
          <button type="button" class="gf-settings-add-option" onclick={addOption}>
            + Add Choice
          </button>
        </div>
      </div>
    {/if}

    <!-- Rules -->
    {#if isDataField}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Rules</h3>

        <Toggle
          label="Required"
          checked={!!field.required}
          onchange={(v) => update('required', v)}
        />
      </div>
    {/if}

    <!-- Type-specific settings -->
    {#if field.type === 'number'}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Number Settings</h3>
        <div class="gf-settings-row">
          <SettingsField
            label="Min"
            type="number"
            value={(field.min as string | number) ?? ''}
            oninput={(v) => update('min', v ? Number(v) : null)}
          />
          <SettingsField
            label="Max"
            type="number"
            value={(field.max as string | number) ?? ''}
            oninput={(v) => update('max', v ? Number(v) : null)}
          />
        </div>
      </div>
    {/if}

    {#if field.type === 'textarea'}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Textarea Settings</h3>
        <SettingsField
          label="Rows"
          type="number"
          value={(field.rows as number) ?? 4}
          oninput={(v) => update('rows', Number(v))}
        />
      </div>
    {/if}

    {#if field.type === 'text' || field.type === 'textarea'}
      <div class="gf-settings-section">
        <SettingsField
          label="Maximum Characters"
          type="number"
          value={(field.maxLength as string | number) ?? ''}
          oninput={(v) => update('maxLength', v ? Number(v) : null)}
        />
      </div>
    {/if}

    {#if field.type === 'file_upload'}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Upload Settings</h3>
        <SettingsField
          label="Allowed Extensions"
          value={(field.allowedExtensions as string) ?? ''}
          oninput={(v) => update('allowedExtensions', v)}
          placeholder="jpg, png, pdf"
        />
        <div class="gf-settings-row">
          <SettingsField
            label="Max Size (MB)"
            type="number"
            value={(field.maxFileSize as number) ?? 10}
            oninput={(v) => update('maxFileSize', Number(v))}
          />
          <SettingsField
            label="Max Files"
            type="number"
            value={(field.maxFiles as number) ?? 1}
            oninput={(v) => update('maxFiles', Number(v))}
          />
        </div>
      </div>
    {/if}

    <!-- Conditional Logic -->
    {#if isDataField}
      <div class="gf-settings-section">
        <h3 class="gf-settings-section__title">Conditional Logic</h3>
        <div class="gf-logic-trigger">
          <button
            type="button"
            class="gf-logic-trigger__btn"
            onclick={() => (showLogicPanel = true)}
          >
            {#if field.conditionalLogic}
              <span class="gf-logic-trigger__dot gf-logic-trigger__dot--active"></span>
              Edit Logic Rules
            {:else}
              <span class="gf-logic-trigger__dot"></span>
              Add Conditional Logic
            {/if}
            <svg
              width="14"
              height="14"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              ><path d="M9 18l6-6-6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
            >
          </button>
        </div>
      </div>
    {/if}
  </div>

  {#if showLogicPanel && field}
    <SidePanel
      title="Conditional Logic"
      subtitle={`Configure when "${field.label}" should be shown or hidden.`}
      onclose={() => (showLogicPanel = false)}
    >
      <ConditionalLogicBuilder {field} />
    </SidePanel>
  {/if}
{/if}
