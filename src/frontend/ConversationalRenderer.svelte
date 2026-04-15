<script lang="ts">
  import { onMount } from 'svelte';
  import { fly, fade } from 'svelte/transition';
  import type { FormSchema } from '../lib/types';
  import type { FormState } from './stores/form-state.svelte';
  import FieldRenderer from './FieldRenderer.svelte';
  import { sanitizeHtml } from './utils/sanitize-html';

  interface Props {
    schema: FormSchema;
    formState: FormState;
    fieldVisibility: Record<string, boolean>;
    formId: number;
    nonce: string;
    restUrl: string;
    editEntryId?: number;
  }

  let { schema, formState, fieldVisibility, formId, nonce, restUrl, editEntryId }: Props = $props();

  // Filter to only data fields (skip layout fields)
  const dataFields = $derived(
    schema.fields.filter(
      (f) =>
        !['section', 'page_break', 'html', 'spacer', 'hidden'].includes(f.type) &&
        fieldVisibility[f.id] !== false,
    ),
  );

  let currentIndex = $state(0);
  let showWelcome = $state(true);
  let showThankYou = $state(false);
  let direction = $state<'forward' | 'backward'>('forward');

  const currentField = $derived(dataFields[currentIndex]);
  const progress = $derived(dataFields.length > 0 ? (currentIndex / dataFields.length) * 100 : 0);
  const isLastQuestion = $derived(currentIndex >= dataFields.length - 1);

  function next() {
    if (!currentField) return;

    // Validate current field
    const value = formState.values[currentField.id];
    const valid = formState.validateField(currentField, value);
    if (valid !== true) {
      formState.setError(currentField.id, valid);
      return;
    }

    if (isLastQuestion) {
      handleSubmit();
      return;
    }

    direction = 'forward';
    currentIndex = Math.min(currentIndex + 1, dataFields.length - 1);
  }

  function prev() {
    if (currentIndex <= 0) return;
    direction = 'backward';
    currentIndex = currentIndex - 1;
  }

  function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'Enter' && !e.shiftKey) {
      // Don't advance on Enter in textareas
      if (currentField?.type === 'textarea' || currentField?.type === 'rich_text') return;
      e.preventDefault();
      next();
    }
  }

  async function handleSubmit() {
    formState.isSubmitting = true;
    formState.submitError = null;

    try {
      // Check if any values contain File objects
      const hasFiles = Object.values(formState.values).some(
        (v) => v instanceof File || (Array.isArray(v) && v.some((item) => item instanceof File)),
      );

      let res: Response;
      if (editEntryId) {
        // Check if edit contains new file uploads
        const editHasFiles = Object.values(formState.values).some(
          (v) => v instanceof File || (Array.isArray(v) && v.some((item) => item instanceof File)),
        );

        if (editHasFiles) {
          // Use POST + multipart for edits with files (PHP doesn't populate $_FILES for PUT)
          const fd = new FormData();
          for (const [key, val] of Object.entries(formState.values)) {
            if (val instanceof File) {
              fd.append(`files[${key}]`, val);
            } else if (Array.isArray(val) && val.length > 0 && val[0] instanceof File) {
              for (const file of val) {
                fd.append(`files[${key}][]`, file);
              }
            } else {
              fd.append(
                `values[${key}]`,
                typeof val === 'object' ? JSON.stringify(val) : String(val ?? ''),
              );
            }
          }
          res = await fetch(`${restUrl}forms/${formId}/entries/${editEntryId}/public`, {
            method: 'POST',
            headers: { 'X-WP-Nonce': nonce },
            body: fd,
          });
        } else {
          res = await fetch(`${restUrl}forms/${formId}/entries/${editEntryId}/public`, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ values: formState.values }),
          });
        }
      } else if (hasFiles) {
        const fd = new FormData();
        for (const [key, val] of Object.entries(formState.values)) {
          if (val instanceof File) {
            fd.append(`files[${key}]`, val);
          } else if (Array.isArray(val) && val.length > 0 && val[0] instanceof File) {
            for (const file of val) {
              fd.append(`files[${key}][]`, file);
            }
          } else {
            fd.append(
              `values[${key}]`,
              typeof val === 'object' ? JSON.stringify(val) : String(val ?? ''),
            );
          }
        }
        fd.append('_ff_hp', '');
        fd.append('_ff_t', String(formState.loadedAt));
        res = await fetch(`${restUrl}forms/${formId}/submissions`, {
          method: 'POST',
          headers: { 'X-WP-Nonce': nonce },
          body: fd,
        });
      } else {
        const body: Record<string, unknown> = {
          values: formState.values,
          _ff_hp: '',
          _ff_t: formState.loadedAt,
        };
        res = await fetch(`${restUrl}forms/${formId}/submissions`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify(body),
        });
      }

      const data = await res.json();

      if (!res.ok) {
        if (data.validation_errors) {
          for (const [fieldId, msg] of Object.entries(data.validation_errors)) {
            formState.setError(fieldId, msg as string);
          }
          return;
        }
        throw new Error(data.message || 'Submission failed.');
      }

      formState.isSubmitted = true;
      showThankYou = true;
      if (data.confirmation) {
        if (data.confirmation.type === 'redirect' || data.confirmation.type === 'page') {
          window.location.href = data.confirmation.url;
          return;
        }
        formState.confirmationHtml = data.confirmation.message;
      } else {
        formState.confirmationHtml = 'Thank you for your submission.';
      }
    } catch (err: unknown) {
      formState.submitError = err instanceof Error ? err.message : 'Something went wrong.';
    } finally {
      formState.isSubmitting = false;
    }
  }

  onMount(() => {
    window.addEventListener('keydown', handleKeydown);
    return () => window.removeEventListener('keydown', handleKeydown);
  });
