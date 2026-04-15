<script lang="ts">
  import { onMount, onDestroy } from 'svelte';

  interface Props {
    id: string;
    value: string;
    onchange: (value: string) => void;
    rows?: number;
  }

  let { id, value, onchange, rows = 10 }: Props = $props();

  let textareaEl = $state<HTMLTextAreaElement | null>(null);
  let initialized = false;

  // Use type assertions for WP globals instead of declare
  type WpEditor = {
    initialize: (id: string, settings: unknown) => void;
    remove: (id: string) => void;
    getContent: (id: string) => string;
  };
  type TinyMCEEditor = {
    on: (event: string, cb: () => void) => void;
    getContent: () => string;
    setContent: (content: string) => void;
  };
  type TinyMCE = { get: (id: string) => TinyMCEEditor | null };

  function getWp(): { editor?: WpEditor } | undefined {
    return (globalThis as unknown as Record<string, unknown>).wp as
      | { editor?: WpEditor }
      | undefined;
  }

  function getTinymce(): TinyMCE | undefined {
    return (globalThis as unknown as Record<string, unknown>).tinymce as TinyMCE | undefined;
  }

  onMount(() => {
    const wpObj = getWp();
    // wp.editor is available on WP admin pages
    if (wpObj?.editor) {
      // Remove any previous instance
      wpObj.editor.remove(id);

      wpObj.editor.initialize(id, {
        tinymce: {
          wpautop: true,
          plugins:
            'charmap colorpicker hr lists paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern',
          toolbar1:
            'formatselect | bold italic | bullist numlist | blockquote | alignleft aligncenter alignright | link | wp_adv',
          toolbar2:
            'strikethrough hr forecolor | pastetext removeformat charmap | outdent indent | undo redo | wp_help',
          height: rows * 24,
        },
        quicktags: true,
        mediaButtons: true,
      });

      initialized = true;

      // Listen for changes
      const editor = getTinymce()?.get(id) ?? null;
      if (editor) {
        editor.on('change', () => {
          onchange(editor.getContent());
        });
        editor.on('keyup', () => {
          onchange(editor.getContent());
        });
      }
    }
  });

  onDestroy(() => {
    const wpObj = getWp();
    if (initialized && wpObj?.editor) {
      wpObj.editor.remove(id);
    }
  });
</script>

<div class="gf-wp-editor">
  <textarea
    bind:this={textareaEl}
    {id}
    name={id}
    class="wp-editor-area"
    {rows}
    {value}
    oninput={(e) => onchange((e.target as HTMLTextAreaElement).value)}
  ></textarea>
</div>
