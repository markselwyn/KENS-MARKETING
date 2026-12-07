<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Sale;

final class HistoricalSalesImport
{
    public static function reviewSignature(array $reviewedRows): string
    {
        return hash('sha256', json_encode($reviewedRows, JSON_THROW_ON_ERROR));
    }

    /** @return array{new_count:int, amount_cents:int, formatted_amount:string} */
    public static function newSummary(array $reviewedRows): array
    {
        $count = 0;
        $cents = 0;
        foreach ($reviewedRows as $row) {
            if ($row['status'] !== 'new') continue;
            [$whole, $fraction] = explode('.', $row['amount']);
            $count++;
            $cents += ((int) $whole * 100) + (int) $fraction;
        }
        return [
            'new_count' => $count,
            'amount_cents' => $cents,
            'formatted_amount' => number_format(intdiv($cents, 100)).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT),
        ];
    }

    /** Recheck receipt identity, selected product IDs and regular-sale overlaps before confirmation. */
    public function review(array $rows, string $source = 'historical_import', array $selections = []): array
    {
        if (!in_array($source, ['historical_import', Sale::DEMO_SOURCE], true)) {
            throw new \InvalidArgumentException('Choose a valid sales data origin.');
        }
        $products = Product::query()->get(['id', 'sku', 'product_name', 'category', 'unit_price', 'in_stock']);
        $existing = Sale::withoutGlobalScope(Sale::DEMO_SCOPE)->whereIn('receipt_number', array_column($rows, 'receipt'))
            ->get(['receipt_number', 'sale_source', 'import_product_name', 'product_id', 'quantity_sold', 'total_amount', 'created_at'])
            ->keyBy('receipt_number');
        $regularSales = collect();
        if ($rows) {
            $dates = array_column($rows, 'date');
            $regularSales = Sale::withoutGlobalScope(Sale::DEMO_SCOPE)
                ->where(function ($query) {
                    $query->where('sale_source', 'regular')->orWhereNull('sale_source');
                })
                ->whereBetween('created_at', [min($dates).' 00:00:00', max($dates).' 23:59:59'])
                ->orderBy('id')
                ->get(['id', 'receipt_number', 'product_id', 'quantity_sold', 'total_amount', 'created_at']);
        }
        $seen = [];
        $reviewed = [];
        $errors = [];
        $ambiguities = [];
        $selectionLines = [];

        foreach ($rows as $row) {
            $reference = $row['receipt'];
            if (isset($seen[$reference])) {
                $errors[] = "Row {$row['line']}: receipt {$reference} appears more than once in this file.";
                continue;
            }
            $seen[$reference] = true;
            $matches = $products->filter(fn (Product $product) =>
                $this->productKey($product->product_name) === $this->productKey($row['product']));
            $prior = $existing->get($reference);
            if ($prior) {
                $same = $prior->sale_source === $source
                    && $prior->import_product_name === $row['product']
                    && $prior->created_at?->toDateString() === $row['date']
                    && (int) $prior->quantity_sold === $row['quantity']
                    && number_format((float) $prior->total_amount, 2, '.', '') === $row['amount'];
                if (!$same) {
                    $errors[] = "Row {$row['line']}: receipt {$reference} already exists with different details.";
                    continue;
                }
                $reviewed[] = $row + ['product_id' => (int) $prior->product_id,
                    'status' => 'already imported', 'regular_overlaps' => []];
                continue;
            }
            if ($matches->isEmpty()) {
                $errors[] = "Row {$row['line']}: product \"{$row['product']}\" has no exact match.";
                continue;
            }
            $line = (string) $row['line'];
            if ($matches->count() > 1) {
                $selectionLines[] = $line;
                $ambiguities[$line] = $matches->map(fn (Product $product) => [
                    'id' => $product->id, 'sku' => $product->sku,
                    'product_name' => $product->product_name, 'category' => $product->category,
                    'unit_price' => $product->unit_price, 'in_stock' => $product->in_stock,
                ])->values()->all();
                if (!array_key_exists($line, $selections)) {
                    $reviewed[] = $row + ['product_id' => null,
                        'status' => 'needs selection', 'regular_overlaps' => []];
                    continue;
                }
                $selectedId = filter_var($selections[$line], FILTER_VALIDATE_INT);
                if ($selectedId === false || !$matches->contains('id', $selectedId)) {
                    $errors[] = "Row {$line}: choose one of the listed inventory products.";
                    continue;
                }
                $productId = $selectedId;
            } else {
                $productId = (int) $matches->first()->id;
            }

            $overlaps = $regularSales->filter(fn (Sale $sale) => (int) $sale->product_id === $productId
                && $sale->created_at?->toDateString() === $row['date']
                && (int) $sale->quantity_sold === $row['quantity']
                && number_format((float) $sale->total_amount, 2, '.', '') === $row['amount'])
                ->map(fn (Sale $sale) => $sale->receipt_reference)->values()->all();
            $reviewed[] = $row + ['product_id' => $productId,
                'status' => 'new', 'regular_overlaps' => $overlaps];
        }
        foreach (array_keys($selections) as $line) {
            if (!in_array((string) $line, $selectionLines, true)) {
                $errors[] = "Row {$line}: product choice does not belong to an ambiguous transaction.";
            }
        }
        return ['rows' => $reviewed, 'errors' => $errors, 'ambiguities' => $ambiguities,
            'unresolved' => count(array_filter($reviewed, fn ($row) => $row['status'] === 'needs selection'))];
    }

    private function productKey(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }
}
