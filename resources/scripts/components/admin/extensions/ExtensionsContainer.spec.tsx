// @vitest-environment jsdom

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AxiosError, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import http from '@/api/http';
import { adminExtensionsQueryOptions, type AdminExtension } from '@/api/admin/extensions/queries';
import ExtensionsContainer, { ExtensionMark } from '@/components/admin/extensions/ExtensionsContainer';

const mocks = vi.hoisted(() => ({ notifyError: vi.fn(), toastSuccess: vi.fn() }));

vi.mock('sonner', () => ({ toast: { success: mocks.toastSuccess } }));
vi.mock('@/plugins/notifications', () => ({ notifyHttpError: mocks.notifyError }));

const installed = {
    id: 'votes',
    name: 'Votes',
    version: '2.0.0',
    installed: true,
    enabled: true,
    state: 'enabled',
    error: null,
};
const originalAdapter = http.defaults.adapter;
const upload = vi.fn<(config: InternalAxiosRequestConfig) => Promise<AxiosResponse>>();

const conflict = (config: InternalAxiosRequestConfig) =>
    new AxiosError('Request failed', AxiosError.ERR_BAD_REQUEST, config, undefined, {
        status: 409,
        statusText: 'Conflict',
        headers: {},
        config,
        data: {
            errors: [
                {
                    code: 'ExtensionAlreadyInstalledException',
                    status: '409',
                    detail: 'Extension "votes" v1.0.0 is already installed; replacing it with v2.0.0 must be confirmed.',
                    meta: { identifier: 'votes', installed_version: '1.0.0', version: '2.0.0', enabled: true },
                },
            ],
        },
    });

const setup = () => {
    const queryClient = new QueryClient({
        defaultOptions: { queries: { retry: false, staleTime: Infinity }, mutations: { retry: false } },
    });

    queryClient.setQueryData(adminExtensionsQueryOptions().queryKey, {
        data: [],
        meta: { enabled: true, directory: '/srv/extensions' },
    });
    render(
        <QueryClientProvider client={queryClient}>
            <ExtensionsContainer />
        </QueryClientProvider>
    );

    return userEvent.setup();
};

describe('extension install dialog', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        upload.mockReset();
        http.defaults.adapter = async (config) => {
            if (config.method === 'get') {
                return {
                    data: { data: [installed], meta: { enabled: true } },
                    status: 200,
                    statusText: 'OK',
                    headers: {},
                    config,
                };
            }

            return upload(config);
        };
    });

    afterEach(() => {
        cleanup();
        http.defaults.adapter = originalAdapter;
    });

    it('names the package and asks before replacing an installed extension', async () => {
        const user = setup();

        upload
            .mockImplementationOnce(async (config) => {
                throw conflict(config);
            })
            .mockImplementationOnce(async (config) => ({
                data: { data: installed },
                status: 201,
                statusText: 'Created',
                headers: {},
                config,
            }));

        await user.click(screen.getAllByRole('button', { name: 'Install' })[0]!);
        const dialog = await screen.findByRole('dialog', { name: 'Install extension' });

        await user.upload(within(dialog).getByLabelText('Extension package'), new File(['zip'], 'votes.pteroext'));
        await user.click(within(dialog).getByRole('button', { name: 'Install' }));

        const notice = await within(dialog).findByRole('alert');

        expect(notice).toHaveTextContent('This package is votes v2.0.0, and v1.0.0 of votes is already installed.');
        expect(notice).toHaveTextContent('stays enabled');
        expect(mocks.notifyError).not.toHaveBeenCalled();
        expect((upload.mock.calls[0]![0].data as FormData).get('replace')).toBe('false');

        await user.click(within(dialog).getByRole('button', { name: 'Replace votes' }));

        await waitFor(() => expect(upload).toHaveBeenCalledTimes(2));
        expect((upload.mock.calls[1]![0].data as FormData).get('replace')).toBe('true');
        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
        expect(mocks.toastSuccess).toHaveBeenCalledWith('Extension installed', expect.anything());
    });

    it('asks again when a different package is chosen', async () => {
        const user = setup();

        upload.mockImplementation(async (config) => {
            throw conflict(config);
        });

        await user.click(screen.getAllByRole('button', { name: 'Install' })[0]!);
        const dialog = await screen.findByRole('dialog', { name: 'Install extension' });
        const input = within(dialog).getByLabelText('Extension package');

        await user.upload(input, new File(['zip'], 'votes.pteroext'));
        await user.click(within(dialog).getByRole('button', { name: 'Install' }));
        await within(dialog).findByRole('button', { name: 'Replace votes' });

        await user.upload(input, new File(['zip'], 'other.pteroext'));

        expect(within(dialog).queryByRole('alert')).not.toBeInTheDocument();
        expect(within(dialog).getByRole('button', { name: 'Install' })).toBeEnabled();
    });
});

const extension = (overrides: Partial<AdminExtension>): AdminExtension =>
    ({ id: 'server-tools', name: 'Server Tools', icon: null, icon_url: null, ...overrides }) as AdminExtension;

