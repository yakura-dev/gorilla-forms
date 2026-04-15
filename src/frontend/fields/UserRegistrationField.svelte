<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const error = $derived(formState.errors[field.id]);

  const showUsername = $derived(field.showUsername !== false);
  const showEmail = $derived(field.showEmail !== false);
  const showPassword = $derived(field.showPassword !== false);
  const showFirstName = $derived(field.showFirstName !== false);
  const showLastName = $derived(field.showLastName !== false);

  const value = $derived((formState.values[field.id] as Record<string, string>) ?? {});

  function updatePart(part: string, val: string) {
    formState.setValue(field.id, { ...value, [part]: val });
  }
</script>

<fieldset
  class="gf-field gf-user-registration"
  id="gf-field-{field.id}"
  aria-describedby={error ? `gf-err-${field.id}` : undefined}
>
  <legend class="gf-label"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</legend
  >
  <div class="gf-user-registration-fields">
    {#if showFirstName}
      <div class="gf-sub-field">
        <label class="gf-sub-label" for="gf-{field.id}-firstName">First Name</label>
        <input
          id="gf-{field.id}-firstName"
          type="text"
          class="gf-input"
          value={value.firstName ?? ''}
          oninput={(e) => updatePart('firstName', (e.target as HTMLInputElement).value)}
          placeholder="First Name"
        />
      </div>
    {/if}
    {#if showLastName}
      <div class="gf-sub-field">
        <label class="gf-sub-label" for="gf-{field.id}-lastName">Last Name</label>
        <input
          id="gf-{field.id}-lastName"
          type="text"
          class="gf-input"
          value={value.lastName ?? ''}
          oninput={(e) => updatePart('lastName', (e.target as HTMLInputElement).value)}
          placeholder="Last Name"
        />
      </div>
    {/if}
    {#if showUsername}
      <div class="gf-sub-field">
        <label class="gf-sub-label" for="gf-{field.id}-username">Username</label>
        <input
          id="gf-{field.id}-username"
          type="text"
          class="gf-input"
          value={value.username ?? ''}
          oninput={(e) => updatePart('username', (e.target as HTMLInputElement).value)}
          placeholder="Username"
          autocomplete="username"
        />
      </div>
    {/if}
    {#if showEmail}
      <div class="gf-sub-field">
        <label class="gf-sub-label" for="gf-{field.id}-email">Email</label>
        <input
          id="gf-{field.id}-email"
          type="email"
          class="gf-input"
          value={value.email ?? ''}
          oninput={(e) => updatePart('email', (e.target as HTMLInputElement).value)}
          placeholder="Email"
          autocomplete="email"
        />
      </div>
    {/if}
    {#if showPassword}
      <div class="gf-sub-field">
        <label class="gf-sub-label" for="gf-{field.id}-password">Password</label>
        <input
          id="gf-{field.id}-password"
          type="password"
          class="gf-input"
          value={value.password ?? ''}
          oninput={(e) => updatePart('password', (e.target as HTMLInputElement).value)}
          placeholder="Password"
          autocomplete="new-password"
        />
      </div>
    {/if}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</fieldset>
