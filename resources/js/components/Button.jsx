const variants = {
    primary: 'border border-transparent bg-aksen text-white hover:bg-aksen-tua',
    tint: 'border border-transparent bg-aksen-tint text-aksen-tua hover:bg-aksen-aktif',
    secondary: 'border border-garis-kontrol bg-permukaan text-teks hover:bg-netral-latar',
    'aksen-outline': 'border border-aksen bg-permukaan text-aksen-tua hover:bg-aksen-tint',
    peringatan: 'border border-transparent bg-peringatan text-white hover:bg-teks',
    'peringatan-outline': 'border border-peringatan bg-permukaan text-peringatan hover:bg-peringatan-latar',
    sukses: 'border border-transparent bg-sukses text-white hover:bg-teks',
    'danger-outline': 'border border-bahaya-garis bg-permukaan text-bahaya hover:bg-bahaya-latar',
    ghost: 'min-h-kontrol border-0 bg-transparent text-aksen-tua hover:text-aksen-gelap hover:underline',
};

const sizes = {
    sm: 'h-10 px-4 text-isi',
    md: 'h-kontrol px-5 text-isi',
    lg: 'h-12 px-6 text-isi-besar',
};

/**
 * Kelas tombol untuk <button>, <Link>, dan <a>. `full` membuat tombol selebar penuh di bawah 768px.
 */
export function buttonClass({ variant = 'primary', size = 'md', full = false, className = '' } = {}) {
    const box = variant === 'ghost' ? 'p-0 text-isi' : `${sizes[size]} rounded-full`;

    return [
        'inline-flex shrink-0 cursor-pointer items-center justify-center gap-2 font-semibold whitespace-nowrap no-underline disabled:cursor-not-allowed disabled:opacity-50',
        box,
        variants[variant],
        full ? 'max-md:w-full' : '',
        className,
    ]
        .filter(Boolean)
        .join(' ');
}

export default function Button({ variant, size, full, className, type = 'button', ...props }) {
    return <button type={type} className={buttonClass({ variant, size, full, className })} {...props} />;
}
