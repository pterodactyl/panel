import { ServerContentBlock } from '@/sdk';
import { View, type ViewProps } from '@/sdk/theme';
import ServerClock from '../ServerClock';
import PageStatus from '../../shared/PageStatus';

export default function SchedulesPage({ model, className }: ViewProps<'page.server.schedules'>) {
    return (
        <PageStatus model={model} className={className}>
            <ServerContentBlock title='Schedules' className={className}>
                <ServerClock />
                <View name='server.schedules' />
            </ServerContentBlock>
        </PageStatus>
    );
}
