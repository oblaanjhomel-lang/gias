import { createReadStream, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath, URL } from 'node:url'

import { defineConfig, type Plugin } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import tailwindcss from '@tailwindcss/vite'
import { VitePWA } from 'vite-plugin-pwa'

/**
 * Photo check-in face models (@vladmandic/human), served at /models/human/ from node_modules in
 * dev and copied into the build, so they come from our own domain (no CDN). Only the models
 * src/lib/face.ts enables: detector, mesh, descriptor.
 */
const HUMAN_MODELS_DIR = fileURLToPath(
  new URL('./node_modules/@vladmandic/human/models', import.meta.url),
)
const FACE_MODEL_FILES = ['blazeface', 'facemesh', 'faceres'].flatMap((m) => [
  `${m}.json`,
  `${m}.bin`,
])

function faceModels(): Plugin {
  const contentType = (file: string) =>
    file.endsWith('.json') ? 'application/json' : 'application/octet-stream'

  return {
    name: 'gias-face-models',
    configureServer(server) {
      server.middlewares.use('/models/human', (req, res, next) => {
        const file = decodeURIComponent((req.url ?? '').split('?')[0]!.replace(/^\//, ''))
        if (!FACE_MODEL_FILES.includes(file)) return next()
        res.setHeader('Content-Type', contentType(file))
        createReadStream(join(HUMAN_MODELS_DIR, file)).pipe(res)
      })
    },
    generateBundle() {
      for (const file of FACE_MODEL_FILES) {
        this.emitFile({
          type: 'asset',
          fileName: `models/human/${file}`,
          source: readFileSync(join(HUMAN_MODELS_DIR, file)),
        })
      }
    },
  }
}

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    faceModels(),
    vueDevTools(),
    tailwindcss(),
    // Installable app (PWA). The service worker caches the app shell and fonts only:
    // API responses and map tiles always come from the network.
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.ico', 'apple-touch-icon-180x180.png'],
      manifest: {
        id: '/',
        name: 'GIAS — GIS-Enabled Integrated Analytics System',
        short_name: 'GIAS',
        description: 'OJT placement, attendance and evaluation for DNSC interns and partners.',
        lang: 'en',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        theme_color: '#006B2B',
        background_color: '#F4F2EE',
        icons: [
          { src: 'pwa-64x64.png', sizes: '64x64', type: 'image/png' },
          { src: 'pwa-192x192.png', sizes: '192x192', type: 'image/png' },
          { src: 'pwa-512x512.png', sizes: '512x512', type: 'image/png' },
          {
            src: 'maskable-icon-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        globPatterns: ['**/*.{js,css,html,ico,png,svg,woff2}'],
        // Same-origin backend paths (if the API is served from the app's domain) are never
        // answered with the cached index.html.
        navigateFallbackDenylist: [/^\/api\//, /^\/sanctum\//, /^\/storage\//, /^\/up$/],
        // The face library is fetched (then cached) only by those who open a camera step.
        globIgnores: ['**/human.esm-*.js'],
        runtimeCaching: [
          {
            urlPattern: ({ url }) =>
              url.pathname.startsWith('/models/human/') ||
              /\/assets\/human\.esm-[\w-]+\.js$/.test(url.pathname),
            handler: 'CacheFirst',
            options: {
              cacheName: 'face-models',
              expiration: { maxEntries: 20 },
              cacheableResponse: { statuses: [200] },
            },
          },
          {
            urlPattern: ({ url }) => url.origin === 'https://fonts.googleapis.com',
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'google-fonts-css' },
          },
          {
            urlPattern: ({ url }) => url.origin === 'https://fonts.gstatic.com',
            handler: 'CacheFirst',
            options: {
              cacheName: 'google-fonts-files',
              expiration: { maxEntries: 20, maxAgeSeconds: 60 * 60 * 24 * 365 },
              cacheableResponse: { statuses: [0, 200] },
            },
          },
        ],
      },
      // Service worker in `npm run dev` too, so the app can be installed and tested on a
      // phone over USB (chrome://inspect port forwarding). Output goes to dev-dist/.
      devOptions: { enabled: true, type: 'module' },
    }),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: 'localhost',
    port: 5173,
    strictPort: true,
  },
})
