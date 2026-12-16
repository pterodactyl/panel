import axios from 'axios';
import { describe, expect, it } from 'vitest';
import { extractionConflict } from './extraction';

const rejected = (status: number, data: unknown) =>
    new axios.AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, {
        status,
        data,
        statusText: '',
        headers: {},
        config: { headers: new axios.AxiosHeaders() },
    });

const conflict = (meta: unknown, code = 'ArchiveExtractionConflictException') => ({
    errors: [
        { code, status: '409', detail: 'Extracting this archive would overwrite files that already exist.', meta },
    ],
});

describe('extractionConflict', () => {
    it('returns the files an extraction was rejected for', () => {
        const error = rejected(
            409,
            conflict({ conflicts: ['world/level.dat', 'world/region/r.0.0.mca'], total: 152, blocking: false })
        );

        expect(extractionConflict(error)).toEqual({
            paths: ['world/level.dat', 'world/region/r.0.0.mca'],
            total: 152,
            blocking: false,
        });
    });

    it('returns whether overwriting resolves it', () => {
        const error = rejected(409, conflict({ conflicts: ['data'], total: 1, blocking: true }));

        expect(extractionConflict(error)?.blocking).toBe(true);
    });

    it('does not take another conflict for files that would be replaced', () => {
        // A 409 is also what a server that is installing, suspended or transferring answers with.
        expect(extractionConflict(rejected(409, conflict(undefined, 'ServerStateConflictException')))).toBeNull();
    });

    it('is not about anything that is not a conflict', () => {
        expect(extractionConflict(rejected(502, conflict({ conflicts: [], total: 0 })))).toBeNull();
        expect(extractionConflict(rejected(409, 'Conflict'))).toBeNull();
        expect(extractionConflict(rejected(409, { errors: [] }))).toBeNull();
        expect(extractionConflict(rejected(409, { errors: 'nope' }))).toBeNull();
        expect(extractionConflict(new Error('Network Error'))).toBeNull();
        expect(extractionConflict(null)).toBeNull();
    });

    it('copes with details that are missing or malformed', () => {
        expect(extractionConflict(rejected(409, conflict(undefined)))).toEqual({
            paths: [],
            total: 0,
            blocking: false,
        });
        expect(extractionConflict(rejected(409, conflict({ conflicts: ['a', 7, null], total: 'many' })))).toEqual({
            paths: ['a'],
            total: 1,
            blocking: false,
        });
        expect(extractionConflict(rejected(409, conflict({ conflicts: 'a', blocking: 'yes' })))).toEqual({
            paths: [],
            total: 0,
            blocking: false,
        });
    });
});
