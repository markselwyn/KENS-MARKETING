<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new RuntimeException('Product price revisions require SQLite or MySQL.');
        }

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('price_revision')->default(0);
        });

        // Track database writes, including imports, bulk updates and raw upserts.
        // DSS does not increment this itself: the trigger advances it in the same statement.
        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER products_price_revision_update
                AFTER UPDATE OF unit_price ON products
                FOR EACH ROW WHEN NEW.unit_price IS NOT OLD.unit_price
                BEGIN
                    UPDATE products SET price_revision = OLD.price_revision + 1 WHERE id = NEW.id;
                END
                SQL);
        } else {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER products_price_revision_update
                BEFORE UPDATE ON products
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.unit_price <=> OLD.unit_price) THEN
                        SET NEW.price_revision = OLD.price_revision + 1;
                    ELSE
                        SET NEW.price_revision = OLD.price_revision;
                    END IF;
                END
                SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS products_price_revision_update');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('price_revision'));
    }
};
