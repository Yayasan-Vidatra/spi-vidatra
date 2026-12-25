import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import Alert from './Alert';
import Button, { buttonClass } from './Button';
import Ikon from './Ikon';

/**
 * Saringan daftar: sebaris di layar lebar, dan terlipat di balik satu tombol di bawah 768px supaya hasilnya langsung
 * terlihat. `activeCount` jumlah saringan yang sedang dipakai, dan `resetHref` alamat tanpa saringan.
 */
export default function FilterForm({ action, activeCount, resetHref, children }) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <div className="flex flex-col gap-3">
            <button
                type="button"
                aria-expanded={isOpen}
                aria-controls="saringan"
                onClick={() => setIsOpen((current) => !current)}
                className={buttonClass({ variant: 'secondary', className: 'self-start md:hidden' })}
            >
                <Ikon name="saring" />
                Saring{activeCount > 0 && ` (${activeCount})`}
            </button>
            <Form
                id="saringan"
                action={action}
                method="get"
                onSuccess={() => setIsOpen(false)}
                className={`grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] items-end gap-3 rounded-kartu bg-permukaan-redup p-4 ${isOpen ? '' : 'max-md:hidden'}`}
            >
                {({ errors, processing }) => (
                    <>
                        {children}
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="submit" variant="tint" disabled={processing} className="flex-1">
                                Terapkan
                            </Button>
                            {activeCount > 0 && (
                                <Link href={resetHref} className={buttonClass({ variant: 'ghost', className: 'px-2' })}>
                                    Hapus saringan
                                </Link>
                            )}
                        </div>
                        {Object.values(errors).length > 0 && <Alert className="col-span-full">{Object.values(errors)[0]}</Alert>}
                    </>
                )}
            </Form>
        </div>
    );
}
