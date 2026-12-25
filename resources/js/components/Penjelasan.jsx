/**
 * Aturan yang perlu bisa dibaca tetapi tidak setiap kali, terlipat di bawah judul halaman.
 */
export default function Penjelasan({ title, children }) {
    return (
        <details className="-mt-2 max-w-[760px] text-isi leading-normal text-teks-2">
            <summary className="tautan w-fit cursor-pointer py-1 font-semibold">{title}</summary>
            <div className="flex flex-col gap-2 pt-2 pb-1">{children}</div>
        </details>
    );
}
