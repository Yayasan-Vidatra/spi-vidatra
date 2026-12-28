import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import RequestProgress from '../../../resources/js/components/RequestProgress';

afterEach(cleanup);

describe('RequestProgress', () => {
    it('memisahkan berkas tambahan dari dokumen yang diminta', () => {
        const progress = { requested: 2, accepted: 1, overdue: 0, needs_fix: 0, awaiting_review: 2, extra_awaiting_review: 1, not_uploaded: 0, uploaded: 3 };
        render(<RequestProgress progress={progress} />);

        expect(screen.getByText('1 dari 2 diterima')).toBeTruthy();
        expect(screen.getByText('1 menunggu diperiksa')).toBeTruthy();
        expect(screen.getByText('1 berkas tambahan menunggu diperiksa')).toBeTruthy();
    });
});
