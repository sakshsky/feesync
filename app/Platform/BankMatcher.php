<?php

namespace App\Platform;

final class BankMatcher
{
    public static function reference(?string $value): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $value));
    }

    /** Compare decimal database values as integer paise. */
    public static function paise(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public static function similarity(string $a, string $b): float
    {
        $normalize = static function ($value) {
            $tokens = preg_split('/[^\pL\pM\d]+/u', mb_strtolower($value), -1, PREG_SPLIT_NO_EMPTY);
            sort($tokens);
            return implode(' ', $tokens);
        };
        $a = $normalize($a);
        $b = $normalize($b);
        if (!$a || !$b) {
            return 0.0;
        }
        return 1 - levenshtein($a, $b) / max(strlen($a), strlen($b));
    }

    /** Support both per-field confidence and the scalar form from local OCR. */
    public static function confidence(object $report): array
    {
        $ocr = json_decode($report->ocr_json ?? '{}', true) ?: [];
        $source = $ocr['field_confidences'] ?? $ocr['confidences'] ?? [];
        if (is_array($source) && is_numeric($ocr['confidence'] ?? null)) {
            $source['overall'] = $ocr['confidence'];
        } elseif (!$source) {
            $source = $ocr['confidence'] ?? [];
        }
        $scores = [];
        foreach ((array) $source as $key => $value) {
            if (is_numeric($value) && $value >= 0 && $value <= 1) {
                $scores[is_int($key) ? 'overall' : $key] = (float) $value;
            }
        }
        return $scores;
    }

    /** A high numerical score never overrides evidence or uniqueness checks. */
    public function compare(object $report, object $line, object $settings): ?array
    {
        $ref = self::reference($report->reported_ref);
        $matchesRef = $ref !== '' && $ref === self::reference($line->reference);
        $delta = abs(self::paise($line->amount) - self::paise($report->reported_amount));
        $amountOK = $report->reported_amount !== null && $delta <= self::paise($settings->tolerance);
        $days = $report->reported_date ? abs(strtotime($line->date.' UTC') - strtotime($report->reported_date.' UTC')) / 86400 : INF;
        $dateOK = $days <= $settings->day_window;
        if (!$matchesRef && !($amountOK && $dateOK)) {
            return null;
        }
        $nameScore = self::similarity($report->payer_name ?? '', $line->payer_name ?? '');
        if (!$matchesRef && $ref !== '' && $line->reference && $nameScore < 0.7) {
            return null;
        }
        $score = ($matchesRef ? 0.57 : 0.0) + ($amountOK ? ($delta === 0 ? 0.23 : 0.16) : 0.0)
            + ($dateOK ? max(0.08, 0.16 - $days * 0.01) : 0.0) + 0.04 * $nameScore;
        $holds = [];
        if (!$matchesRef || strlen($ref) < 6 || preg_match('/^(.)\1+$/', $ref)) {
            $holds[] = 'Reference missing, weak or different';
        }
        if (!$amountOK || $delta !== 0) {
            $holds[] = $amountOK ? 'Amount differs within tolerance' : 'Amount missing or outside tolerance';
        }
        if (!$dateOK) {
            $holds[] = 'Date missing or outside window';
        }
        if (!empty($line->payer_name) && !empty($report->payer_name) && $nameScore < 0.5) {
            $holds[] = 'Sender name differs';
        }
        if ($report->status !== 'submitted') {
            $holds[] = 'Open '.str_replace('_', ' ', $report->status).' report';
        }
        $confidence = self::confidence($report);
        if ($confidence && min($confidence) < 0.90) {
            $holds[] = 'Check low-confidence OCR';
        }
        if (!empty($line->duplicate)) {
            $holds[] = 'Repeated statement row';
        }
        return ['score' => round($score, 4), 'holds' => $holds];
    }
}
