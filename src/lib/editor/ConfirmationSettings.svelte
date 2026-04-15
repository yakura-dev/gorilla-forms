<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import type { FormConfirmation } from '../types';
  import WpEditor from './WpEditor.svelte';
  import Button from '../components/Button.svelte';

  const confirmations = $derived(editorStore.schema.confirmations ?? []);

  let editingIndex = $state<number | null>(null);

  const editingConfirmation = $derived(
    editingIndex !== null ? (confirmations[editingIndex] ?? null) : null,
  );

  function updateConfirmation(index: number, changes: Partial<FormConfirmation>) {
    const updated = [...confirmations];
    updated[index] = { ...updated[index], ...changes };
    editorStore.schema = { ...editorStore.schema, confirmations: updated };
  }

  function addConfirmation() {
    const id = 'conf_' + Math.random().toString(36).slice(2, 8);
    const newConf: FormConfirmation = {
      id,
      name: 'New Confirmation',
      type: 'message',
      message: 'Thanks for contacting us! We will get in touch with you shortly.',
      isDefault: confirmations.length === 0,
    };
    const newIndex = confirmations.length;
    editorStore.schema = { ...editorStore.schema, confirmations: [...confirmations, newConf] };
    editingIndex = newIndex;
  }

  function duplicateConfirmation(index: number) {
    const source = confirmations[index];
    const id = 'conf_' + Math.random().toString(36).slice(2, 8);
    const copy: FormConfirmation = {
      ...JSON.parse(JSON.stringify(source)),
      id,
      name: `${source.name} (Copy)`,
      isDefault: false,
    };
    editorStore.schema = { ...editorStore.schema, confirmations: [...confirmations, copy] };
  }

  function removeConfirmation(index: number) {
    if (!confirm('Delete this confirmation?')) return;
    const updated = confirmations.filter((_, i) => i !== index);
    editorStore.schema = { ...editorStore.schema, confirmations: updated };
    if (editingIndex === index) editingIndex = null;
  }

  function getContentPreview(conf: FormConfirmation): string {
    if (conf.type === 'message') {
      const text = (conf.message ?? '').replace(/<[^>]*>/g, '');
      return text.length > 50 ? text.slice(0, 50) + '...' : text;
    }
    if (conf.type === 'redirect') return conf.url ?? '';
    return '';
  }

  let isSaving = $state(false);
  let saveMsg = $state<string | null>(null);

  async function handleSave() {
    isSaving = true;
    await editorStore.save();
    isSaving = false;
    saveMsg = 'Confirmation updated.';
    setTimeout(() => (saveMsg = null), 3000);
  }

  function getTypeLabel(type: string): string {
    if (type === 'message') return 'Text';
    if (type === 'redirect') return 'Redirect';
    if (type === 'page') return 'Page';
    return type;
  }
</script>

