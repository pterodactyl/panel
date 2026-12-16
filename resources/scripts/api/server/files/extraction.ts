import axios from 'axios';
import { isNumber, isObject, isString } from '@/lib/objects';

/** What stopped an archive from being extracted. Nothing was extracted. */
export interface ExtractionConflict {
    /** Paths relative to the destination. There can be more conflicts than paths. */
    paths: string[];
    /** How many entries of the archive conflict. */
    total: number;
    /** The archive needs a file where there is a directory, or the reverse, which overwriting does not resolve. */
    blocking: boolean;
}

/** The code of the error the Panel answers with when an extraction would have replaced files. */
const EXTRACTION_CONFLICT_CODE = 'ArchiveExtractionConflictException';

/**
 * The files an extraction was rejected for, if that is why it failed. A 409 is also the answer for a server in a
 * state that cannot be changed, so this goes by the code of the error.
 */
export function extractionConflict(cause: unknown): ExtractionConflict | null {
    if (!axios.isAxiosError(cause) || cause.response?.status !== 409) {
        return null;
    }

    const data: unknown = cause.response.data;

    if (!isObject(data) || !('errors' in data) || !Array.isArray(data.errors)) {
        return null;
    }

    const error: unknown = data.errors[0];

    if (!isObject(error) || !('code' in error) || error.code !== EXTRACTION_CONFLICT_CODE) {
        return null;
    }

    const meta: unknown = 'meta' in error ? error.meta : null;
    const details = isObject(meta) ? meta : {};
    const paths = 'conflicts' in details && Array.isArray(details.conflicts) ? details.conflicts.filter(isString) : [];

    return {
        paths,
        total: 'total' in details && isNumber(details.total) ? details.total : paths.length,
        blocking: 'blocking' in details && details.blocking === true,
    };
}
