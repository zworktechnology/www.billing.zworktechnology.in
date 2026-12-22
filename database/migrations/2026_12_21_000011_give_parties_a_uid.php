<?php

use App\Support\UidColumn;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        UidColumn::addTo('parties');
    }

    public function down(): void
    {
        UidColumn::dropFrom('parties');
    }
};
