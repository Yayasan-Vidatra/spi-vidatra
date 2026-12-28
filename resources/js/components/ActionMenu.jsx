import { Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import Ikon from './Ikon';
import useDismiss from './useDismiss';

const itemClass = 'flex min-h-kontrol w-full cursor-pointer items-center gap-3 rounded-kontrol px-3 text-left text-isi font-medium hover:bg-netral-latar max-md:min-h-13 max-md:text-isi-besar';

/**
 * Menu kecil di bawah tombolnya; di bawah 768px menjadi lembar di tepi bawah layar. `actions`: `{ label, name, icon, danger,
 * href, onClick }`, dan `name` melengkapi label untuk pembaca layar. `trigger(props)` menggambar tombolnya; `className` harus memuat posisinya (relative atau fixed).
 */
export default function ActionMenu({ title, actions, trigger, align = 'right', placement = 'bawah', className = 'relative' }) {
    const [isOpen, setIsOpen] = useState(false);
    const close = useCallback(() => setIsOpen(false), []);
    const ref = useDismiss(isOpen, close);
    const items = actions.filter(Boolean);

    useEffect(() => {
        if (isOpen) {
            ref.current?.querySelector('[data-menu] a, [data-menu] button')?.focus();
        }
    }, [isOpen, ref]);

    if (items.length === 0) {
        return null;
    }

    const position = `${align === 'right' ? 'md:right-0' : 'md:left-0'} ${placement === 'atas' ? 'md:bottom-full md:mb-2' : 'md:top-full md:mt-1'}`;

    return (
        <div ref={ref} className={className}>
            {trigger({ 'aria-expanded': isOpen, 'aria-haspopup': 'true', onClick: () => setIsOpen((current) => !current) })}
            {isOpen && (
                <>
                    <div aria-hidden="true" onClick={close} className="fixed inset-0 z-40 bg-teks/45 md:hidden" />
                    <div
                        data-menu
                        role="group"
                        aria-label={title}
                        className={`z-40 flex flex-col bg-permukaan text-teks max-md:fixed max-md:inset-x-0 max-md:bottom-0 max-md:max-h-[80dvh] max-md:overflow-y-auto max-md:rounded-t-panel max-md:px-3 max-md:pt-5 max-md:pb-[max(20px,env(safe-area-inset-bottom))] md:absolute md:min-w-56 md:rounded-kartu md:border md:border-garis md:p-2 md:shadow-[0_12px_32px_rgba(20,33,61,0.16)] ${position}`}
                    >
                        <strong className="px-3 pb-2 text-judul font-bold break-words md:hidden">{title}</strong>
                        {items.map((action) => {
                            const props = {
                                'aria-label': action.name ? `${action.label} ${action.name}` : undefined,
                                className: `${itemClass} ${action.danger ? 'text-bahaya' : ''}`,
                                onClick: () => {
                                    close();
                                    action.onClick?.();
                                },
                            };
                            const body = (
                                <>
                                    {action.icon && <Ikon name={action.icon} size={18} className={action.danger ? '' : 'text-teks-3'} />}
                                    {action.label}
                                </>
                            );

                            return action.href ? (
                                <Link key={action.label} href={action.href} {...props}>
                                    {body}
                                </Link>
                            ) : (
                                <button key={action.label} type="button" {...props}>
                                    {body}
                                </button>
                            );
                        })}
                    </div>
                </>
            )}
        </div>
    );
}

/**
 * Tombol titik tiga di ujung baris. Tidak tampil bila tidak ada tindakan yang boleh dilakukan.
 */
export function RowMenu({ name, actions }) {
    return (
        <ActionMenu
            title={name}
            actions={actions.map((action) => action && { name, ...action })}
            trigger={(props) => (
                <button type="button" aria-label={`Tindakan untuk ${name}`} className="flex size-kontrol cursor-pointer items-center justify-center rounded-full text-teks-3 hover:bg-netral-latar hover:text-teks" {...props}>
                    <Ikon name="tindakan" size={20} />
                </button>
            )}
        />
    );
}
