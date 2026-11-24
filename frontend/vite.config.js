import { defineConfig } from 'vite';

export default defineConfig({
  root: '.',
  // Plusieurs points d'entrée HTML
  build: {
    rollupOptions: {
      input: {
        main: 'index.html',
        app: 'app.html',
      },
    },
    outDir: 'dist',
  },
  server: {
    port: 5173,
    // Proxy vers le backend en développement
    proxy: {
      '/api': {
        target: 'http://localhost:3000',
        changeOrigin: true,
      },
      '/ws': {
        target: 'ws://localhost:3000',
        ws: true,
      },
    },
  },
});
