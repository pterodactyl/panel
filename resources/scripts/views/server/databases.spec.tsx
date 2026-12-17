// @vitest-environment jsdom

import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { AxiosAdapter } from 'axios';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import http from '@/api/http';
import { notifyHttpError } from '@/plugins/notifications';
import { serverDatabasesQueryOptions, type ServerDatabase } from '@/api/server/databases/queries';
import { createExtensionTestHost, createTestServer, type ExtensionTestHost } from '@/sdk/testing';
import { View } from '../View';

vi.mock('@/plugins/notifications', () => ({ notifyHttpError: vi.fn() }));

const database = (id: string, name: string, password = 'secret'): ServerDatabase => ({
    object: 'server_database',
    attributes: {
        id,
        name: `s1_${name}`,
        username: `u1_${name}`,
        connections_from: '%',
        max_connections: 0,
        host: { address: '10.0.0.5', port: 3306 },
        relationships: { password: { object: 'database_password', attributes: { password } } },
    },
});
const originalAdapter = http.defaults.adapter;
let requests: { method: string; path: string; body: unknown }[];
let host: ExtensionTestHost | undefined;
let portal: HTMLElement;

beforeEach(() => {
    requests = [];
    portal = document.body.appendChild(Object.assign(document.createElement('div'), { id: 'modal-portal' }));
    http.defaults.adapter = (async (config) => {
        const url = new URL(config.url!, 'https://panel.test');
        const body = config.data
            ? (JSON.parse(String(config.data)) as { database?: string; remote?: string })
            : undefined;

        requests.push({ method: config.method!, path: url.pathname, body });
        const data = body?.database
            ? database('new', body.database)
            : database('survival', 'survival', config.method === 'patch' ? 'secret' : 'rotated');

        if (body?.remote) {
            data.attributes.connections_from = body.remote;
        }

        return { config, headers: {}, status: 200, statusText: 'OK', data: config.method === 'delete' ? '' : data };
    }) satisfies AxiosAdapter;
});

afterEach(() => {
    cleanup();
    host?.dispose();
    host = undefined;
    portal.remove();
    http.defaults.adapter = originalAdapter;
});

async function renderDatabases(databases: ServerDatabase[], options: { limit?: number; permissions?: string[] } = {}) {
    const server = createTestServer(options.permissions ? { owner: false, permissions: options.permissions } : {});

    server.attributes.feature_limits.databases = options.limit ?? 2;
    host = createExtensionTestHost({ server });
    host.queryClient.setQueryData(serverDatabasesQueryOptions(server.attributes.uuid).queryKey, {
        object: 'list',
        data: databases,
    });
    render(<View name='page.server.databases' />, { wrapper: host.Wrapper });
    await screen.findByText(databases.length ? databases[0].attributes.name : 'No databases');
}

it('lists the databases with their usage and creates another', async () => {
    await renderDatabases([database('survival', 'survival')]);

    expect(screen.getByText('1 of 2 databases have been allocated to this server.')).toBeVisible();
    fireEvent.click(screen.getByRole('button', { name: 'New database' }));
    const dialog = await screen.findByRole('dialog');

    fireEvent.change(within(dialog).getByLabelText('Database Name'), { target: { value: 'x' } });
    expect(await within(dialog).findByText('Database name must be at least 3 characters.')).toBeVisible();
    fireEvent.change(within(dialog).getByLabelText('Database Name'), { target: { value: 'stats' } });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Create Database' }));

    await waitFor(() =>
        expect(requests).toContainEqual(
            expect.objectContaining({ method: 'post', body: { database: 'stats', remote: '%' } })
        )
    );
    expect(await screen.findByText('s1_stats')).toBeVisible();
    expect(screen.queryByRole('button', { name: 'New database' })).not.toBeInTheDocument();
});

it('shows the connection details and rotates the password', async () => {
    await renderDatabases([database('survival', 'survival')]);

    fireEvent.click(screen.getByRole('button', { name: 'View s1_survival connection details' }));
    const dialog = await screen.findByRole('dialog');

    expect(
        within(dialog).getByDisplayValue('jdbc:mysql://10.0.0.5:3306/s1_survival?user=u1_survival&password=secret')
    ).toBeVisible();
    fireEvent.click(within(dialog).getByRole('button', { name: 'Rotate Password' }));

    await waitFor(() => expect(within(dialog).getByDisplayValue(/password=rotated$/)).toBeVisible());
    expect(requests.some((request) => request.path.endsWith('/databases/survival/rotate-password'))).toBe(true);
});

