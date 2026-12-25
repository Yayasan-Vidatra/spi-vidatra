import { Link } from '@inertiajs/react';
import Button, { buttonClass } from './Button';

/**
 * Satu langkah di formulir panjang: nomor, judul, lalu isiannya.
 */
export function FormSection({ number, title, description, children }) {
    return (
        <section aria-label={title} className="flex flex-col gap-5">
            <div className="flex items-start gap-3">
                <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded-full bg-aksen text-isi font-bold text-white">
                    {number}
                </span>
                <div className="flex min-w-0 flex-col gap-0.5 pt-1">
                    <h2 className="text-judul leading-snug font-bold">{title}</h2>
                    {description && <p className="text-isi leading-normal text-teks-3">{description}</p>}
                </div>
            </div>
            <div className="flex min-w-0 flex-col gap-5 md:pl-11">{children}</div>
        </section>
    );
}

/**
 * Tombol kirim yang selalu terlihat di bawah layar, dengan ringkasan isian di sampingnya.
 */
export function FormFooter({ submitLabel, cancelHref, processing, summary }) {
    return (
        <div className="sticky bottom-0 z-10 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-garis bg-permukaan py-3.5 max-lg:bottom-[calc(var(--spacing-nav-hp)+env(safe-area-inset-bottom))]">
            <div className="flex gap-2 max-md:w-full max-md:*:flex-1">
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>
                <Link href={cancelHref} className={buttonClass({ variant: 'secondary' })}>
                    Batal
                </Link>
            </div>
            {summary && (
                <span role="status" className="text-isi text-teks-2">
                    {summary}
                </span>
            )}
        </div>
    );
}
