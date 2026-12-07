/**
 * @jest-environment jsdom
 */
import React from 'react';
import { act, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import UnarchiveDialog, { resolveDestination } from '@/components/server/files/UnarchiveDialog';
import decompressFiles from '@/api/server/files/decompressFiles';

jest.mock('@/state/server', () => ({
    ServerContext: {
        useStoreState: (selector: (state: unknown) => unknown) =>
            selector({ server: { data: { uuid: 'server-uuid' } }, files: { directory: '/' } }),
    },
}));

const mockClearAndAddHttpError = jest.fn();
jest.mock('@/plugins/useFlash', () => ({
    useFlashKey: () => ({ clearAndAddHttpError: mockClearAndAddHttpError }),
}));

jest.mock('@/components/FlashMessageRender', () => ({ __esModule: true, default: () => null }));

jest.mock('@/api/server/files/decompressFiles', () => ({
    __esModule: true,
    default: jest.fn(),
    getExtractionConflict: jest.requireActual('@/api/server/files/decompressFiles').getExtractionConflict,
}));

const decompress = decompressFiles as jest.Mock;

// jsdom does not have this, and the dialog is built with something that observes with it.
class NoopObserver {
    observe() {
        return undefined;
    }

    unobserve() {
        return undefined;
    }

    disconnect() {
        return undefined;
    }
}
Object.defineProperty(window, 'IntersectionObserver', { writable: true, configurable: true, value: NoopObserver });
Object.defineProperty(window, 'ResizeObserver', { writable: true, configurable: true, value: NoopObserver });

const conflictError = (meta: Record<string, unknown>) => ({
    response: {
        status: 409,
        data: {
            errors: [
                {
                    code: 'ArchiveExtractionConflictException',
                    status: '409',
                    detail: 'Extracting this archive would overwrite files that already exist.',
                    meta,
                },
            ],
        },
    },
});

const twoConflicts = conflictError({
    conflicts: ['world/level.dat', 'world/region/r.0.0.mca'],
    total: 2,
    blocking: false,
});

const setup = () => {
    const onClose = jest.fn();
    const onExtracted = jest.fn();
    const user = userEvent.setup();
    render(<UnarchiveDialog open onClose={onClose} fileName={'world.tar.gz'} onExtracted={onExtracted} />);

    return { onClose, onExtracted, user };
};

const submit = async (user: ReturnType<typeof userEvent.setup>) =>
    user.click(await screen.findByRole('button', { name: 'Unarchive' }));

describe('resolveDestination', () => {
    it('is the current directory without a destination', () => {
        expect(resolveDestination('/', '')).toBe('/home/container');
        expect(resolveDestination('/world', '  ')).toBe('/home/container/world');
    });

    it('is relative to the current directory, unless it starts with a slash', () => {
        expect(resolveDestination('/world', 'backup')).toBe('/home/container/world/backup');
        expect(resolveDestination('/world', '/backup/old')).toBe('/home/container/backup/old');
        expect(resolveDestination('/a/b', '../c')).toBe('/home/container/a/c');
    });
});

describe('<UnarchiveDialog />', () => {
    beforeEach(() => {
        decompress.mockReset();
        mockClearAndAddHttpError.mockClear();
    });

    it('asks for a destination, defaulting to the current directory', async () => {
        setup();

        const input = await screen.findByLabelText('Destination');
        expect(input).toHaveValue('');
        expect(screen.getByText('/home/container')).toBeInTheDocument();
    });

    it('shows where the files will be extracted to', async () => {
        const { user } = setup();

        await user.type(await screen.findByLabelText('Destination'), 'world-backup');

        expect(screen.getByText('/home/container/world-backup')).toBeInTheDocument();
    });

    it('extracts into the current directory without replacing files by default', async () => {
        decompress.mockResolvedValue(undefined);
        const { user, onClose, onExtracted } = setup();

        await submit(user);

        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
        expect(decompress).toHaveBeenCalledTimes(1);
        expect(decompress).toHaveBeenCalledWith('server-uuid', '/', 'world.tar.gz', {
            destination: '',
            overwrite: false,
        });
        expect(onExtracted).toHaveBeenCalledTimes(1);
    });

    it('extracts into the destination that was chosen', async () => {
        decompress.mockResolvedValue(undefined);
        const { user, onClose } = setup();

        await user.type(await screen.findByLabelText('Destination'), '/world-backup');
        await submit(user);

        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(decompress).toHaveBeenCalledWith('server-uuid', '/', 'world.tar.gz', {
            destination: '/world-backup',
            overwrite: false,
        });
    });

    it('can be submitted with the enter key', async () => {
        decompress.mockResolvedValue(undefined);
        const { user, onClose } = setup();

        await user.type(await screen.findByLabelText('Destination'), 'backup{enter}');

        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(decompress).toHaveBeenCalledWith('server-uuid', '/', 'world.tar.gz', {
            destination: 'backup',
            overwrite: false,
        });
    });

    it('shows the conflicts instead of closing, and does not overwrite on its own', async () => {
        decompress.mockRejectedValue(twoConflicts);
        const { user, onClose, onExtracted } = setup();

        await submit(user);

        expect(await screen.findByText(/already exist in the selected destination/)).toBeInTheDocument();
        const list = screen.getByTestId('unarchive-conflicts');
        expect(
            within(list)
                .getAllByRole('listitem')
                .map((li) => li.textContent)
        ).toStrictEqual(['world/level.dat', 'world/region/r.0.0.mca']);
        expect(screen.getByRole('button', { name: 'Overwrite' })).toBeEnabled();
        expect(decompress).toHaveBeenCalledTimes(1);
        expect(onClose).not.toHaveBeenCalled();
        expect(onExtracted).not.toHaveBeenCalled();
    });

    it('says how many more conflicts there are than are listed', async () => {
        decompress.mockRejectedValue(conflictError({ conflicts: ['a.txt', 'b.txt'], total: 152, blocking: false }));
        const { user } = setup();

        await submit(user);

        expect(await screen.findByText('and 150 more.')).toBeInTheDocument();
    });

    it('cancels without changing anything', async () => {
        decompress.mockRejectedValue(twoConflicts);
        const { user, onClose, onExtracted } = setup();

        await submit(user);
        await user.click(await screen.findByRole('button', { name: 'Cancel' }));

        expect(onClose).toHaveBeenCalledTimes(1);
        expect(onExtracted).not.toHaveBeenCalled();
        // Only the first request was made, and it did not allow overwriting.
        expect(decompress).toHaveBeenCalledTimes(1);
        expect(decompress.mock.calls[0][3].overwrite).toBe(false);
    });

    it('overwrites only once that is confirmed', async () => {
        decompress.mockRejectedValueOnce(twoConflicts).mockResolvedValueOnce(undefined);
        const { user, onClose, onExtracted } = setup();

        await user.type(await screen.findByLabelText('Destination'), 'backup');
        await submit(user);
        await user.click(await screen.findByRole('button', { name: 'Overwrite' }));

        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
        expect(decompress).toHaveBeenCalledTimes(2);
        expect(decompress.mock.calls[1]).toEqual([
            'server-uuid',
            '/',
            'world.tar.gz',
            { destination: 'backup', overwrite: true },
        ]);
        expect(onExtracted).toHaveBeenCalledTimes(1);
    });

    it('does not submit twice while the request is running', async () => {
        let finish: () => void = () => undefined;
        decompress.mockReturnValue(new Promise<void>((resolve) => (finish = resolve)));
        const { user, onClose } = setup();

        await submit(user);

        const button = await screen.findByRole('button', { name: 'Extracting...' });
        expect(button).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Cancel' })).toBeDisabled();
        await user.click(button);
        expect(decompress).toHaveBeenCalledTimes(1);

        await act(async () => finish());
        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
    });

    it('does not submit the overwrite twice while it is running', async () => {
        let finish: () => void = () => undefined;
        decompress
            .mockRejectedValueOnce(twoConflicts)
            .mockReturnValueOnce(new Promise<void>((resolve) => (finish = resolve)));
        const { user } = setup();

        await submit(user);
        await user.click(await screen.findByRole('button', { name: 'Overwrite' }));

        const button = await screen.findByRole('button', { name: 'Extracting...' });
        expect(button).toBeDisabled();
        await user.click(button);
        expect(decompress).toHaveBeenCalledTimes(2);

        await act(async () => finish());
    });

    it('shows other errors and stays on the destination', async () => {
        const error = new Error('The destination is not a valid directory within this server.');
        decompress.mockRejectedValue(error);
        const { user, onClose } = setup();

        await user.type(await screen.findByLabelText('Destination'), '../../outside');
        await submit(user);

        await waitFor(() => expect(mockClearAndAddHttpError).toHaveBeenCalledWith(error));
        expect(onClose).not.toHaveBeenCalled();
        // The form is still there, and can be submitted again.
        expect(screen.getByLabelText('Destination')).toHaveValue('../../outside');
        expect(await screen.findByRole('button', { name: 'Unarchive' })).toBeEnabled();
    });

    it('does not mistake a server that is busy for a conflict with files', async () => {
        const error = {
            response: {
                status: 409,
                data: {
                    errors: [{ code: 'ServerStateConflictException', status: '409', detail: 'Server is installing.' }],
                },
            },
        };
        decompress.mockRejectedValue(error);
        const { user } = setup();

        await submit(user);

        await waitFor(() => expect(mockClearAndAddHttpError).toHaveBeenCalledWith(error));
        expect(screen.queryByText(/already exist in the selected destination/)).not.toBeInTheDocument();
    });

    it('does not offer to overwrite what can not be overwritten', async () => {
        decompress.mockRejectedValue(conflictError({ conflicts: ['data'], total: 1, blocking: true }));
        const { user } = setup();

        await submit(user);

        expect(await screen.findByText(/cannot be extracted here/)).toBeInTheDocument();
        expect(within(screen.getByTestId('unarchive-conflicts')).getByText('data')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Overwrite/ })).not.toBeInTheDocument();
    });

    it('goes back to the destination to choose another one', async () => {
        decompress.mockRejectedValueOnce(twoConflicts).mockResolvedValueOnce(undefined);
        const { user, onClose } = setup();

        await user.type(await screen.findByLabelText('Destination'), 'first');
        await submit(user);
        await user.click(await screen.findByRole('button', { name: 'Change destination' }));

        const input = await screen.findByLabelText('Destination');
        expect(input).toHaveValue('first');
        await user.clear(input);
        await user.type(input, 'second');
        await submit(user);

        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(decompress.mock.calls[1][3]).toStrictEqual({ destination: 'second', overwrite: false });
    });
});
