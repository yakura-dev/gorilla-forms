<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import type { FormNotification } from '../types';
  import WpEditor from './WpEditor.svelte';
  import Button from '../components/Button.svelte';
  import StatusBadge from '../components/StatusBadge.svelte';
  import MergeTagInput from '../components/MergeTagInput.svelte';

  const notifications = $derived(editorStore.schema.notifications ?? []);

  let editingIndex = $state<number | null>(null);

  const editingNotification = $derived(
    editingIndex !== null ? (notifications[editingIndex] ?? null) : null,
  );

  function updateNotification(index: number, changes: Partial<FormNotification>) {
    const updated = [...notifications];
    updated[index] = { ...updated[index], ...changes };
    editorStore.schema = { ...editorStore.schema, notifications: updated };
  }

  function addNotification() {
    const id = 'notif_' + Math.random().toString(36).slice(2, 8);
    const newNotif: FormNotification = {
      id,
      name: 'Admin Notification',
      channel: 'email',
      to: '{admin_email}',
      subject: `New submission from ${editorStore.formTitle}`,
      body: '{all_fields}',
      isActive: true,
    };
    const newIndex = notifications.length;
    editorStore.schema = { ...editorStore.schema, notifications: [...notifications, newNotif] };
    editingIndex = newIndex;
  }

  function duplicateNotification(index: number) {
    const source = notifications[index];
    const id = 'notif_' + Math.random().toString(36).slice(2, 8);
    const copy: FormNotification = {
      ...JSON.parse(JSON.stringify(source)),
      id,
      name: `${source.name} (Copy)`,
    };
    editorStore.schema = { ...editorStore.schema, notifications: [...notifications, copy] };
  }

  function removeNotification(index: number) {
    if (!confirm('Delete this notification?')) return;
    const updated = notifications.filter((_, i) => i !== index);
    editorStore.schema = { ...editorStore.schema, notifications: updated };
    if (editingIndex === index) editingIndex = null;
  }

  function toggleActive(index: number) {
    updateNotification(index, { isActive: !notifications[index].isActive });
  }

  let isSaving = $state(false);
  let saveMsg = $state<string | null>(null);

  async function handleSave() {
    isSaving = true;
    await editorStore.save();
    isSaving = false;
    saveMsg = 'Notification updated.';
    setTimeout(() => (saveMsg = null), 3000);
  }

  // Send To mode
  let sendToMode = $state<'email' | 'field' | 'routing'>('email');

  // Routing rules
  interface RoutingRule {
    email: string;
    fieldId: string;
    operator: string;
    value: string;
  }

  let routingRules = $state<RoutingRule[]>([{ email: '', fieldId: '', operator: 'is', value: '' }]);

  function updateRoutingRule(index: number, key: keyof RoutingRule, val: string) {
    routingRules = routingRules.map((r, i) => (i === index ? { ...r, [key]: val } : r));
  }

  function addRoutingRule() {
    routingRules = [...routingRules, { email: '', fieldId: '', operator: 'is', value: '' }];
  }

  function removeRoutingRule(index: number) {
    routingRules = routingRules.filter((_, i) => i !== index);
  }
</script>

