import Badge from './Badge';

const tones = { menunggu: 'peringatan', bersih: 'sukses', terinfeksi: 'bahaya' };

export default function ScanStatusBadge({ value, label }) {
    return <Badge tone={tones[value] ?? 'peringatan'}>{label}</Badge>;
}
