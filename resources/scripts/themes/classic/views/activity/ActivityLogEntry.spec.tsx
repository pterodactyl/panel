import { describe, expect, it } from 'vitest';
import { wrapProperties } from './ActivityLogEntry';

describe('wrapProperties', () => {
    it('keeps top-level count numeric so pluralized translations resolve', () => {
        expect(wrapProperties({ count: 1, files: ['/plugins/old.jar'] })).toEqual({
            count: 1,
            files: ['<strong>/plugins/old.jar</strong>'],
        });
    });

    it('keeps nested *_count values numeric', () => {
        expect(wrapProperties({ files: { count: 2, names: ['a.jar', 'b.jar'] } })).toEqual({
            files: {
                count: 2,
                names: ['<strong>a.jar</strong>', '<strong>b.jar</strong>'],
            },
        });
    });
});
