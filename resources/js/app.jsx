import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

createInertiaApp({
    // Nonce CSP dari app.blade.php untuk <style> progress bar Inertia.
    nonce: document.querySelector('meta[property="csp-nonce"]')?.nonce,
    title: (title) => (title ? `${title} - Folder Kerja SPI` : 'Folder Kerja SPI'),
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.jsx', { eager: true });
        return pages[`./pages/${name}.jsx`];
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});