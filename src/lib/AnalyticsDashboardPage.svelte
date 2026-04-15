<script lang="ts">
  import { onMount } from 'svelte';
  import { SvelteDate } from 'svelte/reactivity';
  import { wp } from './api';
  import { router } from './router.svelte';
  import StatCard from './components/StatCard.svelte';

  let formId = $derived(Number(router.params.formId) || 0);
  let summary = $state<Record<string, number>>({});
  let timeseries = $state<Array<{ date: string; submissions: number; views: number }>>([]);
  let fieldStats = $state<
    Array<{ field_id: string; interactions: number; avg_duration_ms: number }>
  >([]);
  let isLoading = $state(true);
  let period = $state('30');

  const startDate = $derived(() => {
    const d = new SvelteDate();
    d.setDate(d.getDate() - Number(period));
    return d.toISOString().split('T')[0];
  });

  async function loadData() {
    if (!formId) return;
    isLoading = true;
    try {
      const [analytics, fields] = await Promise.all([
        fetch(`${wp.restUrl}forms/${formId}/analytics?start_date=${startDate()}`, {
          headers: { 'X-WP-Nonce': wp.nonce },
        }).then((r) => r.json()),
        fetch(`${wp.restUrl}forms/${formId}/analytics/fields?start_date=${startDate()}`, {
          headers: { 'X-WP-Nonce': wp.nonce },
        }).then((r) => r.json()),
      ]);
      summary = analytics.summary ?? {};
      timeseries = analytics.timeseries ?? [];
      fieldStats = fields ?? [];
    } catch {
      /* silent */
    } finally {
      isLoading = false;
    }
  }

  onMount(() => {
    loadData();
  });
  $effect(() => {
    void period;
    loadData();
  });

  const maxSubmissions = $derived(Math.max(1, ...timeseries.map((d) => d.submissions)));

  function formatDuration(ms: number): string {
    if (ms < 1000) return `${ms}ms`;
    const s = Math.round(ms / 1000);
    if (s < 60) return `${s}s`;
    return `${Math.floor(s / 60)}m ${s % 60}s`;
  }
</script>

<div class="gf-page">
  {#if !formId}
    <p class="gf-analytics-hint">Select a form to view analytics.</p>
  {:else if isLoading}
    <p class="gf-analytics-loading"><span class="spinner is-active"></span>Loading analytics...</p>
  {:else}
    <div class="gf-analytics-header">
      <h2 class="gf-analytics-header__title">Form Analytics</h2>
      <select class="gf-analytics-period-select" bind:value={period}>
        <option value="7">Last 7 days</option>
        <option value="30">Last 30 days</option>
        <option value="90">Last 90 days</option>
      </select>
    </div>

    <!-- Overview Cards -->
    <div class="gf-analytics-grid">
      <StatCard value={summary.views ?? 0} label="Views" />
      <StatCard value={summary.submissions ?? 0} label="Submissions" />
      <StatCard value="{summary.conversion_rate ?? 0}%" label="Conversion Rate" />
      <StatCard value={formatDuration(summary.avg_duration_ms ?? 0)} label="Avg. Completion Time" />
    </div>

    <!-- Submissions Chart (SVG) -->
    {#if timeseries.length > 0}
      <div class="gf-settings-card gf-analytics-chart">
        <h3 class="gf-analytics-chart__title">Submissions Over Time</h3>
        <svg
          width="100%"
          height="200"
          viewBox="0 0 {timeseries.length * 30} 200"
          preserveAspectRatio="none"
        >
          {#each timeseries as point, i (i)}
            {@const barHeight = (point.submissions / maxSubmissions) * 160}
            <rect
              x={i * 30 + 4}
              y={180 - barHeight}
              width="22"
              height={barHeight}
              fill="#333"
              rx="2"
              opacity="0.8"
            >
              <title>{point.date}: {point.submissions} submissions</title>
            </rect>
          {/each}
          <line
            x1="0"
            y1="180"
            x2={timeseries.length * 30}
            y2="180"
            stroke="#e5e7eb"
            stroke-width="1"
          />
        </svg>
      </div>
    {/if}

    <!-- Field Analytics Table -->
    {#if fieldStats.length > 0}
      <div class="gf-settings-card gf-analytics-table-card">
        <h3 class="gf-analytics-chart__title">Field Interactions</h3>
        <table class="gf-analytics-table">
          <thead>
            <tr>
              <th>Field</th>
              <th class="is-right">Interactions</th>
              <th class="is-right">Avg. Time</th>
            </tr>
          </thead>
          <tbody>
            {#each fieldStats as field (field.field_id)}
              <tr>
                <td>{field.field_id}</td>
                <td class="is-right">{field.interactions}</td>
                <td class="is-right">{formatDuration(Math.round(Number(field.avg_duration_ms)))}</td
                >
              </tr>
            {/each}
          </tbody>
        </table>
      </div>
    {/if}
  {/if}
</div>
