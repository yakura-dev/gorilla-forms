<script lang="ts">
  import { untrack } from 'svelte';
  import type { FormSchema } from '../lib/types';
  import { FormState } from './stores/form-state.svelte';
  import { computeFieldVisibility } from './conditional-logic';
  import FieldRenderer from './FieldRenderer.svelte';
  import MultiStepController from './MultiStepController.svelte';
  import ConversationalRenderer from './ConversationalRenderer.svelte';
  import { sanitizeHtml } from './utils/sanitize-html';

  interface DraftData {
    token: string;
    values: Record<string, unknown>;
    current_page: number;
    expires_at: string;
  }

  interface Props {
    schema: FormSchema;
    formId: number;
    nonce: string;
    restUrl: string;
    settings?: Record<string, unknown>;
    draftData?: DraftData;
    editEntryId?: number;
    initialValues?: Record<string, unknown>;
  }

  let {
    schema,
    formId,
    nonce,
    restUrl,
    settings = {},
    draftData,
    editEntryId,
    initialValues,
  }: Props = $props();

  // Theme class
  const themeClass = $derived(() => {
    const theme = (settings.theme as string) || 'light';
    if (theme === 'dark') return 'gf-theme-dark';
    if (theme === 'auto') return 'gf-theme-auto';
    return '';
  });

  // schema is intentionally captured once at init — FormState only reads it to set defaults
  const formState = new FormState(untrack(() => schema));

  // Restore draft values if resuming from a saved draft.
  // draftData is intentionally captured once at init; changes after mount are not applied.
  untrack(() => {
    if (draftData?.values) {
      for (const [fieldId, value] of Object.entries(draftData.values)) {
        if (fieldId in formState.values) {
          formState.values[fieldId] = value;
        }
      }
    }
  });

  // Populate form state from initial values when editing an existing entry.
  // initialValues is intentionally captured once at init.
  untrack(() => {
    if (initialValues) {
      for (const [fieldId, value] of Object.entries(initialValues)) {
        if (fieldId in formState.values) {
          formState.values[fieldId] = value;
        }
      }
    }
  });

  let honeypotValue = $state('');

  // Conditional logic — recompute visibility whenever values change
  const fieldVisibility = $derived(computeFieldVisibility(schema.fields, formState.values));

  // Detect if form has page breaks (multi-step)
  const isMultiStep = $derived(schema.fields.some((f) => f.type === 'page_break'));
  let onLastPage = $state(untrack(() => !isMultiStep));

  // Detect conversational mode
  const isConversational = $derived(settings.mode === 'conversational');

  async function handleSubmit(e: Event) {
    e.preventDefault();

    // Validate only visible fields
    const visibleFields = schema.fields.filter((f) => fieldVisibility[f.id] !== false);

    if (!formState.validate(visibleFields)) {
      const firstErrorId = Object.keys(formState.errors)[0];
      if (firstErrorId) {
        const el = document.getElementById(`gf-field-${firstErrorId}`);
        el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      return;
    }

    formState.isSubmitting = true;
    formState.submitError = null;

    try {
      let res: Response;

      if (editEntryId) {
        // Check if edit contains new file uploads
        const hasFiles = Object.values(formState.values).some(
          (v) => v instanceof File || (Array.isArray(v) && v.some((item) => item instanceof File)),
        );

        if (hasFiles) {
          // Edit with file uploads needs multipart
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
          // Use POST for multipart edits — PHP doesn't populate $_FILES for PUT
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
      } else {
        // New submission
        // Check if any values contain File objects
        const hasFiles = Object.values(formState.values).some(
          (v) => v instanceof File || (Array.isArray(v) && v.some((item) => item instanceof File)),
        );

        if (hasFiles) {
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
          fd.append('_ff_hp', honeypotValue);
          fd.append('_ff_t', String(formState.loadedAt));
          res = await fetch(`${restUrl}forms/${formId}/submissions`, {
            method: 'POST',
            headers: { 'X-WP-Nonce': nonce },
            body: fd,
          });
        } else {
          const body: Record<string, unknown> = {
            values: formState.values,
            _ff_hp: honeypotValue,
            _ff_t: formState.loadedAt,
          };
          res = await fetch(`${restUrl}forms/${formId}/submissions`, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': nonce,
            },
            body: JSON.stringify(body),
          });
        }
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
      if (data.confirmation) {
        if (data.confirmation.type === 'redirect' || data.confirmation.type === 'page') {
          window.location.href = data.confirmation.url;
          return;
        }
        formState.confirmationHtml = data.confirmation.message;
      } else {
        formState.confirmationHtml = editEntryId
          ? 'Your entry has been updated.'
          : 'Thank you for your submission.';
      }
    } catch (err: unknown) {
      formState.submitError = err instanceof Error ? err.message : 'Something went wrong.';
    } finally {
      formState.isSubmitting = false;
    }
  }
</script>

<div class="gf-form {themeClass()}">
  {#if formState.isSubmitted && !isConversational}
    <div class="gf-confirmation" role="alert">
      <!-- eslint-disable-next-line svelte/no-at-html-tags -->
      {@html sanitizeHtml(formState.confirmationHtml)}
    </div>
  {:else if isConversational}
    <ConversationalRenderer
      {schema}
      {formState}
      {fieldVisibility}
      {formId}
      {nonce}
      {restUrl}
      {editEntryId}
    />
  {:else}
    <form onsubmit={handleSubmit} novalidate>
      <!-- Validation summary -->
      {#if formState.hasErrors}
        <div class="gf-validation-summary" role="alert" aria-live="assertive">
          <div class="gf-validation-summary__title">Please fix the following errors:</div>
          <ul class="gf-validation-summary__list">
            {#each Object.entries(formState.errors) as [fieldId, message] (fieldId)}
              <li><a href={`#gf-field-${fieldId}`}>{message}</a></li>
            {/each}
          </ul>
        </div>
      {/if}

      {#if formState.submitError}
        <div class="gf-validation-summary" role="alert">
          <div class="gf-validation-summary__title">{formState.submitError}</div>
        </div>
      {/if}

      {#if isMultiStep}
        <!-- Multi-step form -->
        <MultiStepController
          {schema}
          {formState}
          {fieldVisibility}
          initialPage={draftData?.current_page ?? 0}
          onPageChange={(isLast) => {
            onLastPage = isLast;
          }}
        />
      {:else}
        <!-- Single page form -->
        {#each schema.fields as field (field.id)}
          {#if fieldVisibility[field.id] !== false}
            <FieldRenderer {field} {formState} />
          {/if}
        {/each}
      {/if}

      <!-- Honeypot -->
      <div class="gf-hp" aria-hidden="true" tabindex="-1">
        <label for="gf-hp-{formId}">Leave empty</label>
        <input
          id="gf-hp-{formId}"
          type="text"
          bind:value={honeypotValue}
          autocomplete="off"
          tabindex="-1"
        />
      </div>

      <!-- Submit (only show on last page or single-page form) -->
      {#if !isMultiStep || onLastPage}
        <div class="gf-submit-wrap">
          <button type="submit" class="gf-submit-btn" disabled={formState.isSubmitting}>
            {formState.isSubmitting
              ? editEntryId
                ? 'Updating...'
                : 'Submitting...'
              : editEntryId
                ? 'Update'
                : 'Submit'}
          </button>
        </div>
      {/if}
    </form>
  {/if}
</div>
