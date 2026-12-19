import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [tailwindcss()],
    build: {
        manifest: true,
        rollupOptions: {
            input: fileURLToPath(new URL('./Fixtures/browser.css', import.meta.url)),
        },
    },
});
