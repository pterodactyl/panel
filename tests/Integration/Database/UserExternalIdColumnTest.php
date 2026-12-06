<?php

namespace Pterodactyl\Tests\Integration\Database;

use Pterodactyl\Models\User;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class UserExternalIdColumnTest extends IntegrationTestCase
{
    /**
     * The `external_id` column is nullable in the model, the factory and the API validation rules,
     * but migration 2018_02_25_160152 re-declared it without `->nullable()`. Laravel emits the
     * whole column definition for a `change()`, so that migration rewrote the column as NOT NULL
     * and every user insert started failing with "Column 'external_id' cannot be null".
     */
    public function testExternalIdColumnRemainsNullableAfterMigrations()
    {
        $column = collect($this->getConnection()->getSchemaBuilder()->getColumns('users'))
            ->firstWhere('name', 'external_id');

        $this->assertNotNull($column, 'The users table is missing the external_id column.');
        $this->assertTrue(
            $column['nullable'],
            'The external_id column must stay nullable; a NOT NULL definition breaks user creation.'
        );
    }

    /**
     * Guards the user-visible symptom: creating a user without an external ID must work.
     */
    public function testUserCanBeCreatedWithoutAnExternalId()
    {
        $user = User::factory()->create(['external_id' => null]);

        $this->assertNull($user->refresh()->external_id);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'external_id' => null]);
    }
}
