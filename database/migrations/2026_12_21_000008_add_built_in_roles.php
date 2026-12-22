<?php

use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Developer, Super Admin, Accountant, Client and Vendor come with the software. Roles that already exist are left alone. */
    public function up(): void
    {
        (new AccessSeeder)->run();
    }

    /** Nothing to undo: people may already have these roles. */
    public function down(): void {}
};
