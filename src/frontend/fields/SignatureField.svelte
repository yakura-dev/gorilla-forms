<script lang="ts">
  import { onMount } from 'svelte';
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const canvasWidth = $derived((field.canvasWidth as number) ?? 500);
  const canvasHeight = $derived((field.canvasHeight as number) ?? 200);
  const penColor = $derived((field.penColor as string) ?? '#000000');

  let canvas = $state<HTMLCanvasElement | undefined>(undefined);
  let ctx = $state<CanvasRenderingContext2D | null>(null);
  let isDrawing = $state(false);

  onMount(() => {
    if (canvas) {
      ctx = canvas.getContext('2d');
    }
  });

  function startDraw(e: MouseEvent) {
    if (!ctx) return;
    isDrawing = true;
    ctx.beginPath();
    ctx.moveTo(e.offsetX, e.offsetY);
  }

  function draw(e: MouseEvent) {
    if (!isDrawing || !ctx) return;
    ctx.strokeStyle = penColor;
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineTo(e.offsetX, e.offsetY);
    ctx.stroke();
  }

  function endDraw() {
    if (!isDrawing) return;
    isDrawing = false;
    if (canvas) {
      const dataUrl = canvas.toDataURL('image/png');
      formState.setValue(field.id, dataUrl);
    }
  }

  function startDrawTouch(e: TouchEvent) {
    e.preventDefault();
    if (!ctx || !canvas) return;
    isDrawing = true;
    const rect = canvas.getBoundingClientRect();
    const touch = e.touches[0];
    ctx.beginPath();
    ctx.moveTo(touch.clientX - rect.left, touch.clientY - rect.top);
  }

  function drawTouch(e: TouchEvent) {
    e.preventDefault();
    if (!isDrawing || !ctx || !canvas) return;
    const rect = canvas.getBoundingClientRect();
    const touch = e.touches[0];
    ctx.strokeStyle = penColor;
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.lineTo(touch.clientX - rect.left, touch.clientY - rect.top);
    ctx.stroke();
  }

  function clearCanvas() {
    if (!ctx || !canvas) return;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    formState.setValue(field.id, '');
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-signature" role="group" aria-labelledby="gf-label-{field.id}">
    <canvas
      bind:this={canvas}
      width={canvasWidth}
      height={canvasHeight}
      class="gf-signature__canvas"
      onmousedown={startDraw}
      onmousemove={draw}
      onmouseup={endDraw}
      onmouseleave={endDraw}
      ontouchstart={startDrawTouch}
      ontouchmove={drawTouch}
      ontouchend={endDraw}
    ></canvas>
    <button type="button" class="gf-signature__clear" onclick={clearCanvas}>Clear</button>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-signature__canvas {
    border: 1px solid;
    border-color: inherit;
    background: Canvas;
    cursor: crosshair;
    touch-action: none;
    display: block;
    max-width: 100%;
  }
  .gf-signature__clear {
    margin-top: 8px;
    cursor: pointer;
    font-size: inherit;
    font-family: inherit;
  }
</style>
