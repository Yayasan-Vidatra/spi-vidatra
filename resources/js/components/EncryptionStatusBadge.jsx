import Badge from './Badge';

/**
 * Label berkas sudah berubah, tetapi isi yang tersimpan belum dienkripsi atau didekripsi ulang (US-12).
 */
export default function EncryptionStatusBadge({ value, label }) {
    if (!value) {
        return null;
    }

    return (
        <Badge tone="peringatan" title="Label berkas sudah berubah; isi yang tersimpan sedang disesuaikan di antrean.">
            {label}
        </Badge>
    );
}
