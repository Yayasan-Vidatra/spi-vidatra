import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';

// Tes komponen React (Langkah 6a), terpisah dari vite.config.js agar plugin Laravel tidak ikut berjalan.
export default defineConfig({
    plugins: [react()],
    test: {
        environment: 'jsdom',
        include: ['tests/js/**/*.test.{js,jsx}'],
    },
});
