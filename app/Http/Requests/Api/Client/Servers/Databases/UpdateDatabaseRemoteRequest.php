<?php

declare(strict_types=1);

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Databases;

use Pterodactyl\Actions\Databases\UpdateDatabaseRemote;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

class UpdateDatabaseRemoteRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    public function permission(): string
    {
        return Permissions::DatabaseUpdateRemote->value;
    }

    /** @return ValidationRules */
    public function rules(): array
    {
        return UpdateDatabaseRemote::rules();
    }
}
