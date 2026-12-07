<?php

namespace App\Support;

use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\ActivityLogStatus;

final class DssDiscount
{
    public const SNAPSHOT_SECONDS = 900;

    public static function applicationReady(): bool
    {
        $activityClass = config('activitylog.activity_model');
        $productConnection = (new Product)->getConnectionName() ?? config('database.default');
        $auditModel = new $activityClass;
        $auditConnection = $auditModel->getConnectionName() ?? config('database.default');
        if ($auditConnection !== $productConnection || app(ActivityLogStatus::class)->disabled()) {
            return false;
        }

        try {
            if (! Schema::hasColumn('products', 'price_revision') || ! Schema::hasTable($auditModel->getTable())) {
                return false;
            }
            $driver = DB::connection()->getDriverName();
            if ($driver === 'mysql' && DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME', ['products', $auditModel->getTable()])
                ->where('ENGINE', 'InnoDB')->count() !== 2) {
                return false;
            }
            $trigger = match ($driver) {
                'sqlite' => DB::table('sqlite_master')->where('type', 'trigger')
                    ->where('tbl_name', 'products')->where('name', 'products_price_revision_update')->value('sql'),
                'mysql' => DB::table('information_schema.TRIGGERS')
                    ->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
                    ->where('EVENT_OBJECT_TABLE', 'products')->where('TRIGGER_NAME', 'products_price_revision_update')
                    ->where('EVENT_MANIPULATION', 'UPDATE')->where('ACTION_TIMING', 'BEFORE')->value('ACTION_STATEMENT'),
                default => null,
            };
            return is_string($trigger) && str_contains(
                strtoupper(preg_replace('/[\s`"]+/', '', $trigger)),
                $driver === 'mysql' ? 'SETNEW.PRICE_REVISION=OLD.PRICE_REVISION+1' : 'SETPRICE_REVISION=OLD.PRICE_REVISION+1'
            );
        } catch (\Exception) {
            // Unverifiable installation state must never offer price application.
            return false;
        }
    }

    public static function centavos(string $price): int
    {
        // DECIMAL(10,2), parsed without floating point arithmetic.
        if (! preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', $price, $parts)) {
            throw ValidationException::withMessages(['snapshot' => 'This product has an invalid selling price.']);
        }

        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    public static function decimal(int $centavos): string
    {
        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function snapshot(Product $product, User $user): ?string
    {
        // Do not offer application until the revision migration is installed.
        if ($product->price_revision === null) {
            return null;
        }

        try {
            $price = self::centavos((string) $product->unit_price);
        } catch (ValidationException) {
            return null;
        }
        if ($price <= 0) {
            return null;
        }

        $issued = now()->getTimestamp();
        $payload = base64_encode(json_encode([
            'purpose' => 'dss-discount-v1',
            'user_id' => (int) $user->getKey(),
            'product_id' => (int) $product->getKey(),
            'centavos' => $price,
            'revision' => (int) $product->price_revision,
            'issued_at' => $issued,
            'expires_at' => $issued + self::SNAPSHOT_SECONDS,
        ], JSON_THROW_ON_ERROR));

        return $payload.'.'.hash_hmac('sha256', $payload, app('encrypter')->getKey());
    }

    public static function verify(string $snapshot, int $productId, User $user): array
    {
        $invalid = static fn () => ValidationException::withMessages([
            'snapshot' => 'The price preview is invalid or expired. Reload DSS Insights and simulate again.',
        ]);
        $parts = explode('.', $snapshot);
        if (count($parts) !== 2 || ! hash_equals(hash_hmac('sha256', $parts[0], app('encrypter')->getKey()), $parts[1])) {
            throw $invalid();
        }

        $decoded = base64_decode($parts[0], true);
        $data = $decoded === false ? null : json_decode($decoded, true);
        if (! is_array($data) || ($data['purpose'] ?? null) !== 'dss-discount-v1') {
            throw $invalid();
        }
        foreach (['user_id', 'product_id', 'centavos', 'revision', 'issued_at', 'expires_at'] as $field) {
            if (! isset($data[$field]) || ! is_int($data[$field])) {
                throw $invalid();
            }
        }
        $now = now()->getTimestamp();
        if ($data['user_id'] !== (int) $user->getKey() || $data['product_id'] !== $productId
            || $data['centavos'] <= 0 || $data['centavos'] > 9999999999 || $data['revision'] < 0
            || $data['issued_at'] > $now || $data['expires_at'] <= $now
            || $data['expires_at'] - $data['issued_at'] !== self::SNAPSHOT_SECONDS) {
            throw $invalid();
        }

        return $data;
    }
}