it('deletes a database once its name is typed', async () => {
    await renderDatabases([database('survival', 'survival')]);

    fireEvent.click(screen.getByRole('button', { name: 'Delete s1_survival' }));
    const dialog = await screen.findByRole('dialog');

    fireEvent.change(within(dialog).getByLabelText('Confirm Database Name'), { target: { value: 'survival' } });
    fireEvent.click(within(dialog).getByRole('button', { name: 'Delete Database' }));

    await waitFor(() => expect(requests).toContainEqual(expect.objectContaining({ method: 'delete' })));
    expect(await screen.findByText('No databases')).toBeVisible();
});

it('hides what the user may not do', async () => {
    await renderDatabases([database('survival', 'survival')], { permissions: ['database.read'] });

    expect(screen.queryByText(/databases have been allocated/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Delete s1_survival' })).not.toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'View s1_survival connection details' }));

    const dialog = await screen.findByRole('dialog');

    expect(within(dialog).queryByRole('button', { name: 'Edit' })).not.toBeInTheDocument();
    expect(within(dialog).queryByText('Password')).not.toBeInTheDocument();
    expect(within(dialog).queryByRole('button', { name: 'Rotate Password' })).not.toBeInTheDocument();
});

it('explains a database limit of zero', async () => {
    await renderDatabases([], { limit: 0 });

    expect(screen.getByText("Databases can't be created because this server's database limit is 0.")).toBeVisible();
});

async function editConnections() {
    await renderDatabases([database('survival', 'survival')], {
        permissions: ['database.read', 'database.update_remote'],
    });
    fireEvent.click(screen.getByRole('button', { name: 'View s1_survival connection details' }));
    const dialog = within(await screen.findByRole('dialog'));

    expect(dialog.queryByRole('button', { name: 'Rotate Password' })).not.toBeInTheDocument();
    fireEvent.click(dialog.getByRole('button', { name: 'Edit' }));

    return dialog;
}

it('edits the allowed host in place and updates the list', async () => {
    const dialog = await editConnections();
    const field = dialog.getByLabelText('Connections from');

    expect(field).toHaveValue('%');
    fireEvent.change(field, { target: { value: '10.0.0.%' } });
    fireEvent.click(dialog.getByRole('button', { name: 'Save' }));
    expect(await screen.findByText('10.0.0.%')).toBeVisible();
    expect(await dialog.findByRole('button', { name: 'Edit' })).toBeVisible();
    expect(dialog.getByLabelText('Connections from')).toHaveValue('10.0.0.%');
    expect(requests).toEqual([
        { method: 'patch', path: expect.stringMatching(/databases\/survival$/), body: { remote: '10.0.0.%' } },
    ]);
});

it('prevents accidental unrestricted access and discards cancelled edits', async () => {
    const dialog = await editConnections();
    const field = dialog.getByLabelText('Connections from');

    fireEvent.change(field, { target: { value: '' } });
    expect(await dialog.findByText('Enter a host or % to allow connections from anywhere.')).toBeVisible();
    fireEvent.change(field, { target: { value: 'bad host' } });
    expect(await dialog.findByText('A valid host address must be provided.')).toBeVisible();
    fireEvent.click(dialog.getByRole('button', { name: 'Cancel' }));
    fireEvent.click(dialog.getByRole('button', { name: 'Edit' }));
    expect(dialog.getByLabelText('Connections from')).toHaveValue('%');
    expect(requests).toHaveLength(0);
});

it('keeps the draft and the original list value when saving fails', async () => {
    const dialog = await editConnections();

    http.defaults.adapter = async () => {
        throw new Error('Host unavailable');
    };

    fireEvent.change(dialog.getByLabelText('Connections from'), { target: { value: 'app.example.com' } });
    fireEvent.click(dialog.getByRole('button', { name: 'Save' }));
    await waitFor(() => expect(notifyHttpError).toHaveBeenCalled());
    expect(dialog.getByLabelText('Connections from')).toHaveValue('app.example.com');
    expect(screen.getByText('%')).toBeInTheDocument();
});