{#if editingIndex !== null && editingConfirmation}
  <!-- Edit view -->
  <div class="gf-sv-edit">
    <button type="button" class="gf-sv-edit__back" onclick={() => (editingIndex = null)}>
      &larr; Back to Confirmations
    </button>

    <div class="gf-sv-edit__card">
      <div class="gf-sv-edit__card-header">Confirmations</div>
      <div class="gf-sv-edit__card-body">
        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-conf-name">Confirmation Name</label>
          <input
            id="gf-conf-name"
            type="text"
            class="gf-sv-form__input"
            value={editingConfirmation.name}
            oninput={(e) =>
              updateConfirmation(editingIndex!, { name: (e.target as HTMLInputElement).value })}
          />
        </div>

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-conf-type-message">Confirmation Type</label>
          <div class="gf-sv-form__radios">
            <label class="gf-sv-form__radio">
              <input
                id="gf-conf-type-message"
                type="radio"
                name="conf-type"
                value="message"
                checked={editingConfirmation.type === 'message'}
                onchange={() => updateConfirmation(editingIndex!, { type: 'message' })}
              />
              Text
            </label>
            <label class="gf-sv-form__radio">
              <input
                type="radio"
                name="conf-type"
                value="page"
                checked={editingConfirmation.type === 'page'}
                onchange={() => updateConfirmation(editingIndex!, { type: 'page' })}
              />
              Page
            </label>
            <label class="gf-sv-form__radio">
              <input
                type="radio"
                name="conf-type"
                value="redirect"
                checked={editingConfirmation.type === 'redirect'}
                onchange={() => updateConfirmation(editingIndex!, { type: 'redirect' })}
              />
              Redirect
            </label>
          </div>
        </div>

        {#if editingConfirmation.type === 'message'}
          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-editor-{editingConfirmation.id}"
              >Message <span class="gf-sv-form__required">(Required)</span></label
            >
            <WpEditor
              id="gf-conf-editor-{editingConfirmation.id}"
              value={editingConfirmation.message ?? ''}
              onchange={(val) => updateConfirmation(editingIndex!, { message: val })}
            />
          </div>

          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-autoformat">Auto-Formatting</label>
            <label class="gf-sv-form__toggle-row">
              <input
                id="gf-conf-autoformat"
                type="checkbox"
                checked={(editingConfirmation as unknown as Record<string, unknown>)
                  .disableAutoformat === true}
                onchange={(e) =>
                  updateConfirmation(editingIndex!, {
                    disableAutoformat: (e.target as HTMLInputElement).checked,
                  } as Partial<FormConfirmation>)}
              />
              <span>Disable auto-formatting</span>
            </label>
          </div>
        {:else if editingConfirmation.type === 'redirect'}
          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-redirect-url"
              >Redirect URL <span class="gf-sv-form__required">(Required)</span></label
            >
            <input
              id="gf-conf-redirect-url"
              type="url"
              class="gf-sv-form__input"
              value={editingConfirmation.url ?? ''}
              oninput={(e) =>
                updateConfirmation(editingIndex!, { url: (e.target as HTMLInputElement).value })}
              placeholder="https://"
            />
          </div>

          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-redirect-qs"
              >Pass Field Data via Query String</label
            >
            <p class="gf-sv-form__sample">
              Sample: phone=&#123;Phone:1&#125;&amp;email=&#123;Email:2&#125;
            </p>
            <div class="gf-sv-form__input-wrap">
              <input
                id="gf-conf-redirect-qs"
                type="text"
                class="gf-sv-form__input"
                value={(editingConfirmation as unknown as Record<string, unknown>).queryString ??
                  ''}
                oninput={(e) =>
                  updateConfirmation(editingIndex!, {
                    queryString: (e.target as HTMLInputElement).value,
                  } as Partial<FormConfirmation>)}
              />
              <button type="button" class="gf-sv-form__merge-btn" title="Insert merge tag"
                >&#123;&#183;&#125;</button
              >
            </div>
          </div>
        {:else if editingConfirmation.type === 'page'}
          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-page-select"
              >Page <span class="gf-sv-form__required">(Required)</span></label
            >
            <select
              id="gf-conf-page-select"
              class="gf-sv-form__input"
              value={editingConfirmation.pageId ?? ''}
              onchange={(e) =>
                updateConfirmation(editingIndex!, {
                  pageId: Number((e.target as HTMLSelectElement).value),
                })}
            >
              <option value="">Select a Page</option>
            </select>
          </div>

          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-conf-page-qs"
              >Pass Field Data via Query String</label
            >
            <p class="gf-sv-form__sample">
              Sample: phone=&#123;Phone:1&#125;&amp;email=&#123;Email:2&#125;
            </p>
            <div class="gf-sv-form__input-wrap">
              <input
                id="gf-conf-page-qs"
                type="text"
                class="gf-sv-form__input"
                value={(editingConfirmation as unknown as Record<string, unknown>).queryString ??
                  ''}
                oninput={(e) =>
                  updateConfirmation(editingIndex!, {
                    queryString: (e.target as HTMLInputElement).value,
                  } as Partial<FormConfirmation>)}
              />
              <button type="button" class="gf-sv-form__merge-btn" title="Insert merge tag"
                >&#123;&#183;&#125;</button
              >
            </div>
          </div>
        {/if}

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-conf-conditional">Conditional Logic</label>
          <label class="gf-sv-form__toggle-row">
            <input
              id="gf-conf-conditional"
              type="checkbox"
              checked={(editingConfirmation as unknown as Record<string, unknown>)
                .enableConditionalLogic === true}
              onchange={(e) =>
                updateConfirmation(editingIndex!, {
                  enableConditionalLogic: (e.target as HTMLInputElement).checked,
                } as Partial<FormConfirmation>)}
            />
            <span>Enable conditional logic</span>
          </label>
        </div>
      </div>
    </div>

    <div class="gf-settings-view__save-bar">
      <Button variant="primary" disabled={isSaving} onclick={handleSave}>
        {isSaving ? 'Updating...' : 'Update Confirmation'}
      </Button>
      {#if saveMsg}
        <span class="gf-settings-view__save-msg">{saveMsg}</span>
      {/if}
    </div>
  </div>
{:else}
  <!-- Table list view -->
  <div class="gf-sv-table-wrap">
    <div class="gf-sv-table__toolbar">
      <Button variant="secondary" onclick={addConfirmation}>Add New</Button>
    </div>

    <table class="gf-sv-table">
      <thead>
        <tr>
          <th class="gf-sv-table__th">Name</th>
          <th class="gf-sv-table__th">Type</th>
          <th class="gf-sv-table__th">Content</th>
        </tr>
      </thead>
      <tbody>
        {#each confirmations as conf, index (conf.id)}
          <tr class="gf-sv-table__row">
            <td class="gf-sv-table__td gf-sv-table__td--name">
              <button
                type="button"
                class="gf-sv-table__name-link"
                onclick={() => (editingIndex = index)}
              >
                {conf.name}
              </button>
              <div class="gf-sv-table__row-actions">
                <button type="button" onclick={() => (editingIndex = index)}>Edit</button>
                <span class="gf-sv-table__sep">|</span>
                <button type="button" onclick={() => duplicateConfirmation(index)}>Duplicate</button
                >
                <span class="gf-sv-table__sep">|</span>
                <button
                  type="button"
                  class="gf-sv-table__action--delete"
                  onclick={() => removeConfirmation(index)}>Delete</button
                >
              </div>
            </td>
            <td class="gf-sv-table__td">{getTypeLabel(conf.type)}</td>
            <td class="gf-sv-table__td gf-sv-table__td--content">{getContentPreview(conf)}</td>
          </tr>
        {/each}
        {#if confirmations.length === 0}
          <tr>
            <td class="gf-sv-table__td gf-sv-table__td--empty" colspan="3"
              >No confirmations yet. Click "Add New" to create one.</td
            >
          </tr>
        {/if}
      </tbody>
      <tfoot>
        <tr>
          <th class="gf-sv-table__th">Name</th>
          <th class="gf-sv-table__th">Type</th>
          <th class="gf-sv-table__th">Content</th>
        </tr>
      </tfoot>
    </table>
  </div>
{/if}
