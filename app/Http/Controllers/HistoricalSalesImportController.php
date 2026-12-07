<?php

namespace App\Http\Controllers;

use App\Imports\HistoricalSalesFile;
use App\Support\HistoricalSalesImport;
use App\Support\SalesReceiptNumbers;
use App\Support\SystemAudit;
use App\Models\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class HistoricalSalesImportController extends Controller
{
    public function preview(Request $request, HistoricalSalesFile $reader, HistoricalSalesImport $import): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(SalesReceiptNumbers::ready(), 503, 'Sales import requires its database migration.');
        // Selecting another file immediately invalidates the previous confirmation token.
        $request->session()->forget('pending_sales_import');

        $validation = Validator::make($request->all(), [
            'sales_file' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv'],
            'data_origin' => ['required', 'in:historical_import,simulated_demo'],
        ]);
        if ($validation->fails()) {
            $request->session()->forget('pending_sales_import');
            return back()->withErrors($validation)->with('sales_import_open', true);
        }
        try {
            $rows = $reader->read($request->file('sales_file'));
            $review = $import->review($rows, $request->input('data_origin'));
            if ($review['errors']) {
                $request->session()->forget('pending_sales_import');
                return back()->withErrors(['sales_file' => implode(' ', array_slice($review['errors'], 0, 10))])
                    ->with('sales_import_open', true);
            }
            $request->session()->put('pending_sales_import', [
                'token' => Str::random(40), 'prepared_at' => time(), 'file_name' => $request->file('sales_file')->getClientOriginalName(),
                'rows' => $rows,
                'data_origin' => $request->input('data_origin'),
                'selections' => [], 'resolved' => $review['unresolved'] === 0,
                'summary' => $review['unresolved'] ? null : HistoricalSalesImport::newSummary($review['rows']),
                'review_signature' => $review['unresolved'] ? null : HistoricalSalesImport::reviewSignature($review['rows']),
            ]);
            return redirect()->route('sales.index')->with('sales_import_open', true);
        } catch (\InvalidArgumentException $e) {
            $request->session()->forget('pending_sales_import');
            return back()->withErrors(['sales_file' => $e->getMessage()])->with('sales_import_open', true);
        }
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $intent = $request->validate(['intent' => ['required', 'in:cancel,change']])['intent'];
        $request->session()->forget(['pending_sales_import', 'sales_import_open']);

        $response = redirect()->route('sales.index');
        return $intent === 'change' ? $response->with('sales_import_open', true) : $response;
    }

    public function resolve(Request $request, HistoricalSalesImport $import): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(SalesReceiptNumbers::ready(), 503, 'Sales import requires its database migration.');
        $validated = $request->validate([
            'preview_token' => ['required', 'string'],
            'choices' => ['required', 'array', 'max:1000'],
            'choices.*' => ['required', 'integer', 'min:1'],
        ]);
        $pending = $request->session()->get('pending_sales_import');
        if (!$pending || ($pending['resolved'] ?? true)
            || !hash_equals($pending['token'], $validated['preview_token'])
            || time() - $pending['prepared_at'] > 1800) {
            return redirect()->route('sales.index')->withErrors(['sales_file' => 'Preview expired. Upload the file again.'])
                ->with('sales_import_open', true);
        }
        $review = $import->review($pending['rows'], $pending['data_origin'], $validated['choices']);
        if ($review['errors'] || $review['unresolved']) {
            return redirect()->route('sales.index')->withErrors(['sales_file' =>
                $review['errors'] ? implode(' ', array_slice($review['errors'], 0, 10)) : 'Select an inventory product for every ambiguous row.'])
                ->with('sales_import_open', true);
        }
        $pending['selections'] = $validated['choices'];
        $pending['resolved'] = true;
        $pending['token'] = Str::random(40);
        $pending['summary'] = HistoricalSalesImport::newSummary($review['rows']);
        $pending['review_signature'] = HistoricalSalesImport::reviewSignature($review['rows']);
        $request->session()->put('pending_sales_import', $pending);
        return redirect()->route('sales.index')->with('sales_import_open', true);
    }

    public function confirm(Request $request, HistoricalSalesImport $import): RedirectResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(SalesReceiptNumbers::ready(), 503, 'Sales import requires its database migration.');
        $request->validate(['preview_token' => ['required', 'string']]);
        $pending = $request->session()->get('pending_sales_import');
        if (!$pending || !hash_equals($pending['token'], $request->input('preview_token'))
            || time() - $pending['prepared_at'] > 1800) {
            if ($pending && time() - $pending['prepared_at'] > 1800) {
                $request->session()->forget('pending_sales_import');
            }
            return redirect()->route('sales.index')->withErrors(['sales_file' => 'Preview expired. Upload the file again.'])
                ->with('sales_import_open', true);
        }
        if (!($pending['resolved'] ?? false)) {
            return redirect()->route('sales.index')->withErrors(['sales_file' => 'Select an inventory product for every ambiguous row.'])
                ->with('sales_import_open', true);
        }
        // A valid token is single-use, including when validation or the transaction fails.
        $request->session()->forget('pending_sales_import');

        try {
            $overlapsReviewed = $request->input('reviewed_overlaps') === '1';
            $result = DB::transaction(function () use ($import, $pending, $overlapsReviewed): array {
                $this->assertNoSalesInsertTriggers();
                // Serialize confirmations so a second click rechecks receipts after the first commits.
                if (!DB::table('sales_receipt_counters')->where('name', 'regular')->lockForUpdate()->first()) {
                    throw new \RuntimeException('Sales receipt setup is incomplete.');
                }
                $source = $pending['data_origin'] ?? null;
                if (!in_array($source, ['historical_import', Sale::DEMO_SOURCE], true)) {
                    throw new \InvalidArgumentException('Sales data origin is missing. Upload the file again.');
                }
                $review = $import->review($pending['rows'], $source, $pending['selections'] ?? []);
                if ($review['errors'] || $review['unresolved']) {
                    throw new \InvalidArgumentException($review['errors']
                        ? implode(' ', array_slice($review['errors'], 0, 10))
                        : 'An inventory product must be selected for every ambiguous row.');
                }
                if (!isset($pending['summary'])
                    || HistoricalSalesImport::newSummary($review['rows']) !== $pending['summary']
                    || !isset($pending['review_signature'])
                    || !hash_equals($pending['review_signature'], HistoricalSalesImport::reviewSignature($review['rows']))) {
                    throw new \InvalidArgumentException('This preview changed. Upload and preview the file again.');
                }
                $overlapCount = count(array_filter($review['rows'], fn ($row) => !empty($row['regular_overlaps'])));
                if ($overlapCount && !$overlapsReviewed) {
                    throw new \InvalidArgumentException('Review the possible regular-sale overlaps before importing.');
                }
                $inserted = 0;
                $skipped = 0;
                foreach ($review['rows'] as $row) {
                    if ($row['status'] === 'already imported') {
                        $skipped++;
                        continue;
                    }
                    // This path never calls SalesController::store or updates products/restocks.
                    DB::table('sales')->insert([
                        'receipt_number' => $row['receipt'],
                        'sale_source' => $source,
                        'import_product_name' => $row['product'],
                        'product_id' => $row['product_id'],
                        'customer_name' => $source === Sale::DEMO_SOURCE ? 'Simulated demo import' : 'Historical import',
                        'quantity_sold' => $row['quantity'],
                        'total_amount' => $row['amount'],
                        'created_at' => $row['date'].' 00:00:00',
                        'updated_at' => now('Asia/Manila')->toDateTimeString(),
                    ]);
                    $inserted++;
                }
                SystemAudit::record('Sales', 'historical_sales_imported',
                    "{$source} sales import: {$inserted} new, {$skipped} identical receipts skipped.", null,
                    ['file_name' => $pending['file_name'], 'data_origin' => $source, 'inserted' => $inserted,
                        'skipped' => $skipped, 'regular_overlap_rows_reviewed' => $overlapCount]);
                return ['inserted' => $inserted, 'skipped' => $skipped, 'source' => $source];
            });
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('sales.index')->withErrors(['sales_file' => $e->getMessage()])
                ->with('sales_import_open', true);
        } catch (\Throwable $e) {
            Log::error('Historical sales import failed', ['exception' => $e]);
            return redirect()->route('sales.index')->withErrors(['sales_file' => 'Import could not be completed. No sales were saved.'])
                ->with('sales_import_open', true);
        }

        $request->session()->forget('pending_sales_import');
        return redirect()->route('sales.index')->with('success',
            "Imported {$result['inserted']} ".($result['source'] === Sale::DEMO_SOURCE ? 'simulated demo' : 'verified historical')." sales; skipped {$result['skipped']} identical receipts. Inventory was unchanged.");
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && strtolower(trim((string) $user->role)) === 'admin'
            && $user->is_approved && $user->revoked_at === null, 403);
    }

    private function assertNoSalesInsertTriggers(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $hasTrigger = match ($driver) {
            'sqlite' => DB::table('sqlite_master')->where('type', 'trigger')
                ->where('tbl_name', 'sales')->exists(),
            'mysql' => DB::table('information_schema.TRIGGERS')
                ->where('TRIGGER_SCHEMA', $connection->getDatabaseName())
                ->where('EVENT_OBJECT_TABLE', 'sales')
                ->where('EVENT_MANIPULATION', 'INSERT')->exists(),
            default => true,
        };
        if ($hasTrigger) {
            throw new \RuntimeException('Historical import stopped because a sales trigger requires review.');
        }
    }
}
