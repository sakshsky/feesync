<?php

namespace App\Platform;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * No raw text, screenshot or caption is stored. Tesseract receives the image on
 * stdin and returns word confidences on stdout. Missing tools and unreadable
 * screenshots still result in a case for manual review.
 */
class ChatOcr
{
    public function read(string $bytes): array
    {
        $size = @getimagesizefromstring($bytes);
        if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || $size[0] * $size[1] > 16000000 || strlen($bytes) > 5242880) {
            return ['confidence' => 0, 'review' => 'unsupported_image'];
        }
        try {
            $process = new Process([
                'tesseract', 'stdin', 'stdout', '--tessdata-dir', public_path('assets/ocr'),
                '-l', 'eng', '--psm', '6', '-c', 'tessedit_create_tsv=1',
            ], null, ['OMP_THREAD_LIMIT'=>'1'], $bytes, 20);
            $process->mustRun();
            return self::parse($process->getOutput());
        } catch (Throwable) {
            return ['confidence' => 0, 'review' => 'ocr_unavailable'];
        }
    }

    public static function parse(string $tsv): array
    {
        $lines = [];
        foreach (explode("\n", $tsv) as $row) {
            $cols = explode("\t", rtrim($row), 12);
            if (count($cols) !== 12 || $cols[0] !== '5' || !is_numeric($cols[10])) {
                continue;
            }
            $key = implode('-', array_slice($cols, 1, 4));
            $lines[$key]['words'][] = $cols[11];
            $lines[$key]['scores'][] = max(0, min(100, (float)$cols[10])) / 100;
        }
        $rows = [];
        foreach ($lines as $line) {
            $rows[] = [implode(' ', $line['words']), round(min($line['scores']), 2)];
        }
        $fields = [];
        $put = static function (string $name, string $value, float $score) use (&$fields) {
            $fields[$name][$value] = max($score, $fields[$name][$value] ?? 0);
        };
        foreach ($rows as $i => [$text, $score]) {
            if (preg_match('/\b(?:UTR|UPI\s*(?:ref(?:erence)?|transaction)|bank\s*(?:ref(?:erence)?|transaction))\b/i', $text)) {
                [$source, $second] = preg_match('/\b\d{12}\b/', $text) ? [$text,$score] : ($rows[$i+1] ?? ['',0]);
                if (preg_match_all('/\b\d{12}\b/', $source, $matches)) {
                    foreach ($matches[0] as $ref) {
                        $put('ref', $ref, min($second,$score));
                    }
                }
            }
            if (preg_match_all('/(?:\bINR|\bRs\.?|₹|\bamount(?:\s+paid)?\s*[:=])\s*(\d[\d,]*(?:\.\d{1,2})?)(?![\d.])/iu', $text, $matches)) {
                foreach ($matches[1] as $amount) {
                    if (preg_match('/^(?:\d{1,8}|\d{1,3}(?:,\d{2,3})*,\d{3})(?:\.\d{1,2})?$/', $amount)) {
                        $value = str_replace(',', '', $amount);
                        if ($value > 0 && $value < 100000000) {
                            $put('amount', number_format((float)$value, 2, '.', ''), $score);
                        }
                    }
                }
            }
            $parts = null;
            if (preg_match('/\b(20\d\d)-(\d\d)-(\d\d)\b/', $text, $m)) {
                $parts = [$m[1],$m[2],$m[3]];
            } elseif (preg_match('/\b(\d{1,2})[\/-](\d{1,2})[\/-](20\d\d)\b/', $text, $m)
                      && ($m[1] > 12 || $m[1] == $m[2])) {
                $parts = [$m[3],$m[2],$m[1]];
            } elseif (preg_match('/\b(\d{1,2})\s+([a-z]{3,9}),?\s+(20\d\d)\b/i', $text, $m)) {
                $month = array_search(strtolower(substr($m[2],0,3)), explode(' ', 'jan feb mar apr may jun jul aug sep oct nov dec'), true);
                if ($month !== false) {
                    $parts = [$m[3],$month+1,$m[1]];
                }
            }
            if ($parts && checkdate($parts[1],$parts[2],$parts[0])) {
                $put('date', sprintf('%04d-%02d-%02d', ...$parts), $score);
            }
            if (preg_match('/\b(\d{1,2}):([0-5]\d)(?::[0-5]\d)?\s*(am|pm)?\b/i', $text, $m)) {
                $h = (int)$m[1];
                if (isset($m[3]) && $h >= 1 && $h <= 12) {
                    $h = $h % 12 + (strtolower($m[3]) === 'pm' ? 12 : 0);
                } elseif (isset($m[3])) {
                    continue;
                }
                if ($h < 24) {
                    $put('time', sprintf('%02d:%02d',$h,$m[2]), $score);
                }
            }
            if (preg_match('/\b(?:paid to|payee(?: name)?)\s*[:\-]?\s+([\pL\pM .&-]{2,80})$/iu', $text, $m)) {
                $put('payee', trim($m[1]), $score);
            }
        }
        $result = [];
        foreach ($fields as $key => $values) {
            if (count($values) === 1) {
                $result[$key] = (string)array_key_first($values);
                $result['field_confidences'][$key] = reset($values);
            }
        }
        $c = $result['field_confidences'] ?? [];
        $result['confidence'] = min($c['ref'] ?? 0, $c['amount'] ?? 0, $c['date'] ?? 0);
        return $result;
    }
}
