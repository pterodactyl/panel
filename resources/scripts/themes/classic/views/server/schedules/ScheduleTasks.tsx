import { useCallback, useMemo, useState, type DragEvent, type ReactNode } from 'react';
import {
    ArrowDownCircle,
    Clock,
    Code,
    GripVertical,
    FileArchive,
    ListTodo,
    ToggleRight,
    type LucideIcon,
} from 'lucide-react';
import {
    actionsColumn,
    Badge,
    DeleteAction,
    Dialog,
    EditAction,
    Empty,
    EmptyContent,
    EmptyDescription,
    EmptyHeader,
    EmptyMedia,
    EmptyTitle,
    Icon,
    RowActions,
    SpinnerOverlay,
    Table,
    type ScheduleTask,
    type ScheduleTasksModel,
    type TableColumn,
} from '@/sdk';
import type { ViewProps } from '@/sdk/theme';
import NewTaskButton from './NewTaskButton';
import TaskDialog from './TaskDialog';

const actionDetails = (action: string): [string, LucideIcon] => {
    switch (action) {
        case 'command':
            return ['Send Command', Code];
        case 'power':
            return ['Send Power Action', ToggleRight];
        case 'backup':
            return ['Create Backup', FileArchive];
        default:
            return ['Unknown Action', Code];
    }
};

function TaskIdentity({ task, children }: { task: ScheduleTask; children?: ReactNode }) {
    const [title, icon] = actionDetails(task.action);

    return (
        <div className='flex min-w-48 items-start gap-3'>
            {children}
            <Icon icon={icon} className='mt-0.5 hidden text-muted-foreground md:block' />
            <div className='min-w-0'>
                <p className='font-medium'>{title}</p>
                {task.payload ? (
                    <code className='mt-1 block max-w-xl whitespace-pre-wrap break-all text-xs text-muted-foreground'>
                        {task.payload}
                    </code>
                ) : null}
            </div>
        </div>
    );
}

function TaskActions({ model, task }: { model: ScheduleTasksModel; task: ScheduleTask }) {
    const name = `task ${task.sequence} (${actionDetails(task.action)[0]})`;

    return (
        <RowActions>
            {model.canUpdate && (
                <>
                    <Dialog.Trigger
                        trigger={({ onClick }) => <EditAction aria-label={`Edit ${name}`} onClick={onClick} />}
                    >
                        {(dialog) => (
                            <TaskDialog
                                {...dialog}
                                form={model.form}
                                task={task}
                                onSubmit={(values) => model.actions.update(task.id, values)}
                            />
                        )}
                    </Dialog.Trigger>
                    <Dialog.ConfirmTrigger
                        title='Confirm task deletion'
                        confirm='Delete Task'
                        onConfirmed={async (_event, close) => {
                            if (await model.actions.remove(task.id)) {
                                close();
                            }
                        }}
                        trigger={({ onClick }) => <DeleteAction aria-label={`Delete ${name}`} onClick={onClick} />}
                    >
                        Are you sure you want to delete this task? This action cannot be undone.
                    </Dialog.ConfirmTrigger>
                </>
            )}
        </RowActions>
    );
}

function columns(model: ScheduleTasksModel, handle: (task: ScheduleTask) => ReactNode): TableColumn<ScheduleTask>[] {
    return [
        {
            id: 'action',
            label: 'Task',
            cell: (task) => <TaskIdentity task={task}>{handle(task)}</TaskIdentity>,
        },
        {
            id: 'delay',
            label: 'Delay',
            cell: (task) =>
                task.sequence > 1 && task.timeOffset > 0 ? (
                    <span className='inline-flex items-center gap-1.5 whitespace-nowrap text-xs text-muted-foreground'>
                        <Icon icon={Clock} className='h-3.5 w-3.5' />
                        {task.timeOffset}s later
                    </span>
                ) : (
                    '-'
                ),
            headerClassName: 'hidden md:table-cell w-32',
            cellClassName: 'hidden md:table-cell w-32',
        },
        {
            id: 'continue_on_failure',
            label: 'Failure behavior',
            cell: (task) =>
                task.continueOnFailure ? (
                    <Badge tone='warning' className='inline-flex items-center gap-1.5 whitespace-nowrap rounded-full'>
                        <Icon icon={ArrowDownCircle} className='h-3.5 w-3.5' />
                        Continues
                    </Badge>
                ) : (
                    <span className='text-xs text-muted-foreground'>Stops</span>
                ),
            headerClassName: 'hidden lg:table-cell w-36',
            cellClassName: 'hidden lg:table-cell w-36',
        },
        actionsColumn(2, (task) => <TaskActions model={model} task={task} />),
    ];
}

