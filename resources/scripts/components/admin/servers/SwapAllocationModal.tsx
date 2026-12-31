import { useState } from 'react';
import {
    type AdminServer,
    swapAdminServerAllocationInput,
    useAdminServers,
    useSwapAdminServerAllocation,
} from '@/api/admin/servers/queries';
import { relationshipAttributes } from '@/api/relationships';
import Select, { type SelectOption } from '@/components/ui/Select';
import Button from '@/components/elements/Button';
import { Dialog } from '@/components/elements/dialog';
import Label from '@/components/elements/Label';
import { useDebouncedValue } from '@/plugins/useDebouncedValue';

interface Props {
    server: AdminServer;
    open: boolean;
    onClose: () => void;
}

const serverOption = ({ attributes }: AdminServer): SelectOption => {
    const allocation = relationshipAttributes(attributes.relationships?.allocation);

    return {
        value: attributes.id,
        label: allocation
            ? `${attributes.name} (${allocation.alias ?? allocation.ip}:${allocation.port})`
            : attributes.name,
    };
};

export default function SwapAllocationModal({ server, open, onClose }: Props) {
    const { attributes } = server;
    const swapAllocation = useSwapAdminServerAllocation();

    const [selected, setSelected] = useState<SelectOption | null>(null);
    const [search, setSearch] = useState('');
    const debouncedSearch = useDebouncedValue(search, 500);

    const { data: servers, isFetching } = useAdminServers(
        {
            page: 1,
            filters: { node_id: attributes.node, '*': debouncedSearch.trim() },
            sorts: { name: 1 },
            include: ['allocation'],
        },
        { enabled: open }
    );

    // The selected server stays in the options while a search narrows the results.
    const options = (servers?.data ?? []).filter(({ attributes: { id } }) => id !== attributes.id).map(serverOption);

    if (selected && !options.some((option) => option.value === selected.value)) {
        options.unshift(selected);
    }

    const swap = () => {
        if (selected) {
            swapAllocation.mutate(swapAdminServerAllocationInput(attributes.id, Number(selected.value)), {
                onSuccess: onClose,
            });
        }
    };

    return (
        <Dialog
            open={open}
            title='Swap primary allocation'
            preventExternalClose={swapAllocation.isPending}
            hideCloseIcon={swapAllocation.isPending}
            onClose={onClose}
        >
            <Label htmlFor='swapServerId'>Server</Label>
            <Select
                id='swapServerId'
                value={selected?.value ?? null}
                placeholder='Search servers on this node…'
                emptyMessage={isFetching || search !== debouncedSearch ? 'Searching…' : 'No matching servers found.'}
                options={options}
                disabled={swapAllocation.isPending}
                onSearchChange={setSearch}
                onChange={(value) => setSelected(options.find((option) => option.value === value) ?? null)}
            />
            <p className='mt-1 text-xs text-muted-foreground'>
                Both servers keep their additional allocations. If they are running, stop both before starting either
                one again so that their new ports are free.
            </p>
            <Dialog.Footer>
                <Button.Text type='button' disabled={swapAllocation.isPending} onClick={onClose}>
                    Cancel
                </Button.Text>
                <Button type='button' disabled={!selected} isLoading={swapAllocation.isPending} onClick={swap}>
                    Swap
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
