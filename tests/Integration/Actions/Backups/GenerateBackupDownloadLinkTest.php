<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Actions\Backups\GenerateBackupDownloadLinkTest;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\Plain;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Pterodactyl\Contracts\Backups\GeneratesBackupDownloadLinks;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Extensions\Backups\BackupManager;
use Pterodactyl\Models\Backup;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Tests\Support\Fakes\FakeBackupManager;
use Pterodactyl\Tests\Support\Fakes\FakeS3Filesystem;

uses(IntegrationTestCase::class, DatabaseTransactions::class);
test('it generates local url with jwt', function () {
    $server = $this->createServerModel(['name' => 'My Server']);
    $backup = Backup::factory()->for($server)->create([
        'disk' => Backup::ADAPTER_WINGS,
        'name' => "../Nightly: \"world\"\r\n",
        'created_at' => CarbonImmutable::parse('2026-12-17 14:30:00', 'UTC'),
    ]);
    $url = $this->app->make(GeneratesBackupDownloadLinks::class)->generate($backup, $server->user);
    expect($url)->toStartWith($prefix = $server->node->getConnectionAddress().'/download/backup?token=');
    $config = Configuration::forSymmetricSigner(new Sha256(), $key = InMemory::plainText($server->node->getDecryptedKey()));
    $config = $config->withValidationConstraints(new SignedWith(new Sha256(), $key));
    /** @var Plain $token */
    $token = $config->parser()->parse(mb_substr($url, mb_strlen($prefix)));
    expect($config->validator()->validate($token, ...$config->validationConstraints()))->toBeTrue('Failed to validate that the JWT data returned was signed using the Node\'s secret key.');
    $timestamp = CarbonImmutable::createFromTimestamp(CarbonImmutable::now()->getTimestamp())->timezone('UTC');
    // Check that the claims are generated correctly.
    expect($token->hasBeenIssuedBy(config('app.url')))->toBeTrue();
    expect($token->isPermittedFor($server->node->getConnectionAddress()))->toBeTrue();
    expect($token->claims()->get('iat'))->toEqual($timestamp);
    expect($token->claims()->get('nbf'))->toEqual($timestamp->subMinutes(5));
    expect($token->claims()->get('exp'))->toEqual($timestamp->addMinutes(15));
    expect($token->claims()->get('backup_uuid'))->toBe($backup->uuid);
    expect($token->claims()->get('server_uuid'))->toBe($server->uuid);
    expect($token->claims()->get('download_name'))->toBe('My-Server_Nightly-world_2026-12-17_14-30-00Z.tar.gz');
    expect($token->claims()->get('scope'))->toEqual(JwtScope::BackupDownload->value);
});

test('s3 signs a readable download name without changing the object key', function (string $name, string $expected) {
    $server = $this->createServerModel(['name' => 'Survival']);
    $backup = Backup::factory()->for($server)->create([
        'disk' => Backup::ADAPTER_AWS_S3,
        'name' => $name,
        'created_at' => CarbonImmutable::parse('2026-12-17 14:30:00', 'UTC'),
    ]);
    $this->app->instance(BackupManager::class, new FakeBackupManager(new FakeS3Filesystem('backups')));
    $url = $this->app->make(GeneratesBackupDownloadLinks::class)->generate($backup, $server->user);
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect(parse_url($url, PHP_URL_PATH))->toBe("/$server->uuid/$backup->uuid.tar.gz");
    expect($query)->toHaveKey('X-Amz-Signature');
    $disposition = $query['response-content-disposition'];
    $filename = "Survival_{$expected}_2026-12-17_14-30-00Z.tar.gz";
    if (mb_check_encoding($filename, 'ASCII')) {
        expect($disposition)->toBe("attachment; filename=$filename");
    } else {
        expect($disposition)->toContain("filename*=utf-8''".rawurlencode($filename));
    }
})->with([
    ['Daily Backup', 'Daily-Backup'],
    ['Backup at 2026-12-17 14:30:00', 'Backup'],
    ["../\\?\r\n", 'Backup'],
    [str_repeat('夜', 100), str_repeat('夜', 33)],
]);
