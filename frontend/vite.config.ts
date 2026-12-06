import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig(({ command, mode }) => {
  const env = loadEnv(mode, process.cwd(), '')

  return {
    plugins: [react()],

    // Subpasta onde o sistema é publicado (VITE_BASE). No `npm run dev` é sempre a raiz.
    base: command === 'build' ? env.VITE_BASE || '/' : '/',

    server: {
      proxy: {
        // Em dev, /api vai para o PHP (VITE_API_TARGET). O Host do navegador (localhost) é mantido,
        // então o PHP usa config/clients/localhost/.env. Os cookies voltam com path "/"
        // para o navegador enviá-los ao localhost:5173.
        '/api': {
          target: env.VITE_API_TARGET || 'http://127.0.0.1:8083/estrutura-mvc',
          cookiePathRewrite: '/',
        },
      },
    },

    // O build vai para ../public, ao lado do index.php (que não é apagado).
    build: {
      outDir: '../public',
      emptyOutDir: false,
    },
  }
})
