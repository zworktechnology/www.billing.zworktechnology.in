<?php

use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Domains and servers customers renew every year. Developer and Super Admin get the permissions, other roles keep what they have. */
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained()->restrictOnDelete();
            $table->string('name', 150)->unique();

            // Only a day and a month, because it comes back every year. Empty when the customer doesn't buy it from us.
            foreach (['domain', 'server'] as $service) {
                $table->unsignedTinyInteger("{$service}_day")->nullable();
                $table->unsignedTinyInteger("{$service}_month")->nullable();
                $table->date("{$service}_from")->nullable(); // renewals before this day are not asked for
            }

            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Which renewal was billed with what. Without a document it was marked by hand.
        Schema::create('domain_bills', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 16)->unique();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->string('service', 10);
            $table->date('due_date');
            $table->foreignId('proforma_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['domain_id', 'service', 'due_date']);
        });

        (new AccessSeeder)->run();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_bills');
        Schema::dropIfExists('domains');
    }
};
