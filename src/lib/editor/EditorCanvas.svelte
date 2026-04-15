<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import { getFieldDefinition } from '../field-definitions';
  import { GripVertical, Copy, Trash2, Upload } from '@lucide/svelte';

  let dragOverIndex = $state<number | null>(null);
  let isDragging = $state(false);
  let draggedFieldId = $state<string | null>(null);

  function setDropEffect(e: DragEvent) {
    if (!e.dataTransfer) return;
    const isReorder = e.dataTransfer.types.includes('application/yakura-gorilla-forms-field-id');
    e.dataTransfer.dropEffect = isReorder ? 'move' : 'copy';
  }

  function handleDragOver(e: DragEvent, index: number) {
    e.preventDefault();
    setDropEffect(e);
    dragOverIndex = index;
  }

  function handleDragLeave() {
    dragOverIndex = null;
  }

  function executeDrop(e: DragEvent, index: number) {
    e.preventDefault();
    dragOverIndex = null;
    isDragging = false;
    draggedFieldId = null;

    if (!e.dataTransfer) return;

    // New field from library
    const fieldType = e.dataTransfer.getData('application/yakura-gorilla-forms-field-type');
    if (fieldType) {
      editorStore.addField(fieldType, index);
      return;
    }

    // Reorder existing field
    const fieldId = e.dataTransfer.getData('application/yakura-gorilla-forms-field-id');
    if (fieldId) {
      editorStore.moveField(fieldId, index);
    }
  }

  function handleFieldDragStart(e: DragEvent, fieldId: string) {
    if (!e.dataTransfer) return;
    e.dataTransfer.setData('application/yakura-gorilla-forms-field-id', fieldId);
    e.dataTransfer.effectAllowed = 'move';
    isDragging = true;
    draggedFieldId = fieldId;
  }

  function handleFieldDragEnd() {
    isDragging = false;
    draggedFieldId = null;
    dragOverIndex = null;
  }

  // When dragging over a field card, use top/bottom half to pick insert index
  function handleFieldDragOver(e: DragEvent, index: number) {
    e.preventDefault();
    setDropEffect(e);
    const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
    dragOverIndex = e.clientY < rect.top + rect.height / 2 ? index : index + 1;
  }

  function handleFieldDrop(e: DragEvent, index: number) {
    const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
    const dropIndex = e.clientY < rect.top + rect.height / 2 ? index : index + 1;
    executeDrop(e, dropIndex);
  }

  function getFieldTypeLabel(type: string): string {
    const def = getFieldDefinition(type);
    return def ? def.label : type;
  }
</script>

