import { Form, Head } from '@inertiajs/react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field, { Input } from '../../components/Field';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

export default function AktivasiDuaFaktor({ qrCode, secret }) {
    return (
        <SimpleLayout>
            <Head title="Aktivasi 2FA" />
            <SimpleCard
                icon={<Ikon name="gembok" size={24} />}
                title="Aktifkan autentikasi dua faktor"
                description="Peran Anda wajib memakai 2FA aplikasi sebelum dapat membuka halaman lain."
            >
                <ol className="flex list-decimal flex-col gap-5 pl-5 text-isi leading-normal text-teks-2">
                    <li className="flex flex-col gap-3">
                        <span>Pindai kode QR ini dengan aplikasi autentikator (Google Authenticator, Microsoft Authenticator, atau sejenisnya).</span>
                        <img src={qrCode} alt="Kode QR 2FA" className="size-48 rounded-kontrol border border-garis bg-permukaan p-2" />
                        <span>
                            Tidak bisa memindai? Masukkan kunci ini secara manual:
                            <code className="mt-1 block rounded-kontrol bg-netral-latar px-2 py-1 font-mono break-all text-teks">{secret}</code>
                        </span>
                    </li>
                    <li className="flex flex-col gap-3">
                        <span>Masukkan kode 6 digit yang muncul di aplikasi.</span>
                        <Form action="/keamanan/dua-faktor/aktivasi" method="post" className="flex flex-col gap-4" resetOnError>
                            {({ errors, processing }) => (
                                <>
                                    <Field label="Kode autentikasi">
                                        <Input kode="besar" name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} placeholder="000000" autoFocus />
                                    </Field>
                                    {errors.code && <Alert>{errors.code}</Alert>}
                                    <Button type="submit" size="lg" disabled={processing}>
                                        Aktifkan 2FA
                                    </Button>
                                </>
                            )}
                        </Form>
                    </li>
                </ol>
            </SimpleCard>
        </SimpleLayout>
    );
}
