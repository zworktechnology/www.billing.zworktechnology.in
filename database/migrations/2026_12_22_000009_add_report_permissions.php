<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** The ledger and ageing reports. */
    public function up(): void
    {
        (new AccessSeeder)->run();
        Role::where('name', 'Accountant')->first()?->givePermissionTo(['reports.ledger', 'reports.ageing']);
    }

    /** Nothing to undo: roles may already use these permissions. */
    public function down(): void {}
};