describe('extension failures', () => {
    afterEach(cleanup);

    it.each([
        ['boot', 'Failed to load'],
        ['event', 'Runtime error'],
    ])('labels a %s failure "%s" and says when it happened', async (phase, label) => {
        const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: Infinity } } });

        queryClient.setQueryData(adminExtensionsQueryOptions().queryKey, {
            data: [
                extension({
                    installed: true,
                    enabled: true,
                    state: 'error',
                    error: 'It broke.',
                    error_phase: phase,
                    errored_at: '2026-10-11T10:00:00+00:00',
                }),
            ],
            meta: { enabled: true, directory: '/srv/extensions' },
        });
        render(
            <QueryClientProvider client={queryClient}>
                <ExtensionsContainer />
            </QueryClientProvider>
        );

        expect(await screen.findByText(label)).toBeInTheDocument();
        expect(screen.getByText(new RegExp(`^In ${phase},`))).toBeInTheDocument();
    });
});

describe('extension mark', () => {
    afterEach(cleanup);

    it('shows the image icon and falls back to the lucide icon, then the initials, when it fails to load', async () => {
        const { container, rerender } = render(
            <ExtensionMark
                extension={extension({ icon: 'puzzle', icon_url: '/api/admin/extensions/server-tools/icon?v=1' })}
            />
        );

        const image = container.querySelector('img');

        expect(image).toHaveAttribute('src', '/api/admin/extensions/server-tools/icon?v=1');
        expect(image).toHaveAttribute('alt', '');

        fireEvent.error(image as HTMLImageElement);
        await waitFor(() => expect(container.querySelector('svg')?.getAttribute('class')).toContain('lucide-puzzle'));
        expect(container.querySelector('img')).toBeNull();

        rerender(<ExtensionMark extension={extension({ icon_url: '/api/admin/extensions/server-tools/icon?v=1' })} />);
        expect(container.querySelector('img')).toBeNull();
        expect(container).toHaveTextContent('ST');

        rerender(<ExtensionMark extension={extension({ icon_url: '/api/admin/extensions/server-tools/icon?v=2' })} />);
        expect(container.querySelector('img')).toHaveAttribute('src', '/api/admin/extensions/server-tools/icon?v=2');
    });

    it('shows a lucide icon by name', async () => {
        const { container } = render(<ExtensionMark extension={extension({ icon: 'life-buoy' })} />);

        await waitFor(() =>
            expect(container.querySelector('svg')?.getAttribute('class')).toContain('lucide-life-buoy')
        );
        expect(container).not.toHaveTextContent('ST');
    });

    it('shows the initials without an icon', () => {
        const { container } = render(<ExtensionMark extension={extension({})} />);

        expect(container.querySelector('img, svg')).toBeNull();
        expect(container).toHaveTextContent('ST');
    });
});

describe('extension settings dialog', () => {
    const field = (input: string, label: string, value: string) => ({
        input,
        label,
        help: null,
        tab: null,
        field: 'text',
        options: [],
        value,
        constraints: { max_length: null, max_items: null, max_kilobytes: null, accept: [] },
        visibility: 'admin',
    });
    const schema = [field('title', 'Title', 'Old title'), field('page', 'Page', 'off')];
    const saved = vi.fn<(config: InternalAxiosRequestConfig) => void>();

    const respond = <T,>(config: InternalAxiosRequestConfig, data: T): AxiosResponse<T> => ({
        data,
        status: 200,
        statusText: 'OK',
        headers: {},
        config,
    });

    beforeEach(() => {
        vi.clearAllMocks();
        http.defaults.adapter = async (config) => {
            if (config.method === 'patch') {
                saved(config);

                return respond(config, { data: { registered: true, schema } });
            }

            if (config.url?.endsWith('/settings')) {
                return respond(config, { data: { registered: true, schema } });
            }

            return respond(config, { data: [installed], meta: { enabled: true } });
        };
    });

    afterEach(() => {
        cleanup();
        http.defaults.adapter = originalAdapter;
    });

    const openSettings = async () => {
        const queryClient = new QueryClient({
            defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
        });

        queryClient.setQueryData(adminExtensionsQueryOptions().queryKey, {
            data: [extension(installed)],
            meta: { enabled: true, directory: '/srv/extensions' },
        });
        render(
            <QueryClientProvider client={queryClient}>
                <ExtensionsContainer />
            </QueryClientProvider>
        );
        const user = userEvent.setup();

        await user.click(await screen.findByRole('button', { name: 'Settings' }));

        return user;
    };

    it('saves only the edited fields', async () => {
        const user = await openSettings();
        const title = await screen.findByDisplayValue('Old title');

        await user.clear(title);
        await user.type(title, 'New title');
        await user.click(screen.getByRole('button', { name: 'Save Settings' }));

        await waitFor(() => expect(saved).toHaveBeenCalledTimes(1));
        expect(JSON.parse(saved.mock.calls[0][0].data as string)).toEqual({ settings: { title: 'New title' } });
    });

    it('closes without a request when nothing was edited', async () => {
        const user = await openSettings();

        await screen.findByDisplayValue('Old title');
        await user.click(screen.getByRole('button', { name: 'Save Settings' }));

        await waitFor(() => expect(screen.queryByDisplayValue('Old title')).not.toBeInTheDocument());
        expect(saved).not.toHaveBeenCalled();
    });
});
