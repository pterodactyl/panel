import { useEffect, useMemo, useState } from 'react';
import { Clock } from 'lucide-react';
import { useServerTimezone, useSiteSettings } from '@/sdk';

function clockFormatter(timeZone: string) {
    try {
        return new Intl.DateTimeFormat(undefined, {
            timeZone,
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            timeZoneName: 'shortOffset',
        });
    } catch {
        // A browser may not recognize every timezone supported by the host.
        return null;
    }
}

function ClockReading({ label, zone, now }: { label: string; zone: string; now: number }) {
    const formatter = useMemo(() => clockFormatter(zone), [zone]);

    return (
        <span>
            {label} <span className='text-foreground tabular-nums'>{formatter?.format(now)}</span> ({zone})
        </span>
    );
}

export default function ServerClock() {
    const scheduler = useSiteSettings().timezone;
    const container = useServerTimezone();
    const [now, setNow] = useState(Date.now);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    if (!scheduler && !container) {
        return null;
    }

    return (
        <div className='mb-4 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-muted-foreground'>
            <div className='flex items-center gap-2'>
                <Clock size={14} aria-hidden />
                {scheduler && (
                    <ClockReading
                        label={scheduler === container ? 'Scheduler and container' : 'Scheduler'}
                        zone={scheduler}
                        now={now}
                    />
                )}
            </div>
            {container && container !== scheduler && <ClockReading label='Container' zone={container} now={now} />}
        </div>
    );
}
