<script lang="ts">
  interface Props {
    value: string | number;
    label: string;
  }

  let { value, label }: Props = $props();
</script>

<div class="gf-stat-card">
  <div class="gf-stat-card__value">{value}</div>
  <div class="gf-stat-card__label">{label}</div>
</div>
