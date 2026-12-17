import { useEffect, useMemo } from 'react';
import {
    createServerAllocationInput,
    deleteServerAllocationInput,
    setPrimaryAllocationInput,
    updateAllocationNotesInput,
    useCreateServerAllocation,
    useDeleteServerAllocation,
    useServerAllocations,
    useSetPrimaryAllocation,
    useUpdateAllocationNotes,
    type ServerAllocation,
} from '@/api/server/network/queries';
import { useCurrentServer } from '@/api/server/queries';
import { SocketRequest } from '@/components/server/events';
import { usePersistedState } from '@/plugins/usePersistedState';
import { useServerStatus, useServerStore, useSocketConnected, useSocketInstance } from '@/state/server';
import { ip } from '@/lib/formatters';
import { usePermissions } from '@/plugins/usePermissions';
import { implementViews } from '../registry';
import { pageStatus, pageStatusFixtures, type PageStatusModel } from '../pageStatus';

export interface ServerAllocationItem {
    readonly id: number;
    readonly ip: string;
    readonly alias: string | null;
    /** The alias, or the IP in brackets when it is IPv6. */
    readonly address: string;
    readonly port: number;
    readonly notes: string | null;
    /** The allocation the server binds to; it cannot be removed. */
    readonly primary: boolean;
}
export interface ServerAllocationsModel {
    readonly allocations: readonly ServerAllocationItem[];
    /** The list has not loaded yet. */
    readonly loading: boolean;
    /** How many allocations the server may have; at 0 they are managed by an administrator. */
    readonly limit: number;
    readonly permissions: { readonly create: boolean; readonly update: boolean; readonly delete: boolean };
    /** The user may add allocations and the server has a limit to add them under. */
    readonly canManage: boolean;
    /** `canManage`, with room left under the limit. */
    readonly canCreate: boolean;
    /** Pending port changes for this server. Only authorized users can restart it. */
    readonly restartNotice: { readonly serverName: string; readonly restart: (() => void) | null } | null;
    /** Core has already shown a toast for a rejection. */
    readonly actions: {
        /** Assigns another allocation from the node. */
        readonly create: () => Promise<void>;
        readonly setPrimary: (id: number) => Promise<void>;
        readonly setNotes: (id: number, notes: string) => Promise<void>;
        /** Remove without a confirmation; ask the user first. */
        readonly remove: (id: number) => Promise<void>;
    };
}

declare module '../registry' {
    interface ViewModels {
        'page.server.network': PageStatusModel;
        'server.allocations': ServerAllocationsModel;
    }
}

const noAllocations: ServerAllocation[] = [];

const allocationItem = ({ attributes }: ServerAllocation): ServerAllocationItem => ({
    id: attributes.id,
    ip: attributes.ip,
    alias: attributes.ip_alias,
    address: attributes.ip_alias || ip(attributes.ip),
    port: attributes.port,
    notes: attributes.notes,
    primary: attributes.is_default,
});

function useAllocationsQuery() {
    const server = useCurrentServer();

    return { server, query: useServerAllocations(server?.attributes.uuid ?? '') };
}

const useNetworkPageModel = () => pageStatus(useAllocationsQuery().query);

