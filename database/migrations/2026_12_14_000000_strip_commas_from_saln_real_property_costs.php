<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * real_properties / spouse_real_properties.acquisition_cost are varchar, and
 * legacy rows hold amounts like "1,800,000.00". MySQL SUM() reads those up to
 * the first comma (= 1), so the SALN list, edit modal and admin totals were
 * wrong, and such rows also failed the "numeric" rule on re-save.
 *
 * Strips the commas only where what remains is a plain number; anything else
 * is left untouched. Data only, no schema change.
 */
class StripCommasFromSalnRealPropertyCosts extends Migration
{
    private $tables = ['real_properties', 'spouse_real_properties'];

    public function up()
    {
        foreach ($this->tables as $table) {
            DB::statement("
                UPDATE `$table`
                   SET acquisition_cost = REPLACE(TRIM(acquisition_cost), ',', '')
                 WHERE acquisition_cost LIKE '%,%'
                   AND REPLACE(TRIM(acquisition_cost), ',', '') REGEXP '^-?[0-9]+(\\\\.[0-9]+)?$'
            ");
        }
    }

    public function down()
    {
        // Irreversible: the original formatting carried no information.
    }
}
