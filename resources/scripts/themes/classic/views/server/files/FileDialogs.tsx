import { useState } from 'react';
import { Button, cn, Code, Dialog, Form, NewButton, SpinnerOverlay, useAppForm } from '@/sdk';
import type { FileExtractConflict, FileManagerModel } from '@/sdk/theme';

interface DialogProps {
    model: FileManagerModel;
    open: boolean;
    onClose: () => void;
}

/** Renames one file, or moves files to a path relative to the current directory. */
export function RenameDialog({ model, files, move, ...props }: DialogProps & { files: string[]; move?: boolean }) {
    const form = useAppForm({
        defaultValues: { name: files.length > 1 ? '' : files[0] || '' },
        onSubmit: async ({ value: { name } }) => {
            const renamed = move
                ? model.actions.move(files, name)
                : model.actions.rename(files.map((from) => ({ from, to: name })));

            // Failures have already been reported.
            await renamed.catch(() => {});
            props.onClose();
        },
    });

    return (
        <form.Subscribe selector={(state) => state.isSubmitting}>
            {(isSubmitting) => (
                <Dialog {...props} preventExternalClose={isSubmitting} hideCloseIcon={isSubmitting}>
                    <SpinnerOverlay visible={isSubmitting} />
                    <Form form={form} className='m-0'>
                        <div className={cn('flex flex-wrap', move ? 'items-center' : 'items-end')}>
                            <div className='w-full sm:flex-1 sm:mr-4'>
                                <form.AppField name='name'>
                                    {(field) => (
                                        <field.TextField
                                            type='string'
                                            id='file_name'
                                            label='File Name'
                                            description={
                                                move
                                                    ? 'Enter the new name and directory of this file or folder, relative to the current directory.'
                                                    : undefined
                                            }
                                            autoFocus
                                        />
                                    )}
                                </form.AppField>
                            </div>
                            <div className='w-full sm:w-auto mt-4 sm:mt-0'>
                                <form.AppForm>
                                    <form.SubmitButton className='w-full'>{move ? 'Move' : 'Rename'}</form.SubmitButton>
                                </form.AppForm>
                            </div>
                        </div>
                        {move && (
                            <form.Subscribe selector={(state) => state.values.name}>
                                {(name) => (
                                    <p className='text-xs mt-2 text-muted-foreground'>
                                        <strong className='text-foreground'>New location:</strong>
                                        &nbsp;/home/container/{model.resolve(name)}
                                    </p>
                                )}
                            </form.Subscribe>
                        )}
                    </Form>
                </Dialog>
            )}
        </form.Subscribe>
    );
}

export function ChmodDialog({ model, files, ...props }: DialogProps & { files: { file: string; mode: string }[] }) {
    const form = useAppForm({
        defaultValues: { mode: files.length > 1 ? '' : files[0].mode || '' },
        onSubmit: async ({ value: { mode } }) => {
            // Failures have already been reported.
            await model.actions.chmod(files.map(({ file }) => ({ file, mode }))).catch(() => {});
            props.onClose();
        },
    });

    return (
        <form.Subscribe selector={(state) => state.isSubmitting}>
            {(isSubmitting) => (
                <Dialog {...props} preventExternalClose={isSubmitting} hideCloseIcon={isSubmitting}>
                    <SpinnerOverlay visible={isSubmitting} />
                    <Form form={form} className='m-0'>
                        <div className='flex flex-wrap items-end'>
                            <div className='w-full sm:flex-1 sm:mr-4'>
                                <form.AppField name='mode'>
                                    {(field) => (
                                        <field.TextField type='string' id='file_mode' label='File Mode' autoFocus />
                                    )}
                                </form.AppField>
                            </div>
                            <div className='w-full sm:w-auto mt-4 sm:mt-0'>
                                <form.AppForm>
                                    <form.SubmitButton className='w-full'>Update</form.SubmitButton>
                                </form.AppForm>
                            </div>
                        </div>
                    </Form>
                </Dialog>
            )}
        </form.Subscribe>
    );
}

function NewDirectoryForm({ model, onClose }: { model: FileManagerModel; onClose: () => void }) {
    const form = useAppForm({
        defaultValues: { directoryName: '' },
        onSubmit: async ({ value }) => {
            try {
                await model.actions.createDirectory(value.directoryName);
                onClose();
            } catch {
                // The failure has already been reported.
            }
        },
    });

    return (
        <>
            <Form form={form} className='m-0'>
                <form.AppField
                    name='directoryName'
                    validators={{
                        onChange: ({ value }) =>
                            value.length >= 1 ? undefined : 'A valid directory name must be provided.',
                    }}
                >
                    {(field) => <field.TextField autoFocus id='directoryName' label='Name' />}
                </form.AppField>
                <p className='mt-2 text-sm md:text-base break-all'>
                    <span className='text-foreground'>This directory will be created as&nbsp;</span>
                    <Code>
                        /home/container/
                        <form.Subscribe selector={(state) => state.values.directoryName}>
                            {(name) => <span className='text-accent'>{model.resolve(name)}</span>}
                        </form.Subscribe>
                    </Code>
                </p>
            </Form>
            <Dialog.Footer>
                <Button.Text className='w-full sm:w-auto' onClick={onClose}>
                    Cancel
                </Button.Text>
                <Button className='w-full sm:w-auto' onClick={() => form.handleSubmit()}>
                    Create
                </Button>
            </Dialog.Footer>
        </>
    );
}

