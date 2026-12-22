<?php

namespace App\Support;

use App\Models\Party;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** For migrations: adds the random code to a table and fills it in for the records already there. */
class UidColumn
{
    public static function addTo(string $table): void
    {
        Schema::table($table, fn (Blueprint $t) => $t->string('uid', 16)->nullable()->after('id'));

        foreach (DB::table($table)->pluck('id') as $id) {
            DB::table($table)->where('id', $id)->update(['uid' => Party::newUid()]);
        }

        Schema::table($table, function (Blueprint $t) {
            $t->string('uid', 16)->nullable(false)->change();
            $t->unique('uid');
        });
    }

    public static function dropFrom(string $table): void
    {
        Schema::table($table, function (Blueprint $t) {
            $t->dropUnique(['uid']);
            $t->dropColumn('uid');
        });
    }
}
