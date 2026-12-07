import http from '@/api/http';
import decompressFiles, { getExtractionConflict } from '@/api/server/files/decompressFiles';

jest.mock('@/api/http', () => ({ __esModule: true, default: { post: jest.fn() } }));

const post = http.post as jest.Mock;

const conflictError = (overrides: Record<string, unknown> = {}, status = 409) => ({
    response: {
        status,
        data: {
            errors: [
                {
                    code: 'ArchiveExtractionConflictException',
                    status: String(status),
                    detail: 'Extracting this archive would overwrite files that already exist.',
                    meta: { conflicts: ['world/level.dat', 'world/region/r.0.0.mca'], total: 2, blocking: false },
                    ...overrides,
                },
            ],
        },
    },
});

describe('decompressFiles', () => {
    beforeEach(() => post.mockReset().mockResolvedValue({}));

    it('sends only the root and file when there are no options, as it always did', async () => {
        await decompressFiles('uuid', '/', 'world.tar.gz');

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/api/client/servers/uuid/files/decompress');
        expect(post.mock.calls[0][1]).toStrictEqual({ root: '/', file: 'world.tar.gz' });
    });

    it('sends the destination and the overwrite option', async () => {
        await decompressFiles('uuid', '/store', 'something.zip', { destination: '/world-backup', overwrite: true });

        expect(post.mock.calls[0][1]).toStrictEqual({
            root: '/store',
            file: 'something.zip',
            destination: '/world-backup',
            overwrite: true,
        });
    });
});

describe('getExtractionConflict', () => {
    it('returns the conflicts of an extraction that was rejected', () => {
        expect(getExtractionConflict(conflictError())).toStrictEqual({
            message: 'Extracting this archive would overwrite files that already exist.',
            conflicts: ['world/level.dat', 'world/region/r.0.0.mca'],
            total: 2,
            blocking: false,
        });
    });

    it('returns whether the conflicts can not be resolved by overwriting', () => {
        const error = conflictError({ meta: { conflicts: ['data'], total: 1, blocking: true } });

        expect(getExtractionConflict(error)?.blocking).toBe(true);
    });

    it('does not treat other conflicts as an extraction conflict', () => {
        // A 409 is also what a server that is suspended, installing or transferring responds with.
        expect(
            getExtractionConflict(conflictError({ code: 'ServerStateConflictException', meta: undefined }))
        ).toBeNull();
    });

    it('ignores errors that are not conflicts', () => {
        expect(getExtractionConflict(conflictError({}, 400))).toBeNull();
        expect(getExtractionConflict(new Error('Network Error'))).toBeNull();
        expect(getExtractionConflict(null)).toBeNull();
        expect(getExtractionConflict({ response: { status: 409, data: {} } })).toBeNull();
    });

    it('copes with a response that has no usable details', () => {
        const error = conflictError({ meta: { conflicts: ['a', 7, null], total: 'many' }, detail: undefined });

        expect(getExtractionConflict(error)).toStrictEqual({
            message: 'Extracting this archive would overwrite files.',
            conflicts: ['a'],
            total: 1,
            blocking: false,
        });
    });
});