export function NewDirectoryButton({ model }: { model: FileManagerModel }) {
    return (
        <Dialog.Trigger trigger={({ onClick }) => <NewButton onClick={onClick}>New folder</NewButton>}>
            {({ open, onClose }) => (
                <Dialog open={open} onClose={onClose} title='Create folder'>
                    <NewDirectoryForm model={model} onClose={onClose} />
                </Dialog>
            )}
        </Dialog.Trigger>
    );
}

/** The paths an extraction ran into, as many as Wings sent and how many more there are. */
function ConflictList({ conflict }: { conflict: FileExtractConflict }) {
    const more = conflict.total - conflict.paths.length;

    return (
        <div className='mt-4'>
            <ul
                aria-label='Conflicting paths'
                className='max-h-48 overflow-y-auto rounded-md border border-border bg-muted p-3 font-mono text-xs break-all'
            >
                {conflict.paths.map((path) => (
                    <li key={path}>{path}</li>
                ))}
            </ul>
            {more > 0 && <p className='mt-1 text-xs text-muted-foreground'>and {more} more.</p>}
        </div>
    );
}

/**
 * Extracts an archive into a destination. Files that already exist are never replaced without asking: the
 * conflicts are listed, and extracting again with overwrite is up to the user.
 */
export function ExtractDialog({ model, file, ...props }: DialogProps & { file: string }) {
    const [conflict, setConflict] = useState<FileExtractConflict | null>(null);
    const [destination, setDestination] = useState('');
    const [replacing, setReplacing] = useState(false);

    const extract = async (to: string, overwrite: boolean) => {
        // Failures have already been reported, and leave the dialog as it was.
        const result = await model.actions.extract(file, { destination: to, overwrite }).catch(() => null);

        if (result?.status === 'conflict') {
            setConflict(result.conflict);
        } else if (result?.status === 'extracted') {
            props.onClose();
        }
    };

    const form = useAppForm({
        defaultValues: { destination: '' },
        onSubmit: async ({ value }) => {
            setDestination(value.destination);
            await extract(value.destination, false);
        },
    });

    return (
        <>
            <form.Subscribe selector={(state) => state.isSubmitting}>
                {(isSubmitting) => (
                    <Dialog
                        {...props}
                        open={props.open && conflict === null}
                        title='Unarchive'
                        description={
                            <>
                                Extract&nbsp;<Code>{file}</Code>
                            </>
                        }
                        preventExternalClose={isSubmitting}
                        hideCloseIcon={isSubmitting}
                    >
                        <SpinnerOverlay visible={isSubmitting} />
                        <Form form={form} className='m-0'>
                            <form.AppField name='destination'>
                                {(field) => (
                                    <field.TextField
                                        type='string'
                                        id='extract_destination'
                                        label='Destination'
                                        description='Leave empty to extract into the current directory. A destination starting with a slash is relative to the root of your server, any other to the current directory. It is created if it does not exist.'
                                        autoFocus
                                    />
                                )}
                            </form.AppField>
                            <form.Subscribe selector={(state) => state.values.destination}>
                                {(value) => (
                                    <p className='text-xs mt-2 text-muted-foreground'>
                                        <strong className='text-foreground'>Extracts into:</strong>
                                        &nbsp;/home/container/{model.resolveDestination(value)}
                                    </p>
                                )}
                            </form.Subscribe>
                            <div className='mt-4 flex justify-end'>
                                <form.AppForm>
                                    <form.SubmitButton>Unarchive</form.SubmitButton>
                                </form.AppForm>
                            </div>
                        </Form>
                    </Dialog>
                )}
            </form.Subscribe>
            <Dialog.Confirm
                open={props.open && conflict !== null && !conflict.blocking}
                onClose={props.onClose}
                title='Overwrite existing files?'
                confirm='Overwrite'
                pending={replacing}
                onConfirmed={() => {
                    setReplacing(true);
                    void extract(destination, true).finally(() => setReplacing(false));
                }}
            >
                The archive contains files that already exist in&nbsp;
                <Code>/home/container/{model.resolveDestination(destination)}</Code>. Extracting will overwrite them.
                {conflict && !conflict.blocking && <ConflictList conflict={conflict} />}
            </Dialog.Confirm>
            <Dialog
                open={props.open && conflict !== null && conflict.blocking}
                onClose={props.onClose}
                title='Unable to unarchive'
                description='The archive needs a file where there is a directory, or a directory where there is a file, and these cannot be replaced. Nothing was changed.'
            >
                {conflict && conflict.blocking && <ConflictList conflict={conflict} />}
                <Dialog.Footer>
                    <Button.Text onClick={props.onClose}>Close</Button.Text>
                    <Button onClick={() => setConflict(null)}>Change destination</Button>
                </Dialog.Footer>
            </Dialog>
        </>
    );
}
