import { useEffect, useRef } from 'react';

/**
 * Menutup menu saat klik di luar atau tombol Escape. Kembaliannya ref untuk elemen pembungkus menu.
 */
export default function useDismiss(isOpen, close) {
    const ref = useRef(null);

    useEffect(() => {
        if (!isOpen) {
            return undefined;
        }

        const onPointerDown = (event) => {
            if (ref.current && !ref.current.contains(event.target)) {
                close();
            }
        };
        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                close();
                ref.current?.querySelector('[aria-expanded]')?.focus();
            }
        };

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [isOpen, close]);

    return ref;
}
