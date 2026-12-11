import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import Alert from '../../components/Alert';
import Button from '../../components/Button';
import Field, { Input } from '../../components/Field';
import Ikon from '../../components/Ikon';
import SimpleLayout, { SimpleCard } from '../../layouts/SimpleLayout';

export default function VerifikasiDuaFaktor() {
    const [isUsingRecoveryCode, setIsUsingRecoveryCode] = useState(false);

    return (
        <SimpleLayout>
            <Head title="Verifikasi 2FA" />
            <SimpleCard
                icon={<Ikon name="gembok" size={24} />}
                title="Verifikasi dua faktor"
                description={
                    isUsingRecoveryCode
                        ? 'Masukkan salah satu kode cadangan Anda. Kode yang dipakai tidak berlaku lagi.'
                        : 'Masukkan kode 6 digit dari aplikasi autentikator Anda.'
                }
            >
                <Form action="/keamanan/dua-faktor/verifikasi" method="post" className="flex flex-col gap-5" resetOnError>
                    {({ errors, processing }) => (
                        <>
                            {isUsingRecoveryCode ? (
                                <Field label="Kode cadangan">
                                    <Input name="recovery_code" autoComplete="off" className="font-mono uppercase" autoFocus />
                                </Field>
                            ) : (
                                <Field label="Kode autentikasi">
                                    <Input kode="besar" name="code" inputMode="numeric" autoComplete="one-time-code" maxLength={6} placeholder="000000" autoFocus />
                                </Field>
                            )}
                            {(errors.code || errors.recovery_code) && <Alert>{errors.code || errors.recovery_code}</Alert>}
                            <Button type="submit" size="lg" disabled={processing}>
                                Verifikasi
                            </Button>
                        </>
                    )}
                </Form>

                <Button variant="ghost" className="self-start" onClick={() => setIsUsingRecoveryCode((value) => !value)}>
                    {isUsingRecoveryCode ? 'Pakai kode dari aplikasi' : 'Pakai kode cadangan'}
                </Button>
            </SimpleCard>
        </SimpleLayout>
    );
}
