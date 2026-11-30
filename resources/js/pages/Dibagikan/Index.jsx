import { Head, Link } from '@inertiajs/react';
import ClassificationBadge from '../../components/ClassificationBadge';
import AppLayout from '../../layouts/AppLayout';

/**
 * H-10 Dibagikan kepada Saya (US-19): folder dan berkas yang sedang dibagikan, sampai tanggal kedaluwarsanya.
 */
export default function Index({ shares }) {
    return (
        <AppLayout>
            <Head title="Dibagikan kepada Saya" />
            <h1 className="text-2xl font-semibold">Dibagikan kepada Saya</h1>
            <p className="mt-1 text-sm text-gray-600">Akses berakhir otomatis setelah tanggal kedaluwarsa.</p>

            {shares.length === 0 ? (
                <p className="mt-6 text-sm text-gray-500">Belum ada folder atau berkas yang dibagikan kepada Anda.</p>
            ) : (
                <ul className="mt-6 divide-y rounded-lg border bg-white">
                    {shares.map((share) => (
                        <li key={share.id} className="p-4 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                {share.url ? (
                                    <Link href={share.url} className="font-medium underline">
                                        {share.name}
                                    </Link>
                                ) : (
                                    <span className="font-medium">{share.name}</span>
                                )}
                                <span className="text-xs text-gray-500">{share.type === 'folder' ? 'Folder' : 'Berkas'}</span>
                                <ClassificationBadge value={share.classification} label={share.classification_label} />
                            </div>
                            <p className="mt-1 text-gray-600">
                                {share.assignment_code && `${share.assignment_code} · `}
                                Hak {share.permission_label} · sampai {share.expires_on} · dibagikan {share.shared_by}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </AppLayout>
    );
}