{#if editingIndex !== null && editingNotification}
  <!-- Edit view -->
  <div class="gf-sv-edit">
    <button type="button" class="gf-sv-edit__back" onclick={() => (editingIndex = null)}>
      &larr; Back to Notifications
    </button>

    <div class="gf-sv-edit__card">
      <div class="gf-sv-edit__card-header">Notifications</div>
      <div class="gf-sv-edit__card-body">
        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-notif-name"
            >Name <span class="gf-sv-form__required">(Required)</span></label
          >
          <input
            id="gf-notif-name"
            type="text"
            class="gf-sv-form__input"
            value={editingNotification.name}
            oninput={(e) =>
              updateNotification(editingIndex!, { name: (e.target as HTMLInputElement).value })}
          />
        </div>

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-notif-sendto-email">Send To</label>
          <div class="gf-sv-form__radios">
            <label class="gf-sv-form__radio">
              <input
                id="gf-notif-sendto-email"
                type="radio"
                name="send-to-mode"
                value="email"
                checked={sendToMode === 'email'}
                onchange={() => (sendToMode = 'email')}
              />
              Enter Email
            </label>
            <label class="gf-sv-form__radio">
              <input
                type="radio"
                name="send-to-mode"
                value="field"
                checked={sendToMode === 'field'}
                onchange={() => (sendToMode = 'field')}
              />
              Select a Field
            </label>
            <label class="gf-sv-form__radio">
              <input
                type="radio"
                name="send-to-mode"
                value="routing"
                checked={sendToMode === 'routing'}
                onchange={() => (sendToMode = 'routing')}
              />
              Configure Routing
            </label>
          </div>
        </div>

        {#if sendToMode === 'email'}
          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-notif-send-to-email"
              >Send To Email <span class="gf-sv-form__required">(Required)</span></label
            >
            <div class="gf-sv-form__input-wrap">
              <input
                id="gf-notif-send-to-email"
                type="text"
                class="gf-sv-form__input"
                value={editingNotification.to}
                oninput={(e) =>
                  updateNotification(editingIndex!, { to: (e.target as HTMLInputElement).value })}
                placeholder="&#123;admin_email&#125;"
              />
              <button type="button" class="gf-sv-form__merge-btn" title="Insert merge tag"
                >&#123;&#183;&#125;</button
              >
            </div>
          </div>
        {:else if sendToMode === 'field'}
          <div class="gf-sv-form__field">
            <label class="gf-sv-form__label" for="gf-notif-select-field"
              >Select a Field <span class="gf-sv-form__required">(Required)</span></label
            >
            <select
              id="gf-notif-select-field"
              class="gf-sv-form__input"
              value={editingNotification.to}
              onchange={(e) =>
                updateNotification(editingIndex!, { to: (e.target as HTMLSelectElement).value })}
            >
              <option value="">Select a field...</option>
              {#each editorStore.fields as field (field.id)}
                {#if field.type === 'email'}
                  <option value="&#123;{field.label}:{field.id}&#125;">{field.label} (Email)</option
                  >
                {/if}
              {/each}
            </select>
          </div>
        {:else if sendToMode === 'routing'}
          <div class="gf-sv-form__field">
            {#each routingRules as rule, ruleIndex (ruleIndex)}
              <div class="gf-sv-form__routing-row">
                <span class="gf-sv-form__routing-label">Send to</span>
                <input
                  type="text"
                  class="gf-sv-form__routing-input"
                  value={rule.email}
                  oninput={(e) =>
                    updateRoutingRule(ruleIndex, 'email', (e.target as HTMLInputElement).value)}
                  placeholder="email@example.com"
                />
                <span class="gf-sv-form__routing-label">if</span>
                <select
                  class="gf-sv-form__routing-select"
                  value={rule.fieldId}
                  onchange={(e) =>
                    updateRoutingRule(ruleIndex, 'fieldId', (e.target as HTMLSelectElement).value)}
                >
                  <option value="">Select field...</option>
                  {#each editorStore.fields as field (field.id)}
                    <option value={field.id}>{field.label}</option>
                  {/each}
                </select>
                <select
                  class="gf-sv-form__routing-select gf-sv-form__routing-select--sm"
                  value={rule.operator}
                  onchange={(e) =>
                    updateRoutingRule(ruleIndex, 'operator', (e.target as HTMLSelectElement).value)}
                >
                  <option value="is">is</option>
                  <option value="isnot">is not</option>
                  <option value="contains">contains</option>
                  <option value="starts_with">starts with</option>
                  <option value="ends_with">ends with</option>
                </select>
                <input
                  type="text"
                  class="gf-sv-form__routing-input"
                  value={rule.value}
                  oninput={(e) =>
                    updateRoutingRule(ruleIndex, 'value', (e.target as HTMLInputElement).value)}
                  placeholder="Enter value"
                />
                <button
                  type="button"
                  class="gf-sv-form__routing-add"
                  onclick={addRoutingRule}
                  title="Add rule">+</button
                >
                {#if routingRules.length > 1}
                  <button
                    type="button"
                    class="gf-sv-form__routing-remove"
                    onclick={() => removeRoutingRule(ruleIndex)}
                    title="Remove rule">&minus;</button
                  >
                {/if}
              </div>
            {/each}
          </div>
        {/if}

        <div class="gf-sv-form__field">
          <MergeTagInput
            label="From Name"
            value={editingNotification.from ?? ''}
            oninput={(val) => updateNotification(editingIndex!, { from: val })}
          />
        </div>

        <div class="gf-sv-form__field">
          <MergeTagInput
            label="From Email"
            value={((editingNotification as unknown as Record<string, unknown>)
              .fromEmail as string) ?? ''}
            oninput={(val) =>
              updateNotification(editingIndex!, { fromEmail: val } as Partial<FormNotification>)}
            placeholder="&#123;admin_email&#125;"
          />
          <div class="gf-sv-form__warning">
            <span class="gf-sv-form__warning-icon">&#9888;</span>
            <p>
              Warning! Using a third-party email in the From Email field may prevent your
              notification from being delivered. It is best to use an email with the same domain as
              your website.
            </p>
          </div>
        </div>

        <div class="gf-sv-form__field">
          <MergeTagInput
            label="Reply To"
            value={editingNotification.replyTo ?? ''}
            oninput={(val) => updateNotification(editingIndex!, { replyTo: val })}
          />
        </div>

        <div class="gf-sv-form__field">
          <MergeTagInput
            label="BCC"
            value={((editingNotification as unknown as Record<string, unknown>).bcc as string) ??
              ''}
            oninput={(val) =>
              updateNotification(editingIndex!, { bcc: val } as Partial<FormNotification>)}
          />
        </div>

        <div class="gf-sv-form__field">
          <MergeTagInput
            label="Subject"
            required
            value={editingNotification.subject}
            oninput={(val) => updateNotification(editingIndex!, { subject: val })}
          />
        </div>

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-notif-editor-{editingNotification.id}"
            >Message <span class="gf-sv-form__required">(Required)</span></label
          >
          <WpEditor
            id="gf-notif-editor-{editingNotification.id}"
            value={editingNotification.body}
            onchange={(val) => updateNotification(editingIndex!, { body: val })}
          />
        </div>

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-notif-autoformat">Auto-formatting</label>
          <label class="gf-sv-form__toggle-row">
            <input
              id="gf-notif-autoformat"
              type="checkbox"
              checked={(editingNotification as unknown as Record<string, unknown>)
                .disableAutoformat === true}
              onchange={(e) =>
                updateNotification(editingIndex!, {
                  disableAutoformat: (e.target as HTMLInputElement).checked,
                } as Partial<FormNotification>)}
            />
            <span>Disable auto-formatting</span>
          </label>
        </div>

        <div class="gf-sv-form__field">
          <label class="gf-sv-form__label" for="gf-notif-conditional">Conditional Logic</label>
          <label class="gf-sv-form__toggle-row">
            <input
              id="gf-notif-conditional"
              type="checkbox"
              checked={(editingNotification as unknown as Record<string, unknown>)
                .enableConditionalLogic === true}
              onchange={(e) =>
                updateNotification(editingIndex!, {
                  enableConditionalLogic: (e.target as HTMLInputElement).checked,
                } as Partial<FormNotification>)}
            />
            <span>Enable conditional logic</span>
          </label>
        </div>
      </div>
    </div>

    <div class="gf-settings-view__save-bar">
      <Button variant="primary" disabled={isSaving} onclick={handleSave}>
        {isSaving ? 'Updating...' : 'Update Notification'}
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
      <Button variant="secondary" onclick={addNotification}>Add New</Button>
    </div>

    <table class="gf-sv-table">
      <thead>
        <tr>
          <th class="gf-sv-table__th gf-sv-table__th--status">Status</th>
          <th class="gf-sv-table__th">Name</th>
          <th class="gf-sv-table__th">Subject</th>
        </tr>
      </thead>
      <tbody>
        {#each notifications as notif, index (notif.id)}
          <tr class="gf-sv-table__row">
            <td class="gf-sv-table__td gf-sv-table__td--status">
              <StatusBadge status={notif.isActive ? 'active' : 'inactive'} />
            </td>
            <td class="gf-sv-table__td gf-sv-table__td--name">
              <button
                type="button"
                class="gf-sv-table__name-link"
                onclick={() => (editingIndex = index)}
              >
                {notif.name}
              </button>
              <div class="gf-sv-table__row-actions">
                <button type="button" onclick={() => (editingIndex = index)}>Edit</button>
                <span class="gf-sv-table__sep">|</span>
                <button type="button" onclick={() => duplicateNotification(index)}>Duplicate</button
                >
                <span class="gf-sv-table__sep">|</span>
                <button type="button" onclick={() => toggleActive(index)}
                  >{notif.isActive ? 'Deactivate' : 'Activate'}</button
                >
                <span class="gf-sv-table__sep">|</span>
                <button
                  type="button"
                  class="gf-sv-table__action--delete"
                  onclick={() => removeNotification(index)}>Delete</button
                >
              </div>
            </td>
            <td class="gf-sv-table__td">{notif.subject}</td>
          </tr>
        {/each}
        {#if notifications.length === 0}
          <tr>
            <td class="gf-sv-table__td gf-sv-table__td--empty" colspan="3"
              >No notifications yet. Click "Add New" to create one.</td
            >
          </tr>
        {/if}
      </tbody>
      <tfoot>
        <tr>
          <th class="gf-sv-table__th gf-sv-table__th--status">Status</th>
          <th class="gf-sv-table__th">Name</th>
          <th class="gf-sv-table__th">Subject</th>
        </tr>
      </tfoot>
    </table>
  </div>
{/if}
