import { queryOptions, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { clientGetDashboardResources } from '@/api/generated';
import { retryUnlessClientError } from '@/api/queryRetry';

import {
    clientGetServerResourcesOptions,
    clientListClientServersOptions,
} from '@/api/generated/@tanstack/react-query.gen';
import type {
    ClientAllocationResource,
    ClientStatsAttributes,
    ClientGetServerResourcesData,
    ClientGetServerResourcesResponse,
    ClientListClientServersData,
    ClientServerResource,
    Options,
} from '@/api/generated';

type ClientServerListQuery = NonNullable<ClientListClientServersData['query']>;
type ClientServerListType = ClientServerListQuery['type'];
export type AccountServer = ClientServerResource;
export type ServerPowerState = ClientStatsAttributes['current_state'];
export type { ClientAllocationResource, ClientStatsAttributes };

type ServerListParams = {
    page?: number;
    query?: string;
    type?: ClientServerListType;
};

const clientServersInput = ({ page, query, type }: ServerListParams = {}): Options<ClientListClientServersData> => {
    const queryParameters: ClientServerListQuery = { page, type };

    if (query) {
        queryParameters['filter[*]'] = query;
    }

    return { query: queryParameters };
};

const rateLimitDelay = (error: Error | null, receivedAt: number) => {
    if (!isAxiosError(error) || error.response?.status !== 429) {
        return;
    }

    const value = error.response.headers['retry-after'];
    const until = Number.isFinite(Number(value)) ? receivedAt + Number(value) * 1000 : Date.parse(value);

    return Math.max(1000, (Number.isFinite(until) ? until : receivedAt + 30000) - Date.now());
};

const retryList = retryUnlessClientError();

export const accountServersQueryOptions = ({ page = 1, type }: ServerListParams = {}) => ({
    ...clientListClientServersOptions(clientServersInput({ page, type })),
    retry: (count: number, error: Error) =>
        retryList(count, error) || (count === 0 && rateLimitDelay(error, Date.now()) !== undefined),
    retryDelay: (_count: number, error: Error) => rateLimitDelay(error, Date.now()) ?? 1000,
});

export const useAccountServers = (params: ServerListParams = {}) => useQuery(accountServersQueryOptions(params));

const accountServerSearchQueryOptions = ({ query = '', type }: ServerListParams = {}) =>
    clientListClientServersOptions(clientServersInput({ query, type }));

export const useAccountServerSearch = (params: ServerListParams = {}, enabled = true) =>
    useQuery({ ...accountServerSearchQueryOptions(params), enabled });

const serverResourcesInput = (uuid: string): Options<ClientGetServerResourcesData> => ({
    path: { server_uuid: uuid },
});

export const serverResourceUsageQueryOptions = (
    uuid: string
): ReturnType<typeof clientGetServerResourcesOptions> & { retry: false } => ({
    ...clientGetServerResourcesOptions(serverResourcesInput(uuid)),
    retry: false,
});

/** Wings refreshes usage at most every 20 seconds. */
export const serverResourceUsageRefetchInterval = (query: {
    state: { data?: ClientGetServerResourcesResponse };
}): number | false => (query.state.data?.attributes.is_suspended ? false : 30000);

export const useServerResourceUsage = (uuid: string, enabled = true) =>
    useQuery({
        ...serverResourceUsageQueryOptions(uuid),
        enabled: enabled && uuid.length > 0,
        refetchInterval: serverResourceUsageRefetchInterval,
    });

export const dashboardResourcesKey = ['dashboard-resources'] as const;

export const dashboardResourcesQueryOptions = (servers: string[]) =>
    queryOptions({
        queryKey: [...dashboardResourcesKey, servers],
        enabled: servers.length > 0,
        queryFn: async ({ signal, client }) => {
            const { data } = await clientGetDashboardResources({ body: { servers }, signal });

            // Opening a server can reuse its dashboard reading until the websocket takes over.
            for (const [uuid, reading] of Object.entries(data.data)) {
                client.setQueryData(serverResourceUsageQueryOptions(uuid).queryKey, reading);
            }

            return data.data;
        },
        retry: false,
        retryOnMount: false,
        refetchOnMount: ({ state }) => rateLimitDelay(state.error, state.errorUpdatedAt) === undefined,
        refetchInterval: ({ state }) => rateLimitDelay(state.error, state.errorUpdatedAt) ?? 30000,
    });
