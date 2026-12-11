<?php

declare(strict_types=1);

namespace Pterodactyl\Exceptions\Http\Server;

use Illuminate\Http\JsonResponse;
use Pterodactyl\Exceptions\ApiErrorResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ArchiveExtractionConflictException extends ConflictHttpException
{
    /**
     * Exception thrown when extracting an archive would run into files or directories that
     * already exist, and nothing was extracted.
     *
     * @param  list<string>  $conflicts  The paths that conflict, relative to the destination. This can be fewer than the total.
     * @param  int  $total  How many entries conflict.
     * @param  bool  $blocking  The archive needs a file where there is a directory, or the reverse. Overwriting does not resolve this.
     */
    public function __construct(
        string $message,
        public readonly array $conflicts,
        public readonly int $total,
        public readonly bool $blocking,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $previous);
    }

    /**
     * The usual error envelope, with the paths that conflict under meta so that the client can show them.
     */
    public function render(): JsonResponse
    {
        $envelope = ApiErrorResponse::toArray($this);
        $envelope['errors'][0]['meta'] = [
            ...($envelope['errors'][0]['meta'] ?? []),
            'conflicts' => $this->conflicts,
            'total' => $this->total,
            'blocking' => $this->blocking,
        ];

        return new JsonResponse($envelope, $this->getStatusCode(), $this->getHeaders(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
