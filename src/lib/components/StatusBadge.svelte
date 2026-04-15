<script lang="ts">
  interface Props {
    status: 'active' | 'inactive' | 'published' | 'draft' | 'archived';
  }

  let { status }: Props = $props();

  const labelMap: Record<string, string> = {
    active: 'Active',
    inactive: 'Inactive',
    published: 'Active',
    draft: 'Inactive',
    archived: 'Archived',
  };

  // Map all statuses to active/inactive/archived for styling
  const styleMap: Record<string, string> = {
    active: 'active',
    inactive: 'inactive',
    published: 'active',
    draft: 'inactive',
    archived: 'archived',
  };
</script>

<span class="gf-badge gf-badge--{styleMap[status] ?? 'inactive'}">
  {labelMap[status] ?? status}
</span>
