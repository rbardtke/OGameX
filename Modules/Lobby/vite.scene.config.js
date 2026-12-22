// Builds the Lobby's 3D background (resources/scene) into one file, resources/assets/space.js, which the module
// serves itself. Run with: npm run build:lobby-scene
import { defineConfig } from 'vite';
import { fileURLToPath } from 'node:url';

const here = (p) => fileURLToPath(new URL(p, import.meta.url));

export default defineConfig({
    configFile: false,
    publicDir: false,
    logLevel: 'warn',
    build: {
        outDir: here('./resources/assets'),
        emptyOutDir: false,
        copyPublicDir: false,
        sourcemap: false,
        target: 'es2020',
        lib: {
            entry: here('./resources/scene/main.js'),
            formats: ['iife'],
            name: 'OGXLobbyScene',
            fileName: () => 'space.js',
        },
        rolldownOptions: {
            output: {
                postBanner: '/*! OGameX Lobby background. Includes three.js (https://threejs.org), MIT License, Copyright 2010-2026 three.js authors. */',
            },
        },
    },
});