</script>

<div class="gf-conversational">
  {#if showWelcome && !formState.isSubmitted}
    <div class="gf-conversational__welcome" transition:fade={{ duration: 300 }}>
      <h1 class="gf-conversational__title">{schema.title || 'Untitled Form'}</h1>
      <button
        type="button"
        class="gf-conversational__start-btn"
        onclick={() => (showWelcome = false)}
      >
        Start
      </button>
    </div>
  {:else if showThankYou || formState.isSubmitted}
    <div class="gf-conversational__thankyou" transition:fade={{ duration: 300 }}>
      <div class="gf-conversational__thankyou-content">
        <!-- eslint-disable-next-line svelte/no-at-html-tags -->
        {@html sanitizeHtml(formState.confirmationHtml || 'Thank you!')}
      </div>
    </div>
  {:else if currentField}
    <div class="gf-conversational__progress">
      <div class="gf-conversational__progress-bar">
        <div class="gf-conversational__progress-fill" style="width: {progress}%"></div>
      </div>
      <span class="gf-conversational__progress-text">{currentIndex + 1} of {dataFields.length}</span
      >
    </div>

    {#key currentField.id}
      <div
        class="gf-conversational__question"
        in:fly={{ y: direction === 'forward' ? 60 : -60, duration: 400 }}
        out:fly={{ y: direction === 'forward' ? -60 : 60, duration: 300 }}
      >
        <div class="gf-conversational__field-wrap">
          <FieldRenderer field={currentField} {formState} />
        </div>
      </div>
    {/key}

    {#if formState.submitError}
      <div class="gf-conversational__error">{formState.submitError}</div>
    {/if}

    <div class="gf-conversational__nav">
      {#if currentIndex > 0}
        <button
          type="button"
          class="gf-conversational__nav-btn gf-conversational__nav-btn--prev"
          onclick={prev}
        >
          ↑ Back
        </button>
      {/if}
      <button
        type="button"
        class="gf-conversational__nav-btn gf-conversational__nav-btn--next"
        onclick={next}
        disabled={formState.isSubmitting}
      >
        {#if formState.isSubmitting}
          Submitting...
        {:else if isLastQuestion}
          Submit ✓
        {:else}
          OK ↓
        {/if}
      </button>
      <span class="gf-conversational__hint">press Enter ↵</span>
    </div>
  {/if}
</div>

<style>
  .gf-conversational {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 400px;
    padding: 40px 20px;
    font-family: inherit;
  }
  .gf-conversational__welcome {
    text-align: center;
  }
  .gf-conversational__title {
    font-size: 2em;
    font-weight: 700;
    margin-bottom: 24px;
  }
  .gf-conversational__start-btn {
    padding: 14px 48px;
    font-size: 1.125em;
    font-family: inherit;
    cursor: pointer;
    transition: opacity 0.15s;
  }
  .gf-conversational__start-btn:hover {
    opacity: 0.85;
  }
  .gf-conversational__progress {
    width: 100%;
    max-width: 600px;
    margin-bottom: 32px;
  }
  .gf-conversational__progress-bar {
    height: 4px;
    background: rgba(128, 128, 128, 0.15);
    border-radius: 2px;
    overflow: hidden;
  }
  .gf-conversational__progress-fill {
    height: 100%;
    background: currentColor;
    border-radius: 2px;
    transition: width 0.4s ease;
  }
  .gf-conversational__progress-text {
    font-size: 0.75em;
    opacity: 0.5;
    margin-top: 6px;
    display: block;
  }
  .gf-conversational__question {
    width: 100%;
    max-width: 600px;
  }
  .gf-conversational__field-wrap {
    font-size: 1.125em;
  }
  .gf-conversational__field-wrap :global(.gf-label) {
    font-size: 1.375em;
    margin-bottom: 16px;
  }
  .gf-conversational__nav {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-top: 32px;
  }
  .gf-conversational__nav-btn {
    font-size: inherit;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s;
  }
  .gf-conversational__nav-btn--next:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }
  .gf-conversational__hint {
    font-size: 0.8125em;
    opacity: 0.45;
  }
  .gf-conversational__error {
    color: #dc2626;
    font-size: 0.875em;
    margin-top: 12px;
  }
  .gf-conversational__thankyou {
    text-align: center;
    max-width: 600px;
  }
  .gf-conversational__thankyou-content {
    font-size: 1.25em;
    line-height: 1.6;
  }
</style>
