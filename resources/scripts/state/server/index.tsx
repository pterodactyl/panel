import React, { createContext, use, useMemo, useState } from 'react';
import { useLocation } from '@tanstack/react-router';
import { useStore } from 'zustand';
import type { ServerSet } from '@/state/server/types';
import { createStore } from 'zustand/vanilla';
import { createSocket, type SocketStore } from '@/state/server/socket';
import { createFiles, type ServerFileStore } from '@/state/server/files';
import { createStats, emptyGraphs, emptyStatsSample, type ServerStatsStore } from '@/state/server/stats';
import { hashToPath } from '@/helpers';

export type ServerStatus = 'offline' | 'starting' | 'stopping' | 'running' | null;

interface ServerStatusStore {
    value: ServerStatus;
    setServerStatus: (payload: ServerStatus) => void;
}

const createStatus = (set: ServerSet): ServerStatusStore => ({
    value: null,
    setServerStatus: (payload) =>
        set((state) => ({
            status: {
                ...state.status,
                value: payload,
            },
        })),
});

export interface ServerStore {
    files: ServerFileStore;
    socket: SocketStore;
    status: ServerStatusStore;
    stats: ServerStatsStore;
    clearServerState: () => void;
}

const createServerStore = () =>
    createStore<ServerStore>()((set, get) => ({
        socket: createSocket(set),
        status: createStatus(set),
        stats: createStats(set),
        files: createFiles(set, get),

        clearServerState: () => {
            const sock = get().socket.instance;

            if (sock) {
                sock.removeAllListeners();
                sock.close();
            }

            set((state) => ({
                files: {
                    ...state.files,
                    selectedDirectory: null,
                    selectedFiles: [],
                },
                socket: {
                    ...state.socket,
                    instance: null,
                    connected: false,
                    reconnecting: false,
                },
                status: {
                    ...state.status,
                    value: null,
                },
                stats: {
                    ...state.stats,
                    current: emptyStatsSample,
                    graphs: emptyGraphs,
                    totals: { tx: -1, rx: -1 },
                },
            }));
        },
    }));

type ServerStoreApi = ReturnType<typeof createServerStore>;

const StoreContext = createContext<ServerStoreApi | null>(null);
const EMPTY_SELECTED_FILES: string[] = [];

export const Provider = ({ children }: { children?: React.ReactNode }) => {
    const [store] = useState(createServerStore);

    return <StoreContext.Provider value={store}>{children}</StoreContext.Provider>;
};

const useServerStoreApi = (): ServerStoreApi => {
    const store = use(StoreContext);

    if (!store) {
        throw new Error('ServerContext.Provider is missing from the component tree.');
    }

    return store;
};

export function useServerStore<R>(selector: (state: ServerStore) => R): R {
    return useStore(useServerStoreApi(), selector);
}

const FILE_LIST_PATHNAME = /\/files\/?$/;
const FILE_EDITOR_PATHNAME = /\/files\/[^/]+\/?$/;

/**
 * The path in the location's hash while the location matches `pathname`, else the last one it held
 * while it did. When the router moves between the file list and the editor, the outgoing view still
 * renders with the next route's hash (a file for the list, a directory for the editor) until the new
 * route is ready, and must not load it.
 */
function useHashPathWhile(pathname: RegExp): string {
    const path = useLocation({ select: (location) => hashToPath(location.hash) });
    const active = useLocation({ select: (location) => pathname.test(location.pathname) });
    const [held, setHeld] = useState(path);

    if (active && held !== path) {
        setHeld(path);
    }

    return active ? path : held;
}

/** The directory the file list shows (`/server/$id/files#<directory>`). */
export const useServerDirectory = () => useHashPathWhile(FILE_LIST_PATHNAME);

/** The file, or a new file's directory, the editor shows (`/server/$id/files/$action#<path>`). */
export const useFileEditorPath = () => useHashPathWhile(FILE_EDITOR_PATHNAME);

export const useSelectedFiles = () => {
    const directory = useServerDirectory();

    return useServerStore((state) =>
        state.files.selectedDirectory === directory ? state.files.selectedFiles : EMPTY_SELECTED_FILES
    );
};

export const useServerStatus = () => useServerStore((state) => state.status.value);
export const useServerStats = () => useServerStore((state) => state.stats.current);
export const useServerGraphs = () => useServerStore((state) => state.stats.graphs);
export const useSocketConnected = () => useServerStore((state) => state.socket.connected);
export const useSocketInstance = () => useServerStore((state) => state.socket.instance);
export const useFileUploadActions = () => {
    const removeFileUpload = useServerStore((state) => state.files.removeFileUpload);
    const pushFileUpload = useServerStore((state) => state.files.pushFileUpload);
    const setUploadProgress = useServerStore((state) => state.files.setUploadProgress);

    return useMemo(
        () => ({ removeFileUpload, pushFileUpload, setUploadProgress }),
        [pushFileUpload, removeFileUpload, setUploadProgress]
    );
};
