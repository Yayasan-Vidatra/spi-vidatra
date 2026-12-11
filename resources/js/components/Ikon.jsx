/**
 * Ikon garis dari mockup (viewBox 24, stroke 2). Selalu dekoratif: teks atau aria-label ada di elemen induknya.
 */
const paths = {
    folder: <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />,
    lonceng: (
        <>
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8" />
            <path d="M10 20a2 2 0 0 0 4 0" />
        </>
    ),
    menu: <path d="M4 7h16M4 12h16M4 17h16" />,
    tutup: <path d="M6 6l12 12M18 6 6 18" />,
    cari: (
        <>
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
        </>
    ),
    chevron: <path d="m6 9 6 6 6-6" />,
    tambah: <path d="M12 5v14M5 12h14" />,
    unggah: (
        <>
            <path d="M12 16V4M7 9l5-5 5 5" />
            <path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3" />
        </>
    ),
    gembok: (
        <>
            <rect x="5" y="11" width="14" height="10" rx="2" />
            <path d="M8 11V7a4 4 0 0 1 8 0v4" />
        </>
    ),
    dokumen: (
        <>
            <rect x="4" y="3" width="16" height="18" rx="2" />
            <path d="M8 8h8M8 12h8M8 16h5" />
        </>
    ),
    perisai: (
        <>
            <path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z" />
            <path d="m9 12 2 2 4-4" />
        </>
    ),
    centang: <path d="M20 6 9 17l-5-5" />,
    mata: (
        <>
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
            <circle cx="12" cy="12" r="3" />
        </>
    ),
    peringatan: (
        <>
            <path d="M12 3 2 20h20z" />
            <path d="M12 10v4M12 17h.01" />
        </>
    ),
};

export default function Ikon({ name, size = 16, className = '' }) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            className={`shrink-0 ${className}`}
        >
            {paths[name]}
        </svg>
    );
}
