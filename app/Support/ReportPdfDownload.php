<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

final class ReportPdfDownload
{
    public static function response(string $bytes, ?string $studentName, string $reportLabel): Response
    {
        $suffix = ' - '.$reportLabel.'.pdf';
        $maxNameBytes = 255 - strlen($suffix);
        $name = self::safeName($studentName ?? '', $maxNameBytes);
        $fallback = self::safeName(str_replace('%', '', Str::ascii($name)), $maxNameBytes);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $name.$suffix,
                $fallback.$suffix,
            ),
        ]);
    }

    private static function safeName(string $name, int $maxBytes): string
    {
        $name = str_replace(['<', '>', ':', '"', '/', '\\', '|', '?', '*'], ' ', $name);
        $name = preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $name) ?? '';
        $name = trim(mb_strcut($name, 0, $maxBytes, 'UTF-8'));

        return $name === '' ? 'Siswa' : $name;
    }
}
