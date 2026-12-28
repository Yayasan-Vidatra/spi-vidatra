import { useEffect, useRef } from 'react';

/**
 * Dialog modal dengan elemen <dialog> bawaan: fokus terkunci di dalam, Escape dan latar menutup.
 */
export default function Modal({ open, onClose, title, children }) {
    const ref = useRef(null);

    useEffect(() => {
        const dialog = ref.current;

        if (!dialog) {
            return;
        }

        if (open && !dialog.open) {
            dialog.showModal?.();
        } else if (!open && dialog.open) {
            dialog.close?.();
        }
    }, [open]);

    return (
        <dialog
            ref={ref}
            aria-label={title}
            onClose={onClose}
            onClick={(event) => event.target === ref.current && onClose()}
            className="m-auto w-[calc(100%-32px)] max-w-[480px] rounded-panel border border-garis bg-permukaan p-0 text-teks backdrop:bg-teks/40"
        >
            {open && (
                <div className="flex flex-col gap-4 p-6 max-md:p-4">
                    <h2 className="text-judul font-bold break-words">{title}</h2>
                    {children}
                </div>
            )}
        </dialog>
    );
}
