import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

// The simulator page loads the built entry (resources/assets/app/.vite/manifest.json says which file) from the module's
// asset route; workers and the engine are loaded relative to it. File names carry a content hash, so the route may
// let browsers cache them for good.
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  base: './',
  worker: { format: 'es' },
  build: {
    outDir: '../resources/assets/app',
    emptyOutDir: true,
    manifest: true,
    assetsDir: '',
    assetsInlineLimit: 0,
    rollupOptions: { input: 'src/main.ts' },
  },
})
