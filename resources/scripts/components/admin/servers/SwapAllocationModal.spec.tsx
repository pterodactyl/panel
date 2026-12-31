/** @vitest-environment jsdom */

import { cleanup, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type * as ServerQueries from '@/api/admin/servers/queries';
import type { AdminServer } from '@/api/admin/servers/queries';
import SwapAllocationModal from './SwapAllocationModal';

const mocks = vi.hoisted(() => ({ useServers: vi.fn(), swap: vi.fn() }));

vi.mock('@/api/admin/servers/queries', async (importOriginal) => ({
    ...(await importOriginal<typeof ServerQueries>()),
    useAdminServers: mocks.useServers,
    useSwapAdminServerAllocation: () => ({ mutate: mocks.swap, isPending: false }),
}));

const server = (id: number, name: string, port: number) =>
    ({
        object: 'server',
        attributes: {
            id,
            name,
            node: 3,
            relationships: { allocation: { object: 'allocation', attributes: { ip: '127.0.0.1', alias: null, port } } },
        },
    }) as AdminServer;

const servers = [server(7, 'Alpha', 25565), server(8, 'Beta', 25566)] as const;

describe('SwapAllocationModal', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mocks.useServers.mockReturnValue({ data: { data: servers }, isFetching: false });
    });
    afterEach(cleanup);

    it('swaps with another server on the same node', async () => {
        const user = userEvent.setup();

        render(<SwapAllocationModal server={servers[0]} open onClose={vi.fn()} />);
        expect(mocks.useServers.mock.lastCall?.[0].filters).toEqual({ node_id: 3, '*': '' });
        expect(screen.getByRole('button', { name: 'Swap' })).toBeDisabled();

        await user.click(screen.getByRole('combobox'));
        expect(screen.queryByRole('option', { name: /Alpha/ })).not.toBeInTheDocument();
        await user.click(await screen.findByRole('option', { name: 'Beta (127.0.0.1:25566)' }));
        await user.click(screen.getByRole('button', { name: 'Swap' }));

        expect(mocks.swap.mock.lastCall?.[0]).toEqual({
            path: { server_admin_identifier: '7' },
            body: { server_id: 8 },
        });
    });
});
