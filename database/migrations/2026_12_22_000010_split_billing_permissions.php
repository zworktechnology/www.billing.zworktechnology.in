<?php

use App\Models\Role;
use Database\Seeders\AccessSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Cancelling and downloading invoices and receipts get permissions of their own. Until now "update"
     * included cancelling and "view" included downloading, so roles that had those keep what they could do.
     */
    public function up(): void
    {
        (new AccessSeeder)->run();

        foreach (Role::with('permissions:id,name')->get() as $role) {
            $held = $role->permissions->pluck('name');
            $new = [];

            foreach (['proformas', 'tax-invoices', 'non-tax-invoices', 'payment-receipts'] as $module) {
                foreach (['update' => 'cancel', 'view' => 'download'] as $before => $now) {
                    if ($held->contains("{$module}.{$before}")) {
                        $new[] = "{$module}.{$now}";
                    }
                }
            }

            if ($new) {
                $role->givePermissionTo($new);
            }
        }
    }

    /** Nothing to undo: the old permissions are still there. */
    public function down(): void {}
};
