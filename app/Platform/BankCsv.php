<?php

namespace App\Platform;

use DateTimeImmutable;
use DomainException;

/** Process the mapped columns only. The original bank file never enters persistent storage. */
final class BankCsv
{
    public const FIELDS = [
        'date' => 'Credit date', 'amount' => 'Amount (INR)', 'reference' => 'Reference / UTR',
        'payer_name' => 'Sender name', 'direction' => 'Credit / debit',
    ];

    public function parse(string $path, array $mapping, string $dateFormat, string $today, bool $split = false): array
    {
        if (!in_array($dateFormat, ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y', 'd M Y'], true)) {
            throw new DomainException('Select the date format used in this statement.');
        }
        $file = fopen($path, 'rb');
        if (!$file) {
            throw new DomainException('Could not open this upload.');
        }
        try {
            $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($file));
            $separator = ',';
            foreach (["\t", ';'] as $other) {
                if (count(str_getcsv($firstLine, $other, '"', '')) > count(str_getcsv($firstLine, $separator, '"', ''))) {
                    $separator = $other;
                }
            }
            $headers = array_map(self::column(...), str_getcsv($firstLine, $separator, '"', ''));
            if (count($headers) > 100 || in_array('', $headers, true) || count($headers) !== count(array_unique($headers))) {
                throw new DomainException('Use a single header row with unique, nonempty column names.');
            }
            $columns = [];
            foreach (self::FIELDS as $key => $label) {
                $index = array_search(self::column($mapping[$key] ?? ''), $headers, true);
                if ($index === false || in_array($index, $columns, true)) {
                    throw new DomainException("Choose a distinct column for {$label}.");
                }
                $columns[$key] = $index;
            }
            $row = 1;
            $debits = 0;
            $credits = [];
            while (($data = fgetcsv($file, 0, $separator, '"', '')) !== false) {
                if (++$row > 5001) {
                    throw new DomainException('Split the file into statements of at most 5,000 rows.');
                }
                if ($data === [null]) {
                    continue;
                }
                if (count($data) !== count($headers)) {
                    throw new DomainException("Row {$row} has the wrong column count. Check the delimiter and quoting.");
                }
                $values = [];
                foreach ($columns as $key => $index) {
                    $values[$key] = trim($data[$index]);
                    if (!mb_check_encoding($values[$key], 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/', $values[$key])) {
                        throw new DomainException("Row {$row} must use plain UTF-8 text.");
                    }
                }
                if ($split) {
                    $creditEmpty = self::emptyAmount($values['amount']);
                    $debitEmpty = self::emptyAmount($values['direction']);
                    if ($creditEmpty === $debitEmpty) {
                        throw new DomainException("Row {$row} must have exactly one positive credit or debit amount.");
                    }
                    if (!$debitEmpty) {
                        self::money($values['direction'], $row);
                    }
                    $direction = $creditEmpty ? 'DR' : 'CR';
                } else {
                    $direction = strtoupper($values['direction']);
                }
                if (in_array($direction, ['DEBIT','D','DR','DR.','WITHDRAWAL'], true)) {
                    ++$debits;
                    continue;
                }
                if (!in_array($direction, ['CREDIT','C','CR','CR.','DEPOSIT'], true)) {
                    throw new DomainException("Row {$row} needs an explicit credit or debit indicator.");
                }
                $date = DateTimeImmutable::createFromFormat('!'.$dateFormat, $values['date']);
                if (!$date || $date->format($dateFormat) !== $values['date'] || $date->format('Y-m-d') > $today || $date->format('Y') < 1900) {
                    throw new DomainException("Row {$row} has an invalid or future date. Check the selected format.");
                }
                $amount = self::money($values['amount'], $row);
                if (preg_match('/^\d+(?:\.\d+)?e[+-]\d+$/iD', $values['reference']) ||
                    !preg_match('~^[a-zA-Z0-9 ./_:\-]*$~D', $values['reference'])) {
                    throw new DomainException("Row {$row} needs the original reference as plain text.");
                }
                $ref = BankMatcher::reference($values['reference']);
                if (strlen($ref) > 64 || mb_strlen($values['payer_name']) > 160) {
                    throw new DomainException("Row {$row} has an overly long reference or sender name.");
                }
                $credits[] = [
                    'date' => $date->format('Y-m-d'), 'amount' => $amount,
                    'reference' => $ref ?: null, 'payer_name' => $values['payer_name'], 'row' => $row,
                ];
            }
            if (!$credits) {
                throw new DomainException('No credits found. Check the credit/debit mapping.');
            }
            return compact('credits', 'debits');
        } finally {
            fclose($file);
        }
    }

    private static function emptyAmount(string $value): bool
    {
        return $value === '' || $value === '-' || preg_match('/^0+(?:\.0{1,2})?$/D', $value);
    }

    private static function money(string $value, int $row): string
    {
        $amount = preg_replace('/^(?:INR|₹|Rs\.?)\s*/iu', '', $value);
        if (!preg_match('/^(?:\d+|\d{1,3}(?:,\d{3})+|\d{1,2}(?:,\d{2})+,\d{3})(?:\.\d{1,2})?$/D', $amount)) {
            throw new DomainException("Row {$row} needs a positive amount with at most two decimal places.");
        }
        $amount = str_replace(',', '', $amount);
        if ((float) $amount <= 0 || (float) $amount > 99999999.99) {
            throw new DomainException("Row {$row} is outside the supported amount range.");
        }
        return number_format((float) $amount, 2, '.', '');
    }

    private static function column(?string $value): string
    {
        return strtolower(trim($value ?? ''));
    }
}
