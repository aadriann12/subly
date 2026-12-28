<?php

declare(strict_types=1);

namespace App\Domain\Export;

final class SafeCsvExporter
{
    private const FORMULA_PREFIXES = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param list<array<string, scalar|null>> $rows
     */
    public static function export(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $headers = array_keys($rows[0]);
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('No se pudo abrir flujo temporal para CSV.');
        }

        fputcsv($handle, $headers, ',', '"', '');
        foreach ($rows as $row) {
            $safeRow = [];
            foreach ($headers as $key) {
                $safeRow[] = self::sanitizeCell((string) ($row[$key] ?? ''));
            }
            fputcsv($handle, $safeRow, ',', '"', '');
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content === false ? '' : $content;
    }

    public static function sanitizeCell(string $value): string
    {
        $clean = str_replace("\0", '', $value);
        if ($clean !== '') {
            $first = $clean[0];
            if (\in_array($first, self::FORMULA_PREFIXES, true)) {
                return "'".$clean;
            }
        }

        return $clean;
    }
}
