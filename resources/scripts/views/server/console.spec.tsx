/** @vitest-environment jsdom */
import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterAll, afterEach, beforeAll, describe, expect, it, vi, type MockInstance } from 'vitest';
import { SocketEvent } from '@/components/server/events';
import { Websocket } from '@/plugins/Websocket';
import useWebsocketEvent from '@/plugins/useWebsocketEvent';
import { useServerStore, type ServerStatus } from '@/state/server';
import {
    createExtensionTestHost,
    createTestServer,
    type ExtensionTestHost,
    type TestServerOptions,
} from '@/sdk/testing';
import { clearThemeLayers, registerViewLayer } from '../registry';
import { View, ViewFixtureProvider } from '../View';
import type { ServerGraphsModel, ServerStatsModel } from './console';
import { featureViews } from './features';

vi.mock('ghostty-web', () => ({ Ghostty: { load: () => new Promise(() => {}) } }));

let host: ExtensionTestHost | undefined;
let portal: HTMLElement;
let send: MockInstance<Websocket['send']>;
let addListener: MockInstance<Websocket['addListener']>;

beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            disconnect() {}
        }
    );
    portal = document.body.appendChild(Object.assign(document.createElement('div'), { id: 'modal-portal' }));
});

afterAll(() => {
    portal.remove();
    vi.unstubAllGlobals();
});

afterEach(() => {
    cleanup();
    host?.dispose();
    host = undefined;
    vi.restoreAllMocks();
});

/** Stands in for the server area's websocket handler, which records the power state. */
function StatusListener() {
    const setServerStatus = useServerStore((state) => state.status.setServerStatus);

    useWebsocketEvent(SocketEvent.STATUS, (state) => setServerStatus(state as ServerStatus));

    return null;
}

async function renderServer(children: React.ReactNode, options: TestServerOptions = {}) {
    send = vi.spyOn(Websocket.prototype, 'send').mockReturnValue(true);
    addListener = vi.spyOn(Websocket.prototype, 'addListener');
    host = createExtensionTestHost({ server: createTestServer(options) });

    await act(async () => {
        render(
            <>
                <StatusListener />
                {children}
            </>,
            { wrapper: host!.Wrapper }
        );
    });

    return host;
}

const status = (state: string) => act(() => host!.emitWebsocket('status', state));

const stats = (overrides: Partial<{ cpu: number; memory: number; disk: number; uptime: number }> = {}) =>
    act(() =>
        host!.emitWebsocket(
            'stats',
            JSON.stringify({
                cpu_absolute: overrides.cpu ?? 42.5,
                memory_bytes: overrides.memory ?? 512 * 1024 ** 2,
                disk_bytes: overrides.disk ?? 256 * 1024 ** 2,
                uptime: overrides.uptime ?? 3_723_000,
                network: { rx_bytes: 2048, tx_bytes: 1024 },
            })
        )
    );

describe('server.power', () => {
    it('sends the signal of each button the user may press', async () => {
        await renderServer(<View name='server.power' />);
        await status('offline');

        fireEvent.click(screen.getByRole('button', { name: 'Start' }));
        expect(send).toHaveBeenCalledWith('set state', 'start');
        expect(screen.getByRole('button', { name: 'Stop' })).toBeDisabled();

        await status('running');
        expect(screen.getByRole('button', { name: 'Start' })).toBeDisabled();
        fireEvent.click(screen.getByRole('button', { name: 'Restart' }));
        expect(send).toHaveBeenLastCalledWith('set state', 'restart');
    });

    it('asks before killing a stopping server', async () => {
        await renderServer(<View name='server.power' />);
        await status('stopping');

        fireEvent.click(screen.getByRole('button', { name: 'Kill' }));
        const dialog = await screen.findByRole('dialog');

        expect(send).not.toHaveBeenCalledWith('set state', 'kill');
        fireEvent.click(within(dialog).getByRole('button', { name: 'Continue' }));
        expect(send).toHaveBeenCalledWith('set state', 'kill');
    });

    it('shows nothing but its slots without a power permission', async () => {
        await renderServer(<View name='server.power' />, { owner: false, permissions: ['file.read'] });

        expect(screen.queryByRole('button')).not.toBeInTheDocument();
    });
});