<div class="gf-canvas">
  {#if editorStore.fields.length === 0}
    <!-- Empty state drop zone -->
    <div
      class="gf-canvas__empty"
      ondragover={(e) => handleDragOver(e, 0)}
      ondragleave={handleDragLeave}
      ondrop={(e) => executeDrop(e, 0)}
      role="button"
      tabindex="0"
    >
      <div class="gf-canvas__empty-content {dragOverIndex === 0 ? 'is-drag-over' : ''}">
        <p>Drag fields here to build your form</p>
        <p class="gf-canvas__empty-hint">or click a field type in the sidebar</p>
      </div>
    </div>
  {:else}
    <!-- Drop zone at the top -->
    <!-- svelte-ignore a11y_no_static_element_interactions -->
    <div
      class="gf-canvas__drop-zone {dragOverIndex === 0 ? 'is-active' : ''} {isDragging
        ? 'is-dragging'
        : ''}"
      ondragover={(e) => handleDragOver(e, 0)}
      ondragleave={handleDragLeave}
      ondrop={(e) => executeDrop(e, 0)}
    ></div>

    {#each editorStore.fields as field, index (field.id)}
      <!-- Field card -->
      <div
        class="gf-canvas-field {editorStore.selectedFieldId === field.id
          ? 'is-selected'
          : ''} {draggedFieldId === field.id ? 'is-dragging-self' : ''}"
        onclick={() => editorStore.selectField(field.id)}
        onkeydown={(e) => e.key === 'Enter' && editorStore.selectField(field.id)}
        draggable="true"
        ondragstart={(e) => handleFieldDragStart(e, field.id)}
        ondragend={handleFieldDragEnd}
        ondragover={(e) => handleFieldDragOver(e, index)}
        ondrop={(e) => handleFieldDrop(e, index)}
        role="button"
        tabindex="0"
      >
        <!-- Field toolbar on hover/select -->
        {#if editorStore.selectedFieldId === field.id}
          <div class="gf-canvas-field__toolbar">
            <button type="button" class="gf-canvas-field__tool" title="Drag to reorder">
              <GripVertical size={14} />
            </button>
            <button
              type="button"
              class="gf-canvas-field__tool"
              title="Duplicate"
              onclick={(e) => {
                e.stopPropagation();
                editorStore.duplicateField(field.id);
              }}
            >
              <Copy size={14} />
            </button>
            <button
              type="button"
              class="gf-canvas-field__tool gf-canvas-field__tool--danger"
              title="Delete"
              onclick={(e) => {
                e.stopPropagation();
                editorStore.removeField(field.id);
              }}
            >
              <Trash2 size={14} />
            </button>
          </div>
        {/if}

        <!-- Field preview -->
        <div class="gf-canvas-field__preview">
          <!-- svelte-ignore a11y_label_has_associated_control -->
          <label class="gf-canvas-field__label">
            {field.label}
            {#if field.required}
              <span class="gf-canvas-field__required">(Required)</span>
            {/if}
          </label>

          {#if field.type === 'text' || field.type === 'email' || field.type === 'phone' || field.type === 'url' || field.type === 'number'}
            <div class="gf-canvas-field__input-preview">
              <span class="gf-canvas-field__placeholder">{field.placeholder || ''}</span>
            </div>
          {:else if field.type === 'textarea'}
            <div class="gf-canvas-field__textarea-preview">
              <span class="gf-canvas-field__placeholder">{field.placeholder || ''}</span>
            </div>
          {:else if field.type === 'select'}
            <div class="gf-canvas-field__select-preview">
              <span>{field.placeholder || 'Select...'}</span>
              <svg
                width="12"
                height="12"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"><path d="M6 9l6 6 6-6" /></svg
              >
            </div>
          {:else if field.type === 'checkbox' || field.type === 'radio'}
            <div class="gf-canvas-field__choices-preview">
              {#each (field.options as Array<{ label: string; value: string }>) ?? [] as option (option.value)}
                <!-- svelte-ignore a11y_label_has_associated_control -->
                <label class="gf-canvas-field__choice">
                  {#if field.type === 'checkbox'}
                    <span class="gf-canvas-field__checkbox-icon"></span>
                  {:else}
                    <span class="gf-canvas-field__radio-icon"></span>
                  {/if}
                  {option.label}
                </label>
              {/each}
            </div>
          {:else if field.type === 'toggle'}
            <div class="gf-canvas-field__toggle-preview">
              <span class="gf-canvas-field__toggle-track"
                ><span class="gf-canvas-field__toggle-knob"></span></span
              >
            </div>
          {:else if field.type === 'name'}
            <div class="gf-canvas-field__multi-input">
              <div class="gf-canvas-field__input-preview">
                <span class="gf-canvas-field__placeholder">First</span>
              </div>
              <div class="gf-canvas-field__input-preview">
                <span class="gf-canvas-field__placeholder">Last</span>
              </div>
            </div>
          {:else if field.type === 'address'}
            <div style="display:flex;flex-direction:column;gap:8px">
              <div class="gf-canvas-field__input-preview">
                <span class="gf-canvas-field__placeholder">Street Address</span>
              </div>
              <div class="gf-canvas-field__multi-input">
                <div class="gf-canvas-field__input-preview">
                  <span class="gf-canvas-field__placeholder">City</span>
                </div>
                <div class="gf-canvas-field__input-preview">
                  <span class="gf-canvas-field__placeholder">State</span>
                </div>
              </div>
              <div class="gf-canvas-field__multi-input">
                <div class="gf-canvas-field__input-preview">
                  <span class="gf-canvas-field__placeholder">ZIP</span>
                </div>
                <div class="gf-canvas-field__input-preview">
                  <span class="gf-canvas-field__placeholder">Country</span>
                </div>
              </div>
            </div>
          {:else if field.type === 'date'}
            <div class="gf-canvas-field__input-preview">
              <span class="gf-canvas-field__placeholder">mm/dd/yyyy</span>
            </div>
          {:else if field.type === 'time'}
            <div class="gf-canvas-field__input-preview">
              <span class="gf-canvas-field__placeholder">hh:mm</span>
            </div>
          {:else if field.type === 'hidden'}
            <div class="gf-canvas-field__hidden-preview">
              <span class="gf-canvas-field__type-badge">Hidden Field</span>
            </div>
          {:else if field.type === 'section'}
            <hr class="gf-canvas-field__section-line" />
          {:else if field.type === 'page_break'}
            <div class="gf-canvas-field__page-break">
              <span class="gf-canvas-field__type-badge">Page Break</span>
            </div>
          {:else if field.type === 'html'}
            <div class="gf-canvas-field__html-preview">
              <span class="gf-canvas-field__type-badge">HTML Content</span>
            </div>
          {:else if field.type === 'spacer'}
            <div
              class="gf-canvas-field__spacer-preview"
              style:height="{field.height ?? 20}px"
            ></div>
          {:else if field.type === 'file_upload'}
            <div class="gf-canvas-field__upload-preview">
              <Upload size={20} />
              <span>Drop files or click to upload</span>
            </div>
          {:else}
            <div class="gf-canvas-field__input-preview">
              <span class="gf-canvas-field__placeholder">{getFieldTypeLabel(field.type)}</span>
            </div>
          {/if}

          {#if field.description}
            <p class="gf-canvas-field__description">{field.description}</p>
          {/if}
        </div>
      </div>

      <!-- Drop zone after each field -->
      <!-- svelte-ignore a11y_no_static_element_interactions -->
      <div
        class="gf-canvas__drop-zone {dragOverIndex === index + 1 ? 'is-active' : ''} {isDragging
          ? 'is-dragging'
          : ''}"
        ondragover={(e) => handleDragOver(e, index + 1)}
        ondragleave={handleDragLeave}
        ondrop={(e) => executeDrop(e, index + 1)}
      ></div>
    {/each}

    <!-- Submit button preview -->
    <div class="gf-canvas__submit">
      <button type="button" class="gf-canvas__submit-btn" disabled>Submit</button>
    </div>
  {/if}
</div>
