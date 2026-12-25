/**
 * Urutan tetap navigasi utama; yang tampil hanya yang diizinkan untuk peran pengguna (izin dari server). `short` dipakai di
 * navigasi bawah HP, `isSecondary` untuk kelompok kedua di menu samping, dan `count` untuk angka penanda.
 */
const navigation = [
    { label: 'Beranda', icon: 'beranda', href: '/dasbor', isAllowed: () => true },
    { label: 'Permintaan Dokumen', short: 'Permintaan', icon: 'masuk', href: '/permintaan-dokumen', isAllowed: (can) => can.viewDocumentRequests, count: (user) => user.awaiting_review_count },
    { label: 'Penugasan', icon: 'koper', href: '/penugasan', isAllowed: (can) => can.viewAssignments },
    { label: 'Laporan Penugasan', short: 'Laporan', icon: 'laporan', href: '/laporan/penugasan', isAllowed: (can) => can.viewAssignmentReports },
    { label: 'Persetujuan', icon: 'perisai', href: '/persetujuan', isAllowed: (can) => can.viewApprovals },
    { label: 'Regulasi dan Templat', short: 'Regulasi', icon: 'buku', href: '/folder-umum', isAllowed: (can) => can.viewGeneralFolders },
    { label: 'Dibagikan kepada Saya', short: 'Dibagikan', icon: 'bagikan', href: '/dibagikan', isAllowed: (can) => can.viewSharedWithMe },
    { label: 'Log Audit', icon: 'jam', href: '/log-audit', isAllowed: (can) => can.viewAuditLog, isSecondary: true },
    { label: 'Sesi Aktif', icon: 'laptop', href: '/sesi-aktif', isAllowed: (can) => can.viewActiveSessions, isSecondary: true },
    { label: 'Bidang PIC', icon: 'orang', href: '/bidang-pic', isAllowed: (can) => can.manageDivisions, isSecondary: true },
    { label: 'Tempat Sampah', short: 'Sampah', icon: 'sampah', href: '/tempat-sampah', isAllowed: (can) => can.searchFiles, isSecondary: true },
];

export function navigationFor(auth) {
    return auth?.user ? navigation.filter((item) => item.isAllowed(auth.can ?? {})).map((item) => ({ ...item, badge: item.count?.(auth.user) || 0 })) : [];
}

export function isActive(url, href) {
    const path = url.split(/[?#]/)[0];

    return path === href || path.startsWith(`${href}/`);
}

/**
 * Item menu yang sedang dibuka. Laporan sebuah penugasan tetap di bawah Penugasan bagi yang punya menu itu.
 */
export function activeItem(items, url) {
    return items.find((item) => isActive(url, item.href)) ?? (/^\/penugasan\/\d+\/laporan/.test(url) ? items.find((item) => item.href === '/laporan/penugasan') : undefined);
}
