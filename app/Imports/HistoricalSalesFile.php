<?php

namespace App\Imports;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

final class HistoricalSalesFile
{
    private const HEADERS = ['Receipt No', 'Date', 'Product', 'Qty', 'Total Amount (PHP)'];
    private const MAX_ROWS = 1000;

    /** @return array<int, array{line:int, receipt:string, date:string, product:string, quantity:int, amount:string}> */
    public function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['xlsx', 'csv'], true)) {
            throw new \InvalidArgumentException('Upload an .xlsx or .csv sales ledger.');
        }

        $lines = $extension === 'csv' ? $this->csvRows($file->getRealPath()) : $this->excelRows($file->getRealPath());
        if (!$lines) {
            throw new \InvalidArgumentException('The sales ledger is empty.');
        }

        $header = array_map(static fn ($value) => trim(str_replace("\xEF\xBB\xBF", '', (string) $value)), $lines[0]['cells']);
        if ($header !== self::HEADERS) {
            throw new \InvalidArgumentException('Expected columns: '.implode(' | ', self::HEADERS).'.');
        }

        $records = [];
        foreach (array_slice($lines, 1) as $line) {
            $cells = $line['cells'];
            if (count($cells) === 5 && count(array_filter($cells, static fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            if (count($cells) !== 5) {
                throw new \InvalidArgumentException("Row {$line['number']} must contain exactly five columns.");
            }
            if (count($records) >= self::MAX_ROWS) {
                throw new \InvalidArgumentException('Import files are limited to 1,000 sales rows.');
            }

            [$receipt, $date, $product, $quantity, $amount] = $cells;
            $receipt = trim((string) $receipt);
            $product = trim((string) $product);
            if (!preg_match('/^IMP-[0-9]{4,}$/', $receipt) || strlen($receipt) > 64) {
                throw new \InvalidArgumentException("Row {$line['number']}: receipt must use IMP- followed by at least four digits.");
            }
            if ($product === '' || mb_strlen($product) > 255 || preg_match('/^[=+@\-\t\r]/u', $product)) {
                throw new \InvalidArgumentException("Row {$line['number']}: invalid product name or spreadsheet formula prefix.");
            }
            if (!preg_match('/^[1-9][0-9]*$/', trim((string) $quantity)) || (float) $quantity > 1000000) {
                throw new \InvalidArgumentException("Row {$line['number']}: quantity must be between 1 and 1,000,000.");
            }
            $amount = str_replace([',', '₱'], '', trim((string) $amount));
            if (!preg_match('/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/', $amount)) {
                throw new \InvalidArgumentException("Row {$line['number']}: total amount must be a nonnegative peso amount with at most two decimals.");
            }
            [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
            $amount = $whole.'.'.str_pad($fraction, 2, '0');
            $saleDate = $this->date($date, $line['number']);
            if ($saleDate >= CarbonImmutable::today('Asia/Manila')) {
                throw new \InvalidArgumentException("Row {$line['number']}: historical sales must have a date before today.");
            }

            $records[] = [
                'line' => $line['number'], 'receipt' => $receipt, 'date' => $saleDate->toDateString(),
                'product' => $product, 'quantity' => (int) $quantity, 'amount' => $amount,
            ];
        }

        if (!$records) {
            throw new \InvalidArgumentException('The sales ledger has no sales rows.');
        }

        return $records;
    }

    private function date(mixed $value, int $line): CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }
        if (is_numeric($value) && (float) $value >= 1) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
        }

        $value = trim((string) $value);
        $formats = ['Y-m-d', 'd/m/Y', 'm/d/Y', 'd-m-Y', 'm-d-Y'];
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-]\d{4}$/', $value, $parts)
            && (int) $parts[1] <= 12 && (int) $parts[2] <= 12) {
            throw new \InvalidArgumentException("Row {$line}: ambiguous date; use YYYY-MM-DD.");
        }
        foreach ($formats as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'Asia/Manila');
                if ($date && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\Throwable) {
                // Try the next supported date format.
            }
        }
        throw new \InvalidArgumentException("Row {$line}: invalid date; use YYYY-MM-DD or an Excel date cell.");
    }

    /** @return array<int, array{number:int,cells:array}> */
    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \InvalidArgumentException('Unable to read the uploaded CSV file.');
        }
        $rows = [];
        $lineNumber = 0;
        try {
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $lineNumber++;
                if ($cells === [null]) {
                    continue;
                }
                $rows[] = ['number' => $lineNumber, 'cells' => $cells];
                if (count($rows) > self::MAX_ROWS + 2) {
                    throw new \InvalidArgumentException('Import files are limited to 1,000 sales rows.');
                }
            }
        } finally {
            fclose($handle);
        }
        return $rows;
    }

    /** @return array<int, array{number:int,cells:array}> */
    private function excelRows(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
            $book = $reader->load($path);
            $sheet = $book->getSheet(0);
            if ($sheet->getHighestDataRow() > self::MAX_ROWS + 1) {
                throw new \InvalidArgumentException('Import files are limited to 1,000 sales rows.');
            }
            $rows = [];
            for ($number = 1; $number <= $sheet->getHighestDataRow(); $number++) {
                $cells = [];
                foreach (['A', 'B', 'C', 'D', 'E'] as $column) {
                    $cell = $sheet->getCell($column.$number);
                    if ($cell->isFormula()) {
                        throw new \InvalidArgumentException("Row {$number}: formulas are not accepted in sales imports.");
                    }
                    $cells[] = $cell->getValue();
                }
                if ($sheet->getHighestDataColumn($number) > 'E') {
                    throw new \InvalidArgumentException("Row {$number} has unexpected columns.");
                }
                $rows[] = ['number' => $number, 'cells' => $cells];
            }
            $book->disconnectWorksheets();
            return $rows;
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new \InvalidArgumentException('Unable to read this Excel workbook. Check that it is a valid .xlsx file.');
        }
    }
}
