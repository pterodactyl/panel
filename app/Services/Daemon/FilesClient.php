<?php

declare(strict_types=1);

namespace Pterodactyl\Services\Daemon;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\ArchiveExtractionConflictException;
use Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException;
use Throwable;

final readonly class FilesClient
{
    /** Large archives may take up to fifteen minutes to complete. */
    private const int ARCHIVE_TIMEOUT = 900;

    private function __construct(private string $uuid, private DaemonConnection $connection) {}

    public static function forServer(string $uuid, DaemonConnection $connection): self
    {
        return new self($uuid, $connection);
    }

    public function getContent(string $path, ?int $notLargerThan = null): string
    {
        $response = $this->connection->request('GET', "/api/servers/{$this->uuid}/files/contents", [
            'query' => ['file' => $path],
        ]);
        $length = Str::of($response->header('Content-Length'))->toInteger();
        throw_if($notLargerThan && $length > $notLargerThan, FileSizeTooLargeException::class);

        return $response->body();
    }

    public function putContent(string $path, string $content): Response
    {
        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/write", [
            'query' => ['file' => $path],
            'body' => $content,
        ]);
    }

    /** @return list<DaemonFileObject> */
    public function getDirectory(string $path): array
    {
        $response = $this->connection->request('GET', "/api/servers/{$this->uuid}/files/list-directory", [
            'query' => ['directory' => $path],
        ]);
        $data = $this->connection->decode($response, [
            'data' => ['array', 'list'],
            'data.*' => ['array'],
            ...$this->fileRules('data.*'),
        ], expectsList: true);

        /** @var list<DaemonFileObject> $data */
        return $data;
    }

    public function createDirectory(string $name, string $path): Response
    {
        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/create-directory", [
            'json' => ['name' => $name, 'path' => $path],
        ]);
    }

    /** @param array<mixed> $files */
    public function renameFiles(?string $root, array $files): Response
    {
        return $this->connection->request('PUT', "/api/servers/{$this->uuid}/files/rename", [
            'json' => ['root' => $root ?? '/', 'files' => $files],
        ]);
    }

    public function copyFile(string $location): Response
    {
        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/copy", [
            'json' => ['location' => $location],
        ]);
    }

    /** @param array<mixed> $files */
    public function deleteFiles(?string $root, array $files): Response
    {
        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/delete", [
            'json' => ['root' => $root ?? '/', 'files' => $files],
        ]);
    }

    /**
     * @param  array<mixed>  $files
     * @return DaemonFileObject
     */
    public function compressFiles(?string $root, array $files): array
    {
        $response = $this->connection->request('POST', "/api/servers/{$this->uuid}/files/compress", [
            'json' => ['root' => $root ?? '/', 'files' => $files],
            'timeout' => self::ARCHIVE_TIMEOUT,
        ]);
        $data = $this->connection->decode($response, $this->fileRules('data'));

        /** @var DaemonFileObject $data */
        return $data;
    }

    /**
     * Extracts an archive. A request with neither a destination nor an overwrite option is a plain decompress
     * into the root directory, which replaces the files that exist there. A request with either goes to Wings'
     * extract endpoint, because a Wings without it would ignore the options on the decompress endpoint and
     * extract into the wrong directory, replacing files, without saying so. It answers such a request with a
     * 404 instead.
     *
     * @throws ArchiveExtractionConflictException
     * @throws DaemonConnectionException
     * @throws DisplayException
     */
    public function decompressFile(?string $root, string $file, ?string $destination = null, ?bool $overwrite = null): Response
    {
        $protected = $destination !== null || $overwrite !== null;
        $json = ['root' => $root ?? '/', 'file' => $file];
        if ($protected) {
            $json += ['destination' => $destination ?? '', 'overwrite' => $overwrite ?? false];
        }

        try {
            return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/".($protected ? 'extract' : 'decompress'), [
                'json' => $json,
                'timeout' => self::ARCHIVE_TIMEOUT,
            ]);
        } catch (DaemonConnectionException $daemonConnectionException) {
            throw $protected ? $this->extractionFailure($daemonConnectionException) : $daemonConnectionException;
        }
    }

    /** @param array<mixed> $files */
    public function chmodFiles(?string $root, array $files): Response
    {
        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/chmod", [
            'json' => ['root' => $root ?? '/', 'files' => $files],
        ]);
    }

    /** @param  array{filename?: string|null, use_header?: bool, foreground?: bool, timeout?: int}  $params */
    public function pull(string $url, ?string $directory, array $params = []): Response
    {
        $attributes = [
            'url' => $url,
            'root' => $directory ?? '/',
            'file_name' => $params['filename'] ?? null,
            'use_header' => $params['use_header'] ?? null,
            'foreground' => $params['foreground'] ?? null,
        ];
        $options = ['json' => array_filter($attributes, fn (bool|string|null $value): bool => $value !== null)];

        if (isset($params['timeout'])) {
            $options['timeout'] = $params['timeout'];
        }

        return $this->connection->request('POST', "/api/servers/{$this->uuid}/files/pull", $options);
    }

    /**
     * Turns the answers of the extract endpoint that are meant for the person extracting into exceptions that
     * say so. Any other failure is returned as it came.
     */
    private function extractionFailure(DaemonConnectionException $exception): Throwable
    {
        $previous = $exception->getPrevious();
        $response = $previous instanceof RequestException ? $previous->response : null;
        if (! $response instanceof Response) {
            return $exception;
        }

        $body = $response->json();

        // A Wings without the endpoint answers with a plain text 404, where a missing server or a
        // rejected request is answered with a JSON error.
        if ($response->status() === 404 && ! is_array($body)) {
            return new DisplayException('The node this server is on runs a version of Wings that cannot extract into a destination or keep existing files. Update Wings on the node and try again.', $exception);
        }

        $code = is_array($body) ? ($body['code'] ?? null) : null;
        if ($response->status() !== 409 || ! is_array($body) || ! in_array($code, ['E_EXTRACT_CONFLICT', 'E_EXTRACT_BLOCKED'], true)) {
            return $exception;
        }

        $paths = $body['conflicts'] ?? [];
        /** @var list<string> $conflicts */
        $conflicts = array_values(array_filter(is_array($paths) ? $paths : [], is_string(...)));

        return new ArchiveExtractionConflictException(
            is_string($body['error'] ?? null) ? $body['error'] : 'Extracting this archive would overwrite files that already exist.',
            $conflicts,
            is_int($body['total'] ?? null) ? $body['total'] : count($conflicts),
            $code === 'E_EXTRACT_BLOCKED',
            $exception,
        );
    }

    /** @return NormalizedValidationRules */
    private function fileRules(string $prefix): array
    {
        return [
            $prefix.'.name' => ['sometimes', 'string'],
            $prefix.'.mode' => ['sometimes', 'string'],
            $prefix.'.mode_bits' => ['sometimes', 'string'],
            $prefix.'.size' => ['sometimes', 'integer:strict'],
            $prefix.'.file' => ['sometimes', 'boolean:strict'],
            $prefix.'.symlink' => ['sometimes', 'boolean:strict'],
            $prefix.'.mime' => ['sometimes', 'string'],
            $prefix.'.created' => ['sometimes', 'string', 'date'],
            $prefix.'.modified' => ['sometimes', 'string', 'date'],
        ];
    }
}
