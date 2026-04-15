<script lang="ts">
  interface Props {
    id?: string;
    label: string;
    description?: string;
    checked: boolean;
    onchange: (checked: boolean) => void;
  }

  let { id = undefined, label, description, checked, onchange }: Props = $props();
</script>

<div class="gf-settings-view__switch-row">
  <div>
    <span class="gf-settings-view__switch-label">{label}</span>
    {#if description}
      <p class="gf-settings-view__help">{description}</p>
    {/if}
  </div>
  <button
    {id}
    type="button"
    role="switch"
    aria-label={label}
    aria-checked={checked}
    class="gf-settings-toggle {checked ? 'is-on' : ''}"
    onclick={() => onchange(!checked)}
  >
    <span class="gf-settings-toggle__knob"></span>
  </button>
</div>
