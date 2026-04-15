<script lang="ts">
  import {
    FIELD_CATEGORIES,
    getFieldsByCategory,
    type FieldTypeDefinition,
  } from '../field-definitions';
  import { editorStore } from '../stores/editor.svelte';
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
  import { SvelteSet } from 'svelte/reactivity';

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

  let collapsedCategories: Set<string> = new SvelteSet();

  function toggleCategory(key: string) {
    const next = new SvelteSet(collapsedCategories);
    if (next.has(key)) {
      next.delete(key);
    } else {
      next.add(key);
    }
    collapsedCategories = next;
  }

  function handleDragStart(e: DragEvent, fieldType: FieldTypeDefinition) {
    if (!e.dataTransfer) return;
    e.dataTransfer.setData('application/yakura-gorilla-forms-field-type', fieldType.type);
    e.dataTransfer.effectAllowed = 'copy';
  }

  function handleClick(fieldType: FieldTypeDefinition) {
    editorStore.addField(fieldType.type);
  }
</script>

<div class="gf-field-library">
  <div class="gf-field-library__hint">
    Drag a field to the left to start building your form and then start configuring it.
  </div>

  {#each FIELD_CATEGORIES as category (category.key)}
    {@const fields = getFieldsByCategory(category.key)}
    <div class="gf-field-category">
      <button
        type="button"
        class="gf-field-category__header"
        onclick={() => toggleCategory(category.key)}
      >
        <span>{category.label}</span>
        <svg
          class="gf-field-category__chevron {collapsedCategories.has(category.key)
            ? 'is-collapsed'
            : ''}"
          width="14"
          height="14"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
        >
          <path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </button>

      {#if !collapsedCategories.has(category.key)}
        <div class="gf-field-category__grid">
          {#each fields as fieldType (fieldType.type)}
            <button
              type="button"
              class="gf-field-type-btn"
              draggable="true"
              ondragstart={(e) => handleDragStart(e, fieldType)}
              onclick={() => handleClick(fieldType)}
              title={fieldType.label}
            >
              <span class="gf-field-type-btn__icon">
                {#if ICON_MAP[fieldType.icon]}
                  {@const IconComponent = ICON_MAP[fieldType.icon]}
                  <IconComponent size={18} />
                {:else}
                  <Type size={18} />
                {/if}
              </span>
              <span class="gf-field-type-btn__label">{fieldType.label}</span>
            </button>
          {/each}
        </div>
      {/if}
    </div>
  {/each}
</div>
