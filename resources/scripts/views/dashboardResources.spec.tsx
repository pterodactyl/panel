/** @vitest-environment jsdom */
import { act, cleanup, render, waitFor } from '@testing-library/react';
import { AxiosError, type AxiosAdapter } from 'axios';
import { afterEach, beforeAll, expect, it, vi } from 'vitest';
import { serverResourceUsageQueryOptions } from '@/api/account/servers/queries';
import http from '@/api/http';
import { createExtensionTestHost, createTestServer, type ExtensionTestHost } from '@/sdk/testing';
import { registerClassicTheme } from './classic';
import { View } from './View';
import './dashboard';

const original = http.defaults.adapter;
let host: ExtensionTestHost;
const adapter = vi.fn<AxiosAdapter>();

beforeAll(() => registerClassicTheme());
afterEach(() => {
    cleanup();
    host.dispose();
    http.defaults.adapter = original;
    adapter.mockReset();
    vi.useRealTimers();
});

function dashboard(count: number, limited?: 'list' | 'resources') {
    host = createExtensionTestHost({ path: '/' });
    const data = Array.from({ length: count }, (_, i) =>
        createTestServer({ uuid: crypto.randomUUID(), identifier: String(i), name: `Server ${i}` })
    );
    const pagination = { current_page: 1, total_pages: 1, total: count, count, per_page: 50 };
    let attempts = 0;

    http.defaults.adapter = adapter.mockImplementation(async (config) => {
        const response = { config, status: 200, statusText: 'OK', headers: {} };
        const path = new URL(config.url!, 'https://panel.test').pathname;

        if (limited && path === (limited === 'list' ? '/api/client' : '/api/client/resources') && attempts++ === 0) {
            throw new AxiosError('Too many requests', undefined, config, undefined, {
                ...response,
                status: 429,
                headers: { 'retry-after': limited === 'list' ? new Date(Date.now() + 65000).toUTCString() : '65' },
                data: {},
            });
        }

        if (path === '/api/client') {
            return { ...response, data: { data, meta: { pagination } } };
        }

        if (path !== '/api/client/resources') {
            throw new Error(`Unexpected request ${path}`);
        }

        const stats = {
            current_state: 'running',
            is_suspended: false,
            resources: { cpu_absolute: 1, memory_bytes: 0, disk_bytes: 0 },
        };

        return { ...response, data: { data: { [data[0].attributes.uuid]: { object: 'stats', attributes: stats } } } };
    });
    render(<View name='dashboard.serverList' />, { wrapper: host.Wrapper });

    return data.map((server) => server.attributes.uuid);
}

it('requests one batch for 50 rows and keeps healthy rows usable after a partial response', async () => {
    const servers = dashboard(50);

    await waitFor(
        () => expect(document.querySelector('[aria-label="Server 0"]')).toHaveAttribute('data-status', 'success'),
        { timeout: 5000 }
    );
    expect(document.querySelector('[aria-label="Server 1"]')).toHaveAttribute('data-status', 'danger');
    expect(host.queryClient.getQueryData(serverResourceUsageQueryOptions(servers[0]).queryKey)).toMatchObject({
        attributes: { current_state: 'running' },
    });
    cleanup();
    render(<View name='dashboard.serverList' />, { wrapper: host.Wrapper });
    expect(adapter).toHaveBeenCalledTimes(2);
    expect(JSON.parse(adapter.mock.calls[1][0].data)).toEqual({ servers });
});

it('waits for Retry-After before polling the page again', async () => {
    vi.useFakeTimers();
    dashboard(2, 'resources');
    await act(async () => {
        await vi.advanceTimersByTimeAsync(10000);
    });
    cleanup();
    render(<View name='dashboard.serverList' />, { wrapper: host.Wrapper });
    await act(async () => {
        await vi.advanceTimersByTimeAsync(54000);
    });
    expect(adapter).toHaveBeenCalledTimes(2);
    await act(async () => {
        await vi.advanceTimersByTimeAsync(2000);
    });
    expect(adapter).toHaveBeenCalledTimes(3);
});

it('retries a rate-limited server list once at the HTTP date supplied by the panel', async () => {
    vi.useFakeTimers();
    dashboard(2, 'list');
    await act(async () => {
        await vi.advanceTimersByTimeAsync(63000);
    });
    expect(adapter).toHaveBeenCalledTimes(1);
    await act(async () => {
        await vi.advanceTimersByTimeAsync(3000);
    });
    expect(adapter).toHaveBeenCalledTimes(3);
});
