import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Baca from '../../../resources/js/pages/Dibagikan/Baca';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, href, ...props }) => (
        <a href={href} {...props}>
            {children}
        </a>
    ),
    router: { reload: vi.fn() },
}));

vi.mock('../../../resources/js/layouts/AppLayout', () => ({ default: ({ children }) => <div>{children}</div> }));

/**
 * IntersectionObserver tiruan: jsdom tidak punya tata letak, jadi tes yang memutuskan halaman mana yang mendekati layar.
 */
const observers = [];

class FakeIntersectionObserver {
    constructor(callback, options) {
        this.callback = callback;
        this.options = options;
        this.elements = [];
        observers.push(this);
    }

    observe(element) {
        this.elements.push(element);
    }

    disconnect() {
        this.elements = [];
    }
}

function bringNearViewport(pageNumber) {
    const figure = screen.getByText(`Halaman ${pageNumber} dari 4`).closest('figure');

    act(() => {
        observers.filter((observer) => observer.elements.includes(figure)).forEach((observer) => observer.callback([{ isIntersecting: true, target: figure }]));
    });
}

const pageUrls = [1, 2, 3, 4].map((page) => `/dibagikan/berkas/7/baca/halaman/${page}?signature=abc`);

function renderViewer() {
    return render(
        <Baca
            file={{ name: 'Laporan.pdf', classification: 'internal', classification_label: 'Internal', version_number: 1 }}
            pageUrls={pageUrls}
            unavailable={null}
            back={{ href: '/dibagikan', label: 'Kembali ke Dibagikan kepada Saya' }}
            downloadUrl={null}
        />,
    );
}

describe('Penampil baca saja H-10', () => {
    beforeEach(() => {
        observers.length = 0;
        vi.stubGlobal('IntersectionObserver', FakeIntersectionObserver);
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
    });

    it('hanya memberi src pada halaman yang mendekati layar', () => {
        renderViewer();

        expect(screen.queryAllByRole('img')).toHaveLength(0);
        expect(observers.every((observer) => observer.options.rootMargin === '600px 0px')).toBe(true);

        bringNearViewport(1);
        bringNearViewport(2);

        expect(screen.getAllByRole('img').map((image) => image.getAttribute('src'))).toEqual([pageUrls[0], pageUrls[1]]);
    });

    it('placeholder memesan tinggi halaman sampai gambar termuat, lalu memakai rasio halaman pertama', () => {
        const { container } = renderViewer();
        const boxes = () => [...container.querySelectorAll('figure > div')];

        expect(boxes().map((box) => box.style.aspectRatio)).toEqual(['1 / 1.414', '1 / 1.414', '1 / 1.414', '1 / 1.414']);

        bringNearViewport(1);
        const firstPage = screen.getByAltText('Halaman 1 dari 4');
        Object.defineProperty(firstPage, 'naturalWidth', { value: 800 });
        Object.defineProperty(firstPage, 'naturalHeight', { value: 1000 });
        fireEvent.load(firstPage);

        expect(boxes()[0].style.aspectRatio).toBe('');
        expect(screen.queryByText('Halaman 1', { exact: true })).toBeNull();
        expect(
            boxes()
                .slice(1)
                .map((box) => box.style.aspectRatio),
        ).toEqual(['800 / 1000', '800 / 1000', '800 / 1000']);
    });
});
