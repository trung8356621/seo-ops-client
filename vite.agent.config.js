import { defineConfig } from 'vite';
import { createViteConfig } from './vite.shared.config.js';

export default defineConfig(createViteConfig({
    input: [
        'addons/agent-runtime/resources/js/app/main.jsx',
        'addons/agent-runtime/resources/js/workspace/main.jsx',
    ],
    buildDirectory: 'build-agent',
}));
