<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roxy_security_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->boolean('enabled')->default(false);
            $table->string('description', 191);
            $table->timestamps();
        });

        Schema::create('roxy_security_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('server_id')->nullable()->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('event_type', 64)->index();
            $table->string('severity', 16)->default('info')->index();
            $table->string('summary', 191);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roxy_security_events');
        Schema::dropIfExists('roxy_security_settings');
    }
};