describe('server.stats', () => {
    it('reads the usage Wings reports once, however many times it renders', async () => {
        await renderServer(
            <>
                <div data-testid='header'>
                    <View name='server.stats' />
                </div>
                <View name='server.stats' />
            </>
        );

        expect(addListener.mock.calls.filter(([event]) => event === 'stats')).toHaveLength(1);
        expect(send).toHaveBeenCalledWith('send stats');

        await status('running');
        await stats();

        const header = within(screen.getByTestId('header'));

        expect(header.getByText('42.50%')).toBeVisible();
        expect(screen.getAllByText('512 MiB')).toHaveLength(2);
        expect(header.getByText('1h 2m 3s')).toBeVisible();
        expect(header.getByText('/ 100%')).toBeVisible();
    });

    it('flags usage close to the limits', async () => {
        let model: ServerStatsModel | undefined;

        registerViewLayer('test-stats', 'theme', {
            'server.stats': (props: { model: ServerStatsModel }) => {
                model = props.model;

                return null;
            },
        });

        try {
            await renderServer(<View name='server.stats' />);
            await status('running');
            await stats({ cpu: 95, memory: 870 * 1024 ** 2 });

            expect(model?.cpu.alarm).toBe('danger');
            expect(model?.memory.alarm).toBe('warning');
            expect(model?.disk.alarm).toBeNull();
        } finally {
            clearThemeLayers();
        }
    });

    const mutateTextNodes = (root: HTMLElement, mode: 'wrap' | 'replace') => {
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        const textNodes: Text[] = [];
        let current = walker.nextNode();

        while (current) {
            if (current.textContent?.trim() && !current.parentElement?.closest('font')) {
                textNodes.push(current as Text);
            }

            current = walker.nextNode();
        }

        for (const text of textNodes) {
            const outer = document.createElement('font');
            const inner = document.createElement('font');

            text.parentNode?.insertBefore(outer, text);
            outer.appendChild(inner);

            if (mode === 'wrap') {
                inner.appendChild(text);
            } else {
                inner.appendChild(document.createTextNode(`[translated] ${text.textContent}`));
                text.remove();
            }
        }
    };

    const getUptimeTile = (container: HTMLElement) => {
        const tiles = container.querySelectorAll<HTMLElement>('[data-ui="stat"][data-part="root"]');

        return tiles[1]!;
    };

    it.each(['wrap', 'replace'] as const)(
        'survives state and uptime changes when browser translation mutates text nodes (%s)',
        async (mode) => {
            await renderServer(
                <div data-testid='stats-root'>
                    <View name='server.stats' />
                </div>
            );

            const container = screen.getByTestId('stats-root');
            const uptimeTile = getUptimeTile(container);

            // Initial state === null renders Offline; mutate before first websocket status.
            expect(within(uptimeTile).getByText('Offline')).toBeVisible();
            mutateTextNodes(container, mode);

            await status('offline');

            if (mode === 'wrap') {
                expect(within(uptimeTile).getByText('Offline')).toBeVisible();
                expect(screen.getAllByText('Offline')).toHaveLength(5);
            } else {
                // Uptime text stays 'Offline' (unchanged), while the other 4 tiles transition to 'Offline'.
                expect(screen.getAllByText('Offline')).toHaveLength(4);
            }

            mutateTextNodes(container, mode);
            await status('starting');
            expect(within(uptimeTile).getByText('Starting')).toBeVisible();

            mutateTextNodes(container, mode);
            await status('running');
            expect(within(uptimeTile).getByText('Running')).toBeVisible();

            mutateTextNodes(container, mode);
            await stats({ uptime: 500 });
            expect(within(uptimeTile).getByText('0h 0m 0s')).toBeVisible();

            mutateTextNodes(container, mode);
            await stats({ uptime: 3_723_000 });
            expect(within(uptimeTile).getByText('1h 2m 3s')).toBeVisible();

            mutateTextNodes(container, mode);
            await stats({ uptime: 86_399_999 });
            expect(within(uptimeTile).getByText('23h 59m 59s')).toBeVisible();

            mutateTextNodes(container, mode);
            await stats({ uptime: 93_784_000 });
            expect(within(uptimeTile).getByText('1d 2h 3m')).toBeVisible();

            mutateTextNodes(container, mode);
            await status('stopping');
            await stats({ uptime: 0 });
            expect(within(uptimeTile).getByText('Stopping')).toBeVisible();

            mutateTextNodes(container, mode);
            await status('offline');
            await stats({ uptime: 0 });
            expect(screen.queryByText('1d 2h 3m')).not.toBeInTheDocument();
            expect(within(uptimeTile).getByText('Offline')).toBeVisible();
            expect(screen.getAllByText('Offline')).toHaveLength(5);
            expect(screen.queryByText('/ 100%')).not.toBeInTheDocument();
            expect(screen.getByText(mode === 'wrap' ? '/ 1 GiB' : '[translated] / 1 GiB')).toBeVisible();
        }
    );

    it.each(['wrap', 'replace'] as const)(
        'survives finite-to-unlimited limit updates when browser translation mutates text nodes (%s)',
        async (mode) => {
            host = createExtensionTestHost({ server: createTestServer() });
            let rerender!: ReturnType<typeof render>['rerender'];

            await act(async () => {
                ({ rerender } = render(
                    <div data-testid='stats-limits'>
                        <ViewFixtureProvider fixtures={{ 'server.stats': 'running' }}>
                            <View name='server.stats' />
                        </ViewFixtureProvider>
                    </div>,
                    { wrapper: host!.Wrapper }
                ));
            });

            const container = screen.getByTestId('stats-limits');

            expect(screen.getByText('/ 100%')).toBeVisible();
            expect(screen.getByText('/ 2 GiB')).toBeVisible();
            expect(screen.getByText('/ 10 GiB')).toBeVisible();

            mutateTextNodes(container, mode);
            await act(async () => {
                rerender(
                    <div data-testid='stats-limits'>
                        <ViewFixtureProvider fixtures={{ 'server.stats': 'unlimited' }}>
                            <View name='server.stats' />
                        </ViewFixtureProvider>
                    </div>
                );
            });

            expect(screen.queryByText('/ 100%')).not.toBeInTheDocument();
            expect(screen.getAllByText('/ \u221e')).toHaveLength(3);

            mutateTextNodes(container, mode);
            await act(async () => {
                rerender(
                    <div data-testid='stats-limits'>
                        <ViewFixtureProvider fixtures={{ 'server.stats': 'running' }}>
                            <View name='server.stats' />
                        </ViewFixtureProvider>
                    </div>
                );
            });

            expect(screen.queryByText('/ \u221e')).not.toBeInTheDocument();
            expect(screen.getByText('/ 100%')).toBeVisible();
            expect(screen.getByText('/ 2 GiB')).toBeVisible();
            expect(screen.getByText('/ 10 GiB')).toBeVisible();
        }
    );
});