function useServerAllocationsModel(): ServerAllocationsModel {
    const { server, query } = useAllocationsQuery();
    const uuid = server?.attributes.uuid ?? '';
    const serverName = server?.attributes.name ?? '';
    const status = useServerStatus();
    const connected = useSocketConnected();
    const socket = useSocketInstance();
    const [canRestart] = usePermissions(['control.restart']);
    const [changedAt, setChangedAt] = usePersistedState<number | undefined>(`allocation-changed:${uuid}`, undefined);
    // Uptime also catches restarts that happened while the Network page was closed.
    const restarted = useServerStore(
        (state) => changedAt !== undefined && state.stats.startedAt !== null && state.stats.startedAt > changedAt
    );
    const applied = connected && (status === 'offline' || status === 'starting' || restarted);

    useEffect(() => {
        if (changedAt !== undefined && applied) {
            setChangedAt(undefined);
        }
    }, [changedAt, applied, setChangedAt]);

    const limit = server?.attributes.feature_limits.allocations ?? 0;
    const [create, update, remove] = usePermissions(['allocation.create', 'allocation.update', 'allocation.delete']);
    const { mutateAsync: createAllocation } = useCreateServerAllocation();
    const { mutateAsync: setPrimary } = useSetPrimaryAllocation();
    const { mutateAsync: setNotes } = useUpdateAllocationNotes();
    const { mutateAsync: deleteAllocation } = useDeleteServerAllocation();
    const listed = query.data?.data ?? noAllocations;
    const loading = query.data === undefined;

    return useMemo(() => {
        const markChanged = () => setChangedAt(Date.now());
        const allocations = listed.map(allocationItem);
        const canManage = create && limit > 0;

        return {
            allocations,
            loading,
            limit,
            permissions: { create, update, delete: remove },
            canManage,
            canCreate: canManage && limit > allocations.length,
            restartNotice:
                changedAt !== undefined && !applied && connected && status === 'running'
                    ? {
                          serverName,
                          restart: canRestart && socket ? () => socket.send(SocketRequest.SET_STATE, 'restart') : null,
                      }
                    : null,
            actions: {
                create: async () => {
                    await createAllocation(createServerAllocationInput(uuid));
                    markChanged();
                },
                setPrimary: async (id) => {
                    await setPrimary(setPrimaryAllocationInput(uuid, id));
                    markChanged();
                },
                setNotes: async (id, notes) => {
                    await setNotes(updateAllocationNotesInput(uuid, id, notes));
                },
                remove: async (id) => {
                    await deleteAllocation(deleteServerAllocationInput(uuid, id));
                    markChanged();
                },
            },
        };
    }, [
        changedAt,
        setChangedAt,
        applied,
        connected,
        status,
        serverName,
        canRestart,
        socket,
        listed,
        loading,
        limit,
        create,
        update,
        remove,
        createAllocation,
        setPrimary,
        setNotes,
        deleteAllocation,
        uuid,
    ]);
}

const resolved = async () => {};

const allocation = (id: number, port: number, options: Partial<ServerAllocationItem> = {}): ServerAllocationItem => ({
    id,
    ip: '203.0.113.10',
    alias: null,
    address: '203.0.113.10',
    port,
    notes: null,
    primary: false,
    ...options,
});

const allocationsFixture = (options: Partial<ServerAllocationsModel> = {}): ServerAllocationsModel => ({
    allocations: [
        allocation(1, 25565, { primary: true, notes: 'Game port' }),
        allocation(2, 25575, { notes: 'RCON' }),
        allocation(3, 8123, { alias: 'play.example.com', address: 'play.example.com' }),
    ],
    loading: false,
    limit: 5,
    permissions: { create: true, update: true, delete: true },
    canManage: true,
    canCreate: true,
    restartNotice: null,
    actions: { create: resolved, setPrimary: resolved, setNotes: resolved, remove: resolved },
    ...options,
});

implementViews({
    'page.server.network': {
        use: useNetworkPageModel,
        fixtures: pageStatusFixtures,
    },
    'server.allocations': {
        use: useServerAllocationsModel,
        fixtures: {
            allocations: () => allocationsFixture(),
            full: () => allocationsFixture({ limit: 3, canCreate: false }),
            unmanaged: () => allocationsFixture({ limit: 0, canManage: false, canCreate: false }),
            readOnly: () =>
                allocationsFixture({
                    permissions: { create: false, update: false, delete: false },
                    canManage: false,
                    canCreate: false,
                }),
            empty: () => allocationsFixture({ allocations: [] }),
            loading: () => allocationsFixture({ allocations: [], loading: true }),
        },
    },
});
