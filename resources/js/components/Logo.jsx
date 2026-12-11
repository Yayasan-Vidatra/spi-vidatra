/**
 * Logo yayasan (public/images/logo-vidatra.png): 36px di bilah atas, 72px di halaman masuk.
 */
export default function Logo({ besar = false }) {
    const size = besar ? 72 : 36;

    return <img src="/images/logo-vidatra.png" alt="Logo Yayasan Vidatra" width={size} height={size} className={`shrink-0 object-contain ${besar ? 'size-18' : 'size-9'}`} />;
}
