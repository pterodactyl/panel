/** @vitest-environment jsdom */

import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { FileExtractConflict, FileExtractResult, FileManagerModel } from '@/sdk/theme';
import { createTestFileManager } from '@/views/server/fileFixtures';
import { ExtractDialog } from './FileDialogs';

afterEach(cleanup);

const extracted: FileExtractResult = { status: 'extracted' };
const conflicted = (conflict: Partial<FileExtractConflict> = {}): FileExtractResult => ({
    status: 'conflict',
    conflict: { paths: ['world/level.dat', 'world/region/r.0.0.mca'], total: 2, blocking: false, ...conflict },
});

const deferred = <T,>() => {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((res) => {
        resolve = res;
    });

    return { promise, resolve };
};

function setup(extract: FileManagerModel['actions']['extract'], directory = '/world') {
    const base = createTestFileManager({ directory });
    const model = createTestFileManager({ directory, actions: { ...base.actions, extract } });
    const onClose = vi.fn();

    render(<ExtractDialog model={model} open file='world.tar.gz' onClose={onClose} />);

    return { onClose, extract };
}

const typeDestination = (value: string) =>
    fireEvent.change(screen.getByLabelText('Destination'), { target: { value } });
const submit = () => fireEvent.click(screen.getByRole('button', { name: 'Unarchive' }));

