<?php

use App\Models\FinancialYear;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW = ['proforma_code', 'non_tax_code', 'receipt_code'];

    /**
     * One code each for proforma invoices, tax invoices, non tax invoices and payment receipts.
     * The code a year already has stays with its tax invoices, or with its non tax invoices
     * when the year has no GST returns. The others get a free code, which can be changed.
     */
    public function up(): void
    {
        Schema::table('financial_years', fn (Blueprint $table) => $table->dropUnique(['ends_on', 'invoice_prefix']));
        Schema::table('financial_years', fn (Blueprint $table) => $table->renameColumn('invoice_prefix', 'tax_code'));
        Schema::table('financial_years', function (Blueprint $table) {
            $table->string('tax_code', 5)->nullable()->change();

            foreach (self::NEW as $column) {
                $table->string($column, 5)->nullable()->after('tax_code');
            }
        });

        DB::table('financial_years')->where('files_gst', false)->update(['non_tax_code' => DB::raw('tax_code')]);
        DB::table('financial_years')->where('files_gst', false)->update(['tax_code' => null]);

        foreach (DB::table('financial_years')->orderBy('id')->get() as $year) {
            $columns = array_map(fn ($type) => "{$type}_code", array_keys(FinancialYear::DOCUMENTS));
            $taken = DB::table('financial_years')->whereDate('ends_on', substr($year->ends_on, 0, 10))->get($columns)
                ->flatMap(fn ($row) => array_values((array) $row))->filter()->all();

            foreach (array_keys(FinancialYear::DOCUMENTS) as $type) {
                if ($year->{"{$type}_code"} === null) {
                    $taken[] = $code = FinancialYear::freeCode($type, $taken);
                    DB::table('financial_years')->where('id', $year->id)->update(["{$type}_code" => $code]);
                }
            }
        }

        Schema::table('financial_years', function (Blueprint $table) {
            foreach (['tax_code', ...self::NEW] as $column) {
                $table->string($column, 5)->nullable(false)->change();
                $table->unique(['ends_on', $column]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('financial_years', function (Blueprint $table) {
            foreach (['tax_code', ...self::NEW] as $column) {
                $table->dropUnique(['ends_on', $column]);
            }
        });
        DB::table('financial_years')->where('files_gst', false)->update(['tax_code' => DB::raw('non_tax_code')]);
        Schema::table('financial_years', fn (Blueprint $table) => $table->dropColumn(self::NEW));
        Schema::table('financial_years', fn (Blueprint $table) => $table->renameColumn('tax_code', 'invoice_prefix'));
        Schema::table('financial_years', fn (Blueprint $table) => $table->unique(['ends_on', 'invoice_prefix']));
    }
};
