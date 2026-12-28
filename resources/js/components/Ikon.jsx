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
    beranda: <path d="M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z" />,
    masuk: <path d="M4 13v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5M4 13l2.5-8h11L20 13M4 13h4.5l1.5 3h4l1.5-3H20" />,
    koper: <path d="M9 6V4h6v2M4 7h16v12a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1zM4 12h16" />,
    laporan: <path d="M5 20V10M12 20V4M19 20v-7" />,
    buku: <path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11" />,
    bagikan: (
        <>
            <circle cx="9" cy="8" r="3.5" />
            <path d="M3 20c0-3.3 2.7-6 6-6 1.5 0 2.9.5 4 1.4M15 19h6M18 16v6" />
        </>
    ),
    jam: (
        <>
            <circle cx="12" cy="12" r="8.5" />
            <path d="M12 7.5V12l3 2" />
        </>
    ),
    laptop: <path d="M5 5h14v10H5zM3 19h18" />,
    orang: <path d="M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 6.5M18 14.5c1.9.8 3 2.9 3 5.5" />,
    sampah: <path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13" />,
    tautan: <path d="M10 14a4 4 0 0 0 6 .5l3-3a4 4 0 0 0-5.7-5.7L12 7M14 10a4 4 0 0 0-6-.5l-3 3a4 4 0 0 0 5.7 5.7L12 17" />,
    unduh: <path d="M12 4v11M7 11l5 5 5-5M5 20h14" />,
    kamera: (
        <>
            <path d="M4 8h3l2-3h6l2 3h3v11H4z" />
            <circle cx="12" cy="13" r="3.5" />
        </>
    ),
    saring: <path d="M4 6h16M7 12h10M10 18h4" />,
    pulihkan: <path d="M4 12a8 8 0 1 0 2.5-5.8M4 4v5h5" />,
    tindakan: (
        <>
            <circle cx="12" cy="5" r="1" />
            <circle cx="12" cy="12" r="1" />
            <circle cx="12" cy="19" r="1" />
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