function TaskGrip({
    task,
    model,
    movable,
    onStart,
    onEnd,
}: {
    task: ScheduleTask;
    model: ScheduleTasksModel;
    movable: boolean;
    onStart: (task: ScheduleTask) => void;
    onEnd: () => void;
}) {
    if (!model.canUpdate || model.tasks.length < 2) {
        return null;
    }

    return (
        <button
            type='button'
            className='cursor-grab rounded-sm text-muted-foreground hover:text-foreground active:cursor-grabbing'
            aria-label={`Move task ${task.sequence}`}
            title='Drag to reorder or use the up and down arrow keys'
            disabled={!movable}
            draggable={movable}
            onDragStart={(event) => {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(task.id));
                onStart(task);
            }}
            onDragEnd={onEnd}
            onKeyDown={(event) => {
                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
                    return;
                }

                event.preventDefault();
                const sequence = task.sequence + (event.key === 'ArrowUp' ? -1 : 1);

                if (sequence >= 1 && sequence <= model.tasks.length) {
                    void model.actions.update(task.id, { ...task, sequence });
                }
            }}
        >
            <Icon icon={GripVertical} />
        </button>
    );
}

export default function ScheduleTasks({ model, className }: ViewProps<'server.schedule.tasks'>) {
    const [dragged, setDragged] = useState<ScheduleTask | null>(null);
    const [marker, setMarker] = useState<{ id: number; below: boolean } | null>(null);
    const movable = model.canUpdate && !model.saving && !model.deleting && model.tasks.length > 1;

    const clearDrag = useCallback(() => {
        setDragged(null);
        setMarker(null);
    }, []);

    const tableColumns = useMemo(
        () =>
            columns(model, (task) => (
                <TaskGrip task={task} model={model} movable={movable} onStart={setDragged} onEnd={clearDrag} />
            )),
        [model, movable, clearDrag]
    );

    const target = (event: DragEvent<HTMLTableRowElement>, task: ScheduleTask) => {
        const rect = event.currentTarget.getBoundingClientRect();
        const below = event.clientY >= rect.top + rect.height / 2;
        const slot = task.sequence + (below ? 1 : 0);

        return { below, sequence: dragged && dragged.sequence < slot ? slot - 1 : slot };
    };

    return (
        <>
            <SpinnerOverlay visible={model.deleting} fixed size='large' />
            <Table
                rows={model.tasks}
                columns={tableColumns}
                rowProps={(task) => ({
                    style: {
                        opacity: dragged?.id === task.id ? 0.5 : undefined,
                        boxShadow:
                            marker?.id === task.id ? `inset 0 ${marker.below ? -2 : 2}px currentColor` : undefined,
                    },
                    onDragOver: (event) => {
                        if (!movable || !dragged) {
                            return;
                        }

                        event.preventDefault();
                        event.dataTransfer.dropEffect = 'move';
                        const { below, sequence } = target(event, task);

                        setMarker(sequence === dragged.sequence ? null : { id: task.id, below });
                    },
                    onDragLeave: (event) => {
                        if (
                            marker?.id === task.id &&
                            !(event.relatedTarget instanceof Node && event.currentTarget.contains(event.relatedTarget))
                        ) {
                            setMarker(null);
                        }
                    },
                    onDrop: (event) => {
                        if (!movable || !dragged) {
                            return;
                        }

                        event.preventDefault();
                        const { sequence } = target(event, task);

                        clearDrag();
                        if (sequence !== dragged.sequence) {
                            void model.actions.update(dragged.id, { ...dragged, sequence });
                        }
                    },
                })}
                keyOf={(task) => String(task.id)}
                className={className}
                emptyState={
                    <Empty size='compact'>
                        <EmptyHeader>
                            <EmptyMedia variant='icon'>
                                <ListTodo />
                            </EmptyMedia>
                            <EmptyTitle>No tasks</EmptyTitle>
                            <EmptyDescription>
                                Add a task to tell this schedule what to do when it runs.
                            </EmptyDescription>
                        </EmptyHeader>
                        {model.canUpdate && (
                            <EmptyContent>
                                <NewTaskButton form={model.form} onSubmit={model.actions.create} />
                            </EmptyContent>
                        )}
                    </Empty>
                }
            />
        </>
    );
}
