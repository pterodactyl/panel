<?php

declare(strict_types=1);

namespace Pterodactyl\Models\Filters;

use BadMethodCallException;
use Illuminate\Database\Eloquent\Builder;
use Pterodactyl\Models\Server;
use Spatie\QueryBuilder\Filters\Filter;

/**
 * @implements Filter<Server>
 */
class AdminServerFilter implements Filter
{
    /**
     * A multi-column filter for the servers table that allows an administrative user to search
     * across UUID, name, owner username, and owner email.
     *
     * @param  Builder<Server>  $query
     * @param  string  $value
     */
    public function __invoke(Builder $query, $value, string $property): void
    {
        throw_if($query->getQuery()->from !== 'servers', BadMethodCallException::class, 'Cannot use the AdminServerFilter against a non-server model.');

        $query
            ->select('servers.*')
            ->leftJoin('users', 'users.id', '=', 'servers.owner_id')
            ->where(function (Builder $builder) use ($value): void {
                // The term is data, not a pattern: a server called "mc_server" should not
                // match "mcXserver", and a "%" should not match every row.
                $contains = '%'.addcslashes($value, '\\%_').'%';
                $prefix = addcslashes($value, '\\%_').'%';

                $builder->where('servers.uuid', $value)
                    ->orWhere('servers.uuid', 'LIKE', $prefix)
                    ->orWhere('servers.uuidShort', $value)
                    ->orWhere('servers.external_id', $value)
                    ->orWhereRaw('LOWER(users.username) LIKE ?', [$contains])
                    ->orWhereRaw('LOWER(users.email) LIKE ?', [$prefix])
                    ->orWhereRaw('LOWER(servers.name) LIKE ?', [$contains]);
            })
            ->groupBy('servers.id');
    }
}
