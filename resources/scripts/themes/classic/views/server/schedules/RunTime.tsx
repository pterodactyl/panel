const localTime = new Intl.DateTimeFormat(undefined, {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZoneName: 'shortOffset',
});

/** Schedule timestamps include an offset. Format the instant in the viewer's timezone. */
export default function RunTime({ at }: { at: string | null }) {
    return at ? (
        <time dateTime={at}>{localTime.format(new Date(at))}</time>
    ) : (
        <span className='text-muted-foreground'>n/a</span>
    );
}
