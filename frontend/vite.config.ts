import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import type { Plugin } from 'vite';

// Production serves the service worker from the site root (see Dockerfile) so it can control '/';
// the dev server only serves public files under base, so map the root URL onto it.
const rootServiceWorker = (): Plugin => ({
  name: 'ismenos-root-service-worker',
  configureServer(server) {
    server.middlewares.use((req, _res, next) => {
      if (req.url === '/service-worker.js') {
        req.url = '/app/service-worker.js';
      }
      next();
    });
  },
});

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '');
  const proxyTarget = env.VITE_API_PROXY_TARGET || 'http://localhost:8080';

  return {
    base: '/app/',
    plugins: [vue(), rootServiceWorker()],
    server: {
      port: 5173,
      proxy: {
        '/api': proxyTarget,
        // Anchored: a bare '/s' prefix would also proxy /service-worker.js away from the dev server.
        '^/s/': proxyTarget,
        '/login': proxyTarget,
        '/logout': proxyTarget,
        '/health': proxyTarget,
      },
    },
  };
});
