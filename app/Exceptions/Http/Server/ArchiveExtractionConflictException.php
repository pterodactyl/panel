<?php

namespace Pterodactyl\Exceptions\Http\Server;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Exceptions\Handler;
use Pterodactyl\Exceptions\DisplayException;

class ArchiveExtractionConflictException extends DisplayException
{
    /**
     * Exception thrown when extracting an archive would run into files or directories that
     * already exist, and nothing was extracted.
     *
     * @param string[] $conflicts the paths that conflict, relative to the destination
     * @param int $total how many entries conflict, which can be more than the paths listed
     * @param bool $blocking true if the archive needs a file where there is a directory or the
     *                       reverse, which overwriting does not resolve
     */
    public function __construct(
        string $message,
        protected array $conflicts,
        protected int $total,
        protected bool $blocking,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $previous, self::LEVEL_INFO);
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_CONFLICT;
    }

    public function getConflicts(): array
    {
        return $this->conflicts;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function isBlocking(): bool
    {
        return $this->blocking;
    }

    /**
     * Returns the error in the JSONAPI format used by the rest of the API, along with the paths
     * that conflict so that the client can show them.
     */
    public function render(Request $request): JsonResponse
    {
        $data = Handler::toArray($this);
        $data['errors'][0]['meta'] = array_merge($data['errors'][0]['meta'] ?? [], [
            'conflicts' => $this->conflicts,
            'total' => $this->total,
            'blocking' => $this->blocking,
        ]);

        return response()->json($data, $this->getStatusCode(), $this->getHeaders());
    }
}
