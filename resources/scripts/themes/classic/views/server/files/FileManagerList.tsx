import { FolderOpen } from 'lucide-react';
import { cn, Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle, PaginationFooter, Spinner } from '@/sdk';
import type { FileManagerEntry, ViewProps } from '@/sdk/theme';
import { FileRow, RowActionsProvider } from './FileRows';

const entryKey = ({ kind, name }: FileManagerEntry) => `${kind === 'directory' ? 'dir' : 'file'}_${name}`;

export default function FileManagerList({ model, className }: ViewProps<'server.files.manager.list'>) {
    if (model.loading) {
        return <Spinner size='large' centered />;
    }

    if (!model.entries.length) {
        return (
            <Empty className={cn('border', className)}>
                <EmptyHeader>
                    <EmptyMedia variant='icon'>
                        <FolderOpen />
                    </EmptyMedia>
                    <EmptyTitle>This folder is empty</EmptyTitle>
                    <EmptyDescription>
                        {model.permissions.create
                            ? 'Upload files or create a new file or folder to get started.'
                            : 'There are no files in this folder.'}
                    </EmptyDescription>
                </EmptyHeader>
            </Empty>
        );
    }

    const selected = new Set(model.selection);
    const { pagination } = model;
    const paged = pagination.totalPages > 1;

    return (
        <div className={className}>
            {model.truncated && !paged && (
                <div className='rounded-sm bg-warning mb-px p-3'>
                    <p className='text-warning-foreground text-sm text-center'>
                        This directory is too large to display in the browser, showing only the {pagination.count} most
                        recently modified of its {pagination.total} items.
                    </p>
                </div>
            )}
            <RowActionsProvider model={model}>
                {model.entries.map((entry) => (
                    <FileRow key={entryKey(entry)} entry={entry} selected={selected.has(entry.name)} />
                ))}
            </RowActionsProvider>
            {paged && <PaginationFooter pagination={pagination} onPageSelect={model.actions.setPage} />}
        </div>
    );
}
