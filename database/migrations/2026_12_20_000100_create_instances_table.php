<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instances', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);                 // nom de l'entreprise du client
            $table->string('slug', 40)->unique();        // sous-domaine
            $table->string('owner_name', 120);
            $table->string('email', 190);
            $table->string('whatsapp', 20)->nullable();
            $table->string('wilaya', 60)->nullable();
            $table->string('admin_login', 50)->default('admin');
            $table->string('db_name', 64)->unique();
            $table->string('db_user', 32);
            $table->text('db_password');                 // chiffré (cast encrypted)
            $table->string('plan', 20)->default('essentiel');
            $table->date('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('last_reminder', 20)->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('instances');
    }
};
