import Badge from './Badge';

const tones = { rahasia: 'bahaya', internal: 'netral', umum: 'sukses' };

export default function ClassificationBadge({ value, label }) {
    return <Badge tone={tones[value] ?? 'netral'}>{label}</Badge>;
}