describe('server.graphs', () => {
    it('collects samples while the server runs and clears them when it stops', async () => {
        let model: ServerGraphsModel | undefined;

        registerViewLayer('test-graphs', 'theme', {
            'server.graphs': (props: { model: ServerGraphsModel }) => {
                model = props.model;

                return null;
            },
        });

        try {
            await renderServer(<View name='server.graphs' />);
            await status('running');
            await stats({ cpu: 10 });
            await stats({ cpu: 20 });

            expect(model?.live).toBe(true);
            expect(model?.cpu.points.map((point) => point.value)).toEqual([10, 20]);
            expect(model?.memory.limit).toBe(1024);
            expect(model?.network.points.at(-1)).toMatchObject({ rx: 0, tx: 0 });

            await status('offline');
            expect(model?.live).toBe(false);
            expect(model?.cpu.points).toEqual([]);
        } finally {
            clearThemeLayers();
        }
    });
});

describe('server.terminal', () => {
    it('sends commands and steps through their history', async () => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
        await renderServer(<View name='server.terminal' />);
        const input = screen.getByRole('textbox', { name: 'Console command input.' });

        fireEvent.change(input, { target: { value: 'say hello' } });
        fireEvent.keyDown(input, { key: 'Enter' });
        expect(send).toHaveBeenCalledWith('send command', 'say hello');
        expect(input).toHaveValue('');

        fireEvent.change(input, { target: { value: 'list' } });
        fireEvent.keyDown(input, { key: 'Enter' });
        fireEvent.keyDown(input, { key: 'ArrowUp' });
        expect(input).toHaveValue('list');
        fireEvent.keyDown(input, { key: 'ArrowUp' });
        expect(input).toHaveValue('say hello');
        fireEvent.keyDown(input, { key: 'ArrowDown' });
        fireEvent.keyDown(input, { key: 'ArrowDown' });
        expect(input).toHaveValue('');
    });

    it('has no command line without the console permission', async () => {
        await renderServer(<View name='server.terminal' />, { owner: false, permissions: ['control.start'] });

        expect(screen.queryByRole('textbox')).not.toBeInTheDocument();
    });
});

describe('feature prompts', () => {
    it('names the prompts the egg enables', () => {
        expect(featureViews(['EULA', 'pid_limit', 'unknown'])).toEqual([
            'server.feature.eula',
            'server.feature.pidLimit',
        ]);
    });

    it('opens the EULA prompt on the console when the output asks for it', async () => {
        await renderServer(<View name='page.server.console' active />, { eggFeatures: ['EULA'] });
        await status('offline');

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
        act(() => host!.emitWebsocket('console output', 'You need to agree to the EULA in order to run the server.'));

        expect(await screen.findByRole('dialog')).toHaveTextContent('Minecraft® EULA');
    });
});

describe('page.server.console', () => {
    it('keeps the title while hidden, and composes the blocks', async () => {
        await renderServer(<View name='page.server.console' active={false} />);

        await waitFor(() => expect(screen.getByRole('heading', { name: 'Test server' })).toBeInTheDocument());
        expect(screen.getByRole('button', { name: 'Start' })).toBeInTheDocument();
        expect(screen.getByText('CPU Load', { selector: 'h3' })).toBeInTheDocument();
    });

    it('warns above the console while the server installs', async () => {
        await renderServer(<View name='page.server.console' active />, { status: 'installing' });

        expect(await screen.findByText(/running its installation process/)).toBeVisible();
    });
});
