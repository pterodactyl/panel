import React, { useContext, useEffect, useState } from 'react';
import { join, normalize } from 'pathe';
import tw from 'twin.macro';
import { ServerContext } from '@/state/server';
import { Button } from '@/components/elements/button/index';
import { Dialog, DialogWrapperContext } from '@/components/elements/dialog';
import Code from '@/components/elements/Code';
import Input from '@/components/elements/Input';
import Label from '@/components/elements/Label';
import FlashMessageRender from '@/components/FlashMessageRender';
import { useFlashKey } from '@/plugins/useFlash';
import asDialog from '@/hoc/asDialog';
import decompressFiles, { ExtractionConflict, getExtractionConflict } from '@/api/server/files/decompressFiles';

interface Props {
    fileName: string;
    /** Called once the archive was extracted, before the dialog is closed. */
    onExtracted: () => void;
}

/**
 * Returns where on the server an archive is extracted to, for showing to the user. The server decides what is
 * valid, so this only follows the same rules for turning a destination into a path.
 */
export const resolveDestination = (directory: string, destination: string): string => {
    const value = destination.trim();
    const path = value.startsWith('/') ? normalize(value) : join(directory, value);

    return `/home/container/${path.replace(/^(\.\.\/|\/)+/, '')}`.replace(/\/+$/, '') || '/home/container';
};

const UnarchiveDialog = asDialog({ title: 'Unarchive' })(({ fileName, onExtracted }: Props) => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const directory = ServerContext.useStoreState((state) => state.files.directory);

    const { close } = useContext(DialogWrapperContext);
    const { clearAndAddHttpError } = useFlashKey('files:unarchive-modal');

    const [destination, setDestination] = useState('');
    const [conflict, setConflict] = useState<ExtractionConflict | null>(null);
    const [submitting, setSubmitting] = useState(false);

    useEffect(() => {
        return () => {
            clearAndAddHttpError();
        };
    }, []);

    const extract = (overwrite: boolean) => {
        // A second request while one is running would extract the same archive twice.
        if (submitting) return;

        setSubmitting(true);
        clearAndAddHttpError();

        decompressFiles(uuid, directory, fileName, { destination: destination.trim(), overwrite })
            .then(() => {
                onExtracted();
                close();
            })
            .catch((error) => {
                const found = getExtractionConflict(error);
                if (!found) {
                    // Go back to the destination, so that it can be changed if that is what is wrong with it.
                    setConflict(null);
                    clearAndAddHttpError(error);
                } else {
                    setConflict(found);
                }
                setSubmitting(false);
            });
    };

    const target = resolveDestination(directory, destination);

    if (conflict) {
        const remaining = conflict.total - conflict.conflicts.length;

        return (
            <>
                <FlashMessageRender byKey={'files:unarchive-modal'} css={tw`mb-4`} />
                <div css={tw`text-sm md:text-base`}>
                    {conflict.blocking ? (
                        <p>
                            <strong>{fileName}</strong> cannot be extracted here. It has files or directories where a
                            directory or a file of the same name already exists, which cannot be replaced. Nothing was
                            changed.
                        </p>
                    ) : (
                        <p>
                            The archive contains files that already exist in the selected destination. Continuing will
                            overwrite them with the files from the archive.
                        </p>
                    )}
                    <p css={tw`mt-3 break-all`}>
                        <span css={tw`text-neutral-200`}>Destination:&nbsp;</span>
                        <Code>{target}</Code>
                    </p>
                    <p css={tw`mt-3 mb-1 text-neutral-200`}>
                        {conflict.blocking ? 'Conflicting paths' : 'Files that would be overwritten'}
                    </p>
                    <ul
                        data-testid={'unarchive-conflicts'}
                        css={tw`max-h-48 overflow-y-auto bg-neutral-900 rounded p-3 font-mono text-xs break-all`}
                    >
                        {conflict.conflicts.map((path) => (
                            <li key={path}>{path}</li>
                        ))}
                    </ul>
                    {remaining > 0 && <p css={tw`mt-1 text-xs text-neutral-200`}>and {remaining} more.</p>}
                </div>
                <Dialog.Footer>
                    <Button.Text className={'w-full sm:w-auto'} onClick={close} disabled={submitting}>
                        Cancel
                    </Button.Text>
                    <Button.Text className={'w-full sm:w-auto'} onClick={() => setConflict(null)} disabled={submitting}>
                        Change destination
                    </Button.Text>
                    {!conflict.blocking && (
                        <Button.Danger
                            className={'w-full sm:w-auto'}
                            onClick={() => extract(true)}
                            disabled={submitting}
                        >
                            {submitting ? 'Extracting...' : 'Overwrite'}
                        </Button.Danger>
                    )}
                </Dialog.Footer>
            </>
        );
    }

    return (
        <>
            <FlashMessageRender byKey={'files:unarchive-modal'} css={tw`mb-4`} />
            <form
                css={tw`m-0`}
                onSubmit={(e) => {
                    e.preventDefault();
                    extract(false);
                }}
            >
                <p css={tw`mb-4 text-sm md:text-base break-all`}>
                    <span css={tw`text-neutral-200`}>Extract&nbsp;</span>
                    <Code>{fileName}</Code>
                </p>
                <Label htmlFor={'unarchive-destination'}>Destination</Label>
                <Input
                    id={'unarchive-destination'}
                    autoFocus
                    value={destination}
                    placeholder={'Leave empty to extract into the current directory'}
                    onChange={(e) => setDestination(e.currentTarget.value)}
                    disabled={submitting}
                />
                <p css={tw`mt-1 text-xs text-neutral-200`}>
                    A directory that starts with a slash is relative to the root of your server, any other is relative
                    to the current directory. It is created if it does not exist.
                </p>
                <p css={tw`mt-3 text-sm md:text-base break-all`}>
                    <span css={tw`text-neutral-200`}>The files will be extracted into&nbsp;</span>
                    <Code>{target}</Code>
                </p>
            </form>
            <Dialog.Footer>
                <Button.Text className={'w-full sm:w-auto'} onClick={close} disabled={submitting}>
                    Cancel
                </Button.Text>
                <Button className={'w-full sm:w-auto'} onClick={() => extract(false)} disabled={submitting}>
                    {submitting ? 'Extracting...' : 'Unarchive'}
                </Button>
            </Dialog.Footer>
        </>
    );
});

export default UnarchiveDialog;
