import { defineConfig } from 'vite';

export default defineConfig({
    publicDir: false,
    build: {
        lib: {
            entry: 'resources/js/tiptap-editor.js',
            name: 'ModularCMSTiptap',
            formats: ['iife'],
            fileName: () => 'tiptap-editor.js',
        },
        outDir: 'public/admin-assets',
        emptyOutDir: false,
        sourcemap: false,
        minify: true,
    },
});
