import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

export default defineConfig({
    root: fileURLToPath(new URL('./resources/mobile/', import.meta.url)),
    base: './',
    publicDir: false,
    build: {
        outDir: fileURLToPath(new URL('./public/movil/', import.meta.url)),
        emptyOutDir: false,
    },
});
