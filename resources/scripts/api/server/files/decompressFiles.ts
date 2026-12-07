import http from '@/api/http';

export interface DecompressOptions {
    /**
     * The directory to extract into. This is relative to the directory of the request unless it starts with a
     * slash, in which case it is relative to the root of the server. An empty destination is the directory of
     * the request.
     */
    destination?: string;
    /**
     * Whether files that already exist may be replaced. When this or a destination is sent, the Panel refuses
     * to replace files unless this is true.
     */
    overwrite?: boolean;
}

export interface ExtractionConflict {
    message: string;
    /** Paths relative to the destination. This can be fewer than the total. */
    conflicts: string[];
    total: number;
    /**
     * The archive needs a file where there is a directory, or the reverse. Overwriting does not resolve this.
     */
    blocking: boolean;
}

export default async (uuid: string, directory: string, file: string, options?: DecompressOptions): Promise<void> => {
    await http.post(
        `/api/client/servers/${uuid}/files/decompress`,
        { root: directory, file, ...options },
        {
            timeout: 300000,
            timeoutErrorMessage:
                'It looks like this archive is taking a long time to be unarchived. Once completed the unarchived files will appear.',
        }
    );
};

/**
 * Returns what an extraction ran into if the error is the Panel saying that nothing was extracted because
 * it would have replaced files. A 409 is also used for servers in a state that cannot be changed, so this is
 * told apart by the code of the error.
 */
export const getExtractionConflict = (error: unknown): ExtractionConflict | null => {
    const response = (error as { response?: { status?: number; data?: { errors?: unknown } } } | null)?.response;
    const errors = response?.data?.errors;
    if (response?.status !== 409 || !Array.isArray(errors)) {
        return null;
    }

    const detail = errors[0] as { code?: unknown; detail?: unknown; meta?: Record<string, unknown> } | undefined;
    if (detail?.code !== 'ArchiveExtractionConflictException') {
        return null;
    }

    const meta = detail.meta || {};
    const conflicts = Array.isArray(meta.conflicts)
        ? meta.conflicts.filter((path): path is string => typeof path === 'string')
        : [];

    return {
        message: typeof detail.detail === 'string' ? detail.detail : 'Extracting this archive would overwrite files.',
        conflicts,
        total: typeof meta.total === 'number' ? meta.total : conflicts.length,
        blocking: meta.blocking === true,
    };
};
