import { initialsOf } from './BilahAtas';

/**
 * Inisial orang; selalu hiasan karena namanya tertulis di sampingnya.
 */
export default function Avatar({ name }) {
    return (
        <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-aksen-tint text-ket font-bold text-aksen-tua">
            {initialsOf(name)}
        </span>
    );
}

/**
 * Orang dengan inisial, nama, dan keterangan di bawahnya, misalnya surel.
 */
export function Person({ name, detail, children }) {
    return (
        <span className="flex min-w-0 items-center gap-3">
            <Avatar name={name} />
            <span className="flex min-w-0 flex-col">
                <span className="text-isi font-semibold break-words">{name}</span>
                {detail && <span className="text-ket [overflow-wrap:anywhere] text-teks-3">{detail}</span>}
                {children}
            </span>
        </span>
    );
}
