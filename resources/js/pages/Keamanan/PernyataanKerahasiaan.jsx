import { Form, Head } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import { Checkbox } from '../../components/Field';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

export default function PernyataanKerahasiaan({ statement, isNewVersion }) {
    return (
        <SimpleLayout>
            <Head title="Pernyataan kerahasiaan" />
            <SimpleCard
                className="md:max-w-[640px]"
                icon={<Ikon name="dokumen" size={24} />}
                title="Pernyataan kerahasiaan"
                description={
                    isNewVersion
                        ? 'Teks pernyataan telah diperbarui. Baca dan setujui versi baru berikut untuk melanjutkan.'
                        : 'Baca dan setujui pernyataan berikut sebelum memakai sistem.'
                }
            >
                <div className="max-h-96 overflow-y-auto rounded-kontrol border border-garis bg-permukaan-redup p-4 text-isi leading-relaxed whitespace-pre-line text-netral">
                    {statement.body}
                </div>

                <Form action="/keamanan/pernyataan-kerahasiaan" method="post" className="flex flex-col gap-4">
                    {({ errors, processing }) => (
                        <>
                            <input type="hidden" name="statement_id" value={statement.id} />
                            <Checkbox name="agreed" value="1" label="Saya telah membaca, memahami, dan menyetujui pernyataan kerahasiaan di atas." />
                            {errors.agreed && <Alert>{errors.agreed}</Alert>}
                            {errors.statement_id && <Alert>{errors.statement_id}</Alert>}
                            <Button type="submit" size="lg" disabled={processing}>
                                Setuju dan lanjutkan
                            </Button>
                        </>
                    )}
                </Form>
            </SimpleCard>
        </SimpleLayout>
    );
}