describe('<ExtractDialog />', () => {
    it('asks for a destination, defaulting to the current directory', () => {
        setup(vi.fn());

        expect(screen.getByRole('dialog', { name: 'Unarchive' })).toBeInTheDocument();
        expect(screen.getByLabelText('Destination')).toHaveValue('');
        expect(screen.getByText(/\/home\/container\/world$/)).toBeInTheDocument();
    });

    it('shows where the files will be extracted to', () => {
        setup(vi.fn());

        typeDestination('backup');
        expect(screen.getByText(/\/home\/container\/world\/backup$/)).toBeInTheDocument();

        typeDestination('/store/something');
        expect(screen.getByText(/\/home\/container\/store\/something$/)).toBeInTheDocument();
    });

    it('extracts without replacing files and closes', async () => {
        const { extract, onClose } = setup(vi.fn().mockResolvedValue(extracted));

        submit();

        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
        expect(extract).toHaveBeenCalledTimes(1);
        expect(extract).toHaveBeenCalledWith('world.tar.gz', { destination: '', overwrite: false });
    });

    it('extracts into the destination that was chosen', async () => {
        const { extract, onClose } = setup(vi.fn().mockResolvedValue(extracted));

        typeDestination('/world-backup');
        submit();

        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(extract).toHaveBeenCalledWith('world.tar.gz', { destination: '/world-backup', overwrite: false });
    });

    it('lists the files that would be overwritten instead of closing', async () => {
        const { extract, onClose } = setup(vi.fn().mockResolvedValue(conflicted()));

        typeDestination('backup');
        submit();

        expect(await screen.findByRole('dialog', { name: 'Overwrite existing files?' })).toBeInTheDocument();
        const list = screen.getByRole('list', { name: 'Conflicting paths' });
        expect(
            within(list)
                .getAllByRole('listitem')
                .map((item) => item.textContent)
        ).toEqual(['world/level.dat', 'world/region/r.0.0.mca']);
        expect(screen.getByRole('button', { name: 'Overwrite' })).toBeEnabled();
        expect(extract).toHaveBeenCalledTimes(1);
        expect(onClose).not.toHaveBeenCalled();
    });

    it('says how many more files there are than are listed', async () => {
        setup(vi.fn().mockResolvedValue(conflicted({ paths: ['a.txt', 'b.txt'], total: 152 })));

        submit();

        expect(await screen.findByText('and 150 more.')).toBeInTheDocument();
    });

    it('cancels without replacing anything', async () => {
        const { extract, onClose } = setup(vi.fn().mockResolvedValue(conflicted()));

        submit();
        fireEvent.click(await screen.findByRole('button', { name: 'Cancel' }));

        expect(onClose).toHaveBeenCalledTimes(1);
        expect(extract).toHaveBeenCalledTimes(1);
        expect(extract).toHaveBeenCalledWith('world.tar.gz', { destination: '', overwrite: false });
    });

    it('overwrites only once that is confirmed', async () => {
        const extract = vi.fn().mockResolvedValueOnce(conflicted()).mockResolvedValueOnce(extracted);
        const { onClose } = setup(extract);

        typeDestination('backup');
        submit();
        fireEvent.click(await screen.findByRole('button', { name: 'Overwrite' }));

        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
        expect(extract).toHaveBeenCalledTimes(2);
        expect(extract).toHaveBeenNthCalledWith(2, 'world.tar.gz', { destination: 'backup', overwrite: true });
    });

    it('does not overwrite twice while it is running', async () => {
        const running = deferred<FileExtractResult>();
        const extract = vi.fn().mockResolvedValueOnce(conflicted()).mockReturnValueOnce(running.promise);
        const { onClose } = setup(extract);

        submit();
        const overwrite = await screen.findByRole('button', { name: 'Overwrite' });
        fireEvent.click(overwrite);

        await waitFor(() => expect(overwrite).toBeDisabled());
        expect(screen.getByRole('button', { name: 'Cancel' })).toBeDisabled();
        fireEvent.click(overwrite);
        expect(extract).toHaveBeenCalledTimes(2);

        running.resolve(extracted);
        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
    });

    it('shows the new conflicts when files appeared while asking', async () => {
        const extract = vi
            .fn()
            .mockResolvedValueOnce(conflicted())
            .mockResolvedValueOnce(conflicted({ paths: ['world/new.dat'], total: 1 }));
        setup(extract);

        submit();
        fireEvent.click(await screen.findByRole('button', { name: 'Overwrite' }));

        await waitFor(() => expect(screen.getByText('world/new.dat')).toBeInTheDocument());
        expect(screen.queryByText('world/level.dat')).not.toBeInTheDocument();
    });

    it('stays on the destination when extracting fails, which has already been reported', async () => {
        const extract = vi
            .fn()
            .mockRejectedValueOnce(new Error('Wings could not be reached'))
            .mockResolvedValueOnce(extracted);
        const { onClose } = setup(extract);

        typeDestination('../../outside');
        submit();

        await waitFor(() => expect(extract).toHaveBeenCalledTimes(1));
        expect(onClose).not.toHaveBeenCalled();
        expect(screen.getByLabelText('Destination')).toHaveValue('../../outside');

        typeDestination('backup');
        submit();
        await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1));
    });

    it('does not offer to overwrite what cannot be overwritten', async () => {
        const { onClose } = setup(vi.fn().mockResolvedValue(conflicted({ paths: ['data'], total: 1, blocking: true })));

        submit();

        expect(await screen.findByRole('dialog', { name: 'Unable to unarchive' })).toBeInTheDocument();
        expect(within(screen.getByRole('list', { name: 'Conflicting paths' })).getByText('data')).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Overwrite' })).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: 'Close' }));
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('goes back to the destination to choose another one', async () => {
        const extract = vi
            .fn()
            .mockResolvedValueOnce(conflicted({ blocking: true }))
            .mockResolvedValueOnce(extracted);
        const { onClose } = setup(extract);

        typeDestination('first');
        submit();
        fireEvent.click(await screen.findByRole('button', { name: 'Change destination' }));

        const input = await screen.findByLabelText('Destination');
        expect(input).toHaveValue('first');
        fireEvent.change(input, { target: { value: 'second' } });
        submit();

        await waitFor(() => expect(onClose).toHaveBeenCalled());
        expect(extract).toHaveBeenLastCalledWith('world.tar.gz', { destination: 'second', overwrite: false });
    });
});
