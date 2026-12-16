// @vitest-environment jsdom

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, renderHook, waitFor } from '@testing-library/react';
import axios, { type AxiosAdapter, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import type { PropsWithChildren } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import http from '@/api/http';
import {
    chmodFilesInput,
    decompressFileInput,
    renameFilesInput,
    serverFileContentQueryOptions,
    serverFilesQueryKey,
    useChmodFiles,
    useDecompressFile,
    useRenameFiles,
    useUploadFiles,
    type FileUploadOutcome,
    type FileUploadSummary,
} from './queries';

const mocks = vi.hoisted(() => ({ error: vi.fn(), success: vi.fn() }));

vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.error }));
vi.mock('sonner', () => ({ toast: { success: mocks.success, error: vi.fn() } }));

interface Post {
    name: string;
    finish: () => void;
    fail: () => void;
}

const respond = <T,>(config: InternalAxiosRequestConfig, data: T, status = 200): AxiosResponse<T> => ({
    config,
    data,
    headers: {},
    status,
    statusText: 'OK',
});
const originalHttpAdapter = http.defaults.adapter;
let client: QueryClient;
let posts: Post[];
let queued: { id: string; name: string; controller: AbortController }[];
let settled: [string, FileUploadOutcome][];
const wrapper = ({ children }: PropsWithChildren) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
);
const listing = serverFilesQueryKey('server', '/config');
const callbacks = {
    onFileQueued: (id: string, file: File, controller: AbortController) =>
        queued.push({ id, name: file.name, controller }),
    onFileProgress: vi.fn(),
    onFileSettled: (id: string, outcome: FileUploadOutcome) => settled.push([id, outcome]),
};
const file = (name: string) => new File([name], name, { type: 'text/plain' });

function upload(files: File[]) {
    const { result } = renderHook(() => useUploadFiles(), { wrapper });
    let done: Promise<FileUploadSummary> | undefined;

    act(() => {
        done = result.current.mutateAsync({ uuid: 'server', directory: '/config', files, callbacks });
    });

    return done!;
}

beforeEach(() => {
    vi.clearAllMocks();
    posts = [];
    queued = [];
    settled = [];
    client = new QueryClient({ defaultOptions: { queries: { staleTime: 30_000, retry: false } } });
    client.setQueryData(listing, { object: 'list', data: [] });
    http.defaults.adapter = (async (config) =>
        config.url?.endsWith('/files/upload')
            ? respond(config, { object: 'signed_url', attributes: { url: 'https://wings.test/upload/file' } })
            : respond(config, '', 204)) satisfies AxiosAdapter;
    vi.spyOn(axios, 'post').mockImplementation(
        (url, data, config) =>
            new Promise((resolve, reject) => {
                expect(url).toBe('https://wings.test/upload/file');
                expect(config?.params).toEqual({ directory: '/config' });
                config?.signal?.addEventListener?.('abort', () => reject(new axios.CanceledError()));
                posts.push({
                    name: (data as { files: File }).files.name,
                    finish: () => resolve(''),
                    fail: () => reject(new axios.AxiosError('Wings failed', 'ERR_BAD_RESPONSE')),
                });
            })
    );
});

afterEach(() => {
    cleanup();
    client.clear();
    http.defaults.adapter = originalHttpAdapter;
    vi.restoreAllMocks();
});

describe('useUploadFiles', () => {
    it('uploads at most three files at once and tracks same-named files apart', async () => {
        const done = upload([file('a.txt'), file('a.txt'), file('b.txt'), file('c.txt')]);

        await waitFor(() => expect(posts).toHaveLength(3));
        expect(queued.map((upload) => upload.name)).toEqual(['a.txt', 'a.txt', 'b.txt', 'c.txt']);
        expect(new Set(queued.map((upload) => upload.id)).size).toBe(4);

        posts[0].finish();
        await waitFor(() => expect(posts).toHaveLength(4));
        for (const post of posts.slice(1)) {
            post.finish();
        }

        const summary = await done;

        expect(summary.uploaded.map((uploaded) => uploaded.name)).toEqual(['a.txt', 'a.txt', 'b.txt', 'c.txt']);
        expect(settled.map(([, outcome]) => outcome)).toEqual(['uploaded', 'uploaded', 'uploaded', 'uploaded']);
        expect(mocks.success).toHaveBeenCalledWith('Upload complete');
        expect(client.getQueryState(listing)?.isInvalidated).toBe(true);
    });

    it('settles a cancelled and a failed file on their own and still refreshes the listing', async () => {
        const done = upload([file('a.txt'), file('b.txt'), file('c.txt')]);

        await waitFor(() => expect(posts).toHaveLength(3));

        queued[1].controller.abort();
        posts[2].fail();
        posts[0].finish();

        const summary = await done;

        expect(summary.uploaded.map((uploaded) => uploaded.name)).toEqual(['a.txt']);
        expect(summary.cancelled.map((cancelled) => cancelled.name)).toEqual(['b.txt']);
        expect(summary.failed.map((failed) => failed.name)).toEqual(['c.txt']);
        expect(new Map(settled)).toEqual(
            new Map([
                [queued[0].id, 'uploaded'],
                [queued[1].id, 'cancelled'],
                [queued[2].id, 'failed'],
            ])
        );
        expect(mocks.error).toHaveBeenCalledExactlyOnceWith(expect.anything(), 'Unable to upload c.txt');
        expect(mocks.success).not.toHaveBeenCalled();
        expect(client.getQueryState(listing)?.isInvalidated).toBe(true);
    });

    it('never starts a queued file cancelled before its turn', async () => {
        const done = upload([file('a.txt'), file('b.txt'), file('c.txt'), file('d.txt')]);

        await waitFor(() => expect(posts).toHaveLength(3));

        queued[3].controller.abort();
        for (const post of posts) {
            post.finish();
        }

        const summary = await done;

        expect(posts.map((post) => post.name)).toEqual(['a.txt', 'b.txt', 'c.txt']);
        expect(summary.cancelled.map((cancelled) => cancelled.name)).toEqual(['d.txt']);
        expect(mocks.error).not.toHaveBeenCalled();
    });
});

