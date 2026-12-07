<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Review product foreign keys for this database driver before migrating.');
        }

        foreach (['sales', 'restocks'] as $table) {
            if (DB::table($table)->leftJoin('products', "$table.product_id", '=', 'products.id')
                ->whereNull('products.id')->exists()) {
                throw new RuntimeException("{$table} contains an orphaned product reference; migration stopped.");
            }
        }

        if ($driver === 'mysql') {
            // Validate both constraints before either non-transactional MariaDB ALTER.
            foreach (['sales', 'restocks'] as $table) {
                $foreign = DB::table('information_schema.REFERENTIAL_CONSTRAINTS as rc')
                    ->join('information_schema.KEY_COLUMN_USAGE as kcu', function ($join): void {
                        $join->on('rc.CONSTRAINT_SCHEMA', '=', 'kcu.CONSTRAINT_SCHEMA')
                            ->on('rc.CONSTRAINT_NAME', '=', 'kcu.CONSTRAINT_NAME')
                            ->on('rc.TABLE_NAME', '=', 'kcu.TABLE_NAME');
                    })
                    ->where('rc.CONSTRAINT_SCHEMA', DB::getDatabaseName())
                    ->where('rc.TABLE_NAME', $table)
                    ->where('kcu.COLUMN_NAME', 'product_id')
                    ->get(['rc.CONSTRAINT_NAME', 'rc.DELETE_RULE', 'kcu.REFERENCED_TABLE_NAME', 'kcu.REFERENCED_COLUMN_NAME']);
                if ($foreign->count() !== 1 || $foreign[0]->CONSTRAINT_NAME !== "{$table}_product_id_foreign"
                    || strtoupper($foreign[0]->DELETE_RULE) !== 'CASCADE'
                    || $foreign[0]->REFERENCED_TABLE_NAME !== 'products'
                    || $foreign[0]->REFERENCED_COLUMN_NAME !== 'id') {
                    throw new RuntimeException("{$table} product foreign key differs from the reviewed schema; migration stopped.");
                }
            }
        }

        foreach (['sales', 'restocks'] as $table) {
            if ($driver === 'mysql') {
                // One ALTER per table limits the partial-DDL window on MariaDB.
                DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$table}_product_id_foreign`, " .
                    "ADD CONSTRAINT `{$table}_product_id_foreign` FOREIGN KEY (`product_id`) " .
                    'REFERENCES `products` (`id`) ON DELETE RESTRICT');
            } else {
                Schema::table($table, function (Blueprint $schema): void {
                    $schema->dropForeign(['product_id']);
                    $schema->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        // A rollback to CASCADE could erase newly recorded history.
        throw new RuntimeException('Restrictive product foreign keys must not be rolled back to cascading deletion.');
    }
};
