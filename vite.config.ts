import { defineConfig } from 'vite'
import { svelte } from '@sveltejs/vite-plugin-svelte'

export default defineConfig({
  plugins: [svelte()],
  build: {
    outDir: 'assets',
    emptyOutDir: true,
    minify: false,
    rollupOptions: {
      input: {
        'yakura-gorilla-forms': 'src/main.ts',
        'yakura-gorilla-forms-frontend': 'src/frontend/main.ts',
      },
      output: {
        entryFileNames: 'js/[name].js',
        chunkFileNames: 'js/[name].js',
        assetFileNames: 'css/[name][extname]',
      },
    },
  },
})