describe('file queries', () => {
    it('refreshes the destination listing after a move', async () => {
        const destination = serverFilesQueryKey('server', '/config/plugins');

        client.setQueryData(destination, { object: 'list', data: [] });
        const { result } = renderHook(() => useRenameFiles(), { wrapper });

        await act(() =>
            result.current.mutateAsync(renameFilesInput('server', '/config', [{ from: 'b.txt', to: 'plugins/b.txt' }]))
        );

        expect(client.getQueryState(destination)?.isInvalidated).toBe(true);
        expect(client.getQueryState(listing)?.isInvalidated).toBe(true);
    });

    it('sends chmod modes to wings as octal strings and patches the cached listing', async () => {
        let sent: unknown;

        http.defaults.adapter = (async (config) => {
            sent = JSON.parse(config.data as string);

            return respond(config, '', 204);
        }) satisfies AxiosAdapter;
        client.setQueryData(listing, {
            object: 'list',
            data: [
                {
                    object: 'file_object',
                    attributes: { name: 'a.txt', is_file: true, mode: '-rw-------', mode_bits: '0600' },
                },
            ],
        });
        const { result } = renderHook(() => useChmodFiles(), { wrapper });

        await act(() =>
            result.current.mutateAsync(chmodFilesInput('server', '/config', [{ file: 'a.txt', mode: '644' }]))
        );

        expect(sent).toEqual({ root: '/config', files: [{ file: 'a.txt', mode: '644' }] });
        expect(client.getQueryData<{ data: { attributes: object }[] }>(listing)?.data[0].attributes).toMatchObject({
            mode: '-rw-r--r--',
            mode_bits: '0644',
        });
    });

    describe('extracting archives', () => {
        let sent: unknown;
        const failWith = (status: number, data: unknown) => {
            http.defaults.adapter = (async (config) => {
                throw new axios.AxiosError(
                    'Request failed',
                    'ERR_BAD_REQUEST',
                    config,
                    undefined,
                    respond(config, data, status)
                );
            }) satisfies AxiosAdapter;
        };

        beforeEach(() => {
            sent = undefined;
            http.defaults.adapter = (async (config) => {
                sent = JSON.parse(String(config.data));

                return respond(config, '', 204);
            }) satisfies AxiosAdapter;
        });

        it('sends only the root and file without options, as it always did', async () => {
            const { result } = renderHook(() => useDecompressFile(), { wrapper });

            await act(() => result.current.mutateAsync(decompressFileInput('server', '/config', 'world.tar.gz')));

            expect(sent).toEqual({ root: '/config', file: 'world.tar.gz' });
            expect(client.getQueryState(listing)?.isInvalidated).toBe(true);
            expect(mocks.success).toHaveBeenCalledWith('Unarchive started');
        });

        it('sends the destination and overwrite option, and refreshes every listing', async () => {
            const elsewhere = serverFilesQueryKey('server', '/backup');
            client.setQueryData(elsewhere, { object: 'list', data: [] });
            const { result } = renderHook(() => useDecompressFile(), { wrapper });

            await act(() =>
                result.current.mutateAsync(
                    decompressFileInput('server', '/config', 'world.tar.gz', {
                        destination: '/backup',
                        overwrite: false,
                    })
                )
            );

            expect(sent).toEqual({ root: '/config', file: 'world.tar.gz', destination: '/backup', overwrite: false });
            expect(client.getQueryState(elsewhere)?.isInvalidated).toBe(true);
            expect(client.getQueryState(listing)?.isInvalidated).toBe(true);
        });

        it('does not report files that would be replaced as a failure', async () => {
            failWith(409, {
                errors: [
                    {
                        code: 'ArchiveExtractionConflictException',
                        status: '409',
                        detail: 'Extracting this archive would overwrite files that already exist.',
                        meta: { conflicts: ['world/level.dat'], total: 1, blocking: false },
                    },
                ],
            });
            const { result } = renderHook(() => useDecompressFile(), { wrapper });

            await act(() =>
                result.current
                    .mutateAsync(decompressFileInput('server', '/config', 'world.tar.gz', { overwrite: false }))
                    .catch(() => undefined)
            );

            expect(mocks.error).not.toHaveBeenCalled();
            expect(mocks.success).not.toHaveBeenCalled();
            expect(client.getQueryState(listing)?.isInvalidated).toBe(false);
        });

        it.each([
            [
                'another conflict',
                409,
                { errors: [{ code: 'ServerStateConflictException', status: '409', detail: 'x' }] },
            ],
            ['a daemon error', 502, { errors: [{ code: 'DaemonConnectionException', status: '502', detail: 'x' }] }],
        ])('still reports %s', async (_name, status, body) => {
            failWith(status, body);
            const { result } = renderHook(() => useDecompressFile(), { wrapper });

            await act(() =>
                result.current
                    .mutateAsync(decompressFileInput('server', '/config', 'world.tar.gz', { overwrite: false }))
                    .catch(() => undefined)
            );

            expect(mocks.error).toHaveBeenCalledWith(expect.anything(), 'Unable to unarchive file');
        });
    });

    it('treats cached file contents as stale', () => {
        expect(serverFileContentQueryOptions('server', '/config/app.yml').staleTime).toBe(0);
    });
});
