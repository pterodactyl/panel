<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class RemoveDefaultNullValueOnTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @throws Exception
     * @throws Throwable
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The column is nullable (see 2018_02_04_145617_AllowTextInUserExternalId), and this
            // migration exists only to strip a leftover default. Omitting ->nullable() here makes
            // Laravel re-declare the column as NOT NULL, which breaks user creation everywhere.
            $table->string('external_id')->nullable()->default(null)->change();
        });

        DB::transaction(function () {
            DB::table('users')->where('external_id', '=', 'NULL')->update([
                'external_id' => null,
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This should not be rolled back.
    }
}
