<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import type { FormField, ConditionalLogicRule } from '../types';

  interface Props {
    field: FormField;
  }

  let { field }: Props = $props();

  const otherFields = $derived(
    editorStore.schema.fields.filter(
      (f) => f.id !== field.id && !['section', 'page_break', 'html', 'spacer'].includes(f.type),
    ),
  );

  const logic = $derived(field.conditionalLogic);
  const rules = $derived((logic?.rules ?? []) as ConditionalLogicRule[]);
  const actionType = $derived(logic?.actions?.[0]?.type ?? 'show');
  const groupType = $derived(logic?.type ?? 'all');

  // Node positions
  const NODE_W = 160;
  const NODE_H = 48;
  const GAP_X = 60;
  const GAP_Y = 20;
  const START_X = 20;
  const START_Y = 20;

  // Calculate SVG dimensions
  const svgWidth = $derived(START_X + NODE_W * 3 + GAP_X * 2 + 40);
  const svgHeight = $derived(Math.max(200, START_Y + rules.length * (NODE_H + GAP_Y) + 40));

  function getFieldLabel(fieldId: string): string {
    return otherFields.find((f) => f.id === fieldId)?.label ?? fieldId;
  }

  function getOperatorLabel(op: string): string {
    const map: Record<string, string> = {
      is: '=',
      is_not: '≠',
      greater_than: '>',
      less_than: '<',
      contains: '∋',
      not_contains: '∌',
      is_empty: '∅',
      is_not_empty: '≠∅',
      starts_with: '^=',
      ends_with: '$=',
    };
    return map[op] ?? op;
  }

  // Bezier curve between two points
  function bezierPath(x1: number, y1: number, x2: number, y2: number): string {
    const cx = (x1 + x2) / 2;
    return `M ${x1} ${y1} C ${cx} ${y1}, ${cx} ${y2}, ${x2} ${y2}`;
  }
</script>

<div class="gf-visual-logic">
  {#if !logic || rules.length === 0}
    <div class="gf-visual-logic__empty">
      No conditional logic configured. Enable it in the rule builder above.
    </div>
  {:else}
    <svg width={svgWidth} height={svgHeight} class="gf-visual-logic__canvas">
      <!-- Connection lines -->
      {#each rules as _rule, i (i)}
        {@const ruleY = START_Y + i * (NODE_H + GAP_Y) + NODE_H / 2}
        {@const condX = START_X + NODE_W + GAP_X}
        {@const actionX = condX + NODE_W + GAP_X}

        <!-- Field → Condition -->
        <path
          d={bezierPath(START_X + NODE_W, ruleY, condX, ruleY)}
          fill="none"
          stroke="#d1d5db"
          stroke-width="2"
        />

        <!-- Condition → Action -->
        {#if i === 0}
          <path
            d={bezierPath(
              condX + NODE_W,
              ruleY,
              actionX,
              START_Y + ((rules.length - 1) * (NODE_H + GAP_Y)) / 2 + NODE_H / 2,
            )}
            fill="none"
            stroke="#d1d5db"
            stroke-width="2"
          />
        {:else}
          <path
            d={bezierPath(
              condX + NODE_W,
              ruleY,
              actionX,
              START_Y + ((rules.length - 1) * (NODE_H + GAP_Y)) / 2 + NODE_H / 2,
            )}
            fill="none"
            stroke="#d1d5db"
            stroke-width="2"
          />
        {/if}
      {/each}

      <!-- Field source nodes -->
      {#each rules as rule, i (i)}
        {@const y = START_Y + i * (NODE_H + GAP_Y)}
        <g>
          <rect
            x={START_X}
            {y}
            width={NODE_W}
            height={NODE_H}
            rx="6"
            fill="#eff6ff"
            stroke="#3b82f6"
            stroke-width="1.5"
          />
          <text
            x={START_X + NODE_W / 2}
            y={y + NODE_H / 2 + 4}
            text-anchor="middle"
            font-size="12"
            fill="#1e40af"
          >
            {getFieldLabel((rule as ConditionalLogicRule).field).slice(0, 18)}
          </text>
        </g>
      {/each}

      <!-- Condition nodes -->
      {#each rules as rule, i (i)}
        {@const x = START_X + NODE_W + GAP_X}
        {@const y = START_Y + i * (NODE_H + GAP_Y)}
        {@const r = rule as ConditionalLogicRule}
        <g>
          <rect
            {x}
            {y}
            width={NODE_W}
            height={NODE_H}
            rx="6"
            fill="#fefce8"
            stroke="#eab308"
            stroke-width="1.5"
          />
          <text
            x={x + NODE_W / 2}
            y={y + NODE_H / 2 + 4}
            text-anchor="middle"
            font-size="11"
            fill="#854d0e"
          >
            {getOperatorLabel(r.operator)}
            {String(r.value ?? '').slice(0, 10)}
          </text>
        </g>
      {/each}

      <!-- Group type label -->
      {#if rules.length > 1}
        {@const midY = START_Y + ((rules.length - 1) * (NODE_H + GAP_Y)) / 2 + NODE_H / 2}
        <text
          x={START_X + NODE_W + GAP_X + NODE_W / 2}
          y={midY - NODE_H / 2 - 8}
          text-anchor="middle"
          font-size="11"
          fill="#6b7280"
          font-weight="600"
        >
          {groupType === 'all' ? 'AND' : 'OR'}
        </text>
      {/if}

      <!-- Action node -->
      {#if rules.length > 0}
        {@const actionX = START_X + (NODE_W + GAP_X) * 2}
        {@const actionY = START_Y + ((rules.length - 1) * (NODE_H + GAP_Y)) / 2}
        <g>
          <rect
            x={actionX}
            y={actionY}
            width={NODE_W}
            height={NODE_H}
            rx="6"
            fill={actionType === 'show' ? '#f0fdf4' : '#fef2f2'}
            stroke={actionType === 'show' ? '#22c55e' : '#ef4444'}
            stroke-width="1.5"
          />
          <text
            x={actionX + NODE_W / 2}
            y={actionY + NODE_H / 2 + 4}
            text-anchor="middle"
            font-size="12"
            fill={actionType === 'show' ? '#166534' : '#991b1b'}
            font-weight="600"
          >
            {actionType === 'show' ? 'Show' : 'Hide'} field
          </text>
        </g>
      {/if}
    </svg>
  {/if}
</div>

<style>
  .gf-visual-logic {
    overflow-x: auto;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    background: #fafafa;
    padding: 8px;
  }
  .gf-visual-logic__canvas {
    display: block;
  }
  .gf-visual-logic__empty {
    padding: 24px;
    text-align: center;
    color: #9ca3af;
    font-size: 13px;
  }
</style>
