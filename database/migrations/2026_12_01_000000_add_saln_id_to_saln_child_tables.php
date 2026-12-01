<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes saln_declarant.id the parent key of every SALN table.
 *
 * Before: rows were tied to a SALN only by (user_id, compliance_for). Changing
 * a SALN's as-of date re-dated the header but not its rows, so the PDF (exact
 * date) and the list (year) disagreed.
 *
 * Adds a nullable, indexed saln_id to the 12 child tables and fills it ONLY
 * where the row's compliance_for equals a saln_declarant.compliance_for of the
 * same user (duplicate headers -> lowest id). A row with a different date
 * belongs to a different SALN, so it stays NULL - even in the same year
 * (see database/sql/saln_compliance_date_mismatch_report.sql).
 *
 * No foreign key: most of these tables are MyISAM on production.
 */
class AddSalnIdToSalnChildTables extends Migration
{
    /** table => column holding the owner's user id */
    private $tables = [
        'saln_spouse'                => 'user_id',
        'saln_children'              => 'user_id',
        'marriages'                  => 'userid',
        'real_properties'            => 'user_id',
        'personal_properties'        => 'user_id',
        'liabilities'                => 'user_id',
        'business_interests'         => 'user_id',
        'government_relatives'       => 'user_id',
        'spouse_real_properties'     => 'user_id',
        'spouse_personal_properties' => 'user_id',
        'spouse_liabilities'         => 'user_id',
        'spouse_business_interests'  => 'user_id',
    ];

    public function up()
    {
        foreach ($this->tables as $table => $userCol) {
            if (!Schema::hasColumn($table, 'saln_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('saln_id')->nullable()->after('id');
                    $t->index('saln_id');
                });
            }

            // Exact user + date only
            DB::statement("
                UPDATE `$table` p
                JOIN (SELECT user_id, compliance_for, MIN(id) id
                        FROM saln_declarant
                       WHERE compliance_for IS NOT NULL
                       GROUP BY user_id, compliance_for) d
                  ON d.user_id = p.`$userCol` AND d.compliance_for = p.compliance_for
                 SET p.saln_id = d.id
               WHERE p.saln_id IS NULL
            ");
        }
    }

    public function down()
    {
        foreach (array_keys($this->tables) as $table) {
            if (Schema::hasColumn($table, 'saln_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropIndex(['saln_id']);
                    $t->dropColumn('saln_id');
                });
            }
        }
    }
}
